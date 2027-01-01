# InfoCenter

**Version 1.0 · Erste Beta**

Das Modul setzt laut `library.json` mindestens IP-Symcon 8.1 voraus. Die bisherige Praxisprüfung erfolgte mit Symcon 10.0.

Das InfoCenter bündelt aktive Meldungen, Alarme und Gerätezustände in einer IP-Symcon-Kachel. Für jeden Melder kannst du die **sechs Nachrichtenkanäle** frei kombinieren oder die Meldung nur in der Kachel anzeigen.

## Sechs Nachrichtenkanäle

**LaMetric, Voice Monkey und Pushover** unterstützt das InfoCenter direkt. Dafür brauchst du keine zusätzlichen Symcon-Module. **Push, E-Mail und SMS** nutzen die vorhandenen Schnittstellen von IP-Symcon.

| Kanal | Anbindung | Was du einrichtest |
| --- | --- | --- |
| LaMetric | Direkt über die lokale Geräte-API | IP-Adresse und API-Schlüssel der LaMetric TIME |
| Voice Monkey | Direkt über die Voice Monkey API V3 | API-Token, Lautsprecher und Alexa-Routine je Ausgabegerät |
| Push | IP-Symcon | Eine oder mehrere Kachel- oder WebFront-Visualisierungen mit registrierten Endgeräten |
| E-Mail | IP-Symcon | Eine oder mehrere konfigurierte SMTP-Instanzen |
| SMS | IP-Symcon | SMS-Instanz und Telefonnummern der Empfänger |
| [Pushover](#pushover-einrichten) | Direkt über die Pushover-API | Ein API Token und je Konto oder Gruppe ein User Key oder Group Key |

## Installation

Bei einem Update bleiben Bibliotheks-ID, Modul-ID und Funktionspräfix `PZST` gleich. Git-Updates behalten den bisherigen lokalen Ordnernamen bei. Für die Beta mit [Pushover](#pushover-einrichten) wähle den Branch `beta`. Auf `development` liegen laufende Änderungen.

1. Öffne in der Symcon-Verwaltungskonsole **Module Control** und füge die Bibliothek über `https://github.com/mb-stern/InfoCenter.git` hinzu. Bei einem privaten Repository benötigt der Symcon-Server Lesezugriff. Alternativ den entpackten Quellordner mit library.json als lokale Bibliothek verwenden.
2. Lege eine Instanz **InfoCenter** an. Öffne unten **Nachrichtenkanäle** und richte die gewünschten Ausgaben ein. Für Push wählst du unter **Push → Visualisierungen für Push-Benachrichtigungen** über **Aktiv** eine oder mehrere automatisch erkannte Kachel- oder WebFront-Visualisierungen. Die Endgeräte müssen für Push registriert und die Symcon-Subskription gültig sein.
3. Füge unter **Melder** eine Zeile hinzu und wähle Variable und Gruppe. Direkt unter **Gruppe** wählst du die **Meldungsart** (Info, Warnung oder Alarm). Sie bestimmt die Farbe des Meldepunkts in der Kachel auch bei ausgeschaltetem Push. Bei aktivem Push erscheint die Meldungsart im Titel. Den Push-Ton wählst du im Bereich **Push**. Aktiviere die gewünschten Ausgaben. Jede ausgewählte Visualisierung erreicht alle ihr zugeordneten Geräte.
4. Stelle die Bedingung ein. Titel und Nachricht kannst du bei Bedarf anpassen. Neue Melder sind standardmässig aktiv. Schalte **Aktiv** aus, wenn du den Melder vorerst nur speichern möchtest. **Aktiv** einschalten und übernehmen startet die Überwachung. Bereits erfüllte Bedingungen können sofort eine Nachricht auslösen.
5. Beim **Übernehmen** prüft das InfoCenter alle aktiven Melder. Fehler stehen mit Zeilennummer und Ausgabe unter der Konfiguration. Gültige Ausgaben bleiben aktiv. Die Prüfung selbst verschickt nichts.

## Zusatzbedingungen

Die Zahl neben **Zusatzbedingungen** zeigt die Anzahl der eingetragenen Bedingungen. Klappe direkt unter **Variable** den Abschnitt **Zusatzbedingungen** auf. Füge über **+** eine Zeile pro Bedingung hinzu. Wähle jeweils die Variable und den gewünschten Zustand oder Vergleichswert. Bestehende Einzelbedingungen erscheinen als erste Zeile.

- **Alle Bedingungen (UND)** erfordert, dass jede Zeile zutrifft.
- **Mindestens eine Bedingung (ODER)** lässt bereits einen Treffer genügen.

Der Melder prüft die Bedingungen bei Änderungen der beteiligten Variablen. Zum Entfernen einer Bedingung lösche ihre Zeile, bestätige den Melder mit **OK** und klicke in der Instanz auf **Übernehmen**. Nach dem Löschen der letzten Zeile gilt nur noch der Hauptauslöser. Die erste Zeile aktiviert die Zusatzbedingung automatisch. Ab zwei Zeilen erscheint die Auswahl zwischen UND und ODER. Auch früher pausierte Einträge gelten, solange sie in der Liste stehen.

Beispiel für eine Warnung bei offenem Fenster während der Abwesenheit

1. Fensterkontakt als Variable und **Geöffnet** als Auslöser wählen.
2. Unter **Zusatzbedingungen** über **+** für **Anwesenheit** den Zustand **Abwesend** wählen. Soll die Warnung nur bei eingeschalteter Heizung erfolgen, füge **Heizung → Ein** hinzu und wähle **Alle Bedingungen (UND)**.
3. Die gewünschten Kanäle aktivieren. Sind alle gewählten Bedingungen erfüllt, erscheint das offene Fenster in der Kachel und du erhältst die Warnung. Das gilt auch, wenn das Fenster beim Verlassen bereits offen ist.

Zusatzbedingungen steuern die Anzeige aktiver Meldungen und alle automatischen Ausgaben. Der Überwachungszähler und manuell ausgelöste Tests bleiben davon unabhängig.

## Solarleistung regelmässig melden

1. Leistungsvariable in Watt auswählen. Unter **Gruppe** den Eintrag **Intervallmeldungen** wählen und als Gerätebezeichnung **Solarleistung** eintragen.
2. Im Feld **Intervall in Minuten** beispielsweise **30** einstellen. Möglich sind 1 bis 1440 Minuten. Bestehende Melder mit **Nach Zeitintervall** bleiben in ihrer bisherigen Gruppe aktiv.
3. Bei Bedarf als Zusatzbedingung **Wechselrichter eingeschaltet** wählen.
4. Den gewünschten Kanal aktivieren. Mit `Solarleistung aktuell {messwert}` erhältst du etwa „Solarleistung aktuell 1234 W“, wenn die Variable in Symcon die Einheit W hat.

Die erste Meldung folgt nach einem vollständigen Intervall. Ist die Zusatzbedingung nicht mehr erfüllt, stoppt das Intervall. Beim erneuten Einschalten beginnt es von vorn. Jede fällige Intervallmeldung erscheint ohne Gruppenüberschrift in einer eigenen Zeile an der Position der Intervallmeldungen, zum Beispiel „Solarleistung · 1234 W“. Der Messwert bleibt ab der Fälligkeit für einen Prüfzyklus von etwa 15 Sekunden sichtbar. Beim nächsten Prüflauf verschwindet die Meldung automatisch. Dazwischen bleibt die Intervallmeldung ausgeblendet. Das gilt auch ohne Versandkanal. Die Prüfung auf fällige Meldungen läuft alle 15 Sekunden. Verpasste Termine werden nicht gesammelt nachgesendet.

## Pushover einrichten

**Ein API-Token für mehrere Empfänger** genügt. Der Token kennzeichnet die sendende Anwendung. Jeder User Key kennzeichnet ein Empfängerkonto, jeder Group Key eine [Zustellgruppe](https://pushover.net/api/groups). Die Empfänger brauchen keine eigene API-Anwendung. Du kannst Pushover unabhängig vom Symcon-Push oder zusammen mit ihm verwenden.

1. Melde dich bei [Pushover](https://pushover.net/) an und registriere mindestens ein Gerät in der App. Kopiere deinen **User Key**. Für mehrere Personen kannst du stattdessen den **Group Key** einer Zustellgruppe verwenden.
2. [Erstelle eine Anwendung](https://pushover.net/apps/build), zum Beispiel „InfoCenter“, und kopiere ihren **API Token**.
3. Öffne **Nachrichtenkanäle → Pushover** und trage den API Token einmal für die ganze Instanz ein.
4. Klicke in **Pushover-Konten und Gruppen** auf **Hinzufügen**. Vergib einen eindeutigen Namen und trage den **User Key** des Benutzers oder den **Group Key** der Gruppe ein. Wiederhole das für alle gewünschten Ziele.
5. Markiere eine Zeile. **Schlüssel prüfen** prüft dieses Konto ohne Versand. **Testnachricht senden** sendet eine echte Nachricht an das markierte Konto oder die ganze markierte Gruppe. Beide Schaltflächen verwenden die aktuellen Eingaben.
6. Klicke auf **Übernehmen**. Öffne einen Melder und aktiviere **Über Pushover senden**. Wähle die gewünschten Empfänger über die Schalter aus. **Pushover testen** verwendet die gerade ausgewählten Empfänger und Texte vor dem Speichern. Ohne Auswahl wird nichts gesendet.

Beispiel für die Auswahl im Melder

| Melder | Stefan | Jeannette | Familie (Gruppe) |
| --- | --- | --- | --- |
| Waschmaschine fertig | Aus | Ein | Aus |
| Wasseralarm | Aus | Aus | Ein |

Jedes ausgewählte Ziel erhält eine eigene Anfrage. Wer zusätzlich über eine Gruppe ausgewählt ist, kann die Nachricht doppelt erhalten. Eine Symcon-Visualisierung ist nicht erforderlich. Pushover erhält Titel und Text über HTTPS.

**Beim Update** erscheint der bisherige Schlüssel als **Bisheriges Konto**. Bestehende Pushover-Melder behalten dieses Ziel. Du kannst Konten umbenennen und umsortieren. Neue Konten sind in den Meldern zunächst abgewählt. Wenn du einen Schlüssel ersetzt oder ein Konto löschst, prüfe die Auswahl in den betroffenen Meldern.

**Normal** respektiert Ruhezeiten. **Hoch** kann Ruhezeiten übergehen. **Leise** unterdrückt Ton und Vibration, **Still** legt die Nachricht nur in der App ab. Der Standardton kommt aus der App. Entwarnungen verwenden keinen ausgewählten Alarmton und höchstens normale Priorität. Eine leere Entwarnung bleibt ausgeschaltet.

Die [Pushover-API](https://pushover.net/api) erlaubt 250 Zeichen im Titel und 1.024 Zeichen im Text. Das InfoCenter kürzt längere Eingaben. Eine Bestätigung bedeutet, dass Pushover die Nachricht angenommen hat. Bei einer Ablehnung aufgrund ungültiger Eingaben oder eines erschöpften Kontingents wird der Auftrag nicht automatisch wiederholt.

### Pushover-Monatskontingent

Unter **Nachrichtenkanäle → Pushover** zeigt das InfoCenter das Monatslimit des Absenderkontos, den Verbrauch als Anzahl und Prozentwert, die verbleibenden Nachrichten, den nächsten Rücksetzzeitpunkt und den Stand der Anzeige. Die Zeiten entsprechen der Zeitzone des Symcon-Servers. Alle Anwendungen desselben Absenderkontos teilen sich das Kontingent.

Für ein persönliches Konto sind laut [Pushover](https://pushover.net/api#limits) monatlich **10.000 Nachrichten kostenlos**. Entscheidend ist die Zahl der erreichten Benutzerkonten.

| Versand | Verbrauch |
| --- | ---: |
| Ein Benutzer mit Smartphone und Tablet | 1 Nachricht |
| Zwei einzeln ausgewählte Benutzer | 2 Nachrichten |
| Eine Gruppe mit vier aktiven Benutzern | 4 Nachrichten |

**Beispiel Solarleistung** – Alle zwei Minuten rund um die Uhr ergeben in 30 Tagen 21.600 Nachrichten pro Benutzer. Bei einem Intervall von 30 Minuten sind es 1.440. Mit einer Zusatzbedingung wie „Solarleistung grösser als 0 W“ kannst du den Versand weiter einschränken.

Beim automatischen Versand und bei Testnachrichten liest das InfoCenter die Werte direkt aus der [Pushover-Antwort](https://pushover.net/api#limits). Dafür ist keine weitere Anfrage nötig. Fehlen die Angaben, bleibt der letzte bekannte Stand erhalten. Nach dem Monatswechsel wird ein abgelaufener Stand beim erneuten Öffnen nicht mehr angezeigt.

Mit **Kontingent aktualisieren** kannst du den aktuellen Stand auch ohne Versand und ohne Empfängerauswahl abrufen. Der Button verwendet den gerade eingetragenen API Token. Bei einem ungespeicherten Token siehst du eine Vorschau. Der gespeicherte Stand bleibt dabei unverändert.

## SMS über Symcon

1. Unter **Nachrichtenkanäle → SMS** die gewünschten Symcon-SMS-Instanzen unter **Aktiv** freischalten. Eine bisher hinterlegte Instanz wird übernommen.
2. Über **+** für jede Person einen Namen und eine Mobilnummer mit Ländervorwahl eintragen. Sowohl `+41` als auch `0041` sind möglich. Danach **Übernehmen** wählen. Doppelte Nummern werden nur einmal verwendet.
3. Beim gewünschten Melder **Per SMS senden** aktivieren und die Empfänger einzeln einschalten. Bei einer einzigen aktiven SMS-Instanz genügt **Automatisch**. Bei mehreren aktiven Instanzen genau eine pro Melder auswählen. So wird jede Nummer nur einmal angeschrieben. Ist die gewählte Instanz nicht verfügbar, erfolgt kein Wechsel auf eine andere. Die Schalter zeigen den Namen und die letzten vier Ziffern. Eine neue oder geänderte Nummer muss ausdrücklich ausgewählt werden.
4. Den vorgeschlagenen Kurztext anpassen und bei Bedarf eine Entwarnung hinterlegen. Die Vorschau zeigt den auf 160 Zeichen begrenzten Text. **SMS testen** sendet nach Bestätigung eine echte SMS mit dem Zusatz TEST an jeden eingeschalteten Empfänger.

In SMS schreibt das InfoCenter Umlaute und ß automatisch um. Aus „Tür geöffnet“ wird „Tuer geoeffnet“. Das gilt für Vorschau, Test, Meldung und Entwarnung. Die Umschreibung erfolgt nach dem Einsetzen der Platzhalter und vor der Begrenzung auf 160 Zeichen. Die übrigen Kanäle behalten die Originalschreibweise.

Jede SMS kann Kosten verursachen. Bei Intervallmeldungen fällt der Versand pro Empfänger für jedes Intervall an. Ein erfolgreicher Aufruf von [SMS_Send](https://www.symcon.de/de/service/dokumentation/modulreferenz/benachrichtigungen/sms/sms-send/) bestätigt die Annahme durch das Modul. Die Zustellung am Telefon wird nicht geprüft.

## E-Mail über Symcon

Öffne **Nachrichtenkanäle → E-Mail (SMTP)**. Die Liste zeigt die vorhandenen SMTP-Instanzen automatisch an. Schalte die gewünschten Instanzen unter **Aktiv** ein und klicke auf **Übernehmen**. Absender, Empfänger und Zugangsdaten verwaltest du in der jeweiligen Symcon-Instanz.

Aktiviere **Per E-Mail senden** bei den gewünschten Meldern. Direkt darunter hat jede zentral aktivierte SMTP-Instanz einen Schalter mit ihrem Namen und ihrer ID. Schalte pro Melder eine oder mehrere Instanzen ein. Ohne Auswahl wird keine E-Mail versendet. Bereits aktive E-Mail-Melder ohne bisherige Einzelauswahl behalten beim Umstieg die zentral aktivierten Ziele. Betreff und Text unterstützen Platzhalter wie `{gerät}`, `{messwert}` und `{meldung}`. Für Warnungen kannst du einen eigenen Entwarnungstext hinterlegen. **E-Mail testen** sendet nach Bestätigung eine echte Mail über die im Melder eingeschalteten Instanzen.

## Gruppen in der Kachel

Beim Update bleibt die bisherige Reihenfolge erhalten. Ziehe zum Sortieren unter **Melder** eine Zeile per Drag-and-drop an die gewünschte Stelle und klicke auf **Übernehmen**. Ab dann bestimmt der erste aktivierte Melder jeder Gruppe ihre Position in der Kachel. Das gilt auch für **Fertigmelder** und **Intervallmeldungen**, die vorher am Schluss standen. Innerhalb jeder Gruppe gilt ebenfalls die Listenreihenfolge. Zusatzbedingungen können einzelne Melder ausblenden, ohne die Position der Gruppe zu verändern.

Wähle eine Variable und die passende Gruppe. Die Felder darunter passen sich an die Auswahl an. Über **+ Eigene Gruppe** kannst du weitere Gruppen anlegen. Die Ausgabe bleibt für alle Gruppen gleich aufgebaut.

- **Tür-/Fensterkontakte** zeigt den Auslösezustand von Fenstern und Türen. Bestehende Melder der Gruppe „Kontakte“ bleiben erhalten.
- **Warnmeldungen** bündelt Sensoren und andere Warnzustände. Als Sensortyp stehen **Messwert oder Status**, **Wasser** und **Feuchtigkeit** zur Wahl. Eindeutig erkannte Wasser- und Feuchtigkeitsmelder werden mit der Meldungsart **Alarm** vorgeschlagen.
- **Hinweise** ist für allgemeine Informationen gedacht. Bei Auswahl der Gruppe wird **Info** als Meldungsart vorgeschlagen. Du kannst sie ändern. Liegt kein Hinweis vor, erscheint ein grüner Haken mit **Keine aktiven Hinweise**.
- Beim Update erscheinen bisherige Melder der Gruppe **Sensoren** automatisch unter **Warnmeldungen**, auch ohne erneute Suche. Beim nächsten Übernehmen wird die Zuordnung gespeichert. Auslöser, Zusatzbedingungen, Meldungsart, eigene Texte und Kanäle bleiben erhalten. Eigene Gruppen bleiben bestehen. Auch die bisherigen Gruppennamen „Warnmeldung“ und „Warnmeldungen“ werden weiterhin zusammengefasst.
- **Batterien** zeigt pro Gerät eine Zeile, etwa „Gefrierschrank · Batterie wechseln · 2,50 V“. Bei Erreichen der Alarmschwelle wechselt dieselbe Zeile zu „Gefrierschrank · Batterie leer · 2,30 V“. Prozentwerte und Batteriestufen erscheinen ebenfalls hinter dem Hinweis. Bei einem reinen LOW_BAT-Signal entfällt der Messwert.
- **Fertigmelder** unterstützt Leistung mit Wartezeit, Programmstatus oder eine einzelne Fortschrittsvariable von 0 bis 100 %.
- **Intervallmeldungen** zeigt aktuelle Messwerte und sendet sie auf Wunsch in regelmässigen Abständen.

| Variable | Melden bei | Gruppe | Automatisch Push senden |
|---|---|---|---|
| Fenster Bad | Offen | Tür-/Fensterkontakte | Aus |
| Fenster Küche | Offen | Tür-/Fensterkontakte | Aus |
| Wassersensor Keller | Wasser erkannt | Warnmeldungen | Ein, Meldungsart Alarm |

Die Analyse zeigt Gruppe und Versandart je Vorschlag an. Wenn du die Variable eines Melders wechselst, schlägt das InfoCenter passende Einstellungen vor. Prüfe sie vor dem Aktivieren. Fenster und Türen werden zunächst nur angezeigt. Bei eindeutiger Batteriewarnung ist ein Warn-Push voreingestellt. Wasser und erkannte Feuchtigkeit lösen jeweils einen Alarm mit Alarmton aus. Melden beide Signale, können zwei Pushs eintreffen. Der Sammelstatus bleibt auf „Nur Liste“. Einstellungen lassen sich je Melder ändern. Bestehende Melder werden nicht automatisch umgestellt.

Unter **Melder suchen und hinzufügen → Variablen analysieren** erscheinen für eindeutige Fenster-, Tür- und Wassertreffer Schaltflächen mit Anzahl. Die Sammelübernahme aktiviert alle eindeutigen Treffer der gewählten Gruppe. Sie berücksichtigt bereits konfigurierte und ignorierte Variablen, aber nicht den Textfilter. Erst beim Speichern starten die Melder. Bei Wasser oder Feuchtigkeit kann dann sofort ein Alarm ausgelöst werden.

Die Liste zeigt für jede Gruppe eine Zusammenfassung. Sind alle überwachten Kontakte als geschlossen gemeldet, erscheint eine einzige Zeile „Alle Tür-/Fensterkontakte geschlossen“. Bei offenen Kontakten erscheinen die betroffenen Fenster und Türen mit Namen. Unbekannte Zustände oder fehlende Werte ergeben keine pauschale Entwarnung. Ein Tipp auf die Zeile öffnet die Gruppe. Grundlage sind die letzten Symcon-Werte der aktiven Melder. Die Kachel zeigt gelöschte Variablen mit der zuletzt gespeicherten Bezeichnung und ID, fehlende Erstwerte, Instanzfehler und gemeldete Nichterreichbarkeit. Ohne Gruppe erscheinen diese Hinweise unter **Kommunikation**. Bei HomeMatic wird auch UNREACH auf Kanal 0 derselben Geräteadresse und Verbindung geprüft. Ohne Statussignal ist eine Funkstörung nicht zuverlässig erkennbar. Ein unveränderter Zustand allein gilt nicht als Fehler.

Ein Tipp auf die Gruppe blendet zusätzliche Details ein oder aus. Alle aktuellen Meldungen stehen direkt unter der jeweiligen Rubrik.

- **Aktiv** muss auch für reine Anzeige eingeschaltet sein. Schalte alle Ausgaben aus, wenn der Melder nur in der Gruppe erscheinen soll. Hierfür ist keine Ziel-Visu erforderlich. Bestehende Melder bleiben ohne Gruppe mit automatischem Versand erhalten.

## Kachel-Visualisierung

Füge die Instanz **InfoCenter** als eigene Kachel zur gewünschten Visualisierung hinzu. Sie übernimmt Schrift und Farben des Symcon-Themes.

Ab **Symcon 9.1** kannst du die Kachel über das Maximieren-Symbol im Vollbild öffnen. Auf älteren unterstützten Versionen verwendet das InfoCenter automatisch die normale HTML-Kachel.

- Eigene Gruppen zeigen bei normalem Zustand einen grünen Haken und **Keine aktiven** gefolgt vom Gruppennamen. Wähle dafür am besten einen Namen im Plural, zum Beispiel **Wasseralarme** für **Keine aktiven Wasseralarme**. Tippe auf die Gruppe, um den Zähler zu sehen.
- Jede aktive Meldung erscheint genau einmal unter ihrer Rubrik. Bei normalem Zustand verschwindet sie automatisch. Ein grüner Haken zeigt an, dass alles in Ordnung ist. Störungen und fehlende Messwerte bleiben sichtbar.
- Aktive Melder ohne eigene Gruppe erscheinen unter **Meldungen**. Bei **Tür-/Fensterkontakte** siehst du nur offene Fenster und Türen. **Batterien** zeigt die betroffenen Geräte mit dem aktuellen Wert.
- **Fertigmelder** fasst laufende Geräte und heutige Programmenden zusammen. Geräte im Ruhezustand sind in der kompakten Ansicht ausgeblendet. Ist kein Gerät aktiv und keine Fertigmeldung mehr sichtbar, steht dort **Keine Geräte in Betrieb**.
- Tippe auf **Fertigmelder**, um die verfügbaren Zeiten und die Anzahl überwachter Melder zu sehen. Beim Öffnen einer anderen Gruppe oder Intervallmeldung schliesst sich die bisherige Ansicht.
- Tippe auf den Zähler, zum Beispiel **4 überwacht**, um alle Melder der Gruppe mit Variablenpfad und aktuellem Wert zu sehen. Bei den Fertigmeldern siehst du hier auch die ruhenden Geräte. Erneutes Tippen auf den Zähler schliesst die Liste. Die kompakte Ansicht bleibt unverändert.
- Jeder aktivierte Melder zählt einmal. Das gilt auch für mehrere Melder mit derselben Variable. Deaktivierte Melder und zusätzliche Nachrichtenziele erhöhen den Zähler nicht.
- Auch wenn bei allen Meldern einer Gruppe die Zusatzbedingungen unerfüllt sind, bleibt der Zähler sichtbar. In den Details steht beim jeweiligen Melder **Zusatzbedingung nicht erfüllt**. Fehlende Werte sind als nicht verfügbar gekennzeichnet.
- Beim Update entfällt die bisherige Aufgabenansicht. Bereits versendete Nachrichten bleiben auf dem jeweiligen Endgerät erhalten.

## Melder bearbeiten

Wähle eine beliebige Variable im Objektbaum. Unter **Melden bei** erscheinen die passenden Bedingungen.

- Schalter zeigen die beiden beschrifteten Zustände, beispielsweise **Offen** oder **Geschlossen**.
- Bei einem Integer mit Assoziationen wählst du beispielsweise **Fertig (3)**. Der Melder vergleicht den hinterlegten Wert. Die Beschriftung kann sich ändern.
- In Meldern und Zusatzbedingungen wählst du zuerst **Gleich** oder **Ungleich** und darunter separat den **Zustand**. Für PontosBase wählst du **Ungleich** und **NO ALARM (FF)**. Damit löst jeder abweichende Code aus. Bestehende direkte Zustandsauswahlen werden als **Gleich** mit dem bisherigen Zustand geöffnet.
- Über **Freier Wert** kannst du auch den Rohwert oder die exakte Bezeichnung eingeben. Ohne hinterlegte Zustände erscheint das Eingabefeld direkt. Unterstützt werden Schalter, Ganzzahlen, Gleitkommazahlen und Text mit klassischen Profilen oder neuen Variablendarstellungen.
- Rohwerte haben Vorrang vor gleichlautenden Bezeichnungen. Bei Zahlen vergleichen alle sechs Operatoren eine eingegebene Zahl direkt mit dem Messwert. Dezimalpunkt und Dezimalkomma sind erlaubt. Für **kleiner** oder **grösser** und deren Varianten mit **gleich** ist eine Zahl erforderlich.
- Bei einem beschrifteten Wertebereich wie **Normal (1.5 bis 3.5)** erfasst die Auswahl oder die Eingabe **Gleich** mit `Normal` den ganzen Bereich einschliesslich beider Grenzen. **Gleich** mit `1,5` prüft ausschliesslich den Zahlenwert 1,5. In Nachrichten zeigt `{wert}` die Bezeichnung und `{roh}` den Rohwert.
- Übernommene Batterievorschläge nutzen zunächst die automatische Auswertung. Ein anderer Auslöser wechselt zum manuellen Vergleich.

**Hinweis zum Update:** Zeitfenster, Anwesenheit, Verzögerung, Sperrzeit und Wiederholungen entfallen auch bei vorhandenen Meldern. Prüfe vor dem Update, welche aktiven Melder dadurch sofort auslösen könnten.

## Fertigmelder

Die Suche schlägt unter anderem Waschmaschinen, Tumbler, Geschirrspüler, Backöfen, 3D-Drucker und Ladegeräte vor, wenn der Objektpfad zum Gerät passt. Sie berücksichtigt Leistung, beschriftete Programmzustände und boolesche Lauf- oder Fertigsignale. Übernimm den passenden Vorschlag und prüfe ihn vor dem Aktivieren. Für Leistung sind höchstens 5 W (0,005 kW) über zwei Minuten voreingestellt. Bei unbekannter Einheit prüfe bitte besonders den Grenzwert.

Die Laufzeit beginnt mit dem erkannten Start. Bei einem Status mit einer Beschriftung wie „Läuft“ wartet das InfoCenter auf diesen Zustand. Bei Leistung endet die Messung mit dem ersten Wert der bestätigten Ruhephase. Eine kürzere Pause unterbricht den Lauf nicht. Die Wartezeit zählt nicht zur Laufzeit. Läuft das Gerät schon beim Einrichten, bleibt der Start unbekannt. Die Vorschau kennzeichnet fehlende Zeiten mit „–“. Automatische Texte lassen unbekannte Zeiten weg.

| Platzhalter | Beispiel |
| --- | --- |
| `{startzeit}` | 08:15 |
| `{endzeit}` | 09:57 |
| `{laufzeit}` | 1:42:00 |
| `{fortschritt}` | 42,5 % (bei Prozentmeldern) |

Beispiel für eine eigene Meldung — `{gerät} ist fertig. Von {startzeit} bis {endzeit} Uhr, Dauer {laufzeit}.` Die automatische Ansage lautet beispielsweise „Die Waschmaschine ist fertig. Das Programm hat eine Stunde und 42 Minuten gedauert.“

Wähle die Variable und die Gruppe **Fertigmelder**. Unter **Fertig bei** legst du fest, wie das Gerät sein Programmende signalisiert. Ein bereits erfüllter Zustand beim Einrichten löst keine Benachrichtigung aus.

- **Fortschritt** — Wähle als einzige Variable den aktuellen Programmfortschritt (Integer oder Float von 0 bis 100) und unter **Fertig bei** die Option **100 % (Fortschritt)**. 0 % steht für Ruhezustand. Ein Wert über 0 und unter 100 zeigt einen laufenden Vorgang mit Prozentwert und Balken an. Bei 100 % folgt einmalig die Fertigmeldung, sofern zuvor ein laufender Vorgang erkannt wurde. Setzt das Gerät den Wert danach auf 0 % zurück, bleibt die Fertigmeldung mit Endzeit sichtbar. Ein Rücksetzen vor 100 % gilt als Abbruch. Werte ausserhalb des Bereichs lösen keine Meldung aus. Für eigene Texte auf allen sechs Kanälen gibt es `{fortschritt}` inklusive Prozentzeichen.
- **Programmstatus** — wähle beispielsweise „Fertig“ aus den Zustandsbezeichnungen oder bei einer Laufvariable „Aus“. Auch ein Textvergleich mit „Fertig“ ist möglich.
- **Leistung** — wähle bei einer Watt-Variable „Kleiner als“, als Beispiel 5 und eine Wartezeit von 2 Minuten. Nach einem Messwert ab 5 W muss die Leistung 2 Minuten durchgehend unter 5 W bleiben. Ein erneuter Wert ab 5 W startet die Wartezeit beim nächsten Abfall neu. Bei „Kleiner oder gleich“ zählt die Grenze mit.

Bisher per Schalter aktivierte Fertigmelder behalten ihre Funktion, bis du die Gruppe neu auswählst.

Die Wartezeit gilt nur für die beiden genannten Vergleiche. 0 Minuten meldet sofort. Die Überprüfung läuft auch ohne Wertänderung alle 15 Sekunden. Bei unverändertem Melder bleibt eine laufende Wartezeit beim Übernehmen erhalten. Passe die Grenze an die Einheit und den Standby-Verbrauch an. Wähle eine längere Wartezeit als die normalen Programmpausen. Ein einzelner Leistungsmesswert oberhalb der Grenze kann bereits als Lauf zählen.

Für reine Kachelanzeige behalte die Gruppe **Fertigmelder**, aktiviere den Melder und deaktiviere alle Ausgaben.

Die Gruppe blendet ruhende Geräte aus. Nur Prozentmelder zeigen einen Fortschrittsbalken. Aus Leistung, Status oder Laufzeit wird kein Fortschritt geschätzt. Während des Programms siehst du zum Beispiel „Waschmaschine läuft seit 42 Minuten“. In der Wartezeit zeigt sie „Ende wird geprüft“. Steigt die Leistung wieder an, läuft die Zeit mit dem ursprünglichen Start weiter. Nach Ablauf der Wartezeit steht dort etwa „Waschmaschine fertig um 20:15 Uhr“. Die Uhrzeit bezieht sich auf den Beginn der bestätigten Ruhephase.

Beim Aufklappen zeigt die Gruppe die bekannte Startzeit, nach Programmende auch die Endzeit und bei bekanntem Start die Laufzeit. Die Fertigmeldung mit grünem Haken verschwindet beim nächsten Start oder beim ersten Prüflauf nach Mitternacht. Über Mitternacht laufende Geräte bleiben sichtbar. Massgebend ist die Zeitzone von Symcon.

Vorschau und Einzeltests verwenden den aktuellen Gerätestatus. Auf LaMetric zeigt `{kurztext}` beispielsweise „Waschmaschine läuft“, „Waschmaschine · Ende wird geprüft“, „Waschmaschine fertig“ oder „Waschmaschine nicht in Betrieb“. Mit `{messwert}` kannst du die Leistung in einem eigenen Text ergänzen. Der automatische Versand erfolgt weiterhin erst bei bestätigtem Programmende.

## Melder suchen und hinzufügen

Zunächst erscheinen höchstens 20 Vorschläge aus den Gruppen Tür-/Fensterkontakte, Warnmeldungen, Batterien und Fertigmelder. **Bis zu 20 weitere anzeigen** behält die Häkchen beim Nachladen bei. Der Textfilter durchsucht nur die geladenen Treffer. Die **Erweiterte Suche** ergänzt Schalter, Relais, Einstellungen sowie unsichere Treffer.

Die Suche berücksichtigt den Objektpfad und die Zustände einer Variablen. Ein Programm mit „Läuft“ und „Fertig“ kann sie auch ohne bekannten Gerätenamen erkennen. Bei derselben Geräteinstanz hat der Programmstatus Vorrang vor der Leistung. Unter **Eigene Suchbegriffe** kannst du abweichende Bezeichnungen ergänzen, etwa „Dachluke“ oder „WM“. Trenne mehrere Begriffe durch Kommas und speichere sie vor der nächsten Analyse.

Öffne den Bereich **Melder suchen und hinzufügen** und klicke auf **Variablen analysieren**. Filtere die Tabelle nach Raum, Name, ID oder Art. Hake mehrere Zeilen in der Spalte **Auswahl** an und klicke auf **Auswahl übernehmen** oder **Auswahl ignorieren**. Ohne Häkchen zählt die einzelne markierte Zeile. Die übernommenen Melder sind standardmässig aktiv. Prüfe Bedingung, Grenzwert und Nachrichtenkanäle, bevor du die Änderungen speicherst.

Die lokale Analyse berücksichtigt Namen, Ident, Symbole, Schaltaktionen und Darstellungen, darunter Schalter, Einheiten und Aufzählungen. Die benutzerdefinierte Darstellung hat Vorrang vor der Systemdarstellung. Klassische Profile ergänzen die Erkennung, sind aber keine Voraussetzung. Es werden keine Geräte geschaltet und keine Meldungen gesendet.

- Die erste Seite berücksichtigt alle gefundenen Gruppen. Prüfe insbesondere bei Kontakten, welcher Wert „offen“ bedeutet.
- Auch schaltbare Einstellungen können erscheinen. Variablen ohne erkennbare Merkmale können fehlen. Manuelle Melder sind weiterhin möglich.
- Die Analyse vergleicht die Variablen-IDs mit der gespeicherten und der offenen Melderliste. Auch deaktivierte Melder zählen. Nach dem Löschen eines Melders erst speichern und neu analysieren. Bei eindeutigen Batteriequellen derselben Geräteinstanz zeigt die Suche nur die bevorzugte Quelle an. Ignorierte IDs werden direkt in der Instanz gespeichert. **Ignorierte wieder anzeigen** hebt alle Ausblendungen auf.

## Welche Batteriequelle verwendet das InfoCenter?

1. **LOW_BAT** hat Vorrang. Das Gerät selbst meldet bei `true` eine schwache Batterie. Bei `false` verschwindet die Warnung. Dieses Signal kennt keine getrennte Leerwarnung.
2. **Prozent** wird bevorzugt, wenn kein nutzbares LOW_BAT vorliegt. Für Matter berücksichtigt das Modul halbe Prozentpunkte.
3. **Spannung** dient als letzte Wahl. Ein niedriger Spannungswert löst keine zusätzliche Warnung aus, wenn LOW_BAT bereits überwacht wird.

Die Reihenfolge gilt für neue Suchvorschläge. Bestehende Melder behalten ihre Quelle. Für einen neuen Suchlauf nach dem Entfernen von Meldern zuerst **Übernehmen** klicken. Mit **Ignorierte wieder anzeigen** lassen sich zuvor ausgeblendete Treffer einbeziehen. Die Suche vergleicht nur Quellen derselben Geräteinstanz mit vorhandenem Messwert. Bei mehrdeutigen Treffern bleibt die Auswahl dir überlassen.

## Batteriegrenzen

Die Suche läuft unabhängig von Zusatzmodulen auf der eigenen Symcon-Installation. Sie wertet unter anderem LOWBAT, BATTERY_OK, Batteriestand, Batteriesymbole und Einheiten aus. Umgekehrte Statusmeldungen werden berücksichtigt. Bei Spannungswerten schlägt die Analyse eine Wechselgrenze vor. Für benannte, aufsteigende Stufen schlägt die Suche die niedrigste als leer und ab vier Stufen die zweite als schwach vor. Kontrolliere die Reihenfolge vor dem Aktivieren.

Unter **Batteriegrenzen** legst du zwei Meldestufen fest.

- **Warnung** – Die Batterie sollte demnächst gewechselt werden. Die Warnung kommt, sobald der Messwert unter die eingestellte Warnschwelle fällt.
- **Alarm** – Die Batterie gilt als leer und sollte umgehend gewechselt werden. Der Alarm kommt, sobald der Messwert die Alarmschwelle erreicht oder unterschreitet.

**Beispiel mit den Standardwerten von 20 % und 5 %**

| Verlauf | Meldungen je aktivem Kanal |
|---|---|
| 25 % → 20 % | Keine Meldung |
| 25 % → 19 % → 5 % | Erst eine Warnung bei 19 %, später ein Alarm bei 5 % |
| 25 % → 5 % | Nur ein Alarm |
| 5 % → 4 % → 3 % | Nach dem Alarm keine weiteren Meldungen, solange die Batterie leer bleibt |

Nach der Rückkehr in den normalen Bereich kann der Melder erneut auslösen. Ein eingetragener Entwarnungstext löst bei der Rückkehr zusätzlich eine Entwarnung aus.

### Vier Batterietypen für Spannungsmelder

| Batterietyp | Warnung unter | Alarm bei oder unter |
|---|---:|---:|
| 1,5 V Alkali je Zelle | 1,15 V | 1,05 V |
| 3 V Lithium, z. B. RuuviTag Pro | 2,58 V | 2,30 V |
| 9 V Block, z. B. PontosBase | 7,335 V | 6,30 V |
| 12 V A23 | 9,833 V | 8,75 V |

Die Werte sind einstellbare Vorschläge. Prüfe, bei welcher Spannung dein Gerät noch zuverlässig funktioniert.

**Alkali ist der Standard.** Wähle im Melder unter **Batterietyp und Anzahl in Reihe** die Bestückung aus. Für eine bis acht einzelne 1,5-V-Zellen multipliziert das InfoCenter beide Grenzen mit der Anzahl der Zellen in Reihe. Bei zwei AA-Zellen kommt die Warnung unter 2,30 V und der Alarm bei 2,10 V oder darunter. Bei sechs AA-Zellen gelten 6,90 V und 6,30 V. Ein 9-V-Block hat trotz gleicher Nennspannung eigene Grenzwerte. Das gilt auch für eine A23 im Vergleich zu acht AA-Zellen.

Die Suche berücksichtigt Hinweise wie „2 × AA“, „CR2032“, „RuuviTag“, „Shelly BLU Motion“, „PontosBase“ oder „A23“. Ohne eindeutige Angaben schätzt sie die Bestückung anhand der Gesamtspannung in Volt. Prüfe den Vorschlag vor dem Übernehmen. Beim Entladen bleibt die gewählte Gruppe erhalten. Bei unbekannter Gruppe wartet die Auswertung auf deine Auswahl.

Die Spalte **Grenzwert** zeigt die Warnschwelle für automatische Prozent-, Matter- und Spannungsmelder. Änderungen erscheinen direkt in der Liste und gelten nach **Übernehmen** für die Auswertung. Speichere die Werte vor einer neuen Analyse. Matter-Werte in halben Prozentpunkten werden umgerechnet. Manuelle Vergleiche, Batteriestufen und LOW_BAT bleiben unverändert.

Bestehende 9-V- und 12-V-Melder mit den bisherigen Blocktypen behalten ihre eigenen Grenzen. Bei früher zusammengefassten Meldern erkennt das InfoCenter unter anderem PontosBase und A23 am Objektpfad. Ohne eindeutige Hinweise bleiben solche Reihenschaltungen erhalten. Prüfe bei diesen Meldern die Bestückung. Ältere Sondertypen und individuell angepasste frühere Gruppengrenzen bleiben für vorhandene Melder intern erhalten.

## Texte pro Ausgabe

Unter **Nachrichtenkanäle** sind alle sechs Kanäle verfügbar. Beim Bearbeiten eines Melders erscheinen nur eingerichtete Kanäle. Bereits eingeschaltete Ausgaben bleiben bei fehlender Konfiguration sichtbar, damit du sie korrigieren oder ausschalten kannst. Jeder Kanal hat einen eigenen, zunächst eingeklappten Bereich. Die Überschrift zeigt **Aktiv** oder **Aus**. Bei Push, Voice Monkey, E-Mail, SMS und Pushover siehst du zusätzlich die Anzahl der ausgewählten Ziele. **Keine Auswahl** bedeutet, dass noch ein Ziel fehlt. Bei **Auswahl prüfen** ist ein gespeichertes Ziel nicht mehr verfügbar.

Die Reihenfolge bleibt immer gleich, auch nach dem erneuten Öffnen des Melders. Auf Push folgen LaMetric, Voice Monkey, E-Mail, SMS und Pushover. Die Überschriften aktualisieren sich direkt beim Bearbeiten. Klappe einen Kanal auf, um ihn ein- oder auszuschalten, Texte und Empfänger zu bearbeiten oder eine Testnachricht zu senden. Die Meldungsart gehört zu Push. Für Push, LaMetric und Pushover kannst du eigene Töne wählen. Jeder Kanal hat einen eigenen Text und eine optionale Entwarnung. Ohne Entwarnungstext bleibt der jeweilige Kanal bei Rückkehr in den Normalzustand still.

Jeder Kanal hat eigene editierbare Felder. Neue Melder verwenden für Push `{meldung}`, für LaMetric `{kurztext}` und für Voice Monkey `{ansage}`. Du kannst jede Vorlage mit eigenem Text kombinieren oder ganz ersetzen. Bereits eingetragene Vorlagen wie `{titel}. {nachricht}` übernehmen weiterhin den Push-Text ohne Meldungsart. Für die neuen Texte ersetze diese Vorlage durch den gewünschten Platzhalter. Eine leere Entwarnung bleibt stumm.

## Automatische Meldungen

Die Live-Gruppen zeigen den aktuellen Zustand mit derselben Gerätebezeichnung. Das InfoCenter ermittelt Gerät und Standort aus dem Objektpfad. Bei einem flachen Objektbaum stehen entsprechend weniger Ortsangaben zur Verfügung.

Beispiel für einen Test bei voller Batterie

> **TEST – Batterie in Ordnung**  
> Fenster Bett · Schlafzimmer · Obergeschoss  
> Batteriestand: 100 %

Beim Öffnen der Konfiguration werden die beiden alten Standardtexte „Batterie prüfen“ und „Batterie wechseln“ durch `{meldung}` ersetzt. Eigene Texte bleiben erhalten. Bei Unterschreiten der Wechselgrenze lautet der automatische Titel „Batterie wechseln“, an der Leergrenze „Batterie leer“. Fenster und Türen verwenden ihre Zustandsbezeichnungen. Beim Test eines trockenen Wassersensors erscheint kein aktiver Wasseralarm. Bei Kommunikationsproblemen zeigt der Test die Störung an.

Unter **Gerätebezeichnung** kannst du den automatisch aus dem Objektpfad ermittelten Namen überschreiben.

## Standardtexte nach Kanal

| Kanal | Beispiel | Verhalten |
| --- | --- | --- |
| Push | Warnung – Batterie wechseln | Der Titel nennt das Ereignis. Bei Batterien steht der Messwert im Text, falls verfügbar. |
| LaMetric | Waschmaschine · Wasser erkannt | Der Kurztext enthält Gerät oder Ort und Zustand. |
| Voice Monkey | Die aktuelle Solarleistung beträgt 3400 Watt. | Die Ansage verwendet ausgeschriebene Einheiten für bekannte Messwerte. |
| E-Mail | Aussentemperatur · 24 °C | Bei der Standardvorlage `{meldung}` folgen der aus dem Objektpfad ermittelte Standort, falls bekannt, und der Zeitpunkt der Ausgabe. |
| SMS | Waschmaschine fertig um 18:42 Uhr | Die Standardvorlage `{kurztext}` ergänzt bei Fertigmeldern die bekannte Endzeit und bei Batterien die Restladung oder Spannung. |
| Pushover | Fenster Ankleide geöffnet | Der Titel verwendet `{titel}`, die Nachricht `{meldung}`. |

Eigene Texte bleiben erhalten. Für natürlich klingende Ansagen kannst du die Gerätebezeichnung im Melder anpassen. Bei Warnmeldungen bleibt der vom Sensor gemeldete Zustand entscheidend. Die Textvorlagen ändern weder Auslöser noch Versandziele.

## Live-Vorschau und Platzhalter

Löschst du den Nachrichtentext eines Kanals vollständig, setzt das InfoCenter die Standardvorlage wieder ins Feld ein. Die Vorschau direkt darunter zeigt die formatierte Meldung. Push, E-Mail und Pushover verwenden `{meldung}`, LaMetric und SMS `{kurztext}` und Voice Monkey `{ansage}`. Beim Versand werden die Werte neu ermittelt. Eigene Texte in anderen Kanälen bleiben erhalten. Leere Entwarnungen bleiben ausgeschaltet.

Die Spalte **Nachrichtenkanäle** zeigt pro Melder alle eingeschalteten Ausgaben, zum Beispiel **Push · Voice Monkey · E-Mail**. **Nur Kachel** steht für eine Gruppenanzeige ohne Versand. **Keine Ausgabe** bedeutet, dass weder eine Gruppe noch ein Kanal gewählt ist. Die Spalte **Aktiv** zeigt separat, ob der Melder aktiv ist.

Die Spalte **Nachricht** zeigt beim Öffnen, Hinzufügen und Bearbeiten den Text mit dem aktuellen Variablenwert. Bei mehreren Ausgaben hat Push Vorrang, danach folgen LaMetric, Voice Monkey, E-Mail, SMS und Pushover. Bei reiner Listenanzeige siehst du den Nachrichtentext des Melders. Im Editor bleiben alle Platzhalter erhalten. Die Tabelle aktualisiert sich nicht bei jeder Sensoränderung.

| Platzhalter | Beispiel oder Bedeutung |
| --- | --- |
| `{meldung}` | Fenster Ankleide geöffnet |
| `{kurztext}` | Waschmaschine fertig |
| `{ansage}` | Das Fenster in der Ankleide wurde geöffnet. |
| `{entwarnung}` | Wassersensor Keller ist wieder trocken. |
| `{gerät}` | Kurzer Gerätename. Für die bisherige Angabe mit Ort verwende `{standort}`. |
| `{raum}`, `{etage}` | Aus dem Objektpfad geschätzt, gegebenenfalls leer |
| `{zustand}` | Zum Beispiel geöffnet oder eingeschaltet |
| `{name}`, `{wert}`, `{roh}` | Variablenname, Wert mit Zustandsbezeichnung, Rohwert |
| `{messwert}`, `{anzeige}`, `{einheit}` | Formatierter Wert wie 12 %, Anzeige und Einheit |
| `{datum}`, `{zeit}` | Aktuelles Datum und Uhrzeit |
| `{startzeit}`, `{endzeit}`, `{laufzeit}` | Zeiten bei Fertigmeldern |
| `{fortschritt}` | Aktueller Wert inklusive % im Modus **100 % (Fortschritt)** |

Unter jeder aktivierten Ausgabe erscheint beim Öffnen und Bearbeiten des Melders die Vorschau mit dem aktuellen Variablenwert. Sobald Symcon eine Feldänderung meldet, aktualisiert sich die Vorschau automatisch. Dabei wird nichts verschickt. **Verfügbare Platzhalter** zeigt die Ersetzungen für diesen Kanal. Für LaMetric, Voice Monkey, E-Mail, SMS und Pushover stehen zusätzlich der aufgelöste Push-Titel `{titel}` und der Push-Text `{nachricht}` zur Verfügung. Die Vorschau berücksichtigt die automatische Textbildung, die Zustandsbezeichnungen und die Längenbegrenzung für Push.

Auch die Entwarnung verwendet zur Vorschau den aktuellen Wert. Der spätere Zustand wird nicht simuliert. Die Vorschau sendet nichts. Bei einer Änderung am Sensor den Dialog erneut öffnen oder ein Textfeld bearbeiten, um den Wert neu einzulesen.

## Testversand

Beim Bearbeiten eines Melders steht direkt unter jeder Entwarnung ein eigener Testbutton. **Push testen**, **LaMetric testen**, **Testansage senden**, **E-Mail testen**, **SMS testen** und **Pushover testen** verwenden den aktuellen Variablenwert und die Eingaben im offenen Dialog. Du kannst auch einen neuen Melder vor **OK** und **Übernehmen** testen. Der Test berücksichtigt die aktuellen Schalter für Lautsprecher, SMTP-Instanzen, SMS-Empfänger und Pushover-Konten sowie bei LaMetric das Icon, den Ton und die Durchläufe. Jeder Test sendet nur über diesen Kanal. Die globale Einrichtung der Kanäle und ihrer verfügbaren Ziele muss bereits gespeichert sein.

Bei „Fenster geöffnet“ bedeutet Entwarnung, dass die Bedingung nicht mehr erfüllt ist. Das ist normalerweise beim Schliessen der Fall. Auch ein Wechsel auf „Gekippt“ kann die Bedingung beenden. Die Entwarnung wird nur nach erfolgreicher Meldung und mit eingetragenem Entwarnungstext gesendet.

Der Test funktioniert auch bei deaktivierten Meldern. Er überspringt die Auslösebedingung und verändert den Versandstatus nicht. Die Rückmeldung zeigt für jede Visu, ob Symcon die Nachricht angenommen hat. Sie bestätigt keine Zustellung am Telefon.

## Nachrichtenkanäle

Unten im Menü **Nachrichtenkanäle** richtest du **Push**, **LaMetric**, **Voice Monkey**, **E-Mail**, **SMS** und **Pushover** unabhängig voneinander ein. Wähle je Melder einen, mehrere oder keinen Kanal. Für eine reine Anzeige in der Kachel reicht eine Gruppe. Nur für Push brauchst du eine Visualisierung. Das InfoCenter spricht LaMetric, Voice Monkey und Pushover direkt über PHP cURL an. E-Mail und SMS nutzen die eingerichteten Symcon-Instanzen.

1. **LaMetric TIME** — Nur die IP-Adresse des Geräts eingeben, z. B. `192.168.1.50`. Das InfoCenter ergänzt Protokoll, Port und Pfad automatisch. Den API-Schlüssel im separaten Feld eintragen und **Schlüssel prüfen** wählen. Nur in einem vertrauenswürdigen lokalen Netz verwenden, da die Übertragung unverschlüsselt erfolgt. [Lokale LaMetric-API](https://lametric-documentation.readthedocs.io/en/latest/guides/first-steps/first-local-notification.html)
   Beim Bearbeiten eines Melders unter **LaMetric → Icon** zeigt **Automatisch** den aktuellen Vorschlag. Auch bestehende Melder verwenden diese Voreinstellung. Zum Beispiel bekommen Batterien ein Batteriesymbol, Wassersensoren einen Tropfen und Intervallmeldungen zur Solarleistung eine Sonne. Du kannst stattdessen eines von zwölf eingebetteten Symbolen auswählen, **Ohne Icon** wählen oder über **Eigene LaMetric-ID** die [Icon-Galerie](https://developer.lametric.com/icons) öffnen. Gib die ID mit `i` für ein Standbild oder `a` für eine Animation ein. Eine reine Zahl gilt als Standbild. Die Live-Vorschau zeigt das Icon neben dem aktuellen Text. Eingebaute Icons funktionieren offline. Für eine eigene ID lädt der Symcon-Server das Vorschaubild über HTTPS von developer.lametric.com. Dabei übermittelt er nur die Icon-ID, keine Meldung oder Zugangsdaten. Ist das Bild nicht verfügbar, zeigt die Vorschau die ID und den Text. Die Vorschau simuliert keine Laufschrift.

   Unter **Anzeigedauer** wählst du 1, 2, 3, 5 oder 10 Durchläufe. Standard ist ein Durchlauf. Mit **Bis zur Bestätigung an der Uhr** bleibt die Meldung sichtbar, bis sie quittiert wird. Die Dauer eines Durchlaufs hängt von der Textlänge ab. Der Ton wird einmal abgespielt. **LaMetric testen** verwendet die aktuellen Einstellungen einschliesslich der [Durchläufe](https://lametric-documentation.readthedocs.io/en/latest/reference-docs/device-notifications.html). Die Anzeigedauer in der Symcon-Kachel bleibt unabhängig davon.

   Beim Bearbeiten eines Melders unter **LaMetric → Hinweiston** wählst du einen der [integrierten LaMetric-Töne](https://lametric-documentation.readthedocs.io/en/latest/reference-docs/device-notifications.html). **LaMetric testen** spielt die aktuelle Auswahl einmal mit dem Anzeigetext ab. Neue und bestehende Melder starten mit **Ohne Ton**. Entwarnungen bleiben stumm. Der Push-Ton ist unabhängig davon.
2. **Voice Monkey** — die voreingestellte URL `https://api-v3.voicemonkey.io/announce` verwenden, API-Token eintragen. Prüfung und Test funktionieren sofort mit den aktuellen Formulareingaben. Mit **Token prüfen und Lautsprecher laden** rufst du die [Geräteliste](https://voicemonkey.io/docs/api/devices) ohne Ansage ab. Die Liste zeigt alle gefundenen Lautsprecher. Markiere eine Zeile und klicke auf **Testansage senden**. Nur dieser Lautsprecher erhält die Testansage. Mit **Übernehmen** speicherst du die Geräteliste.

   **In jedem Melder** wählst du unter **Über Voice Monkey ansagen** bis zu zehn Lautsprecher aus. Kanaltests und automatische Ansagen verwenden ausschließlich diese Geräte. Wenn kein Lautsprecher ausgewählt ist oder ein gewähltes Gerät fehlt, bleibt die Ansage aus. Prüfe nach dem Update auch ältere Melder, die bisher die globale Auswahl verwendet haben.

   **Kontingent aktualisieren** ruft mit den aktuellen Eingaben den Tarif, das Monatskontingent, den Verbrauch, die verbleibenden Anfragen und den nächsten Abrechnungstermin ab. Dafür brauchst du keinen Lautsprecher auszuwählen. Nach automatischen Ansagen und Testansagen aktualisiert das InfoCenter die Anzeige selbst. Der Tarif stammt direkt aus der API. Falls Voice Monkey keinen Tarif nennt, bleibt die Tarifzeile ausgeblendet. Bei unbegrenzten Abos siehst du den Verbrauch und den Hinweis **Unbegrenzt**. Die [Abfrage bei Voice Monkey](https://voicemonkey.io/docs/api/usage) verbraucht kein Kontingent. Das InfoCenter speichert keinen Ansageverlauf aus dieser Abfrage.

   Voice Monkey zählt jeden Lautsprecher als eigene Anfrage. Die Sprachausgabe übermittelt den Meldungstext samt enthaltenen Geräte- und Ortsangaben an Voice Monkey. Nur vertrauenswürdige URLs verwenden. Token gehören ins Passwortfeld, nicht in die URL. [Announcement API](https://voicemonkey.io/docs/api/announcement)
   Verwalte die Geräte in Voice Monkey. Nach Änderungen die Liste neu laden und übernehmen. Entfernte Geräte verschwinden bei erfolgreichem Neuladen. Prüfe danach die Melder, die solche Geräte verwenden.

   **Schlüssel prüfen** liest nur den [LaMetric-Gerätestatus](https://lametric-documentation.readthedocs.io/en/latest/reference-docs/device-state.html). **Testnachricht senden** zeigt eine Nachricht auf LaMetric an. **Testansage senden** spricht auf dem markierten Lautsprecher. Beide Tests sind unabhängig von Meldern.

3. Übernehmen und den Melder öffnen. Jede konfigurierte Ausgabe hat einen eigenen Schalter. Push, LaMetric, Sprache, E-Mail, SMS und Pushover lassen sich frei kombinieren. Nur Push benötigt eine Ziel-Visu. Beispiel Waschmaschine: Gruppe **Fertigmelder**, Push einschalten, **Auf LaMetric anzeigen** und **Über Voice Monkey ansagen** aktivieren.
4. Teste die gewünschte Ausgabe direkt im Melder. Der Test versendet eine echte Nachricht. Eine Bestätigung von Voice Monkey bedeutet, dass der Dienst die Ansage angenommen hat.

### Voice Monkey V3 ist verbunden, aber es bleibt still

Die Annahme durch die API bestätigt keine Wiedergabe. Öffne [Speakers](https://app.voicemonkey.io/speakers) und teste dort denselben virtuellen Lautsprecher. In der Alexa-App unter **Mehr → Routinen → +** den Auslöser **Smart Home → Alexa Voice Monkey v3 → VM Speakers** und den passenden Lautsprechernamen wählen. Als Aktion **Skills → Voice Monkey** einstellen. Unter **Von** das tatsächliche Ausgabegerät wählen, speichern und den Speaker erneut testen. [Anleitung des Herstellers](https://voicemonkey.io/docs/getting-started/add-device)

**Herstellerportale** — Im [LaMetric-Entwicklerportal](https://developer.lametric.com/) findest du den API-Schlüssel unter **User → My Devices**. In der [Voice-Monkey-Konsole](https://app.voicemonkey.io/) verwaltest du Geräte und Zugangsdaten. Für Abrechnung und Tarifwechsel öffne dort **Settings → Billing**. Die [Preisübersicht](https://voicemonkey.io/pricing) zeigt die verfügbaren Tarife. Die Schaltflächen öffnen nur die Herstellerseiten.

Die Schlüsselfelder sind maskiert. Schütze Instanzkonfiguration und Sicherungen vor fremdem Zugriff. Die Zugangsdaten liegen als Symcon-Eigenschaften vor. Neue Ausgaben sind bei bestehenden Meldern ausgeschaltet.

## Mehrere Empfänger

Beim Öffnen der Konfiguration sucht das InfoCenter automatisch nach Kachel-Visualisierungen, WebFronts, SMTP- und SMS-Instanzen. Neue Einträge sind ausgeschaltet. Bereits gewählte Ziele bleiben aktiv. Entfernte aktive Instanzen stehen als **Nicht verfügbar** mit ihrer ID in der Liste, bis du sie deaktivierst und die Änderungen übernimmst.

Aktiviere beispielsweise die Telefon- und die Tablet-Visu. Alle Melder mit eingeschaltetem Push senden an beide. Über **Aktiv** kannst du ein Ziel für alle Melder abschalten. Ohne gültige Push-Ziele erfolgt kein Push-Versand.

Pro Melder wird jede Visu nur einmal angesprochen. Ist dasselbe Gerät bei mehreren ausgewählten Visus registriert, kann es dennoch mehrere Nachrichten erhalten.

Bei **Pushover** wählst du die Benutzer und Gruppen für jeden Melder separat aus. Neue Konten bleiben zunächst abgewählt. Wenn du den gleichen Benutzer einzeln und über eine Gruppe auswählst, kann er dieselbe Nachricht zweimal erhalten.

Der Versandstatus gilt je Ziel. Ein fehlerhaftes Ziel blockiert die anderen nicht. Bei einer bereits erfüllten Bedingung kann eine neu hinzugefügte Visu eine erste Meldung erhalten.

## Beispiele

| Variable | Bedingung | Art | Ton | Nachricht |
|---|---|---|---|---|
| Waschmaschine fertig | Ein | Info | bell | Die Wäsche ist fertig. |
| Fenster Bad offen | Ein | Warnung | digital | Bitte schliesse das Fenster. |
| Gefrierschrank | > −15 | Alarm | siren | Temperatur bei {wert} |

Für negative Werte das normale Minuszeichen eingeben, etwa `-15`. **Ein/Aus** gilt für boolesche Variablen. Zahlen lassen sich mit =, !=, <, <=, > und >= vergleichen. Für Text gelten = und != mit exakter Schreibweise.

## Verhalten

- Lange Push-Titel werden inklusive Meldungsart auf höchstens 32 UTF-8-Bytes gekürzt. Die Vorschau zeigt den gekürzten Titel. Bei „Quittiertaster am Wasseralarmgerät“ erscheint beispielsweise „Info – Wasseralarmgerät“. Der automatische Nachrichtentext nennt weiterhin den vollständigen Taster.
- **Info, Warnung und Alarm** stehen am Anfang des Titels. Die Stufe ändert keine Systemeinstellungen am Telefon. Der ausgewählte Ton wird an [Kachel](https://www.symcon.de/en/service/documentation/module-reference/visualizations/tile-visualization/visu-postnotificationex/) oder [WebFront](https://www.symcon.de/de/service/dokumentation/modulreferenz/visualisierungen/webfront-visualisierung/wfc-pushnotification/) übergeben. Die Wiedergabe hängt von App und Gerät ab.
- **Platzhalter** in Titel und Nachricht sind `{name}` (Variablenname), `{wert}` (Zustandsname, sonst Wert oder Ein/Aus), `{roh}` (Rohwert) und `{zeit}` (Uhrzeit). Der Push-Titel einschliesslich Meldungsart ist auf 32 UTF-8-Bytes begrenzt, der Nachrichtentext auf 256 Zeichen.
- Jede Meldung wird einmal beim Eintreten der Bedingung versendet. Erst nach dem Ende des Zustands kann sie erneut auslösen. Eine automatische Batterie-Leermeldung kann auf eine Warnung folgen.
- **Entwarnung** wird beim Ende der Bedingung nach erfolgreichem Versand gesendet. Ein leeres Feld deaktiviert sie.
- Änderungen werden direkt verarbeitet. Ein zusätzlicher 15-Sekunden-Timer prüft fällige Meldungen. Identische Melder teilen sich einen Versandstatus. Bearbeitete Melder starten neu. Versandfehler erscheinen im Symcon-Log.
- Für einen ersten Praxistest eine ausgeschaltete Testvariable wählen, **Gleich** und den Zustand **Ein** auswählen. Den Melder aktivieren und speichern. Beim Einschalten sollte genau eine Meldung eintreffen. Beim Ausschalten folgt die optionale Entwarnung.

## Versandwarteschlange

Automatische Nachrichten für Push, LaMetric, Voice Monkey, E-Mail, SMS und Pushover werden mit dem Text und Messwert zum Zeitpunkt des Ereignisses vorgemerkt. Ein eigener Timer arbeitet die Aufträge der Instanz nacheinander ab. Während ein Dienst antwortet, kann das InfoCenter weitere Ereignisse erfassen. Eine langsame Antwort kann die folgenden Ausgaben verzögern. Die Testbuttons senden direkt und zeigen das Ergebnis sofort an.

Vor dem Versand prüft das InfoCenter, ob der Melder mit seinem Ziel noch unverändert aktiv ist und die Zusatzbedingungen erfüllt sind. Andernfalls entfällt der Auftrag. Wenn ein Ziel ausfällt, bleiben die anderen Aufträge erhalten. Bei vorübergehenden Fehlern und weiterhin anstehender Meldung prüft das InfoCenter nach fünf Minuten einen erneuten Versuch für das fehlgeschlagene Ziel. Fehler stehen im Symcon-Log.

Pro Instanz können bis zu 1.000 Aufträge warten. Ist die Warteschlange voll, protokolliert das InfoCenter den Fehler. Wartende Aufträge bleiben bei einem regulären Neustart erhalten. Einen bereits begonnenen Versand wiederholt das InfoCenter nach einem Abbruch nicht automatisch, damit beispielsweise eine SMS nicht doppelt berechnet wird.

## Entwicklung

`php -n tests/test.php` prüft die Melderlogik mit simulierten Symcon-Funktionen ohne Nachrichtenversand. Die Tests ersetzen keinen Praxistest in der Konsole und auf dem Endgerät.

## Versionsverlauf

### 1.0 – Initiale Version (Beta)

Pushover als sechster Nachrichtenkanal mit Konten und Gruppen, Empfängerauswahl pro Melder, Schlüsselprüfung, Vorschau, Testversand und Monatskontingent.

Die erste Version umfasst die gemeinsame Kachel, die automatische Meldersuche, Zusatzbedingungen, Fertig- und Intervallmeldungen sowie sechs kombinierbare Nachrichtenkanäle mit Versandwarteschlange.

## Unterstützung

[Die Weiterentwicklung des InfoCenters über PayPal unterstützen](https://paypal.me/mbstern)

## Lizenz

[MIT](LICENSE) · Copyright (c) 2026 mb-stern
