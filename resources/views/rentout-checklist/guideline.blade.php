{{-- A hand-over guideline document on screen, where the owner signs at the end.
     Renders the SAME document as the PDF (print.rentout.partials.guideline-document)
     with the signature box turned into a pad. --}}
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $content['title_en'] ?: $document->label() }}</title>
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendors/font-awesome/font-awesome.min.css') }}">
    <script src="{{ asset('assets/js/signature_pdf.js') }}"></script>
    @include('print.rentout.partials.guideline-styles')
    <style>
        body {
            background-color: #f0f2f5;
            padding: 2rem 1rem;
        }

        .gd-toolbar {
            max-width: 980px;
            margin: 0 auto 12px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .gd-toolbar .gd-state {
            font-size: .85rem;
        }

        /* An A4 sheet on the desk, type scaled up for reading. */
        /* Proportioned like the A4 page: side margins are 14mm of 210mm, and the
           header/footer artwork runs edge to edge, exactly as in the PDF. */
        .gd-sheet {
            container-type: inline-size;
            overflow: hidden;
            background: #fff;
            max-width: 980px;
            margin: 0 auto;
            padding: 0 0 28px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, .06);
        }

        .gd-sheet .gd-doc {
            zoom: 1.3;
        }

        @media screen {
            .gd-sheet .gd-page {
                padding: 0 6.6667cqw;
            }

            /* Back out the side margins: 14 / (210 - 2 × 14) of the text width. */
            .gd-sheet .gd-doc .gd-art {
                width: 115.3846%;
                max-width: none;
                margin-left: -7.6923%;
                margin-right: -7.6923%;
            }

            /* The header artwork starts at the top edge; anything else gets the page's top margin. */
            .gd-sheet .gd-doc > :first-child:not(.gd-art) {
                margin-top: 28px;
            }
        }

        .gd-doc .gd-sign .slot img.sign-img {
            max-height: 70px;
        }

        /* Phone: the two languages stack instead of squeezing side by side; the pad
           maps touches 1:1 without zoom. */
        @media screen and (max-width: 767.98px) {
            body {
                padding: .75rem;
            }

            .gd-sheet {
                padding: 0 0 14px;
            }

            .gd-sheet .gd-doc {
                zoom: 1;
                font-size: 13px;
            }

            .gd-doc .gd-ar {
                font-size: 14px;
            }

            .gd-doc .gd-cover,
            .gd-doc .gd-cover tbody,
            .gd-doc .gd-cover tr,
            .gd-doc .gd-clause,
            .gd-doc .gd-clause tbody,
            .gd-doc .gd-clause tr,
            .gd-doc .gd-ack,
            .gd-doc .gd-ack tbody,
            .gd-doc .gd-ack tr,
            .gd-doc .gd-foot,
            .gd-doc .gd-foot tbody,
            .gd-doc .gd-foot tr {
                display: block;
            }

            .gd-doc .gd-en,
            .gd-doc .gd-ar {
                display: block;
                width: 100% !important;
                padding: 0;
            }

            .gd-doc .gd-clause .gd-ar,
            .gd-doc .gd-ack .gd-ar,
            .gd-doc .gd-foot .gd-ar {
                margin-top: 10px;
            }

            .gd-doc .gd-ack td {
                padding: 10px 12px;
            }

            /* Cover: each field shows English then its Arabic twin. */
            .gd-doc .gd-cover td {
                padding: 0 12px !important;
            }

            .gd-doc .gd-cover tr {
                padding: 4px 0;
            }

            .gd-doc .gd-cover tr:first-child {
                padding-top: 12px;
            }

            .gd-doc .gd-cover tr:last-child {
                padding-bottom: 12px;
            }

            /* Signature then date, one under the other. */
            .gd-doc .gd-sign {
                grid-template-columns: 100%;
                grid-template-rows: none;
                grid-auto-flow: row;
            }

            .gd-doc .gd-sign .slot.is-date {
                margin-top: 16px;
            }

            /* Key form: terms and the two signatories stack; the grid keeps its rows. */
            .gd-doc .kf-band .kf-logo {
                display: none;
            }

            .gd-doc .kf-clauses,
            .gd-doc .kf-clauses tbody,
            .gd-doc .kf-clauses tr,
            .gd-doc .kf-clauses td,
            .gd-doc .kf-sign,
            .gd-doc .kf-sign tbody,
            .gd-doc .kf-sign tr,
            .gd-doc .kf-sign td {
                display: block;
                width: 100% !important;
            }

            .gd-doc .kf-clauses td.en {
                border-bottom: 0;
                padding-bottom: 2px;
            }

            .gd-doc .kf-sign td + td {
                border-top: 0 !important;
            }

            .gd-doc .kf-grid .l {
                font-size: 11px;
            }

            /* Key cards: one card per row, its four fields stacked. */
            .gd-doc .kf-items thead {
                display: none;
            }

            .gd-doc .kf-items,
            .gd-doc .kf-items tbody,
            .gd-doc .kf-items tr,
            .gd-doc .kf-items td {
                display: block;
                width: 100% !important;
                font-size: 12px;
            }

            .gd-doc .kf-items tr {
                position: relative;
                padding: 6px 0;
                border-bottom: 1px solid var(--kf-line);
            }

            .gd-doc .kf-items td {
                border: 0;
                text-align: left;
            }

            .gd-doc .kf-items td.kf-i-ar {
                text-align: right;
            }

            .gd-doc .kf-items td.kf-i-qty input {
                max-width: 90px;
            }

            .gd-doc .kf-items td.kf-i-x {
                position: absolute;
                top: 6px;
                right: 6px;
                width: auto !important;
            }

            .gd-doc .kf-items td.kf-i-en {
                padding-right: 34px;
            }
        }

        @media print {
            body {
                background: #fff;
                padding: 0;
            }

            .gd-sheet {
                box-shadow: none;
                border-radius: 0;
                max-width: 100%;
                padding: 0;
            }

            .gd-sheet .gd-doc {
                zoom: 1;
            }

            .no-print {
                display: none !important;
            }
        }
    </style>
</head>

<body>
    <div class="gd-toolbar no-print">
        <div class="gd-state">
            @if ($signature)
                <span class="badge bg-success"><i class="fa fa-check me-1"></i>Signed {{ $signature->signed_at->format('d M Y') }}</span>
            @else
                <span class="badge bg-warning text-dark"><i class="fa fa-pencil me-1"></i>Awaiting owner signature</span>
            @endif
            <span class="text-muted ms-2">{{ $rentOut->agreement_no }}</span>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="fa fa-print me-1"></i> Print</button>
            <a class="btn btn-primary btn-sm" href="{{ route('print::rentout::guideline', [$rentOut->id, $document->value]) }}" target="_blank">
                <i class="fa fa-download me-1"></i> Download PDF
            </a>
        </div>
    </div>

    <div class="gd-sheet">
        <div class="gd-page">
            @include('print.rentout.partials.guideline-document', ['interactive' => true, 'hasPageHeader' => false])
        </div>
    </div>
</body>

</html>
