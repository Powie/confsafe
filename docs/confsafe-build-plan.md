# Bauplan

## Ziel und Vorgehen

CONFSAFE wird als Monorepo mit zwei separat baubaren Komponenten umgesetzt:

- `app/`: Laravel-Anwendung mit Filament-Admin-UI und HTTP-API
- `cli/`: plattformübergreifendes Go-CLI
- `docker/`: Compose- und Container-Konfiguration
- `docs/`: Spezifikation, Installations- und Nutzungsdokumentation

Die Umsetzung erfolgt in kleinen Phasen. Sicherheitsfundamente und Datenmodell kommen vor Komfortfunktionen.

## Phase 0: Anforderungen festziehen

Vor Beginn der Implementierung die sicherheits- und datenmodellrelevanten Unklarheiten verbindlich entscheiden:

- Token-Speicherung: User-Tokens sind nur bei Erstellung sichtbar; Projekt-Tokens sollen immer sichtbar sein. Klartext dauerhaft auslesbar zu speichern erhöht das Risiko. Bevorzugt werden Hash-Speicherung und einmalige Anzeige für alle Tokens. Falls Projekt-Tokens dauerhaft abrufbar sein müssen, werden sie verschlüsselt gespeichert und der Schlüssel getrennt vom Datenbank-Backup verwaltet.
- Reader-Rechte konkretisieren: „Files und Parameter dürfen sie sehen“ gegenüber der Festlegung, dass Configfiles keine Secrets enthalten. API und UI müssen diese Rechte gleichermaßen erzwingen.
- Objektadressierung festlegen: `org.projekt[.umgebung].objekt` (Organisationskürzel max. 5 Zeichen), Umgebungswert gewinnt bei identischem Schlüssel; Standardumgebung gilt, wenn keine Umgebung angegeben ist.
- Objekt-Typen und Inhalt festlegen: Textobjekte versus Binärdateien, erlaubte Größen, Download-Verhalten und Verschlüsselung je Typ.
- Versionssemantik festlegen: Version gilt je Objekt; fehlende angeforderte Version ist ein Fehler. Wiederherstellen sollte eine neue Version erzeugen und protokolliert werden.
- Import- und Parse-Regeln festlegen: unterstützte `.env`-Syntax, doppelte Schlüssel, ungültige Zeilen, fehlende Platzhalter und zulässige Quelltypen.
- GitLab-OIDC als spätere Ausbaustufe behandeln; erste Version nutzt widerrufbare, schreibgeschützte Tokens.

**Ergebnis:** widerspruchsfreie MVP-Anforderungen, Rollenmatrix und CLI-Verhaltensregeln.

## Phase 1: Projektgerüst und lokale Laufzeit

- Laravel-Anwendung, Filament-Panel und Go-CLI im Monorepo initialisieren.
- Docker Compose für App, Webserver und MariaDB erstellen; Redis ist für das MVP nicht erforderlich.
- Konfiguration über Umgebungsvariablen bzw. Secrets einlesen; Beispielkonfiguration ohne echte Zugangsdaten bereitstellen.
- Healthchecks, persistentes Datenbank-Volume, Migrationen und reproduzierbaren lokalen Start ergänzen.
- Build-Matrix für Linux x64/ARM64, Windows x64 und macOS x64/ARM64 vorbereiten; benötigte Targets für den ersten Release festlegen.

**Ergebnis:** CONFSAFE startet lokal per Compose, UI ist erreichbar und das CLI kann als Binary gebaut werden.

## Phase 2: Identität, Rollen und Sicherheitsbasis

- Login, manuelle Benutzeranlage und Initial-Superadmin-Artisan-Command implementieren.
- Rollen und Projektzuordnungen definieren: Superadmin, globaler Admin, Projektadmin und Reader.
- Autorisierung zentral in Policies/Services implementieren und in API wie UI verwenden.
- Passwörter mit Laravel-Hashing speichern; Mindestlänge 16 Zeichen und Passkey-Anmeldung ergänzen.
- Social Login über GitLab/GitHub nach lokalem Login als separate Funktion einbauen.
- Master Key sicher konfigurieren, beim Start validieren und niemals in Datenbank, Logs oder Repository ablegen. Schlüssel und Datenbank-Backups getrennt sichern.
- Sicherheitsereignisse protokollieren, ohne Secret-Inhalte oder Token-Klartext zu loggen.

