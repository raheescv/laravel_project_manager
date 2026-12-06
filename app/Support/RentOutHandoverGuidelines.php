<?php

namespace App\Support;

use App\Enums\RentOut\AgreementType;
use App\Enums\RentOut\ChecklistPhase;
use App\Enums\RentOut\GuidelineSignatory;
use App\Enums\RentOut\HandoverGuideline;
use App\Models\Configuration;
use App\Models\RentOut;
use App\Models\RentOutGuidelineSignature;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/**
 * The fixed hand-over documents an owner signs next to the checklist — Building
 * Rules and the Key Handover Form (App\Enums\RentOut\HandoverGuideline).
 *
 * Unlike Handover Terms, the wording is the SAME for every booking: it is kept
 * per tenant in configurations (HandoverGuideline::configKey()) and edited in
 * Settings → Rent Out Settings → Handover Guidelines. There is deliberately no wording in this
 * class; a starter text ships in resources/data and is only ever offered by
 * "Load sample" on that settings screen.
 *
 * A document is a cover (title, subtitle, header/footer artwork), numbered
 * bilingual clauses — a clause that names a section opens a new section band —
 * then the acknowledgment the owner signs and a footnote. Clause text is plain
 * text; line breaks are kept. Numbers are rendered from position (01, 02 …).
 *
 * Once signed, the signature row keeps a copy of the wording and the cover, so
 * revising the settings never rewrites what an owner already signed.
 */
class RentOutHandoverGuidelines
{
    public const IMAGE_DIRECTORY = 'rent_out_guidelines';

    private const TEXT_FIELDS = [
        'title_en', 'title_ar', 'subtitle_en', 'subtitle_ar',
        'acknowledgment_en', 'acknowledgment_ar', 'footnote_en', 'footnote_ar',
    ];

    private const CLAUSE_FIELDS = ['section_en', 'section_ar', 'title_en', 'title_ar', 'body_en', 'body_ar'];

    /** Key cards a Key Handover Form lists by default; a booking adds quantity and reference. */
    private const ITEM_FIELDS = ['item_en', 'item_ar'];

    private const KEY_ITEM_FIELDS = ['item_en', 'item_ar', 'qty', 'reference'];

    /**
     * @return array{title_en: string, title_ar: string, subtitle_en: string, subtitle_ar: string, header_image: string, footer_image: string,
     *     clauses: list<array<string, string>>, acknowledgment_en: string, acknowledgment_ar: string, footnote_en: string, footnote_ar: string}
     */
    public static function blank(): array
    {
        return self::normalize([]);
    }

    /** @return array<string, string|bool> */
    public static function emptyClause(): array
    {
        return [...array_fill_keys(self::CLAUSE_FIELDS, ''), 'highlight' => false];
    }

    /** @return array<string, string> */
    public static function emptyItem(): array
    {
        return array_fill_keys(self::ITEM_FIELDS, '');
    }

    /** @return array<string, string> */
    public static function emptyKeyItem(): array
    {
        return array_fill_keys(self::KEY_ITEM_FIELDS, '');
    }

    /**
     * The document's wording: what the tenant saved, or — until it saves the
     * settings screen — the shipped sheet, so the document is usable from day one.
     * A saved document wins even when emptied, which is how a tenant withdraws it.
     */
    public static function stored(HandoverGuideline $document): array
    {
        $value = Configuration::where('key', $document->configKey())->value('value');
        if ($value === null) {
            return self::shippedSample($document);
        }

        $data = json_decode((string) $value, true);

        return self::normalize(is_array($data) ? $data : []);
    }

    /** True once the tenant has saved this document in Settings (rather than using the shipped sheet). */
    public static function isSaved(HandoverGuideline $document): bool
    {
        return Configuration::where('key', $document->configKey())->exists();
    }

    /**
     * The sheet shipped with the app — blank when there is none for this document.
     * Its artwork lives in resources/data/guideline-art and is copied to the public
     * disk the first time it is needed, so it is served like an uploaded image.
     */
    public static function shippedSample(HandoverGuideline $document): array
    {
        $path = $document->sampleFile();
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        $data = is_array($data) ? $data : [];

        foreach (['header_image', 'footer_image'] as $slot) {
            $data[$slot] = self::publishSampleArt((string) ($data[$slot] ?? ''));
        }

        return self::normalize($data);
    }

    public static function hasSample(HandoverGuideline $document): bool
    {
        return self::shippedSample($document)['clauses'] !== [];
    }

