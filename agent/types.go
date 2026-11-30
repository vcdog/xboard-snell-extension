package main

import (
	"encoding/json"
	"errors"
	"fmt"
	"net"
	"net/url"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"time"
)

const version = "v1.0.0-dev.1"
const maxInstances = 1000

var safeKey = regexp.MustCompile(`^[A-Za-z0-9]{24,64}$`)
var hostname = regexp.MustCompile(`^[A-Za-z0-9](?:[A-Za-z0-9.-]{0,251}[A-Za-z0-9])?$`)

type Config struct {
	PanelURL        string            `json:"panel_url"`
	AgentID         int64             `json:"agent_id"`
	TokenFile       string            `json:"token_file"`
	EnrollmentFile  string            `json:"enrollment_file"`
	StateDir        string            `json:"state_dir"`
	RuntimeDir      string            `json:"runtime_dir"`
	Binaries        map[string]string `json:"binaries"`
	ShadowTLSBinary string            `json:"shadow_tls_binary"`
	PollSeconds     int               `json:"poll_seconds"`
	PublicStart     int               `json:"public_start"`
	PublicEnd       int               `json:"public_end"`
	BackendStart    int               `json:"backend_start"`
	BackendEnd      int               `json:"backend_end"`
}

func loadConfig(path string) (Config, error) {
	var c Config
	b, e := os.ReadFile(path)
	if e != nil {
		return c, e
	}
	if e = json.Unmarshal(b, &c); e != nil {
		return c, e
	}
	if c.PollSeconds == 0 {
		c.PollSeconds = 30
	}
	u, e := url.Parse(c.PanelURL)
	if e != nil || u.Scheme != "https" || u.Host == "" || u.User != nil || u.RawQuery != "" || u.Fragment != "" || strings.Trim(u.Path, "/") != "" {
		return c, errors.New("panel_url must be an HTTPS origin")
	}
	if c.AgentID < 1 || c.PollSeconds < 10 || c.PollSeconds > 60 {
		return c, errors.New("invalid agent_id or poll_seconds")
	}
	for _, p := range []string{c.TokenFile, c.EnrollmentFile, c.StateDir, c.RuntimeDir, c.ShadowTLSBinary} {
		if !filepath.IsAbs(p) || filepath.Clean(p) != p {
			return c, errors.New("paths must be absolute and clean")
		}
	}
	if c.StateDir != "/var/lib/xboard-snell-agent" || c.RuntimeDir != "/etc/xboard-snell-agent/instances" {
		return c, errors.New("v1.0 requires standard state/runtime directories")
	}
	if c.PublicStart < 1024 || c.PublicEnd > 65535 || c.PublicStart > c.PublicEnd || c.BackendStart < 1024 || c.BackendEnd > 65535 || c.BackendStart > c.BackendEnd || c.PublicEnd-c.PublicStart+1 > maxInstances || c.BackendEnd-c.BackendStart+1 > maxInstances || c.PublicStart <= c.BackendEnd && c.BackendStart <= c.PublicEnd {
		return c, errors.New("invalid or overlapping port pools (max 1000 each)")
	}
	for k, p := range c.Binaries {
		if k != "4" && k != "5" && k != "6" || !filepath.IsAbs(p) || filepath.Clean(p) != p {
			return c, errors.New("invalid binary mapping")
		}
	}
	return c, nil
}

type Assignment struct {
	ID             int64  `json:"id"`
	NodeID         int64  `json:"node_id"`
	UserID         int64  `json:"user_id"`
	Port           int    `json:"port"`
	BackendPort    int    `json:"backend_port"`
	PSK            string `json:"psk"`
	Version        int    `json:"version"`
	Mode           string `json:"mode"`
	ShadowTLS      bool   `json:"shadow_tls"`
	ShadowPassword string `json:"shadow_password"`
	ShadowHost     string `json:"shadow_host"`
	Revision       int64  `json:"revision"`
}

