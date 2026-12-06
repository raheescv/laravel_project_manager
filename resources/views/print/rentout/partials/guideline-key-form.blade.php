{{-- Key Handover Form layout — owner & unit, property
     details, the key cards handed over, the terms and two signatures. Included by
     guideline-document, which documents the variables. --}}
@php
    use App\Enums\RentOut\GuidelineSignatory;
    use App\Support\RentOutHandoverGuidelines;

    $bandEn = array_values(array_filter(explode("\n", $content['subtitle_en']), 'strlen'));
    $bandAr = array_values(array_filter(explode("\n", $content['subtitle_ar']), 'strlen'));
    $ownerSigned = (bool) ($signatures['owner'] ?? null);
    $hasHeaderArt = $content['header_image'] !== '';
    $keyItems = $cover['key_items'] ?? [];
    $termsTitleEn = $sections[0]['title_en'] ?? '' ?: 'Terms and acknowledgment';
    $termsTitleAr = $sections[0]['title_ar'] ?? '' ?: 'الشروط والإقرار';

    $ownerRows = [
        ['Contract Ref No', 'رقم مرجع العقد', $cover['contract_ref'] ?? ''],
        ['Owner / authorized representative', 'المالك / الممثل المفوض', $cover['owner_name'] ?? ''],
        ['Tower / Unit No.', 'البرج / رقم الوحدة', $cover['tower_unit'] ?? ''],
        ['Handover date', 'تاريخ الاستلام', $cover['handover_date_long'] ?? ''],
        ['QID / Passport No.', 'البطاقة الشخصية / جواز السفر', $cover['id_no'] ?? ''],
        ['Mobile number', 'رقم الهاتف', $cover['mobile'] ?? ''],
    ];
    $propertyRows = [
        ['Group / Project', 'المجموعة / المشروع', $cover['group'] ?? ''],
        ['Building', 'المبنى', $cover['building'] ?? ''],
        ['Type', 'نوع الوحدة', $cover['type'] ?? ''],
        ['Kahrama Number', 'رقم كهرماء', $cover['kahramaa'] ?? ''],
        ['Gas Meter Number', 'رقم عداد الغاز', $cover['gas_meter'] ?? ''],
        ['Water Number', 'رقم المياه', $cover['water'] ?? ''],
        ['BTU Number', 'رقم BTU', $cover['btu'] ?? ''],
    ];
    $bar = fn (string $no, string $en, string $ar) => '<table class="kf-bar"><tr><td>' . $no . ' | ' . e($en) . '</td><td class="ar">' . e($ar) . ' | ' . $no . '</td></tr></table>';
