# Eindcontrole nieuwe vormgeving admin

Branch `admin-vormgeving`, gecontroleerd op 23 december 2026. Alles lokaal, met verzonnen gegevens. Mail ging naar een logbestand. PostNL was nagebootst en er is niets naar Mollie, Dropbox of Exact gestuurd.

## Conclusie voor Elco

**Goed.** Er staan geen fouten open. Alle functies van de oude admin zijn teruggevonden. De XML voor Exact Online en Exact Globe is byte voor byte gelijk aan `main`. De bedragen op Financieel zijn gelijk. De klantenkant is niet veranderd. Alle tests zijn groen: 594 PHP en 20 JavaScript, bij de start waren dat er 549 en 20.

**Fout gevonden en hersteld tijdens deze ronde:**
- Financieel op de telefoon: de lijst met bestellingen paste niet, het bedrag viel buiten beeld. Elke bestelling is daar nu een blokje.
- Aanvragen op tablet: de knop viel buiten beeld. Ook hier nu blokjes.
- Back-up op de telefoon: de regels in de tabel waren onnodig hoog.
- Safari: de keuzelijsten waren kleiner dan de velden en knoppen ernaast.

**Niet te controleren op mijn computer:**
1. een echt PostNL-label en de echte printer
2. echte mails in een mailprogramma
3. een echte back-up naar Dropbox en het ophalen van echte Mollie-kosten
4. het programma Safari zelf. Wel gecontroleerd is WebKit, het deel van Safari dat pagina's tekent.
5. de echte gegevens op de server

**Daarom is dit volgens de afspraak in de opdracht nog niet klaar om live te gaan.** Eerst moet Elco akkoord geven op deze vijf punten. Punt 4 kan vooraf, door de admin in Safari te openen. De andere vier kunnen pas op de server. Volg daarvoor de lijst onderaan.

## A. Niets kwijt

| Wat is gedaan | Wat ik zag | Uitslag |
|---|---|---|
| Van alle pagina's behalve Bestellingen de formulieren, velden, knoppen, links en meldingen vastgelegd met de code van `main`, in 70 situaties, en vergeleken met de nieuwe pagina's (`AdminFormulierenTest`) | Gelijk. Bij Financieel zijn de links niet zo vergeleken, omdat daar maandlinks bij zijn gekomen. Zie D. | goed |
| Zichtbare tekst van diezelfde pagina's vergeleken | Niets weg, op gekleurde bolletjes, streepjes en tussenkopjes na | goed |
| Bestellingen: `main` en nieuw naast elkaar op dezelfde 204 bestellingen | Zelfde bestellingen in lijst en archief, geen enkele link of formulieradres weg. Tekst alleen anders geschreven, bijvoorbeeld "2-zijdig" in plaats van "2-z". | goed |
| Adminroutes langsgelopen | Alles wat op `main` vanaf een pagina bereikbaar was, is dat nog. Twee routes hadden op `main` ook al geen knop: inslag opnieuw maken en een losse bestelling verwijderen. Ze bestaan nog. | goed |

Waar iets nu staat: factuur, creditnota, herkomst, Mollie-kosten, extra zendingen en opnieuw verzenden staan in het paneel van de bestelling. Het verzendvenster is een deel van dat paneel. De losse pagina van een aanvraag is het paneel naast de lijst, op hetzelfde adres.

## B. Bestellingen

Bediend in Chrome met een script dat klikt en typt, met bestellingen in elke gevraagde situatie.

