# PRD — Rondo Scanner

| Kenmerk | Waarde |
| --- | --- |
| Status | Fase 1 t/m 3 geïmplementeerd. Praktijktest met apparatuur en vrijwilligers staat open. |
| Datum | 21 december 2026 |
| Onderdeel | Rondo Club, toegangscontrole |
| Eerste toepassingen | Thuiswedstrijden van AWC en het lustrumfeest |
| Gerelateerde PRD’s | [Ledenpassen](membership-passes.md) en [Evenementen en kaartverkoop](evenementen-en-kaartverkoop.md) |

## 1. Doel

Een vrijwilliger scant bij de ingang van het sportpark de ledenpas op de telefoon van een
bezoeker. Op de iPad naast hem verschijnen de pasfoto, de naam en het oordeel van Rondo.
Hij kan de foto vergelijken met de bezoeker en meteen de volgende pas scannen, zonder het
scherm aan te raken. Bij een feestavond ziet hij het type kaart en de juiste avond. Aan de
kluisjesbalie ziet hij of hij één sleutel mag meegeven.

Rondo Scanner wordt de gezamenlijke scanpagina van Rondo Club. De club kan een telefoon
met camera gebruiken, een vaste post met tablet en handscanner inrichten of beide combineren.
Alle posten controleren de geldigheid online bij dezelfde Rondo-installatie.

**Afbakening.** Dit PRD beschrijft de bediening, apparatuur, terugkoppeling en verwerking
van scans. Het [PRD voor ledenpassen](membership-passes.md) beschrijft de pasrechten. Het
[kaartverkoop-PRD](evenementen-en-kaartverkoop.md) bepaalt welke tickets de organisatie
uitgeeft, intrekt of aan de kassa al als gebruikt markeert. De scanner verkoopt geen kaarten
en verwerkt geen betalingen. De wedstrijdscanner moet zelfstandig kunnen worden opgeleverd.

## 2. Inrichting van een controlepost

### Voorkeursopstelling voor de proef

