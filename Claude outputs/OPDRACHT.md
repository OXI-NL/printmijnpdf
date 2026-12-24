# Opdracht: nieuwe vormgeving voor de admin van PrintMijnPDF

Zet het goedgekeurde ontwerp uit deze map (`docs/admin-ontwerp/`) om naar de echte admin. Bekijk eerst alle vijf de schermafbeeldingen en lees daarna `ontwerp-bron.html`.

| Bestand | Wat het is |
|---|---|
| `1-bestellingen.png` | De lijst met filters |
| `2-paneel-verzenden.png` | Het zijpaneel bij een bestelling |
| `3-financieel.png` | Klikbare maanden met de bestellingen van die maand |
| `4-paneel-aanvraag.png` | Het prijsvoorstel in het zijpaneel |
| `5-back-up.png` | De back-uppagina |
| `ontwerp-bron.html` | De broncode van het proefontwerp, voor exacte maten, kleuren en gedrag |

`ontwerp-bron.html` is een prototype in een eigen sjabloontaal en draait niet los in de browser. Gebruik het als naslag en neem de code niet letterlijk over. De klanten, bedragen en statussen erin zijn verzonnen.

Gaat het ontwerp tegen de bestaande werking in, dan wint de bestaande werking. Meld het verschil aan het eind.

## 1. Grenzen

- Alleen de admin verandert. De klantenkant blijft precies zoals hij is: homepage, landingspagina's, bevestigingspagina, `/maatwerk`, juridische pagina's, mails, pdf's, sitemap, `llms.txt` en metingen.
- Alle bestaande functies blijven: elke route, elk formulier, veld, bevestigingsvraag, foutmelding en elke knop. Verplaatsen mag, weglaten niet.
- Prijzen, mails, statussen, PostNL, Mollie, facturen en de boekhouding blijven inhoudelijk ongemoeid.
- Geen migraties, geen nieuwe pakketten en geen buildstap. Het blijft Blade met gewone CSS en JavaScript.
- Rechten blijven gelijk. Financieel, Maandrapportage en Boekhoudinstellingen zijn alleen voor de eigenaar. Mollie-kosten bij een bestelling ziet ook alleen de eigenaar.
- Werk op een nieuwe branch `admin-vormgeving`. Niet mergen naar `main` en niet deployen, dat doet Elco zelf.

## 2. Vormgeving

**Kleuren**

| Waarvoor | Kleur |
|---|---|
| Donkerblauw: balk, hoofdknoppen, tabellijnen | `#16264d`, hover `#26386a` |
| Rood: actief menu, teller, definitieve actie, gekozen maand | `#d63447`, hover `#b91c1c` |
| Tekst | `#1a1a2e`, bijschrift `#565b6b` |
| Achtergrond | `#ffffff` |
| Lijnen en veldranden | `#dfe3ea` en `#8b93a5` |
| Gekozen regel, hover op een regel | `#e8edf6`, `#f1f5fa` |
| Afhalen | vlak `#dcfce7`, tekst `#14532d` |
| Verzenden | vlak `#e0f2fe`, tekst `#075985` |

Groen voor afhalen en lichtblauw voor verzenden vervangen het oude geel en cyaan. Pas ook het commentaar in `partials/stijl.blade.php` aan, want daar staat de oude betekenis. Afhalen en verzenden houden altijd een pictogram en een woord, zodat het niet alleen van kleur afhangt.

**Logo.** Precies zoals op de klantenpagina: `/PMP_beeldmerk.png` op 40 px hoog, met daarnaast "PrintMijnPDF" in DM Sans 700 op 20 px en "Mijn" in `#d63447`. Altijd op wit, niet hertekenen of verkleuren.

**Verder**
- Lettertype DM Sans. Bedragen in tabellen met `font-variant-numeric: tabular-nums`.
- Hoeken 6 px. Geen schaduwkaarten, verlopen, rasterpunten, pilvormige knoppen of emoji. Alleen het zijpaneel heeft een schaduw.
- Het raster (`admin-raster.svg`), de losse tellertegels, het ticket in de bestellijst en de gekartelde bon bij Financieel vervallen. Verwijder `admin-raster.svg` pas als niets er meer naar verwijst.
- Invulvelden zijn altijd wit met donkere tekst, nooit op een donkere ondergrond.
- Rood gevulde knoppen alleen voor de laatste, definitieve stap, zoals "Bevestig verzending en mail klant". De gewone hoofdknop is donkerblauw.
- Beweging houd je klein: het paneel schuift in, balken groeien. Respecteer `prefers-reduced-motion`.

Houd stijl en kop in de gedeelde partials (`stijl.blade.php` en `kop.blade.php`), niet per pagina.

## 3. Alles wat klikbaar lijkt, werkt

