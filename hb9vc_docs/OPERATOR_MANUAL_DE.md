# Betriebsanleitung für HB9VC Spezialrufzeichen HB200LF

## 1. Allgemeine Informationen

Das HB9VC Spezialrufzeichen HB200LF ist ein temporäres Rufzeichen für spezielle Aktivitäten. Diese Anleitung beschreibt alle notwendigen Schritte für Betreiber, um korrekt zu arbeiten.

## 2. Systemanforderungen und URLs

### 2.1 URLs für den Zugriff
- **PC/Web-App**: https://awards.hb9vc.ch
- **Mobile/Tabellen-URL**: https://awards.hb9vc.ch/dashboard/cockpit

### 2.2 Anmeldedaten
- **Benutzername**: [Benutzername des Operators]
- **Passwort**: [Passwort des Operators]

## 3. Account erstellen und anmelden

### 3.1 Account erstellen
1. Gehen Sie zur Haupt-URL https://awards.hb9vc.ch
2. Klicken Sie auf "Register"
3. Füllen Sie das Registrierungsformular aus
4. Bestätigen Sie Ihre E-Mail-Adresse

### 3.2 Anmeldung
1. Gehen Sie zur Login-URL https://awards.hb9vc.ch/login
2. Geben Sie Ihren Benutzernamen und Ihr Passwort ein
3. Klicken Sie auf "Login"

## 4. "On Air" gehen (Aktivierung)

### 4.1 Über die Web-Oberfläche
1. Melden Sie sich im System an
2. Gehen Sie zu "Dashboard" → "My Events"
3. Klicken Sie auf "GO ON AIR" bei dem HB200LF Event
4. Wählen Sie Band und Betriebsart (Mode)
5. Bestätigen Sie mit "START SESSION"

### 4.2 Mobile Anwendung
1. Öffnen Sie die mobile Anwendung
2. Melden Sie sich an
3. Wählen Sie das HB200LF Event
4. Klicken Sie auf "GO ON AIR"
5. Wählen Sie Band und Betriebsart
6. Bestätigen Sie mit "START SESSION"
7. Erlauben Sie der Anwendung die Standortbestimmung (Geolokalisation) - dies ist notwendig, um Ihren Operator-Gridsquare automatisch hinzuzufügen

## 5. "QRT" (Beenden)

### 5.1 Über die Web-Oberfläche
1. Gehen Sie zu "Dashboard" → "My Events"
2. Klicken Sie auf "STOP / QRT" bei dem HB200LF Event

### 5.2 Mobile Anwendung
1. Öffnen Sie die mobile Anwendung
2. Klicken Sie auf das "QRT" Button im aktiven Session-Bereich

## 6. Band-/Betriebsartwechsel

Wenn Sie während einer Sitzung das Band oder die Betriebsart ändern möchten:

1. Beenden Sie zunächst die aktuelle Sitzung mit "QRT"
2. Starten Sie eine neue Sitzung mit dem gewünschten Band und Modus
3. Die neue Sitzung wird automatisch in der Datenbank gespeichert

## 6.1 Spezielle Vorgehensweise für neuen Band/Modus Kombination
Wenn Sie eine neue Band/Modus Kombination betreiben möchten:

1. Beenden Sie die aktuelle Sitzung mit "QRT"
2. Wählen Sie das HB200LF Event aus
3. Klicken Sie auf "GO ON AIR"
4. Wählen Sie das neue Band und Modus aus
5. Bestätigen Sie mit "START SESSION"

## 7. QSO-Erfassung

### 7.1 Über die Web-Oberfläche
1. Gehen Sie zu "Dashboard" → "Logbook"
2. Verwenden Sie die Filterfunktionen, um QSOs zu finden
3. Bearbeiten Sie QSOs mit dem Stift-Symbol
4. Fügen Sie SWL-Einträge mit dem Kopfhörer-Symbol hinzu

