# Evermeals

Evermeals ist eine responsive Web-App zur gemeinsamen Essensplanung. Sie speichert Rezepte, Personen, Anwesenheiten und Kochhistorie in einer MySQL- oder MariaDB-Datenbank. Die Oberfläche ist als installierbare Progressive Web App (PWA) vorbereitet. **Sie ist zu 100% mit KI erstellt.**

## Funktionen

- Wochenplan mit datumsbezogener und wiederkehrender Anwesenheit
- Rezepte mit Zutaten, Zubereitungsschritten, optionalen Schritt-Timern und Bildern
- Vorlieben pro Person und nachvollziehbare Vorschläge mit Anwesenheitskontrolle
- Automatische Kochhistorie beim Einplanen und optionale Nachtischplanung pro Tag
- Rezeptsuche, Kategorie-Filter und manuelle Rezeptpflege
- Responsive Bedienung auf Mobiltelefon und Desktop

Rezepte werden manuell erfasst. Quellenlinks können gespeichert werden; automatischen Rezeptimport und OCR gibt es nicht. Zutatenmengen werden nicht automatisch skaliert.

## Vorschläge und Sortierung

Vorschläge werden anhand aller aktiven Rezepte der Kategorie und der Vorlieben der anwesenden Personen sortiert. Pro Person zählen „Mag ich“ als 2 Punkte. „Neutral“ oder eine fehlende Bewertung als 1 Punkt und „Mag ich nicht“ als 0 Punkte.

Die Sortierung erfolgt nach dem Gesamtwert der Vorlieben. Bei gleichem Wert stehen noch nie gekochte Rezepte zuerst, danach das am längsten nicht gekochte. Weitere Gleichstände werden nach Titel und Rezept-ID aufgelöst.

Das letzte Kochdatum erscheint im Format TT.MM.JJJJ. Zunächst werden maximal 10 Vorschläge eingeblendet, nach einem Klick auf einen beschrifteten Button können 10 weitere Vorschläge eingeblendet werden, 20 eingeblendete Vorschläge insgesamt sind das Maximum.

Die manuelle Rezeptauswahl unterstützt eine Suche ohne Seitenreload und enthält alle aktiven Rezepte der jeweiligen Kategorie.

## Voraussetzungen

- PHP 8.4 mit `PDO`, `pdo_mysql`, `fileinfo`, `mbstring` und Sessions
- MySQL oder MariaDB mit InnoDB und `utf8mb4`
- HTTPS im Produktivbetrieb
- Für die Installation als Web-App: aktueller Browser und sicherer HTTPS-Ursprung
- Kein Composer, Node.js oder dauerhafter Hintergrundprozess nötig

## Normale Einrichtung

1. Erstelle eine Datenbank und einen eingeschränkten Datenbanknutzer. Für den laufenden Betrieb genügen `SELECT`, `INSERT`, `UPDATE` und `DELETE`; der Schema-Import benötigt zusätzlich Tabellenrechte.
2. Importiere `database/setup.sql`.
3. Kopiere `config/config.example.php` nach `config/config.php` und trage die Zugangsdaten ein. Veröffentliche weder die echte Konfiguration noch Zugangsdaten. Für lokales HTTP kannst du `app.secure_cookies` auf `false` setzen. Bei HTTPS muss der Wert `true` bleiben.
5. Öffne `die URL der neuen Instanz und benenne die Platzhalterpersonen um.

## Einrichtung mit open_basedir-Beschränkung

1. Lege im Document Root `_private/app/`, `_private/config/` und `_private/storage/uploads/` an.
2. Kopiere den Inhalt von `app/` nach `_private/app/`. Richte `config/config.example.php` als `_private/config/config.php` ein und konfiguriere den Bildspeicher für Uploads nach `_private/storage/uploads/`.
3. Übertrage den Inhalt von `public/` weiterhin direkt in den Document Root, einschließlich `manifest.json`, `offline.html`, `sw.js`, `favicon.ico` und `assets/`.
4. Importiere `database/setup.sql` über ein Datenbankwerkzeug wie phpMyAdmin.
7. Prüfe vor dem Deployment, dass der Server die Sperre tatsächlich durchsetzt. Verlasse dich nicht allein auf `.htaccess`, da ein vorgeschaltetes Nginx diese Regeln ignorieren kann.

## Sicherheit und Datensicherung

- Formulare werden serverseitig validiert; zustandsändernde Formulare verwenden CSRF-Schutz.
- Datenbankzugriffe verwenden PDO-Prepared-Statements.
- Rezeptbilder werden serverseitig geprüft, zufällig benannt und kontrolliert ausgeliefert. Unterstützte Formate sind JPEG, PNG und WebP; die maximale Dateigröße beträgt 5 MB.
- Sichere Datenbank und Bildspeicher gemeinsam. Bewahre Backups geschützt und außerhalb des Webroots auf und prüfe regelmäßig, ob sie sich wiederherstellen lassen.
- Lösche nicht mehr benötigte Bilder und Backups. Fehlerdetails gehören in geschützte Serverlogs, nicht auf die öffentliche Webseite.
- Rezept-Timer laufen im jeweiligen Browser und werden nicht zwischen Geräten geteilt.

## Tests

Die Tests sind nur für lokale Installationen gedacht.

Führe die Tests mit PHP-CLI im Projektordner aus:

```sh
php tests/run.php
```

Wichtige manuelle Prüfungen:

- Anwesenheit pro Tag und Wiederholungen ändern
- Vorlieben mehrerer Personen gemeinsam speichern
- Prüfen, dass abgelehnte Rezepte nicht vorgeschlagen werden
- Prüfen, dass passende Rezepte nach dem längsten Zeitraum seit dem letzten Kochen sortiert werden
- Nachtischplanung tageweise ein- und ausschalten
- Mehrere Rezept-Timer gleichzeitig starten
- Ein gültiges und ein ungültiges Rezeptbild hochladen
- Auf einem unterstützten Gerät HTTPS, Installationsoption und Start ohne Browser-Adressleiste prüfen

## Fehlerbehebung

- **HTTP 500 oder `open_basedir`:** Pfadfreigaben prüfen und `open_basedir` nicht vollständig deaktivieren. Bei Bedarf die oben beschriebene, geschützte `public/_private/`-Variante prüfen.
- **Datenbankfehler:** Datenbankname, Host, Nutzerrechte und `pdo_mysql` prüfen. Die App zeigt absichtlich keine SQL-Abfragen oder Zugangsdaten an.
- **Bild-Upload schlägt fehl:** `fileinfo`, PHP-Uploadlimits, Schreibrechte und den konfigurierten Bildspeicher prüfen.
- **PWA-Installation fehlt:** HTTPS, Manifest, App-Symbole, Service Worker und Browserunterstützung prüfen. Die Installationsoption wird vom Browser angeboten und kann je nach Gerät anders heißen.

## Probleme, Anregungen & Kontakt
- Gerne unter {user}@6mz.de melden. {user} bitte durch zimmardev austauschen.