Plaats een iPad in liggende stand op een standaard, met het scherm naar de vrijwilliger.
Gebruik als eerste testapparaat de [Zebra DS2278-HC met laadstation](https://rs-smartbuildings.nl/product/zebra-ds2278-hc-draadloze-barcodescanner-usb-kit-met-presentatiecradle-ds2278-hcbu2100prr).
De aanschaf en de combinatie met de beoogde iPad zijn nog niet bevestigd.

1. Stel de handscanner in als Bluetooth-toetsenbord (HID) en koppel hem rechtstreeks aan
   de iPad. Gebruik het laadstation om de scanner op te laden. Controleer bij de proef of
   de directe koppeling ook na terugplaatsen en uitnemen blijft werken.
2. Stel de scanner in op één volledige code per scan, afgesloten met Enter. Stem de
   toetsenbordindeling van de scanner en iPad op elkaar af. Gebruik de
   [Zebra-specificaties](https://www.zebra.com/us/en/products/spec-sheets/scanners/healthcare-scanners/ds2200-hc.html)
   en de [koppelhandleiding](https://www.zebra.com/content/dam/support-dam/en/documentation/unrestricted/guide/product/ds2278-qsg-en.pdf#page=11).
3. Open Rondo Scanner in Safari. De iPad gebruikt wifi of mobiel internet voor de controle.
   Bluetooth verzorgt alleen de overdracht van scanner naar iPad.
4. Scan een herkenbare testcode van de instelpagina. Toon afzonderlijk of de invoer
   compleet is, de server bereikbaar is en het geluid werkt. Een test registreert geen
   bezoeker en verbruikt geen ticket.

Dezelfde invoermethode moet werken met andere Bluetooth- en USB-scanners die een toetsenbord
nabootsen. Andere modellen en combinaties krijgen pas na een praktijktest de status getest.

### Twee manieren om te scannen

| Modus | Bediening | Bij een storing |
| --- | --- | --- |
| Externe scanner | Lees één code tot Enter. Houd de invoer gereed zonder zichtbaar toetsenbord of tik tussen bezoekers. | Toon bij verloren invoerfocus hoe de vrijwilliger de invoer herstelt. Bied een testscan en wisselen naar de camera aan. |
| Camera | Vraag bij het starten toestemming voor de achtercamera. Houd de videostream actief tussen scans. | Geef bij geweigerde toestemming of een bezette camera een concrete herstelactie. Bied de externe scanner aan. |

Activeer steeds één invoerbron. Na een wissel blijft het gekozen controlepunt zichtbaar.
Verwerk geen gedeeltelijke code na een onderbreking. Een gereed invoerveld is geen bewijs
van een actieve Bluetooth-verbinding. Geef bij twijfel de optie **Test scanner**.

## 3. Werkwijze voor vrijwilligers

1. **Starten.** De vrijwilliger logt in met het bestaande recht `toegangscontrole` of als
   administrator. De bestaande route `/lidpas-scanner` en de beperkte entreerol blijven werken.
   De bezoeker heeft voor het tonen van een ticket of gastpas geen account nodig.
2. **Kiezen.** Kies Wedstrijd, Evenement of Alleen pas controleren. Behoud bij wedstrijden
   de bestaande selectie uit de Sportlink-feed en handmatige wissel. Bij evenementen kiest
   de vrijwilliger expliciet evenement, avond en controlepunt. De server controleert of de
   gebruiker voor dit controlepunt bevoegd is.
3. **Controleren.** Bovenaan blijven de selectie, invoermodus en verbindingsstatus zichtbaar.
   Bij een nieuwe code verdwijnt het vorige oordeel direct. Tijdens de online controle staat
   er **Bezig met controleren**. Pas na een definitief antwoord verschijnt de uitkomst.
4. **Doorwerken.** De volgende scan vervangt het resultaat zonder extra tik. Wis de vorige
   foto en persoonsgegevens uiterlijk na vijf seconden inactiviteit als startwaarde voor
   de proef. Een laat geladen foto mag nooit bij de volgende bezoeker verschijnen.
5. **Overdragen.** Bij pauzeren, wisselen van controlepunt, achtergrondgebruik of afmelden
   stopt de invoer en verdwijnt het resultaat. Controleer bij hervatten de sessie en de
   gekozen post. Laat een vrijwilliger op een gedeeld toestel eenvoudig afmelden.

Gebruik op de iPad een schermvullende weergave met links een grote foto of ticketsymbool
en rechts het oordeel en de actie. Op een telefoon staan die onder elkaar. Houd het scherm
tijdens een actieve dienst wakker waar het apparaat dit ondersteunt. Toon anders vóór
aanvang hoe de vrijwilliger automatisch vergrendelen kan voorkomen.

## 4. Wat de vrijwilliger ziet

| Gekozen controle | Gegevens op het scherm | Gevolg bij een eerste geldige scan |
| --- | --- | --- |
| Wedstrijd, leden- of sponsorpas | Grote pasfoto indien beschikbaar, naam, pastype en zo nodig bedrijfsnaam | Tel de persoon één keer voor de gekozen wedstrijd. |
| Wedstrijd, gastpas | Gastnaam, naam van de uitnodiger en wedstrijd | Controleer de gastpas voor deze wedstrijd en tel de gast één keer. |
| Alleen pas controleren | Geldigheid van de ledenpas en duidelijk **Geen registratie** | Geen toegang registreren en geen teller verhogen. |
| Evenement, entree | Evenement, avond, entree of vrijkaart en ticketnummer | Markeer één kaart als gebruikt en tel één bezoeker. |
| Evenement, kluisjes | Avond, vouchernummer en **Geef één sleutel uit** | Wissel één voucher in. De bezoekerstelling blijft gelijk. |

Ontbreekt een ledenfoto, toon dan **Geen foto beschikbaar** en een neutraal pictogram.
Een foto ondersteunt de visuele controle door de vrijwilliger. Er vindt geen automatische
gezichtsherkenning plaats. Toon bij overdraagbare kaarten geen foto of naam van de koper.

| Signaal | Betekenis en actie |
| --- | --- |
| Groen met vinkje | De server bevestigt de nieuwe registratie. Toon **Toegang geregistreerd** of **Geef één sleutel uit**. |
| Blauw met informatiepictogram | Bij losse pascontrole verschijnt **Geldige pas — geen registratie**. Na herstel toont **Eerder goedgekeurd** het tijdstip van de eerste registratie. Geen tweede toegang of sleutel. |
| Oranje met klok | **Al gescand om …** bij een wedstrijd, zonder extra telling. Bij een evenement betekent **Al gebruikt** geen tweede toegang of sleutel. |
| Rood met kruis | Toon een korte reden zoals ingetrokken pas, verkeerde avond of verkeerd controlepunt. Laat een elders geldige kaart ongebruikt. |
| Neutraal met verbindingssymbool | **Controle niet gelukt** of **Uitkomst onbekend**. Geef geen toestemming. Bied opnieuw controleren aan. |

Gebruik altijd tekst en een pictogram naast kleur. Geef na de controle herkenbaar verschillende
geluiden voor geldig, dubbel en afgewezen en bied waar mogelijk trilling aan. De piep van de
handscanner bevestigt alleen dat de code is gelezen. Zet die piep bij voorkeur uit of maak
hem duidelijk anders dan het Rondo-signaal. De vrijwilliger volgt het oordeel op het scherm.

## 5. Betrouwbare registratie en telling

- Houd per post één controle tegelijk actief. Herken bij cameragebruik een stilgehouden
  code als één aanbieding. Een andere code kan direct door. Waarschuw duidelijk als de
  vrijwilliger tijdens een lopende controle een tweede kaart opnieuw moet aanbieden.
- Laat de server het recht, de wedstrijd of sessie, het controlepunt en de gebruiksstatus
  controleren. Verwerk geldig verklaren en registreren als één handeling. Bij twee gelijktijdige
  scans van hetzelfde ticket op verschillende apparaten krijgt precies één post toestemming.
- Gebruik bij een weggevallen antwoord een uniek verzoeknummer om het resultaat van diezelfde
  poging op te vragen. Onderscheid dit van opnieuw aanbieden van een reeds gebruikte kaart.
  Toon bij een onzekere uitkomst geen groen en tel nooit dubbel.
- Een wedstrijddubbel volgt de bestaande wedstrijdregels. Een lustrumticket blijft na
  gebruik ongeldig, ook na directe toelating bij de kassa. Een betaal-QR, ledenpas of
  kluisvoucher kan geen feesttoegang verlenen. Wissel bij een verkeerde code nooit
  automatisch van controlepunt.
- Toon per wedstrijd het totaal en de bestaande verdeling naar pastype. Toon bij de entree
  unieke toegelaten bezoekers en bij de kluisjes de aantallen verkocht, uitgegeven en nog af
  te halen. Ververs de totalen op de achtergrond. De toegangsbeslissing wacht niet op de
  volledige statistieken. Een tellerstoring mag een bevestigde scan niet ongedaan maken.

### Uitval en herstel

Bij uitval van de handscanner kan een vrijwilliger met de camera verder. Bij uitval van de
internetverbinding helpt een andere invoerbron niet. Toon de storing en probeer een andere
verbinding, bijvoorbeeld een mobiele hotspot. Controleer na herstel eerst of een lopende
scan al was verwerkt.

De eerste versie geeft geen zelfstandige offline goedkeuring. Losse apparaten kunnen bij
uitval niet vaststellen of dezelfde kaart elders is gebruikt. Het voorgestelde handmatige
noodproces voor het lustrum staat in [hoofdstuk 4 van het kaartverkoop-PRD](evenementen-en-kaartverkoop.md#41-entree-en-kluisjes).
De organisatie moet hierover nog besluiten. Een lokale gezamenlijke controleserver is een
mogelijke latere uitbreiding.

## 6. Aansluiting op Rondo Club

| Bestaand onderdeel | Wijziging |
| --- | --- |
| [Scanpagina](../../src/pages/MembershipPassScanner.jsx) en [router](../../src/router.jsx) | Behoud de route en splits camera, externe invoer en resultaatweergave. Voorkom dat de camera na iedere scan wordt afgesloten. |
| [Wedstrijdselectie](../../src/utils/accessEvents.js) en [gegevens ophalen](../../src/hooks/useAccessEvents.js) | Behoud de selectie voor wedstrijden. Voeg aparte evenementkeuze toe. Gebruik de bestaande periodieke verversing van wedstrijdtotalen. |
| [Toegangsroutes](../../includes/class-rest-access-events.php) en [pascontrole](../../includes/class-rest-membership-passes.php) | Hergebruik pascontrole, gastpascontrole en het bestaande fotoveld. Controleer de leesbaarheid van de huidige miniatuur op de iPad voordat een grotere foto wordt opgevraagd. |
| [Toegangsregistratie](../../includes/class-admission-service.php) | Behoud de wedstrijdgebonden dubbeldetectie. Vermijd het opnieuw doorlopen van alle registraties bij elke scan. Houd ticketgebruik gescheiden van persoonsgebonden wedstrijdcontrole. |
| [Kaartverkoop](evenementen-en-kaartverkoop.md) | Spreek in verkoopfase 1 af hoe losse QR-codes worden herkend. Koppel in verkoopfase 2 de scanner aan de actuele ticketstatus, kassa, intrekkingen en statistieken. |

De entreerol geeft geen toegang tot de volledige ledenadministratie, bestellingen of financiële
gegevens. Bewaar geen ruwe codes, pasfoto’s of bezoekerslijsten in browseropslag of diagnostische
logs. Volg voor wedstrijdscans de bestaande bewaartermijnen van leden- en gastpassen en voor
evenementen de regels uit het kaartverkoop-PRD.

## 7. Fasering en acceptatie

### Fase 1 — Wedstrijden en doorlopend scannen

- [ ] De telefoon scant achtereenvolgens een ledenpas, gastpas en ingetrokken pas zonder de
      camera opnieuw te starten. Een stilgehouden code veroorzaakt geen reeks meldingen.
- [ ] Selectie van één of meer wedstrijden, wisselen en alleen controleren blijven werken.
      Een tweede scan telt niet opnieuw mee. Bestaande tests voor
      [selectie](../../tests/js/accessEventSelection.test.mjs), [wedstrijdtoegang](../../tests/Wpunit/AccessEventTest.php)
      en [gastpassen](../../tests/Wpunit/GuestPassTest.php) blijven slagen.
- [ ] Twee posten zien dezelfde bijgewerkte totalen. Een vertraagd antwoord of een oude foto
      kan het oordeel over de volgende bezoeker niet overschrijven.

### Fase 2 — Externe scanner en proef op het sportpark

Open **Rondo Scanner** en kies **Alleen pas controleren** voor een proef zonder wedstrijd.
Tik op **Test scanner** en lees de getoonde QR-code met de handscanner. Voor een cameratest
toon je diezelfde code op een tweede scherm. Controleer of de invoer compleet is en beluister
de drie geluiden. Er worden in deze stand geen passen opgevraagd of bezoeken geregistreerd.
Kies **Test stoppen** om in de geselecteerde modus door te gaan. Alleen pas controleren
blijft zonder registratie. Voor de wedstrijdproef gebruik je een aparte testwedstrijd.

Tik op **Pauze** om de meetresultaten van de huidige invoermethode af te lezen. De
scanner meet de tijd vanaf de volledige code tot het eerste schermbeeld met een oordeel
en apart tot het laden van de foto. De cijfers zijn een benadering in de browser.
De testcode en herstelpogingen tellen niet mee. Bij wisselen van invoermethode of stoppen
vervallen de metingen. Noteer ze vooraf zonder namen, foto's of codes.

| Meting per opstelling | Resultaat |
| --- | --- |
| Datum, locatie, toestel, besturingssysteem, browser en verbinding | |
| Scanner, invoermethode, toetsenbordindeling, Enter en laadstation | |
| Aantal aanbiedingen en direct leesbaar, uitgesplitst naar scherm en papier | |
| Tijd tot volledige invoer, apart meten bij het aanbieden | |
| Tijd tot oordeel, aantal metingen en 95e percentiel in ms | |
| Tijd tot laden foto, aantal metingen en 95e percentiel in ms | |
| Leesbaarheid, geluid, herstel na appwissel en stroomvoorziening | |
| Uitkomst en vervolgactie | |


- [ ] Test de iPad met Safari en de DS2278-HC naast de telefooncamera. Gebruik dezelfde
      reeks testpassen op iPhone, Android, in Wallet en op papier. Neem ook lange Rondo-codes,
      een gedimd scherm, tegenlicht en een ontbrekende pasfoto mee.
- [ ] Controleer een reeks opeenvolgende scans zonder aanraken van de iPad. Test ook wisselen
      van app, vergrendelen, herverbinden, terugplaatsen in de cradle en herstel van invoerfocus.
- [ ] Test met een vrijwilliger of foto, naam en oordeel vanaf de werkplek goed leesbaar zijn
      en of de geluiden ook bij omgevingslawaai te onderscheiden zijn.
- [ ] Leg per opstelling vast hoeveel codes bij de eerste poging leesbaar zijn en meet apart
      de tijd tot uitlezen en de tijd van volledige invoer tot zichtbaar oordeel. Streef bij
      goede verbinding voor 95% van de scans naar maximaal 500 ms voor die tweede stap.
      Noteer ook hoe snel de foto zichtbaar is. Dit is een proefdoel, geen gemeten resultaat.
- [ ] Noteer toestel, softwareversie, scannerinstellingen en uitkomsten. Beslis op basis van
      de proef of AWC de combinatie als vaste opstelling wil gebruiken.

### Fase 3 — Evenementen en kluisjes

Kies **Evenement**, de avond en de post **Entree** of **Kluisjes**. De entree telt
toegelaten bezoekers. De kluisjesbalie ziet hoeveel vouchers zijn verkocht, hoeveel
sleutels zijn uitgegeven en hoeveel er nog afgehaald kunnen worden. De telling wordt
na een scan en elke vijf seconden ververst. Volg het oordeel op de kaart als de telling
vertraagd is.

**Bij een onderbroken scan**

1. Geef bij **Uitkomst onbekend** geen toegang of sleutel. Herstel de verbinding en kies
   **Controleer dezelfde poging**. Na herladen kies je als dezelfde medewerker in hetzelfde
   tabblad de post met **Onbevestigde scan** en start je de scanner.
2. Bij **Eerder goedgekeurd** controleer je het ticketnummer en tijdstip. Handel die
   eerste registratie één keer af. Verwijs bij twijfel naar de coördinator.
3. Bij **Geen registratie bevestigd** bied je dezelfde kaart opnieuw aan. Wacht op groen.

Herstel vraagt alleen de eerdere registratie op. Het tabblad bewaart daarvoor tijdelijk het
bestelnummer en verzoeknummer per medewerker, evenement, avond en post. De QR-code wordt
niet opgeslagen. Als de browser tabbladopslag blokkeert, werkt herstel alleen zolang het
scanscherm openblijft.

**Lokaal getest met testkaarten**

- [x] Op vrijdag en zaterdag blijven kaarten na een verkeerde avond of post geldig op de
      juiste plek. Vrijkaarten werken één keer en ingetrokken kaarten worden geweigerd.
- [x] Twee gelijktijdige verzoeken van verschillende medewerkers leveren per kaart één
      goedkeuring en één melding van dubbel gebruik op. Zowel de entree als de kluisjesbalie
      telt één registratie.
- [x] Na directe toelating bij de kassa is een tweede toegang geblokkeerd. De meegekochte
      kluisvoucher is nog één keer bruikbaar.
- [x] Bij uitval vóór verzending en na registratie blijft de telling juist. Ook na herladen
      kan alleen dezelfde medewerker op dezelfde post de eerdere goedkeuring terugvinden.

**Nog te oefenen op locatie**

- [ ] Scan dezelfde testkaart tegelijk op de iPad en een telefoon. Controleer op beide
      schermen dat één post groen krijgt, de andere dubbel gebruik meldt en de telling met
      één stijgt. Herhaal met een kluisvoucher.
- [ ] Oefen met vrijwilligers de overstap naar een hotspot en het herstel van een
      onbevestigde scan. Spreek met de coördinator het [noodproces bij volledige uitval](evenementen-en-kaartverkoop.md#41-entree-en-kluisjes)
      af en oefen ook het hervatten van verkoop en scans.

## 8. Open keuzes vóór ingebruikname

1. Welke iPad, standaard, stroomvoorziening en verbinding zijn bij de ingang beschikbaar?
2. Hoeveel posten zijn bij een thuiswedstrijd en per lustrumavond nodig en wie bedient ze?
3. Voldoen de leesbaarheid, de voorgestelde vijf seconden voor de foto en de gemeten snelheid
   tijdens de proef? Welke apparatuur wil AWC daarna aanschaffen of huren?
4. Wie coördineert storingen en welke handmatige procedure geldt bij volledige uitval?
   Voor het lustrum blijft dit onderdeel van vraag 16 in het kaartverkoop-PRD.
