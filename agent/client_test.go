package main

import (
 "context"
 "encoding/json"
 "net/http"
 "net/http/httptest"
 "strings"
 "testing"
)

func TestPanelSync(t *testing.T) {
 a:=sample();c:=cfg();c.AgentID=7;secret:=strings.Repeat("a",64)
 srv:=httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter,r *http.Request){
  if r.Method!="POST"||r.URL.Path!="/api/v2/server/snell/sync"||r.Header.Get("Authorization")!="Bearer "+secret{t.Error("bad request");w.WriteHeader(401);return}
  var b struct{AgentID int64 `json:"agent_id"`;Reports []Report `json:"reports"`};if json.NewDecoder(r.Body).Decode(&b)!=nil||b.AgentID!=7||len(b.Reports)!=1{t.Error("bad request body")}
  _=json.NewEncoder(w).Encode(Snapshot{180,[]Assignment{a}})
 }));defer srv.Close();c.PanelURL=srv.URL;p:=newClient(c,secret);p.h=srv.Client()
 s,e:=p.sync(context.Background(),[]Report{{ID:1,Revision:1,Ready:true,Up:10,Down:20}},[]int{4,5,6});if e!=nil||len(s.Assignments)!=1||s.Assignments[0].PSK!=a.PSK{t.Fatalf("bad snapshot %v",e)}
}