- Het logo in de admin gaat naar de bestellingen, de beginpagina van de admin. Op de inlogpagina gaat het naar de website.
- Elke teller, maandbalk en tabelregel die reageert op de muis, doet ook iets.
- Gebruik echte links en knoppen, zodat toetsenbord, terugknop en openen in een nieuw tabblad werken. Een klik op een hele regel is een extraatje naast een echte knop of link in die regel.

## 4. Per pagina

### Kop, op elke adminpagina
Witte balk met het logo links en het menu rechts: Bestellingen, Aanvragen met het aantal nieuwe, Financieel (alleen eigenaar), Back-up. Daarnaast "Site bekijken" en "Uitloggen". Laat ook zien wie er is ingelogd, dat ontbreekt in het proefontwerp. Actief is een rode streep onder het woord.

### Bestellingen (`admin/orders.blade.php`)

**Filters** in de donkerblauwe balk, als links met `?filter=`:

| Filter | Inhoud |
|---|---|
| Alle actieve | niet gearchiveerd |
| Te printen | `status = paid`, niet gearchiveerd |
| Afhalen | als Te printen, met `delivery_type = pickup` |
| Verzenden | als Te printen, met een andere `delivery_type` |
| Vandaag verzonden | `status = shipped` met `shipped_at` vandaag, niet gearchiveerd |
| Archief | gearchiveerd, de bestaande link `?archief=1` blijft werken |

Het getal bij een filter is altijd gelijk aan het aantal bestellingen dat je na klikken ziet. De teller "Vandaag verzonden" telt nu ook gearchiveerde bestellingen mee, dat verandert dus. Een onbekende filterwaarde toont alle actieve.

**Zoeken** gebeurt op de server, want de lijst toont 20 bestellingen per pagina. Zoek binnen het gekozen filter op klantnaam, e-mailadres, bestandsnaam en bestelnummer. Filter en zoekterm blijven staan bij het bladeren. Zonder resultaat staat er "Niets gevonden" met een link naar alle bestellingen.

**Tabel:** selectievakje, levering, klant met e-mail, bestand met uitvoering, datum met bestelnummer, totaal, status, documenten (PDF, Inslag, Pakbon) en de volgende stap. Toon knoppen onder dezelfde voorwaarden als nu.

**Volgende stap:** bij een betaalde bestelling "Verzenden" of "Klaar voor afhalen". Bij een verzonden bestelling met een code "Volg pakket". Is er een label zonder bevestigde verzending, toon dan de bestaande melding "Label gemaakt, niet bevestigd".

**Zijpaneel:** een klik op de klant of de regel opent rechts een paneel van ongeveer 470 px. De lijst blijft zichtbaar en bruikbaar. Het sluit met het kruisje en met Escape. De focus gaat bij openen naar het paneel en bij sluiten terug. Op een telefoon is het schermbreed. In het paneel staat alles wat niet meer in de regel past:
- status, levering, e-mail, bestand, uitvoering, totaal en herkomst, met de bestaande toelichting
- maatwerkomschrijving en label Maatwerk
- factuur openen, factuur mailen, factuur aanmaken, creditnota's en terugbetaald bedrag
- eerdere extra zendingen met volgen, label en pakbon
- Mollie-kosten, alleen voor de eigenaar
- archiveren of terugzetten

Een ordernummer in de URL (bijvoorbeeld `#PMP-...`) mag het paneel openen, zodat je ernaar kunt linken.

**Verzenden** komt in ditzelfde paneel in plaats van in het losse venster. De werking blijft gelijk: verzendvorm, label via PostNL, voorbeeld en printen, nieuw label maken, code handmatig invullen, sandboxmelding, en de waarschuwingen bij verzenden zonder code en bij sluiten zonder bevestiging. Ook "Opnieuw verzenden" met reden en bericht aan de klant blijft volledig bestaan.

**Selecteren:** archiveren, terugzetten, verwijderen en annuleren verschijnen boven de tabel. De bestaande bevestigingsvragen blijven, want archiveren verwijdert ook de PDF's.

**Bedragen verbergen** blijft per apparaat onthouden, zonder dat de bedragen kort in beeld flitsen. De bedragen in het paneel gaan mee.

**Let op bij de status.** Het proefontwerp toont "Klaar voor afhalen" als aparte status. In de database bestaat die niet: een afhaalorder krijgt ook `shipped`. Voeg geen status toe. Je mag bij een afhaalorder met `shipped` wel "Klaar voor afhalen" als tekst tonen.

### Aanvragen (`admin/quotes/`)
De lijst zoals in het ontwerp. "Prijs invullen" of "Openen" laat de aanvraag zien met alle bestaande velden: omschrijving, pagina's, aantal, afwerking, bedrukking, prijs, verzendkosten en bericht. Ook de betaallink, betaalpogingen, het archief en de meldingen over betaald of verlopen blijven.