@endphp
<div class="gd-doc kf">
    {{-- Header artwork carries the title; in the PDF Chrome repeats it on every page
         ($headerImage is null there). Without artwork: the gold letterhead band and a title row. --}}
    @if ($headerImage)
        <img class="gd-art" src="{{ $headerImage }}" alt="{{ $content['title_en'] ?: $document->label() }}" style="margin-bottom: 10px;">
    @elseif (! $hasHeaderArt && ($bandEn || $bandAr || $companyLogo))
        <table class="kf-band">
            <tr>
                @if ($companyLogo)
                    <td class="kf-logo"><div><img src="{{ $companyLogo }}" alt="logo"></div></td>
                @endif
                <td class="kf-band-en">
                    @foreach ($bandEn as $line)
                        <div @class(['big' => ! $loop->last || $loop->count === 1, 'small' => $loop->last && $loop->count > 1])>{{ $line }}</div>
                    @endforeach
                </td>
                <td class="kf-band-ar">
                    @foreach ($bandAr as $line)
                        <div @class(['big' => ! $loop->last || $loop->count === 1, 'small' => $loop->last && $loop->count > 1])>{{ $line }}</div>
                    @endforeach
                </td>
            </tr>
        </table>
    @endif

    @unless ($hasHeaderArt)
        <table class="kf-title">
            <tr>
                <td>{{ $content['title_en'] ?: $document->label() }}</td>
                <td class="ar">{{ $content['title_ar'] }}</td>
            </tr>
        </table>
    @endunless

    {{-- 01 Owner & unit --}}
    {!! $bar('01', 'Owner & unit information', 'بيانات المالك والوحدة') !!}
    <table class="kf-grid">
        @foreach ($ownerRows as [$en, $ar, $value])
            <tr>
                <td class="l">{{ $en }}</td>
                <td class="v" dir="auto">{{ $value }}</td>
                <td class="l ar">{{ $ar }}</td>
            </tr>
        @endforeach
    </table>

    {{-- 02 Property --}}
    {!! $bar('02', 'Property details', 'تفاصيل العقار') !!}
    <table class="kf-grid">
        @foreach ($propertyRows as [$en, $ar, $value])
            <tr>
                <td class="l">{{ $en }}</td>
                <td class="v" dir="auto">{{ $value }}</td>
                <td class="l ar">{{ $ar }}</td>
            </tr>
        @endforeach
    </table>

    {{-- 03 Key cards — filled in at the hand-over, frozen once the owner signs --}}
    {!! $bar('03', 'Key cards received', 'بطاقات الدخول المستلمة') !!}
    @if ($interactive && ! $ownerSigned)
        @livewire('rent-out.guideline.key-items', ['rentOutId' => $rentOut->id], key('guideline-key-items-' . $rentOut->id))
    @else
        <table class="kf-items">
            <thead>
                <tr>
                    <th class="kf-i-en">Item</th>
                    <th class="kf-i-qty">Qty<span class="ar">العدد</span></th>
                    <th class="kf-i-ref">Reference / Remarks<span class="ar">الرقم المرجعي / الملاحظات</span></th>
                    <th class="kf-i-ar">الصنف</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($keyItems as $item)
                    <tr>
                        <td class="kf-i-en">{{ $item['item_en'] }}</td>
                        <td class="kf-i-qty">{{ $item['qty'] }}</td>
                        <td class="kf-i-ref" dir="auto">{{ $item['reference'] }}</td>
                        <td class="kf-i-ar">{{ $item['item_ar'] }}</td>
                    </tr>
                @empty
                    <tr><td class="kf-i-en">&nbsp;</td><td></td><td></td><td></td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    {{-- 04 Terms — a page of their own in the PDF, as on the printed form --}}
    <div class="kf-terms">
        {!! $bar('04', $termsTitleEn, $termsTitleAr) !!}
        <table class="kf-clauses">
            @foreach ($content['clauses'] as $clause)
                <tr @class(['is-hl' => $clause['highlight'] ?? false])>
                    <td class="en">
                        <div class="t">{{ $loop->iteration }}. {{ $clause['title_en'] }}</div>
                        <div class="b">{{ RentOutHandoverGuidelines::formatText($clause['body_en']) }}</div>
                    </td>
                    <td class="ar">
                        <div class="t">{{ $loop->iteration }}. {{ $clause['title_ar'] }}</div>
                        <div class="b">{{ RentOutHandoverGuidelines::formatText($clause['body_ar']) }}</div>
                    </td>
                </tr>
            @endforeach
        </table>
        @if ($content['acknowledgment_en'] !== '' || $content['acknowledgment_ar'] !== '')
            <table class="kf-clauses">
                <tr>
                    <td class="en"><div class="b">{{ $content['acknowledgment_en'] }}</div></td>
                    <td class="ar"><div class="b">{{ $content['acknowledgment_ar'] }}</div></td>
                </tr>
            </table>
        @endif

        {{-- 05 Signatures --}}
        {!! $bar('05', 'Signatures', 'التوقيعات') !!}
        <table class="kf-sign">
            <tr>
                @foreach ($document->signatories() as $role)
                    @php
                        $signed = $signatures[$role->value] ?? null;
                        $src = $signatureSrcs[$role->value] ?? null;
                    @endphp
                    <td>
                        <div class="head"><span>{{ $role->label() }}</span><span class="ar">{{ $role->labelAr() }}</span></div>
                        <div class="row-l"><span>Name</span><span class="ar">الاسم</span></div>
                        <div class="val">{{ $signed?->signer_name ?: ($role === GuidelineSignatory::Owner ? ($cover['owner_name'] ?? '') : '') }}&nbsp;</div>
                        <div class="row-l"><span>Signature / Date</span><span class="ar">التوقيع / التاريخ</span></div>
                        <div class="sig">
                            @if ($interactive)
                                @livewire('rent-out.guideline.sign', [
                                    'rentOutId' => $rentOut->id,
                                    'document' => $document->value,
                                    'role' => $role->value,
                                    'signatureUrl' => $src,
                                ], key('guideline-sign-' . $document->value . '-' . $role->value . '-' . $rentOut->id))
                            @elseif ($src)
                                <img src="{{ $src }}" alt="signature">
                            @endif
                            @if ($signed)
                                <div class="when">{{ $signed->signed_at->format('d M Y, h:i A') }}</div>
                            @endif
                        </div>
                    </td>
                @endforeach
            </tr>
        </table>
    </div>

    @if ($footerImage)
        <img class="gd-art" src="{{ $footerImage }}" alt="footer" style="margin-top: 18px;">
    @elseif (! $hasPageHeader && ($content['footnote_en'] !== '' || $content['footnote_ar'] !== ''))
        <table class="kf-foot">
            <tr>
                <td>{{ $content['footnote_en'] }}</td>
                <td class="ar">{{ $content['footnote_ar'] }}</td>
            </tr>
        </table>
    @endif
</div>
