// Command confsafe reads objects from a CONFSAFE server for use in CI pipelines and scripts.
package main

import (
	"os"

	"github.com/powie/confsafe/cli/internal/app"
)

// version is set at build time via -ldflags "-X main.version=...".
var version = "dev"

func main() {
	os.Exit(app.Run(os.Args[1:], os.Stdout, os.Stderr, os.Getenv, version))
}
