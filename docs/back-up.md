# Back-up naar Dropbox

PrintMijnPDF maakt elke nacht om 04:30 zelf een back-up en zet die in Dropbox, in de map *PrintMijnPDF-back-up*. Is de server weg, dan is de site ergens anders opnieuw op te bouwen uit twee dingen: de code op GitHub en één ZIP uit Dropbox.

Dit is de **eigen kopie**. Daarnaast maakt de IT'er (ICTWebSolution) elk uur een back-up van de hele server naar een ander datacenter. Terugzetten uit die back-up doen zij.

## Wat erin zit

Eén ZIP met wachtwoord (AES-256), bijvoorbeeld `printmijnpdf-nl-2026-12-01_0430.zip`: de site, de datum en de tijd.

- de **database**: alle bestellingen, facturen en creditnota's;
- de **facturen, creditnota's en verzendlabels** als PDF (`storage/app/private/invoices`, `credit_notes` en `labels`);
- de **PDF van de klant**, met het voorbeeldplaatje, van orders die nog gemaakt moeten worden: *wacht op betaling*, *betaald* en *in productie*;
- het bestand **`.env`** met de sleutels van Mollie, PostNL en de mail.

Wat er niet in zit:

- de PDF van een order die **verzonden, afgeleverd, geannuleerd of terugbetaald** is. Die is niet meer nodig om te drukken;
- de inslag-PDF's. Die maak je opnieuw met de knop in de admin;
- de cache, de sessies en de logboeken;
- het programma zelf. Dat staat op GitHub.

De laatste 14 back-ups blijven staan; oudere ruimt de site zelf op. Hij haalt alleen bestanden weg die met `printmijnpdf-nl-` beginnen en op `.zip` eindigen. Al het andere in de map blijft staan.

Let op de bewaartermijn: de site wist de PDF van een klant 7 dagen na verzending. Een PDF die op het moment van een back-up nog niet verzonden was, staat daarna nog maximaal 14 nachten in Dropbox, versleuteld.

## Zien of het goed gaat

- **Admin → Back-up** (de link *Back-up* rechtsboven bij de bestellingen) toont de laatste gelukte back-up: datum, tijd, omvang en waar hij in Dropbox staat. Eronder staan de laatste 15 pogingen.
- Mislukt een nacht, dan gaat er een mail naar `ADMIN_EMAIL` met de reden, en staat boven de bestellingen in rood *1 nacht zonder back-up*. De nacht erna probeert de site het opnieuw.
- Staat de back-up uit, dan staat dat in geel boven de bestellingen en op de pagina Back-up, met de namen van wat er ontbreekt.
- **Test back-up** kijkt of de instellingen er staan, of de server een ZIP met wachtwoord kan maken en de database kan wegschrijven, hoeveel er meegaat, en of Dropbox bereikbaar is. Er wordt niets verstuurd.
- **Nu een back-up maken** vraagt er direct een aan. Hij start binnen een minuut; je kunt doorwerken. Ververs de pagina om de uitkomst te zien.
- Op de Mac van Elco synchroniseert Dropbox naar `/Volumes/NIVO DB/NIVO Dropbox/Elco Roest/`. Of er elke nacht een bestand bij komt, is daar te zien aan de namen en groottes in de map.

Rekenvoorbeeld: staat er op donderdagochtend *2 nachten zonder back-up*, dan is de laatste gelukte back-up van maandagnacht. Wat er op dinsdag, woensdag en donderdag is binnengekomen, staat dan alleen op de server.

## Aanzetten (eenmalig, in Ploi)

1. **Ploi → printmijnpdf.nl → Environment.** Vul in:
   - `DROPBOX_APP_KEY`, `DROPBOX_APP_SECRET` en `DROPBOX_REFRESH_TOKEN`: dezelfde drie waarden als in de Environment van het ERP. De site gebruikt dezelfde Dropbox-app.
   - `BACKUP_ARCHIVE_PASSWORD`: een lang wachtwoord. Gebruik alleen letters en cijfers, zonder spaties.
2. Zet dat wachtwoord **ook in je wachtwoordkluis**. Staat het alleen op de server en is de server weg, dan is geen enkele back-up meer te openen.
3. Klik in de admin op **Test back-up**: alle regels horen *In orde* te zijn. Een wijziging in de Environment werkt direct zolang het uitrolscript de configuratie niet vastlegt (het draaide op 9 november 2026 `config:clear`). Blijft de test de waarden leeg noemen, deploy dan één keer.
4. Klik op **Nu een back-up maken**. Binnen een paar minuten staat er *Laatste gelukte back-up*; kijk in Dropbox of het bestand er staat.
5. Open de ZIP één keer met je wachtwoord, **buiten de Dropbox-map** (zie hieronder).