**Ergebnis:** Anmeldung und Rechteprüfung stehen, bevor Secret-Verwaltung freigeschaltet wird.

## Phase 2a: Mehrsprachigkeit (Deutsch/Englisch)

- Standardsprache Deutsch (`APP_LOCALE=de`), Fallback Englisch (`APP_FALLBACK_LOCALE=en`). Deutsche Texte siezen, passend zu den Filament-Übersetzungen.
- Sprache je Benutzer speichern und im Profil wählbar machen; ohne gespeicherte Sprache gilt die Browsersprache, danach der Standard.
- Eigene UI-Texte mit englischem Klartext als Schlüssel (`__('…')`) schreiben und in `lang/de.json` übersetzen; Enum-Bezeichnungen ebenfalls übersetzen.
- Fehlende deutsche Texte der Plugins (Passkeys, Social Login) sowie Validierungs-, Passwort- und Auth-Meldungen ergänzen.
- Automatischer Test, dass jeder im Code verwendete Übersetzungsschlüssel in `lang/de.json` existiert.
- CLI, API-Fehlercodes und Logs bleiben englisch.

**Ergebnis:** Die Admin-UI ist vollständig auf Deutsch und Englisch nutzbar; neue Texte ab Phase 3 werden direkt übersetzbar geschrieben.

## Phase 3: Datenmodell und Objektverwaltung

- Projekte, Umgebungen, Default-Umgebung und Mitgliedschaften modellieren.
- Objekte mit Typ, Name, Projekt-/Umgebungszuordnung, Gültigkeitszeitraum, Ersteller und Zeitstempeln modellieren.
- Versionen als unveränderliche Datensätze speichern; Wiederherstellung revisionssicher abbilden.
- Secrets und private Schlüssel mit Laravel-verschlüsselten Feldern bzw. geprüftem Verschlüsselungskonzept schützen; Parameter und nicht geheime Configfiles gemäß Klassifikation behandeln.
- UI für Projekte, Umgebungen und Objekte mit Suche, Filtern, Versionen und Änderungsverlauf bauen.
- Beginn und Ende des Gültigkeitszeitraums zentral prüfen.

**Ergebnis:** Admins können Projekte, Umgebungen und versionierte Objekte verwalten.

## Phase 4: Read-only API und Tokenverwaltung

- API-Endpunkte für Authentifizierung, Objektabruf, Metadaten und Versionen definieren.
- Zufällige Tokens mit ausreichender Entropie erzeugen, erforderliche Scopes vergeben, Widerruf und Ablauf unterstützen.
- Projekt- und User-Tokens nach der Phase-0-Entscheidung sicher speichern; Tokens nie in Logs ausgeben.
- Projekt- und Umgebungsebene serverseitig erzwingen; Umgebungstokens dürfen nur Projektobjekte und die eigene Umgebung lesen.
- Read-only auf API-Ebene durchsetzen, nicht nur durch CLI-Konvention.
- Zugriffe mit Token-ID/Owner, Projekt, Objekt, Zeitpunkt und Ergebnis protokollieren, ohne Inhalte.
- Fehlercodes für ungültiges Token, fehlende Berechtigung, fehlende Version und ungültigen Gültigkeitszeitraum definieren.

**Ergebnis:** API liefert ausschließlich autorisierte, gültige Objektversionen.

## Phase 5: Go-CLI für Pipelines

- Befehle `get`, `file` und `parse` implementieren; `get` schreibt den Wert auf stdout, Diagnosen auf stderr.
- URL und Token aus CLI-Optionen oder Umgebungsvariablen laden; Vorrangregeln dokumentieren. Tokens nicht als Kommandozeilenargument empfehlen, weil Prozessinformationen sichtbar sein können.
- Default-Umgebung, explizite Umgebung, exakte Version, Datei-Ausgabe und Platzhalter `##NAME##` unterstützen.
- Shell-kompatible Exit-Codes definieren; fehlende Platzhalter bleiben nach aktueller Vorgabe stehen.
- Datei-Ausgabe sicher umsetzen: Zielpfad prüfen, temporäre Datei schreiben und atomar ersetzen; unter Unix restriktive Dateirechte setzen.
- Secret-Werte nicht in Debug-Logs oder Fehlertexten spiegeln.
- Cross-Compile und Release-Artefakte samt SHA-256-Prüfsummen erstellen.

