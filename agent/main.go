package main

import (
	"context"
	"encoding/json"
	"errors"
	"flag"
	"fmt"
	"log"
	"os"
	"os/signal"
	"path/filepath"
	"sort"
	"strconv"
	"strings"
	"syscall"
	"time"
)

func main() {
	log.SetFlags(log.Ldate | log.Ltime | log.LUTC)
	if len(os.Args) == 4 && os.Args[1] == "exec" {
		id, e := strconv.ParseInt(os.Args[3], 10, 64)
		if e != nil || id < 1 || os.Args[2] != "snell" && os.Args[2] != "stls" {
			log.Fatal("invalid service identity")
		}
		if e = launch(os.Args[2], id); e != nil {
			log.Fatal(e)
		}
		return
	}
	cfg := flag.String("config", "/etc/xboard-snell-agent/config.json", "config path")
	flag.Parse()
	cmd := "run"
	if flag.NArg() > 0 {
		cmd = flag.Arg(0)
	}
	if cmd == "version" {
		fmt.Println(version)
		return
	}
	c, e := loadConfig(*cfg)
	if e != nil {
		log.Fatal(e)
	}
	if cmd == "validate" {
		fmt.Println("Configuration valid; installed families:", installed(c))
		return
	}
	if cmd == "versions" {
		fmt.Println(installed(c))
		return
	}
	if cmd == "status" {
		s, e := readState(filepath.Join(c.StateDir, "state.json"))
		if e != nil {
			log.Fatal(e)
		}
		type item struct {
			ID, Node, User int64
			Port, Version  int
			Ready          bool
			Up, Down       uint64
			Fault          string
		}
		items := []item{}
		for _, r := range s.Records {
			a := r.Assignment
			items = append(items, item{a.ID, a.NodeID, a.UserID, a.Port, a.Version, r.Ready, r.Up, r.Down, r.Fault})
		}
		sort.Slice(items, func(i, j int) bool { return items[i].ID < items[j].ID })
		out := map[string]any{"version": version, "agent_id": c.AgentID, "last_sync": s.LastSync, "lease_until": s.LeaseUntil, "instances": items}
		b, _ := json.MarshalIndent(out, "", "  ")
		fmt.Println(string(b))
		return
	}
	if os.Geteuid() != 0 {
		log.Fatal("root required for register/run")
	}
	if cmd == "register" {
		if e = register(c); e != nil {
			log.Fatal(e)
		}
		fmt.Println("Registered. Enrollment file removed.")
		return
	}
	if cmd != "run" {
		log.Fatal("unknown command")
	}
	if e = run(c); e != nil {
		log.Fatal(e)
	}
}
func stopAll(s *State) {
	for _, r := range s.Records {
		if e := stop(r.Assignment); e != nil {
			r.Fault = "stop_failed"
		}
		r.Ready = false
	}
}
func collect(s *State, boot string) error {
	cs, e := readCounters()
	if e != nil {
		return e
	}
	for _, r := range s.Records {
		u, d, ok := cs.pair(r.Assignment.ID)
		if !ok {
			if r.BootID == boot && (r.RawUp > 0 || r.RawDown > 0 || r.Ready || r.Metering) {
				r.Fault = "accounting_missing"
				r.Blocked = true
				_ = stop(r.Assignment)
				r.Ready = false
				r.Metering = false
			}
			if r.BootID != boot {
				r.RawUp = 0
				r.RawDown = 0
				r.BootID = boot
				r.Metering = false
			}
			continue
		}
		if r.Blocked {
			continue
		}
		if r.Metering {
			if e = advance(r, boot, u, d); e != nil {
				r.Fault = "accounting_reset"
				r.Blocked = true
				_ = stop(r.Assignment)
				r.Ready = false
				r.Metering = false
				continue
			}
		} else {
			r.BootID = boot
			r.RawUp = u
			r.RawDown = d
		}
		if r.Ready && !healthy(r.Assignment) {
			r.Ready = false
			r.Fault = "listener_unhealthy"
			_ = stop(r.Assignment)
		}
		if !r.Ready {
			r.Metering = false
		}
	}
	return nil
}
func reports(s *State) []Report {
	out := []Report{}
	for _, r := range s.Records {
		a := r.Assignment
		out = append(out, Report{a.ID, a.Revision, r.Ready, r.Up, r.Down, r.Fault})
	}
	sort.Slice(out, func(i, j int) bool { return out[i].ID < out[j].ID })
	return out
}
func reconcile(c Config, s *State, as []Assignment, boot, path string) error {
	desired := map[int64]Assignment{}
	for _, a := range as {
		desired[a.ID] = a
	}
	// Stop absent or changed assignments before attempting any starts.
	for id, r := range s.Records {
		a, ok := desired[id]
		if !ok || a != r.Assignment {
			if e := stop(r.Assignment); e != nil {
				r.Fault = "stop_failed"
				r.Ready = false
				return e
			}
			r.Ready = false
			if !ok && !r.Blocked {
				r.Fault = "disabled"
			}
		}
	}
	if e := collect(s, boot); e != nil {
		return e
	}
	for _, a := range as {
		if time.Now().After(s.LeaseUntil) {
			stopAll(s)
			return errors.New("lease expired during reconciliation")
		}
		r, ok := s.Records[a.ID]
		if !ok {
			r = &Record{Assignment: a}
			s.Records[a.ID] = r
		} else if r.Assignment.NodeID != a.NodeID || r.Assignment.UserID != a.UserID || r.Assignment.Port != a.Port || r.Assignment.BackendPort != a.BackendPort || a.Revision < r.Assignment.Revision {
			r.Blocked = true
			r.Fault = "identity_changed"
			_ = stop(r.Assignment)
			r.Ready = false
			continue
		}
		if r.Blocked {
			continue
		}
		changed := r.Assignment != a
		r.Assignment = a
		if !changed && r.Ready && healthy(a) {
			continue
		}
		r.Ready = false
		r.Fault = "starting"
		// Persist the assignment BEFORE any service is started, so restart can revoke it.
		if e := saveState(path, *s); e != nil {
			return e
		}
		cs, e := readCounters()
		if e != nil {
			return e
		}
		if !freePort(a.Port) || a.ShadowTLS && !freePort(a.BackendPort) {
			r.Fault = "port_conflict"
			continue
		}
		if e = ensureCounters(a, cs); e != nil {
			r.Fault = "accounting_error"
			continue
		}
		// Start metering from the raw baseline after confirming counters are installed.
		cs, e = readCounters()
		if e != nil {
			return e
		}
		u, d, ok := cs.pair(a.ID)
		if !ok {
			r.Fault = "accounting_error"
			continue
		}
		r.BootID = boot
		r.RawUp = u
		r.RawDown = d
		r.Metering = false
		if e = saveState(path, *s); e != nil {
			return e
		}
		if e = start(c, a); e != nil {
			r.Fault = "start_failed"
			log.Printf("instance %d: %v", a.ID, e)
			continue
		}
		r.Ready = true
		r.Metering = true
		r.Fault = ""
		if e = saveState(path, *s); e != nil {
			return e
		}
	}
	return collect(s, boot)
}
func run(c Config) error {
	path := filepath.Join(c.StateDir, "state.json")
	if e := os.MkdirAll(c.StateDir, 0700); e != nil {
		return e
	}
	lock, e := os.OpenFile(filepath.Join(c.StateDir, "agent.lock"), os.O_CREATE|os.O_RDWR, 0600)
	if e != nil {
		return e
	}
	defer lock.Close()
	if e = syscall.Flock(int(lock.Fd()), syscall.LOCK_EX|syscall.LOCK_NB); e != nil {
		return errors.New("agent already running")
	}
	s, e := readState(path)
	if e != nil {
		return e
	}
	defer func() { stopAll(&s); _ = saveState(path, s) }()
	token, e := readSecret(c.TokenFile)
	if e != nil {
		return e
	}
	p := newClient(c, token)
	b, e := os.ReadFile("/proc/sys/kernel/random/boot_id")
	if e != nil {
		return e
	}
	boot := strings.TrimSpace(string(b))
	if s.AgentID != 0 && (s.AgentID != c.AgentID || s.PanelURL != strings.TrimRight(c.PanelURL, "/")) {
		return errors.New("state belongs to another agent or panel")
	}
	if e = initNFT(); e != nil {
		return e
	}
	cs, e := readCounters()
	if e != nil {
		return e
	}
	if s.AgentID == 0 && len(cs.Bytes) > 0 {
		return errors.New("accounting table exists without local state; reconcile before restarting")
	}
	s.AgentID = c.AgentID
	s.PanelURL = strings.TrimRight(c.PanelURL, "/")
	stopAll(&s)
	s.LeaseUntil = time.Time{}
	ctx, cancel := signal.NotifyContext(context.Background(), syscall.SIGTERM, syscall.SIGINT)
	defer cancel()
	for {
		if ctx.Err() != nil {
			return nil
		}
		if e = collect(&s, boot); e != nil {
			log.Printf("accounting error: %v", e)
			stopAll(&s)
		}
		if e = saveState(path, s); e != nil {
			return e
		}
		snapshot, e := p.sync(ctx, reports(&s), installed(c))
		if e != nil {
			log.Printf("sync failed: %v", e)
			if s.LeaseUntil.IsZero() || !time.Now().Add(time.Duration(c.PollSeconds+20)*time.Second).Before(s.LeaseUntil) {
				stopAll(&s)
			}
		} else {
			s.LastSync = time.Now()
			s.LeaseUntil = s.LastSync.Add(time.Duration(snapshot.LeaseSeconds) * time.Second)
			if e = reconcile(c, &s, snapshot.Assignments, boot, path); e != nil {
				log.Printf("reconcile failed: %v", e)
				stopAll(&s)
			}
		}
		if e = saveState(path, s); e != nil {
			return e
		}
		select {
		case <-ctx.Done():
			return nil
		case <-time.After(time.Duration(c.PollSeconds) * time.Second):
		}
	}
}
