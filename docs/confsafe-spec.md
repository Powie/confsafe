# CONFSAFE

Tool für die sichere Ablage und Verwaltung von App Configs und Secrets. Wir bauen:

## Ziel

CONFSAFE läuft als Docker Container (Compose) + Laravel kompatible Datenbank. Secrets die in der Datenbank gespeichert werden, werden zusätzlich mit einem Master Key verschlüsselt. In CONFSAFE werden verschiedene Objekte strukturiert gespeichert. Diese Objekte können in Gitlab Pipelines oder Scripten mit den CLI Tools verwendet werden.

## Tech

### Admin UI (Docker Container confsafe-ui:latest)
- Laravel 13
- FilamentPHP 5
- API
- MariaDB Default, jede andere Laravel DB möglich

### CLI Binary
- golang
- Für Windows / Powershell 
- Für Linux / Mac (ARM/Intel)
- ARM64 (optional)
- CLI Container confsafe-cli:latest ....


## Objekt Typen

Alle Objekte besitzen Schlüssel, Typ und Content

### Secrets 
KEY : VALUE - Einträge für Passwörter und ähnliche Geheimnisse

### Parameter
KEY : VALUE - Einträge für Endpunkte, URLS, Parameter die weniger Schützenswert sind

### CONFIG FILES
KEY : CONTENT -  Kann komplette Config Files enthalten. Bsp: .env , .ini , .yaml, .txt, json

### Keys
SSH Keys und andere Zertifikate..... öffentliche, private Schlüssel etc.... mit von/bis gültigkeit

### Binärdateien
PKCS#12 oder ähnliches

### Parameterlisten / Secretlisten
Mehrere KEY=VALUE - Einträge in einem Objekt (.env-Syntax), z. B. Host, Datenbankname, User und Passwort einer Datenbank. Secretlisten werden wie Secrets verschlüsselt und haben eine von/bis Gültigkeit.


## Struktur

In CONFSAFE entsteht eine Struktur, in dieser werden am Ende diverse Objekte für die Konfiguration einer App  / Tool zusammengefasst und organisiert.

CONFSAFE
  - PROJEKT1 (Slug: foo) 
    - Token
    - Projekt globale Objekte, Secrets
    - Secrets die global für das gesammte Projekt gelten
    - Parameter NAME=Test
    Umgebung 1 ( dev)
      - Token
      - Umgebungsspezifische Objekte
      - Secrets die nur für die Umgebung gelten
      - Secret ADMIN_USER=superadmin
    Umgebung 2 (prod)
      - Umgebungsspezifische Objekte
      - Secrets die nur für die Umgebung gelten
  - PROJEKT2 ( Slug: bar)
    - Token 
    - Projekt globale Objekte, Secrets
    - Secrets die global für das gesammte Projekt gelten
    - Configfile: envfile1
    - KeyFile: xxxx
    Umgebung 1 (dev) (Default)
      - Umgebungsspezifische Objekte
      - Secrets die nur für die Umgebung gelten
      - Secret ADMIN_PASSWORD=admin123
    Umgebung 2 (test)
      - Umgebungsspezifische Objekte
      - Secrets die nur für die Umgebung gelten
    Umgebung 3 (prod)
      - Token
      - Umgebungsspezifische Objekte
      - Secrets die nur für die Umgebung gelten


## CLI Zugriff

Das CLI Tool bekommt ReadOnly Zugriff über eine API auf die Objekte und holt diese Adressiert ab. Endpunkt und Token kommen aus CI Vars, ENV oder müssen als Parameter angegeben werden

### Beispiele: 
get: gibt es der var zurück 
file: schreibt den Inhalt in eine Datei
parse: schreibt in eine Datei und parsed Variablen
--version=3 (-v) - liefert von einem oder den entsprechenden Objekt die Version 3, wenn 3 nicht existiert wird ein Fehler geworfen. Ohne Version wird immer latest geliefert
--env (-e) - verwendet aus dem Projekt die Umgebung dev. Wenn --env nicht gesetzt wird die als Default markierte verwendet
--from (-f) - URL (überschreibt Environment)
--token (-t) - Token (überschreibt Environment)

