# CONFSAFE

Secure storage and management for application configuration and secrets.

## Local development

Requirements: Docker Desktop with Docker Compose.

1. Start the development stack from the repository root. The app container creates `app/.env` from the example and generates a local key on first start:

   ```powershell
   docker compose up --build
   ```

2. In another terminal, run the database migrations:

   ```powershell
   docker compose exec app php artisan migrate
   ```

3. Create the initial super admin (password: at least 16 characters):

   ```powershell
   docker compose exec app php artisan confsafe:create-super-admin
   ```

The Laravel app is served at <http://localhost:8081>, and the Vite development server is available on port `5173`.
After creating the admin account, open <http://localhost:8081> to sign in.
Mailpit captures outgoing development email. Open <http://localhost:8029> to view messages; Laravel sends to Mailpit over the internal Compose network.
phpMyAdmin is available at <http://localhost:8082>. Sign in with the MariaDB credentials from `compose.yaml` (`confsafe` / `confsafe-dev-only`). It is bound to localhost only.

MariaDB is reachable only inside the Compose network. Development database passwords in `compose.yaml` are for local use only and must never be reused in deployed environments.

The app container reports healthy once `/up` responds; the queue worker waits for it. `/up` fails while `CONFSAFE_MASTER_KEY` is missing or invalid. In development the entrypoint generates one into `app/.env`; in production generate it with `php artisan confsafe:generate-master-key` and keep it separate from database backups.

## Background jobs and mail

Besides the web app, the stack runs a `queue` worker (mails, notifications) and a `scheduler` (`php artisan schedule:work`). In production, run `php artisan schedule:run` every minute (cron) and a queue worker.

Scheduled tasks:

- `confsafe:notify-expiring` (hourly): notifies active project admins (or, if a project has none, the owners of its organization, otherwise all super admins) by mail and in the app bell when a secret, key or secret list reaches 14 days, 1 day and 0 days before `valid_until`. Each notice is sent once; changing `valid_until` starts over. Super admins change the thresholds on the settings page (`/settings`); `expiry_notice_days` in `config/confsafe.php` is the default.
- `model:prune` (hourly): deletes expired one-time share links including their encrypted content.
- Heartbeats: the scheduler records a timestamp every minute and dispatches a `QueueHeartbeat` job every five minutes. The settings page shows both, so a stopped scheduler or queue worker is visible.

Mail is configured with the usual Laravel variables (`MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`). In development all mail goes to Mailpit. Mails never contain object content.

## Settings

Super admins find system-wide settings at `/settings`: expiry notice days, default and maximum API token lifetime, API requests per minute and token, maximum size of binary files (at most 8 MB, the PHP upload limit of the image) and the longest validity of one-time links. Settings are stored in the database; values never saved fall back to `config/confsafe.php`. Changes are recorded in the security log. The page also shows a system status (version, master key, scheduler, queue, mail, database) and can send a test mail.

## Login with GitLab

Users can sign in with their GitLab account instead of a password. Only existing, active CONFSAFE accounts can log in this way: the first GitLab login is matched by email address and then linked to the account. GitLab never creates accounts in CONFSAFE.

1. In your GitLab (e.g. `https://gitlab.example.com`), create an application: **Admin area > Applications > Add new application** (instance-wide), or **User settings > Applications** for a personal one.
   - Name: `CONFSAFE`
   - Redirect URI: `<APP_URL>/oauth/callback/gitlab`, e.g. `https://confsafe.example.com/oauth/callback/gitlab`
   - Trusted: yes (instance-wide only; skips the consent screen)
   - Confidential: yes
   - Scopes: `read_user`
2. Put the values into the CONFSAFE `.env` (`app/.env` locally, `deploy/.env` in production):

   ```dotenv
   GITLAB_HOST=https://gitlab.example.com
   GITLAB_CLIENT_ID=<Application ID>
   GITLAB_CLIENT_SECRET=<Secret>
   ```

3. Restart the containers (`docker compose up -d`). The login page now shows a **GitLab** button.
4. Make sure every user exists in CONFSAFE (**Users**) with the same email address as the primary email of their GitLab account.

The login is rejected if no matching active account exists, and recorded in the security log. GitHub works the same way with `GITHUB_CLIENT_ID` and `GITHUB_CLIENT_SECRET` (callback `/oauth/callback/github`).

## API

Read-only API for pipelines and the CLI. Create a token on a project page (tab "API tokens"); it is shown only once.

| Request | Returns |
| --- | --- |
| `GET /api/v1/token` | Project, environment and expiry of the token |
| `GET /api/v1/objects/{org.project[.env].name}?env=&version=` | One object; an environment value wins over the project-wide one |
| `GET /api/v1/objects/{address}/versions` | Version metadata, no content |
| `GET /api/v1/projects/{org.project}/values?env=` | All valid secrets, parameters and list entries (as `LIST_KEY`), merged, for `confsafe parse` |

