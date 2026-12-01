# Evermeals

Evermeals ist eine responsive Web-App zur gemeinsamen Essensplanung. Sie speichert Rezepte, Personen, Anwesenheiten und Kochhistorie in einer MySQL- oder MariaDB-Datenbank. Die Oberfläche ist als installierbare Progressive Web App (PWA) vorbereitet. **Sie ist zu 100% mit KI erstellt.**

## Funktionen

- Wochenplan mit datumsbezogener und wiederkehrender Anwesenheit
- Rezepte mit Zutaten, Zubereitungsschritten, optionalen Schritt-Timern und Bildern
- Vorlieben pro Person und nachvollziehbare Rezeptvorschläge für Anwesende
- Kochhistorie und optionale Nachtischplanung pro Tag
- Rezeptsuche, Kategorie-Filter und manuelle Rezeptpflege
- Responsive Bedienung auf Mobiltelefon und Desktop

Rezepte werden manuell erfasst. Quellenlinks können gespeichert werden; automatischen Rezeptimport und OCR gibt es nicht. Zutatenmengen werden nicht automatisch skaliert.

## Vorschläge und Sortierung

Ein Rezept wird nur vorgeschlagen, wenn alle für den Tag anwesenden Personen es ausdrücklich mögen. Eine neutrale oder fehlende Bewertung sowie ein einziges „Mag ich nicht“ schließen das Rezept aus.

Passende Rezepte werden nach Kochhistorie sortiert: Noch nie gekochte Rezepte erscheinen zuerst. Danach folgen Rezepte, deren letztes Kochdatum am längsten zurückliegt. Bei Gleichständen wird nach Titel und anschließend nach Rezept-ID sortiert.

Zunächst werden höchstens 10 Vorschläge angezeigt. Über „Bis zu 10 weitere anzeigen“ lassen sich bis zu 20 Vorschläge einblenden. Die manuelle Auswahl bleibt verfügbar und enthält alle aktiven Rezepte der jeweiligen Kategorie.

## Voraussetzungen

- PHP 8.4 mit `PDO`, `pdo_mysql`, `fileinfo`, `mbstring` und Sessions
- MySQL oder MariaDB mit InnoDB und `utf8mb4`
- HTTPS im Produktivbetrieb
- Für die Installation als App: aktueller Browser und sicherer HTTPS-Ursprung

Composer, Node.js, Container und dauerhafte Hintergrundprozesse sind nicht erforderlich. Verfügbarkeit und Bezeichnungen der Hosting-Funktionen hängen vom Plesk-Tarif ab. Prüfe vor dem Deployment beim Hoster die PHP-Version und benötigten Erweiterungen.

## Normale Einrichtung

1. Erstelle eine Datenbank und einen eingeschränkten Datenbanknutzer. Für den laufenden Betrieb genügen `SELECT`, `INSERT`, `UPDATE` und `DELETE`; der Schema-Import benötigt zusätzlich Tabellenrechte.
2. Importiere `database/setup.sql`. Bei einer bestehenden Installation kannst du die Datei erneut importieren, um neue Tabellen wie `weekly_attendance` und `dessert_days` hinzuzufügen. Vorhandene Essensdaten werden dabei nicht zurückgesetzt.
3. Kopiere `config/config.example.php` nach `config/config.php` und trage die Zugangsdaten ein. Veröffentliche weder die echte Konfiguration noch Zugangsdaten. Für lokales HTTP kannst du `app.secure_cookies` auf `false` setzen. Bei HTTPS muss der Wert `true` bleiben.
4. Starte den lokalen PHP-Server im Projektordner:

   ```sh
   php -S 127.0.0.1:8000 -t public
   ```

5. Öffne `http://127.0.0.1:8000` und benenne die Platzhalterpersonen um.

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

## Probleme und Kontakt
- Gerne unter {user}@6mz.de melden. {user} bitte durch zimmardev austauschen.
