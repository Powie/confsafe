package app

import (
	"bytes"
	"encoding/base64"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"runtime"
	"strings"
	"testing"
)

const testToken = "cmp-test-token-value"

// fakeServer mimics the CONFSAFE API for project "acme.foo" with default environment "dev".
func fakeServer(t *testing.T) *httptest.Server {
	t.Helper()

	objects := map[string]map[string]any{
		"acme.foo.ADMIN_USER": {"type": "secret", "content": "s3cret", "version": 2},
		"acme.foo.envfile":    {"type": "config_file", "content": "USER=##ADMIN_USER##\nURL=##URL##\nOLD=##OLD##\nX=##MISSING##\n", "version": 1},
		"acme.foo.cert":       {"type": "binary", "content": base64.StdEncoding.EncodeToString([]byte{0, 1, 2, 255}), "encoding": "base64", "version": 1},
		"acme.foo.DB": {"type": "secret_list", "content": "HOST=db.local\nPASSWORD='p a ss'\n", "version": 1,
			"values": map[string]string{"HOST": "db.local", "PASSWORD": "p a ss"}},
	}

	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")

		if r.Header.Get("Authorization") != "Bearer "+testToken {
			w.WriteHeader(http.StatusUnauthorized)
			json.NewEncoder(w).Encode(map[string]any{"error": map[string]string{"code": "invalid_token", "message": "The API token is invalid."}})
			return
		}

		path := strings.TrimPrefix(r.URL.Path, "/api/v1/")

		switch {
		case path == "projects/acme.foo/values":
			if r.URL.Query().Get("env") != "dev" {
				t.Errorf("values requested for env %q, want dev", r.URL.Query().Get("env"))
			}
			json.NewEncoder(w).Encode(map[string]any{
				"organization": "acme", "project": "foo", "environment": "dev",
				"values":  map[string]string{"ADMIN_USER": "s3cret", "URL": "https://example.test"},
				"skipped": []map[string]string{{"name": "OLD", "reason": "object_expired"}},
			})
		case strings.HasPrefix(path, "objects/"):
			address := strings.TrimPrefix(path, "objects/")
			if address == "acme.foo.EXPIRED" {
				w.WriteHeader(http.StatusConflict)
				json.NewEncoder(w).Encode(map[string]any{"error": map[string]string{"code": "object_expired", "message": "The object has expired."}})
				return
			}
			object, ok := objects[address]
			if !ok || r.URL.Query().Get("version") == "9" {
				w.WriteHeader(http.StatusNotFound)
				json.NewEncoder(w).Encode(map[string]any{"error": map[string]string{"code": "object_not_found", "message": "The object does not exist."}})
				return
			}
			encoding := "utf-8"
			if e, ok := object["encoding"]; ok {
				encoding = e.(string)
			}
			json.NewEncoder(w).Encode(map[string]any{
				"address": address, "organization": "acme", "project": "foo", "environment": "dev", "type": object["type"],
				"version": object["version"], "encoding": encoding, "content": object["content"], "values": object["values"],
			})
		default:
			w.WriteHeader(http.StatusInternalServerError)
		}
	}))
	t.Cleanup(server.Close)

	return server
}

func run(t *testing.T, server *httptest.Server, args ...string) (int, string, string) {
	t.Helper()

	var stdout, stderr bytes.Buffer
	env := map[string]string{EnvURL: server.URL, EnvToken: testToken}
	code := Run(args, &stdout, &stderr, func(key string) string { return env[key] }, "test")

	if strings.Contains(stderr.String(), testToken) {
		t.Fatalf("stderr leaks the token: %q", stderr.String())
	}

	return code, stdout.String(), stderr.String()
}

func TestGetPrintsTheValueExactly(t *testing.T) {
	code, stdout, _ := run(t, fakeServer(t), "get", "acme.foo.ADMIN_USER")

	if code != ExitOK || stdout != "s3cret" {
		t.Fatalf("got code %d, stdout %q", code, stdout)
	}
}

func TestGetRejectsBinaries(t *testing.T) {
	code, stdout, stderr := run(t, fakeServer(t), "get", "acme.foo.cert")

	if code != ExitUsage || stdout != "" || !strings.Contains(stderr, "confsafe file") {
		t.Fatalf("got code %d, stdout %q, stderr %q", code, stdout, stderr)
	}
}

func TestExitCodesFollowAPIErrors(t *testing.T) {
	server := fakeServer(t)

	cases := map[string]struct {
		args []string
		want int
	}{
		"not found":          {[]string{"get", "acme.foo.NOPE"}, ExitNotFound},
		"missing version":    {[]string{"get", "acme.foo.ADMIN_USER", "-v", "9"}, ExitNotFound},
		"expired":            {[]string{"get", "acme.foo.EXPIRED"}, ExitInvalid},
		"invalid token":      {[]string{"get", "acme.foo.ADMIN_USER", "-t", "cmp-wrong"}, ExitAuth},
		"server unreachable": {[]string{"get", "acme.foo.ADMIN_USER", "-f", "http://127.0.0.1:1"}, ExitUnavailable},
		"server error":       {[]string{"get", "acme.foo.ADMIN_USER", "-f", server.URL + "/broken"}, ExitUnavailable},
	}

	for name, tc := range cases {
		t.Run(name, func(t *testing.T) {
			if code, _, stderr := run(t, server, tc.args...); code != tc.want {
				t.Fatalf("got code %d, want %d (stderr %q)", code, tc.want, stderr)
			}
		})
	}
}