func (a Assignment) validate(c Config) error {
	if a.ID < 1 || a.NodeID < 1 || a.UserID < 1 || a.Revision < 1 || a.Port < c.PublicStart || a.Port > c.PublicEnd || a.BackendPort < c.BackendStart || a.BackendPort > c.BackendEnd || !safeKey.MatchString(a.PSK) {
		return errors.New("invalid assignment")
	}
	if a.Version < 4 || a.Version > 6 || a.Mode != "default" && a.Mode != "unshaped" || a.Version != 6 && a.Mode != "default" {
		return errors.New("invalid Snell version/mode")
	}
	if a.ShadowTLS && (!safeKey.MatchString(a.ShadowPassword) || !hostname.MatchString(a.ShadowHost) || !strings.Contains(a.ShadowHost, ".") || net.ParseIP(a.ShadowHost) != nil) {
		return errors.New("invalid ShadowTLS parameters")
	}
	return nil
}
func validateSnapshot(c Config, as []Assignment) error {
	if len(as) > maxInstances {
		return errors.New("too many assignments")
	}
	ids := map[int64]bool{}
	ports := map[int]bool{}
	for _, a := range as {
		if e := a.validate(c); e != nil {
			return e
		}
		if ids[a.ID] || ports[a.Port] || ports[a.BackendPort] {
			return errors.New("duplicate assignment/port")
		}
		ids[a.ID] = true
		ports[a.Port] = true
		ports[a.BackendPort] = true
	}
	return nil
}
func (a Assignment) snellConfig() string {
	addr := fmt.Sprintf("0.0.0.0:%d", a.Port)
	if a.ShadowTLS {
		addr = fmt.Sprintf("127.0.0.1:%d", a.BackendPort)
	}
	out := fmt.Sprintf("[snell-server]\nlisten = %s\npsk = %s\n", addr, a.PSK)
	if a.Version == 6 {
		out += fmt.Sprintf("mode = %s\ndns-ip-preference = ipv4-only\n", a.Mode)
	} else {
		out += "ipv6 = false\n"
	}
	return out
}

type Report struct {
	ID       int64  `json:"id"`
	Revision int64  `json:"revision"`
	Ready    bool   `json:"ready"`
	Up       uint64 `json:"up"`
	Down     uint64 `json:"down"`
	Fault    string `json:"fault"`
}
type Snapshot struct {
	LeaseSeconds int          `json:"lease_seconds"`
	Assignments  []Assignment `json:"assignments"`
}
type Record struct {
	Assignment Assignment `json:"assignment"`
	Ready      bool       `json:"ready"`
	Metering   bool       `json:"metering"`
	Blocked    bool       `json:"blocked"`
	Fault      string     `json:"fault"`
	BootID     string     `json:"boot_id"`
	RawUp      uint64     `json:"raw_up"`
	RawDown    uint64     `json:"raw_down"`
	Up         uint64     `json:"up"`
	Down       uint64     `json:"down"`
}
type State struct {
	AgentID    int64             `json:"agent_id"`
	PanelURL   string            `json:"panel_url"`
	Records    map[int64]*Record `json:"records"`
	LastSync   time.Time         `json:"last_sync"`
	LeaseUntil time.Time         `json:"lease_until"`
}

func readState(path string) (State, error) {
	s := State{Records: map[int64]*Record{}}
	b, e := os.ReadFile(path)
	if os.IsNotExist(e) {
		return s, nil
	}
	if e != nil {
		return s, e
	}
	if e = json.Unmarshal(b, &s); e != nil || s.Records == nil {
		return s, errors.New("invalid state file")
	}
	return s, nil
}
func atomicWrite(path string, b []byte, mode os.FileMode) error {
	f, e := os.CreateTemp(filepath.Dir(path), ".xse-")
	if e != nil {
		return e
	}
	defer os.Remove(f.Name())
	defer f.Close()
	if e = f.Chmod(mode); e != nil {
		return e
	}
	if _, e = f.Write(b); e != nil {
		return e
	}
	if e = f.Sync(); e != nil {
		return e
	}
	if e = f.Close(); e != nil {
		return e
	}
	if e = os.Rename(f.Name(), path); e != nil {
		return e
	}
	d, e := os.Open(filepath.Dir(path))
	if e != nil {
		return e
	}
	defer d.Close()
	return d.Sync()
}
func saveState(path string, s State) error {
	b, e := json.Marshal(s)
	if e != nil {
		return e
	}
	return atomicWrite(path, b, 0600)
}
func advance(r *Record, boot string, u, d uint64) error {
	if boot == "" {
		return errors.New("missing boot identity")
	}
	if r.BootID != boot {
		r.RawUp = 0
		r.RawDown = 0
		r.BootID = boot
	}
	if u < r.RawUp || d < r.RawDown {
		return errors.New("counter decreased within boot; manual reconciliation required")
	}
	du, dd := u-r.RawUp, d-r.RawDown
	const max = uint64(1 << 62)
	if r.Up > max || r.Down > max || du > max-r.Up || dd > max-r.Down {
		return errors.New("counter overflow")
	}
	r.Up += du
	r.Down += dd
	r.RawUp = u
	r.RawDown = d
	return nil
}