### 7.2 Über die mobile Anwendung
1. Verwenden Sie die mobile Anwendung zur direkten QSO-Erfassung
2. Geben Sie den Rufzeichen-Code ein
3. Füllen Sie die RST-Werte aus
4. Speichern Sie das QSO automatisch

## 8. ADIF-Upload

### 8.1 Über die Web-Oberfläche
1. Gehen Sie zu "Dashboard" → "Upload Log"
2. Wählen Sie das HB200LF Event aus
3. Laden Sie Ihre ADIF-Datei hoch
4. Bestätigen Sie den Upload

### 8.2 Mobile Anwendung
1. Verwenden Sie die mobile Anwendung zum Upload
2. Wählen Sie das Event aus
3. Laden Sie die Datei hoch

## 9. Diplom-Generierung

### 9.1 Über die Web-Oberfläche
1. Gehen Sie zu dem HB200LF Event
2. Verwenden Sie die Rufzeichen-Suche
3. Suchen Sie nach Ihrem Rufzeichen
4. Wenn Sie die Anforderungen erfüllen, können Sie das Diplom herunterladen

### 9.2 Mobile Anwendung
1. Verwenden Sie die mobile Anwendung zur Rufzeichen-Suche
2. Wenn Sie die Anforderungen erfüllen, können Sie das Diplom herunterladen

## 10. QRZ.com Status

### 10.1 Anzeige auf QRZ.com
1. Nach dem "On Air" gehen Sie zu dem HB200LF Event
2. Kopieren Sie den QRZ.com Status-Link aus dem Bereich "QRZ.com On-Air Status"
3. Fügen Sie diesen Link in Ihre QRZ.com Profilbeschreibung ein

## 11. Admin-Funktionen

### 11.1 Log-Verarbeitung bei Upload
Beim Hochladen von ADIF-Dateien werden folgende Schritte durchgeführt:
1. QSOs werden auf Gültigkeit geprüft
2. Duplikate werden entfernt
3. QSOs werden in die Datenbank eingetragen
4. Rejected QSOs werden im System gelistet und können überprüft werden

### 11.2 Event erstellen
1. Gehen Sie zu "Dashboard" → "Admin" → "Events"
2. Klicken Sie auf "Create Event"
3. Füllen Sie die Event-Details aus
4. Legen Sie die Kriterien für das Diplom fest
5. Definieren Sie erlaubte Bands und Modes für die Aktivierung

### 11.3 Diplom-PDF-Vorlage erstellen
1. Gehen Sie zu "Dashboard" → "Admin" → "Events"
2. Wählen Sie das Event aus
3. Klicken Sie auf "Diploma Templates"
4. Laden Sie die PDF-Vorlage hoch
5. Verwenden Sie www.pdfescape.com zur Vorbereitung der PDF-Vorlage

### 11.4 PDF-Felder konfigurieren
1. Öffnen Sie die PDF-Vorlage in pdfescape.com
2. Definieren Sie die Felder für Rufzeichen, Diplom-Nummer, Datum, etc.
3. Bearbeiten Sie Schriftarten, Schriftgrößen und Offset-Werte
4. Generieren Sie eine Vorschau des Diploms

### 11.5 DX-Abfrage und Diplom-Download
DX-Operatoren können:
1. Ohne Login QSOs im System suchen
2. Ihre QSOs anzeigen lassen
3. Diplome herunterladen, wenn die Kriterien erfüllt sind

## 12. Betriebsregeln für Operatoren

1. Operatoren müssen sich beim Aktivieren "On Air" registrieren
2. Operatoren müssen sich beim Beenden "QRT" registrieren
3. Es ist nicht erlaubt, zwei Operatoren gleichzeitig auf demselben Band/Modus zu haben
4. Alle QSOs müssen korrekt geloggt werden
5. Die korrekte Verwendung des Gridsquare ist wichtig für die Diplom-Vergabe

## 13. Support

Bei Problemen wenden Sie sich an:
- **Administrator**: [Administrator Name]
- **E-Mail**: [Administrator E-Mail]