func TestFileWritesContentWithRestrictedPermissions(t *testing.T) {
	target := filepath.Join(t.TempDir(), "cert.p12")

	code, _, stderr := run(t, fakeServer(t), "file", "acme.foo.cert", target)
	if code != ExitOK {
		t.Fatalf("got code %d, stderr %q", code, stderr)
	}

	data, err := os.ReadFile(target)
	if err != nil || !bytes.Equal(data, []byte{0, 1, 2, 255}) {
		t.Fatalf("got %v, %v", data, err)
	}

	if runtime.GOOS != "windows" {
		if info, _ := os.Stat(target); info.Mode().Perm() != 0o600 {
			t.Fatalf("got mode %v, want 0600", info.Mode().Perm())
		}
	}
}

func TestFileFailsForMissingDirectory(t *testing.T) {
	target := filepath.Join(t.TempDir(), "missing", "out.env")

	if code, _, _ := run(t, fakeServer(t), "file", "acme.foo.envfile", target); code != ExitWrite {
		t.Fatalf("got code %d, want %d", code, ExitWrite)
	}
}

func TestParseReplacesPlaceholdersAndReportsTheRest(t *testing.T) {
	target := filepath.Join(t.TempDir(), ".env")

	code, _, stderr := run(t, fakeServer(t), "parse", "acme.foo.envfile", target)
	if code != ExitOK {
		t.Fatalf("got code %d, stderr %q", code, stderr)
	}

	data, _ := os.ReadFile(target)
	want := "USER=s3cret\nURL=https://example.test\nOLD=##OLD##\nX=##MISSING##\n"
	if string(data) != want {
		t.Fatalf("got %q, want %q", data, want)
	}

	if !strings.Contains(stderr, "##OLD## left unchanged (object_expired)") || !strings.Contains(stderr, "##MISSING## left unchanged") {
		t.Fatalf("missing warnings in %q", stderr)
	}
	if strings.Contains(stderr, "s3cret") {
		t.Fatalf("stderr leaks a secret value: %q", stderr)
	}
}

func TestParseStrictFailsOnUnresolvedPlaceholders(t *testing.T) {
	target := filepath.Join(t.TempDir(), ".env")

	if code, _, _ := run(t, fakeServer(t), "parse", "acme.foo.envfile", target, "--strict"); code != ExitUnresolved {
		t.Fatalf("got code %d, want %d", code, ExitUnresolved)
	}
}

func TestServerURLMustBeHTTP(t *testing.T) {
	if code, _, _ := run(t, fakeServer(t), "get", "acme.foo.ADMIN_USER", "-f", "ftp://example.test"); code != ExitUsage {
		t.Fatalf("got code %d, want %d", code, ExitUsage)
	}
}

func TestGetPrintsAListAsWritten(t *testing.T) {
	code, stdout, _ := run(t, fakeServer(t), "get", "acme.foo.DB")

	if code != ExitOK || stdout != "HOST=db.local\nPASSWORD='p a ss'\n" {
		t.Fatalf("got code %d, stdout %q", code, stdout)
	}
}

func TestGetKeyPrintsOneListEntry(t *testing.T) {
	code, stdout, _ := run(t, fakeServer(t), "get", "acme.foo.DB", "--key", "PASSWORD")

	if code != ExitOK || stdout != "p a ss" {
		t.Fatalf("got code %d, stdout %q", code, stdout)
	}
}

func TestGetKeyFailsForAnUnknownKey(t *testing.T) {
	code, stdout, stderr := run(t, fakeServer(t), "get", "acme.foo.DB", "-k", "USER")

	if code != ExitNotFound || stdout != "" || !strings.Contains(stderr, `no key "USER"`) {
		t.Fatalf("got code %d, stdout %q, stderr %q", code, stdout, stderr)
	}
}

func TestGetKeyNeedsAList(t *testing.T) {
	code, stdout, stderr := run(t, fakeServer(t), "get", "acme.foo.ADMIN_USER", "--key", "X")

	if code != ExitUsage || stdout != "" || !strings.Contains(stderr, "not a parameter or secret list") {
		t.Fatalf("got code %d, stdout %q, stderr %q", code, stdout, stderr)
	}
}

func TestKeyIsOnlyAcceptedByGet(t *testing.T) {
	code, _, stderr := run(t, fakeServer(t), "file", "acme.foo.DB", filepath.Join(t.TempDir(), "out"), "--key", "HOST")

	if code != ExitUsage || !strings.Contains(stderr, "only supported by get") {
		t.Fatalf("got code %d, stderr %q", code, stderr)
	}
}