    public static function save(HandoverGuideline $document, array $data): array
    {
        $normalized = self::normalize($data);

        Configuration::updateOrCreate(
            ['key' => $document->configKey()],
            ['value' => json_encode($normalized, JSON_UNESCAPED_UNICODE)]
        );

        return $normalized;
    }

    /** A document can be printed and signed once it has at least one clause. */
    public static function isReady(HandoverGuideline $document): bool
    {
        return self::stored($document)['clauses'] !== [];
    }

    /** Only a sale is handed over to an owner; a rental has its move-in / move-out instead. */
    public static function appliesTo(?RentOut $rentOut): bool
    {
        return $rentOut !== null && $rentOut->agreement_type !== AgreementType::Rental;
    }

    /**
     * Every field trimmed to plain text (line breaks kept) and every clause with
     * nothing in it dropped — which is how the editor's blank row disappears on save.
     */
    public static function normalize(array $data): array
    {
        $normalized = [];
        foreach (self::TEXT_FIELDS as $field) {
            $normalized[$field] = self::plain($data[$field] ?? '');
        }

        $normalized['header_image'] = self::imagePath($data['header_image'] ?? '');
        $normalized['footer_image'] = self::imagePath($data['footer_image'] ?? '');

        $clauses = [];
        foreach ($data['clauses'] ?? [] as $clause) {
            $clause = is_array($clause) ? $clause : [];
            $row = [];
            foreach (self::CLAUSE_FIELDS as $field) {
                $row[$field] = self::plain($clause[$field] ?? '');
            }

            if (implode('', $row) !== '') {
                $clauses[] = [...$row, 'highlight' => filter_var($clause['highlight'] ?? false, FILTER_VALIDATE_BOOLEAN)];
            }
        }
        $normalized['clauses'] = $clauses;
        $normalized['items'] = self::rows($data['items'] ?? [], self::ITEM_FIELDS);

        return $normalized;
    }

    /**
     * The key cards on this booking's Key Handover Form: what was recorded on
     * the booking, or the document's default list with nothing counted yet.
     *
     * @return list<array{item_en: string, item_ar: string, qty: string, reference: string}>
     */
    public static function keyItems(RentOut $rentOut, ?array $content = null): array
    {
        $stored = $rentOut->key_handover['items'] ?? null;
        if (is_array($stored)) {
            return self::rows($stored, self::KEY_ITEM_FIELDS);
        }

        $content ??= self::stored(HandoverGuideline::KeyHandoverForm);

        return array_map(fn (array $item) => [...$item, 'qty' => '', 'reference' => ''], $content['items']);
    }

    /** @return list<array{item_en: string, item_ar: string, qty: string, reference: string}> */
    public static function saveKeyItems(RentOut $rentOut, array $items): array
    {
        $rows = self::rows($items, self::KEY_ITEM_FIELDS);
        $rentOut->update(['key_handover' => ['items' => $rows]]);

        return $rows;
    }

    /**
     * Escaped text with **bold** spans — the only markup a plain-text clause
     * carries (e.g. the replacement fee on the key form). Line breaks are kept by
     * the white-space: pre-line of the element it is printed in.
     */
    public static function formatText(?string $text): HtmlString
    {
        $html = preg_replace('/\*\*(.+?)\*\*/su', '<strong>$1</strong>', e((string) $text));

        return new HtmlString((string) $html);
    }

    /** The owner's signature unless another signatory is asked for. */
    public static function signatureFor(RentOut $rentOut, HandoverGuideline $document, GuidelineSignatory $role = GuidelineSignatory::Owner): ?RentOutGuidelineSignature
    {
        return $rentOut->guidelineSignatures->first(
            fn (RentOutGuidelineSignature $signature) => $signature->document === $document && $signature->role === $role
        );
    }

