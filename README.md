# PushZentrale

Mit einer Instanz verwaltest du alle Push-Regeln in IP-Symcon. Jede Zeile verbindet eine Variable mit einer Bedingung, einer Meldungsart, einem Ton und einem Nachrichtentext. Das Modul registriert die Änderungen selbst. Eigene Ereignisse oder Ablaufpläne entfallen.

## Installation

1. Öffne in der Symcon-Verwaltungskonsole **Module Control** und füge die Bibliothek über `https://github.com/mb-stern/PushZentrale.git` hinzu. Bei einem privaten Repository benötigt der Symcon-Server Lesezugriff. Alternativ den entpackten Quellordner mit library.json als lokale Bibliothek verwenden.
2. Lege eine Instanz **PushZentrale** an. Füge unter **Globale Ziel-Visus für alle Regeln** über **+** eine oder mehrere Kachel- oder WebFront-Visualisierungen hinzu. Für Push müssen die Endgeräte registriert und die Symcon-Subskription gültig sein.
3. Füge unter **Push-Regeln** eine Zeile hinzu. Wähle Variable, Meldungsart und Ton. Jede globale Visu erreicht alle ihr zugeordneten Geräte.
4. Stelle die Bedingung ein und gib Titel und Nachricht ein. Lass die Regel zunächst deaktiviert, falls du noch keinen Versand möchtest. **Aktiv** einschalten und übernehmen startet die Überwachung. Bereits erfüllte Bedingungen können sofort eine Nachricht auslösen.
5. **Gespeicherte Regeln prüfen** prüft aktive Zeilen ohne eigenen Versand. Bei Fehlern bleiben die übrigen gültigen Regeln aktiv.

## Vorschläge für Batterien und Schalter

Öffne den Bereich **Vorschläge für Batterien und Schalter** und klicke auf **Variablen analysieren**. Filtere die Tabelle nach Raum, Name, ID oder Art. Markiere eine Zeile und wähle **Markierte Zeile übernehmen**. Der Entwurf erscheint deaktiviert in den Push-Regeln. Prüfe Richtung, Vergleichswert und Text, aktiviere die gewünschte Regel und speichere die Änderungen.

Die lokale Analyse berücksichtigt Namen, Ident, Symbole, Schaltaktionen und Darstellungen, darunter Schalter, Einheiten und Aufzählungen. Die benutzerdefinierte Darstellung hat Vorrang vor der Systemdarstellung. Klassische Profile ergänzen die Erkennung, sind aber keine Voraussetzung. Es werden keine Geräte geschaltet und keine Meldungen gesendet.

- Zuerst erscheinen Batterien, dann Fenster- und Türkontakte, Geräte wie Pumpen und Steckdosen, Licht und Relais, weitere Schalter und zuletzt Einstellungen wie FTP. Die Zuordnung ist ein Vorschlag. Prüfe insbesondere bei Kontakten, welcher Wert „offen“ bedeutet.
- Auch schaltbare Einstellungen können erscheinen. Variablen ohne erkennbare Merkmale können fehlen. Manuelle Regeln sind weiterhin möglich.
- Bereits in Regeln verwendete Variablen fehlen in den Vorschlägen. Ignorierte IDs werden direkt in der Instanz gespeichert. **Ignorierte wieder anzeigen** hebt alle Ausblendungen auf.

## Batteriegrenzen

Die Suche läuft unabhängig von Zusatzmodulen auf der eigenen Symcon-Installation. Sie wertet unter anderem LOWBAT, BATTERY_OK, Batteriestand, Batteriesymbole und Einheiten aus. Umgekehrte Statusmeldungen werden berücksichtigt. Bei Spannungswerten schlägt die Analyse eine Wechselgrenze vor. Für benannte, aufsteigende Stufen schlägt die Suche die niedrigste als leer und ab vier Stufen die zweite als schwach vor. Kontrolliere die Reihenfolge vor dem Aktivieren.

Unter **Batteriegrenzen** siehst du zwei Stufen. Bei 20 % erfolgt noch keine Meldung, bei 19 % die Wechselwarnung und bei 5 % der Alarm. Die optionale Grenze für wichtige Geräte ersetzt die 20 % durch 30 %. Es gibt keine zusätzliche Warnung bei 20 %. Speichere die Werte vor einer neuen Analyse. Die Regeloption **Batterieauswertung** bestimmt das Verhalten.

