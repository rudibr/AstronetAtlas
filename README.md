# Astronet Atlas

En phpBB 3.3-extension til [Astronet.dk](https://www.astronet.dk). Den platesolver medlemmernes egne
deepsky-billeder via [nova.astrometry.net](https://nova.astrometry.net) og samler dem på ét fælles himmelkort.

![Objektsiden for M 42 med medlemmets billede lagt på himlen](docs/objektside.png)
*Objektsiden for M 42 i et testforum. Medlemmets billede er lagt på himlen ud fra sin WCS.*

## Funktioner

- **Himmelkort** (`/app.php/atlas`) bygget på [Aladin Lite](https://aladin.cds.unistra.fr/AladinLite/).
  Det åbner med himlen lige over Danmark og viser en ramme for hvert billede, klikbare billeder og objektnavne.
- **"Læg billedet på himlen":** Medlemmets billede projiceres præcis ind på sin plads, drejet efter sin WCS.
- **Objektsider** (`/app.php/atlas/objekt/m42`) med galleri, objektnavne, der kan slås til og fra,
  position og højde over Danmark i aften.
- **Klik på en billedramme** på kortet: En popup viser billedet, fotograf, dato, felt og links. Hvis flere billeder overlapper, vises de som en liste.
- **Søg objekt:** Skriv fx `M42`, `NGC 7000` eller `IC 1396`, og kortet zoomer ind på objektet. Er der endnu ingen billeder af det, slås navnet op hos CDS, så kortet stadig viser, hvor det er.
- **Fotograf-filter:** Skriv et eller flere navne adskilt af komma (`Rudi, Anders`), og kortet, heatmappen og listerne viser kun deres billeder. Et delvist navn er nok, og filteret kommer med i adressen, så visningen kan deles.
- **Stjernebilleder og grænser:** Linjer og navne for alle 88 stjernebilleder, og de officielle IAU-grænser, som to lag, der slås til og fra med knapperne **Stjernebilleder** og **Grænser** på både himmelkortet og heatmappen. Navnene kan vises på dansk (fra lex.dk) eller engelsk (de officielle IAU-navne). Ved hele himlen vises kun de store stjernebilleders navne.
- **Heat-lag på himmelkortet:** Hvert billedes felt fyldes halvgennemsigtigt rødt, så steder med mange billeder bliver rødere. Slås til og fra med knappen **Heat-lag**, og browseren husker valget.
- **Fuld skærm:** Knappen **Fuld skærm** viser kortet over hele skærmen med knapper, søgning og fotograf-filter i en bjælke nederst. Esc eller knappen igen lukker.
- **Mobil:** Knapperne vises som ikoner, popuppen glider op fra bunden af kortet, og heatmappen tegnes i telefonens opløsning og kan zoomes med to fingre.
- **Nulstil kort:** Knappen bringer kortet tilbage til startvisningen og fjerner billeder, der er lagt på himlen.
- **Heatmap** (`/app.php/atlas/heatmap`): Hele himlen som ét fladt kort, hvor hvert felt er malet i gennemsigtig rød ligesom heat-laget: ét billede giver en svag rød, og jo flere der overlapper, jo rødere. Kan zoomes (musehjul eller knapper) og flyttes (træk). Knapperne **Stjerner** og **Mælkevejen** viser stjernerne (til størrelsesklasse 6, farvet efter temperatur) og Mælkevejen svagt i baggrunden. Klik et sted for at åbne det på himmelkortet.
- **"Oppe i aften"** og **"Mest fotograferet"** i sidekolonnen.
- **Om & credits** (`/app.php/atlas/om`) med version, copyright og tak til de tjenester, der bruges.
- **Fotografen bestemmer:** Hvert medlem kan selv skjule sine billeder i atlasset.
- **Ingen cronjobs på serveren:** Arbejdet køres af phpBB's indbyggede cron.
- **Dansk og engelsk.**


### Nyt i 0.3.3
- Himmelkortet starter i sfærisk visning (SIN), og nord bliver altid opad, når man trækker i himlen.
- Heat-laget er tændt og billedrammerne slukket som standard. Ny knap **Rammer** tænder dem (valget huskes). Klik på himlen viser billederne, uanset om rammerne er tændt.
- **Nulstil kort** (og heatmappens nulstil) sætter også indstillingerne tilbage til standard og rydder søgning og fotograffilter.
- Mørke info-kort: popup'en på kortet og billedkortene på objektsiderne.

## Krav

| | |
|---|---|
| phpBB | 3.3.x |
| Database | MySQL eller MariaDB |
| PHP | 7.1.3 eller nyere, med cURL (det har næsten alle webhoteller) |
| Konto | En gratis konto på [nova.astrometry.net](https://nova.astrometry.net) til API-nøglen |

Webhotellet skal kunne lave udgående HTTPS-forbindelser til nova.astrometry.net.

## Installation

### 1. Hent koden

**Som zip:** Klik **Code › Download ZIP** her på GitHub, og pak filen ud. Du får en mappe,
der hedder `AstronetAtlas-main`.

**Med git** (hvis du har shell-adgang):
```bash
cd /sti/til/forum/ext
mkdir -p astronet
git clone https://github.com/rudibr/AstronetAtlas.git astronet/atlas
```

### 2. Læg filerne på plads

phpBB finder kun extensionen, hvis den ligger i præcis denne mappe, med små bogstaver:

```
forum/
└── ext/
    └── astronet/
        └── atlas/
            ├── composer.json
            ├── ext.php
            ├── acp/
            ├── config/
            └── ...
```

Har du hentet zip-filen, gør du sådan:
1. Opret mappen `ext/astronet/` på serveren, f.eks. med FileZilla.
2. Upload **indholdet** af `AstronetAtlas-main` til `ext/astronet/atlas/`.
3. Tjek, at filen ligger som `ext/astronet/atlas/composer.json`.

> ⚠️ Den hyppigste fejl er at uploade selve mappen `AstronetAtlas-main`, så stien bliver
> `ext/astronet/atlas/AstronetAtlas-main/composer.json` eller `ext/AstronetAtlas-main/...`.
> Så dukker extensionen ikke op i ACP.

### 3. Aktivér i ACP

1. Log ind i **administrationskontrolpanelet (ACP)**.
2. Gå til **Tilpas › Administrer udvidelser**.
3. Find **Astronet Atlas** under *Deaktiverede udvidelser*, og klik **Aktivér**.

Det opretter to databasetabeller (`phpbb_astronet_atlas_images` og `phpbb_astronet_atlas_objects`)
og indstillingssiden.

### 4. Hent en API-nøgle hos nova

1. Gå til [nova.astrometry.net](https://nova.astrometry.net), og opret en gratis konto.
   Den kan godt være en fælles Astronet-konto.
2. Når du er logget ind, finder du nøglen under menupunktet **API**. Kopiér den.

### 5. Indstil Astronet Atlas

Gå til **ACP › Udvidelser › Astronet Atlas › Indstillinger**:

| Indstilling | Hvad du skal gøre |
|---|---|
| **Solver-server** | `https://nova.astrometry.net` (standard), eller adressen på jeres egen server (se nedenfor) |
| **API-nøgle** | Indsæt nøglen. Feltet viser "Nøgle gemt", når den er gemt. Lad det stå tomt for at beholde den gemte nøgle. |
| **Forum-id for Deepsky** | `80` (Astrofoto › Billeder › Deepsky) |
| **Interval mellem kørsler** | `300` sekunder er fint |
| **Observationssted** | Står til midt i Danmark (56,0° N / 10,5° Ø) og bruges til "Oppe i aften" |
| **Hent også linkede billeder ([img])** | **Ja**, hvis billeder linket fra fx Dropbox også skal med |
| **Aktivér platesolving** | Sæt til **Ja** |

Tryk **Indsend**.

### 6. Start første kørsel

Tryk **Kør nu** nederst på samme side. Loggen viser, hvad der skete, f.eks.:

```
#1234: sendt til nova (submission 9876543)
#1233: sendt til nova (submission 9876544)
```

Vent et par minutter, og tryk **Kør nu** igen. Nu burde du se:

```
#1234: solvet (RA 83.82, Dec -5.39), 3 objekter, hovedobjekt M 42
```

Herefter kører det hele af sig selv. Linket **Astronet Atlas** dukker op i menulinjen for alle,
der må læse Deepsky-forummet.

### 7. Tjek, at phpBB's cron er slået til

Under **ACP › Generelt › Serverindstillinger** skal *Kør periodiske opgaver fra systemets cron*
stå til **Nej**, hvilket er standard. Så kører phpBB sine baggrundsopgaver, når der er besøgende.

## Egen astrometry.net-server

I stedet for nova.astrometry.net kan extensionen bruge jeres egen astrometry.net-server, f.eks. en VPS.
Fordelene er, at der ikke er nogen kø, at I ikke er afhængige af nova's oppetid, og at billederne aldrig
forlader jeres egen server.

Har serveren kun `solve-field` (kommandolinjen), skal den have det lille **solver-API** fra mappen
[`solver/`](solver/README.md). Det svarer på de samme forespørgsler som nova, kører `solve-field` og finder
objekterne i feltet ud fra OpenNGC-kataloget. Installationen er ét script, og den tager cirka 5 minutter:

```bash
scp solver/atlas_solver_api.py solver/atlas-solver.service solver/install-solver.sh root@SERVER:/root/
ssh root@SERVER "cd /root && bash install-solver.sh"
```

Scriptet udskriver til sidst den **solver-server** og den **API-nøgle**, der skal ind i ACP.
Se [solver/README.md](solver/README.md) for detaljer, firewall, HTTPS og fejlsøgning.

Kører serveren i stedet astrometry.net's fulde web-tjeneste (samme software som nova), skal du bare skrive
dens adresse og API-nøgle i ACP.

## Sådan virker det

**Hvilke billeder kommer med:**
- Billeder, der er uploadet som vedhæftede filer i forum 80 (JPG/PNG mellem 30 KB og 15 MB).
- Billeder, der er linket med `[img]` (fx fra Dropbox), hvis indstillingen er slået til. Dropbox- og Google
  Drive-delingslinks omskrives automatisk til direkte links. Extensionen gemmer en miniature og en kopi på
  højst 1600 pixels i `store/astronet_atlas/`, så billedet stadig vises, hvis linket senere dør.
- Kun fra **den bruger, der startede tråden**. Andres genbehandlinger i svarene kommer ikke med.
- Kun synlige indlæg og tråde.

**Rækkefølge og tempo:**
- De **nyeste billeder først**, derefter baglæns gennem arkivet. Nye indlæg kommer altid forrest i køen.
- Hver kørsel sender op til 2 nye billeder og tjekker op til 5, der venter på svar.
  Med 5 minutters interval giver det cirka 24 billeder i timen, så længe der er besøgende.

**Status i ACP:**

| Status | Betydning |
|---|---|
| Venter på at blive sendt | Fundet i forummet, ikke sendt endnu |
| Sendt, venter på svar fra nova | Ligger i nova's kø |
| Solvet | På kortet |
| Kunne ikke solves | nova fandt ingen løsning (f.eks. starless, meget tæt udsnit). Prøves ikke igen |
| Tekniske fejl | Netværksfejl eller manglende fil. Prøves igen op til 3 gange |
| Skjult af fotografen | Solvet, men skjult på fotografens ønske |

## Sikkerhed ved linkede billeder

Indlæg er brugerindhold, så forummet henter kun billeder fra **offentlige adresser på port 80/443**.
Hver adresse og hver omdirigering slås op og tjekkes, så et link ikke kan få serveren til at hente fra
interne netværk. Kun JPG og PNG på højst 15 MB og 40 megapixel accepteres.

## Privatliv

Billederne uploades til nova.astrometry.net som **private**: de er ikke offentligt synlige, og
kommerciel brug er ikke tilladt. Nogle oplysninger om et solve, f.eks. jobloggen, kan dog ses af alle, der
kender job-id'et. Fortæl gerne medlemmerne om atlasset, før det slås til.

Hver fotograf kan skjule sine billeder via **"Skjul mit billede i atlasset"** på objektsiden.
Administratorer kan skjule alle billeder.

## Fejlsøgning

| Problem | Løsning |
|---|---|
| Astronet Atlas står ikke under *Administrer udvidelser* | Forkert mappe. Filen skal ligge som `ext/astronet/atlas/composer.json` (se trin 2). |
| Knappen **Aktivér** mangler | Forummet kører ikke på MySQL/MariaDB, eller PHP mangler cURL. |
| `Login fejlede: ... Connection timeout` med egen server | Tjek, at `atlas-solver` kører, og at porten (8080) er åben i både `ufw` og Hostingers firewall. |
| `Login fejlede: ... Connection timeout` | Serveren kan ikke nå nova. Åbn nova.astrometry.net i din egen browser: svarer den ikke, er nova nede (det sker), så vent. Svarer den, blokerer webhotellets firewall måske forbindelsen. |
| `Login fejlede: ...` med en anden besked end timeout | Typisk en forkert API-nøgle. Kopiér den igen fra nova, og indsæt den på ny. |
| Ingen billeder bliver fundet | Tjek forum-id, og at billederne er vedhæftet af trådstarteren. |
| Linket mangler i menulinjen | Brugeren har ikke læseadgang til Deepsky-forummet. |
| Kortet er gråt/sort | Baggrunden (DSS2) hentes fra CDS i Strasbourg. Prøv at genindlæse siden. |

Når login fejler, stopper kørslen med det samme, før den rører billederne. Der bliver altså ikke brugt
nogen forsøg, og ingen billeder bliver markeret som fejlet.

## Opdatering

1. Deaktivér extensionen under **Tilpas › Administrer udvidelser**. Vælg **ikke** *Slet data*.
2. Overskriv filerne i `ext/astronet/atlas/` med den nye version.
3. Aktivér igen. Eventuelle nye indstillinger bliver tilføjet automatisk, og jeres data bliver liggende.
4. Tøm cachen under **ACP › Generelt › Kør nu (Ryd cache)**, så den nye ACP-side bliver vist.

## Afinstallation

- **Deaktivér** stopper alt, men data bliver liggende.
- **Slet data** fjerner også tabellerne og indstillingerne. Billederne i forummet bliver ikke rørt.

## Kendte begrænsninger

- Udstyr (teleskop/kamera) bliver ikke læst ud af indlæggene endnu.
- `[img]`-links, der tilføjes ved at redigere et gammelt indlæg, bliver ikke fundet. Indlæg gennemsøges
  én gang, når de er nye.
- Links til websider (AstroBin, Flickr, Google Fotos-album) er ikke direkte billeder og kan ikke hentes.
- Objekter er dem, nova genkender (Messier, NGC, IC m.fl.).
- Kun MySQL/MariaDB.

## Tak til

- [Astrometry.net](https://astrometry.net) for platesolving
- [Aladin Lite](https://aladin.cds.unistra.fr/AladinLite/) fra CDS, Strasbourg, for himmelkortet
- [d3-celestial](https://github.com/ofrohn/d3-celestial) af Olaf Frohn (BSD-licens) for stjernebilledernes linjer og grænser, stjernerne samt Mælkevejens omrids, og
  [lex.dk](https://lex.dk/stjernebilleder) for de danske navne
- DSS2 for baggrundsbilledet

## Ophavsret og licens

© 2026 Rudi Bjørn Rasmussen.

Udgivet under [GNU General Public License v2](LICENSE), samme licens som phpBB. Ophavsretten til billederne
tilhører fotograferne.

---

## English summary

**Astronet Atlas** is a phpBB 3.3 extension that plate-solves members' own deep-sky images through
nova.astrometry.net and places them on a shared, interactive sky map (Aladin Lite), with per-object
pages, a "visible tonight" list, and owner-controlled hiding. It uses phpBB's built-in cron, so no
server cron jobs are needed. Danish and English language files are included.

**Own solver:** instead of nova.astrometry.net you can point the **Solver server** setting at your own
installation of the astrometry.net web service (same API).

**Install:** place the files so that `ext/astronet/atlas/composer.json` exists, enable
*Astronet Atlas* under **ACP › Customise › Manage extensions**, then open **ACP › Extensions ›
Astronet Atlas**, enter your nova.astrometry.net API key, check the forum id, enable plate solving
and press **Run now**. Requires phpBB 3.3, MySQL/MariaDB and PHP with cURL.
