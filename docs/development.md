# Local development

Requirements: Docker Desktop with Docker Compose.

## Start the stack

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

## Services

The Laravel app is served at <http://localhost:8081>, and the Vite development server is available on port `5173`.
After creating the admin account, open <http://localhost:8081> to sign in.
Mailpit captures outgoing development email. Open <http://localhost:8029> to view messages; Laravel sends to Mailpit over the internal Compose network.
phpMyAdmin is available at <http://localhost:8082>. Sign in with the MariaDB credentials from `compose.yaml` (`confsafe` / `confsafe-dev-only`). It is bound to localhost only.

MariaDB is reachable only inside the Compose network. Development database passwords in `compose.yaml` are for local use only and must never be reused in deployed environments.

Besides the web app, the stack runs a `queue` worker (mails, notifications) and a `scheduler` (`php artisan schedule:work`).

The app container reports healthy once `/up` responds; the queue worker waits for it. `/up` fails while `CONFSAFE_MASTER_KEY` is missing or invalid. In development the entrypoint generates one into `app/.env`; in production generate it with `php artisan confsafe:generate-master-key` and keep it separate from database backups.

Try the API against the local stack with a project token:

```bash
curl -H "Authorization: Bearer $CONFSAFE_TOKEN" http://localhost:8081/api/v1/objects/acme.foo.dev.ADMIN_USER
```

## CLI

Go does not need to be installed locally; build and test the CLI in a container:

```powershell
docker run --rm -v "${PWD}/cli:/src" -w /src golang:1.27-alpine sh -c "go test ./... && sh build.sh 0.1.0"
```

`build.sh` cross-compiles for Linux x64/ARM64, macOS x64/ARM64 and Windows x64 into `cli/dist/` and writes `SHA256SUMS`. The production image runs the same script and serves the result together with `install.sh` under `/cli/`. The local development stack does not serve `/cli/`; use the binaries from `cli/dist/` there.

## Stop the stack

Stop the stack with `docker compose down`. To also remove the local database and dependency volumes, use `docker compose down --volumes`.