| Wat is gedaan | Wat ik zag | Uitslag |
|---|---|---|
| Elk filter geteld over alle pagina's | Alle zes de tellers kloppen | goed |
| Zoeken, met filter en op pagina 2 | Klopt, het filter blijft staan. Bladeren binnen zoekresultaten is met een test gecontroleerd. | goed |
| PDF, inslag en pakbon van elke bestelling op de eerste pagina geopend | Allemaal een pdf met het juiste bestelnummer | goed |
| Factuur geopend | Opent | goed |
| Creditnota geopend | Er was geen voorbeeldbestand, dus in de browser een foutpagina. Het adres klopt en de bestaande test downloadt de creditnota wel. | goed via test |
| Klaar voor afhalen | Juiste mail naar de juiste klant, status "Klaar voor afhalen" | goed |
| Label maken, nieuw label, code met de hand, zonder code, halverwege sluiten | Alles werkt en stelt dezelfde vragen als eerst | goed |
| Label printen | De printopdracht wordt gegeven. Het printvenster en de printer niet. | niet volledig te controleren |
| Opnieuw verzenden met alle vijf de redenen | Steeds het juiste bericht in de mail. "Anders" zonder bericht wordt tegengehouden. | goed |
| Factuur aanmaken en opnieuw mailen | Mail naar het juiste adres | goed |
| Archiveren, terugzetten en verwijderen, met een en met twee | Werkt. Bij "nee" gebeurt er niets. | goed |
| Bedragen verbergen | Blijft staan na herladen, ook in het paneel | goed |

## C. Aanvragen

| Wat is gedaan | Wat ik zag | Uitslag |
|---|---|---|
| Nieuw, verstuurd, verlopen, betaald en gearchiveerd geopend | Zelfde velden en knoppen als `main` | goed |
| Voorstel versturen en opnieuw versturen, ook met een te lage prijs | Foutmelding bij het veld, de rest van de invoer blijft staan | goed |
| Betaallink kopiëren en openen, archiveren en terughalen | Werkt | goed |
| PDF bekijken | Geen voorbeeldbestand in de browser, de bestaande test opent hem wel | goed via test |

## D. Financieel

| Wat is gedaan | Wat ik zag | Uitslag |
|---|---|---|
| Alle twaalf maanden geopend via balk en tabel, en met vorige en volgende over de jaargrens | Juiste maand | goed |
| Regels opgeteld, met creditnota's | Gelijk aan het maandtotaal | goed |
| Bedragen van 2024, 2025 en 2026 naast `main` | Alle bedragen van `main` staan er ook | goed |
| Lege maand, toekomstige maand, ander jaar | Geen fouten. Een toekomstige maand is niet te kiezen. | goed |
| Facturenoverzicht en maandrapportage | Openen de gekozen maand | goed |

## E. Maandrapportage, Exact en Boekhoudinstellingen

De hele weg is op `main` en op de nieuwe branch doorlopen, met dezelfde gegevens en vaste datum, voor Exact Online en Exact Globe.

| Wat is gedaan | Wat ik zag | Uitslag |
|---|---|---|
| XML, proefbestand en XML van de correctie, voor beide soorten Exact | Zes bestanden, byte voor byte gelijk | goed |
| Pdf en complete administratie | Gelijk, op het tijdstip van aanmaken in de losse pdf na. Daardoor verschilt ook de controlecode van die pdf. | goed |
| Controleren, definitief maken, proefimport, verwerkt en terugdraaien, correctie met beide datums, los geboekt erbij en eraf | Zelfde meldingen en knoppen als `main` | goed |
| Boekhoudinstellingen opslaan met XSD-schema, en met foute invoer | Waarden komen ongewijzigd terug | goed |
| Geblokkeerde knoppen | Nog steeds geblokkeerd, met dezelfde uitleg | goed |
| Controle op ongewijzigde boekhoudbestanden | Geeft niets terug | goed |
| Importeren in Exact | Niet gedaan en niet nodig, want de XML is gelijk | niet uitgevoerd |

## F. Back-up en inloggen

