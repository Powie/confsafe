# Betrieb

Installation, Upgrade, Backup, Restore, Master-Key-Rotation und Notfallverfahren für einen selbst gehosteten CONFSAFE-Server. Die Abläufe für Backup/Restore und Rotation wurden mit dem Produktions-Image praktisch durchgespielt.

## Bestandteile

| Komponente | Zweck |
| --- | --- |
| Image `ghcr.io/powie/confsafe` | Ein Image für drei Rollen: `web` (Apache, Port 80), `queue` (Mails, Benachrichtigungen), `scheduler` (Ablauf-Hinweise, Aufräumen) |
| MariaDB 11.4 | Standard-Datenbank (andere Laravel-Datenbanken erst nach Kompatibilitätsprüfung) |
| Reverse Proxy | Terminiert TLS vor dem Container (z. B. Traefik, nginx, Caddy) |
| CLI `confsafe` | Liest Objekte in Pipelines über die Read-only-API |

Images werden mit Versionsnummer veröffentlicht (`ghcr.io/powie/confsafe:1.2.3`, Tag `v1.2.3` im Repository); `latest` ist nur eine bewegliche Markierung und sollte im Betrieb nicht verwendet werden.

## Schlüssel

| Variable | Zweck | Verlust |
| --- | --- | --- |
| `CONFSAFE_MASTER_KEY` | Verschlüsselt Secrets, Keys, Binärdateien und Einmal-Links | **Alle verschlüsselten Inhalte sind unwiederbringlich verloren.** |
| `APP_KEY` | Sessions, Cookies, Passkey-Benutzerkennungen | Alle Benutzer werden abgemeldet, registrierte Passkeys funktionieren nicht mehr |

Beide Schlüssel gehören in einen Secret-Store bzw. Passwort-Manager und werden **getrennt vom Datenbank-Backup** aufbewahrt. Ein Datenbank-Backup allein ist ohne Master Key wertlos, ein Master Key allein ebenso – das ist gewollt.

## Installation

1. Verzeichnis `deploy/` aus dem Repository auf den Server kopieren und `.env` aus `.env.example` anlegen.
2. Version festlegen (`CONFSAFE_VERSION`) und Schlüssel erzeugen:

   ```bash
   docker run --rm "$CONFSAFE_IMAGE:$CONFSAFE_VERSION" php -r 'echo "base64:".base64_encode(random_bytes(32)), PHP_EOL;'   # APP_KEY
   docker run --rm "$CONFSAFE_IMAGE:$CONFSAFE_VERSION" php artisan confsafe:generate-master-key                        # CONFSAFE_MASTER_KEY
   ```

3. `APP_URL` auf die öffentliche HTTPS-Adresse setzen. Passkeys sind an diese Domain gebunden; ein späterer Domainwechsel macht registrierte Passkeys ungültig.
4. Datenbank-Passwort, Mail-Server und ggf. GitLab/GitHub-Login eintragen, dann starten:

   ```bash
   docker compose up -d
   ```

   Mit `CONFSAFE_AUTO_MIGRATE=true` führt der Web-Container ausstehende Migrationen beim Start aus. Laufen mehrere Web-Container, migriert dank Lock nur einer; die anderen überspringen den Schritt.
5. Ersten Super Admin anlegen (Passwort mindestens 16 Zeichen, wird über stdin übergeben und erscheint nicht in der Prozessliste):

   ```bash
   docker compose exec -T app php artisan confsafe:create-super-admin --name="Admin" --email=admin@example.com --password-stdin
   ```

   Ohne `--password-stdin` fragt der Befehl interaktiv nach (`docker compose exec app ...`).
6. Reverse Proxy auf `127.0.0.1:8080` zeigen lassen und `TRUSTED_PROXIES` setzen (`*`, wenn nur der Proxy den Container erreicht).

Der Container meldet sich als `healthy`, sobald `/up` antwortet. `/up` schlägt fehl, wenn der Master Key fehlt oder ungültig ist.

## Upgrade

1. Release Notes lesen.
2. Backup erstellen (siehe unten).
3. `CONFSAFE_VERSION` in `.env` erhöhen und neu starten:

   ```bash
   docker compose pull && docker compose up -d
   ```

4. Prüfen: `docker compose ps` (alle `healthy`), Anmeldung in der UI, ein `confsafe get` aus einer Pipeline.

Rollback: alte Version eintragen und das vor dem Upgrade erstellte Backup zurückspielen, falls Migrationen gelaufen sind.

## Backup

Gesichert werden die Datenbank (regelmäßig, z. B. täglich) und – einmalig bzw. nach jeder Änderung – `APP_KEY` und `CONFSAFE_MASTER_KEY` an einem getrennten Ort.

```bash
docker compose exec -T db sh -c 'mariadb-dump --single-transaction --routines -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' \
  | gzip > "confsafe-$(date +%F).sql.gz"
```

Der Dump enthält Secrets nur verschlüsselt. Tokens sind nur als Hash gespeichert.

## Restore

Getestet: Stack inklusive Datenbank-Volume gelöscht, frisch gestartet, Dump eingespielt; alle Versionen waren danach über das CLI wieder lesbar. Mit einem falschen Master Key ist der Inhalt nicht lesbar.

```bash
docker compose down                 # bei komplettem Neuaufbau: down -v
docker compose up -d db
gunzip -c confsafe-2026-01-31.sql.gz \
  | docker compose exec -T db sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"'
docker compose up -d                # mit denselben APP_KEY und CONFSAFE_MASTER_KEY wie beim Backup
```

