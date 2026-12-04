//go:build xboard_snell_preview

package snell

import (
 "context"
 "crypto/tls"
 "crypto/x509"
 "fmt"
 "io"
 "net"
 "net/http"
 "net/http/httptest"
 "net/netip"
 "strings"
 "testing"
 "time"

 "github.com/sagernet/sing-box/adapter"
 "github.com/sagernet/sing-box/log"
 "github.com/sagernet/sing-box/option"
 shadowtls "github.com/sagernet/sing-shadowtls"
 "github.com/sagernet/sing/common/json/badoption"
 M "github.com/sagernet/sing/common/metadata"
)

func TestR5ManagedShadowTLS(t *testing.T){
 for _,tc:=range []struct{version int;mode string}{{5,""},{6,"default"},{6,"unshaped"}}{
  t.Run(fmt.Sprintf("v%d-%s",tc.version,tc.mode),func(t *testing.T){
   decoy:=httptest.NewUnstartedServer(http.HandlerFunc(func(w http.ResponseWriter,r *http.Request){w.WriteHeader(204)}))
   decoy.TLS=&tls.Config{MinVersion:tls.VersionTLS13,MaxVersion:tls.VersionTLS13}
   decoy.StartTLS();defer decoy.Close()
   cert:=decoy.Certificate();if len(cert.DNSNames)==0{t.Fatal("no fixture DNS SAN")}
   roots:=x509.NewCertPool();roots.AddCert(cert)
   tlsConfig:=&tls.Config{RootCAs:roots,ServerName:cert.DNSNames[0],MinVersion:tls.VersionTLS13,MaxVersion:tls.VersionTLS13}
   probe,e:=net.Listen("tcp4","127.0.0.1:0");if e!=nil{t.Fatal(e)}
   port:=uint16(probe.Addr().(*net.TCPAddr).Port);probe.Close()
   addr:=badoption.Addr(netip.MustParseAddr("127.0.0.1"))
   users:=m4Users(2);outer:=strings.Repeat("bc",32)
   router:=&echoRouter{seen:make(chan adapter.InboundContext,32)}
   logger:=log.NewNOPFactory().Logger()
   opts:=option.SnellInboundOptions{ListenOptions:option.ListenOptions{Listen:&addr,ListenPort:port},
    Version:tc.version,Mode:tc.mode,RequireUsers:true,MultiUserAuthentication:"psk",Users:users,
    ShadowTLS:&option.SnellShadowTLSPreviewOptions{Password:outer,HandshakePort:uint16(decoy.Listener.Addr().(*net.TCPAddr).Port)}}
   raw,e:=NewInbound(context.Background(),router,logger,"r5-managed",opts);if e!=nil{t.Fatal(e)}
   h:=raw.(*Inbound);defer h.Close()
   if e=h.Start(adapter.StartStateStart);e!=nil{t.Fatal(e)}
   listener:=h.listener.TCPListener().Addr().String()
   tcp:=func()net.Conn{
    t.Helper();c,e:=net.DialTimeout("tcp4",listener,2*time.Second);if e!=nil{t.Fatal(e)}
    t.Cleanup(func(){c.Close()});c.SetDeadline(time.Now().Add(3*time.Second));return c
   }
   dial:=func(key,password string,wrapped bool)(net.Conn,error){
    c:=tcp()
    if wrapped{
     client,e:=shadowtls.NewClient(shadowtls.ClientConfig{Version:3,Password:password,StrictMode:true,
      TLSHandshake:shadowtls.DefaultTLSHandshakeFunc(password,tlsConfig.Clone()),Logger:logger})
     if e!=nil{c.Close();return nil,e}
     next,e:=client.DialContextConn(context.Background(),c);if e!=nil{c.Close();return nil,e};c=next
    }
    client,e:=m4Client(tc.version,tc.mode,key);if e!=nil{c.Close();return nil,e}
    return client.DialConn(c,M.ParseSocksaddrHostPort("127.0.0.1",9))
   }
   echo:=func(c net.Conn)error{
    c.SetDeadline(time.Now().Add(3*time.Second))
    if _,e:=c.Write([]byte("ping"));e!=nil{return e}
    out:=make([]byte,4);if _,e:=io.ReadFull(c,out);e!=nil{return e}
    if string(out)!="ping"{return fmt.Errorf("payload mismatch")};return nil
   }
   positive:=func(u option.SnellUser)net.Conn{
    t.Helper();c,e:=dial(u.PSK,outer,true);if e!=nil{t.Fatal(e)}
    if e=echo(c);e!=nil{t.Fatal(e)}
    select{case m:=<-router.seen:if m.User!=u.Name||m.InboundType!=TypeSnell||m.Inbound!="r5-managed"||m.Source.Addr.String()!="127.0.0.1"{t.Fatal("wrong inner identity/source")};case <-time.After(3*time.Second):t.Fatal("no routed payload")}
    return c
   }
   deny:=func(key,password string,wrapped bool){
    t.Helper();c,e:=dial(key,password,wrapped)
    if e==nil{defer c.Close();if echo(c)==nil{t.Fatal("unauthorized transport forwarded")}}
    select{case <-router.seen:t.Fatal("unauthorized connection routed");default:}
   }
   a,b:=positive(users[0]),positive(users[1]);defer a.Close();defer b.Close()
   deny(users[0].PSK,outer,false)
   deny(users[0].PSK,strings.Repeat("cd",32),true)
   deny(strings.Repeat("ef",32),outer,true)
   bad:=append([]option.SnellUser(nil),users...);bad[0].PSK=outer
   if h.UpdateUsers(bad)==nil{t.Fatal("outer credential accepted as inner PSK")}
   if e=h.UpdateUsers(users[1:]);e!=nil{t.Fatal(e)}
   if echo(a)==nil{t.Fatal("removed transport survived")}
   deny(users[0].PSK,outer,true)
   if e=echo(b);e!=nil{t.Fatal("unchanged user disconnected",e)}
   // Pending outer handshake must belong to the same bounded physical
   // registry and close on empty authorization, without waiting 15s.
   pending:=tcp();defer pending.Close()
   deadline:=time.Now().Add(2*time.Second)
   for{
    h.mu.Lock();n:=h.pending;h.mu.Unlock()
    if n>0{break};if time.Now().After(deadline){t.Fatal("outer handshake untracked")};time.Sleep(10*time.Millisecond)
   }
   if e=h.UpdateUsers(nil);e!=nil{t.Fatal(e)}
   pending.SetReadDeadline(time.Now().Add(time.Second))
   if n,e:=pending.Read(make([]byte,1));n!=0||!m4Closed(e){t.Fatal("pending handshake did not close",e)}
   if echo(b)==nil{t.Fatal("empty ACL kept active transport")}
   if e=h.UpdateUsers(users);e!=nil{t.Fatal(e)}
   c:=positive(users[0]);defer c.Close()
   if h.listener.TCPListener().Addr().String()!=listener{t.Fatal("listener changed")}
   if e=h.Close();e!=nil{t.Fatal(e)}
   if echo(c)==nil{t.Fatal("listener close kept physical transport")}
   t.Log("PASS managed one-port ShadowTLS, inner identity, raw bypass denial, physical revoke and pending handshake cleanup")
  })
 }
}
