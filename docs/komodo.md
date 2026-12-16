# Komodo integration

[Komodo](https://komo.do) deploys Docker Compose stacks on servers that run the Komodo Periphery agent. CONFSAFE can be the single place where the secrets of those stacks are kept: Komodo then stores only a CONFSAFE API token, and the stacks fetch their values when they are deployed.

There are two ways to connect them:

| | A: fetch at deploy time (recommended) | B: copy into Komodo variables |
| --- | --- | --- |
| Where secrets live | CONFSAFE, plus an env file on the target host | CONFSAFE and the Komodo database |
| What Komodo stores | one API token per project and environment | every secret, as a secret variable |
| Needs on the host | the `confsafe` CLI | nothing |
| Freshness | read on every deploy | as fresh as the last sync |
| Expiry, versions, API access log | fully in CONFSAFE | only for the sync itself |

The CONFSAFE side (API, CLI, tokens) is described in the [README](../README.md#api). Komodo field and API names below refer to the Komodo documentation; check them against the Komodo version you run.

## Prepare CONFSAFE

1. Create the secrets and parameters in the project, e.g. `acme.shop` with the environment `prod`. Lists work too: their entries are available as `##LIST_KEY##`.
2. Create an API token on the project page (tab "API tokens"):
   - limited to one environment (`prod`), so a stack can never read another environment,
   - with an expiry date you will actually renew; CONFSAFE notifies before it runs out,
   - one token per project and environment, not one for everything.
3. For way A, store an env file template as a config file in the project, e.g. `acme.shop.envfile`:

   ```dotenv
   DB_HOST=##DB_HOST##
   DB_PASSWORD=##DB_PASSWORD##
   MAIL_PASSWORD=##MAIL_PASSWORD##
   ```

## Prepare Komodo

Create two Komodo variables (Settings > Variables):

| Name | Value | Secret |
| --- | --- | --- |
| `CONFSAFE_URL` | `https://confsafe.example.com` | no |
| `CONFSAFE_SHOP_PROD_TOKEN` | the token from step 2 | yes |

Komodo replaces `[[NAME]]` with the variable's value in stack environments and commands, and hides secret variables in logs and the UI.

## A: fetch at deploy time

Install the CLI once on every server that runs the stack. Every CONFSAFE server serves the CLI matching its own version, with checksums:

```bash
curl -fsSL "https://confsafe.example.com/cli/install.sh" | sh
```

In the stack, set the **Pre Deploy** command. It runs on the server, in the stack's run directory, before `docker compose up`:

```bash
CONFSAFE_URL=[[CONFSAFE_URL]] CONFSAFE_TOKEN=[[CONFSAFE_SHOP_PROD_TOKEN]] \
  confsafe parse acme.shop.envfile ./confsafe.env --env prod --strict
```

Reference the file in the compose file:

```yaml
services:
  app:
    image: registry.example.com/shop:1.4.2
    env_file:
      - confsafe.env
```

Notes:

- Write to a file of its own (`confsafe.env`), not `.env`: Komodo writes the stack's environment to its env file (`.env` by default) and could overwrite it.
- `--strict` makes the deploy fail (exit code 8) if a placeholder cannot be resolved, e.g. because a secret has expired. Without it, the stack would start with a literal `##NAME##` as value. Other exit codes are listed in the [README](../README.md#cli); 3 means the token is invalid or expired.
- `confsafe parse` writes the file atomically with mode `0600`.
- If the stack comes from a Git repository, add `confsafe.env` to its `.gitignore`.
- Optional: Compose reads `env_file` only when it creates the containers, so a **Post Deploy** command `rm -f confsafe.env` keeps the values off the disk between deploys. Every deploy through Komodo runs the pre deploy command again; a manual `docker compose up` on the host does not.
- Single values work too, e.g. to write a certificate: `confsafe file acme.shop.prod.TLS_CERT ./certs/tls.p12`.

## B: copy into Komodo variables

Use this when the CLI cannot be installed on the servers. A Komodo Action (TypeScript, run by Komodo Core) reads all values of a project environment from the CONFSAFE API and creates or updates one secret Komodo variable per value. Give the action a schedule (e.g. hourly) so changes in CONFSAFE arrive in Komodo.

```ts
// Komodo Action: sync acme.shop (prod) from CONFSAFE into Komodo variables.
const CONFSAFE_URL = "[[CONFSAFE_URL]]";
const TOKEN = "[[CONFSAFE_SHOP_PROD_TOKEN]]";
const PROJECT = "acme.shop";
const ENV = "prod";
const PREFIX = "SHOP_PROD_"; // Komodo variables are global: one prefix per project and environment

const response = await fetch(
  `${CONFSAFE_URL}/api/v1/projects/${PROJECT}/values?env=${ENV}`,
  { headers: { Authorization: `Bearer ${TOKEN}`, Accept: "application/json" } },
);
if (!response.ok) {
  throw new Error(`CONFSAFE answered ${response.status}: ${await response.text()}`);
}
const { values, skipped } = await response.json();

const existing = new Set(
  (await komodo.read("ListVariables", {})).map((variable) => variable.name),
);

for (const [key, value] of Object.entries(values as Record<string, string>)) {
  const name = PREFIX + key;
  if (existing.has(name)) {
    await komodo.write("UpdateVariableValue", { name, value });
  } else {
    await komodo.write("CreateVariable", {
      name,
      value,
      is_secret: true,
      description: `Synced from CONFSAFE ${PROJECT} (${ENV})`,
    });
  }
}

console.log(`Synced ${Object.keys(values).length} values, skipped: ${JSON.stringify(skipped)}`);
```

In the stack, use the variables as usual, e.g. `DB_PASSWORD=[[SHOP_PROD_DB_PASSWORD]]`, and redeploy after a sync to apply changed values.

Notes:

- The response of `GET /api/v1/projects/{org.project}/values` contains only valid values; expired or not yet valid objects are listed under `skipped`. The action does not delete Komodo variables whose secret was removed or expired in CONFSAFE; remove them by hand or extend the script.
- The values are then also stored in Komodo's database and visible to Komodo admins. Prefer way A when that matters.
- Every sync appears in the project's API access log in CONFSAFE.

## Token rotation

1. Create a new token in CONFSAFE.
2. Replace the value of the Komodo variable (`CONFSAFE_SHOP_PROD_TOKEN`).
3. Deploy once (way A) or run the action (way B) to check it.
4. Revoke the old token in CONFSAFE.
