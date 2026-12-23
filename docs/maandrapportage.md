# Maandrapportage en Exact-export

Eén verzamelboeking per maand in Exact, met een PDF als onderbouwing. Te vinden onder Admin → Financieel → Maandrapportage voor Exact. Alleen de eigenaar kan erbij.

## Elke maand

1. Op de 1e staat het concept van de vorige maand klaar. Er wordt niets gemaild.
2. Klik op **Rapportage controleren**. De site haalt de mutaties bij Mollie op en loopt alle controles na.
3. Los rode punten op en lees de oranje. Klik daarna opnieuw op controleren.
4. Klik op **Rapportage definitief maken**. Cijfers en PDF liggen nu vast.
5. Klik op **Exact XML downloaden** en importeer het bestand. Is de XML nog geblokkeerd, boek dan met de hand vanaf pagina 1 van de PDF.
6. Klik op **Markeren als verwerkt in Exact**.
7. Boek de Mollie-kosten met de factuur van Mollie. Die staan nooit in de XML.

Heb je met de hand geboekt en de maand als verwerkt gemarkeerd, dan komt er voor die maand geen XML meer. Zo kan een maand niet twee keer in Exact komen. Te vroeg geklikt? Controleer in Exact dat de boeking er niet staat en klik op **Staat toch nog niet in Exact**.

## Kleuren

- 🟢 Goedgekeurd
- 🟠 Aandacht vereist: lezen, maar je kunt door
- 🔴 Geblokkeerd: bij de cijfers kan de rapportage niet definitief worden; bij Exact XML komt alleen de XML niet vrij

## Wat telt mee

- Een bestelling telt in de maand waarin ze betaald is, een terugbetaling in de maand van de creditnota.
- Geannuleerd maar wel betaald telt mee, tot er een creditnota is.
- Testbetalingen, mislukte en onbetaalde bestellingen tellen niet mee.
- Een factuur die al los in Exact staat, telt pas niet mee als je hem onder aan de pagina registreert.
- Btw wordt per bestelling afgerond. Het totaal kan daardoor een paar cent afwijken van 21% over de maandomzet. Het geregistreerde bedrag is leidend.
- Een chargeback verlaagt het saldo bij Mollie, niet de omzet. Overleg dan met de accountant.

## Iets veranderd na definitief

De site kijkt elke nacht of een definitieve maand nog klopt. Zo niet, dan staat er **Correctie noodzakelijk**. Klik op **Correctierapportage maken**: die bevat alleen het verschil en krijgt een eigen referentie (`PMP-2026-10-C1`). Boek hem naast de eerste boeking, niet in plaats daarvan. Overleg met de accountant in welke maand hij hoort.

Bestellingen uit een definitieve rapportage kun je niet verwijderen, wel archiveren.

## De XML de eerste keer vrijgeven

1. Vul bij **Boekhoudinstellingen** de gele velden in die voor Exact nodig zijn.
2. Kies het XML-formaat en upload het XML-schema (XSD) uit Exact.
3. Klik bij de maandrapportage op **Proefbestand voor Exact** en importeer dat in een testadministratie, of na overleg met de accountant in de echte. De boeking komt binnen als open, dus nog niet verwerkt.
4. Controleer omzet, btw, Mollie-rekening en openstaande posten.
5. Bevestig de proefimport onder aan Boekhoudinstellingen.

Wijzig je daarna een Exact-instelling, dan is een nieuwe proefimport nodig.

| Exact-product | Stand |
|---|---|
| Exact Globe | Uitgewerkt volgens `eExact-Schema.xsd`. Nog nooit in een echte administratie geïmporteerd. |
| Exact Online | Uitgewerkt volgens `eExact-XML.xsd` (na inloggen: Import/Export → XML) en geëxporteerde verkoopboekingen. Proefimport op 23-12-2026 gelukt; Exact nam het aangeleverde btw-bedrag over. Een maand met meer terugbetalingen dan verkopen boek je met de hand. |

## Mollie

`MOLLIE_ORG_TOKEN` heeft drie leesrechten nodig. Ontbreekt er een, dan staat er "niet beschikbaar" en nooit nul.

- `balances.read`: mutaties en uitbetalingen
- `balance-reports.read`: begin- en eindsaldo
- `invoices.read`: de factuur van Mollie

## Bewaren

Definitieve bestanden staan in `storage/app/private/financial_reports` en in de tabel `financial_reports`, met een controlegetal (sha256). De nachtelijke back-up neemt ze mee. De site ruimt ze nooit op; bewaar ze minstens 7 jaar.

## Voor de ontwikkelaar

- `App\Services\Accounting\Ledger` is de enige bron van cijfers. PDF, XML, controles en de pagina Financieel rekenen niets zelf uit.
- `ReportManager` regelt de statussen, `ReportChecks` de controles, `ReportPdf` de PDF en `Xml\ExactXml` de formaten. Een nieuw formaat is één klasse die `ExactXmlFormat` invult.
- Opdrachten: `finance:monthly-draft {--period=2026-10}` en `finance:detect-corrections`.
- Zet nooit een XSD van Exact, een rapportage of klantgegevens in deze openbare repo.
