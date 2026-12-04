//go:build xboard_snell_preview

package snell

import (
 "bytes"
 "context"
 "crypto/sha256"
 "crypto/tls"
 "encoding/json"
 "fmt"
 "io"
 "net"
 "net/http"
 "net/http/httptest"
 "net/netip"
 "os"
 "os/exec"
 "path/filepath"
 "strings"
 "testing"
 "time"

 "github.com/sagernet/sing-box/adapter"
 "github.com/sagernet/sing-box/log"
 "github.com/sagernet/sing-box/option"
 "github.com/sagernet/sing/common/json/badoption"
 "golang.org/x/net/proxy"
)
func r5Format(t *testing.T,fixture string,port int,version int,mode string,uid int,uuid,key,outer,sni string)map[string]any{
 t.Helper()
 input,e:=json.Marshal([]any{60,uid,uuid,key,fmt.Sprintf("R5-%d",uid),port,version,mode,sni,outer});if e!=nil{t.Fatal(e)}
 cmd:=exec.Command("php",fixture);cmd.Stdin=bytes.NewReader(input)
 raw,e:=cmd.Output();if e!=nil{t.Fatal("formatter failed",e)}
 var p map[string]any
 if e=json.Unmarshal(raw,&p);e!=nil{t.Fatal("formatter JSON invalid")}
 return p
}
func r5StartMihomo(t *testing.T,binary string,p map[string]any)string{
 t.Helper()
 probe,e:=net.Listen("tcp4","127.0.0.1:0");if e!=nil{t.Fatal(e)}
 port:=probe.Addr().(*net.TCPAddr).Port;probe.Close()
 // A bound SOCKS port does not prove Mihomo has completed tunnel startup.
 // Prove readiness via a distinct local DIRECT target, never by retrying
 // the ShadowTLS/Snell acceptance connection itself.
 ready,e:=net.Listen("tcp4","127.0.0.1:0");if e!=nil{t.Fatal(e)}
 t.Cleanup(func(){ready.Close()})
 readyPort:=ready.Addr().(*net.TCPAddr).Port
 go func(){for{c,e:=ready.Accept();if e!=nil{return};go func(){defer c.Close();c.SetDeadline(time.Now().Add(time.Second));_,_=io.Copy(c,c)}()}}()
 cfg:=map[string]any{"socks-port":port,"allow-lan":false,"bind-address":"127.0.0.1","mode":"rule","log-level":"debug","dns":map[string]any{"enable":false},"ipv6":false,
  "proxies":[]any{p},"rules":[]string{fmt.Sprintf("DST-PORT,%d,DIRECT",readyPort),"MATCH,"+p["name"].(string)}}
 raw,e:=json.Marshal(cfg);if e!=nil{t.Fatal(e)}
 dir:=t.TempDir();path:=filepath.Join(dir,"config.yaml")
 if e=os.WriteFile(path,raw,0600);e!=nil{t.Fatal(e)}
 ctx,cancel:=context.WithCancel(context.Background())
 logPath:=filepath.Join(dir,"client.log")
 f,e:=os.OpenFile(logPath,os.O_CREATE|os.O_WRONLY|os.O_EXCL,0600);if e!=nil{cancel();t.Fatal(e)}
 cmd:=exec.CommandContext(ctx,binary,"-d",dir,"-f",path)
 cmd.Stdout,cmd.Stderr=f,f
 if e=cmd.Start();e!=nil{cancel();f.Close();t.Fatal(e)}
 done:=make(chan struct{});go func(){_ = cmd.Wait();close(done)}()
 t.Cleanup(func(){cancel();<-done;f.Close();if t.Failed(){
  raw,_:=os.ReadFile(logPath);msg:=string(raw)
  // All fixture credentials are synthetic; still redact them from CI logs.
  for _,secret:=range []string{p["psk"].(string),p["obfs-opts"].(map[string]any)["password"].(string)}{if secret!=""{msg=strings.ReplaceAll(msg,secret,"[REDACTED]")}}
  if len(msg)>12000{msg=msg[len(msg)-12000:]};t.Logf("Mihomo fixture %s diagnostics:\n%s",p["name"],msg)
 }})
 addr:=fmt.Sprintf("127.0.0.1:%d",port)
 deadline:=time.Now().Add(8*time.Second)
 attempts:=0
 for{
  attempts++
  select{case <-done:t.Fatal("Mihomo fixture exited");default:}
  d,e:=proxy.SOCKS5("tcp",addr,nil,&net.Dialer{Timeout:250*time.Millisecond})
  if e==nil{
   ctx,stop:=context.WithTimeout(context.Background(),500*time.Millisecond)
   c,e:=d.(proxy.ContextDialer).DialContext(ctx,"tcp",ready.Addr().String())
   if e==nil{
    c.SetDeadline(time.Now().Add(300*time.Millisecond))
    _,e=c.Write([]byte("ready"));var out [5]byte
    if e==nil{_,e=io.ReadFull(c,out[:]);if e==nil&&string(out[:])!="ready"{e=fmt.Errorf("readiness echo mismatch")}}
    c.Close()
   }
   stop()
   if e==nil{t.Logf("Mihomo %s SOCKS and DIRECT readiness proven after %d probes",p["name"],attempts);return addr}
  }
  if time.Now().After(deadline){t.Fatal("Mihomo local SOCKS readiness failed",e)}
  time.Sleep(50*time.Millisecond)
 }
}
func TestR5GeneratedMihomoSubscription(t *testing.T){
 binary,fixture:=os.Getenv("XB_MIHOMO_BINARY"),os.Getenv("XSE_R5_FORMAT_FIXTURE")
 if binary==""||fixture==""{t.Fatal("verified binary and PHP fixture required")}
 for _,tc:=range []struct{version int;mode string}{{5,""},{6,"default"},{6,"unshaped"}}{
  t.Run(fmt.Sprintf("v%d-%s",tc.version,tc.mode),func(t *testing.T){
   decoy:=httptest.NewUnstartedServer(http.HandlerFunc(func(w http.ResponseWriter,r *http.Request){w.WriteHeader(204)}))
   decoy.TLS=&tls.Config{MinVersion:tls.VersionTLS13,MaxVersion:tls.VersionTLS13}
   decoy.StartTLS();defer decoy.Close()
   cert:=decoy.Certificate();if len(cert.DNSNames)==0{t.Fatal("no fixture SNI")}
   pin:=fmt.Sprintf("%x",sha256.Sum256(cert.Raw))
   portProbe,e:=net.Listen("tcp4","127.0.0.1:0");if e!=nil{t.Fatal(e)}
   port:=portProbe.Addr().(*net.TCPAddr).Port;portProbe.Close()
   outer,key:=strings.Repeat("cd",32),strings.Repeat("ab",32)
   users:=make([]option.SnellUser,0,2);proxies:=make([]map[string]any,0,2)
   for i:=1;i<=2;i++{
    uuid:=fmt.Sprintf("123e4567-e89b-42d3-a456-%012d",i)
    p:=r5Format(t,fixture,port,tc.version,tc.mode,i,uuid,key,outer,cert.DNSNames[0])
    // Local CI certificate pin only; no insecure skip-certificate option.
    p["obfs-opts"].(map[string]any)["fingerprint"]=pin
    users=append(users,option.SnellUser{Name:fmt.Sprint(i),PSK:p["psk"].(string)});proxies=append(proxies,p)
   }
   addr:=badoption.Addr(netip.MustParseAddr("127.0.0.1"))
   router:=&echoRouter{seen:make(chan adapter.InboundContext,16)}
   opts:=option.SnellInboundOptions{ListenOptions:option.ListenOptions{Listen:&addr,ListenPort:uint16(port)},Version:tc.version,Mode:tc.mode,
    RequireUsers:true,MultiUserAuthentication:"psk",Users:users,ShadowTLS:&option.SnellShadowTLSPreviewOptions{Password:outer,HandshakePort:uint16(decoy.Listener.Addr().(*net.TCPAddr).Port)}}
   serverLog:=filepath.Join(t.TempDir(),"server.log")
   sf,e:=os.OpenFile(serverLog,os.O_CREATE|os.O_WRONLY|os.O_EXCL,0600);if e!=nil{t.Fatal(e)}
   logger,e:=log.New(log.Options{Context:context.Background(),Options:option.LogOptions{Level:"trace",DisableColor:true},DefaultWriter:sf,BaseTime:time.Now()});if e!=nil{sf.Close();t.Fatal(e)}
   if e=logger.Start();e!=nil{sf.Close();t.Fatal(e)}
   t.Cleanup(func(){logger.Close();sf.Close();if t.Failed(){
    raw,_:=os.ReadFile(serverLog);msg:=string(raw);for _,u:=range users{msg=strings.ReplaceAll(msg,u.PSK,"[REDACTED]")};msg=strings.ReplaceAll(msg,outer,"[REDACTED]");if len(msg)>12000{msg=msg[len(msg)-12000:]};t.Logf("managed listener diagnostics:\n%s",msg)
   }})
   raw,e:=NewInbound(context.Background(),router,logger.Logger(),"r5-subscription",opts);if e!=nil{t.Fatal(e)}
   h:=raw.(*Inbound);defer h.Close()
   if e=h.Start(adapter.StartStateStart);e!=nil{t.Fatal(e)}
   a,b:=r5StartMihomo(t,binary,proxies[0]),r5StartMihomo(t,binary,proxies[1])
   check:=func(socks,name,phase string){
    t.Helper()
    if e:=m4MihomoEcho(socks,[]byte("generated-r5-profile"));e!=nil{t.Fatalf("%s user %s: %v",phase,name,e)}
    select{case m:=<-router.seen:if m.User!=name{t.Fatal("wrong generated client identity")};case <-time.After(3*time.Second):t.Fatal("no route")}
   }
   check(a,"1","before-revoke");check(b,"2","before-revoke")
   if e=h.UpdateUsers(users[1:]);e!=nil{t.Fatal(e)}
   if e=m4MihomoEcho(a,[]byte("revoked"));e==nil{t.Fatal("revoked generated client forwarded")}
   select{case <-router.seen:t.Fatal("revoked generated client routed");default:}
   check(b,"2","after-revoke")
   t.Log("PASS PHP-generated profile -> actual Mihomo -> managed ShadowTLS/Snell listener, inner identity and revocation")
  })
 }
}
