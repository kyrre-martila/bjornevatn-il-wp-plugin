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

Kampbilletten (SKU `BIL-MATCH`) viser en kampvelger og lagrer valgt `billettsalg_kamp_id` på ordrelinjene.
Når en ordre med Kampbillett markeres som fullført, opprettes det billetter i CPT-en `billett` per deltaker.

## Mål
Én samlet plugin for klubbens digitale løsninger.

## Adminmeny
Alle funksjoner i pluginen ligger under administrasjonsmenyen **Bjørnevatn IL**.
