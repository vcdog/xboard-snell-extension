//go:build xboard_snell_preview

// Copied into a disposable archive of the pinned core by the R5 probe.
// This is NOT a product inbound registration or a released protocol option.
package snell

import (
 "context"
 "crypto/tls"
 "crypto/x509"
 "io"
 "net"
 "net/http"
 "net/http/httptest"
 "os"
 "strings"
 "testing"
 "time"

 "github.com/sagernet/sing-box/adapter"
 "github.com/sagernet/sing-box/log"
 "github.com/sagernet/sing-box/option"
 shadowtls "github.com/sagernet/sing-shadowtls"
 "github.com/sagernet/sing/common/auth"
 M "github.com/sagernet/sing/common/metadata"
 N "github.com/sagernet/sing/common/network"
)

// Existing multi-user v5 server is compatible with the pinned library's
// v4 client. This independent external client test does not assert an
// actual v4 service implementation or v4 UDP/reuse support.
func TestR5ExternalV4ClientAgainstManagedV5(t *testing.T){
 binary:=os.Getenv("XB_MIHOMO_BINARY")
 if binary==""{t.Fatal("verified external client required")}
 users:=m4Users(2)
 r:=&echoRouter{seen:make(chan adapter.InboundContext,16)}
 h,addr:=m4Listener(t,5,"",users,r)
 a:=m4StartMihomo(t,binary,addr,users[0].PSK,4,"")
 b:=m4StartMihomo(t,binary,addr,users[1].PSK,4,"")
 positive:=func(socks,name string){
  t.Helper()
  if e:=m4MihomoEcho(socks,[]byte("r5-v4-client"));e!=nil{t.Fatal(e)}
  select{case m:=<-r.seen:if m.User!=name||m.InboundType!=TypeSnell{t.Fatal("identity mismatch")};case <-time.After(3*time.Second):t.Fatal("no managed route")}
 }
 positive(a,users[0].Name);positive(b,users[1].Name)
 if e:=h.UpdateUsers(users[1:]);e!=nil{t.Fatal(e)}
 if e:=m4MihomoEcho(a,[]byte("revoked"));e==nil{t.Fatal("revoked v4 client forwarded")}
 select{case <-r.seen:t.Fatal("revoked client reached router");default:}
 positive(b,users[1].Name)
 t.Log("PASS actual Mihomo version=4 client -> managed v5 server TCP, distinct user identity and revocation")
}

// The injection fixture mirrors the core router's TCP detour handoff.
// It exercises actual ShadowTLS and Snell implementations, but not the
// production listener builder, route configuration or billing pipeline.
type r5ShadowInject struct{inner *Inbound}
func(h *r5ShadowInject) NewConnectionEx(ctx context.Context,conn net.Conn,source,dest M.Socksaddr,done N.CloseHandlerFunc){
 outer,_:=auth.UserFromContext[string](ctx)
 h.inner.NewConnectionEx(ctx,conn,adapter.InboundContext{
  Inbound:h.inner.Tag(),InboundType:"shadowtls",LastInbound:"r5-outer",Source:source,Destination:dest,User:outer,
 },done)
}

