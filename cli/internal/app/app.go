// Package app implements the confsafe command line interface.
package app

import (
	"context"
	"errors"
	"flag"
	"fmt"
	"io"
	"strings"

	"github.com/powie/confsafe/cli/internal/client"
	"github.com/powie/confsafe/cli/internal/output"
	"github.com/powie/confsafe/cli/internal/placeholder"
)

// Exit codes returned by Run. They are part of the CLI contract for scripts.
const (
	ExitOK          = 0
	ExitError       = 1 // unexpected error
	ExitUsage       = 2 // invalid arguments or missing URL/token
	ExitAuth        = 3 // token missing, invalid, expired, revoked or not allowed
	ExitNotFound    = 4 // object, environment or version does not exist
	ExitInvalid     = 5 // object expired or not valid yet
	ExitUnavailable = 6 // server unreachable, rate limited or failing
	ExitWrite       = 7 // target file could not be written
	ExitUnresolved  = 8 // parse --strict: placeholders left unresolved
)

// Environment variables read when the corresponding flag is not given.
const (
	EnvURL   = "CONFSAFE_URL"
	EnvToken = "CONFSAFE_TOKEN"
)

const usage = `Usage:
  confsafe get   <address> [flags]            print the value to stdout
  confsafe file  <address> <target> [flags]   write the content to a file
  confsafe parse <address> <target> [flags]   write a config file with ##NAME## replaced
  confsafe version

Address: organization.project[.environment].object

Flags:
  -e, --env      environment (default: the project's default environment)
  -v, --version  object version (default: latest)
  -k, --key      get: print only this entry of a parameter or secret list
  -f, --from     server URL (overrides $CONFSAFE_URL)
  -t, --token    access token (overrides $CONFSAFE_TOKEN; prefer the variable,
                 command line arguments are visible to other processes)
      --strict   parse: fail with exit code 8 if placeholders remain

Exit codes:
  0 ok, 1 error, 2 usage, 3 token/access, 4 not found, 5 expired or not yet valid,
  6 server unavailable, 7 file write failed, 8 unresolved placeholders (--strict)
`

// Options holds the resolved settings for a command.
type Options struct {
	Address     string
	Target      string
	Environment string
	Version     int
	URL         string
	Token       string
	Strict      bool
	Key         string
}

// Run executes the CLI with the given arguments and returns the process exit code.
// Values go to stdout, diagnostics to stderr. Secret values never appear in diagnostics.
func Run(args []string, stdout, stderr io.Writer, getenv func(string) string, version string) int {
	if len(args) == 0 {
		fmt.Fprint(stderr, usage)
		return ExitUsage
	}

	command, rest := args[0], args[1:]

	switch command {
	case "version", "--version":
		fmt.Fprintln(stdout, version)
		return ExitOK
	case "help", "-h", "--help":
		fmt.Fprint(stdout, usage)
		return ExitOK
	case "get", "file", "parse":
	default:
		fmt.Fprintf(stderr, "confsafe: unknown command %q\n\n%s", command, usage)
		return ExitUsage
	}

	positionals := 1
	if command != "get" {
		positionals = 2
	}

	opts, err := parseOptions(command, rest, positionals, getenv, stderr)
	if err != nil {
		fmt.Fprintf(stderr, "confsafe: %v\n", err)
		return ExitUsage
	}

	api := client.New(opts.URL, opts.Token, "confsafe-cli/"+version)
	code, err := execute(context.Background(), command, opts, api, stdout, stderr)
	if err != nil {
		fmt.Fprintf(stderr, "confsafe %s: %v\n", command, err)
	}

	return code
}

func parseOptions(command string, args []string, positionals int, getenv func(string) string, stderr io.Writer) (Options, error) {
	var opts Options

	fs := flag.NewFlagSet(command, flag.ContinueOnError)
	fs.SetOutput(stderr)
	for _, name := range []string{"e", "env"} {
		fs.StringVar(&opts.Environment, name, "", "environment")
	}
	for _, name := range []string{"v", "version"} {
		fs.IntVar(&opts.Version, name, 0, "object version")
	}
	for _, name := range []string{"f", "from"} {
		fs.StringVar(&opts.URL, name, "", "server URL")
	}
	for _, name := range []string{"t", "token"} {
		fs.StringVar(&opts.Token, name, "", "access token")
	}
	for _, name := range []string{"k", "key"} {
		fs.StringVar(&opts.Key, name, "", "list entry")
	}
	fs.BoolVar(&opts.Strict, "strict", false, "fail on unresolved placeholders")

	// Allow flags before and after the positional arguments.
	var positional []string
	for {
		if err := fs.Parse(args); err != nil {
			return opts, err
		}
		if fs.NArg() == 0 {
			break
		}
		positional = append(positional, fs.Arg(0))
		args = fs.Args()[1:]
	}

	if len(positional) != positionals {
		return opts, fmt.Errorf("%s expects %d argument(s), got %d", command, positionals, len(positional))
	}

	opts.Address = positional[0]
	if positionals == 2 {
		opts.Target = positional[1]
	}

	if opts.Key != "" && command != "get" {
		return opts, errors.New("--key is only supported by get")
	}
	if opts.Version < 0 {
		return opts, errors.New("version must be a positive number")
	}
	if opts.URL == "" {
		opts.URL = getenv(EnvURL)
	}
	if opts.Token == "" {
		opts.Token = getenv(EnvToken)
	}
	if opts.URL == "" {
		return opts, fmt.Errorf("no server URL: use --from or set %s", EnvURL)
	}
	if !strings.HasPrefix(opts.URL, "http://") && !strings.HasPrefix(opts.URL, "https://") {
		return opts, errors.New("server URL must start with http:// or https://")
	}
	if opts.Token == "" {
		return opts, fmt.Errorf("no token: set %s or use --token", EnvToken)
	}

	return opts, nil
}