Zolang een van de vier waarden leeg is, staat de back-up uit. Er gebeurt dan 's nachts niets, ook geen foutmelding.

De planner moet draaien: in Ploi staat bij de site een cronjob die elke minuut `php artisan schedule:run` uitvoert. Die is er sinds 6 november 2026.

## Iets terughalen

1. Haal de ZIP van de gewenste nacht uit Dropbox en **kopieer hem eerst naar je eigen computer**, bijvoorbeeld naar *Downloads*.
2. Open hem daar met het wachtwoord. De ZIP is versleuteld met AES-256. Op een Mac lukt dat niet met dubbelklikken: gebruik **Keka** of **The Unarchiver**. Op Windows: **7-Zip**.
3. **Pak de ZIP nooit uit in de Dropbox-map zelf.** Uitgepakt zijn de klantgegevens en de sleutels van de site leesbaar, en Dropbox zet ze dan zo online. Dat is bij het ERP op 30 november 2026 gebeurd. Gooi de uitgepakte map weg als je klaar bent.
4. **Eén bestand** (een factuur, een PDF van een klant): het staat in de ZIP onder `storage/app/private/…`, op dezelfde plek als op de server.
5. **De hele database:** in de ZIP staat in de map `database` één bestand. Eindigt het op `.sqlite`, dan komt het op de server in de plaats van het databasebestand van de site. Eindigt het op `.sql`, dan moet het in MySQL worden ingelezen. Dat kan niet vanuit de admin; het loopt via de IT'er. Doe dit nooit zomaar: alle bestellingen van ná die back-up zijn daarna weg.

## De site opbouwen op een nieuwe server

Wat je nodig hebt: het wachtwoord van de ZIP, toegang tot Dropbox en tot GitHub (`OXI-NL/printmijnpdf`), en iemand met toegang tot de nieuwe server.

1. **Server en site inrichten:** PHP 8.4 met de uitbreidingen `gd`, `zip`, `intl` en `mbstring`, en dezelfde soort database als op het moment van de back-up. Welke dat is, zie je aan het bestand in de map `database` van de ZIP: `.sqlite` (SQLite, geen databaseserver nodig, wel de uitbreiding `pdo_sqlite`) of `.sql` (MySQL 8). De site koppel je aan de repository op GitHub.
2. **Uitrollen:** de code ophalen en `composer install --no-dev` draaien. De map `vendor` staat niet in git.
3. **De `.env` terugzetten** uit de ZIP, in de hoofdmap van de site. Pas alleen de databasegegevens van de nieuwe server aan (`DB_…`). De sleutels van Mollie, PostNL, de mail en Dropbox staan erin en werken daarmee weer.
4. **De database terugzetten:**
   - **SQLite** (`.sqlite` in de ZIP): zet het bestand op de plek waar `DB_DATABASE` naar wijst. Staat die regel niet in de `.env`, dan is dat `database/database.sqlite` in de site. Het bestand moet precies zo heten als de site verwacht. Staan er op die plek nog bestanden die eindigen op `-wal` of `-shm`, haal die dan weg: ze horen bij de oude database. De gebruiker waaronder de site draait moet in het bestand én in de map kunnen schrijven.
   - **MySQL** (`.sql` in de ZIP): `mysql -u GEBRUIKER -p DATABASE < database/NAAM.sql`, in een lege database.
5. **De bestanden terugzetten:** de map `storage/app/private` uit de ZIP, op dezelfde plek in de site.
6. `php artisan migrate --force` draaien. Dat doet alleen iets als de code nieuwer is dan de back-up.
7. **De planner aanzetten:** de cronjob voor `php artisan schedule:run`, elke minuut.
8. **Het domein** naar de nieuwe server laten wijzen en SSL aanvragen. Blijft het adres gelijk, dan hoeft er bij Mollie en PostNL niets te veranderen.
9. **Nakijken:** log in op de admin, open een bestelling met zijn PDF en een factuur, en klik op **Test back-up**.

Je werkt verder vanaf het moment van de back-up: wat er na 04:30 die nacht is besteld, is weg. Betalingen van die bestellingen staan nog wel bij Mollie.

In de teruggezette database staat de back-up zelf als *Bezig*: de dump is gemaakt terwijl hij liep. De eerstvolgende ronde sluit die regel af als *Mislukt* met de melding dat hij is afgebroken. Dat is geen fout.

## Instellingen

Alle waarden staan in de Environment in Ploi. Alleen de eerste vier zijn nodig.