Addresses start with the organization's short key (at most 5 characters), e.g. `acme.shop.test.ADMIN_USER`. Send the token as `Authorization: Bearer <token>`. Errors look like `{"error": {"code": "object_expired", "message": "..."}}`. Every request is recorded in the project's API access log, without content.

```bash
curl -H "Authorization: Bearer $CONFSAFE_TOKEN" http://localhost:8081/api/v1/objects/acme.foo.dev.ADMIN_USER
```

## CLI

The Go CLI lives in `cli/`. Go does not need to be installed locally; build and test it in a container:

```powershell
docker run --rm -v "${PWD}/cli:/src" -w /src golang:1.25-alpine sh -c "go test ./... && sh build.sh 0.1.0"
```

`build.sh` cross-compiles for Linux x64/ARM64, macOS x64/ARM64 and Windows x64 into `cli/dist/` and writes `SHA256SUMS`. The production image runs the same script and serves the result together with `install.sh` under `/cli/`.

The server URL and token are read from `CONFSAFE_URL` and `CONFSAFE_TOKEN`; `--from` and `--token` override them. Prefer the environment variables: command line arguments are visible to other processes.

```bash
ADMIN_USER=$(confsafe get acme.foo.dev.ADMIN_USER)        # value on stdout, diagnostics on stderr
confsafe get acme.foo.ADMIN_USER --env prod --version 3   # explicit environment and version
confsafe file acme.bar.cert ./cert.p12                    # write content to a file (mode 0600)
confsafe parse acme.bar.envfile ./.env --env dev --strict # replace ##NAME## with secrets/parameters
confsafe get acme.foo.dev.DB                              # a parameter or secret list, as KEY=VALUE lines
confsafe get acme.foo.dev.DB --key PASSWORD               # one entry of a list
```

Parameter and secret lists keep several `KEY=VALUE` pairs (.env syntax) in one object, e.g. host, database, user and password of a database. `get` prints the content as entered; `--key` prints one entry (exit code 4 if the key does not exist). In `parse` the entries are available as `##LIST_KEY##`, e.g. `##DB_PASSWORD##`; a single object with the same name wins over a list entry.

`file` and `parse` write atomically (temporary file, then rename). `parse` leaves unknown or expired placeholders unchanged and reports them on stderr; `--strict` turns that into exit code 8.

| Exit code | Meaning |
| --- | --- |
| 0 | OK |
| 1 | Unexpected error |
| 2 | Invalid arguments, missing URL or token |
| 3 | Token missing, invalid, expired, revoked or not allowed |
| 4 | Object, environment or version not found |
| 5 | Object expired or not valid yet |
| 6 | Server unreachable, rate limited or failing |
| 7 | Target file could not be written |
| 8 | Unresolved placeholders (`parse --strict`) |

### Installing the CLI

Every CONFSAFE server serves the CLI matching its own version under `/cli/`: `confsafe-linux-amd64`, `confsafe-linux-arm64`, `confsafe-darwin-amd64`, `confsafe-darwin-arm64`, `confsafe-windows-amd64.exe` and `SHA256SUMS`. No access to a package registry is needed. On Linux and macOS the installer picks the right binary, checks its checksum and installs it to `/usr/local/bin` (set `INSTALL_DIR`, e.g. `$HOME/bin`, when not running as root). It needs `curl` or `wget`. The local development stack does not serve `/cli/`; build the CLI with `build.sh` there.

```bash
curl -fsSL "$CONFSAFE_URL/cli/install.sh" | sh
```

GitLab CI example: store `CONFSAFE_URL` and `CONFSAFE_TOKEN` (a project token limited to the environment) as protected, masked CI/CD variables.

```yaml
deploy:
  script:
    - curl -fsSL "$CONFSAFE_URL/cli/install.sh" | sh
    - confsafe parse myapp.envfile .env --env prod --strict
    - export DB_PASSWORD="$(confsafe get myapp.prod.DB_PASSWORD)"
```

Stop the stack with `docker compose down`. To also remove the local database and dependency volumes, use `docker compose down --volumes`.

## Production

The production image (`docker/Dockerfile`, published as `ghcr.io/powie/confsafe:<version>`), a compose example (`deploy/`) and the pipeline (`.github/workflows/`: tests and image builds on `dev`/`test`, releases by tagging `vX.Y.Z` on `main`) are described in [docs/betrieb.md](docs/betrieb.md), together with upgrade, backup/restore, master key rotation and emergency procedures.

## Security

Please report vulnerabilities privately, see [SECURITY.md](SECURITY.md).

## License

The server (everything outside `cli/`) is licensed under the [GNU Affero General Public License v3.0 or later](LICENSE). If you run a modified version for others, you must offer them its source code; set `CONFSAFE_SOURCE_URL` so the link in the footer points to it.

The CLI in `cli/` is licensed under the [Apache License 2.0](cli/LICENSE), so it can be used in any pipeline or tool.

