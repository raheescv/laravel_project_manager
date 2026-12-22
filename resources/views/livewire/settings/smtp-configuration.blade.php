@php
    $smtpStatus = match (true) {
        ! $enabled => ['class' => 'is-off', 'text' => 'Using default server'],
        default => ['class' => 'is-live', 'text' => 'On'],
    };
@endphp

<div class="scx">
    @include('livewire.settings.partials.panel-styles')

    <form wire:submit="save" class="scx-section">
        <div class="scx-head flex-wrap">
            <span class="scx-ic"><i class="fa fa-envelope"></i></span>
            <div class="flex-grow-1" style="min-width: 12rem;">
                <h6>Outgoing mail server <span class="scx-pill {{ $smtpStatus['class'] }}">{{ $smtpStatus['text'] }}</span></h6>
                <p>Send this workspace's emails from your own mailbox — appointment emails, invites, summaries and notifications.</p>
            </div>
            <label class="form-switch scx-switch scx-head-end" for="smtp_enabled">
                Use my own server
                <input class="form-check-input" type="checkbox" role="switch" id="smtp_enabled" wire:model.live="enabled">
            </label>
        </div>

        <div class="scx-body">
            <div class="scx-note mb-3 small">
                <i class="fa fa-info-circle"></i>
                <span>Your email provider gives you these details (look for "SMTP settings"). For Gmail or Microsoft 365 use an app password, not your normal sign-in password. While switched off, emails go out through the default server.</span>
            </div>

            <div class="scx-sub">Server</div>
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="smtp_host">SMTP server</label>
                    <input type="text" id="smtp_host" class="form-control" wire:model="host" spellcheck="false" autocomplete="off" placeholder="smtp.office365.com">
                    @error('host') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="smtp_port">Port</label>
                    <input type="number" id="smtp_port" class="form-control" wire:model="port" min="1" max="65535" placeholder="587">
                    @error('port') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label" for="smtp_encryption">Security</label>
                    <select id="smtp_encryption" class="form-select" wire:model="encryption">
                        @foreach ($encryptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">STARTTLS on port 587, SSL / TLS on 465.</div>
                    @error('encryption') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="smtp_username">Username</label>
                    <input type="text" id="smtp_username" class="form-control" wire:model="username" spellcheck="false" autocomplete="off" placeholder="Usually your full email address">
                    @error('username') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="smtp_password">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa fa-lock"></i></span>
                        <input type="password" id="smtp_password" class="form-control" wire:model="password" autocomplete="new-password" spellcheck="false"
                            placeholder="{{ $saved_password_hint ? 'Saved (' . $saved_password_hint . ') — leave blank to keep it' : 'Password or app password' }}">
                        @if ($saved_password_hint)
                            <button type="button" class="btn btn-outline-danger" wire:click="removePassword"
                                wire:confirm="Remove the saved SMTP password?" title="Remove saved password">
                                <i class="fa fa-trash-o"></i>
                            </button>
                        @endif
                    </div>
                    <div class="form-text">Stored encrypted and never shown again.</div>
                    @error('password') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
            </div>

            <div class="scx-sub mt-4">Sender</div>
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="smtp_from_address">From address</label>
                    <input type="email" id="smtp_from_address" class="form-control" wire:model="from_address" spellcheck="false" placeholder="info@yourcompany.com">
                    <div class="form-text">Most servers only accept an address that belongs to the signed-in mailbox.</div>
                    @error('from_address') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="smtp_from_name">From name</label>
                    <input type="text" id="smtp_from_name" class="form-control" wire:model="from_name" maxlength="100" placeholder="{{ config('app.name') }}">
                    <div class="form-text">Left blank, the company name is used.</div>
                    @error('from_name') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
            </div>

            <div class="scx-sub mt-4">Send a test</div>
            <div class="row g-3 align-items-start">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="smtp_test_to">Send test email to</label>
                    <input type="email" id="smtp_test_to" class="form-control" wire:model="test_to" placeholder="you@yourcompany.com">
                    <div class="form-text">Uses the details above, even before you save them.</div>
                    @error('test_to') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-12 col-md-6 d-flex align-items-md-end" style="min-height: 4.1rem;">
                    <button type="button" class="btn btn-outline-secondary" wire:click="sendTest" wire:loading.attr="disabled" wire:target="sendTest">
                        <span wire:loading.remove wire:target="sendTest"><i class="fa fa-paper-plane me-1"></i> Send test email</span>
                        <span wire:loading wire:target="sendTest"><i class="fa fa-spinner fa-spin me-1"></i> Sending…</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="scx-foot">
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save"><i class="fa fa-save me-1"></i> Save</span>
                <span wire:loading wire:target="save"><i class="fa fa-spinner fa-spin me-1"></i> Saving…</span>
            </button>
        </div>
    </form>
</div>