| Modus | Verhalten |
|---|---|
| Manuell | Die eingetragene Bedingung gilt. Bestehende Regeln behalten diesen Modus. |
| Prozent | Warnung unter 20 % |
| Prozent kritisch | Für wichtige Geräte manuell auswählen, Warnung unter 30 % |
| Matter 0–200 | Halbe Prozentpunkte, wahlweise mit der kritischen Grenze |
| Volt / Volt kritisch | Spannung mit den Grenzen des ausgewählten Zelltyps vergleichen |
| Batteriestufen | Vergleichswert als höchste schwache Stufe, leere Stufe separat |

Bei den Prozent- und Matter-Modi gelten die globalen Grenzen auch für schon gespeicherte Regeln. Der Vergleichswert im Editor ist dann nur der ursprüngliche Vorschlag. Bei höchstens 5 % folgt ein Alarm, auch nach einer Warnung. Zeitfenster, Anwesenheit, Verzögerung und Sperrzeit gelten weiterhin. Bei direktem Sprung auf leer kommt nur der Alarm. Im Modus Manuell erfolgt keine automatische Eskalation.

### Automatische Wechselvorschläge in Volt

Bei **Variablen analysieren** steht der Vorschlag direkt in der Trefferliste, etwa **Wechsel < 1,15 V**. Beim Übernehmen speichert die PushZentrale die ermittelte Spannungsgruppe in der deaktivierten Regel. Der Wert wandert beim Entladen nicht mit. Unter **Batteriegrenzen** kannst du die drei Voltwerte jeder Gruppe ändern. Die aktiven Voltregeln verwenden jeweils die gespeicherten Gruppengrenzen. **Volt kritisch** wählt die frühere Warnung.

Hinweise im Objektpfad wie CR2032, 2 × AA oder 9 V haben Vorrang. Fehlen sie, schätzt die Suche die Gruppe anhand der gemessenen Spannung. Bei 1,2 V wird beispielsweise eine übliche 1,5-V-Alkalibatterie angenommen. Eine einzelne Messung bestimmt weder Bauform noch Ladezustand eindeutig. Prüfe gekennzeichnete Schätzungen vor dem Aktivieren. Bei unplausiblen Werten bleibt die Regel gesperrt. Die Vorschläge gelten für nicht aufladbare Batterien und Messwerte in Volt.

| Gruppe | Wechsel unter (V) | Kritische Geräte unter (V) | Leer bis einschliesslich (V) |
|---|---:|---:|---:|
| 1,5 V Alkali | 1,150 | 1,200 | 1,050 |
| 1,55 V | 1,400 | 1,425 | 1,300 |
| 3 V | 2,580 | 2,673 | 2,300 |
| 4,5 V | 3,900 | 4,050 | 3,525 |
| 6 V | 5,160 | 5,347 | 4,600 |
| 9 V | 7,335 | 7,680 | 6,300 |
| 12 V | 9,833 | 10,167 | 8,750 |
| 2 × 1,5 V Alkali | 2,300 | 2,400 | 2,100 |
| 3 V Lithium (CR) | 2,540 | 2,620 | 2,200 |
| 1,5 V Lithium | 1,450 | 1,500 | 1,300 |