De pagina `/admin/aanvragen/{quote}` blijft bestaan, want daar kunnen links naartoe wijzen. Geef die de indeling van het paneel. Een zijpaneel over de lijst is mooi meegenomen, maar alleen als de formuliercode niet dubbel komt te staan.

### Financieel (`admin/finance.blade.php`)
- Elke maandbalk is een link: `?jaar=2026&maand=10`. Zonder `maand` geldt de huidige keuze: de lopende maand, of december bij een afgesloten jaar.
- De gekozen maand is rood en bepaalt het grote bedrag, de cijfers eronder en de lijst met bestellingen. Vorige en volgende maand werken ook over de jaarwisseling heen. Toekomstige maanden zijn niet aanklikbaar. Ongeldige waarden vallen terug op de standaard.
- Lijst met bestellingen van die maand: datum van betaling, klant, levering, bedrag, factuur en pakbon. Toon creditnota's van die maand apart. Bij meer dan 8 regels eerst 8, met een knop voor de rest.
- Haal de regels uit `Accounting\Ledger::salesBetween()` en `creditNotesBetween()`. Dat is de centrale bron. Zo is de optelsom van de lijst gelijk aan het maandtotaal. Schrijf geen eigen selectie.
- In de tabel "Alle maanden" is elke maand een link naar dezelfde weergave.
- "Facturen van oktober" en "Maandrapportage voor Exact" openen meteen de gekozen maand. De maandrapportage gebruikt daarvoor al `jaar` en `maand`.
- Het vergelijk met vorig jaar, de gemiddelde bestelwaarde, omzet sinds de start, de melding over ontbrekende Mollie-kosten, de automatische uitlogtijd en de voetnoot blijven in beeld. Die staan niet allemaal in het proefontwerp.

### Maandrapportage, Boekhoudinstellingen, Back-up en Inloggen
Voor de eerste twee en voor inloggen is geen schets gemaakt. Trek de stijl door: dezelfde kop, tabellen, velden, knoppen en kleuren, zonder tegels. Verander daar niets aan de werking of de teksten van controles en waarschuwingen. Lege boekhoudvelden blijven herkenbaar. Bij Back-up blijft ook de uitleg over de inhoud en het terughalen staan. Inloggen wordt een rustige witte pagina met het logo.

## 5. Tests

- Draai eerst de hele testset en noteer de uitslag. CI gebruikt PHP 8.4, `vendor/bin/phpunit` en `node --test "tests/js/*.test.mjs"`.
- Pas een bestaande test alleen aan als hij vastzit aan oude opmaak. Bestaande tests letten onder meer op `data-ship`, `class="money"` en `class="quote-count"`. Behoud die liever.
- Voeg tests toe voor:
  - elk filter: aantal bij de teller gelijk aan de lijst
  - zoeken, ook samen met een filter en met bladeren
  - de gekozen maand: som van de regels gelijk aan het maandtotaal, inclusief creditnota's
  - ongeldige en toekomstige maanden, en de overgang van januari naar december
  - een gewone medewerker komt niet bij Financieel en ziet geen Mollie-kosten
  - het logo in de admin verwijst naar de bestellingen
- Let bij de lijst op extra databasevragen. De factuur wordt nu per bestelling opgehaald in de view. Laad die vooraf mee nu er een paneel bij komt.
- De Content Security Policy staat in meekijkmodus. Laad niets van nieuwe domeinen.

## 6. Aanpak

1. Maak de branch, lees de code en draai de tests als nulmeting.
2. Bouw de gedeelde stijl, de kop en de pagina Bestellingen, met filters, zoeken en zijpaneel. **Stop daar en laat het zien**, met schermafbeeldingen op 1440 px en op telefoonbreedte.
3. Bouw na akkoord Aanvragen en Financieel.
4. Daarna Maandrapportage, Boekhoudinstellingen, Back-up en Inloggen.
5. Loop alles na in de browser met verzonnen testgegevens. Gebruik lokaal geen echte klantgegevens en laat geen echte mails, PostNL-labels of betalingen de deur uit gaan.
6. Controleer met `git diff --stat main` dat er geen bestanden van de klantenkant zijn veranderd.

Schrijf teksten, commentaar en commits in gewoon Nederlands, zoals de rest van het project. Geen lange gedachtestreepjes als zinsverbinder, geen pijltjes in lopende tekst en geen holle woorden.

## 7. Klaar als

- alle adminpagina's dezelfde vormgeving hebben en het logo klopt
- elke oude functie nog te vinden is en werkt
- filters, zoeken en maanden kloppen met de cijfers
- alle tests groen zijn
- de klantenkant ongewijzigd is

Sluit af met een korte samenvatting voor Elco: wat er veranderd is, wat bewust anders is dan het ontwerp, en wat hij zelf moet doen om het live te zetten.