| Wat is gedaan | Wat ik zag | Uitslag |
|---|---|---|
| Test back-up | Zelfde uitslag als `main` | goed |
| Nu een back-up maken | De aanvraag wordt geplaatst. Er is niets naar Dropbox gestuurd. | niet volledig te controleren |
| Mislukte nacht | Zelfde melding als `main` | goed |
| Inloggen, fout wachtwoord, uitloggen | Werkt | goed |
| Eigenaar 16 minuten stil | Uitgelogd met melding, na inloggen terug op Financieel | goed |

## G. Rechten

| Wat is gedaan | Wat ik zag | Uitslag |
|---|---|---|
| Als medewerker de 6 pagina's en downloads van de eigenaar direct geopend | Alle zes geweigerd | goed |
| Broncode van Bestellingen als medewerker doorzocht | Het woord Mollie komt niet voor | goed |
| Zonder inloggen alle 18 adminadressen geopend die een pagina of bestand geven | Allemaal naar het inlogscherm | goed |

## H. Beeld en bediening

| Wat is gedaan | Wat ik zag | Uitslag |
|---|---|---|
| Elke pagina bekeken op 1440, 1200 en 390 breed, naast het ontwerp waar dat er is | Vier fouten, hersteld en opnieuw bekeken | goed na herstel |
| Lange namen, lange bestandsnamen, lege lijsten | Niets breekt, geen zijwaarts schuivende pagina, ook niet op 320 breed | goed |
| Alleen toetsenbord | Lijst bereiken, paneel openen, erin verder en sluiten met Escape werkt. Niet elke knop is zo apart bediend. | goed voor deze route |
| Console in Chrome | Alleen de ontbrekende voorbeeldcreditnota | goed |
| WebKit, het tekendeel van Safari | Alle pagina's op drie breedtes, het paneel en bedragen verbergen: geen fouten | goed |
| Het programma Safari | Niet bediend | niet te controleren |
| Logo | Overal gelijk, gaat naar Bestellingen | goed |

## I. Klantenkant

| Wat is gedaan | Wat ik zag | Uitslag |
|---|---|---|
| `git diff --stat main` | Alleen bestanden van de admin | goed |
| 29 adressen vergeleken met `main`, waaronder homepage, alle landingspagina's, een bevestigingspagina en `/maatwerk` | 27 gelijk op wisselende codes na. De datums in de sitemap en de naam op `/up` verschilden door mijn testopstelling: de kopie van `main` had nieuwe bestandsdatums en geen lokale instellingen. | goed |

## J. Afsluiting

| Wat is gedaan | Wat ik zag | Uitslag |
|---|---|---|
| Alle tests | 594 PHP en 20 JavaScript groen | goed |
| Nieuwe bestanden doorzocht op gevoelige gegevens | Alleen verzonnen namen en adressen | goed |

## Bewust anders dan het ontwerp

De bestaande werking ging voor.

- "Label maken via PostNL" is blauw. Rood is voor stappen die de klant bereiken of niet terug te draaien zijn.
- "Klaar voor afhalen" in de lijst blijft een klik met een vraag.
- "Factuur mailen" staat alleen in het paneel.
- Het volledige bestelnummer staat in de lijst.
- Het paneel van een aanvraag toont alle gegevens, niet alleen de korte tekst uit de schets.
- Het keuzeformulier "Maandoverzicht facturen" staat nog onderaan Financieel.
- De browser vraagt het na als je weggaat met een half ingevuld prijsvoorstel.
- Een leeg boekhoudveld is wit met een gele rand en "nog leeg".

## Voor Elco

1. Open de admin een keer in Safari.
2. Maak in de admin een back-up voordat je live zet.
3. Zet het op een rustig moment live en open daarna elke adminpagina een keer.
4. Vergelijk de bedragen van een definitieve maand met de oude pdf. Importeer de XML niet nog een keer in Exact.
5. Volg de eerste afhaalorder en de eerste verzending helemaal: klopt de mail, het label en de status?
6. Gaat er iets mis, draai dan de merge terug en zet de vorige versie live. De database is niet veranderd, dus dat kan zonder verlies.