Die Startwerte sind aus den [DG65-Spannungskurven](https://github.com/DG65/Batteriewaechter/blob/beta/Batteriewaechter/BWACHZelle.php) für 20 %, 30 % und 5 % interpoliert. Bei mehrdeutigen Gruppen sind es eigene Näherungen aus dem Mittel passender Bauarten. Für 3 V ohne Typangabe zählen eine Lithiumzelle sowie zwei Alkalizellen oder zwei Lithium-AA in Reihe. Die Voltwerte bleiben unabhängig von späteren Änderungen der Prozentgrenzen. Es besteht keine Abhängigkeit vom Batteriewächter. Bestehende manuelle Regeln bleiben unverändert.

## Testversand

Markiere eine Regel und klicke unter der Tabelle auf **Markierte Regel testen**. Nach Bestätigung sendet die PushZentrale an alle ausgewählten Visus eine echte Nachricht mit dem Titel, Text und Ton der Regel. Sie setzt den aktuellen Variablenwert ein und stellt dem Titel TEST voran.

Der Test funktioniert auch bei deaktivierten Regeln. Er überspringt Bedingungen und Zeitfilter und verändert den Versandstatus nicht. Die Rückmeldung zeigt für jede Visu, ob Symcon die Nachricht angenommen hat. Sie bestätigt keine Zustellung am Telefon.

## Mehrere Empfänger

Wähle beispielsweise oben die Telefon- und die Tablet-Visu aus. Alle aktiven Regeln senden an beide. Um ein Ziel für alle Regeln zu entfernen, lösche seine Zeile in der globalen Liste.

**Umstieg von Einzelzielen** – Die Liste startet leer. Das bisherige Standardziel und Ziele aus einzelnen Regeln werden ignoriert. Prüfe die aktiven Regeln und wähle die gemeinsamen Empfänger einmal neu aus. Ohne gültige Ziele erfolgt kein Versand.

Pro Regel wird jede Visu nur einmal angesprochen. Ist dasselbe Gerät bei mehreren ausgewählten Visus registriert, kann es dennoch mehrere Nachrichten erhalten.

Versandstatus, Sperrzeit und Wiederholung gelten je Ziel. Ein fehlerhaftes Ziel blockiert die anderen nicht. Bei einer bereits erfüllten Bedingung kann eine neu hinzugefügte Visu eine erste Meldung erhalten.

## Beispiele

| Variable | Bedingung | Art | Ton | Nachricht | Verzögerung |
|---|---|---|---|---|---|
| Waschmaschine fertig | Ein | Info | bell | Die Wäsche ist fertig. | 0 Min. |
| Fenster Bad offen | Ein | Warnung | digital | Bitte schliesse das Fenster. | 15 Min. |
| Gefrierschrank | > −15 | Alarm | siren | Temperatur bei {wert} °C | 5 Min. |

Für negative Werte das normale Minuszeichen eingeben, etwa `-15`. **Ein/Aus** gilt für boolesche Variablen. Zahlen lassen sich mit =, !=, <, <=, > und >= vergleichen. Für Text gelten = und != mit exakter Schreibweise.

## Verhalten

- **Info, Warnung und Alarm** stehen am Anfang des Titels. Die Stufe ändert keine Systemeinstellungen am Telefon. Der ausgewählte Ton wird an [Kachel](https://www.symcon.de/en/service/documentation/module-reference/visualizations/tile-visualization/visu-postnotificationex/) oder [WebFront](https://www.symcon.de/de/service/dokumentation/modulreferenz/visualisierungen/webfront-visualisierung/wfc-pushnotification/) übergeben. Die Wiedergabe hängt von App und Gerät ab.
- **Platzhalter** in Titel und Nachricht sind `{name}` (Variablenname), `{wert}` (Rohwert bzw. Ein/Aus) und `{zeit}` (Uhrzeit). Der Titel einschliesslich Meldungsart wird auf 32 Zeichen und der Text auf 256 Zeichen begrenzt.
- **Verzögerung** verlangt eine durchgehend erfüllte Bedingung. **Sperrzeit** legt den Mindestabstand zwischen zwei Meldungen fest. **Wiederholung** erinnert bei anhaltender Bedingung. Alle Zeiten in Minuten, 0 deaktiviert die jeweilige Funktion. Bei gleichzeitiger Sperrzeit und Wiederholung gilt der längere Abstand.
- **Zeitfenster** in Serverzeit, Beginn inklusive, Ende exklusiv. Gleiche Zeiten erlauben den ganzen Tag. 22:00 bis 06:00 funktioniert über Mitternacht. Optional eine boolesche Anwesenheitsvariable auswählen. Mit „Nur bei Abwesenheit“ gilt deren Wert Aus.
- **Entwarnung** wird nur nach erfolgreichem Versand und innerhalb der Freigaben gesendet. Feld leer lassen, um sie abzuschalten. Bei erneuter Freigabe wird eine noch bestehende Meldung nachgeholt, eine vergangene Entwarnung entfällt.
- Änderungen werden direkt verarbeitet. Ein zusätzlicher 15-Sekunden-Timer prüft fällige Meldungen. Identische Regeln teilen sich einen Versandstatus. Bearbeitete Regeln starten neu. Versandfehler erscheinen im Symcon-Log.
- Für einen ersten Praxistest eine ausgeschaltete Testvariable wählen, Bedingung Ein und Wiederholung 0 setzen. Die Regel aktivieren und speichern. Beim Einschalten sollte genau eine Meldung eintreffen. Beim Ausschalten folgt die optionale Entwarnung.

## Entwicklung

`php -n tests/test.php` prüft die Regellogik mit simulierten Symcon-Funktionen ohne Nachrichtenversand. Die Tests ersetzen keinen Praxistest in der Konsole und auf dem Endgerät.

Bis zur Veröffentlichung bleibt die Version auf 1.0 ohne laufende Revision. Während der Inbetriebnahme erhalten `main`, `beta` und `development` denselben Stand. Nach erfolgreichem Praxistest erfolgen weitere Änderungen nur auf `development`.

## Lizenz

[MIT](LICENSE) · Copyright (c) 2026 mb-stern