**Ergebnis:** Pipeline kann Versionen abrufen und Configfiles mit zur Laufzeit eingesetzten Werten ausgeben.

## Phase 6: Import, Kopieren und Secret-Generator

- `.env`-Import mit wählbarem Typ Parameter/Secret und den Modi „nur neue“, „bestehende aktualisieren“ und „überschreiben“ implementieren.
- Umgebungen in denselben drei Modi kopieren; Tokens bleiben ausgeschlossen und neu angelegte Objekte starten mit Version 1.
- Generator mit Länge 8–48 und auswählbaren Zeichengruppen implementieren; kryptografisch sicheren Zufallszahlengenerator verwenden.
- Import- und Kopiervorgänge nachvollziehbar protokollieren.

**Ergebnis:** Wiederholbare Einrichtung und Rotation sind über die Admin-UI möglich.

## Phase 7: Betrieb, Benachrichtigungen und Sharing

- Scheduler für Ablaufbenachrichtigungen und Queue-Verarbeitung mit Datenbank-Queue einrichten; E-Mail-Konfiguration dokumentieren.
- In-App-Benachrichtigungen ergänzen.
- Einmalige Secret-Links mit kryptografisch zufälligem Einmal-Token, begrenzter Laufzeit und atomarem Verbrauch umsetzen; Secret-Inhalt nie in URL oder Logs schreiben.
- Rate Limits und Audit-Einträge für Ausgabe und Abruf hinzufügen.

**Ergebnis:** Benachrichtigungen und zeitlich begrenztes Teilen sind verfügbar.

## Phase 8: Veröffentlichung und Betrieb

- App-Image `confsafe-ui` versioniert bauen und veröffentlichen; `latest` nur als zusätzliche bewegliche Markierung bereitstellen.
- Go-Binaries für vereinbarte OS-/Architekturziele sowie optional einen CLI-Container veröffentlichen.
- Release-Pipeline mit Versionsnummern, Prüfsummen und Release Notes ergänzen.
- Installation, Upgrade, Backup, Restore, Master-Key-Rotation und Notfallverfahren dokumentieren.
- MariaDB als Standard dokumentieren; weitere Laravel-Datenbanken erst nach Kompatibilitätsprüfung unterstützen.

**Ergebnis:** Reproduzierbare Releases und nachvollziehbarer Self-hosted-Betrieb.

## MVP-Abnahmekriterien

- Admin kann Benutzer, Projekte, Umgebungen und Objekte anlegen und verwalten.
- Rollen- und Tokenregeln werden für UI und API serverseitig durchgesetzt.
- Secrets/private Schlüssel sind im Ruhezustand geschützt; Master Key liegt getrennt von der Datenbank.
- Objektversionen lassen sich gezielt abrufen; eine unbekannte explizite Version ergibt einen Fehler.
- Ungültige oder abgelaufene Objekte werden nicht über die CLI ausgeliefert.
- CLI funktioniert mindestens auf den für das MVP festgelegten Runner-Zielen und liefert zuverlässige Exit-Codes.
- CI-Beispiel nutzt geschützte Variablen, pinnt eine CLI-Version und gibt keine Credentials in Logs aus.
- Backup und Wiederherstellung sind praktisch nachvollzogen.

## Reihenfolge und Abhängigkeiten

`Phase 0 → Phase 1 → Phase 2 → Phase 2a → Phase 3 → Phase 4 → Phase 5`

Phasen 6 bis 8 bauen auf den Kernphasen auf und können anschließend priorisiert werden. Phase 7 benötigt Scheduler und Queue, aber keine Redis-Abhängigkeit. GitLab-OIDC bleibt außerhalb des MVP und kann nach stabiler Token- und API-Schnittstelle ergänzt werden.
