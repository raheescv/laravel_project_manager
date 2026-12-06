{{-- Rent Out Settings → Handover Guidelines: the fixed documents an owner signs at a sale's
     hand-over. Opened from the Building Rules / Key Handover Form buttons on a
     booking's Checklist tab; the owner signs at the end of the document. --}}
{{-- Sits inside the Rent Out Settings form: Enter in a field must not submit that form. --}}
<div class="rgx" x-on:keydown.enter="if ($event.target.tagName !== 'TEXTAREA') $event.preventDefault()">
    <style>
        .rgx .rgx-switch {
            display: inline-flex;
            gap: .25rem;
            padding: .25rem;
            border-radius: 12px;
            background: var(--bs-tertiary-bg, #f1f3f5);
        }

        .rgx .rgx-switch button {
            border: 0;
            border-radius: 9px;
            padding: .45rem .9rem;
            background: transparent;
            color: var(--bs-secondary-color);
            font-size: .82rem;
            font-weight: 600;
        }

        .rgx .rgx-switch button.on {
            background: var(--bs-body-bg, #fff);
            color: var(--bs-primary);
            box-shadow: 0 1px 3px rgba(0, 0, 0, .08);
        }

        .rgx .rgx-switch .n {
            margin-left: .35rem;
            font-size: .7rem;
            font-weight: 500;
            opacity: .75;
        }

        .rgx .rgx-label {
            display: block;
            font-size: .68rem;
            font-weight: 700;
            letter-spacing: .06em;
            text-transform: uppercase;
            color: var(--bs-secondary-color);
            margin-bottom: .25rem;
        }

        .rgx .rgx-art {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 90px;
            padding: .5rem;
            border: 1px dashed var(--bs-border-color);
            border-radius: 10px;
            background: var(--bs-tertiary-bg, #f8f9fa);
        }

        .rgx .rgx-art img {
            max-width: 100%;
            max-height: 120px;
        }

        .rgx .rgx-clause {
            border: 1px solid var(--bs-border-color);
            border-radius: 12px;
            padding: .75rem .85rem;
            background: var(--bs-body-bg);
        }

        .rgx .rgx-clause + .rgx-clause {
            margin-top: .6rem;
        }

        .rgx .rgx-clause.has-section {
            border-left: 4px solid var(--bs-primary);
        }

        .rgx .rgx-no {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 30px;
            height: 24px;
            padding: 0 .4rem;
            border-radius: 6px;
            background: var(--bs-primary);
            color: #fff;
            font-size: .72rem;
            font-weight: 700;
        }

        .rgx textarea {
            resize: vertical;
        }

        .rgx .rgx-clause.is-hl {
            background: #fbf8ef;
        }
    </style>

    <div>
        <div>
            {{-- Which document is open; saved separately from the rest of Rent Out Settings --}}
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div class="rgx-switch" role="tablist">
                    @foreach ($documents as $item)
                        <button type="button" role="tab" @class(['on' => $item['document'] === $guideline])
                            wire:click="switchDocument('{{ $item['document']->value }}')"
                            wire:confirm="Switch document? Unsaved changes to {{ $guideline->label() }} will be lost.">
                            <i class="fa {{ $item['document']->icon() }} me-1"></i>{{ $item['document']->label() }}
                            <span class="n">{{ $item['clauses'] }}</span>
                        </button>
                    @endforeach
                </div>
                <span class="small text-body-secondary"><i class="fa fa-info-circle me-1"></i>Saved with its own button below, not with "Save changes".</span>
            </div>

            @unless ($saved)
                @if ($hasSample)
                    <div class="alert alert-info d-flex align-items-center gap-2 small py-2">
                        <i class="fa fa-info-circle"></i>
                        <span>
                            <strong>{{ $guideline->label() }}</strong> is filled in from the standard sheet and already in use on the Checklist tab.
                            Edit anything below and press <strong>Save</strong> to keep your own copy.
                        </span>
                    </div>
                @else
                    <div class="alert alert-warning d-flex align-items-center gap-2 small py-2">
                        <i class="fa fa-exclamation-triangle"></i>
                        <span><strong>{{ $guideline->label() }}</strong> is not set up yet, so its button on the Checklist tab is disabled. Add the points below and press <strong>Save</strong>.</span>
                    </div>
                @endif
            @endunless

            {{-- Document: title, cover line, artwork --}}
            <div class="card shadow-none border rounded-3 p-3 mb-3">
                <div class="fw-semibold small mb-2"><i class="fa fa-file-text-o me-1"></i> Document</div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="rgx-label">Title (English)</label>
                        <input type="text" class="form-control form-control-sm" wire:model="form.title_en" placeholder="Building Rules, Regulations">
                    </div>
                    <div class="col-md-6">
                        <label class="rgx-label">Title (Arabic)</label>
                        <input type="text" class="form-control form-control-sm" dir="rtl" wire:model="form.title_ar" placeholder="لائحة أنظمة وتعليمات المبنى">
                    </div>
                    <div class="col-md-6">
                        <label class="rgx-label">{{ $guideline->isKeyForm() ? 'Letterhead lines (English)' : 'Cover line (English)' }}</label>
                        <textarea class="form-control form-control-sm" rows="{{ $guideline->isKeyForm() ? 3 : 2 }}" wire:model="form.subtitle_en"
                            placeholder="{{ $guideline->isKeyForm() ? 'COMPANY&#10;PROJECT&#10;CITY · COUNTRY' : 'Project • City&#10;Version 1.0 | Owner handover copy' }}"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="rgx-label">{{ $guideline->isKeyForm() ? 'Letterhead lines (Arabic)' : 'Cover line (Arabic)' }}</label>
                        <textarea class="form-control form-control-sm" rows="{{ $guideline->isKeyForm() ? 3 : 2 }}" dir="rtl" wire:model="form.subtitle_ar"></textarea>
                    </div>
                    @if ($guideline->isKeyForm())
                        <div class="col-12 form-text mt-1">
                            <i class="fa fa-info-circle me-1"></i>Used only when there is no header artwork: one line each in the gold letterhead band beside the company logo; the last line prints small.
                        </div>
                    @endif

                    @foreach (['header_image' => ['headerFile', 'Header artwork', 'Repeats at the top of every PDF page — a full-width banner (title, logo, ribbon).'], 'footer_image' => ['footerFile', 'Footer artwork', 'Repeats at the foot of every page. The page number prints under it on the right, and the owner\'s signature beside an "Owner initials" caption once signed.']] as $slot => [$fileProperty, $label, $hint])
                        @php $previewUrl = $slot === 'header_image' ? $headerUrl : $footerUrl; @endphp
                        <div class="col-md-6">
                            <label class="rgx-label">{{ $label }}</label>
                            <div class="rgx-art mb-2">
                                @if ($previewUrl)
                                    <img src="{{ $previewUrl }}" alt="{{ $label }}">
                                @else
                                    <span class="text-body-secondary small"><i class="fa fa-picture-o me-1"></i>{{ $guideline->isKeyForm() ? ($slot === 'header_image' ? 'None — the gold letterhead band and title print instead' : 'None — the footnote and page number print instead') : 'None — a plain title prints instead' }}</span>
                                @endif
                            </div>
                            <div class="d-flex gap-2 align-items-center">
                                <input type="file" class="form-control form-control-sm" accept="image/png,image/jpeg" wire:model="{{ $fileProperty }}">
                                @if ($previewUrl)
                                    <button type="button" class="btn btn-sm btn-outline-danger" wire:click="removeImage('{{ $slot }}')" title="Remove">
                                        <i class="fa fa-trash"></i>
                                    </button>
                                @endif
                            </div>
                            <div wire:loading wire:target="{{ $fileProperty }}" class="small text-body-secondary mt-1"><i class="fa fa-spinner fa-spin me-1"></i>Uploading…</div>
                            @error($fileProperty) <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                            <div class="form-text">{{ $hint }}</div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Clauses --}}
            <div class="card shadow-none border rounded-3 p-3 mb-3">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                    <div class="fw-semibold small"><i class="fa fa-list-ol me-1"></i> Points <span class="text-body-secondary fw-normal">· {{ count($form['clauses']) }}</span></div>
                    <div class="d-flex gap-1 flex-wrap">
                        @if ($hasSample)
                            <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="loadSample"
                                wire:confirm="Replace the wording in this form with the standard sample? Nothing is saved until you press Save.">
                                <i class="fa fa-magic me-1"></i> Load sample
                            </button>
                        @endif
                        <button type="button" class="btn btn-sm btn-outline-primary" wire:click="addClause">
                            <i class="fa fa-plus me-1"></i> Add point
                        </button>
                    </div>
                </div>
                @error('form.clauses') <div class="text-danger small mb-2">{{ $message }}</div> @enderror

                @foreach ($form['clauses'] as $key => $clause)
                    <div @class(['rgx-clause', 'has-section' => filled($clause['section_en']) || filled($clause['section_ar']), 'is-hl' => $guideline->isKeyForm() && ($clause['highlight'] ?? false)]) wire:key="guideline-clause-{{ $key }}">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span class="rgx-no">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                            <span class="small text-body-secondary text-truncate">{{ $clause['title_en'] ?: 'New point' }}</span>
                            <div class="ms-auto d-flex gap-1 align-items-center">
                                @if ($guideline->isKeyForm())
                                    <div class="form-check form-switch small mb-0 me-2" title="Tint this point to draw attention to it">
                                        <input class="form-check-input" type="checkbox" role="switch" id="hl-{{ $key }}" wire:model.live="form.clauses.{{ $key }}.highlight">
                                        <label class="form-check-label" for="hl-{{ $key }}">Highlight</label>
                                    </div>
                                @endif
                                <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="moveClause('{{ $key }}', -1)" @disabled($loop->first) title="Move up">
                                    <i class="fa fa-arrow-up"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="moveClause('{{ $key }}', 1)" @disabled($loop->last) title="Move down">
                                    <i class="fa fa-arrow-down"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger" wire:click="removeClause('{{ $key }}')" title="Remove">
                                    <i class="fa fa-trash"></i>
                                </button>
                            </div>
                        </div>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="rgx-label">New section from here (optional)</label>
                                <input type="text" class="form-control form-control-sm" wire:model="form.clauses.{{ $key }}.section_en" placeholder="e.g. Safety & balcony protection">
                            </div>
                            <div class="col-md-6">
                                <label class="rgx-label">&nbsp;</label>
                                <input type="text" class="form-control form-control-sm" dir="rtl" wire:model="form.clauses.{{ $key }}.section_ar" placeholder="مثال: السلامة وحماية الشرفات">
                            </div>
                            <div class="col-md-6">
                                <label class="rgx-label">English</label>
                                <input type="text" class="form-control form-control-sm mb-2" wire:model="form.clauses.{{ $key }}.title_en" placeholder="Heading">
                                <textarea class="form-control form-control-sm" rows="4" wire:model="form.clauses.{{ $key }}.body_en" placeholder="Text in English…"></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="rgx-label text-end">العربية</label>
                                <input type="text" class="form-control form-control-sm mb-2" dir="rtl" wire:model="form.clauses.{{ $key }}.title_ar" placeholder="العنوان">
                                <textarea class="form-control form-control-sm" rows="4" dir="rtl" wire:model="form.clauses.{{ $key }}.body_ar" placeholder="النص بالعربية…"></textarea>
                            </div>
                        </div>
                        @error("form.clauses.{$key}.*") <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                    </div>
                @endforeach
                <div class="form-text">
                    @if ($guideline->isKeyForm())
                        <i class="fa fa-info-circle me-1"></i>Points are numbered from their position and print under "04 | Terms and acknowledgment" — the first point's section names that bar.
                        Wrap words in <code>**double stars**</code> to print them bold. A point left completely empty is dropped on save.
                    @else
                        <i class="fa fa-info-circle me-1"></i>Points are numbered from their position. Naming a section starts a new section band, which opens a new page in the PDF.
                        Wrap words in <code>**double stars**</code> to print them bold. A point left completely empty is dropped on save.
                    @endif
                </div>
            </div>

            @if ($guideline->isKeyForm())
                {{-- Key cards every booking starts with; quantities and references are filled in on the booking --}}
                <div class="card shadow-none border rounded-3 p-3 mb-3">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <div class="fw-semibold small"><i class="fa fa-key me-1"></i> Key cards <span class="text-body-secondary fw-normal">· {{ count($form['items'] ?? []) }}</span></div>
                        <button type="button" class="btn btn-sm btn-outline-primary" wire:click="addItem">
                            <i class="fa fa-plus me-1"></i> Add key / card
                        </button>
                    </div>
                    @error('form.items') <div class="text-danger small mb-2">{{ $message }}</div> @enderror
                    @foreach ($form['items'] ?? [] as $key => $item)
                        <div class="row g-2 align-items-center mb-2" wire:key="guideline-item-{{ $key }}">
                            <div class="col">
                                <input type="text" class="form-control form-control-sm" wire:model="form.items.{{ $key }}.item_en" placeholder="e.g. Apartment key card">
                            </div>
                            <div class="col">
                                <input type="text" class="form-control form-control-sm" dir="rtl" wire:model="form.items.{{ $key }}.item_ar" placeholder="بطاقة دخول الوحدة">
                            </div>
                            <div class="col-auto">
                                <button type="button" class="btn btn-sm btn-outline-danger" wire:click="removeItem('{{ $key }}')" title="Remove"><i class="fa fa-trash"></i></button>
                            </div>
                            @error("form.items.{$key}.*") <div class="col-12 text-danger small">{{ $message }}</div> @enderror
                        </div>
                    @endforeach
                    <div class="form-text"><i class="fa fa-info-circle me-1"></i>Listed on every booking's form under "03 | Key cards received"; the quantity and card numbers are filled in on the booking at the hand-over.</div>
                </div>
            @endif

            {{-- Acknowledgment the owner signs, and the footnote under it --}}
            <div class="card shadow-none border rounded-3 p-3 mb-3">
                <div class="fw-semibold small mb-2"><i class="fa fa-pencil-square-o me-1"></i> Acknowledgment &amp; signature</div>
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="rgx-label">Acknowledgment (English)</label>
                        <textarea class="form-control form-control-sm" rows="5" wire:model="form.acknowledgment_en" placeholder="I acknowledge receipt of this document…"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="rgx-label text-end">الإقرار (العربية)</label>
                        <textarea class="form-control form-control-sm" rows="5" dir="rtl" wire:model="form.acknowledgment_ar"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="rgx-label">Footnote (English)</label>
                        <input type="text" class="form-control form-control-sm" wire:model="form.footnote_en" placeholder="Legal reference: …">
                    </div>
                    <div class="col-md-6">
                        <label class="rgx-label text-end">الحاشية (العربية)</label>
                        <input type="text" class="form-control form-control-sm" dir="rtl" wire:model="form.footnote_ar">
                    </div>
                </div>
                <div class="form-text">
                    @if ($guideline->isKeyForm())
                        <i class="fa fa-info-circle me-1"></i>The acknowledgment is optional here — it prints after the points. The footnote prints at the foot of every page (company | record) when there is no footer artwork.
                        The handover representative and the owner both sign under "05 | Signatures".
                    @else
                        <i class="fa fa-info-circle me-1"></i>The owner's digital signature and the date print under the acknowledgment.
                    @endif
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="button" class="btn btn-primary rounded-pill px-4" wire:click="save" wire:loading.attr="disabled" wire:target="save,headerFile,footerFile">
                    <span wire:loading.remove wire:target="save"><i class="fa fa-check me-1"></i>Save {{ $guideline->label() }}</span>
                    <span wire:loading wire:target="save"><i class="fa fa-spinner fa-spin me-1"></i>Saving…</span>
                </button>
            </div>
        </div>
    </div>
</div>
