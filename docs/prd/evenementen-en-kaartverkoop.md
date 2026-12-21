# PRD — Evenementen en kaartverkoop in Rondo Club

| Kenmerk | Waarde |
| --- | --- |
| Status | Concept ter bespreking |
| Datum | 21 december 2026 |
| Eerste toepassing | Lustrumfeest van AWC |
| Verkoopstart | 2 januari 2027 om 10.00 uur (Europe/Amsterdam) |
| Betrokkenen | Lustrumcommissie, penningmeester, vrijwilligers aan de deur en Rondo Club |
| Gerelateerd PRD | [Rondo Scanner](rondo-scanner.md) voor wedstrijden, evenementen en kluisjes |

## 1. Doel en afbakening

AWC wil zoveel mogelijk kaarten voor beide feestavonden vooraf verkopen. Een bezoeker die via
WhatsApp een link ontvangt, moet op zijn telefoon in één keer kaarten voor vrienden en kluisjes
voor beide avonden kunnen kopen. **Kopen, ontvangen, delen en gebruiken kan zonder Rondo-account,
lidmaatschap of installatie van een app.** Ook na betaling is registratie vrijwillig.

De organisatie wil de Early Bird-actie kunnen verlengen, per avond zien wat nog beschikbaar is en bezoekers
snel toelaten. We bouwen dit als herbruikbaar onderdeel **Evenementen** van Rondo Club. Programma,
prijzen, capaciteit en huisstijl komen uit de evenementinstellingen. De eerste versie werkt met één ticket per
bezoeker per avond, zonder stoelkeuze of toewijzing van een specifiek kluisnummer.

| Fase | Wanneer nodig | Resultaat |
| --- | --- | --- |
| 1. Online verkoop | Vóór de verkoopstart | Een gast kan afrekenen, kaarten ontvangen en afzonderlijk delen. De organisatie kan bestellingen beheren. |
| 2. Uitvoering | Vóór de eerste feestavond | Vrijwilligers kunnen scannen, kluisjes uitgeven en kassaverkoop registreren. De organisatie kan vrijkaarten uitgeven en annuleringen en terugbetalingen verwerken. |
| 3. Uitbreidingen | Na de basisversie, naar behoefte | Wallet, combitickets, kortingscodes, Mijn tickets, ledenprijzen en besloten evenementen. |