Danach eine Anmeldung und ein `confsafe get` prüfen. Tokens bleiben gültig, Einmal-Links ebenfalls (sofern nicht abgelaufen).

## Master-Key-Rotation

Ohne Ausfall, in drei Schritten (getestet mit dem Produktions-Image):

1. Neuen Key erzeugen. In `.env` den neuen Key als `CONFSAFE_MASTER_KEY` und den bisherigen als `CONFSAFE_PREVIOUS_MASTER_KEYS` eintragen, dann `docker compose up -d`. Ab jetzt wird mit dem neuen Key verschlüsselt, gelesen wird mit beiden.
2. Bestehende Inhalte neu verschlüsseln:

   ```bash
   docker compose exec -T app php artisan confsafe:reencrypt --force
   ```

   Der Befehl bricht mit Fehlercode ab und nennt die Datensätze, falls etwas nicht entschlüsselt werden kann. Dann den alten Key **nicht** entfernen.
3. `CONFSAFE_PREVIOUS_MASTER_KEYS` leeren, `docker compose up -d`, neuen Key sichern, alten Key vernichten. Ein neues Datenbank-Backup erstellen – ältere Backups brauchen weiterhin den alten Key.

## Notfälle

| Lage | Vorgehen |
| --- | --- |
| API-Token kompromittiert | Token in der Projektansicht widerrufen (wirkt sofort), neues Token anlegen und in der Pipeline hinterlegen. Zugriffe im Reiter „API-Zugriffe“ prüfen. |
| Benutzerkonto kompromittiert | Benutzer deaktivieren (beendet laufende Sitzungen und macht seine Benutzer-Tokens ungültig), Security-Log prüfen, betroffene Secrets rotieren. |
| Master Key kompromittiert | Rotation wie oben durchführen **und** alle Secrets fachlich erneuern (neue Passwörter usw.), da der Angreifer alte Backups entschlüsseln kann. |
| Master Key verloren | Verschlüsselte Inhalte sind nicht wiederherstellbar. Neuen Key setzen, Secrets neu erfassen; Parameter und Configfiles bleiben lesbar. |
| Datenbank verloren | Restore aus dem letzten Backup mit den zugehörigen Schlüsseln. |
| Keine Ablauf-Hinweise oder Mails | Unter `/settings` den Systemstatus prüfen: Scheduler und Queue-Worker müssen sich innerhalb weniger Minuten melden. Mit „Test-Mail senden“ den Mailversand prüfen. |

## Branches, Images und Releases

Die Pipeline liegt in `.github/workflows/` (GitHub Actions). Ablauf:

| Ereignis | Workflow |
| --- | --- |
| Pull Request auf `main` | `ci.yml`: nur Tests, kein Image |
| Merge in `main` | `ci.yml`: Tests, danach Image bauen und nach `ghcr.io/powie/confsafe` pushen (`:<sha>`, `:main`); das ist der Release-Kandidat |
| Push auf `dev` | dasselbe (`:<sha>`, `:dev`), zum Ausprobieren |
| Tag `vX.Y.Z` auf einen Commit von `main` | `release.yml`: Image dieses Commits umtaggen (`:X.Y.Z`, `:latest`), GitHub-Release anlegen |

`<sha>` sind die ersten sieben Zeichen des Commit-SHA. Gebaut wird je Commit genau einmal und nur, wenn die Tests grün sind. Ein Release baut nicht neu, sondern taggt das Image um, das beim Merge für genau diesen Commit gebaut und getestet wurde. Ein Tag, der nicht auf `main` liegt, wird abgelehnt; ebenso ein Tag, dessen Commit (noch) kein Image hat. Läuft die CI für den Commit noch, den Release-Lauf danach unter *Actions* erneut starten.

Änderungen kommen nur per Pull Request auf `main` (Ruleset mit den Pflicht-Checks „App tests“ und „CLI tests“). Release:

```bash
git fetch origin && git checkout origin/main   # der Stand, dessen CI-Lauf grün ist
git tag -a v1.0.0 -m "Release Notes"
git push origin v1.0.0
```

Releases nur per Tag anlegen, nicht über „Draft a new release“: Der Workflow legt das GitHub-Release selbst an und bricht ab, wenn es schon existiert. Tags `v*` sind per Ruleset geschützt.

Zugangsdaten sind nicht nötig: Die Workflows melden sich mit dem automatischen `GITHUB_TOKEN` an der GitHub Container Registry an (Berechtigung `packages: write`). Das Paket `confsafe` muss unter *Packages › Package settings* auf *Public* stehen, damit Images ohne Anmeldung gezogen werden können.

Ein Tag verwendet immer die Workflow-Dateien seines eigenen Commits. Fehlgeschlagene Läufe lassen sich unter *Actions* erneut starten; nach Änderungen am Workflow ist ein neuer Tag nötig.

Die CLI ist Teil des Images: Der Image-Build kompiliert sie für alle Plattformen mit derselben Version wie der Server (`CONFSAFE_VERSION`, bei Builds aus `main`/`dev` also der Commit-SHA). Jeder Server liefert sie unter `/cli/` aus, zusammen mit `SHA256SUMS` und dem Installer `install.sh` (siehe README). Separate Downloads gibt es nicht.
