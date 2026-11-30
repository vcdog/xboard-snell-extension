package main

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"os/exec"
	"strconv"
	"time"
)

const nftTable = "xboard_snell_ext"

type counters struct {
	Bytes  map[string]uint64
	Rules  map[string]int
	Chains map[string]bool
}

func runCmd(name string, args ...string) ([]byte, error) {
	ctx, cancel := context.WithTimeout(context.Background(), 15*time.Second)
	defer cancel()
	b, e := exec.CommandContext(ctx, name, args...).CombinedOutput()
	if e != nil {
		return nil, fmt.Errorf("%s command failed", name)
	}
	return b, nil
}
func nftBatch(script string) error {
	ctx, cancel := context.WithTimeout(context.Background(), 10*time.Second)
	defer cancel()
	cmd := exec.CommandContext(ctx, "nft", "-f", "-")
	cmd.Stdin = bytes.NewBufferString(script)
	if e := cmd.Run(); e != nil {
		return errors.New("nft transaction failed")
	}
	return nil
}
func initNFT() error {
	b, e := runCmd("nft", "-j", "list", "tables")
	if e != nil {
		return e
	}
	var d struct {
		NFT []struct {
			Table *struct {
				Family string
				Name   string
			} `json:"table"`
		} `json:"nftables"`
	}
	if e = json.Unmarshal(b, &d); e != nil {
		return e
	}
	for _, x := range d.NFT {
		if x.Table != nil && x.Table.Family == "inet" && x.Table.Name == nftTable {
			return nil
		}
	}
	return nftBatch("add table inet " + nftTable + "\nadd chain inet " + nftTable + " input { type filter hook input priority 10; policy accept; }\nadd chain inet " + nftTable + " output { type filter hook output priority 10; policy accept; }\n")
}
func parseNFT(b []byte) (counters, error) {
	c := counters{map[string]uint64{}, map[string]int{}, map[string]bool{}}
	var d struct {
		NFT []struct {
			Counter *struct {
				Name  string `json:"name"`
				Bytes uint64 `json:"bytes"`
			} `json:"counter"`
			Rule *struct {
				Comment string `json:"comment"`
			} `json:"rule"`
			Chain *struct {
				Name string `json:"name"`
			} `json:"chain"`
		} `json:"nftables"`
	}
	if e := json.Unmarshal(b, &d); e != nil {
		return c, e
	}
	for _, x := range d.NFT {
		if x.Counter != nil {
			c.Bytes[x.Counter.Name] = x.Counter.Bytes
		}
		if x.Rule != nil {
			c.Rules[x.Rule.Comment]++
		}
		if x.Chain != nil {
			c.Chains[x.Chain.Name] = true
		}
	}
	if !c.Chains["input"] || !c.Chains["output"] {
		return c, errors.New("missing dedicated nft chains")
	}
	return c, nil
}
func readCounters() (counters, error) {
	b, e := runCmd("nft", "-j", "list", "table", "inet", nftTable)
	if e != nil {
		return counters{}, e
	}
	return parseNFT(b)
}
func counterNames(id int64) (string, string) {
	s := strconv.FormatInt(id, 10)
	return "u_" + s, "d_" + s
}
func (c counters) pair(id int64) (uint64, uint64, bool) {
	u, d := counterNames(id)
	a, ok := c.Bytes[u]
	b, ok2 := c.Bytes[d]
	return a, b, ok && ok2 && c.Rules["xse-"+u] == 1 && c.Rules["xse-"+d] == 1
}
func ensureCounters(a Assignment, c counters) error {
	if _, _, ok := c.pair(a.ID); ok {
		return nil
	}
	u, d := counterNames(a.ID)
	_, uok := c.Bytes[u]
	_, dok := c.Bytes[d]
	if uok || dok || c.Rules["xse-"+u] > 0 || c.Rules["xse-"+d] > 0 {
		return errors.New("partial or duplicate accounting rules; refusing to modify")
	}
	return nftBatch(fmt.Sprintf("add counter inet %s %s\nadd counter inet %s %s\nadd rule inet %s input tcp dport %d ct state established counter name %s comment \"xse-%s\"\nadd rule inet %s output tcp sport %d ct state established counter name %s comment \"xse-%s\"\n", nftTable, u, nftTable, d, nftTable, a.Port, u, u, nftTable, a.Port, d, d))
}