func TestR5ShadowTLSV3IndependentInnerAuthorization(t *testing.T){
 for _,tc:=range []struct{version int;mode string}{{5,""},{6,"default"},{6,"unshaped"}}{
  name:=strings.Join([]string{map[int]string{5:"v5",6:"v6"}[tc.version],tc.mode},"-")
  t.Run(name,func(t *testing.T){
   // No public Internet, external SNI or disabled TLS verification.
   decoy:=httptest.NewUnstartedServer(http.HandlerFunc(func(w http.ResponseWriter,r *http.Request){w.WriteHeader(204)}))
   decoy.TLS=&tls.Config{MinVersion:tls.VersionTLS13,MaxVersion:tls.VersionTLS13}
   decoy.StartTLS();defer decoy.Close()
   cert:=decoy.Certificate()
   if len(cert.DNSNames)==0{t.Fatal("test certificate needs DNS SAN")}
   roots:=x509.NewCertPool();roots.AddCert(cert)
   cfg:=&tls.Config{RootCAs:roots,ServerName:cert.DNSNames[0],MinVersion:tls.VersionTLS13,MaxVersion:tls.VersionTLS13}
   logger:=log.NewNOPFactory().Logger()
   users:=m4Users(2)
   router:=&echoRouter{seen:make(chan adapter.InboundContext,16)}
   opts:=option.SnellInboundOptions{Version:tc.version,Mode:tc.mode,MultiUserAuthentication:"psk",RequireUsers:true,Users:users}
   raw,e:=NewInbound(context.Background(),router,logger,"r5-inner",opts);if e!=nil{t.Fatal(e)}
   inner:=raw.(*Inbound);defer inner.Close()
   // Deliberately no inner.Start(): only the wrapper has a TCP listener.
   outerPassword:=strings.Repeat("w",40)
   svc,e:=shadowtls.NewService(shadowtls.ServiceConfig{Version:3,StrictMode:true,
    Users:[]shadowtls.User{{Name:"outer-not-accounting-user",Password:outerPassword}},
    Handshake:shadowtls.HandshakeConfig{Server:M.ParseSocksaddr(decoy.Listener.Addr().String()),Dialer:N.SystemDialer},
    Handler:&r5ShadowInject{inner},Logger:logger})
   if e!=nil{t.Fatal(e)}
   listener,e:=net.Listen("tcp4","127.0.0.1:0");if e!=nil{t.Fatal(e)}
   ctx,cancel:=context.WithCancel(context.Background());defer cancel();defer listener.Close()
   done:=make(chan struct{})
   go func(){defer close(done);for{
    c,e:=listener.Accept();if e!=nil{return}
    go func(){
     _=c.SetDeadline(time.Now().Add(8*time.Second))
     if e:=svc.NewConnection(ctx,c,M.ParseSocksaddr(c.RemoteAddr().String()),M.Socksaddr{},func(error){_ = c.Close()});e!=nil{_ = c.Close()}
    }()
   }}()
   defer func(){listener.Close();<-done}()
   dial:=func(outer,key string)(net.Conn,error){
    c,e:=net.DialTimeout("tcp4",listener.Addr().String(),2*time.Second);if e!=nil{return nil,e}
    t.Cleanup(func(){_ = c.Close()});_ = c.SetDeadline(time.Now().Add(5*time.Second))
    st,e:=shadowtls.NewClient(shadowtls.ClientConfig{Version:3,Password:outer,StrictMode:true,
      TLSHandshake:shadowtls.DefaultTLSHandshakeFunc(outer,cfg.Clone()),Logger:logger})
    if e!=nil{return nil,e}
    wrapped,e:=st.DialContextConn(ctx,c);if e!=nil{_ = c.Close();return nil,e}
    client,e:=m4Client(tc.version,tc.mode,key);if e!=nil{_ = c.Close();return nil,e}
    conn,e:=client.DialConn(wrapped,M.ParseSocksaddrHostPort("127.0.0.1",9));if e!=nil{_ = c.Close();return nil,e}
    return conn,nil
   }
   echo:=func(c net.Conn)error{
    _=c.SetDeadline(time.Now().Add(3*time.Second))
    if _,e:=c.Write([]byte("ping"));e!=nil{return e}
    var b [4]byte;if _,e:=io.ReadFull(c,b[:]);e!=nil{return e}
    if string(b[:])!="ping"{t.Fatal("wrong echo")};return nil
   }
   positive:=func(u option.SnellUser)net.Conn{
    t.Helper();c,e:=dial(outerPassword,u.PSK);if e!=nil{t.Fatal(e)}
    if e=echo(c);e!=nil{t.Fatal(e)}
    select{case m:=<-router.seen:
     if m.User!=u.Name||m.User=="outer-not-accounting-user"||m.Inbound!="r5-inner"||m.InboundType!=TypeSnell||m.Source.Addr.String()!="127.0.0.1"{t.Fatal("inner identity/source mismatch")}
    case <-time.After(3*time.Second):t.Fatal("no inner route")}
    return c
   }
   denied:=func(outer,key string){
    t.Helper();c,e:=dial(outer,key)
    if e==nil{defer c.Close();if e=echo(c);e==nil{t.Fatal("unauthorized wrapped payload forwarded")}}
    select{case <-router.seen:t.Fatal("unauthorized inner route");default:}
   }
   a,b:=positive(users[0]),positive(users[1]);defer a.Close();defer b.Close()
   denied(strings.Repeat("x",40),users[0].PSK)
   denied(outerPassword,strings.Repeat("f",64))
   if e=inner.UpdateUsers(users[1:]);e!=nil{t.Fatal(e)}
   if e=echo(a);e==nil{t.Fatal("removed inner transport survived wrapper")}
   denied(outerPassword,users[0].PSK)
   if e=echo(b);e!=nil{t.Fatal("unrelated inner user disconnected",e)}
   if e=inner.UpdateUsers(nil);e!=nil{t.Fatal(e)}
   if e=echo(b);e==nil{t.Fatal("empty ACL preserved transport")}
   denied(outerPassword,users[1].PSK)
   t.Log("PASS actual local TLS1.3 ShadowTLS v3 wrapper, inner PSK identity, wrong credentials and physical revocation")
  })
 }
}
