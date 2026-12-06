<?php

namespace App\Livewire\Settings;

use App\Enums\RentOut\HandoverGuideline;
use App\Support\RentOutHandoverGuidelines;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Rent Out Settings → Handover Guidelines: the wording of the fixed documents an owner
 * signs at a sale's hand-over (Building Rules, Key Handover Form), one at a time.
 *
 * Clauses are held in a map keyed by a throwaway id rather than in a list, so
 * reordering or removing one keeps every other row bound to its own inputs.
 */
class RentOutGuidelines extends Component
{
    use WithFileUploads;

    public string $document = HandoverGuideline::BuildingRules->value;

    /** The open document; `clauses` is clauseKey => clause, `items` itemKey => key card. */
    public array $form = [];

    public $headerFile;

    public $footerFile;

    public bool $saved = false;

    public function mount(): void
    {
        $this->loadDocument();
    }

    public function switchDocument(string $document): void
    {
        $this->document = HandoverGuideline::from($document)->value;
        $this->reset(['headerFile', 'footerFile']);
        $this->resetValidation();
        $this->loadDocument();
    }

    public function addClause(): void
    {
        $this->form['clauses'][$this->newKey()] = RentOutHandoverGuidelines::emptyClause();
    }

    public function removeClause(string $key): void
    {
        unset($this->form['clauses'][$key]);
    }

    public function addItem(): void
    {
        $this->form['items'][$this->newKey()] = RentOutHandoverGuidelines::emptyItem();
    }

    public function removeItem(string $key): void
    {
        unset($this->form['items'][$key]);
    }

    public function moveClause(string $key, int $direction): void
    {
        $keys = array_keys($this->form['clauses']);
        $from = array_search($key, $keys, true);
        $to = $from === false ? false : $from + $direction;
        if ($to === false || ! isset($keys[$to])) {
            return;
        }

        [$keys[$from], $keys[$to]] = [$keys[$to], $keys[$from]];
        $this->form['clauses'] = array_combine($keys, array_map(fn ($k) => $this->form['clauses'][$k], $keys));
    }

    /** Fill the form with the wording shipped with the app — nothing is stored until Save. */
    public function loadSample(): void
    {
        $sample = RentOutHandoverGuidelines::shippedSample($this->guideline());
        if ($sample['clauses'] === []) {
            $this->dispatch('error', message: 'There is no sample for '.$this->guideline()->label().'.');

            return;
        }

        $this->fill([
            'form' => [
                ...$this->toForm($sample),
                'header_image' => $this->form['header_image'] ?: $sample['header_image'],
                'footer_image' => $this->form['footer_image'] ?: $sample['footer_image'],
            ],
        ]);
        $this->dispatch('success', message: 'Sample loaded — review it and press Save.');
    }

    public function removeImage(string $slot): void
    {
        if (in_array($slot, ['header_image', 'footer_image'], true)) {
            $this->form[$slot] = '';
            $this->reset($slot === 'header_image' ? 'headerFile' : 'footerFile');
        }
    }