Beispiele:
ADMIN_USER=$(confsafe get acme.foo.dev.ADMIN_USER)  # gibt ADMIN_USER zurück
confsafe file acme.bar.envfile1 /file/to/new/.env  # schreibt den Inhalt in diese Datei 
confsafe parse acme.bar.envfile /file/to/new/.env --env=dev
ADMIN_USER=$(confsafe get acme.foo.dev.ADMIN_USER --version=3)  # setzt die Umgebungsvariable ADMIN_USER aus Version 3
NAME=$(confsafe get acme.foo.NAME --from=https://confsafe.test.com --token=cm-dfdfdfsdfsdf454534534534535354fgfdf) # quelle / token

### Parsing
confsafe parse acme.bar.envfile /file/to/new/.env --env=dev

parse 1. verwendet Secrets aus acme.bar.dev - parsed bar.envfile und ersetzt Parameter die es findet mit den Werten. Beispiel:
- ADMINPASS=##ADMIN_PASS## wird zu ADMINPASS=admin123
- Platzhalter = ##xx##
- gibt es ##USER## nicht, bleibt ##USER## unverändert stehen
- der Wert in der Umgebung überschreibt den Wert aus dem Projekt


## Konventionen

Namenskonventionen für Objekte:
  - Projektname, Umgebung, TokenName: klein, max 16 zeichen, keine sonderzeichen, keine leerzeichen, 
  - Objekt Name: was als Env / Variablenname später zulässig wird: Länge bis 64 Zeichen, A-Z , 1-0 und _-
ADMIN_USER in der Umgebung überschreibt ADMIN_USER aus dem Projekt


## Funktionen

- Alle Objekte werden versioniert. Beim speichern wird eine neue Version erzeugt (+1). Versionsnummern sind INTEGER. 1-2-3-4-5 ...... 10
- Alte Versionen sind widerherstellbar
- Secrets und Keys erhalten einen Gültigkeitszeitraum ( von / bis ) und können somit auch ablaufen
- Tokens für den Zugriff auf Objekte können auf Projekt Ebene oder Umgebungsebene hinterlegt werden. Tokens in Projekten haben Zugriff auf alle Umgebungen. Tokens in Umgebungen nur auf die Projekt Objekte und die Objekte in der zugehörigen Umgebung
- Mehrere Token je Projekt / Umgebung möglich
- Token Prefix konfigurierbar ( cmu- User / cmp- Projekt )
- User Token nur einmalig sichtbar bei Anlage
- Projekt Token ebenfalls nur einmalig sichtbar bei Anlage (siehe Entscheidungen)
- Abgelaufene , noch nicht gültige Objekte: confsafe CLI gibt einen Fehler zurück
- Tokens können gehören: User oder Projekt 
- Tokens ungültig machen können: User ihre eigenen, Admin: berechtigte Projekte, Globale Admin: alle
- User Tokens: sieht nur der User selbst, gültigkeit auf Projekt / Umgebungs Ebene wie angelegt
- Projekt Tokens: Sehen alle User mit Zugriff auf das Projekt
- Masterkey: openssl ....... wird separat gesichert
- Wenn mehr als eine Umgebung existiert muss eine davon als Default gewählt werden
- Änderungshistorie: wer, wann
- Zugriffslog: User login, Token Zugriff auf die API , ....


## Tools
- Umgebung kopieren ( Bsp.: DEV ZU NEU kopiert alle Objekte in eine neue oder bestehende Umgebung )
    - komplett überschreiben 
    - nur neue einfügen
    - nur existierende updaten
    - es werden keine Tokens kopiert!
    - neu angelegte Objekte starten mit Version 1
- Mail Benachrichtigungen bei ablaufenden Secrets (und NotificationBell)
- Secrets sharen: Erzeugt einen x Stunden gültigen einmal Link mit dem das Secret abgerufen werden kann. Einmal Link mit Token, nach einmaliger Ansicht ungültig
- Secrets generieren: Bei Neuanlage für Passwörtert usw. geeignet um gleich ein neus zu erzeugen. 
    - Länge von min 8 bis 48 wählbar. 
    - Komplexität wählbar , Buchstaben, Zahlen, GROSS/klein, Sonderzeichen
- .env File Import: Legt alle NAME=VAR Kombinationen aus File in Projekt oder Umgebung aus einer zu importierenden Datei an 
    - nur neue, nur existierende updaten oder alle überschreiben
    - Typ wählen ob als Parameter oder Secrets importiert werden


## Organisationen
- Organisationen sammeln Projekte; jedes Projekt gehört zu genau einer Organisation.
- Nur der Super Admin legt Organisationen an und weist Owner zu. Eine Organisation kann mehrere Owner haben.
- Owner können nur Global Admins sein. Wird ein Owner zum normalen User herabgestuft, verliert er die Owner-Rechte.
- Jede Organisation hat ein Kürzel (Kleinbuchstaben und Ziffern, höchstens 5 Zeichen), das jeder Adresse vorangestellt wird: `org.projekt[.umgebung].objekt`, z. B. `acme.shop.test.ADMIN_USER`. Projekt-Slugs sind nur innerhalb einer Organisation eindeutig.
- Beim Verschieben eines Projekts ändern sich seine Adressen (neues Organisationskürzel); Ziel-Organisationen mit einem gleichnamigen Projekt-Slug stehen nicht zur Auswahl.
- Umschalter oben in der Navigation: Es ist immer genau eine Organisation aktiv (Standard: die erste sichtbare). Projekte und Objekte werden nur in der aktiven Organisation gelistet, angelegt und bearbeitet. Öffnet man ein Projekt oder Objekt einer anderen Organisation, wechselt die aktive Organisation automatisch. Der Umschalter ist keine Rechtegrenze.
- Projekte zwischen Organisationen verschieben kann nur der Super Admin (Aktion „In Organisation verschieben“).
- Gefahrenbereich auf der Bearbeiten-Seite einer Organisation (nur Super Admin): Kürzel ändern (alle Adressen der Organisation ändern sich; altes und neues Kürzel werden protokolliert) und Organisation löschen. Das Löschen entfernt alle Projekte mit Umgebungen, Objekten, Versionen, Mitgliedern und API-Tokens und muss durch Eingabe des Kürzels bestätigt werden.

## User / Rollen
- Super Admin User (mit User Verwaltung, Organisations-Verwaltung und Vollzugriff)
- Globale Admin (Mit Editier Rechten) für alle Projekte der Organisationen, deren Owner er ist; legt dort Projekte an
- Admin User (Mit Editier Rechten) für zugeordnete Projekte, Tokens erzeugen
- Reader (nur lesen) für zugeordnete Projekte, nur in der Admin UI: sehen keine Tokens, keine Secrets/Keys entschlüsseln. Files und Parameter dürfen sie sehen. Kein API-Zugriff, keine eigenen Tokens.


## Security  / Other
- User Login Passwörter MIN 16 Zeichen
- User können nur durch Admins angelegt werden. Keine Seöbst Registrierung.
- Initialer SuperAdmin wird mit artisan command angelegt
- Laravel Socialite > Gitlab und Github
- Laravel Passkeys


## Entscheidungen (Phase 0)

Verbindliche Festlegungen für das MVP. Sie gehen den Aussagen weiter oben vor.

1. **Token-Speicherung:** Alle Tokens (User und Projekt) werden nur als Hash gespeichert und ausschließlich einmalig bei der Anlage angezeigt. Verlorene Tokens werden widerrufen und neu erzeugt.
2. **Reader:** Reader nutzen ausschließlich die Admin UI. Sie sehen Parameter und Configfiles ihrer Projekte, aber keine Secrets, Keys, Binärdateien oder Tokens. Reader haben keinen API-Zugriff und können keine Tokens anlegen. Die Rechte werden serverseitig in Policies erzwungen.
3. **Adressierung:** `org.projekt[.umgebung].objekt`; das Organisationskürzel ist immer anzugeben. Ohne Umgebung gilt die Default-Umgebung. Existiert ein Objekt mit gleichem Namen in Projekt und Umgebung, gewinnt der Wert der Umgebung.
4. **Objekt-Typen:** Secret, Parameter, Configfile und Key sind Textobjekte; Binärdateien werden als Datei gespeichert (MVP-Limit 5 MB). Parameter- und Secretlisten sind Textobjekte mit KEY=VALUE-Zeilen. Secrets, Keys, Secretlisten und Binärdateien werden mit dem Master Key verschlüsselt. Parameter und Configfiles enthalten per Definition keine Secrets.
5. **Versionen:** Versionen gelten je Objekt und sind unveränderlich. Eine angeforderte, nicht existierende Version ist ein Fehler. Wiederherstellen erzeugt eine neue Version mit dem Inhalt der alten und wird protokolliert.
6. **`.env`-Import:** Unterstützt `KEY=VALUE`, optionales `export`-Präfix, einfache und doppelte Anführungszeichen sowie Kommentar- und Leerzeilen. Bei doppelten Schlüsseln gewinnt der letzte Eintrag. Ungültige Zeilen (kein `=`, Schlüssel verletzt die Namenskonvention) werden übersprungen und im Ergebnis gemeldet.
7. **GitLab-OIDC:** nicht Teil des MVP. Die erste Version nutzt widerrufbare, schreibgeschützte Tokens.
8. **CLI-Release-Targets:** Linux x64/ARM64, macOS x64/ARM64 und Windows x64.
9. **Stabile Adressen (Phase 3):** Projekt- und Umgebungskürzel sowie Name, Typ, Projekt und Umgebung eines Objekts sind nach dem Anlegen unveränderlich, weil Pipelines die Adressen verwenden. Das Organisationskürzel kann nur der Super Admin im Gefahrenbereich ändern.
10. **Löschen (Phase 3):** Projekte und Umgebungen lassen sich nur löschen, solange sie keine Objekte enthalten (Ausnahme: Löschen einer ganzen Organisation im Gefahrenbereich). Objekte werden mit allen Versionen endgültig gelöscht; das Löschen wird protokolliert.
11. **Binärdateien (Phase 3):** Werden verschlüsselt in der Datenbank gespeichert (base64), damit ein Datenbank-Backup alle Objekte enthält.
12. **Sensible Inhalte in der UI (Phase 3):** Secrets, Keys und Binärdateien werden nie vorausgefüllt oder ungefragt angezeigt, sondern nur über „Aufdecken“ bzw. „Herunterladen“; beides wird protokolliert.
13. **Tokens (Phase 4):** Ein Token gehört immer zu genau einem Projekt, optional nur zu einer Umgebung. Projekt-Tokens (`cmp-…`) sind unabhängig von Personen; Benutzer-Tokens (`cmu-…`) werden ungültig, sobald der Besitzer deaktiviert wird oder nicht mehr Projekt-Admin ist. Projekt-Admins sehen die Metadaten aller Tokens ihres Projekts (nie den Klartext), um sie widerrufen zu können.
14. **API (Phase 4):** Nur lesend (`GET /api/v1/...`), Authentifizierung per `Authorization: Bearer <token>`. Fehler haben einen festen `code` (z. B. `object_expired`, `version_not_found`), den das CLI auf Exit-Codes abbildet. Anfragen auf fremde oder unbekannte Projekte werden einheitlich mit `forbidden` beantwortet.
15. **Platzhalter-Werte (Phase 4):** `parse` nutzt nur gültige Secrets, Parameter und die Einträge gültiger Listen (als `LISTE_KEY`; ein Einzelobjekt gleichen Namens gewinnt auf derselben Ebene). Ein abgelaufener Wert in der Umgebung fällt nicht auf den Projektwert zurück, sondern bleibt als Platzhalter stehen und wird gemeldet.
16. **Ablauf-Benachrichtigungen (Phase 7):** Für Secrets, Keys und Secretlisten mit Gültigkeitsende gehen Hinweise 14 Tage, 1 Tag und bei Ablauf an aktive Projekt-Admins (ohne Projekt-Admin an die globalen Admins), per Mail und in der Glocke. Jeder Hinweis wird pro Ablaufdatum einmal versendet.
17. **Einmal-Links (Phase 7):** Ein Link enthält eine verschlüsselte Momentaufnahme des aktuellen Inhalts (keine Binärdateien), ist 1 bis 168 Stunden gültig und wird beim ersten Aufdecken atomar verbraucht; danach, bei Widerruf und nach Ablauf wird der Inhalt gelöscht. Das Öffnen des Links zeigt nur einen Button, damit Link-Vorschauen den Link nicht verbrauchen. Teilen darf, wer den Inhalt sehen darf.
