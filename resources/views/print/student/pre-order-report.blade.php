{{-- The client pre-order summary (PrintController::studentPreOrderReport): the school's billing sheet as a PDF,
     the same columns as the Excel file (PreOrderClientReportExport). Data: ClientReportAction.
     Browsershot: inline CSS, no JS, logo as a data URI. --}}
@php
    $period = $from->isSameDay($to) ? $from->format('d-m-Y') : $from->format('d-m-Y').' to '.$to->format('d-m-Y');
    $qty = fn (float $value): string => rtrim(rtrim(number_format($value, 2), '0'), '.');
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Client Pre-Order Summary {{ $period }}</title>
    <style>
        @page { size: A4; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Segoe UI", "Noto Sans", "Noto Sans Arabic", Tahoma, Arial, sans-serif; font-size: 9.5px; line-height: 1.35; color: #24282e; }
        .mast { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 8px; }
        .mast__brand { display: flex; align-items: center; gap: 10px; }
        .mast__brand img { height: 38px; width: auto; }
        .mast__brand b { display: block; font-size: 12px; }
        .mast__brand small { color: #6b7280; }
        .mast__meta { text-align: right; font-size: 10.5px; }
        .mast__meta b { display: block; font-size: 12px; }
        .band { padding: 6px 8px; background: #974806; color: #f2f2f2; text-align: center; font-size: 15px; font-weight: 700; border: 1px solid #24282e; }
        .stats { display: flex; gap: 8px; margin: 8px 0 10px; }
        .stat { flex: 1; padding: 6px 9px; border: 1px solid #d9dde3; border-radius: 5px; }
        .stat small { display: block; font-size: 8.5px; letter-spacing: .08em; text-transform: uppercase; color: #6b7280; }
        .stat b { font-size: 14px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 4px 5px; border: 1px solid #9ca3af; vertical-align: top; }
        th { background: #974806; color: #f2f2f2; font-weight: 700; text-align: center; font-size: 9px; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .c { text-align: center; white-space: nowrap; }
        .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        tfoot td { background: #974806; color: #f2f2f2; font-weight: 700; }
        .empty { padding: 30px; text-align: center; color: #6b7280; border: 1px dashed #d9dde3; border-radius: 6px; }
        .foot { margin-top: 10px; color: #9ca3af; font-size: 8.5px; display: flex; justify-content: space-between; }
    </style>
</head>
<body>
    <header class="mast">
        <div class="mast__brand">
            @if ($companyLogo)
                <img src="{{ $companyLogo }}" alt="">
            @endif
            <div><b>{{ $companyName }}</b><small>Canteen pre-orders</small></div>
        </div>
        <div class="mast__meta">
            <b>{{ $period }}</b>
            @if ($branchName)
                <span>{{ $branchName }}</span>
            @endif
        </div>
    </header>

    <div class="band">Client Pre - Order Summary</div>

    <div class="stats">
        <div class="stat"><small>Students</small><b>{{ $students }}</b></div>
        <div class="stat"><small>Items</small><b>{{ $qty($quantity) }}</b></div>
        <div class="stat"><small>Value</small><b>{{ number_format($total, 2) }}</b></div>
    </div>

    @if (empty($rows))
        <div class="empty">No paid pre-orders{{ $branchName ? ' at '.$branchName : '' }} for {{ $period }}.</div>
    @else
        <table>
            <thead>
                <tr>
                    <th>Service Date</th>
                    <th>Student First Name</th>
                    <th>Student Last Name</th>
                    <th>School Reg No</th>
                    <th>Grade</th>
                    <th>Class</th>
                    <th>Category</th>
                    <th>Product</th>
                    <th>Quantity</th>
                    <th>Value</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td class="c">{{ $row['date']->format('d-m-Y') }}</td>
                        <td>{{ $row['first_name'] }}</td>
                        <td>{{ $row['last_name'] }}</td>
                        <td class="c">{{ $row['admission_no'] }}</td>
                        <td class="c">{{ $row['grade'] }}</td>
                        <td class="c">{{ $row['section'] }}</td>
                        <td>{{ $row['category'] }}</td>
                        <td>{{ $row['product'] }}</td>
                        <td class="num">{{ $qty($row['quantity']) }}</td>
                        <td class="num">{{ number_format($row['value'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="8" class="num">Total</td>
                    <td class="num">{{ $qty($quantity) }}</td>
                    <td class="num">{{ number_format($total, 2) }}</td>
                </tr>
            </tfoot>
        </table>
    @endif

    <footer class="foot">
        <span>Printed {{ now()->format('d-m-Y H:i') }}</span>
        <span>{{ $branchName ? $branchName.' · ' : '' }}{{ $companyName }}</span>
    </footer>
</body>
</html>
