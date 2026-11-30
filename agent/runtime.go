package main

import (
	"bytes"
	"encoding/json"
	"errors"
	"fmt"
	"net"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"syscall"
	"time"
)

const runtimeRoot = "/etc/xboard-snell-agent/instances"

func unit(kind string, id int64) string { return fmt.Sprintf("xse-%s@%d.service", kind, id) }
func ctl(action, kind string, id int64) error {
	_, e := runCmd("systemctl", action, unit(kind, id))
	return e
}
func active(kind string, id int64) bool { return ctl("is-active", kind, id) == nil }
func stop(a Assignment) error {
	e1 := ctl("stop", "stls", a.ID)
	e2 := ctl("stop", "snell", a.ID)
	if e1 != nil || e2 != nil || active("snell", a.ID) || active("stls", a.ID) {
		return errors.New("failed to stop owned services")
	}
	return nil
}
func fileDir(id int64) string { return filepath.Join(runtimeRoot, strconv.FormatInt(id, 10)) }
func freePort(p int) bool {
	l, e := net.Listen("tcp4", fmt.Sprintf("0.0.0.0:%d", p))
	if e != nil {
		return false
	}
	l.Close()
	return true
}
func isExecutable(p string) bool {
	f, e := os.Stat(p)
	return e == nil && f.Mode().IsRegular() && f.Mode().Perm()&0111 != 0
}
func installed(c Config) []int {
	v := []int{}
	for i := 4; i <= 6; i++ {
		if isExecutable(c.Binaries[strconv.Itoa(i)]) {
			v = append(v, i)
		}
	}
	return v
}

type serviceConfig struct {
	Assignment   Assignment `json:"assignment"`
	Binary       string     `json:"binary"`
	ShadowBinary string     `json:"shadow_binary"`
}

func writeRuntime(c Config, a Assignment) error {
	path := fileDir(a.ID)
	if e := os.MkdirAll(path, 0750); e != nil {
		return e
	}
	// root owns files; the dedicated service group may read, not write.
	if _, e := runCmd("chgrp", "xboard-snell", path); e != nil {
		return e
	}
	if e := os.Chmod(path, 0750); e != nil {
		return e
	}
	spec := serviceConfig{a, c.Binaries[strconv.Itoa(a.Version)], c.ShadowTLSBinary}
	b, e := json.Marshal(spec)
	if e != nil {
		return e
	}
	for name, data := range map[string][]byte{"runtime.json": b, "snell.conf": []byte(a.snellConfig())} {
		p := filepath.Join(path, name)
		if e := atomicWrite(p, data, 0640); e != nil {
			return e
		}
		if _, e := runCmd("chgrp", "xboard-snell", p); e != nil {
			return e
		}
	}
	return nil
}
func launch(kind string, id int64) error {
	dir := fileDir(id)
	b, e := os.ReadFile(filepath.Join(dir, "runtime.json"))
	if e != nil {
		return e
	}
	var s serviceConfig
	if e = json.Unmarshal(b, &s); e != nil {
		return e
	}
	a := s.Assignment
	if a.ID != id {
		return errors.New("instance identity mismatch")
	}
	path := s.Binary
	args := []string{path, "-c", filepath.Join(dir, "snell.conf")}
	if kind == "stls" {
		if !a.ShadowTLS {
			return errors.New("ShadowTLS disabled")
		}
		path = s.ShadowBinary
		args = []string{path, "--v3", "server", "--listen", fmt.Sprintf("0.0.0.0:%d", a.Port), "--server", fmt.Sprintf("127.0.0.1:%d", a.BackendPort), "--tls", a.ShadowHost + ":443", "--password", a.ShadowPassword}
	}
	if !filepath.IsAbs(path) || !isExecutable(path) {
		return errors.New("binary missing")
	}
	return syscall.Exec(path, args, os.Environ())
}
func listenerOwned(kind string, id int64, port int) bool {
	b, e := runCmd("systemctl", "show", "-p", "MainPID", "--value", unit(kind, id))
	if e != nil {
		return false
	}
	pid := strings.TrimSpace(string(b))
	if pid == "0" || pid == "" {
		return false
	}
	b, e = runCmd("ss", "-H", "-lntp", "sport", "=", fmt.Sprintf(":%d", port))
	if e != nil {
		return false
	}
	return bytes.Contains(b, []byte("pid="+pid+","))
}
func healthy(a Assignment) bool {
	p := a.Port
	if a.ShadowTLS {
		p = a.BackendPort
	}
	return active("snell", a.ID) && listenerOwned("snell", a.ID, p) && (!a.ShadowTLS || active("stls", a.ID) && listenerOwned("stls", a.ID, a.Port))
}
func start(c Config, a Assignment) error {
	if !isExecutable(c.Binaries[strconv.Itoa(a.Version)]) || a.ShadowTLS && !isExecutable(c.ShadowTLSBinary) {
		return errors.New("configured binary not installed")
	}
	if active("snell", a.ID) || active("stls", a.ID) {
		if e := stop(a); e != nil {
			return e
		}
	}
	if !freePort(a.Port) || a.ShadowTLS && !freePort(a.BackendPort) {
		return errors.New("assigned port is occupied")
	}
	if e := writeRuntime(c, a); e != nil {
		return e
	}
	if e := ctl("start", "snell", a.ID); e != nil {
		_ = stop(a)
		return e
	}
	if a.ShadowTLS {
		if e := ctl("start", "stls", a.ID); e != nil {
			_ = stop(a)
			return e
		}
	}
	for i := 0; i < 6; i++ {
		if healthy(a) {
			return nil
		}
		time.Sleep(250 * time.Millisecond)
	}
	_ = stop(a)
	return errors.New("owned listener not verified")
}
