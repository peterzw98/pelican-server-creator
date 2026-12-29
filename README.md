# Server Creator

Plugin für [Pelican Panel](https://pelican.dev) 1.0.1: Nutzer erstellen, vergrößern, verkleinern, stilllegen und löschen ihre Spieleserver selbst. Du legst fest, welche Spiele und Paketgrößen es gibt und wer wie viel davon nutzen darf.

**Version 1.1.1** für Pelican 1.0.1.

## Installation

1. Im Adminbereich unter Plugins „Von URL importieren“ wählen und `https://github.com/peterzw98/pelican-server-creator/archive/refs/heads/main.zip` eintragen. Alternativ `plugin.json`, `config`, `database`, `lang`, `resources` und `src` nach `plugins/server-creator` kopieren.
2. Beim Plugin auf „Installieren“ klicken oder im Panelverzeichnis `php artisan p:plugin:install server-creator` ausführen.

`QUEUE_CONNECTION` muss `database` sein, und ein Queue-Worker muss laufen. Das offizielle Docker-Image bringt ihn mit. Das Panel darf keinen Konfigurationscache verwenden (`php artisan config:cache` oder `optimize`), sonst wirken die Einstellungen aus dem Zahnrad nicht.

**Update:** Gibt es eine neue Version, zeigt die Plugin-Liste das an. In den drei Punkten beim Plugin „Aktualisieren“ wählen.

## Einrichten

1. Unter **Admin → Server erstellen** findest du vier neue Seiten.
2. **Spiele:** Mit „+“ ein Egg auswählen. Ist der Minecraft Manager installiert, legt „Minecraft hinzufügen“ alle Arten auf einmal an.
3. **Pakete:** „Beispielpakete anlegen“ oder eigene Größen eintragen.
4. **Kapazität:** Prüfen, ob dein Node neue Server annimmt und freie Ports hat.
5. **Limits:** Einzelnen Nutzern Server erlauben, oder im Zahnrad des Plugins allen. **Am Anfang darf niemand Server erstellen.**

Im Zahnrad stehen auch die Links zu PayPal und Buy Me a Coffee. Ohne Link wird nichts angezeigt.

## Neue Spiele hinzufügen

Dafür ist kein Code nötig. Importiere das Egg und wähle es unter **Spiele** aus.

- Einträge mit demselben Spiel stehen zusammen, zum Beispiel „Vanilla“ und „tModLoader“ unter „Terraria“.
- „Danach wird der Nutzer gefragt“ bestimmt, welche Variablen des Eggs er ausfüllt. Hat eine Variable feste Möglichkeiten, wird daraus eine Auswahlliste.
- „Feste Werte“ ersetzen den Standardwert aus dem Egg.

## Minecraft

Mit dem [Minecraft Manager](https://github.com/peterzw98/pelican-minecraft-manager) (ab 1.0.12) wählt der Nutzer Paper, Purpur, Spigot, Vanilla, Fabric, Quilt, Forge, NeoForge oder ein Modpack. Die Versionen kommen direkt vom jeweiligen Anbieter. Bei einem Modpack werden Software, Version und Java passend eingerichtet, danach installiert der Minecraft Manager das Modpack.

Ohne den Minecraft Manager lassen sich Minecraft-Eggs wie jedes andere Egg anbieten.

## Wie der Platz verteilt wird

- Jeder Server zählt mit der vollen Größe seines Pakets, auch wenn er ausgeschaltet ist.
- Ein neuer Server kommt auf den Node mit dem meisten freien RAM. Passt er nirgends, ist das Paket ausgebucht.
- Die Überbelegung des Nodes wird beachtet. Steht sie auf „-1“, zählt nur die eingetragene Größe.
- Ein Node ohne eingetragenen RAM oder Speicherplatz bekommt keine neuen Server, ebenso ein Node mit einem Server ohne Grenze. Die Seite „Kapazität“ zeigt den Grund.
- Jeder Server braucht einen freien Port auf dem Node.
- Mit einem Tag im Zahnrad bekommen nur Nodes mit diesem Tag neue Server.

## Ports

Jeder Server braucht einen Port, der von außen erreichbar ist. Gib dafür im Router einen festen Bereich frei, zum Beispiel 25600 bis 25649 für TCP und UDP, und lege genau diesen Bereich beim Node unter „Allocations“ an. Freie Ports, die nicht freigegeben sind, löschst du dort. Sonst bekommt ein neuer Server einen davon.

Das Plugin vergibt einen Port je Server. Spiele, die beim Start mehrere brauchen, laufen damit nicht.

## Eigene Adressen (optional)

Auf Wunsch bekommt jeder neue Server einen Namen unter deiner Domain, zum Beispiel `survival.example.com`. Das geht zurzeit mit IONOS und ist **von Anfang an aus**.

Solange es aus ist, zeigt das Plugin nichts davon an, fragt keinen Anbieter und ändert keinen Alias. Liegt deine Domain woanders, etwa bei Cloudflare, lass es aus. Einträge von Hand oder ein anderes Plugin wie [Subdomains](https://github.com/pelican-dev/plugins/tree/main/subdomains) kommen sich dann nicht in die Quere. Beides zusammen einzuschalten ist nicht vorgesehen.

So schaltest du es im Zahnrad ein:

1. Bei IONOS einen Namen anlegen, der auf deine öffentliche IP zeigt, zum Beispiel `node.example.com`. Das ist das **Ziel** für alle Server. Haben deine Nodes verschiedene IPs, lass das Feld leer, dann gilt der Name des jeweiligen Nodes.
2. In der [IONOS-Entwicklerkonsole](https://developer.hosting.ionos.de/) einen API-Schlüssel erstellen und mit der Domain eintragen. Er kann alle Domains des Kontos ändern und steht danach in der `.env` des Panels. Behandle ihn wie ein Passwort.
3. Beim Speichern prüft das Plugin Schlüssel und Domain und meldet das Ergebnis.

| Angelegt wird | Beispiel |
|---|---|
| CNAME | `survival.example.com` → `node.example.com` |
| SRV, nur Minecraft Java | `_minecraft._tcp.survival.example.com` → `node.example.com`, Port 25600 |
| Alias am Port im Panel | `survival.example.com`, bei Minecraft Java ohne Port |

- Beim Erstellen ergibt sich die Adresse aus dem Servernamen und wird nur angezeigt. Der Besitzer kann sie später auf der Seite „Paket“ ändern. Dort bekommen auch Server eine Adresse, die vorher mit dem Plugin erstellt wurden.
- Namen, zu denen es bei IONOS schon Einträge gibt, werden abgelehnt. Geändert und gelöscht werden nur Einträge, die das Plugin selbst angelegt hat.
- Beim Löschen verschwinden die Einträge. Bei stillgelegten Servern verschwinden sie auch, der Name bleibt aber reserviert.
- Antwortet IONOS nicht, wird der Server trotzdem erstellt. Alle fünf Minuten wird es noch einmal versucht. Dafür muss der Cronjob des Panels laufen. Den Grund siehst du unter „Kapazität“.
- Schaltest du es später aus, bleiben die Einträge bei IONOS stehen. Willst du das Plugin deinstallieren, lösche vorher die Server oder danach die Einträge von Hand.

## Stilllegen

Der Besitzer schaltet den Server aus und legt ihn auf der Seite „Paket“ still. Alle Dateien werden als Backup gesichert. Erst wenn der Node meldet, dass das Backup vollständig ist, wird der Server gelöscht. RAM, CPU, Port und der Platz im Limit sind dann wieder frei.

Beim Zurückholen wählt er ein Paket, und der Server wird mit denselben Dateien und Einstellungen neu angelegt. Klappt das nicht, bleibt die Sicherung erhalten.

- Die Sicherung belegt weiter Platz im Backup-Speicher. Wie viele es je Nutzer geben darf, steht im Zahnrad.
- Ältere Backups, Zeitpläne und Mitbenutzer gehen verloren, und die Adresse kann sich ändern.
- Server mit Datenbanken lassen sich nicht stilllegen, weil deren Inhalt nicht im Backup steht.
- Die Sicherungen stehen im Panel unter **Backups**. Wer sie dort löscht, löscht auch den stillgelegten Server.
- Nötig ist Wings ab 1.0.0.

## Sicherheit

Nutzer bekommen keine Rechte im Adminbereich. Spiel, Paket, Limit und Werte werden beim Erstellen noch einmal auf dem Server geprüft. Ändern und löschen kann nur der Besitzer, und nur Server, die mit diesem Plugin erstellt wurden.

Die Seiten im Adminbereich haben eine eigene Berechtigung „Server Creator“ in den Rollen.

## Noch nicht geprüft

- Adressen mit einem echten IONOS-Konto. Geprüft ist es mit einem nachgebauten Dienst.
- Stilllegen mit Backups auf S3
- Adminrollen mit eingeschränkten Rechten
- Die Installation von Purpur, Spigot, Vanilla, Quilt, Forge und NeoForge über dieses Plugin

## Entwickeln

`sh tests/panel.sh` führt die Tests in einem Wegwerf-Container mit Pelican 1.0.1 aus.

Lizenz: GPL-3.0