De lustrumgegevens hieronder komen uit de aangeleverde briefing. De uitwerking van de module is
een voorstel. [De open vragen](#8-open-vragen-en-beslismomenten) geven aan welke keuzes de club
nog moet maken.

**Hoe meten we het resultaat?** De commissie ziet per avond hoeveel entreekaarten er op de
oorspronkelijke actiedeadline verkocht waren, hoeveel er tijdens een verlenging bijkwamen en
welk deel van de capaciteit vóór opening van de tent is verkocht. Bewaar daarvoor de eerste en
gewijzigde einddatum. Tel kluisjes, onbetaalde reserveringen en geannuleerde kaarten apart.

## 2. Eerste evenement — AWC Lustrumfeest

| Onderdeel | Vrijdag | Zaterdag |
| --- | --- | --- |
| Datum | Nog te bepalen | Nog te bepalen |
| Locatie | AWC | AWC |
| Tent open | 20.00 uur | 20.00 uur |
| Programma | Feest DJ Maarten, Daymian van Os en Nick Kosterman | Coverband One Shot met DJ Rob Toonen |
| Early Bird via Rondo | € 12,50 | € 15,00 |
| Online na de actie | € 15,00 | € 17,50 |
| Online verkoop sluit standaard | Vrijdag om 20.00 uur | Zaterdag om 20.00 uur |
| Aan de kassa | € 15,00 | € 17,50 |
| Kluisje per avond | € 2,00 | € 2,00 |
| Totale bezoekerscapaciteit | Nog te bepalen | Nog te bepalen |
| Plaatsen voor kassaverkoop | Nog te bepalen | Nog te bepalen |
| Plaatsen voor gasten, sponsoren en vrijwilligers | Nog te bepalen | Nog te bepalen |
| Aantal kluisjes | Nog te bepalen | Nog te bepalen |

De verkoop start op **2 januari 2027 om 10.00 uur**. De Early Bird-prijzen gelden tot en met
**31 januari 2027 om 23.59 uur** (Europe/Amsterdam). De beheerder kan de actie handmatig
verlengen in Rondo. De verkooppagina toont steeds de ingestelde einddatum. Na de actie gelden
online dezelfde entreeprijzen als aan de kassa. De online verkoop sluit standaard bij het
openen van de tent om 20.00 uur. De beheerder kan de sluitingstijd per avond aanpassen.

Voor het lustrum verkoopt AWC uitsluitend losse entreekaarten per avond. Bezoekers kunnen
vrijdag en zaterdag in één bestelling afrekenen. Er is geen weekendticket of combikorting.

Op de verkooppagina en in de bevestiging staat voor beide avonden dezelfde tekst.

> De garderobe is onbewaakt. Bij alcoholverstrekking controleren we op 18+.

Vermeld geen minimumleeftijd voor toegang. Vraag bij de bestelling geen geboortedatum. Een
entreeticket geeft geen uitsluitsel over de leeftijd van de bezoeker.

## 3. Fase 1 — Online verkoop

### 3.1 Van gedeelde link tot ticket

1. **Kiezen.** De bezoeker opent bijvoorbeeld `/tickets/lustrum` in de clubhuisstijl, met
   campagnebeeld, locatie, programma, praktische informatie en actuele prijzen. Beide avonden
   staan op één pagina. Vóór de start toont de pagina de openingsdatum van de verkoop.
2. **Samenstellen.** Per avond kiest de bezoeker aantallen entreekaarten en kluisjes. Toon per
   regel de prijs, het subtotaal en de beschikbaarheid. Een uitverkocht kluisje blokkeert de
   verkoop van entreekaarten niet. Toon het volledige eindbedrag vóór de betaalstap.
3. **Contactgegevens.** Vraag alleen naam en e-mailadres van de koper. Een ingelogde koper kan
   vooraf ingevulde gegevens aanpassen. Maak voor een gast geen account of persoonsrecord aan.
   Koppel een gastbestelling nooit automatisch op basis van een overeenkomend e-mailadres.
   Voeg kopers niet automatisch toe aan het personenbestand of aan een mailinglijst.
4. **Betalen.** Toon vóór aankoop het contactadres en de annuleringsvoorwaarden. Wie zelf
   annuleert krijgt geen geld terug en kan de kaarten doorgeven. Als AWC een avond afgelast,
   betaalt de club alle kaarten en kluisjes voor die avond volledig terug.
   Controleer prijs en voorraad opnieuw op de server. Leg de volledige bestelling
   tijdelijk vast en stuur de koper naar één Mollie-betaallink. Meld gewijzigde prijzen of
   aantallen vóór het afrekenen en laat de koper de wijziging bevestigen.
5. **Ontvangen.** De terugkeerpagina toont de actuele betaalstatus. Zolang de betaling nog niet
   bevestigd is, ziet de koper dat de controle loopt en dat hij niet opnieuw hoeft te betalen.
   Na bevestiging toont Rondo de kaarten en stuurt het één bevestigingsmail, ook als de koper
   het betaalvenster al heeft gesloten.
6. **Delen.** De koper opent de bestelling via een persoonlijke link en kan elk ticket apart
   bekijken, als pdf downloaden of delen via WhatsApp of e-mail. Elk ticket
   toont evenement, avond, datum, locatie, soort, uniek nummer en QR-code. Een gedeelde link
   geeft uitsluitend toegang tot dat ene ticket. Toon daarop geen kopergegevens of andere kaarten.

**Overdraagbaarheid.** Entreekaarten, vrijkaarten en kluisvouchers staan niet op naam.
Iedereen mag ze afzonderlijk doorgeven. De ontvanger heeft geen Rondo-account nodig.
Vermeld bij het delen dat de eerste geldige scan telt. Daarna zijn alle exemplaren van
dezelfde code onbruikbaar, ook het origineel.

**Voorbeeldbestelling bij de voorgestelde prijsopbouw**

| Product | Aantal | Stukprijs | Subtotaal |
| --- | ---: | ---: | ---: |
| Entree vrijdag | 2 | € 12,50 | € 25,00 |
| Kluisje vrijdag | 1 | € 2,00 | € 2,00 |
| Entree zaterdag | 2 | € 15,00 | € 30,00 |
| Kluisje zaterdag | 1 | € 2,00 | € 2,00 |
| **Eén betaling** | | | **€ 59,00** |

Deze bestelling levert vier afzonderlijke entreekaarten en twee kluisvouchers op. De koper
kan één vrijdagkaart doorsturen aan een vriend die later aankomt. De koper en de vriend zien
dan dezelfde code. Delen, downloaden en opnieuw versturen leveren geen extra toegang op.

### 3.2 Beheer en publicatie

Een evenementenbeheerder maakt in **Evenementen** een concept aan, bekijkt een voorbeeld van de
openbare pagina en plant de verkoop. De beheerder kan de verkoop per avond pauzeren of sluiten.
Reeds uitgegeven kaarten blijven bereikbaar als de verkoop sluit.

| Tabblad | Beschikbaar in fase 1 | Toevoeging in fase 2 |
| --- | --- | --- |
| Overzicht | Verkoop per dag, omzet, gereserveerd, verkocht en beschikbaar per avond en product | Kassa, vrijkaarten, terugbetalingen, toegelaten bezoekers en uitgegeven kluisjes |
| Avonden | Datum, openingstijd, locatie, programma en capaciteit | Tijden voor toegangscontrole |
| Tickets | Soort, voorraad, prijsperiodes, verkoopstart en verkoopstop | Kassatarieven en verkoop aan de deur |
| Bestellingen | Zoeken op nummer, naam of e-mail, betaalstatus, tickets, verzendstatus, e-mailadres corrigeren en opnieuw mailen | Vrijkaarten uitgeven en mailen, annuleren, intrekken en terugbetalen |
| Toegangscontrole | — | Controlepunten, bevoegde vrijwilligers en scanresultaten |
| Instellingen | Huisstijl, campagnebeeld, contactadres, bevestigingsmail, Mollie-account, bestellimiet en reserveringstijd | Betaalmethoden aan de kassa en rollen voor kassa en controlepunten |

De beheerder ziet vóór publicatie welke gegevens ontbreken. Voor verkoop zijn minimaal een datum,
locatie, capaciteit, actieve prijsperiode, betaalrekening en contactadres nodig. Kluisjes kunnen
afzonderlijk aan of uit. Een voorbeeldweergave start geen echte betaling.

### 3.3 Prijzen en beschikbaarheid

De beheerder stelt per avond drie aantallen in. De **totale bezoekerscapaciteit** is de harde
bovengrens. Daarbinnen kan de beheerder plaatsen apart houden voor **kassaverkoop** en voor
**gasten, sponsoren en vrijwilligers**. Beide reserveringen staan standaard op nul en mogen
samen nooit groter zijn dan de totale capaciteit.

De overige plaatsen zijn online beschikbaar voor Early Bird en reguliere verkoop. Trek actieve
betaalreserveringen en uitgegeven kaarten af van de voorraad waaruit ze komen. Zo telt een
verkocht kassakaartje uit de kassareserve maar één keer mee. Zodra de online voorraad op is,
toont de webshop voor die avond **Uitverkocht**, ook als er nog plaatsen apart staan.

- De beheerder stelt de voorraad kluisjes per avond in. Een kluisje kost € 2,00 per avond.
  Bezoekers mogen één kluisje delen. Elke voucher reserveert één kluisje en telt niet mee
  voor de bezoekerscapaciteit.
- Per entreekaart mag de koper in dezelfde bestelling maximaal één kluisje voor die avond
  toevoegen. Los of achteraf bijbestellen is uitgesloten. Controleer dit per avond bij het
  aanpassen van de aantallen en op de server vóór betaling, zowel online als aan de kassa.
- Prijsperiodes voor hetzelfde product en verkoopkanaal mogen elkaar niet overlappen. Een actie
  t/m 31 januari loopt tot 1 februari om 00.00 uur, exclusief. Bij verlenging schuift de
  aansluitende prijsperiode mee na bevestiging. Zonder geldig vervolgtarief stopt de online
  verkoop van dat product. Toon de gevolgen vóór het opslaan.
- Bewaar de prijs bij het starten van de betaalstap. Een lopende reservering houdt die prijs tot
  het einde van de betaaltermijn. Een latere prijswijziging verandert betaalde bestellingen nooit.
- Een scan maakt geen plaats vrij voor wederverkoop. Blokkeer wijzigingen in de capaciteit
  of verdeling die ten koste gaan van actieve betaalreserveringen of uitgegeven kaarten.
- De beheerder stelt de bestellimiet en de reserveringstijd per evenement in. Voor het lustrum
  geldt een maximum van **10 entreekaarten per avond per bestelling**. Tel kluisjes apart.
  Controleer de limiet bij het kiezen van de aantallen en op de server vóór betaling.
- Reserveer bij het starten van de betaling alle kaarten en kluisjes in één keer voor
  **15 minuten**. Toon tijdens het afrekenen een aftelklok op basis van de vastgelegde
  eindtijd. Herladen van de pagina verlengt de reservering niet.
- Als één bestelregel niet meer beschikbaar is, reserveer dan niets. Ook bij gelijktijdige
  aankopen mag het laatste kluisje maar één keer worden toegezegd.

### 3.4 Betaling, levering en herstel

AWC draagt de transactiekosten. De koper betaalt de getoonde prijzen voor kaarten en kluisjes
zonder toeslag. De evenementenbeheerder kiest per evenement één van de Mollie-accounts die in
Rondo zijn geconfigureerd. Voor het lustrum staat die keuze nog open. Leg het gekozen account
bij elke bestelling vast. Een latere wijziging geldt alleen voor nieuwe bestellingen.

Gebruik de bestaande Mollie-integratie. In **Financiën** krijgt kaartverkoop een eigen
factuurtype en nummerreeks. Leg per bestelregel de avond en ticketsoort vast, zodat de
penningmeester de omzet per evenement, avond en ticketsoort kan bekijken, ook als iemand
in één bestelling kaarten en kluisjes voor beide avonden koopt.

Houd reservering, betaling, ticketuitgifte en e-mailbezorging afzonderlijk bij. Zo kan een
beheerder een betaalde bestelling met een mislukte e-mail direct herkennen.

| Situatie | Verwacht gedrag |
| --- | --- |
| Betaallink aanmaken mislukt | Geef de reservering vrij zodra vaststaat dat er geen bruikbare link bestaat. Bied opnieuw proberen aan. |
| Mollie bevestigt betaling | Controleer bestelling, rekening, bedrag en valuta. Zet de reservering om in verkoop en geef exact één ticket per gekocht exemplaar uit. |
| Dubbele melding of herladen van de pagina | Gebruik dezelfde betaling en tickets. Hervat alleen ontbrekende stappen. |
| Termijn verstrijkt | Sluit de betaallink, controleer de betaalstatus opnieuw en geef de voorraad automatisch vrij zodra betaling is uitgesloten. Houd twijfelgevallen apart voor controle. |
| Bevestiging komt binnen na vrijgave | Blokkeer automatische uitgifte boven de capaciteit. Meld de betaling aan beheer voor toewijzing bij beschikbare voorraad of terugbetaling. |
| Betaling bevestigd, tickets of mail ontbreken | Herstel de ontbrekende uitgifte of verzending via een herhaalbare taak. Toon de fout en een herstelactie in beheer. |

Bij een verkeerd e-mailadres kan de evenementenbeheerder na controle van de bestelling het
adres van de koper corrigeren en de tickets opnieuw versturen. De correctie geldt alleen
voor die bestelling en verandert de betaling en het aantal uitgegeven kaarten niet.

De penningmeester moet betalingen aan bestellingen kunnen koppelen. Afgebroken aankopen leiden
niet tot openstaande contributies of betaalherinneringen. Tot de terugbetaalfunctie uit fase 2
beschikbaar is, heeft de organisatie een handmatige procedure nodig voor uitzonderingen,
inclusief het ongeldig maken van betrokken codes vóór ingebruikname van de scanner.

### 3.5 Acceptatie voor verkoopstart

- [ ] Een uitgelogde bezoeker voltooit op een telefoon de voorbeeldbestelling voor € 59,00,
      ontvangt zes unieke codes en kan er één delen zonder andere kaarten prijs te geven.
- [ ] De koper kan een entreekaart en een kluisvoucher afzonderlijk delen via WhatsApp of
      e-mail. De ontvanger kan beide zonder tenaamstelling of login openen en downloaden. Er is
      geen gebruiker of persoon aangemaakt. Een ingelogde koper kan dezelfde route volgen.
- [ ] Op 2 januari 2027 om 09.59 uur is bestellen nog niet mogelijk. Om 10.00 uur opent de
      verkoop tegen de Early Bird-prijzen.
- [ ] Op 31 januari om 23.59 uur geldt de actie nog. Zonder verlenging betalen kopers vanaf
      1 februari om 00.00 uur € 15,00 voor vrijdag en € 17,50 voor zaterdag. Bij verlenging
      verschuift de prijswissel naar het einde van de actie. Eerdere bestellingen blijven gelijk.
- [ ] Bij de standaardinstellingen sluit vrijdag om 20.00 uur de online verkoop voor vrijdag.
      Zaterdag blijft bij voldoende voorraad online te koop tot zaterdag 20.00 uur. Een
      wijziging van de sluitingstijd voor één avond heeft geen invloed op de andere avond.
- [ ] Houd op vrijdag plaatsen apart voor beide groepen. Na verkoop van de laatste online
      plaats toont vrijdag **Uitverkocht**. De apart gehouden plaatsen blijven beschikbaar
      voor hun eigen groep en de voorraad voor zaterdag blijft gelijk.
- [ ] Bij voldoende voorraad kan de koper 10 vrijdagkaarten en 10 zaterdagkaarten in één keer
      bestellen. Een elfde kaart voor dezelfde avond wordt geweigerd, ook bij minder dan
      10 kaarten voor de andere avond.
- [ ] De aftelklok start bij de betaalstap en toont na vijf minuten en herladen nog tien minuten.
      Zodra de betaling definitief is verlopen, komen alle gereserveerde kaarten en kluisjes
      automatisch vrij. Test beide instellingen ook met afwijkende waarden op een ander evenement.
- [ ] Met twee vrijdagkaarten kan de koper nul, één of twee vrijdagkluisjes kiezen. Een derde
      kluisje, een zaterdagkluisje zonder zaterdagkaart en een losse nabestelling worden geweigerd.
- [ ] Bij twee gelijktijdige pogingen voor het laatste kluisje slaagt er één. De andere koper
      krijgt de keuze verder te gaan zonder kluisje. Er blijft geen gedeeltelijke reservering achter.
- [ ] Een verlopen betaling, vertraagde bevestiging, dubbele melding en mislukte mail zijn
      getest. Geen enkele route leidt tot dubbele uitgifte of verkoop boven de capaciteit.
- [ ] De beheerder vindt de bestelling terug en verstuurt dezelfde kaarten opnieuw. De
      penningmeester kan het betaalde bedrag herleiden tot de juiste rekening en bestelling.
- [ ] De voorbeeldbestelling kost ook bij Mollie € 59,00. De factuur valt in de eigen reeks
      voor kaartverkoop. De omzet is € 27,00 voor vrijdag en € 32,00 voor zaterdag.
- [ ] Na wijziging van het Mollie-account loopt een nieuwe betaling via het nieuw gekozen
      account. Rondo verwerkt een eerdere bestelling nog via het oorspronkelijke account.

## 4. Fase 2 — Uitvoering op de feestavonden

### 4.1 Entree en kluisjes

De vrijwilliger logt in bij [Rondo Scanner](rondo-scanner.md) en kiest het evenement, de avond
en het controlepunt. De keuze blijft tijdens het scannen duidelijk zichtbaar. De vrijwilliger
kan de telefooncamera gebruiken of een externe scanner met een tablet. De proef met een iPad
en een Zebra DS2278-HC staat beschreven in het scanner-PRD.

De [evenementenfunctie van Rondo Scanner](rondo-scanner.md#fase-3--evenementen-en-kluisjes)
hoort bij deze tweede fase van kaartverkoop. De verkoop kan al starten zodra in fase 1 de
ticketcodes en hun betekenis vastliggen en aan de acceptatiecriteria voor verkoop is voldaan.

Voor het lustrum zijn er vier combinaties van avond en controlepunt.

| Controlepunt | Geldig bewijs | Actie bij succesvolle scan |
| --- | --- | --- |
| Entree vrijdag | Vrijdagkaart | Eén bezoeker toelaten |
| Kluisjes vrijdag | Vrijdagvoucher | Eén sleutel uitgeven |
| Entree zaterdag | Zaterdagkaart | Eén bezoeker toelaten |
| Kluisjes zaterdag | Zaterdagvoucher | Eén sleutel uitgeven |

Elke entreekaart geeft één keer toegang. Na de eerste geldige scan of directe toelating
aan de kassa weigert Rondo elk volgend gebruik van dezelfde kaart, ook als de bezoeker
inmiddels naar buiten is gegaan. Rondo registreert alleen de eerste binnenkomst.
De organisatie beslist nog of bezoekers op een andere manier terug naar binnen mogen,
bijvoorbeeld met een polsbandje.

Bij de kluisjesbalie scant de vrijwilliger de QR-code van de kluisvoucher. Bij de eerste
geldige scan registreert Rondo de voucher als gebruikt en geeft de vrijwilliger één beschikbare
sleutel mee. De vrijwilligers houden zelf de fysieke sleutels bij. Rondo registreert geen
sleutelnummers, borg of teruggave.

De scanner toont een groot resultaat met tekst, pictogram en kleur. De server verwerkt de
controle en het eerste gebruik als één handeling, ook als twee telefoons tegelijk scannen.

| Resultaat | Wat ziet en doet de vrijwilliger? |
| --- | --- |
| Groen — geldig | Laat één bezoeker binnen of geef één sleutel uit. |
| Oranje — al gebruikt | Toon het tijdstip van de eerste scan. Verwijs bij twijfel naar de coördinator. |
| Rood — ongeldig | Toon de reden, bijvoorbeeld verkeerde avond, verkeerd controlepunt, ingetrokken of onbekend. Laat het ticket ongebruikt bij een verkeerde scan. |
| Geen verbinding | Toon dat controle niet mogelijk is. Probeer opnieuw of volg het afgesproken noodproces. |

**Noodproces als voorstel.** Test de verbinding op locatie en houd een mobiele hotspot gereed.
Bij volledige uitval schakelt de coördinator per avond en product over op één centrale lijst
met geldige ticketnummers en de laatst bekende gebruiksstatus. Pauzeer parallelle verkoop en
scans. Registreer handmatige uitgifte en controleer die bij herstel vóór heropening. Een
verouderde lijst kan recente betalingen of scans missen. Laat twijfelgevallen door de
coördinator beoordelen. Oefen deze overgang vooraf.

### 4.2 Kassa en overzicht

De kassamedewerker kiest avond, product en aantal. Rondo toont de kassaprijs, controleert
de kassareserve en de resterende vrije voorraad en registreert bedrag, betaalwijze en medewerker.
Plaatsen voor gasten, sponsoren en vrijwilligers blijven apart.

De evenementenbeheerder kan per evenement elke betaalmethode afzonderlijk inschakelen.
De kassa toont alleen de ingeschakelde methoden. Voor het lustrum staat de keuze nog open.

| Betaalmethode | Bevestiging aan de kassa |
| --- | --- |
| Pin | De bezoeker betaalt via de bestaande pinautomaat. Na een geslaagde betaling bevestigt de kassamedewerker dit handmatig in Rondo. |
| Contant | De kassamedewerker bevestigt in Rondo dat het geld is ontvangen. |
| iDEAL via QR-code | Rondo toont een QR-code met een Mollie-betaallink voor de kassabestelling. De bezoeker scant en betaalt. Rondo controleert de betaling via Mollie. |

Na bevestiging kan de kassamedewerker de bezoeker direct toelaten. Een eventueel meegekocht
kluisje blijft apart inwisselbaar. Een openstaande of mislukte betaling geeft geen toegang.
De QR-code voor de betaling geldt nooit als toegangsbewijs.

Bij de kasafsluiting toont Rondo per avond het aantal bevestigde verkopen en de ontvangen
bedragen, uitgesplitst per betaalmethode en kassamedewerker. Toon ook het avondtotaal.

Het overzicht toont per avond online verkoop, kassaverkoop, terugbetalingen, resterende capaciteit,
en unieke toegelaten bezoekers. Toon voor kluisjes per avond **verkocht**, **uitgegeven**
en **nog af te halen**. Het laatste aantal is het aantal geldige, ongebruikte vouchers.
Toon bruto ontvangen bedragen en terugbetalingen apart. Zonder uitgangsregistratie is het aantal toegelaten bezoekers cumulatief.
De organisatie kan hieruit geen actuele bezetting van de tent afleiden.

### 4.3 Annulering en terugbetaling

- **Annulering door de koper.** AWC geeft geen restitutie. De koper kan de kaarten en
  kluisvouchers vrij doorgeven.
- **Afgelasting door AWC.** Sluit de verkoop voor de afgelaste avond. Betaal per bestelling het
  volledige bedrag terug dat de koper voor die avond heeft betaald, inclusief kluisjes.
  Trek ook de vrijkaarten voor die avond in. De andere avond blijft ongewijzigd.
- **Uitzondering.** De penningmeester of een daartoe gemachtigde beheerder kan afzonderlijke
  ongebruikte tickets annuleren en via Mollie terugbetalen. Controleer het bedrag en leg de
  reden vast. Andere tickets in dezelfde bestelling blijven geldig.

Maak bij annulering alle exemplaren van de betrokken QR-codes direct ongeldig. Geef de plaatsen
en kluisjes terug aan de oorspronkelijke voorraad. Een afgelaste avond blijft gesloten.
Verwerk online terugbetalingen via het oorspronkelijke Mollie-account. Houd de status bij als
aangevraagd, bevestigd of mislukt. Een herhaalde verwerking mag nooit leiden tot een dubbele
terugbetaling of dubbele vrijgave van voorraad. Leg medewerker, tijdstip, reden en bedrag vast
en meld de uitkomst aan de koper.

### 4.4 Vrijkaarten

De evenementenbeheerder kiest per avond het aantal vrijkaarten en het e-mailadres van de
ontvanger. Rondo verstuurt de kaarten zonder betaalstap. De ontvanger kan elke kaart zonder
Rondo-account openen en tonen. Aan de entree gelden dezelfde QR-controles als voor betaalde
kaarten, inclusief de controle op de juiste avond en eenmalig gebruik.

Elke vrijkaart gebruikt één plaats uit de in fase 1 gereserveerde capaciteit voor gasten,
sponsoren en vrijwilligers. Blokkeer uitgifte boven de resterende reserve. Toon per avond
afzonderlijk hoeveel vrijkaarten zijn uitgegeven en gescand. Een gescande vrijkaart telt mee
bij de toegelaten bezoekers. Vrijkaarten tellen niet mee bij de betaalde verkoop of de omzet.

### 4.5 Acceptatie vóór de eerste feestavond

- [ ] Een beheerder mailt de laatste beschikbare vrijkaart voor vrijdag. Een volgende uitgifte
      voor vrijdag wordt geweigerd. De online voorraad en de zaterdagreserve blijven gelijk.
- [ ] De ontvanger kan de vrijkaart zonder account openen en doorgeven. Alleen de eerste geldige scan telt mee.
      Het overzicht toont één gebruikte vrijkaart en één extra toegelaten bezoeker, zonder omzet.

- [ ] Twee telefoons scannen dezelfde code tegelijk. Precies één scan slaagt. De andere geeft
      het tijdstip van gebruik terug. Een kopie van de pdf werkt daarna evenmin.
- [ ] Een zaterdagkaart op vrijdag, een kluisvoucher bij de entree en een ledenpas aan de
      feestingang geven geen toegang. De juiste kaart blijft bij het juiste controlepunt bruikbaar.
- [ ] Bij twee verkochte kluisjes en één ingewisselde voucher toont het overzicht voor die
      avond twee verkocht, één uitgegeven en één nog af te halen. Opnieuw scannen van dezelfde
      voucher geeft geen recht op een tweede sleutel en verandert de aantallen niet.
- [ ] Een bezoeker gaat naar buiten en toont later dezelfde kaart bij een andere ingang.
      De scanner meldt **Al gebruikt**, weigert toegang en laat de bezoekerstelling gelijk.
      Dit geldt ook na directe toelating aan de kassa.
- [ ] Een kassaverkoop en een online aankoop van de laatste plaats kunnen niet beide slagen.
      Directe toelating aan de kassa telt één keer mee.
- [ ] Een uitgeschakelde betaalmethode is niet beschikbaar aan de kassa. Pin en contant
      vereisen handmatige bevestiging. Bij iDEAL is directe toelating pas mogelijk nadat
      Rondo de betaling via Mollie heeft bevestigd.
- [ ] Test de kasafsluiting met twee medewerkers en alle drie de betaalmethoden. De subtotalen
      sluiten aan op het avondtotaal. Een mislukte betaling telt niet mee.
- [ ] Bij een gedeeltelijke terugbetaling vervalt alleen de gekozen code. Het financiële overzicht,
      de voorraad en de overige tickets kloppen ook bij een herhaalde melding.
- [ ] Als AWC de vrijdag van de voorbeeldbestelling afgelast, krijgt de koper € 27,00 terug.
      De twee vrijdagkaarten en de vrijdagvoucher vervallen. De zaterdagkaarten en de
      zaterdagvoucher blijven geldig en de vrijdagverkoop blijft gesloten.
- [ ] Het team heeft op locatie een volledige proef gedaan met meerdere scanners, een
      verbindingsstoring, herstel en vergelijking van de totalen met de verkoopregistratie.

## 5. Fase 3 — Uitbreidingen

Elk evenement begint met hetzelfde lege formulier. De organisator voert het programma,
de prijzen en de verkoopperiode in. Voor het lustrum blijven ledenverkoop en combitickets uit.
Er is geen aparte knop of clubspecifiek sjabloon.

| Uitbreiding | Acceptatiecriterium |
| --- | --- |
| Apple Wallet en Google Wallet | Een ontvanger voegt een ticket zonder Rondo-account toe. Wallet en pdf delen dezelfde gebruiksstatus. |
| Combitickets | Eén aankoop reserveert plaats op beide avonden of op geen van beide. De twee avondrechten zijn onafhankelijk te scannen. |
| Kortingscodes | De organisatie begrenst de geldigheid en het aantal keren dat een code kan worden gebruikt. |
| Mijn tickets | Een ingelogde gebruiker ziet alleen de eigen gekoppelde aankopen. Een gast behoudt toegang via de bestellink. |
| Ledenprijzen en besloten evenementen | De club kan voor een specifiek aanbod het lidmaatschap controleren. De publieke lustrumverkoop blijft toegankelijk voor gasten. |

### 5.1 Inrichting en controle

- **Wallet.** De losse kaart toont de beschikbare Wallet-opties op basis van de bestaande
  clubinstellingen voor passen. De scanner controleert dezelfde code voor Wallet, web en pdf.
  Een gebruikte of ingetrokken kaart kan nog op de telefoon staan. De scanner weigert die
  kaart. Test vóór ingebruikname op een iPhone en Android-toestel met de eigen clubconfiguratie.
- **Combiticket.** Bij precies twee avonden stelt de organisator per avond een prijsdeel in.
  De som is de combiprijs. Een combi telt op elke avond mee voor de bestellimiet, capaciteit
  en het aantal bij te bestellen kluisjes. Bij afgelasting geldt het werkelijk betaalde
  prijsdeel van die avond, met de eventuele kluisjes.
- **Kortingscodes.** Eén code per online bestelling geeft 1 tot 99 procent korting op entree,
  ook bij Early Bird, ledenprijzen en combitickets. Kluisjes behouden hun prijs. Rondo rondt
  per kaart af op centen, met een minimum van één cent. Stel per code een begin- en eindtijd
  en een maximumaantal bestellingen in. De eindminuut telt mee. Actieve reserveringen houden
  een gebruik vast tot ze vervallen. Betaalde bestellingen blijven meetellen na terugbetaling.
- **Mijn tickets.** Bij ingelogde online aankoop legt Rondo het kopende account vast.
  Het overzicht toont de eigen betaalde kaarten tot de scanregistratie wordt gearchiveerd.
  Gastbestellingen blijven bereikbaar via de bevestigingsmail. Kassa- en vrijkaarten komen
  niet in het persoonlijke overzicht van de medewerker.
- **Lidmaatschap.** Een gekoppeld actief bonds- of verenigingslid krijgt bij losse kaarten
  automatisch de laagste van de actuele online prijs en de ledenprijs. Bij besloten online
  verkoop controleert Rondo het lidmaatschap zowel bij het openen als bij het bestellen.
  De controle geldt voor de koper. Losse kaarten blijven overdraagbaar.

## 6. Gegevens en rechten

| Onderdeel | Vast te leggen gegevens en relaties |
| --- | --- |
| Evenement | Naam, publieke URL, huisstijl, contactgegevens, publicatiestatus, betaalrekening, betaalmethoden aan de kassa, bestellimiet per avond en reserveringstijd |
| Sessie (avond) | Evenement, datum, locatie, openingstijd, programma en capaciteit |
| Ticketsoort | Sessie, entree of kluisje, gedeelde of eigen voorraad, verkoopkanaal en prijsperiodes |
| Bestelling | Nummer, koper, optionele persoonskoppeling, regels met vastgelegde prijzen in centen, reserveringstermijn en financiële referenties |
| Ticket of voucher | Bestelregel, eigen nummer, code, geldige sessie, controlepunt, status en eventuele eerste inwisseling |

Bestelregels en uitgegeven kaarten blijven herleidbaar tot het oorspronkelijke tarief. Gebruik
voor de bestelpagina en ieder ticket afzonderlijke, niet te raden links. De QR-code bevat geen
contactgegevens. Houd de bestelpagina, ticketpagina en pdf buiten openbare zoekresultaten en
gedeelde caches. Neem persoonlijke links en volledige codes niet op in rapportages of logs.

Kopers en ontvangers gebruiken hun persoonlijke links zonder Rondo-account. De koper heeft
toegang tot de eigen bestelling, de ontvanger uitsluitend tot het gedeelde ticket.

Voor medewerkers gelden drie afzonderlijke evenementenrechten. **Evenementenbeheer** en
**Evenementenkassa** zijn nieuw. **Toegangscontrole** gebruikt het bestaande recht
`toegangscontrole`. Administrators krijgen alle drie de evenementenrechten.

| Recht | Toegang binnen het toegewezen evenement |
| --- | --- |
| Evenementenbeheer | Evenementen aanmaken, prijzen en capaciteit instellen, Mollie-account kiezen, verkoop en bestellingen beheren, vrijkaarten uitgeven, e-mails beheren en vrijwilligers toewijzen |
| Evenementenkassa | Kassaverkoop registreren en beschikbare voorraad bekijken |
| Toegangscontrole | Tickets scannen en kluisvouchers inwisselen bij het toegewezen controlepunt, zonder klantenlijst of financiële gegevens |

Voor financiële handelingen blijven de bestaande Rondo-rechten gelden. Alleen gebruikers met
financiële schrijfbevoegdheid (`financieel`) mogen terugbetalen. Financiële leestoegang
(`financieel_read`) of de drie evenementenrechten alleen geven die bevoegdheid niet.

Controleer rechten ook op de server. Trek tijdelijke rechten van vrijwilligers na afloop in.

### Bewaartermijnen en automatische opschoning

Rondo gebruikt gastgegevens alleen voor de bestelling en de afhandeling ervan. Voor de
termijnen na het evenement telt het einde van de laatste avond, ook voor een koper die
alleen een vrijdagkaart heeft gekocht.

| Gegevens | Bewaartermijn en verwerking |
| --- | --- |
| Verlopen, onbetaalde bestellingen | Verwijder 7 dagen na het verstrijken van de reservering, zodra vaststaat dat er geen betaling is gedaan. |
| Individuele scangegevens van entreekaarten, vrijkaarten en kluisvouchers | Verwijder 30 dagen na het evenement. |
| Contactgegevens van kopers buiten de financiële administratie | Verwijder 90 dagen na het evenement uit de kaartverkoop. Laat bestaande ledenprofielen ongemoeid. |
| Facturen en betalingen | Volg het bewaarbeleid van Financiën. |
| Geanonimiseerde verkoop- en bezoekersstatistieken | Bewaar onbeperkt, zonder herleidbare koppeling aan personen, bestellingen of tickets. |

Rondo schoont deze gegevens automatisch op. Bij een openstaand geschil of een lopende
terugbetaling blijven de daarvoor benodigde gegevens beschikbaar. Na afhandeling verwijdert
Rondo bij de eerstvolgende opschoning de gegevens waarvan de oorspronkelijke termijn al
verstreken is.

**Acceptatiecriteria**

- [ ] Controleer voor en na elke termijn van 7, 30 en 90 dagen dat alleen de bedoelde
      gegevens verdwijnen. De financiële administratie en geanonimiseerde totalen blijven intact.
- [ ] Een lopende terugbetaling houdt alleen de benodigde gegevens vast. Na afronding hervat
      de automatische opschoning zonder dat de bewaartermijn opnieuw begint.
- [ ] Een gastbestelling maakt geen persoonsrecord of inschrijving op een mailinglijst aan.

## 7. Aansluiting op de bestaande Rondo-code

| Bestaand onderdeel | Voorgestelde aanpassing |
| --- | --- |
| [Openbare pagina's](../../includes/class-public-page-chrome.php) en [gastpassen](../../includes/class-public-guest-pass-page.php) | Hergebruik de clubhuisstijl en het patroon voor persoonlijke links buiten de ingelogde app. Geef tickets een eigen route en levenscyclus. |
| [Toernooibetalingen](../../includes/class-tournament-payment-service.php) | Gebruik het patroon van één financiële registratie per bestelling met klantgegevens en een vastgelegde rekening. Ondersteun kopers zonder persoon, team of account. |
| [Mollie-betaallinks](../../includes/class-mollie-payment.php) en [webhook](../../includes/class-mollie-webhook.php) | Gebruik de Payment Links API. Breid de bevestiging uit met ticketuitgifte en herstel. Controleer expliciet het sluiten van links en de status van lopende betalingen bij verlopen reserveringen. |
| [Lettermint](../../includes/class-lettermint-mailer.php) | Voeg een bevestigingsmail met persoonlijke bestellink, bestelnummer, regels en contactadres toe. |
| [Rondo Scanner](rondo-scanner.md), [toegangsroutes](../../includes/class-rest-access-events.php) en [toegangsregistratie](../../includes/class-admission-service.php) | Kaartverkoop levert avonden, controlepunten en de actuele status per ticket of voucher. Rondo Scanner verzorgt de invoer en toont het oordeel. Behoud de bestaande wedstrijdscan. |

Toets vóór de bouw van de verkoopstap hoe Rondo gelijktijdige reserveringen en vrijgave bij
vertraagde betalingen betrouwbaar kan verwerken. Test in fase 1 ook dat bestaande betalingen
voor contributie en toernooien ongewijzigd blijven werken. Herhaal in fase 2 de bestaande
scantests voor leden en gastpassen.

## 8. Open vragen en beslismomenten

Bevestigde keuzes staan ook in de betreffende hoofdstukken. De overige voorstellen zijn
bespreekpunten.

### Vóór inrichting en publicatie van fase 1

| Nr. | Vraag | Voorstel of benodigde informatie |
| --- | --- | --- |
| 1 | Welke praktische gegevens ontbreken nog? | Beide avonden vinden plaats bij AWC. De datums, eindtijden, het adres en het contactadres voor kopers staan nog open. |
| 2 | Wanneer start de verkoop en hoelang geldt de Early Bird-actie? | **Besloten.** Verkoop vanaf 2 januari 2027 om 10.00 uur. Early Bird t/m 31 januari 2027 om 23.59 uur, handmatig te verlengen in Rondo. |
| 3 | Welke aantallen gelden per avond? | **Opzet besloten.** Een harde limiet met aparte reserveringen voor de kassa en voor gasten, sponsoren en vrijwilligers. Beide reserveringen staan standaard op nul. Alle drie de aantallen voor beide avonden staan nog open. |
| 4 | Hoeveel kluisjes zijn er per avond? | **Verkoopregels besloten.** Maximaal één kluisje van € 2,00 per entreekaart voor dezelfde avond, alleen in dezelfde bestelling. Delen mag. De aantallen voor vrijdag en zaterdag staan nog open. |
| 5 | Welke online prijs geldt na de actie en wanneer stopt de voorverkoop? | **Besloten.** € 15,00 op vrijdag en € 17,50 op zaterdag. De online verkoop sluit standaard om 20.00 uur op de betreffende avond, per avond aanpasbaar. |
| 6 | Willen we een weekendticket voor het lustrum? | **Besloten.** Nee. Losse kaarten voor beide avonden kunnen samen worden afgerekend tegen de geldende avondprijzen. |
| 7 | Hoeveel vrijkaarten komen er per avond? | **Uitgifte besloten.** Vanaf fase 2 kan de beheerder vrijkaarten mailen vanuit de gereserveerde capaciteit voor gasten, sponsoren en vrijwilligers. De aantallen voor vrijdag en zaterdag staan nog open. |
| 8 | Mogen bezoekers kaarten vrij doorgeven? | **Besloten.** Ja, alle entreekaarten, vrijkaarten en kluisvouchers zijn vrij overdraagbaar zonder tenaamstelling. Alleen de eerste geldige scan telt. |
| 9 | Hoe regelen we betalingen en transactiekosten? | **Besloten.** AWC draagt de kosten. Het Mollie-account is per evenement instelbaar. Kaartverkoop krijgt een eigen factuurtype en nummerreeks en omzetrapportage per evenement, avond en ticketsoort. De beheerder kiest het account voor het lustrum bij de inrichting. |
| 10 | Welke regels gelden bij annulering, afgelasting of een verkeerd e-mailadres? | **Besloten.** Geen restitutie bij eigen annulering. Bij afgelasting door AWC volledige terugbetaling van de betreffende avond inclusief kluisjes. Bevoegde beheerders kunnen uitzonderingen via Mollie afhandelen. Een beheerder kan het e-mailadres corrigeren en de tickets opnieuw mailen. |
| 11 | Hoeveel kaarten mag één koper bestellen en hoelang houden we voorraad vast? | **Besloten.** Maximaal 10 entreekaarten per avond per bestelling. Vanaf de betaalstap geldt een reservering van 15 minuten met zichtbare aftelklok. Beide limieten zijn per evenement instelbaar. |
| 12a | Welke rechten gelden voor de verkoop? | **Besloten.** Administrators krijgen alle drie de evenementenrechten uit hoofdstuk 6. Terugbetalingen vereisen financiële schrijfbevoegdheid. De club wijst de medewerkers voor klantvragen, financiën en gegevensbeheer nog aan. |
| 12b | Hoelang bewaren we de gegevens? | **Besloten.** Automatische opschoning volgens hoofdstuk 6, met een uitzondering voor lopende geschillen en terugbetalingen. |

### Vóór de praktijktest van fase 2

| Nr. | Vraag | Voorstel of benodigde informatie |
| --- | --- | --- |
| 13 | Hoe betalen bezoekers aan de kassa? | **Opzet besloten.** Pin, contant en iDEAL via QR-code zijn afzonderlijk instelbaar per evenement. Kasoverzicht per avond, betaalmethode en medewerker. De keuze voor het lustrum staat nog open. |
| 14 | Mogen bezoekers tussendoor naar buiten en weer terug? | **Besloten.** Dezelfde kaart geeft nooit een tweede keer toegang. Of AWC herintrede op een andere manier toestaat en daarvoor polsbandjes gebruikt, staat nog open. |
| 15 | Hoe verloopt de sleuteluitgifte? | **Besloten.** Eén geldige scan van de kluisvoucher geeft recht op één sleutel. Rondo registreert de uitgifte en toont de aantallen per avond. Sleutelnummers, borg en teruggave blijven buiten Rondo. |
| 16 | Wie scant waar en wat doen we bij uitval? | **Open.** Bepaal na de [praktijkproef met Rondo Scanner](rondo-scanner.md#7-fasering-en-acceptatie) de apparatuur en bezetting per post, de coördinator en de noodprocedure. |
