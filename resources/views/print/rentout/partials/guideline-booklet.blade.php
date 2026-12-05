{{-- Building Rules layout: a bilingual booklet of numbered rules grouped into
     section bands, ending with the acknowledgment and the owner's signature.
     Included by guideline-document, which documents the variables. --}}
@php
    $coverFields = [
        ['Owner name', 'اسم المالك', $cover['owner_name'] ?? ''],
        ['Unit / tower', 'رقم الوحدة / البرج', $cover['unit'] ?? ''],
        ['QID / passport', 'البطاقة / جواز السفر', $cover['id_no'] ?? ''],
        ['Mobile / email', 'الهاتف / البريد', $cover['contact'] ?? ''],
        ['Handover date', 'تاريخ الاستلام', $cover['handover_date'] ?? ''],
    ];
@endphp
<div class="gd-doc">
    @if ($headerImage)
        <img class="gd-art" src="{{ $headerImage }}" alt="{{ $content['title_en'] }}" style="margin-bottom: 14px;">
    @elseif (! $hasPageHeader)
        <table class="gd-title" style="margin-bottom: 14px;">
            <tr>
                <td>
                    @if ($content['title_ar'] !== '')
                        <span class="t-ar">{{ $content['title_ar'] }}</span>
                    @endif
                    <div class="t-en">{{ $content['title_en'] ?: $document->label() }}</div>
                </td>
                @if ($companyLogo)
                    <td class="logo"><img src="{{ $companyLogo }}" alt="logo"></td>
                @endif
            </tr>
        </table>
    @endif

    {{-- Cover: this copy and whose it is. One row per field, so each English field
         and its Arabic twin sit on the same line whatever the script heights. --}}
    <table class="gd-cover">
        @if ($content['subtitle_en'] !== '' || $content['subtitle_ar'] !== '')
            <tr class="gd-cover-sub">
                <td class="gd-en"><div class="gd-sub">{{ $content['subtitle_en'] }}</div></td>
                <td class="gd-ar"><div class="gd-sub">{{ $content['subtitle_ar'] }}</div></td>
            </tr>
        @endif
        @foreach ($coverFields as [$labelEn, $labelAr, $value])
            <tr class="gd-cover-row">
                <td class="gd-en"><div class="gd-field"><span class="l">{{ $labelEn }}:</span><span class="v">{{ $value }}</span></div></td>
                <td class="gd-ar"><div class="gd-field"><span class="l">{{ $labelAr }}:</span><span class="v" dir="auto">{{ $value }}</span></div></td>
            </tr>
        @endforeach
    </table>

    @foreach ($sections as $section)
        @php $named = $section['title_en'] !== '' || $section['title_ar'] !== ''; @endphp
        <div @class(['gd-section', 'is-break' => $named && ! $loop->first])>
            @if ($named)
                <table class="gd-band">
                    <tr>
                        <td class="gd-en">{{ $section['title_en'] }}</td>
                        <td class="gd-ar">{{ $section['title_ar'] }}</td>
                    </tr>
                </table>
            @endif

            @foreach ($section['clauses'] as $clause)
                <table class="gd-clause">
                    <tr>
                        <td class="gd-en">
                            <div class="gd-ct"><span class="gd-no">{{ $clause['no'] }}</span><span>{{ $clause['title_en'] }}</span></div>
                            <div class="gd-body">{{ \App\Support\RentOutHandoverGuidelines::formatText($clause['body_en']) }}</div>
                        </td>
                        <td class="gd-ar">
                            <div class="gd-ct"><span class="gd-no">{{ $clause['no'] }}</span><span>{{ $clause['title_ar'] }}</span></div>
                            <div class="gd-body">{{ \App\Support\RentOutHandoverGuidelines::formatText($clause['body_ar']) }}</div>
                        </td>
                    </tr>
                </table>
            @endforeach
        </div>
    @endforeach

    @if ($content['acknowledgment_en'] !== '' || $content['acknowledgment_ar'] !== '')
        <table class="gd-ack">
            <tr>
                <td class="gd-en">{{ $content['acknowledgment_en'] }}</td>
                <td class="gd-ar">{{ $content['acknowledgment_ar'] }}</td>
            </tr>
        </table>
    @endif

    {{-- The owner signs here, at the end of the document --}}
    <table class="gd-sign">
        <tr>
            <td class="box">
                <div class="slot">
                    @if ($interactive)
                        <div style="width: 100%;">
                            @livewire('rent-out.guideline.sign', [
                                'rentOutId' => $rentOut->id,
                                'document' => $document->value,
                                'role' => 'owner',
                                'signatureUrl' => $signatureSrc,
                            ], key('guideline-sign-' . $document->value . '-owner-' . $rentOut->id))
                        </div>
                    @elseif ($signatureSrc)
                        <img src="{{ $signatureSrc }}" alt="signature">
                    @endif
                </div>
                <div class="rule">
                    <span>Owner signature</span>
                    <span class="ar">توقيع المالك</span>
                </div>
                <div class="who">{{ $signature?->signer_name ?: ($cover['owner_name'] ?? '') }}</div>
            </td>
            <td class="gap"></td>
            <td class="box">
                <div class="slot">
                    <span style="font-size: 11px; font-weight: 600;">{{ $signature?->signed_at?->format('d/m/Y') }}</span>
                </div>
                <div class="rule">
                    <span>Date</span>
                    <span class="ar">التاريخ</span>
                </div>
                <div class="muted">
                    @if ($signature)
                        Signed digitally {{ $signature->signed_at->format('d M Y, h:i A') }}
                    @endif
                </div>
            </td>
        </tr>
    </table>

    @if ($content['footnote_en'] !== '' || $content['footnote_ar'] !== '')
        <table class="gd-foot">
            <tr>
                <td class="gd-en">{{ $content['footnote_en'] }}</td>
                <td class="gd-ar">{{ $content['footnote_ar'] }}</td>
            </tr>
        </table>
    @endif

    @if ($footerImage)
        <img class="gd-art" src="{{ $footerImage }}" alt="" style="margin-top: 22px;">
    @endif
</div>
