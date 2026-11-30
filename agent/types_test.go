package main

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func sample() Assignment {
	return Assignment{ID: 1, NodeID: 60, UserID: 1001, Port: 43001, BackendPort: 44001, PSK: strings.Repeat("a", 32), Version: 6, Mode: "default", Revision: 1}
}
func cfg() Config {
	return Config{PublicStart: 43000, PublicEnd: 43999, BackendStart: 44000, BackendEnd: 44999}
}
func TestAssignment(t *testing.T) {
	a := sample()
	if e := a.validate(cfg()); e != nil {
		t.Fatal(e)
	}
	a.Mode = "unsafe-raw"
	if a.validate(cfg()) == nil {
		t.Fatal("unsafe mode allowed")
	}
	a = sample()
	a.PSK = "line\ninjection"
	if a.validate(cfg()) == nil {
		t.Fatal("injection allowed")
	}
}
func TestSnapshotDuplicate(t *testing.T) {
	a := sample()
	b := a
	b.ID = 2
	if validateSnapshot(cfg(), []Assignment{a, b}) == nil {
		t.Fatal("duplicate port accepted")
	}
	if validateSnapshot(cfg(), []Assignment{a}) != nil {
		t.Fatal("valid rejected")
	}
}
func TestSnellConfig(t *testing.T) {
	a := sample()
	s := a.snellConfig()
	if !strings.Contains(s, "mode = default") || strings.Contains(s, "ipv6 =") {
		t.Fatal("v6 format")
	}
	a.Version = 4
	s = a.snellConfig()
	if strings.Contains(s, "mode =") || !strings.Contains(s, "ipv6 = false") {
		t.Fatal("v4 format")
	}
	a.ShadowTLS = true
	if !strings.Contains(a.snellConfig(), "127.0.0.1:44001") {
		t.Fatal("not loopback")
	}
}
func TestCounters(t *testing.T) {
	r := &Record{}
	for _, v := range []struct {
		boot string
		u, d uint64
	}{{"one", 10, 20}, {"one", 20, 25}, {"one", 20, 25}, {"two", 5, 6}} {
		if e := advance(r, v.boot, v.u, v.d); e != nil {
			t.Fatal(e)
		}
	}
	if r.Up != 25 || r.Down != 31 {
		t.Fatalf("%d %d", r.Up, r.Down)
	}
	if advance(r, "two", 4, 6) == nil {
		t.Fatal("decrease accepted")
	}
}
func TestState(t *testing.T) {
	p := filepath.Join(t.TempDir(), "state.json")
	s, _ := readState(p)
	s.Records[1] = &Record{Assignment: sample(), Up: 20}
	if e := saveState(p, s); e != nil {
		t.Fatal(e)
	}
	st, e := readState(p)
	if e != nil || st.Records[1].Up != 20 {
		t.Fatal("state not durable")
	}
	fi, _ := os.Stat(p)
	if fi.Mode().Perm() != 0600 {
		t.Fatal("state perms")
	}
}
func TestNFTJSON(t *testing.T) {
	c, e := parseNFT([]byte(`{"nftables":[{"chain":{"name":"input"}},{"chain":{"name":"output"}},{"counter":{"name":"u_1","bytes":123}},{"counter":{"name":"d_1","bytes":456}},{"rule":{"comment":"xse-u_1"}},{"rule":{"comment":"xse-d_1"}}]}`))
	if e != nil {
		t.Fatal(e)
	}
	u, d, ok := c.pair(1)
	if !ok || u != 123 || d != 456 {
		t.Fatal("bad parse")
	}
	if _, _, ok = c.pair(2); ok {
		t.Fatal("unknown counter")
	}
}
