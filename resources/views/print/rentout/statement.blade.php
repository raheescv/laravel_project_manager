<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Statement of Account</title>
    <style>
        * { box-sizing: border-box; }

        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 10px;
            color: #1a1a1a;
            margin: 0;
            padding: 0;
            background: #fff;
        }

        .hdr-table { width: 100%; border-collapse: collapse; background: #1e3a5f; padding: 10px 18px; }
        .hdr-table td { padding: 10px 18px; vertical-align: middle; }
        .hdr-table td.logo-td { width: 110px; text-align: right; padding: 6px 18px; }
        .logo-wrap { background: #fff; padding: 4px; text-align: center; display: inline-block; }
        .logo-wrap img { max-width: 90px; max-height: 44px; display: block; }
        .co-name { font-size: 14px; font-weight: 700; color: #fff; margin: 0 0 3px; }
        .co-meta  { font-size: 8.5px; color: #8db4d8; line-height: 1.6; }

        .title-table { width: 100%; border-collapse: collapse; background: #2563a8; }
        .title-table td { padding: 6px 18px; vertical-align: middle; }
        .title-table td.title-right { text-align: right; width: 45%; font-size: 8.5px; color: #b8d4f0; line-height: 1.7; white-space: nowrap; }
        .title-table td.title-right strong { color: #fff; }
        .doc-name { font-size: 11px; font-weight: 700; color: #fff; letter-spacing: 2px; text-transform: uppercase; }

        .info-table { width: 100%; border-collapse: collapse; margin: 10px 0 8px; }
        .info-table td { vertical-align: top; padding: 0; }
        .info-table td.info-pad { padding: 0 18px; }
        .info-table td.info-gap { width: 8px; }

        .box { border: 1px solid #c8d8e8; padding: 8px 10px; background: #f7fbff; }
        .box-heading-row { display: flex; justify-content: space-between; align-items: baseline; }
        .box-heading-row .box-heading { flex: 1; }
        .generated-on {
            font-size: 8px; color: #1e3a5f; font-weight: 700; white-space: nowrap;
            border-bottom: 1px solid #d0e4f4; padding-bottom: 4px; margin-bottom: 6px;
        }
        .generated-on span { font-weight: 400; color: #666; text-transform: uppercase; letter-spacing: .6px; font-size: 7px; }
        .row-category { display: block; font-size: 7.5px; color: #777; margin-top: 1px; }
        .box-heading {
            font-size: 7.5px; font-weight: 700; text-transform: uppercase;
            letter-spacing: 1.2px; color: #2563a8;
            border-bottom: 1px solid #d0e4f4; padding-bottom: 4px; margin-bottom: 6px;
        }

        .vrow-table { width: 100%; border-collapse: collapse; }
        .vrow-table td { padding: 2px 0; font-size: 9px; vertical-align: top; }
        .vrow-table td.vk { color: #666; width: 40%; }
        .vrow-table td.vv { font-weight: 700; color: #1a1a1a; }

        .sum-grid { width: 100%; border-collapse: collapse; }
        .sum-grid td {
            width: 50%; padding: 5px 8px; font-size: 9px;
            border: 1px solid #deeaf4; vertical-align: top; background: #fff;
        }
        .sum-grid tr:first-child td { border-top: none; }
        .sum-grid td:first-child { border-left: none; }
        .sum-grid td:last-child  { border-right: none; }
        .sum-grid .sg-lbl { font-size: 7.8px; color: #666; margin-bottom: 1px; }
        .sum-grid .sg-val { font-size: 10.5px; font-weight: 700; }
        .sg-val.dr { color: #c0392b; }
        .sg-val.cr { color: #1a7a3c; }
        .sg-val.nl { color: #1a1a1a; }
        .sg-closing td { background: #edf4fb !important; border-top: 1.5px solid #b8d0e8 !important; }

        .stmt-wrap { padding: 0 18px 14px; }
        .stmt { width: 100%; border-collapse: collapse; }
        .stmt thead th {
            background: #1e3a5f; color: #fff; font-size: 9px; font-weight: 600;
            padding: 5px 6px; text-align: left; border: 1px solid #2d5480; white-space: nowrap;
        }
        .stmt thead th.r { text-align: right; }
        .stmt tbody td {
            padding: 4px 6px; border: 1px solid #dce8f0;
            font-size: 9px; vertical-align: top; color: #1a1a1a;
        }
        .stmt tbody tr.even td { background: #f4f8fc; }
        .stmt tfoot td {
            padding: 5px 6px; border: 1px solid #c0d4e8;
            font-size: 9.5px; font-weight: 700;
        }
        .stmt tfoot tr.ft1 td { background: #e8f0f8; }
        .stmt tfoot tr.ft2 td { background: #d4e4f4; }

        .r { text-align: right; }
        .c { text-align: center; }
        .dr { color: #c0392b; font-weight: 700; }
        .cr { color: #1a7a3c; font-weight: 700; }
        .muted { color: #bbb; }

    </style>
</head>
@php
    $totalPaid = $payments->sum('credit');
    $totalDebit = $payments->sum('debit');
    $balance = $totalDebit - $totalPaid;
    $isRental = $rentOut->agreement_type?->value === 'rental';
@endphp
<body>
    <table class="hdr-table" cellpadding="0" cellspacing="0">
        <tr>
            <td>
                <div class="co-name">{{ $companyName }}</div>
                <div class="co-meta">
                    @if ($companyAddress){{ $companyAddress }}@endif
                    @if ($companyPhone) &bull; Tel: {{ $companyPhone }}@endif
                    @if ($companyEmail) &bull; {{ $companyEmail }}@endif
                </div>
            </td>
            <td class="logo-td">
                @if ($companyLogo)
                    <div class="logo-wrap"><img src="{{ $companyLogo }}" alt="Logo"></div>
                @endif
            </td>
        </tr>
    </table>

    <table class="title-table" cellpadding="0" cellspacing="0">
        <tr>
            <td><div class="doc-name">Statement of Account</div></td>
            <td class="title-right">
                <strong>{{ $rentOut->customer?->name ?? '-' }}</strong><br>
                Ref: {{ $rentOut->reference_no }}
                @if ($fromDate && $toDate)
                    &bull; Period: {{ systemDate($fromDate) }} &ndash; {{ systemDate($toDate) }}
                @endif
                @if (! empty($includedSections))
                    <br>Includes: {{ implode(', ', $includedSections) }}
                @endif
            </td>
        </tr>
    </table>

    <table class="info-table" cellpadding="0" cellspacing="0">
        <tr>
            <td class="info-pad" style="width:1px; padding-right:4px;"></td>
            <td style="width:52%;">
                <div class="box">
                    <div class="box-heading">Agreement Details</div>
                    <table class="vrow-table" cellpadding="0" cellspacing="0">
                        <tr><td class="vk">Agreement Type</td><td class="vv">{{ $isRental ? 'Rental' : 'Sales' }}</td></tr>
                        <tr><td class="vk">Group</td><td class="vv">{{ $rentOut->group?->name ?: '-' }}</td></tr>
                        <tr><td class="vk">Building</td><td class="vv">{{ $rentOut->building?->name ?: '-' }}</td></tr>
                        <tr><td class="vk">Type</td><td class="vv">{{ $rentOut->type?->name ?: '-' }}</td></tr>
                        <tr><td class="vk">Property/Unit</td><td class="vv">{{ $rentOut->property?->number ?: '-' }}</td></tr>
                        <tr><td class="vk">Frequency</td><td class="vv">{{ $rentOut->payment_frequency ?: '-' }}</td></tr>
                        <tr><td class="vk">Start Date</td><td class="vv">{{ systemDate($rentOut->start_date) }}</td></tr>
                        <tr><td class="vk">End Date</td><td class="vv">{{ systemDate($rentOut->end_date) }}</td></tr>
                        @if ($rentOut->vacate_date)
                            <tr><td class="vk">Vacate Date</td><td class="vv">{{ systemDate($rentOut->vacate_date) }}</td></tr>
                        @endif
                    </table>
                </div>
            </td>
            <td class="info-gap"></td>
            <td style="width:46%;">
                <div class="box">
                    <div class="box-heading-row">
                        <div class="box-heading">Balance Summary</div>
                        <div class="generated-on"><span>Generated</span> {{ systemDate($generatedAt) }} {{ $generatedAt->format('h:i A') }}</div>
                    </div>
                    <table class="sum-grid" cellpadding="0" cellspacing="0">
                        <tr>
                            <td>
                                <div class="sg-lbl">Rate</div>
                                <div class="sg-val nl">{{ currency($rentOut->rent) }}</div>
                            </td>
                            <td>
                                <div class="sg-lbl">Total Debit</div>
                                <div class="sg-val dr">{{ currency($totalDebit) }}</div>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <div class="sg-lbl">Total Paid</div>
                                <div class="sg-val cr">{{ currency($totalPaid) }}</div>
                            </td>
                            <td>
                                <div class="sg-lbl">Entries</div>
                                <div class="sg-val nl">{{ $payments->count() }}</div>
                            </td>
                        </tr>
                        <tr class="sg-closing">
                            <td colspan="2">
                                <div class="sg-lbl">Remaining To Be Paid</div>
                                <div class="sg-val nl">{{ currency($balance) }}</div>
                            </td>
                        </tr>
                    </table>
                </div>
            </td>
            <td class="info-pad" style="width:1px; padding-left:4px;"></td>
        </tr>
    </table>

    <div class="stmt-wrap">
        <table class="stmt" cellpadding="0" cellspacing="0">
            <thead>
                <tr>
                    <th style="width:15%;">Date</th>
                    <th style="width:25%;">Payment Mode</th>
                    <th class="r" style="width:12%;">Debit</th>
                    <th class="r" style="width:12%;">Credit</th>
                    <th style="width:36%;">Remarks</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($payments as $index => $single)
                    <tr class="{{ $index % 2 === 1 ? 'even' : '' }}">
                        <td>{{ systemDate($single['date']) }}</td>
                        <td>
                            {{ $single['payment_mode'] ?: '-' }}
                            @if (!empty($single['cheque_no']))
                                : {{ $single['cheque_no'] }}
                            @endif
                            @if (!empty($single['category']))
                                <span class="row-category">{{ $single['category'] }}</span>
                            @endif
                        </td>
                        <td class="r">
                            @if (($single['debit'] ?? 0) > 0)
                                <span class="dr">{{ currency($single['debit']) }}</span>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td class="r">
                            @if (($single['credit'] ?? 0) > 0)
                                <span class="cr">{{ currency($single['credit']) }}</span>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td>{{ $single['remark'] ?: '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="c muted" style="padding:10px 0;">No entries found for this period.</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="ft1">
                    <td colspan="2" class="r">Total</td>
                    <td class="r dr">{{ currency($totalDebit) }}</td>
                    <td class="r cr">{{ currency($totalPaid) }}</td>
                    <td></td>
                </tr>
                <tr class="ft2">
                    <td colspan="4" class="r">Remaining To Be Paid</td>
                    <td class="r">{{ currency($balance) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</body>
</html>
