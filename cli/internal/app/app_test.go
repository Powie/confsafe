package app

import (
	"bytes"
	"strings"
	"testing"
)

func env(values map[string]string) func(string) string {
	return func(key string) string { return values[key] }
}

func TestVersionPrintsBuildVersion(t *testing.T) {
	var stdout, stderr bytes.Buffer

	code := Run([]string{"version"}, &stdout, &stderr, env(nil), "1.2.3")

	if code != ExitOK || strings.TrimSpace(stdout.String()) != "1.2.3" {
		t.Fatalf("got code %d, stdout %q", code, stdout.String())
	}
}

func TestUnknownCommandIsUsageError(t *testing.T) {
	var stdout, stderr bytes.Buffer

	if code := Run([]string{"delete"}, &stdout, &stderr, env(nil), "dev"); code != ExitUsage {
		t.Fatalf("got code %d, want %d", code, ExitUsage)
	}
}

func TestFlagsOverrideEnvironment(t *testing.T) {
	var stderr bytes.Buffer
	getenv := env(map[string]string{EnvURL: "https://env.example", EnvToken: "env-token"})

	opts, err := parseOptions("get", []string{"acme.foo.ADMIN_USER", "-f", "https://flag.example", "--env=dev", "-v", "3"}, 1, getenv, &stderr)
	if err != nil {
		t.Fatal(err)
	}

	if opts.URL != "https://flag.example" || opts.Token != "env-token" || opts.Environment != "dev" || opts.Version != 3 || opts.Address != "acme.foo.ADMIN_USER" {
		t.Fatalf("unexpected options: %+v", opts)
	}
}

func TestMissingTokenIsUsageError(t *testing.T) {
	var stdout, stderr bytes.Buffer
	getenv := env(map[string]string{EnvURL: "https://env.example"})

	code := Run([]string{"get", "acme.foo.NAME"}, &stdout, &stderr, getenv, "dev")

	if code != ExitUsage || !strings.Contains(stderr.String(), EnvToken) {
		t.Fatalf("got code %d, stderr %q", code, stderr.String())
	}
}

func TestFileRequiresTarget(t *testing.T) {
	var stderr bytes.Buffer
	getenv := env(map[string]string{EnvURL: "https://env.example", EnvToken: "t"})

	if _, err := parseOptions("file", []string{"bar.envfile1"}, 2, getenv, &stderr); err == nil {
		t.Fatal("expected an error for a missing target")
	}
}
