# WWTransit via Dockhand en PuTTY

Deze stack is bedoeld voor één VPS met Linux x86-64, Docker Engine 28 of hoger en Docker Compose v2. Controleer met `docker version` en `docker compose version`. Oudere Docker-versies kunnen loopbackpoorten bereikbaar maken vanaf hetzelfde lokale netwerk. De bestaande `compose.yaml` blijft voor lokale ontwikkeling met Sail.

## Image publiceren

Na een push naar master bouwt de GitHub Action **WWTransit server image** de applicatie en start een tijdelijke stack. Na een geslaagde homepagecontrole publiceert de workflow het image in GitHub Container Registry met de volledige commit-hash en de tag `latest`. Handmatig starten kan ook vanaf master in Actions. Hiervoor moet GitHub Actions packages mogen schrijven.

Controleer na de eerste succesvolle publicatie in de GitHub-organisatie onder Packages de zichtbaarheid van `wwtransit-web`. Voor een privépackage voeg je in Dockhand een registry toe met host `ghcr.io`, je GitHub-gebruikersnaam en een classic token met `read:packages` van een account met leestoegang. Gebruik het token alleen als registrywachtwoord. Een openbaar package kan anoniem worden opgehaald.

## Installatie

1. Controleer op de VPS met `ss -ltn` of poorten 8082 en 8090 vrij zijn. Gebruik een eigen stacknaam, bijvoorbeeld `wwtransit`.
2. Maak in Dockhand een Compose-stack en plak de volledige inhoud van [compose.server.yaml](../../compose.server.yaml) in de editor. Er is geen checkout, PHP, Node of Composer nodig op de VPS.
3. Voeg de volgende variabelen toe aan de **stack** zodat Compose ze kan invullen. Genereer de waarden in een vertrouwde terminal op de VPS en bewaar ze in een wachtwoordmanager.

| Variabele | Waarde |
| --- | --- |
| APP_KEY | Voer `openssl rand -base64 32` uit en zet letterlijk `base64:` voor het resultaat. |
| WWTRANSIT_DB_PASSWORD | Uitvoer van `openssl rand -hex 32` |
| WWTRANSIT_ROOT_PASSWORD | Nieuwe, afzonderlijke uitvoer van `openssl rand -hex 32` |
| APP_URL | `http://127.0.0.1:8082` |
| WWTRANSIT_PORT | `8082` op de VPS |
| WWTRANSIT_PMA_PORT | Optioneel, standaard `8090` voor phpMyAdmin op de VPS. |
| WWTRANSIT_TAG | Optioneel, standaard `latest`. Gebruik een volledige commit-hash voor een vaste versie. |
| DISCORD_CLIENT_ID en DISCORD_CLIENT_SECRET | Nodig voor Discord-login. Registreer ook `http://127.0.0.1:8082/auth/discord/callback` als redirect bij Discord. |

4. Deploy de stack. MariaDB initialiseert het volume bij de eerste start. Daarna draait de app automatisch `php artisan migrate --force` en start Apache. Controleer of de app en MariaDB healthy zijn en phpMyAdmin draait. Gebruik op de VPS `curl -fsS http://127.0.0.1:8082/up` om Laravel te controleren.
5. De login geeft geen automatische beheerrechten. Voor beheer moet de bestaande gebruiker in WWTransit de marker `administrator` hebben.

Voor een aparte handmatige Compose-installatie met checkout kan `sh docker/server/init.sh` vanuit de projectmap een nieuwe lokale .env aanmaken. Het script weigert een bestaande .env te vervangen. Gebruik dan altijd `docker compose -f compose.server.yaml` met dezelfde projectnaam. Gebruik één beheerwijze per installatie.

## Tunnel vanuit Windows

Open in PuTTY de opgeslagen SSH-sessie voor de VPS. Ga naar **Connection → SSH → Tunnels**. Kies **Local** en **Auto**. Vul bij **Source port** `8082` in en bij **Destination** `127.0.0.1:8082`. Laat **Local ports accept connections from other hosts** uit. Klik op **Add**, sla de sessie op en log in. Open op dezelfde computer `http://127.0.0.1:8082`. Houd de SSH-sessie open. Stel geen publieke firewallregel voor 8082 of 3306 in.

Als 8082 op de VPS bezet is, wijzig alleen WWTRANSIT_PORT en de bestemmingspoort in PuTTY. Bij een andere lokale poort wijzigen ook APP_URL en de Discord-redirect. De tunnel vereist dat de SSH-server lokale port forwarding toestaat.

## phpMyAdmin

Bij een bestaande installatie voeg je het blok `phpmyadmin` uit [compose.server.yaml](../../compose.server.yaml) toe onder `services` in Dockhand. Behoud de stacknaam, volumes en variabelen en deploy de stack opnieuw. Alleen het app-image bijwerken voegt geen service toe.

Voeg in dezelfde PuTTY-sessie een tweede lokale tunnel toe met **Source port** `8090` en **Destination** `127.0.0.1:8090`. Pas bij een afwijkende WWTRANSIT_PMA_PORT alleen de bestemmingspoort aan. Houd de poort gesloten voor publiek verkeer. Sla de sessie op en maak opnieuw verbinding.

Open http://127.0.0.1:8090 en log in met `wwtransit` en het bestaande wachtwoord uit `WWTRANSIT_DB_PASSWORD`. De server `mariadb` is al ingesteld.

## Updates en herstel

- Bewaar vóór updates een herstelbare back-up van de database, het volume files en de stackvariabelen. Houd de naam van de stack en de volumes gelijk. Genereer de sleutels niet opnieuw.
- Laat Dockhand het nieuwe app-image ophalen en de app-container opnieuw aanmaken. Alleen herstarten gebruikt het oude image. Controleer daarna de logs, de homepage en de login. Er kan kort downtime zijn.
- Voor herstel kun je WWTRANSIT_TAG op de vorige commit-hash zetten en opnieuw deployen. Een ouder image draait databasemigraties niet terug. Herstel bij incompatibele schemawijzigingen ook de bijbehorende back-up.
- Plan MariaDB-updates afzonderlijk. Verwijder de volumes niet. De database heeft geen gepubliceerde hostpoort. Sessies en cache gebruiken MariaDB, taken draaien synchroon.
- Voor een publiek domein zijn later DNS, HTTPS, een reverse proxy, de Laravel-proxyinstellingen en gewijzigde URL's voor Laravel en Discord nodig. Houd de app tot die tijd op loopback.
