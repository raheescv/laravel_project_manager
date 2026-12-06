<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Kitchen Production {{ $model->reference }}</title>
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <style>
        body {
            padding: 1.5rem;
            font-size: 0.9rem;
        }

        .sheet {
            max-width: 900px;
            margin: auto;
        }

        @media print {
            body {
                padding: 0;
            }
        }
    </style>
</head>

<body onload="window.print()">
    <div class="sheet">
        <div class="d-flex justify-content-between align-items-start border-bottom pb-2 mb-3">
            <div>
                <h3 class="mb-0">Kitchen Production</h3>
                <div class="text-muted">{{ $model->branch?->name }}</div>
            </div>
            <div class="text-end">
                <div class="fs-5 fw-bold">{{ $model->reference }}</div>
                <div>{{ systemDate($model->date) }}</div>
                <div class="badge {{ $model->isCompleted() ? 'bg-success' : 'bg-secondary' }}">{{ $model->statusLabel() }}</div>
            </div>
        </div>

        <p class="mb-1"><strong>Title:</strong> {{ $model->title }}</p>
        @if ($model->remarks)
            <p class="mb-3" style="white-space: pre-line"><strong>Remarks:</strong> {{ $model->remarks }}</p>
        @endif

        <table class="table table-sm table-bordered">
            <thead class="table-light">
                <tr>
                    <th width="5%">#</th>
                    <th>Product</th>
                    <th>Barcode</th>
                    <th class="text-end">Quantity</th>
                    <th>Remarks</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($model->items as $item)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td>{{ $item->product?->name }}</td>
                        <td>{{ $item->inventory?->barcode }}</td>
                        <td class="text-end">{{ round((float) $item->quantity, 3) }}</td>
                        <td>{{ $item->remarks }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="3" class="text-end">Total</th>
                    <th class="text-end">{{ round((float) $model->total_quantity, 3) }}</th>
                    <th></th>
                </tr>
            </tfoot>
        </table>

        <div class="d-flex justify-content-between mt-5 pt-4">
            <div class="text-center" style="width: 200px; border-top: 1px solid #999">Prepared by<br><small>{{ $model->createdBy?->name }}</small></div>
            <div class="text-center" style="width: 200px; border-top: 1px solid #999">Verified by<br><small>{{ $model->completedBy?->name }}</small></div>
        </div>
    </div>
</body>

</html>
