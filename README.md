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

### Kampbillett: velg kamp på produktsiden
Kampbilletten viser en påkrevd nedtrekksliste med aktive `billettsalg_kamp`-innlegg. Valget lagres på handlekurvlinjen og som ordrelinjemeta (`billettsalg_kamp_id`, `bil_match_key`, `bil_match_label`) slik at billettgenerering vet hvilken kamp som er kjøpt.

## Mål
Én samlet plugin for klubbens digitale løsninger.

## Adminmeny
Alle funksjoner i pluginen ligger under administrasjonsmenyen **Bjørnevatn IL**.

### Bjørnevatn IL
- **Dashboard** (status og hurtiglenker)
- **Innstillinger** (sesong, forhåndssalg og klubbinfo)

## Billettsalg per kamp (adminflyt)
1. Importer kamper (fotballkamp) via kampimport.
2. Åpne ønsket kamp i admin og bruk metaboxen **Billettsalg**.
3. Klikk **Aktiver billettsalg** for å opprette/oppdatere et stabilt `billettsalg_kamp`-innlegg som lagrer kampdetaljene uavhengig av reimport.

## PDF-billetter
PDF kan genereres manuelt på billett-innlegget i admin via knappene **Generer PDF** eller **Regenerer PDF**. Når PDF er tilgjengelig kan du åpne den direkte med **Åpne billett (PDF)**. Krever DomPDF som ligger i `/lib` (allerede inkludert i repo). 

## QR-koder og scanning
Hver billett kan få en QR-kode basert på `unik_kode`. QR-koden genereres manuelt i billettens adminvisning med knappene **Generer QR** eller **Regenerer QR**, og lagres som vedlegg i `wp_upload_dir()/billetter/qr/` med filnavn `{unik_kode}.png`.

Under administrasjonsmenyen **Bjørnevatn IL** ligger siden **Scan billetter**. Den er mobilvennlig og bruker kameraet til å skanne QR-koder. Skanninger valideres mot billettregisteret og logger antall skanninger samt tidspunkt og bruker for første og siste skann. Ved behov kan en administrator godkjenne allerede skannede billetter via en «Godkjenn likevel»-knapp.

## Technical documentation

- [Technical audit](docs/AUDIT.md): verified implementation, risks, compatibility limits and open owner decisions.
- [Architecture proposal](docs/ARCHITECTURE.md): incremental module/data design and migration alternatives.
- [Development roadmap](docs/ROADMAP.md): prioritized, independently reviewable PRs and production gates.
- [Development instructions](AGENTS.md): repository conventions, security, testing and compatibility rules.

These documents describe the audited baseline and proposed expansion. They do not certify production readiness, HPOS/block checkout compatibility or completed future features.
