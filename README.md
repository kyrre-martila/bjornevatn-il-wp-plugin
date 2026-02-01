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

Kampbilletten (SKU `BIL-MATCH`) viser en kampvelger, krever navn per billett basert på antall, og lagrer valgt `billettsalg_kamp_id` samt deltakerlisten på ordrelinjene under meta-feltet `Navn på eier`.
Når en ordre med Kampbillett markeres som fullført, opprettes det billetter i CPT-en `billett` per deltaker.

## Mål
Én samlet plugin for klubbens digitale løsninger.

## Adminmeny
Alle funksjoner i pluginen ligger under administrasjonsmenyen **Bjørnevatn IL**.
