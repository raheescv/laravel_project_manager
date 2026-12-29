@php
    $qty = fn ($value) => preg_replace('/\.?0+$/', '', number_format((float) $value, 3));
    $hasReturns = $totals['returns_count'] > 0;
    $hasTips = $totals['tips'] != 0;
@endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Daily Sale Report</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, 'Helvetica Neue', 'Noto Sans Arabic', sans-serif; font-size: 11px; color: #1c2733; }
        header { display: flex; justify-content: space-between; align-items: flex-end; padding-bottom: 8px; border-bottom: 2px solid #2a4b75; }
        h1 { font-size: 19px; color: #2a4b75; }
        .sub { color: #5b6876; margin-top: 3px; }
        .date { font-size: 13px; font-weight: 700; text-align: right; }
        section { margin-top: 16px; break-inside: avoid; }
        h2 { font-size: 13px; color: #2a4b75; margin-bottom: 5px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #c3cad2; padding: 5px 7px; text-align: right; }
        th { background: #2a4b75; color: #fff; }
        th:first-child, td:first-child { text-align: left; width: 20%; }
        tfoot td { background: #dfeaf5; font-weight: 700; }
        .sum { background: #f1f6fb; font-weight: 700; }
        .note { margin-top: 5px; color: #5b6876; font-size: 10px; }
    </style>
</head>

<body>
    <header>
        <div>
            <h1>{{ $heading['company'] }}</h1>
            <div class="sub">Daily Sale Report</div>
        </div>
        <div>
            <div class="date">{{ $heading['period'] }}</div>
            @if ($heading['filters'])
                <div class="sub">{{ $heading['filters'] }}</div>
            @endif
        </div>
    </header>

    <section>
        <h2>Sales by {{ $heading['group'] }} (Value)</h2>
        <table>
            <thead>
                <tr>
                    <th>{{ $heading['group'] }}</th>
                    <th>Bills</th>
                    @if ($hasReturns)
                        <th>Sales</th>
                        <th>Returns</th>
                    @endif
                    <th>Total Sales</th>
                    @if ($hasTips)
                        <th>Tips</th>
                    @endif
                </tr>
            </thead>
            @foreach ([['tbody', $rows], ['tfoot', [$totals]]] as [$tag, $lines])
                <{{ $tag }}>
                    @foreach ($lines as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ number_format($row['bills']) }}</td>
                            @if ($hasReturns)
                                <td>{{ currency($row['sales']) }}</td>
                                <td>{{ currency(-$row['returns']) }}</td>
                            @endif
                            <td>{{ currency($row['net']) }}</td>
                            @if ($hasTips)
                                <td>{{ currency($row['tips']) }}</td>
                            @endif
                        </tr>
                    @endforeach
                </{{ $tag }}>
            @endforeach
        </table>
    </section>

    <section>
        <h2>Item Quantity by {{ $heading['group'] }}</h2>
        <table>
            <thead>
                <tr>
                    <th>{{ $heading['group'] }}</th>
                    @foreach ($itemColumns as $column)
                        <th>{{ $column['label'] }}</th>
                    @endforeach
                    <th>Total</th>
                </tr>
            </thead>
            @foreach ([['tbody', $rows], ['tfoot', [$totals]]] as [$tag, $lines])
                <{{ $tag }}>
                    @foreach ($lines as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            @foreach ($itemColumns as $column)
                                <td>{{ $qty($row['items'][$column['key']]) }}</td>
                            @endforeach
                            <td class="sum">{{ $qty($row['quantity']) }}</td>
                        </tr>
                    @endforeach
                </{{ $tag }}>
            @endforeach
        </table>
    </section>

    <section>
        <h2>Sales by Mode of Payment</h2>
        <table>
            <thead>
                <tr>
                    <th>{{ $heading['group'] }}</th>
                    @foreach ($paymentColumns as $column)
                        <th>{{ $column['label'] }}</th>
                    @endforeach
                    <th>Credit</th>
                    <th>Total</th>
                </tr>
            </thead>
            @foreach ([['tbody', $rows], ['tfoot', [$totals]]] as [$tag, $lines])
                <{{ $tag }}>
                    @foreach ($lines as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            @foreach ($paymentColumns as $column)
                                <td>{{ currency($row['payments'][$column['key']]) }}</td>
                            @endforeach
                            <td>{{ currency($row['credit']) }}</td>
                            <td class="sum">{{ currency($row['payment_total']) }}</td>
                        </tr>
                    @endforeach
                </{{ $tag }}>
            @endforeach
        </table>
        <div class="note">Payments on this period's bills, less refunds{{ $hasTips ? ', including tips' : '' }}. Money received for older bills is not included.</div>
    </section>
</body>

</html>
