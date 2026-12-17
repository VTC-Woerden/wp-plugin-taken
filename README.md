# VTC Taken

WordPress plugin voor VTC Woerden om taken van teams te beheren en te tonen: algemene taken, bardiensten, en tellen/fluiten bij thuiswedstrijden. Vervangt de oude [wedstrijd planner](https://github.com/VTC-Woerden/wp-plugin-wedstrijd-planner).

## Wat zit erin

- **Taken > Alle taken / Nieuwe taak**: taken per team (Algemeen, Bardienst), met datum, tijd en optionele eindtijd. Filteren op team en type, en exporteren naar Excel.
- **Taken > Wedstrijden**: thuiswedstrijden uit Nevobo ophalen en per wedstrijd een team kiezen voor tellen en fluiten. Met een takenoverzicht per team, een teller per dag, de uitwedstrijden van die dag, en controles (rood als een team zelf speelt, oranje als een team die dag niet of uit speelt).
- **Taken > Weekbericht**: per week welke teams taken hebben en wie het weekbericht krijgt (of waarom niet), met een voorbeeld van de e-mail, een testknop en een knop om de week met de hand in de wachtrij te zetten. Zie hieronder.
- **Taken > Wijzigingen**: de wijzigingen in taken die nog verstuurd moeten worden, per team, met voorbeeld, testknop en *Niet versturen*, en wat de laatste 30 dagen is verstuurd. Zie hieronder.
- **Taken > Nevobo-updates**: elke update van de wedstrijden uit Nevobo (elke dag om 05:45, of met de knop) en wat die veranderde.
- **Taken > Instellingen**: weekbericht automatisch versturen (aan/uit), Nevobo elke dag bijwerken (aan/uit), per halfjaar of wijzigingen gemeld worden, verborgen poules, tweede scheidsrechter, alleen tellers, de minimale tijd tussen eigen wedstrijd en taak, teams koppelen aan Nevobo, en gegevens overnemen uit de oude wedstrijd planner.
- **Rol "Takenbeheerder"**: kan alleen het Taken menu gebruiken.

## Op de website

- Shortcode `[vtc_taken]`: de taken van een team als tabel, met een printknop.
  - Met `?team=heren-1` in de URL (zoals de teampagina `/teams/?team=heren-1`): de taken van dat team.
  - Op een pagina van het `teams` post type: de taken van dat team. Elders: alle teams.
  - `team="heren-1"`, `toon_verleden="ja"`, `print="nee"`
  - Het `teams` post type heeft geen editor, zet daarom in de template van een teampagina: `<?php echo do_shortcode('[vtc_taken]'); ?>`
- Schermen voor in de zaal (zonder thema):
  - `/?vtc_scherm=wedstrijddag&datum=2026-11-21`
  - `/?vtc_scherm=weekschema&weeknummer=47&jaar=2026&columns=2` (met bardiensten)
  - Na het uitschakelen van de oude wedstrijd planner werken ook `/wedstrijddag/` en `/weekschema/` weer.

## Weekbericht

Elke maandag om 08:00 krijgt ieder team met taken die week één e-mail met al zijn taken. Het versturen doet de plugin [VTC Communicatie](https://github.com/VTC-Woerden/wp-plugin-communicatie): het bericht gaat naar de groep die daar aan het team gekoppeld is. Het ontwerp staat in [PLAN-weekbericht.md](PLAN-weekbericht.md).

- Maak in Communicatie > Templates een template met de sleutel `weektaken`. Te gebruiken: `{{inhoud}}` (de takenlijst), `{{week}}`, `{{periode}}`, `{{aantal}}`, `{{link}}` (de teampagina), en van Communicatie zelf `{{naam}}`, `{{team}}` en `{{groep}}`.
- Koppel in Communicatie > Groepen elk team aan een groep (bij jeugdteams: de coaches).
- Zet daarna bij Taken > Instellingen **Weekbericht automatisch versturen** aan. Elke maandag om 06:00 wordt de week dan in de wachtrij gezet, tenzij die week al eerder verstuurd is.
- Teams zonder gekoppelde groep of zonder leden worden overgeslagen; dat staat op de Weekbericht pagina.

## Wijzigingsmails

Verandert er iets aan een taak in een halfjaar dat **klaar** is, dan krijgt het team de volgende ochtend om 08:00 één e-mail met al zijn wijzigingen sinds de vorige. Dat geldt voor wijzigingen met de hand, bij het toewijzen van tellen/fluiten, en door de Nevobo update. Het ontwerp staat in [PLAN-wijzigingen.md](PLAN-wijzigingen.md).

- Maak in Communicatie > Templates een template met de sleutel `takenwijziging`. Te gebruiken: `{{inhoud}}` (de lijst met wijzigingen), `{{aantal}}`, `{{link}}` (de teampagina), en van Communicatie zelf `{{naam}}`, `{{team}}` en `{{groep}}`.
- Vink bij Taken > Instellingen een halfjaar pas aan als **klaar** als de eerste versie van de planning af is. Wijzigingen van daarvoor worden niet gemeld.
- Elke ochtend om 06:00 gaan de wijzigingen per team in de wachtrij. Wijzigingen die tegen elkaar wegvallen (toegevoegd en weer verwijderd) worden niet gemeld. Op maandag blijft weg wat het weekbericht van die ochtend al laat zien.

## Elke ochtend

| tijd | wat |
|---|---|
| 05:45 | Nevobo update (wedstrijden ophalen) |
| 06:00 | op maandag het weekbericht, daarna elke dag de wijzigingsmails, in de wachtrij van Communicatie |
| 08:00 | Communicatie verstuurt de e-mails |

Op productie moet de cronjob van TransIP draaien, anders lopen deze taken alleen als iemand de site bezoekt. Hoe je die instelt: [Productie: cron instellen](https://github.com/VTC-Woerden/wp-plugin-communicatie#productie-cron-instellen) in de README van Communicatie.

## Vereisten

- Het `teams` post type (komt uit het thema van de website).
- Voor het weekbericht: de plugin VTC Communicatie.
- Nevobo exports van sporthal `WOEPO` en vereniging `CKL9X7N` (zie `plugin.php`).

## Database

Eigen tabellen `wp_vtc_tasks`, `wp_vtc_matches`, `wp_vtc_taken_imports` en `wp_vtc_taken_import_changes` (het logboek van de Nevobo updates) en `wp_vtc_taken_changes` (de wijzigingen voor de wijzigingsmails). Ze worden bij het activeren aangemaakt en bij een update automatisch bijgewerkt (`VTC_TAKEN_DB_VERSION` in `plugin.php`).

## Deploy

`.github/workflows/deploy.yaml` zet de plugin via SFTP op de server (handmatig starten). Nodig in de repository secrets: `SFTP_HOST`, `SFTP_PORT`, `SFTP_USER`, `SFTP_PASSWORD`, `SFTP_REMOTE_DIR`.

`lib/` bevat SimpleXLSX en SimpleXLSXGen (MIT) voor het lezen en schrijven van Excel bestanden.
