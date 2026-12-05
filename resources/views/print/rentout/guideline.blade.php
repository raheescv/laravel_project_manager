{{-- PDF shell of a hand-over guideline document; rendered by
     App\Actions\RentOut\Guideline\GeneratePdfAction. Page size and margins are
     set by Browsershot, which also repeats the header/footer artwork. --}}
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>{{ $content['title_en'] ?: $document->label() }}</title>
    @include('print.rentout.partials.guideline-styles')
    <style>
        html,
        body {
            margin: 0;
            padding: 0;
            background: #fff;
        }
    </style>
</head>

<body>
    @include('print.rentout.partials.guideline-document')
</body>

</html>
