package main

import (
	"bytes"
	"context"
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"os"
	"strings"
	"time"
)

type client struct {
	c     Config
	h     *http.Client
	token string
}

func newClient(c Config, token string) *client {
	return &client{c: c, token: token, h: &http.Client{Timeout: 20 * time.Second, CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}}
}
func (p *client) post(ctx context.Context, action string, body any, out any) error {
	b, e := json.Marshal(body)
	if e != nil {
		return e
	}
	r, e := http.NewRequestWithContext(ctx, http.MethodPost, strings.TrimRight(p.c.PanelURL, "/")+"/api/v2/server/snell/"+action, bytes.NewReader(b))
	if e != nil {
		return e
	}
	r.Header.Set("Authorization", "Bearer "+p.token)
	r.Header.Set("Content-Type", "application/json")
	r.Header.Set("Accept", "application/json")
	res, e := p.h.Do(r)
	if e != nil {
		return e
	}
	defer res.Body.Close()
	if res.StatusCode != 200 {
		return fmt.Errorf("panel %s HTTP %d", action, res.StatusCode)
	}
	raw, e := io.ReadAll(io.LimitReader(res.Body, 16<<20))
	if e != nil {
		return e
	}
	if e = json.Unmarshal(raw, out); e != nil {
		return errors.New("invalid panel JSON")
	}
	return nil
}
func readSecret(path string) (string, error) {
	fi, e := os.Stat(path)
	if e != nil {
		return "", e
	}
	if fi.Mode().Perm()&0077 != 0 {
		return "", errors.New("secret file must be mode 0600")
	}
	b, e := os.ReadFile(path)
	if e != nil {
		return "", e
	}
	v := strings.TrimSpace(string(b))
	if len(v) != 64 {
		return "", errors.New("secret must be 64 hex characters")
	}
	if _, e = hex.DecodeString(v); e != nil {
		return "", errors.New("invalid secret encoding")
	}
	return v, nil
}
func register(c Config) error {
	token, e := readSecret(c.TokenFile)
	if os.IsNotExist(e) {
		b := make([]byte, 32)
		if _, e = rand.Read(b); e != nil {
			return e
		}
		token = hex.EncodeToString(b)
		if e = atomicWrite(c.TokenFile, []byte(token+"\n"), 0600); e != nil {
			return e
		}
	} else if e != nil {
		return e
	}
	enroll, e := readSecret(c.EnrollmentFile)
	if e != nil {
		return e
	}
	p := newClient(c, token)
	var out struct {
		OK bool `json:"ok"`
	}
	e = p.post(context.Background(), "register", map[string]any{"agent_id": c.AgentID, "enrollment_token": enroll, "token": token, "public_start": c.PublicStart, "public_end": c.PublicEnd, "backend_start": c.BackendStart, "backend_end": c.BackendEnd}, &out)
	if e != nil {
		return e
	}
	if !out.OK {
		return errors.New("registration not accepted")
	}
	return os.Remove(c.EnrollmentFile)
}
func (p *client) sync(ctx context.Context, reports []Report, versions []int) (Snapshot, error) {
	var s Snapshot
	e := p.post(ctx, "sync", map[string]any{"agent_id": p.c.AgentID, "reports": reports, "versions": versions, "agent_version": version}, &s)
	if e != nil {
		return s, e
	}
	if s.Assignments == nil || s.LeaseSeconds < 60 || s.LeaseSeconds > 300 {
		return s, errors.New("invalid snapshot/lease")
	}
	return s, validateSnapshot(p.c, s.Assignments)
}
