{{-- Styles of a hand-over guideline document (Building Rules, Owner Guidelines),
     shared by the PDF (print.rentout.guideline) and the sign page
     (rentout-checklist.guideline). Scoped under .gd-doc so the sign page's
     Bootstrap chrome is left alone.

     Arabic is set in the bundled Noto Naskh Arabic — Browsershot blocks every
     external request, so the font travels as a data URI. --}}
@php
    $gdNaskh = fn (string $weight): string => 'data:font/ttf;base64,' . base64_encode(file_get_contents(public_path("assets/fonts/print/NotoNaskhArabic-{$weight}.ttf")));
@endphp
<style>
    @font-face {
        font-family: "GD Naskh";
        font-weight: 400;
        src: url("{{ $gdNaskh('Regular') }}") format("truetype");
    }

    @font-face {
        font-family: "GD Naskh";
        font-weight: 700;
        src: url("{{ $gdNaskh('Bold') }}") format("truetype");
    }

    .gd-doc {
        --gd-gold: #a08a52;
        --gd-gold-dark: #8a7442;
        --gd-band: #f3f0e8;
        --gd-ink: #2b2b2b;
        font-family: "Helvetica Neue", Helvetica, Arial, "DejaVu Sans", sans-serif;
        font-size: 9.6px;
        line-height: 1.55;
        color: var(--gd-ink);
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .gd-doc *,
    .gd-doc *::before,
    .gd-doc *::after {
        box-sizing: border-box;
    }

    .gd-doc table {
        width: 100%;
        border-collapse: collapse;
    }

    .gd-doc td {
        vertical-align: top;
    }

    .gd-doc .gd-en {
        width: 50%;
        padding-right: 14px;
        text-align: justify;
    }

    .gd-doc .gd-ar {
        width: 50%;
        padding-left: 14px;
        direction: rtl;
        text-align: justify;
        font-family: "GD Naskh", "Noto Naskh Arabic", "Geeza Pro", serif;
        font-size: 10.4px;
        line-height: 1.75;
    }

    .gd-doc .gd-art {
        display: block;
        width: 100%;
        height: auto;
    }

    /* Title block, only when no header artwork is uploaded. */
    .gd-doc .gd-title td {
        vertical-align: middle;
        padding-bottom: 10px;
        border-bottom: 1px solid var(--gd-gold);
    }

    .gd-doc .gd-title .t-ar {
        display: inline-block;
        background: var(--gd-gold);
        color: #fff;
        border-radius: 0 6px 6px 0;
        padding: 3px 14px;
        font-family: "GD Naskh", "Noto Naskh Arabic", serif;
        font-size: 19px;
        font-weight: 700;
        direction: rtl;
    }

    .gd-doc .gd-title .t-en {
        margin-top: 4px;
        font-size: 18px;
        font-weight: 800;
        letter-spacing: .3px;
        text-transform: uppercase;
        color: #141414;
    }

    .gd-doc .gd-title .logo {
        width: 110px;
        text-align: right;
    }

    .gd-doc .gd-title .logo img {
        max-width: 100px;
        max-height: 70px;
    }

    /* Cover: the copy's subtitle and the owner details, both languages. */
    .gd-doc .gd-cover {
        margin: 4px 0 18px;
        border: 1px solid var(--gd-gold);
    }

    .gd-doc .gd-cover td {
        padding: 0 16px;
        vertical-align: bottom;
    }

    .gd-doc .gd-cover tr:first-child td {
        padding-top: 12px;
    }

    .gd-doc .gd-cover tr:last-child td {
        padding-bottom: 12px;
    }

    .gd-doc .gd-cover .gd-cover-sub td {
        vertical-align: top;
    }

    .gd-doc .gd-cover .gd-ar {
        font-size: 11px;
    }

    .gd-doc .gd-sub {
        font-weight: 700;
        margin-bottom: 4px;
        white-space: pre-line;
    }

    .gd-doc .gd-ar .gd-sub {
        font-size: 12.5px;
    }

    .gd-doc .gd-field {
        display: flex;
        align-items: baseline;
        gap: 6px;
        min-height: 24px;
        padding-top: 6px;
    }

    .gd-doc .gd-field .l {
        flex: none;
        color: #444;
    }

    .gd-doc .gd-ar .gd-field .l {
        font-weight: 700;
        color: var(--gd-ink);
    }

    .gd-doc .gd-field .v {
        flex: 1;
        min-height: 14px;
        border-bottom: 1px solid #6b6b6b;
        font-family: "Helvetica Neue", Helvetica, Arial, "GD Naskh", sans-serif;
        font-weight: 600;
        padding: 0 4px;
    }

    /* Owner details are mostly Latin — same size on both sides of the cover. */
    .gd-doc .gd-ar .gd-field .v {
        font-size: .875em;
    }

    /* Section band */
    .gd-doc .gd-band {
        margin: 6px 0 14px;
        background: var(--gd-band);
    }

    .gd-doc .gd-band td {
        padding: 9px 14px;
        font-size: 12.5px;
        font-weight: 800;
        color: #222;
        vertical-align: middle;
    }

    .gd-doc .gd-band .gd-en {
        border-left: 4px solid var(--gd-gold);
    }

    .gd-doc .gd-band .gd-ar {
        font-size: 15px;
        text-align: right;
    }

    /* Clause */
    .gd-doc .gd-clause {
        margin-bottom: 14px;
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .gd-doc .gd-ct {
        display: flex;
        align-items: center;
        gap: 7px;
        padding-bottom: 4px;
        margin-bottom: 6px;
        border-bottom: 1px solid var(--gd-gold);
        color: var(--gd-gold-dark);
        font-weight: 700;
        font-size: 11.2px;
        line-height: 20px;
        text-align: start;
    }

    .gd-doc .gd-ar .gd-ct {
        font-size: 13px;
    }

    .gd-doc .gd-no {
        flex: none;
        display: inline-block;
        min-width: 20px;
        padding: 1px 4px;
        background: var(--gd-gold);
        color: #fff;
        font-family: Arial, sans-serif;
        font-size: 8.5px;
        font-weight: 700;
        text-align: center;
        line-height: 1.5;
    }

    .gd-doc .gd-body {
        white-space: pre-line;
    }

    /* Acknowledgment, signature, footnote */
    .gd-doc .gd-ack {
        margin-top: 8px;
        border: 1px solid var(--gd-gold);
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .gd-doc .gd-ack td {
        padding: 12px 16px;
        white-space: pre-line;
    }

    .gd-doc .gd-sign {
        margin-top: 16px;
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .gd-doc .gd-sign td {
        vertical-align: bottom;
    }

    .gd-doc .gd-sign .box {
        width: 48%;
    }

    .gd-doc .gd-sign .gap {
        width: 4%;
    }

    .gd-doc .gd-sign .slot {
        min-height: 62px;
        display: flex;
        align-items: flex-end;
    }

    .gd-doc .gd-sign .slot img {
        max-height: 62px;
        max-width: 100%;
    }

    .gd-doc .gd-sign .rule {
        margin-top: 4px;
        padding-top: 4px;
        border-top: 1px solid #555;
        display: flex;
        justify-content: space-between;
        gap: 8px;
        font-size: 9px;
    }

    .gd-doc .gd-sign .rule .ar {
        direction: rtl;
        font-family: "GD Naskh", "Noto Naskh Arabic", serif;
    }

    .gd-doc .gd-sign .who {
        font-weight: 700;
        font-size: 10px;
    }

    .gd-doc .gd-sign .muted {
        color: #777;
    }

    .gd-doc .gd-foot {
        margin-top: 18px;
        border-top: 1px solid var(--gd-gold);
        color: #555;
        font-size: 8.6px;
    }

    .gd-doc .gd-foot td {
        padding-top: 8px;
    }

    .gd-doc .gd-foot .gd-ar {
        font-size: 9.6px;
    }

    /* ---- Key Handover Form (Owner Guidelines) ---- */
    .gd-doc.kf {
        --kf-gold: #7a6a2f;
        --kf-tint: #f6f2e6;
        --kf-line: #d9d1bb;
        font-size: 10px;
    }

    .gd-doc.kf .ar {
        direction: rtl;
        text-align: right;
        font-family: "GD Naskh", "Noto Naskh Arabic", serif;
    }

    .gd-doc .kf-band {
        background: var(--kf-gold);
        color: #fff;
    }

    .gd-doc .kf-band td {
        vertical-align: middle;
        padding: 12px 16px;
    }

    .gd-doc .kf-band .kf-logo {
        width: 92px;
        padding-right: 0;
    }

    .gd-doc .kf-band .kf-logo div {
        width: 76px;
        height: 76px;
        background: #fff;
        border-radius: 4px;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 6px;
    }

    .gd-doc .kf-band .kf-logo img {
        max-width: 100%;
        max-height: 100%;
    }

    .gd-doc .kf-band .big {
        font-weight: 700;
        font-size: 15px;
        letter-spacing: .04em;
        line-height: 1.3;
    }

    .gd-doc .kf-band .small {
        font-size: 9.5px;
        letter-spacing: .12em;
        margin-top: 3px;
        opacity: .9;
    }

    .gd-doc .kf-band .kf-band-ar {
        direction: rtl;
        text-align: right;
        font-family: "GD Naskh", "Noto Naskh Arabic", serif;
    }

    .gd-doc .kf-band .kf-band-ar .small {
        letter-spacing: 0;
        font-size: 10.5px;
    }

    .gd-doc .kf-title {
        margin: 14px 0 12px;
        border-bottom: 2px solid var(--kf-gold);
    }

    .gd-doc .kf-title td {
        padding-bottom: 6px;
        font-size: 19px;
        font-weight: 700;
        color: var(--kf-gold);
        vertical-align: bottom;
    }

    .gd-doc .kf-bar {
        margin-top: 12px;
        background: var(--kf-gold);
        color: #fff;
        break-after: avoid;
        page-break-after: avoid;
    }

    .gd-doc .kf-bar td {
        padding: 5px 10px;
        font-weight: 700;
        font-size: 10.5px;
        vertical-align: middle;
    }

    .gd-doc .kf-grid td {
        padding: 5px 10px;
        border-bottom: 1px solid var(--kf-line);
        vertical-align: middle;
    }

    .gd-doc .kf-grid .l {
        width: 32%;
        color: #555;
    }

    .gd-doc .kf-grid .l.ar {
        width: 28%;
    }

    .gd-doc .kf-grid .v {
        width: 40%;
        font-weight: 700;
        border-left: 1px solid var(--kf-line);
        border-right: 1px solid var(--kf-line);
        background: #fcfbf7;
    }

    .gd-doc .kf-items {
        border: 1px solid var(--kf-line);
    }

    .gd-doc .kf-items th,
    .gd-doc .kf-items td {
        padding: 5px 8px;
        border: 1px solid var(--kf-line);
        vertical-align: middle;
    }

    .gd-doc .kf-items th {
        background: var(--kf-tint);
        font-weight: 700;
        text-align: left;
        line-height: 1.3;
    }

    .gd-doc .kf-items th .ar {
        display: block;
        font-weight: 400;
        font-size: .95em;
        text-align: inherit;
    }

    .gd-doc .kf-items .kf-i-en {
        width: 30%;
    }

    .gd-doc .kf-items .kf-i-qty {
        width: 9%;
        text-align: center;
    }

    .gd-doc .kf-items th.kf-i-qty .ar {
        text-align: center;
    }

    .gd-doc .kf-items .kf-i-ref {
        width: 31%;
    }

    .gd-doc .kf-items .kf-i-ar {
        width: 30%;
        direction: rtl;
        text-align: right;
        font-family: "GD Naskh", "Noto Naskh Arabic", serif;
    }

    .gd-doc .kf-items .kf-i-x {
        width: 32px;
        text-align: center;
    }

    /* Editable on the sign page: the quantity needs room for its digits, not a spinner. */
    .gd-doc .kf-items th.kf-i-qty,
    .gd-doc .kf-items td.kf-i-qty {
        min-width: 64px;
    }

    .gd-doc .kf-items input[type="number"] {
        -moz-appearance: textfield;
        appearance: textfield;
        padding-left: 4px;
        padding-right: 4px;
        min-width: 44px;
    }

    .gd-doc .kf-items input[type="number"]::-webkit-inner-spin-button,
    .gd-doc .kf-items input[type="number"]::-webkit-outer-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }

    .gd-doc .kf-clauses td {
        width: 50%;
        padding: 8px 10px;
        border-bottom: 1px solid var(--kf-line);
    }

    .gd-doc .kf-clauses td.en {
        text-align: justify;
    }

    .gd-doc .kf-clauses tr {
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .gd-doc .kf-clauses .t {
        font-weight: 700;
        margin-bottom: 2px;
    }

    .gd-doc .kf-clauses .b {
        white-space: pre-line;
    }

    .gd-doc .kf-clauses tr.is-hl td {
        background: var(--kf-tint);
    }

    .gd-doc .kf-clauses tr.is-hl .t {
        color: var(--kf-gold);
    }

    .gd-doc .kf-sign {
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .gd-doc .kf-sign > tbody > tr > td,
    .gd-doc .kf-sign > tr > td {
        width: 50%;
        padding: 10px;
        border: 1px solid var(--kf-line);
    }

    .gd-doc .kf-sign .head,
    .gd-doc .kf-sign .row-l {
        display: flex;
        justify-content: space-between;
        gap: 8px;
    }

    .gd-doc .kf-sign .head {
        font-weight: 700;
        font-size: 10.5px;
        color: var(--kf-gold);
        padding-bottom: 6px;
        margin-bottom: 6px;
        border-bottom: 1px solid var(--kf-line);
    }

    .gd-doc .kf-sign .row-l {
        color: #666;
        font-size: 9px;
    }

    .gd-doc .kf-sign .val {
        min-height: 20px;
        font-weight: 700;
        margin-bottom: 8px;
    }

    .gd-doc .kf-sign .sig {
        min-height: 64px;
    }

    .gd-doc .kf-sign .sig img {
        max-height: 60px;
        max-width: 100%;
    }

    .gd-doc .kf-sign .when {
        font-size: 9px;
        color: #555;
        margin-top: 2px;
    }

    .gd-doc .kf-foot {
        margin-top: 18px;
        border-top: 1px solid var(--kf-gold);
        color: #555;
        font-size: 8.6px;
    }

    .gd-doc .kf-foot td {
        padding-top: 6px;
    }

    @media print {
        /* Each named section opens a page, as in the printed booklet. */
        .gd-doc .gd-section.is-break {
            break-before: page;
            page-break-before: always;
        }

        /* The key form prints its terms and signatures on a second page. */
        .gd-doc .kf-terms {
            break-before: page;
            page-break-before: always;
        }

        .gd-doc .kf-terms > .kf-bar:first-child {
            margin-top: 0;
        }
    }
</style>