func execute(ctx context.Context, command string, opts Options, api *client.Client, stdout, stderr io.Writer) (int, error) {
	object, err := api.Object(ctx, opts.Address, opts.Environment, opts.Version)
	if err != nil {
		return exitCode(err), err
	}

	content, err := object.Bytes()
	if err != nil {
		return ExitError, fmt.Errorf("decoding content of %s: %w", object.Address, err)
	}

	switch command {
	case "get":
		if object.Type == "binary" {
			return ExitUsage, fmt.Errorf("%s is a binary file; use \"confsafe file\" instead", object.Address)
		}
		if opts.Key != "" {
			if object.Values == nil {
				return ExitUsage, fmt.Errorf("%s is not a parameter or secret list; --key needs a list", object.Address)
			}
			value, ok := object.Values[opts.Key]
			if !ok {
				return ExitNotFound, fmt.Errorf("%s has no key %q", object.Address, opts.Key)
			}
			content = []byte(value)
		}
		if _, err := stdout.Write(content); err != nil {
			return ExitError, err
		}

		return ExitOK, nil

	case "file":
		if err := output.WriteAtomic(opts.Target, content); err != nil {
			return ExitWrite, fmt.Errorf("writing %s: %w", opts.Target, err)
		}
		fmt.Fprintf(stderr, "confsafe: wrote %s (version %d) to %s\n", object.Address, object.Version, opts.Target)

		return ExitOK, nil

	default: // parse
		return parse(ctx, opts, api, object, string(content), stderr)
	}
}

func parse(ctx context.Context, opts Options, api *client.Client, object *client.Object, content string, stderr io.Writer) (int, error) {
	if object.Type == "binary" {
		return ExitUsage, fmt.Errorf("%s is a binary file and cannot be parsed", object.Address)
	}

	env := ""
	if object.Environment != nil {
		env = *object.Environment
	}

	values, err := api.Values(ctx, object.Organization+"."+object.Project, env)
	if err != nil {
		return exitCode(err), err
	}

	result, unresolved := placeholder.Replace(content, values.Values)

	if err := output.WriteAtomic(opts.Target, []byte(result)); err != nil {
		return ExitWrite, fmt.Errorf("writing %s: %w", opts.Target, err)
	}

	reasons := map[string]string{}
	for _, skipped := range values.Skipped {
		reasons[skipped.Name] = skipped.Reason
	}
	for _, name := range unresolved {
		if reason, ok := reasons[name]; ok {
			fmt.Fprintf(stderr, "confsafe: placeholder ##%s## left unchanged (%s)\n", name, reason)
		} else {
			fmt.Fprintf(stderr, "confsafe: placeholder ##%s## left unchanged (no such secret, parameter or list entry)\n", name)
		}
	}
	fmt.Fprintf(stderr, "confsafe: wrote %s (version %d) to %s\n", object.Address, object.Version, opts.Target)

	if opts.Strict && len(unresolved) > 0 {
		return ExitUnresolved, fmt.Errorf("%d placeholder(s) unresolved", len(unresolved))
	}

	return ExitOK, nil
}

// exitCode maps API and transport errors to the documented exit codes.
func exitCode(err error) int {
	var apiErr *client.APIError
	var transportErr *client.TransportError

	switch {
	case errors.As(err, &transportErr):
		return ExitUnavailable
	case errors.As(err, &apiErr):
		switch apiErr.Code {
		case "unauthenticated", "invalid_token", "token_expired", "token_revoked", "forbidden":
			return ExitAuth
		case "object_not_found", "environment_not_found", "version_not_found":
			return ExitNotFound
		case "object_expired", "object_not_yet_valid":
			return ExitInvalid
		case "invalid_address", "environment_mismatch", "invalid_version":
			return ExitUsage
		}
		if apiErr.Status == 401 || apiErr.Status == 403 {
			return ExitAuth
		}
		if apiErr.Status == 404 {
			return ExitNotFound
		}
	}

	return ExitError
}