    public function save(): void
    {
        abort_unless(Auth::user()?->can('rent out checklist.edit'), 403);

        $this->validate([
            'form.title_en' => 'nullable|string|max:255',
            'form.title_ar' => 'nullable|string|max:255',
            'form.subtitle_en' => 'nullable|string|max:1000',
            'form.subtitle_ar' => 'nullable|string|max:1000',
            'form.acknowledgment_en' => 'nullable|string|max:5000',
            'form.acknowledgment_ar' => 'nullable|string|max:5000',
            'form.footnote_en' => 'nullable|string|max:1000',
            'form.footnote_ar' => 'nullable|string|max:1000',
            'form.clauses' => 'array|max:60',
            'form.clauses.*.section_en' => 'nullable|string|max:255',
            'form.clauses.*.section_ar' => 'nullable|string|max:255',
            'form.clauses.*.title_en' => 'nullable|string|max:255',
            'form.clauses.*.title_ar' => 'nullable|string|max:255',
            'form.clauses.*.body_en' => 'nullable|string|max:5000',
            'form.clauses.*.body_ar' => 'nullable|string|max:5000',
            'form.clauses.*.highlight' => 'boolean',
            'form.items' => 'array|max:30',
            'form.items.*.item_en' => 'nullable|string|max:255',
            'form.items.*.item_ar' => 'nullable|string|max:255',
            'headerFile' => 'nullable|image|max:4096',
            'footerFile' => 'nullable|image|max:4096',
        ], [
            'form.clauses.max' => 'A document can hold at most 60 clauses.',
            'form.clauses.*.*.max' => 'A clause is too long.',
            'form.items.max' => 'A form can list at most 30 key cards.',
            'form.items.*.*.max' => 'A key card name is too long.',
            'headerFile.image' => 'The header must be an image (JPG or PNG).',
            'footerFile.image' => 'The footer must be an image (JPG or PNG).',
            'headerFile.max' => 'The header image can be at most 4 MB.',
            'footerFile.max' => 'The footer image can be at most 4 MB.',
        ]);

        $data = [...$this->form, 'clauses' => array_values($this->form['clauses']), 'items' => array_values($this->form['items'] ?? [])];
        if ($this->headerFile) {
            $data['header_image'] = $this->headerFile->store(RentOutHandoverGuidelines::IMAGE_DIRECTORY, 'public');
        }
        if ($this->footerFile) {
            $data['footer_image'] = $this->footerFile->store(RentOutHandoverGuidelines::IMAGE_DIRECTORY, 'public');
        }

        // Re-read so the form shows the trimmed, blank-clauses-dropped result.
        $this->fill(['form' => $this->toForm(RentOutHandoverGuidelines::save($this->guideline(), $data))]);
        $this->saved = true;
        $this->reset(['headerFile', 'footerFile']);

        $this->dispatch('success', message: $this->guideline()->label().' saved.');
    }

    public function render()
    {
        $guideline = $this->guideline();

        return view('livewire.settings.rent-out-guidelines', [
            'guideline' => $guideline,
            'documents' => collect(HandoverGuideline::cases())->map(fn (HandoverGuideline $document) => [
                'document' => $document,
                'clauses' => count(RentOutHandoverGuidelines::stored($document)['clauses']),
            ])->all(),
            'hasSample' => RentOutHandoverGuidelines::hasSample($guideline),
            'headerUrl' => $this->previewUrl($this->headerFile, $this->form['header_image']),
            'footerUrl' => $this->previewUrl($this->footerFile, $this->form['footer_image']),
        ]);
    }

    private function guideline(): HandoverGuideline
    {
        return HandoverGuideline::from($this->document);
    }

    private function loadDocument(): void
    {
        $this->saved = RentOutHandoverGuidelines::isSaved($this->guideline());
        $this->form = $this->toForm(RentOutHandoverGuidelines::stored($this->guideline()));

        if ($this->form['clauses'] === []) {
            $this->addClause();
        }
    }

    private function toForm(array $content): array
    {
        $clauses = [];
        foreach ($content['clauses'] as $clause) {
            $clauses[$this->newKey()] = $clause;
        }

        $items = [];
        foreach ($content['items'] as $item) {
            $items[$this->newKey()] = $item;
        }

        return [...$content, 'clauses' => $clauses, 'items' => $items];
    }

    private function previewUrl(mixed $upload, string $storedPath): ?string
    {
        if ($upload && method_exists($upload, 'temporaryUrl')) {
            try {
                return $upload->temporaryUrl();
            } catch (\Throwable) {
                return null;
            }
        }

        return $storedPath !== '' && Storage::disk('public')->exists($storedPath) ? Storage::disk('public')->url($storedPath) : null;
    }

    private function newKey(): string
    {
        return 'c'.Str::random(12);
    }
}
