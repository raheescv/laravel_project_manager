<div class="apx">
    <x-property-appointment.premium />

    <div class="apx-hero mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <span class="apx-pill"><i class="fa fa-clipboard"></i> Log</span>
                <h1 class="apx-hero-title text-white mt-2">Email log</h1>
                <div class="apx-hero-meta mt-1">
                    Every email the system has sent, with the exact message the recipient received
                </div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <button type="button" class="apx-btn apx-btn-glass" wire:click="$refresh">
                    <i class="fa fa-refresh"></i> Refresh
                </button>
            </div>
        </div>
    </div>

    <style>
        .apx .kpi-click{ cursor:pointer; transition:transform .14s ease, box-shadow .14s ease, border-color .14s ease; }
        .apx .kpi-click:hover{ transform:translateY(-2px); box-shadow:var(--shadow-md); border-color:rgba(var(--brand-rgb),.35); }
        .apx .kpi-click.on{ border-color:var(--brand); box-shadow:0 0 0 3px rgba(var(--brand-rgb),.12); }
        .apx .apx-kpi .k .lb i{ opacity:.6; margin-inline-end:3px; }
        .apx .mail-row-sub{ font-size:10.5px; color:var(--text-3); }
    </style>

    <div class="apx-kpi mb-3">
        <div class="k accent kpi-click {{ $status === '' ? 'on' : '' }}" wire:click="$set('status', '')" role="button">
            <div class="lb"><i class="fa fa-envelope-o"></i> All emails</div>
            <div class="vl">{{ number_format($stats['total']) }}</div>
            <div class="dl">in this period</div>
        </div>
        <div class="k kpi-click {{ $status === 'sent' ? 'on' : '' }}" wire:click="$set('status', 'sent')" role="button">
            <div class="lb"><i class="fa fa-check"></i> Sent</div>
            <div class="vl" style="color:var(--success)">{{ number_format($stats['sent']) }}</div>
            <div class="dl">handed to the mail server</div>
        </div>
        <div class="k kpi-click {{ $status === 'queued' ? 'on' : '' }}" wire:click="$set('status', 'queued')" role="button">
            <div class="lb"><i class="fa fa-clock-o"></i> Queued</div>
            <div class="vl" style="color:var(--warning)">{{ number_format($stats['queued']) }}</div>
            <div class="dl">waiting on a queue worker</div>
        </div>
        <div class="k kpi-click {{ $status === 'failed' ? 'on' : '' }}" wire:click="$set('status', 'failed')" role="button">
            <div class="lb"><i class="fa fa-times"></i> Failed</div>
            <div class="vl" style="color:{{ $stats['failed'] ? 'var(--danger)' : 'inherit' }}">{{ number_format($stats['failed']) }}</div>
            <div class="dl">did not go out</div>
        </div>
    </div>

    @if ($stats['queued'] > 0)
        <div class="apx-alert alert-info mb-3">
            <i class="fa fa-info-circle lead"></i>
            <div>
                <div class="t">{{ $stats['queued'] }} email(s) still queued</div>
                <div class="s">
                    Queued mail only leaves once a queue worker is running
                    (<code class="apx-codev">php artisan queue:work</code>). If these never clear, the worker is not running.
                </div>
            </div>
        </div>
    @endif

    <div class="apx-panel">
        <div class="apx-panel-h flex-wrap gap-2">
            <span class="apx-ico"><i class="fa fa-envelope-o"></i></span>
            <input type="text" class="form-control form-control-sm" style="max-width:230px"
                placeholder="Search recipient or subject…" wire:model.live.debounce.400ms="search">

            <select class="form-select form-select-sm" style="max-width:140px" wire:model.live="status">
                <option value="">All statuses</option>
                <option value="sent">Sent</option>
                <option value="queued">Queued</option>
                <option value="failed">Failed</option>
            </select>

            <select class="form-select form-select-sm" style="max-width:170px" wire:model.live="module">
                <option value="">All modules</option>
                @foreach ($modules as $key => $meta)
                    <option value="{{ $key }}">{{ $meta['label'] ?? $key }}</option>
                @endforeach
                <option value="general">Other</option>
            </select>

            <input type="date" class="form-control form-control-sm" style="max-width:150px" wire:model.live="from_date">
            <input type="date" class="form-control form-control-sm" style="max-width:150px" wire:model.live="to_date">
        </div>

        <div class="table-responsive">
            <table class="apx-tbl">
                <thead>
                    <tr>
                        <th>Sent</th>
                        <th>Recipient</th>
                        <th>Subject</th>
                        <th>Module / Event</th>
                        <th>Status</th>
                        <th style="width:90px"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr wire:key="log-{{ $log->id }}">
                            <td>
                                <div class="strong">{{ ($log->sent_at ?? $log->created_at)->format('d M Y') }}</div>
                                <div class="dim">{{ appointmentTime($log->sent_at ?? $log->created_at) }}</div>
                            </td>
                            <td><div class="strong">{{ $log->to_email }}</div></td>
                            <td>
                                <div class="strong">{{ $log->subject ?: '—' }}</div>
                                @if ($log->error)
                                    <div class="dim" style="color:var(--danger)">{{ \Illuminate\Support\Str::limit($log->error, 70) }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="strong">{{ $log->moduleLabel() }}</div>
                                <div class="dim">{{ $log->typeLabel() }}</div>
                            </td>
                            <td>
                                <span class="apx-chip {{ ['sent' => 'chip-completed', 'queued' => 'chip-awaiting', 'failed' => 'chip-no_show'][$log->status] ?? 'chip-cancelled' }}">
                                    <span class="dot"></span> {{ $log->statusLabel() }}
                                </span>
                            </td>
                            <td>
                                <button type="button" class="apx-btn apx-btn-ghost" style="padding:4px 9px"
                                    wire:click="preview({{ $log->id }})">
                                    <i class="fa fa-eye"></i> View
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="apx-empty">
                                    <div class="art"><i class="fa fa-envelope-o"></i></div>
                                    <h3>No emails in this period</h3>
                                    <p>Nothing matches these filters. Every email the system sends is recorded here automatically.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-2">{{ $logs->links() }}</div>
    </div>

    {{-- ── preview: the message exactly as it was sent ───────────── --}}
    @if ($this->preview)
        @php
            $log = $this->preview;
            $fileIcon = fn (string $name): string => match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
                'xlsx', 'xls', 'csv' => 'fa-file-excel-o',
                'pdf' => 'fa-file-pdf-o',
                'png', 'jpg', 'jpeg', 'webp' => 'fa-file-image-o',
                default => 'fa-file-o',
            };
            $fileSize = fn (int $bytes): string => $bytes >= 1048576 ? number_format($bytes / 1048576, 1).' MB' : max(1, (int) round($bytes / 1024)).' KB';
        @endphp
        <style>
            .elx .modal-content { border: 0; border-radius: 14px; overflow: hidden; }
            .elx-head { display: flex; align-items: flex-start; gap: 12px; padding: 12px 16px; background: var(--surface-2); border-bottom: 1px solid var(--border); }
            .elx-head h5 { margin: 0; font-size: 14px; font-weight: 800; letter-spacing: -.02em; line-height: 1.35; }
            .elx-head .sub { font-size: 11px; color: var(--text-3); margin-top: 2px; }
            .elx-head .end { margin-inline-start: auto; display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
            .elx-body { padding: 0; background: var(--surface); }
            .elx-env { display: grid; grid-template-columns: 74px minmax(0, 1fr); gap: 5px 12px; padding: 12px 16px; font-size: 12.5px; border-bottom: 1px solid var(--border); }
            .elx-env dt { margin: 0; font-weight: 600; color: var(--text-3); }
            .elx-env dd { margin: 0; color: var(--text-1); overflow-wrap: anywhere; }
            .elx-env dd .addr { color: var(--text-3); }
            .elx-env dd .muted { color: var(--text-3); font-style: italic; }
            .elx-files { display: flex; flex-wrap: wrap; gap: 6px; }
            .elx-file { display: inline-flex; align-items: center; gap: 6px; padding: 2px 9px; border: 1px solid var(--border); border-radius: 999px; background: var(--surface-2); font-size: 12px; }
            .elx-file i { color: #1d7a45; }
            .elx-file small { color: var(--text-3); }
            .elx-file.is-link { color: var(--text-1); text-decoration: none; cursor: pointer; transition: border-color .15s, background .15s; }
            .elx-file.is-link:hover { border-color: var(--brand, #1d7a45); background: var(--surface); }
            .elx-file .dl { color: var(--text-3); font-size: 11px; }
            .elx-err { margin: 10px 16px 0; }
            .elx-frame { display: block; width: 100%; height: 62vh; min-height: 380px; border: 0; background: #fff; }
        </style>
        <div class="modal fade show d-block elx" tabindex="-1" style="background:rgba(9,13,22,.55)" wire:key="preview-{{ $log->id }}">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="elx-head">
                        <div class="min-w-0">
                            <h5>{{ $log->subject ?: 'No subject' }}</h5>
                            <div class="sub">{{ $log->moduleLabel() }} &middot; {{ $log->typeLabel() }}</div>
                        </div>
                        <div class="end">
                            <span class="apx-chip {{ ['sent' => 'chip-completed', 'queued' => 'chip-awaiting', 'failed' => 'chip-no_show'][$log->status] ?? 'chip-cancelled' }}">
                                <span class="dot"></span> {{ $log->statusLabel() }}
                            </span>
                            <button type="button" class="btn-close" wire:click="closePreview" aria-label="Close"></button>
                        </div>
                    </div>

                    <div class="modal-body elx-body">
                        <dl class="elx-env">
                            <dt>From</dt>
                            <dd>
                                @if ($log->from_email)
                                    {{ $log->from_name ?: $log->from_email }}
                                    @if ($log->from_name)
                                        <span class="addr">&lt;{{ $log->from_email }}&gt;</span>
                                    @endif
                                @else
                                    <span class="muted">Not recorded for this message</span>
                                @endif
                            </dd>

                            <dt>To</dt>
                            <dd>{{ $log->to_email }}</dd>

                            @if ($log->reply_to)
                                <dt>Reply-to</dt>
                                <dd>{{ $log->reply_to }}</dd>
                            @endif

                            <dt>Date</dt>
                            <dd>
                                {{ $log->sent_at ? $log->sent_at->format('D, d M Y').' · '.appointmentTime($log->sent_at) : 'Not sent' }}
                            </dd>

                            <dt>Sent by</dt>
                            <dd>
                                {{ $log->creator?->name ?? 'System (automatic)' }}
                                @if ($log->sent_via)
                                    <span class="addr">&middot; {{ $log->sent_via }}</span>
                                @endif
                            </dd>

                            @if ($log->attachments)
                                <dt>Attached</dt>
                                <dd class="elx-files">
                                    @foreach ($log->attachments as $index => $file)
                                        @php $kept = filled($file['path'] ?? null); @endphp
                                        <{{ $kept ? 'a' : 'span' }} class="elx-file {{ $kept ? 'is-link' : '' }}"
                                            @if ($kept) href="{{ route('log::email_attachment', ['emailLog' => $log->id, 'index' => $index]) }}" target="_blank" rel="noopener" title="Open {{ $file['name'] ?? 'attachment' }}" @else title="Not kept: only files sent after attachments were saved can be opened" @endif>
                                            <i class="fa {{ $fileIcon($file['name'] ?? '') }}"></i>
                                            {{ $file['name'] ?? 'attachment' }}
                                            @if (! empty($file['size']))
                                                <small>{{ $fileSize((int) $file['size']) }}</small>
                                            @endif
                                            @if ($kept)
                                                <i class="fa fa-download dl"></i>
                                            @endif
                                        </{{ $kept ? 'a' : 'span' }}>
                                    @endforeach
                                </dd>
                            @endif
                        </dl>

                        @if ($log->error)
                            <div class="apx-alert alert-bad elx-err">
                                <i class="fa fa-exclamation-triangle lead"></i>
                                <div><div class="t">Delivery failed</div><div class="s">{{ $log->error }}</div></div>
                            </div>
                        @endif

                        @if (filled($log->body))
                            {{-- Rendered in a sandboxed iframe: the body is stored HTML and
                                 must not execute or inherit styles from the admin page. --}}
                            <iframe sandbox srcdoc="{{ $log->previewHtml() }}" class="elx-frame" title="Message as it was sent"></iframe>
                        @else
                            <div class="apx-alert alert-warn m-3">
                                <i class="fa fa-info-circle lead"></i>
                                <div>
                                    <div class="t">No body stored for this message</div>
                                    <div class="s">It was logged before the body was captured, or the send never ran.</div>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