| Naam | Wat | Standaard |
|---|---|---|
| `DROPBOX_APP_KEY` | Sleutel van de Dropbox-app | leeg |
| `DROPBOX_APP_SECRET` | Geheim van de Dropbox-app | leeg |
| `DROPBOX_REFRESH_TOKEN` | Refresh-token van de Dropbox-app | leeg |
| `BACKUP_ARCHIVE_PASSWORD` | Wachtwoord van de ZIP | leeg |
| `BACKUP_DROPBOX_FOLDER` | Map in Dropbox | `/PrintMijnPDF-back-up` |
| `BACKUP_TIME` | Tijdstip van de nachtelijke back-up | `04:30` |
| `BACKUP_KEEP` | Hoeveel back-ups blijven staan | `14` |
| `BACKUP_NAME` | Begin van de bestandsnaam | de hostnaam uit `APP_URL` |
| `BACKUP_MYSQLDUMP` | Pad naar mysqldump, als het niet wordt gevonden (alleen bij MySQL) | `mysqldump` |

Het tijdstip 04:30 valt na het opruimen van oude PDF's (03:00) en het ophalen van de Mollie-kosten (04:00), en botst niet met de back-up van het ERP (02:30) of de automatische updates van Ploi (02:00 tot 03:10).

De Dropbox-app heeft de rechten `files.content.write` en `files.metadata.read` nodig. Mag de app niet in een nieuwe map schrijven, dan meldt de eerste back-up dat.

## Hoe het werkt (voor wie de code leest)

- `php artisan backup:run` maakt de back-up. `backup:run --pending` doet dat alleen als er in de admin een is aangevraagd. Beide staan in `routes/console.php`.
- De code staat in `app/Services/Backup`. Het ontwerp is overgenomen van het ERP (erp.nivo.com), waar het sinds 26 november 2026 draait.
- Er is geen extra pakket: de site praat rechtstreeks met de HTTP-API van Dropbox. Per run haalt hij een toegangstoken op uit de refresh-token. Een groot bestand gaat in delen van 16 MB, en de grootte die Dropbox terugmeldt wordt gecontroleerd.
- De back-up werkt met SQLite en met MySQL of MariaDB, en kiest zelf aan de hand van `DB_CONNECTION`. Op 30 november 2026 draait printmijnpdf.nl op SQLite (opgave van Elco); de bedoeling is om over te gaan op MySQL. Voor de back-up hoeft er bij die overstap niets te veranderen: vanaf dat moment staat er een `.sql` in de ZIP in plaats van een `.sqlite`.
- SQLite wordt gekopieerd met `VACUUM INTO`. Dat geeft een samenhangende kopie, ook als er op dat moment een bestelling binnenkomt. De kopie heeft tijdelijk net zoveel schijfruimte nodig als de database zelf.
- MySQL wordt weggeschreven met `mysqldump --single-transaction --quick --no-tablespaces --loose-set-gtid-purged=OFF`. Het wachtwoord van de database staat in een tijdelijk bestand dat alleen de eigenaar leest, niet op de opdrachtregel. De dump moet eindigen op `Dump completed`. Zonder de GTID-optie weigert MySQL het terugzetten (`ERROR 3546`).
- Er loopt nooit meer dan één back-up tegelijk. Dat bewaakt een slot (`flock`) op een bestand in `storage/app/backup-temp`, niet de cache of de database.
- De dump en de ZIP staan tijdelijk in `storage/app/backup-temp` en zijn na afloop altijd weg, ook na een fout.
- Een run die door een deploy of herstart is afgebroken, wordt bij de volgende ronde als mislukt afgesloten.

## Getest op 30 november 2026

Op de computer van Elco, met tijdelijke databases en een nagemaakte Dropbox (een map op schijf):

- **MySQL:** een back-up gemaakt met de echte `mysqldump`, de dump uit de ZIP teruggezet in een lege database en per tabel vergeleken met `CHECKSUM TABLE`. Alle tabellen waren gelijk, behalve `backup_runs` (zie hierboven: de back-up staat er zelf als *Bezig* in). Namen met é, ü en een emoji kwamen goed terug. In de dump stonden geen GTID-regels.
- **SQLite** (waar printmijnpdf.nl nu op draait): een back-up gemaakt, de kopie uit de ZIP geopend en gecontroleerd (`integrity_check`, zelfde aantal bestellingen). De proef is gedaan met een verse database, niet met een kopie van de echte.
- In beide gevallen was elk bestand in de ZIP versleuteld met AES-256, zat de PDF van een verzonden order er niet in, en bleef er niets achter in de tijdelijke map.

Nog niet getest: een echte upload naar Dropbox, de mail bij mislukken via de echte mailserver, en de planner op de server. Dat blijkt bij de eerste back-up op printmijnpdf.nl.
