# Bjørnevatn IL – WP Plugin

Felles WordPress-plugin for Bjørnevatn Idrettslag.

## Innhold (under utvikling)
- Sesongkort
- Kampbilletter
- PDF + QR-kode
- Kampimport-integrasjon
- WooCommerce-integrasjon
- Privat billettregister (CPT) for genererte billetter

## Installation
Når WooCommerce er aktivt vil pluginen auto-opprette produktene med SKU-ene `BIL-SEASON` og `BIL-MATCH` om de mangler, og lagrer ID-ene som plugin-opsjoner.

Sesongkortet (SKU `BIL-SEASON`) viser en sesongvelger, krever navn per billett basert på antall, og lagrer valgt sesongår samt deltakerlisten på ordrelinjene under meta-feltet `Navn på eier`.
Når en ordre med Sesongkort markeres som fullført, opprettes det billetter i CPT-en `billett` per deltaker. Dersom ordren går bort fra status fullført eller slettes, slettes tilhørende billetter.

Kampbilletten (SKU `BIL-MATCH`) viser en kampvelger, krever navn per billett basert på antall, og lagrer valgt `billettsalg_kamp_id` samt deltakerlisten på ordrelinjene under meta-feltet `Navn på eier`.
Når en ordre med Kampbillett markeres som fullført, opprettes det billetter i CPT-en `billett` per deltaker.

## Mål
Én samlet plugin for klubbens digitale løsninger.

## Adminmeny
Alle funksjoner i pluginen ligger under administrasjonsmenyen **Bjørnevatn IL**.

### Bjørnevatn IL
- **Dashboard** (status og hurtiglenker)
- **Innstillinger** (sesong, forhåndssalg og klubbinfo)

## PDF-billetter
PDF kan genereres manuelt på billett-innlegget i admin via knappene **Generer PDF** eller **Regenerer PDF**. Når PDF er tilgjengelig kan du åpne den direkte med **Åpne billett (PDF)**. Krever DomPDF som ligger i `/lib` (allerede inkludert i repo). 
