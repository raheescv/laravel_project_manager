<div class="scx">
    @include('livewire.settings.partials.panel-styles')

    <form wire:submit="save">
        {{-- Card --}}
        <div class="scx-body" x-show="pane === 'card'">
            <div class="sct-pane-head">
                <div>
                    <h6>Card balance &amp; top-ups</h6>
                    <p>Limits that apply to every student's card.</p>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="sc_overdraft_limit">Overdraft limit</label>
                    <input type="number" step="0.01" min="0" id="sc_overdraft_limit" class="form-control" wire:model="overdraft_limit">
                    <div class="form-text">How far below zero a card may go. 0 = none.</div>
                    @error('overdraft_limit')
                        <div class="text-danger small">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-8">
                    <span class="form-label d-block">Online top-up range</span>
                    <div class="input-group">
                        <span class="input-group-text">Min</span>
                        <input type="number" step="0.01" min="1" id="sc_topup_min" class="form-control" wire:model="topup_min" aria-label="Smallest online top-up">
                        <span class="input-group-text">Max</span>
                        <input type="number" step="0.01" min="1" id="sc_topup_max" class="form-control" wire:model="topup_max" aria-label="Largest online top-up">
                    </div>
                    <div class="form-text">The smallest and largest amount a parent can top up at once.</div>
                    @error('topup_min')
                        <div class="text-danger small">{{ $message }}</div>
                    @enderror
                    @error('topup_max')
                        <div class="text-danger small">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        {{-- Parent portal: address, branding and the public registration form --}}
        <div class="scx-body" x-show="pane === 'portal'" x-cloak>
            <style>
                .ppx-divide {
                    margin-top: 1.5rem;
                    padding-top: 1.25rem;
                    border-top: 1px solid var(--scx-line-soft);
                }

                .ppx-photo {
                    position: relative;
                    display: grid;
                    place-items: center;
                    flex: none;
                    width: 220px;
                    aspect-ratio: 16 / 9;
                    overflow: hidden;
                    border: 1px solid var(--bs-border-color);
                    border-radius: .5rem;
                    background: var(--bs-tertiary-bg);
                }

                .ppx-photo img {
                    position: absolute;
                    inset: 0;
                    width: 100%;
                    height: 100%;
                    object-fit: cover;
                }
            </style>
            <div class="sct-pane-head">
                <div>
                    <h6>Parent portal</h6>
                    <p>Where the portal is published, how it looks, and the form new parents register on.</p>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label" for="sc_portal_url">Parent portal address <span class="text-body-secondary fw-normal">(optional)</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa fa-link"></i></span>
                        <input type="url" id="sc_portal_url" class="form-control" wire:model="portal_url" placeholder="https://parents.yourschool.qa" inputmode="url" autocomplete="off">
                    </div>
                    <div class="form-text">Invite emails link here, and parents return here after paying. Empty = the address your provider set up.</div>
                    @error('portal_url')
                        <div class="text-danger small">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-lg-6">
                    <span class="form-label d-block">Portal logo</span>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div class="d-flex align-items-center justify-content-center border rounded-3 bg-white px-3" style="width: 220px; height: 76px;">
                            @if ($portal_logo_file?->isPreviewable() && ! $errors->has('portal_logo_file'))
                                <img src="{{ $portal_logo_file->temporaryUrl() }}" alt="New portal logo" style="max-width: 100%; max-height: 56px; object-fit: contain;">
                            @elseif ($portal_logo)
                                <img src="{{ url('storage/' . $portal_logo) }}" alt="Portal logo" style="max-width: 100%; max-height: 56px; object-fit: contain;">
                            @else
                                <span class="small text-body-secondary text-center">Default logo</span>
                            @endif
                        </div>
                        <div class="d-flex flex-column gap-2">
                            <div class="d-flex flex-wrap gap-2">
                                <label class="btn btn-outline-primary btn-sm mb-0" for="sc_portal_logo_file">
                                    <i class="fa fa-upload me-1"></i>{{ $portal_logo || $portal_logo_file ? 'Replace logo' : 'Upload logo' }}
                                </label>
                                <input type="file" id="sc_portal_logo_file" class="d-none" wire:model="portal_logo_file" accept="image/png,image/jpeg,image/webp">
                                @if ($portal_logo || $portal_logo_file)
                                    <button type="button" class="btn btn-outline-danger btn-sm" wire:click="removePortalLogo"><i class="fa fa-trash-o me-1"></i>Remove</button>
                                @endif
                            </div>
                            <span wire:loading wire:target="portal_logo_file" class="small text-body-secondary"><i class="fa fa-spinner fa-spin me-1"></i>Uploading…</span>
                        </div>
                    </div>
                    <div class="form-text">Shown at the top of every portal page and on each child's card. A wide PNG with a transparent background works best · max 2 MB. Empty = the logo the portal was built with.</div>
                    @error('portal_logo_file')
                        <div class="text-danger small">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-lg-6">
                    <span class="form-label d-block">Registration background</span>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div class="ppx-photo">
                            @if ($registration_photo_file?->isPreviewable() && ! $errors->has('registration_photo_file'))
                                <img src="{{ $registration_photo_file->temporaryUrl() }}" alt="New registration background">
                            @elseif ($registration_photo)
                                <img src="{{ url('storage/' . $registration_photo) }}" alt="Registration background">
                            @else
                                <span class="small text-body-secondary text-center">No photo · plain page</span>
                            @endif
                        </div>
                        <div class="d-flex flex-column gap-2">
                            <div class="d-flex flex-wrap gap-2">
                                <label class="btn btn-outline-primary btn-sm mb-0" for="sc_registration_photo_file">
                                    <i class="fa fa-upload me-1"></i>{{ $registration_photo || $registration_photo_file ? 'Replace photo' : 'Upload photo' }}
                                </label>
                                <input type="file" id="sc_registration_photo_file" class="d-none" wire:model="registration_photo_file" accept="image/png,image/jpeg,image/webp">
                                @if ($registration_photo || $registration_photo_file)
                                    <button type="button" class="btn btn-outline-danger btn-sm" wire:click="removeRegistrationPhoto"><i class="fa fa-trash-o me-1"></i>Remove</button>
                                @endif
                            </div>
                            <span wire:loading wire:target="registration_photo_file" class="small text-body-secondary"><i class="fa fa-spinner fa-spin me-1"></i>Uploading…</span>
                        </div>
                    </div>
                    <div class="form-text">Fills the page behind the registration form. A wide landscape photo (about 1920 × 1080 JPG) works best · max 4 MB. Empty = a plain page with no photo.</div>
                    @error('registration_photo_file')
                        <div class="text-danger small">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <style>
                .rsx-stack {
                    display: flex;
                    flex-direction: column;
                    gap: .85rem;
                    transition: opacity .15s;
                }

                .rsx-stack.is-off {
                    opacity: .5;
                }

                .rsx-card {
                    padding: .95rem 1rem 1rem;
                    border: 1px solid var(--scx-line-soft);
                    border-radius: 14px;
                }

                .rsx-card-head {
                    display: flex;
                    align-items: center;
                    gap: .55rem;
                    margin-bottom: .35rem;
                    font-weight: 700;
                    color: var(--bs-emphasis-color);
                }

                .rsx-card-head .scx-ic {
                    width: 28px;
                    height: 28px;
                    border-radius: 8px;
                    font-size: .8rem;
                }

                .rsx-card-head small {
                    margin-inline-start: auto;
                    font-weight: 500;
                    font-size: .72rem;
                    color: var(--bs-secondary-color);
                }

                .rsx-rule {
                    display: flex;
                    align-items: center;
                    gap: 1rem;
                    padding: .75rem 0;
                }

                .rsx-rule + .rsx-rule {
                    border-top: 1px solid var(--scx-line-soft);
                }

                .rsx-rule-text {
                    flex: 1;
                    min-width: 0;
                }

                .rsx-rule-text b {
                    display: block;
                    font-size: .8rem;
                    font-weight: 600;
                    color: var(--bs-emphasis-color);
                }

                .rsx-rule-text span {
                    font-size: .74rem;
                    color: var(--bs-secondary-color);
                }

                .rsx-seg {
                    display: grid;
                    grid-template-columns: 1fr 1fr;
                    flex: none;
                    width: 15.5rem;
                    padding: 3px;
                    border: 1px solid var(--scx-line-soft);
                    border-radius: 10px;
                    background: var(--bs-tertiary-bg);
                }

                .rsx-seg label {
                    margin: 0;
                    padding: .36rem .5rem;
                    border-radius: 8px;
                    font-size: .74rem;
                    font-weight: 600;
                    text-align: center;
                    white-space: nowrap;
                    color: var(--bs-secondary-color);
                    cursor: pointer;
                    user-select: none;
                    transition: background .15s, color .15s, box-shadow .15s;
                }

                .rsx-seg label:hover {
                    color: var(--bs-emphasis-color);
                }

                .rsx-seg .btn-check:checked + label {
                    background: var(--scx-surface);
                    color: var(--scx-acc);
                    box-shadow: 0 1px 2px rgba(16, 24, 40, .12);
                }

                .rsx-seg .btn-check:focus-visible + label {
                    outline: 2px solid var(--scx-acc);
                    outline-offset: 1px;
                }

                .rsx-flow {
                    display: grid;
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                    gap: .5rem;
                    margin-top: .6rem;
                }

                .rsx-step {
                    --tone: var(--scx-acc);
                    display: flex;
                    gap: .6rem;
                    padding: .7rem .75rem;
                    border-radius: 12px;
                    background: color-mix(in srgb, var(--tone) 7%, transparent);
                }

                .rsx-step.is-wait {
                    --tone: var(--bs-warning);
                }

                .rsx-step.is-done {
                    --tone: var(--bs-success);
                }

                .rsx-step i {
                    display: grid;
                    place-items: center;
                    flex: none;
                    width: 26px;
                    height: 26px;
                    border-radius: 50%;
                    background: color-mix(in srgb, var(--tone) 16%, transparent);
                    color: var(--tone);
                    font-size: .75rem;
                }

                .rsx-step b {
                    display: block;
                    font-size: .78rem;
                    color: var(--bs-emphasis-color);
                }

                .rsx-step span {
                    font-size: .72rem;
                    color: var(--bs-secondary-color);
                }

                .rsx-note {
                    display: flex;
                    gap: .45rem;
                    margin-top: .6rem;
                    font-size: .72rem;
                    color: var(--bs-secondary-color);
                }

                .rsx-schools {
                    display: flex;
                    flex-wrap: wrap;
                    align-content: flex-start;
                    gap: .35rem;
                    min-height: 9.5rem;
                    padding: .6rem;
                    border: 1px solid var(--scx-line);
                    border-radius: var(--bs-border-radius);
                }

                @media (max-width: 767.98px) {
                    .rsx-rule {
                        flex-wrap: wrap;
                    }

                    .rsx-seg {
                        width: 100%;
                    }

                    .rsx-flow {
                        grid-template-columns: 1fr;
                    }
                }
            </style>
            @php
                $autoApprove = (bool) $registration_auto_approve;
                $passwordOnForm = (bool) $registration_password_on_form;
                $registrationRules = [
                    [
                        'model' => 'registration_auto_approve', 'icon' => 'fa-check-square-o', 'title' => 'Approval of new families',
                        'on' => 'Automatic', 'off' => 'Office review',
                        'on_text' => "A new parent's children are added as soon as the form is sent.",
                        'off_text' => 'Every form waits under Students → Registrations until you approve it.',
                    ],
                    [
                        'model' => 'registration_password_on_form', 'icon' => 'fa-key', 'title' => 'Parent portal password',
                        'on' => 'Set on the form', 'off' => 'Email a link',
                        'on_text' => 'The parent chooses a password while registering. No email is needed.',
                        'off_text' => 'After approval, the parent is emailed a link to set their password.',
                    ],
                    [
                        'model' => 'registration_parent_qid_required', 'icon' => 'fa-user', 'title' => "Parent's QID",
                        'on' => 'Required', 'off' => 'Optional',
                        'on_text' => 'The parent must enter their 11-digit QID.',
                        'off_text' => 'The parent may leave their QID blank.',
                    ],
                    [
                        'model' => 'registration_qid_required', 'icon' => 'fa-child', 'title' => "Student's QID",
                        'on' => 'Required', 'off' => 'Optional',
                        'on_text' => "An 11-digit QID is needed for each child.",
                        'off_text' => "A child's QID may be left blank.",
                    ],
                ];
            @endphp

            <div class="sct-pane-head ppx-divide">
                <div>
                    <h6>Public registration page</h6>
                    <p>Parents register their children from the parent portal, without signing in.</p>
                </div>
                <label class="form-switch scx-switch" for="sc_registration_enabled">
                    {{ $registration_enabled ? 'Open' : 'Closed' }}
                    <input class="form-check-input" type="checkbox" role="switch" id="sc_registration_enabled" wire:model.live="registration_enabled">
                </label>
            </div>

            <div @class(['rsx-stack', 'is-off' => ! $registration_enabled])>
                <section class="rsx-card">
                    <div class="rsx-card-head">
                        <span class="scx-ic"><i class="fa fa-sliders"></i></span>
                        Registration rules
                    </div>
                    @foreach ($registrationRules as $rule)
                        <div class="rsx-rule">
                            <div class="rsx-rule-text">
                                <b>{{ $rule['title'] }}</b>
                                <span>{{ $this->{$rule['model']} ? $rule['on_text'] : $rule['off_text'] }}</span>
                            </div>
                            <div class="rsx-seg" role="radiogroup" aria-label="{{ $rule['title'] }}">
                                <input type="radio" class="btn-check" id="sc_{{ $rule['model'] }}_on" value="1" wire:model.live="{{ $rule['model'] }}" autocomplete="off">
                                <label for="sc_{{ $rule['model'] }}_on">{{ $rule['on'] }}</label>
                                <input type="radio" class="btn-check" id="sc_{{ $rule['model'] }}_off" value="0" wire:model.live="{{ $rule['model'] }}" autocomplete="off">
                                <label for="sc_{{ $rule['model'] }}_off">{{ $rule['off'] }}</label>
                            </div>
                        </div>
                    @endforeach
                    <div class="rsx-note">
                        <i class="fa fa-info-circle mt-1"></i>
                        <span>An optional QID can be left blank, but one that is entered must have 11 digits.</span>
                    </div>
                </section>

                <section class="rsx-card">
                    <div class="rsx-card-head">
                        <span class="scx-ic"><i class="fa fa-road"></i></span>
                        What happens after a new parent submits
                        <small>Updates as you change the rules</small>
                    </div>
                    <div class="rsx-flow">
                        <div class="rsx-step">
                            <i class="fa fa-pencil"></i>
                            <div>
                                <b>1. Fills in the form</b>
                                <span>School, parent details{{ $passwordOnForm ? ', a password' : '' }} and each child.</span>
                            </div>
                        </div>
                        <div @class(['rsx-step', 'is-done' => $autoApprove, 'is-wait' => ! $autoApprove])>
                            <i @class(['fa', 'fa-check' => $autoApprove, 'fa-clock-o' => ! $autoApprove])></i>
                            <div>
                                <b>2. {{ $autoApprove ? 'Added at once' : 'Waits for the office' }}</b>
                                <span>{{ $autoApprove ? 'The children appear on the parent portal straight away.' : 'You approve or reject it under Students → Registrations.' }}</span>
                            </div>
                        </div>
                        <div class="rsx-step is-done">
                            <i @class(['fa', 'fa-sign-in' => $passwordOnForm, 'fa-envelope' => ! $passwordOnForm])></i>
                            <div>
                                <b>3. {{ $passwordOnForm ? ($autoApprove ? 'Signed straight in' : 'Signs in after approval') : 'Gets a password link' }}</b>
                                <span>
                                    @if ($passwordOnForm)
                                        With their mobile number and the password they chose.
                                    @else
                                        An email {{ $autoApprove ? 'right away' : 'once you approve' }}, to set the portal password.
                                    @endif
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="rsx-note">
                        <i class="fa fa-shield mt-1"></i>
                        <span>A form that uses the mobile number of a parent you already have always waits for the office, and never changes that parent's password, so nobody can add a child to another family.</span>
                    </div>
                </section>

                <section class="rsx-card">
                    <div class="rsx-card-head">
                        <span class="scx-ic"><i class="fa fa-list-ul"></i></span>
                        Form choices
                    </div>
                    <div class="row g-3 mt-0">
                        <div class="col-md-6">
                            <span class="form-label d-block">Schools</span>
                            <div class="rsx-schools">
                                @forelse ($registrationBranches as $branch)
                                    <span class="badge bg-body-tertiary text-body border fw-semibold py-2 px-2"><i class="fa fa-building-o me-1"></i>{{ $branch->name }}</span>
                                @empty
                                    <span class="text-body-secondary small">No branch is on the showcase yet, so the page offers no school.</span>
                                @endforelse
                            </div>
                            <div class="form-text">The branches shown on the showcase (Settings → Branches). A child belongs to the branch the parent picks, and their pre-orders are sold there.</div>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="sc_registration_classes">Grades</label>
                            <textarea id="sc_registration_classes" class="form-control" rows="7" wire:model="registration_classes"></textarea>
                            <div class="form-text">One per line, e.g. KG1, 1, 2.</div>
                            @error('registration_classes')
                                <div class="text-danger small">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="sc_registration_divisions">Classes</label>
                            <textarea id="sc_registration_divisions" class="form-control" rows="7" wire:model="registration_divisions"></textarea>
                            <div class="form-text">One per line, e.g. A, B, C.</div>
                            @error('registration_divisions')
                                <div class="text-danger small">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </section>
            </div>
        </div>

        {{-- Canteen pre-orders --}}
        <div class="scx-body" x-show="pane === 'canteen'" x-cloak>
            <div class="sct-pane-head">
                <div>
                    <h6>Canteen pre-orders</h6>
                    <p>Parents order and pay in the portal: each order becomes a completed sale dated the day it is served, paid from the student card (a parent who picks bank card tops the card up for it first). Weekly orders are paid day by day when each day's orders close. A tap at the till is always a new sale.</p>
                </div>
                <label class="form-switch scx-switch" for="sc_pre_orders_enabled">
                    {{ $pre_orders_enabled ? 'On' : 'Off' }}
                    <input class="form-check-input" type="checkbox" role="switch" id="sc_pre_orders_enabled" wire:model.live="pre_orders_enabled">
                </label>
            </div>
            <style>
                .cnx-grid {
                    display: grid;
                    grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
                    gap: .85rem;
                    transition: opacity .15s;
                }

                .cnx-grid.is-off {
                    opacity: .5;
                }

                .cnx-card.is-wide {
                    grid-column: 1 / -1;
                }

                .cnx-card {
                    padding: .95rem 1rem 1rem;
                    border: 1px solid var(--scx-line-soft);
                    border-radius: 14px;
                }

                .cnx-card-head {
                    display: flex;
                    align-items: center;
                    gap: .55rem;
                    margin-bottom: .85rem;
                    font-weight: 700;
                    color: var(--bs-emphasis-color);
                }

                .cnx-card-head .scx-ic {
                    width: 28px;
                    height: 28px;
                    border-radius: 8px;
                    font-size: .8rem;
                }

                .cnx-days {
                    display: grid;
                    grid-template-columns: repeat(7, minmax(0, 1fr));
                    gap: .3rem;
                }

                .cnx-day {
                    display: grid;
                    place-items: center;
                    margin: 0;
                    padding: .45rem 0;
                    border: 1px solid var(--scx-line);
                    border-radius: 10px;
                    font-size: .74rem;
                    font-weight: 600;
                    color: var(--bs-secondary-color);
                    cursor: pointer;
                    user-select: none;
                    transition: background .15s, color .15s, border-color .15s;
                }

                .cnx-day:hover {
                    border-color: var(--scx-acc);
                }

                .btn-check:checked + .cnx-day {
                    border-color: color-mix(in srgb, var(--scx-acc) 45%, transparent);
                    background: var(--scx-acc-soft);
                    color: var(--scx-acc);
                }

                .btn-check:focus-visible + .cnx-day {
                    outline: 2px solid var(--scx-acc);
                    outline-offset: 1px;
                }

                .cnx-presets {
                    display: flex;
                    flex-wrap: wrap;
                    gap: .25rem .75rem;
                    margin-top: .45rem;
                }

                .cnx-presets button {
                    padding: 0;
                    border: 0;
                    background: none;
                    font-size: .72rem;
                    font-weight: 600;
                    color: var(--scx-acc);
                }

                .cnx-presets button:hover {
                    text-decoration: underline;
                }

                .cnx-card .ts-wrapper.multi .ts-control {
                    min-height: 2.6rem;
                    padding: .35rem .45rem;
                    border-radius: 12px;
                    box-shadow: none;
                }

                .cnx-card .ts-wrapper.multi .ts-control > .item,
                .cnx-card .ts-wrapper.multi.has-items .ts-control > .item {
                    margin: 2px;
                    padding: .12rem 0 .12rem .6rem;
                    border: 0;
                    border-radius: 999px;
                    background: var(--scx-acc-soft);
                    color: var(--scx-acc);
                    font-size: .74rem;
                    font-weight: 600;
                }

                .cnx-card .ts-wrapper.plugin-remove_button .item .remove {
                    margin-inline-start: .25rem;
                    padding: 0 .5rem;
                    border: 0 !important;
                    border-radius: 0 999px 999px 0;
                    color: inherit;
                    opacity: .6;
                }

                .cnx-card .ts-wrapper.plugin-remove_button .item .remove:hover {
                    background: transparent;
                    opacity: 1;
                }

                .cnx-card .ts-control input {
                    font-size: .8rem;
                }

                @media (max-width: 991.98px) {
                    .cnx-grid {
                        grid-template-columns: 1fr;
                    }
                }
            </style>

            <div class="cnx-grid {{ $pre_orders_enabled ? '' : 'is-off' }}">
                <div class="cnx-card">
                    <div class="cnx-card-head">
                        <span class="scx-ic" style="--tone:#2f6fd6"><i class="fa fa-calendar"></i></span>
                        When parents can order
                    </div>

                    <span class="form-label d-block">Open days</span>
                    <div class="cnx-days">
                        @foreach ($weekdays as $value => $label)
                            <input type="checkbox" class="btn-check" id="sc_day_{{ $value }}" value="{{ $value }}" wire:model="school_days" autocomplete="off">
                            <label class="cnx-day" for="sc_day_{{ $value }}">{{ $label }}</label>
                        @endforeach
                    </div>
                    <div class="cnx-presets">
                        <button type="button" x-on:click="$wire.set('school_days', ['7', '1', '2', '3', '4'])">Sun – Thu</button>
                        <button type="button" x-on:click="$wire.set('school_days', ['1', '2', '3', '4', '5'])">Mon – Fri</button>
                        <button type="button" x-on:click="$wire.set('school_days', ['7', '1', '2', '3', '4', '5', '6'])">Every day</button>
                    </div>
                    @error('school_days')
                        <div class="text-danger small mt-1">{{ $message }}</div>
                    @enderror

                    <label class="form-label mt-3" for="sc_pre_order_cutoff">Order cut-off time</label>
                    <input type="time" id="sc_pre_order_cutoff" class="form-control" wire:model.live="pre_order_cutoff">
                    <div class="cnx-days mt-2" style="grid-template-columns: repeat(2, minmax(0, 1fr));" role="radiogroup" aria-label="Cut-off day">
                        <input type="radio" class="btn-check" id="sc_cutoff_same" value="0" wire:model.live="pre_order_cutoff_day_before" autocomplete="off">
                        <label class="cnx-day" for="sc_cutoff_same">On the day</label>
                        <input type="radio" class="btn-check" id="sc_cutoff_before" value="1" wire:model.live="pre_order_cutoff_day_before" autocomplete="off">
                        <label class="cnx-day" for="sc_cutoff_before">The day before</label>
                    </div>
                    <div class="form-text">
                        @if ($pre_order_cutoff_day_before === '1')
                            Orders for a day close at {{ $pre_order_cutoff }} the evening before. Sunday's orders close on Saturday.
                        @else
                            Orders for a day close at {{ $pre_order_cutoff }} on that day.
                        @endif
                    </div>
                    @error('pre_order_cutoff')
                        <div class="text-danger small">{{ $message }}</div>
                    @enderror

                    <label class="form-label mt-3" for="sc_pre_order_report_time">Email the daily report at</label>
                    <input type="time" id="sc_pre_order_report_time" class="form-control" wire:model.live="pre_order_report_time">
                    <div class="form-text">
                        Each school day at {{ $pre_order_report_time ?: 'the cut-off time' }}, employees with <b>Pre-order report email</b> switched on in their profile get one email per assigned branch with that branch's orders and Excel report. Leave empty to send it the moment orders close.
                        @if ($reportRecipients)
                            Sent to: {{ implode(', ', $reportRecipients) }}.
                        @else
                            <span class="text-warning">No employee has it switched on yet.</span>
                        @endif
                        <br>
                        The <b>New card report email</b> (yesterday's registrations that still need a card) goes out every day at the same time.
                        @if ($cardReportRecipients)
                            Sent to: {{ implode(', ', $cardReportRecipients) }}.
                        @else
                            <span class="text-warning">No one has it switched on yet.</span>
                        @endif
                    </div>
                    @error('pre_order_report_time')
                        <div class="text-danger small">{{ $message }}</div>
                    @enderror
                </div>

                <div class="cnx-card">
                    <div class="cnx-card-head">
                        <span class="scx-ic" style="--tone:#e0672a"><i class="fa fa-cutlery"></i></span>
                        Pre-order menu
                    </div>
                    <label class="form-label" for="sc_pre_order_categories">Categories parents can order from</label>
                    <div wire:ignore>
                        <select id="sc_pre_order_categories" multiple data-pre-order-categories placeholder="Search categories…">
                            @foreach ($categories as $id => $name)
                                <option value="{{ $id }}" @selected(in_array((string) $id, $pre_order_category_ids, true))>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-text">Parents see the selling products in these categories, at their current price.</div>
                    @error('pre_order_category_ids')
                        <div class="text-danger small">{{ $message }}</div>
                    @enderror

                    <div class="row g-2 mt-2">
                        <div class="col-sm-6">
                            <label class="form-label" for="sc_pre_order_branch">Branch for students without one</label>
                            <select id="sc_pre_order_branch" class="form-select" wire:model="pre_order_branch_id">
                                <option value="">First branch ({{ $branches->sortBy('id')->first()?->name ?? 'none yet' }})</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">A student's pre-orders are sold at their own branch (the school picked when registering). This one is used when a student has none.</div>
                            @error('pre_order_branch_id')
                                <div class="text-danger small">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="sc_pre_order_user">Record them as</label>
                            <select id="sc_pre_order_user" class="form-select" wire:model="pre_order_user_id">
                                <option value="">The System user</option>
                                @foreach ($users as $user)
                                    <option value="{{ $user->id }}">{{ $user->name }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Shown as the cashier on pre-order sales.</div>
                            @error('pre_order_user_id')
                                <div class="text-danger small">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="cnx-card is-wide">
                    <div class="cnx-card-head">
                        <span class="scx-ic" style="--tone:#5b6b8c"><i class="fa fa-file-text-o"></i></span>
                        Terms for parents
                    </div>
                    <x-rich-text-editor wire:model="pre_order_terms" label="Terms and conditions" :height="280" />
                    <div class="form-text">Shown to parents every time they sign in to the parent portal; they agree to them before they continue. Leave empty to show no terms; Meals then shows a short reminder of the order and cancellation times instead.</div>
                    @error('pre_order_terms')
                        <div class="text-danger small">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        @php
            $cardErrors = $errors->hasAny(['overdraft_limit', 'topup_min', 'topup_max']);
            $portalErrors = $errors->hasAny(['portal_url', 'portal_logo_file', 'registration_photo_file', 'registration_classes', 'registration_divisions']);
            $canteenErrors = $errors->hasAny(['school_days', 'school_days.*', 'pre_order_cutoff', 'pre_order_cutoff_day_before', 'pre_order_report_time', 'pre_order_category_ids', 'pre_order_category_ids.*', 'pre_order_branch_id', 'pre_order_user_id', 'pre_order_terms']);
        @endphp
        <div class="scx-foot" x-show="pane === 'card' || pane === 'portal' || pane === 'canteen'">
            @if ($cardErrors)
                <button type="button" class="btn btn-link btn-sm text-danger p-0 me-auto" x-show="pane !== 'card'" x-on:click="pane = 'card'"><i class="fa fa-exclamation-circle me-1"></i>Fix Card</button>
            @endif
            @if ($portalErrors)
                <button type="button" class="btn btn-link btn-sm text-danger p-0 me-auto" x-show="pane !== 'portal'" x-on:click="pane = 'portal'"><i class="fa fa-exclamation-circle me-1"></i>Fix Parent Portal</button>
            @endif
            @if ($canteenErrors)
                <button type="button" class="btn btn-link btn-sm text-danger p-0 me-auto" x-show="pane !== 'canteen'" x-on:click="pane = 'canteen'"><i class="fa fa-exclamation-circle me-1"></i>Fix Canteen</button>
            @endif
            <span class="scx-foot-note">Card, Parent Portal and Canteen save together.</span>
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save"><i class="fa fa-save me-1"></i> Save</span>
                <span wire:loading wire:target="save"><i class="fa fa-spinner fa-spin me-1"></i> Saving…</span>
            </button>
        </div>
    </form>

    @script
        <script>
            (() => {
                const el = $wire.$el.querySelector('[data-pre-order-categories]');
                if (!el || el.tomselect || typeof TomSelect === 'undefined') return;
                new TomSelect(el, {
                    plugins: ['remove_button'],
                    maxOptions: null,
                    onChange(value) {
                        $wire.$set('pre_order_category_ids', value || [], false);
                    },
                });
            })()
        </script>
    @endscript
</div>