    /**
     * The owner, unit and property details printed on the document, read from the
     * booking. The key form also lists the key cards recorded on the booking.
     *
     * @return array<string, mixed>
     */
    public static function cover(RentOut $rentOut, ?HandoverGuideline $document = null): array
    {
        $account = $rentOut->account;
        $property = $rentOut->property;
        $handoverColumn = RentOutChecklistState::handoverDateColumn($rentOut, ChecklistPhase::MoveIn);
        $handoverDate = $rentOut->{$handoverColumn};

        $cover = [
            'owner_name' => (string) ($account?->name ?? ''),
            'unit' => implode(' / ', array_filter([$property?->number, $rentOut->building?->name])),
            'id_no' => (string) ($account?->id_no ?: $account?->passport_no ?: ''),
            'contact' => implode(' / ', array_filter([$account?->mobile, $account?->email])),
            'handover_date' => $handoverDate ? Carbon::parse($handoverDate)->format('d/m/Y') : '',
            'contract_ref' => (string) ($rentOut->agreement_no ?? ''),
            'tower_unit' => implode(' / ', array_filter([$rentOut->building?->name, $property?->number])),
            'handover_date_long' => $handoverDate ? Carbon::parse($handoverDate)->format('d M Y') : '',
            'mobile' => (string) ($account?->mobile ?? ''),
            'group' => (string) ($rentOut->group?->name ?? ''),
            'building' => (string) ($rentOut->building?->name ?? ''),
            'type' => (string) ($rentOut->type?->name ?? ''),
            'kahramaa' => (string) ($property?->kahramaa ?? ''),
            'gas_meter' => (string) ($property?->gas_meter_number ?? ''),
            'water' => (string) ($property?->water_number ?? ''),
            'btu' => (string) ($property?->btu_number ?? ''),
        ];

        if ($document?->isKeyForm()) {
            $cover['key_items'] = self::keyItems($rentOut);
        }

        return $cover;
    }

    /**
     * Everything the screen and PDF render: the signed copy when the owner has
     * signed, the current wording otherwise. Clauses come grouped into sections
     * (the first group has no band when the opening clauses name no section).
     *
     * @return array{document: HandoverGuideline, content: array, cover: array, sections: list<array{title_en: string, title_ar: string, clauses: list<array<string, mixed>>}>,
     *     signature: ?RentOutGuidelineSignature, signatures: array<string, ?RentOutGuidelineSignature>}
     */
    public static function forPrint(RentOut $rentOut, HandoverGuideline $document): array
    {
        $signature = self::signatureFor($rentOut, $document);
        $content = $signature ? self::normalize($signature->content ?? []) : self::stored($document);
        $cover = $signature?->cover ?: self::cover($rentOut, $document);

        $signatures = [];
        foreach ($document->signatories() as $role) {
            $signatures[$role->value] = self::signatureFor($rentOut, $document, $role);
        }

        $sections = [];
        foreach ($content['clauses'] as $index => $clause) {
            if ($sections === [] || $clause['section_en'] !== '' || $clause['section_ar'] !== '') {
                $sections[] = ['title_en' => $clause['section_en'], 'title_ar' => $clause['section_ar'], 'clauses' => []];
            }

            $sections[array_key_last($sections)]['clauses'][] = [...$clause, 'no' => str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT)];
        }

        return [
            'document' => $document,
            'content' => $content,
            'cover' => $cover,
            'sections' => $sections,
            'signature' => $signature,
            'signatures' => $signatures,
        ];
    }

    /** A stored image as a data URI — Browsershot blocks every external request. */
    public static function imageDataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $mime = Storage::disk('public')->mimeType($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('public')->get($path));
    }

    public static function imageUrl(?string $path): ?string
    {
        return $path && Storage::disk('public')->exists($path) ? Storage::disk('public')->url($path) : null;
    }

    /** Printed height in mm of an image stretched across a page of the given width. */
    public static function imageHeightMm(?string $path, float $widthMm = 210): ?float
    {
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $size = @getimagesize(Storage::disk('public')->path($path));

        return $size && $size[0] > 0 ? round($widthMm * $size[1] / $size[0], 1) : null;
    }

    /** Copy one shipped artwork file to the public disk; '' when it is not shipped. */
    private static function publishSampleArt(string $file): string
    {
        $source = resource_path('data/guideline-art/'.basename($file));
        if ($file === '' || ! is_file($source)) {
            return '';
        }

        $target = self::IMAGE_DIRECTORY.'/sample/'.basename($file);
        if (! Storage::disk('public')->exists($target)) {
            Storage::disk('public')->put($target, (string) file_get_contents($source));
        }

        return $target;
    }

    /** @return list<array<string, string>> rows with every field trimmed; empty rows dropped */
    private static function rows(mixed $rows, array $fields): array
    {
        $clean = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $row = is_array($row) ? $row : [];
            $line = [];
            foreach ($fields as $field) {
                $line[$field] = self::plain($row[$field] ?? '');
            }
            if (implode('', $line) !== '') {
                $clean[] = $line;
            }
        }

        return $clean;
    }

    private static function plain(mixed $value): string
    {
        $text = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(str_replace(["\r\n", "\r"], "\n", $text));
    }

    /** Only images this feature stored are accepted — never a path outside its folder. */
    private static function imagePath(mixed $value): string
    {
        $path = ltrim(trim((string) $value), '/');

        return str_starts_with($path, self::IMAGE_DIRECTORY.'/') && ! str_contains($path, '..') ? $path : '';
    }
}
