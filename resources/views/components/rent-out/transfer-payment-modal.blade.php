{{--
    Transfer Payment modal — "Ledger preview" design (.tpx).
    Scoped styles only; every colour comes from the settings theme
    (--bs-primary / --bs-* tokens) so it follows the colour scheme and dark mode.
--}}
@once
    <style>
        .tpx { --p: var(--bs-primary); --p-soft: color-mix(in srgb, var(--p) 7%, var(--bs-body-bg)); --p-line: color-mix(in srgb, var(--p) 24%, var(--bs-body-bg)); --p-deep: color-mix(in srgb, var(--p), #000 30%); --p-ink: var(--p); --line: var(--bs-border-color); --muted: var(--bs-secondary-color);
               background: var(--bs-body-bg); border: 0; border-radius: 16px; overflow: hidden; box-shadow: 0 24px 64px -20px rgba(15, 23, 42, .45); font-size: 13px; }
        [data-bs-theme="dark"] .tpx { --p-ink: color-mix(in srgb, var(--p), #fff 55%); --p-soft: color-mix(in srgb, var(--p) 16%, var(--bs-body-bg)); }

        .tpx .tpx-hd { display: flex; align-items: center; gap: 14px; padding: 16px 20px; border-bottom: 1px solid var(--line); position: relative; }
        .tpx .tpx-hd::before { content: ""; position: absolute; inset: 0 0 auto 0; height: 3px; background: linear-gradient(90deg, var(--p), color-mix(in srgb, var(--p) 35%, transparent)); }
        .tpx .tpx-ico { width: 40px; height: 40px; border-radius: 12px; display: grid; place-items: center; flex-shrink: 0; font-size: 16px; color: #fff; background: linear-gradient(135deg, var(--p), var(--p-deep)); box-shadow: 0 8px 18px -8px var(--p); }
        .tpx .tpx-title { margin: 0; font-size: 15px; font-weight: 700; letter-spacing: -.01em; line-height: 1.2; }
        .tpx .tpx-from { display: inline-flex; align-items: center; gap: 6px; max-width: 100%; margin-top: 4px; font-size: 11.5px; color: var(--muted); }
        .tpx .tpx-from b { color: var(--bs-body-color); font-weight: 600; }

        .tpx .tpx-grid { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); }
        .tpx .tpx-main { padding: 18px 20px; background: var(--bs-body-bg); }
        .tpx .tpx-side { padding: 18px 20px; background: var(--p-soft); border-left: 1px solid var(--line); }
        @media (max-width: 767.98px) {
            .tpx .tpx-grid { grid-template-columns: 1fr; }
            .tpx .tpx-side { border-left: 0; border-top: 1px solid var(--line); }
        }

        .tpx .tpx-label { display: flex; align-items: center; gap: 6px; margin-bottom: 6px; font-size: 10.5px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }
        .tpx .tpx-label .fa { width: 12px; text-align: center; }
        .tpx .tpx-label .req { color: var(--bs-danger); }
        .tpx .tpx-field + .tpx-field { margin-top: 14px; }
        .tpx .form-control, .tpx .form-select { border-radius: 10px; border-color: var(--line); font-size: 13px; min-height: 38px; }
        .tpx .form-control:focus, .tpx .form-select:focus { border-color: var(--p-line); box-shadow: 0 0 0 3px color-mix(in srgb, var(--p) 14%, transparent); }
        .tpx .tpx-error { display: block; margin-top: 4px; font-size: 11.5px; color: var(--bs-danger); }

        .tpx .tpx-tile { width: 34px; height: 34px; border-radius: 10px; display: grid; place-items: center; flex-shrink: 0; font-size: 14px; color: var(--p-ink); background: var(--p-soft); border: 1px solid var(--p-line); }
        .tpx .tpx-hash { font-size: 10.5px; font-weight: 600; padding: 2px 8px; border-radius: 99px; color: var(--muted); background: var(--bs-tertiary-bg); border: 1px solid var(--line); white-space: nowrap; }

        .tpx .tpx-picked { display: flex; align-items: center; gap: 12px; padding: 10px 12px; border-radius: 12px; border: 1px solid var(--p-line); background: var(--p-soft); }
        .tpx .tpx-picked .tpx-tile { background: var(--p); border-color: var(--p); color: #fff; }
        .tpx .tpx-picked .t, .tpx .tpx-result .t { font-weight: 600; line-height: 1.3; }
        .tpx .tpx-picked .s, .tpx .tpx-result .s { font-size: 11.5px; color: var(--muted); }
        .tpx .tpx-icon-btn { width: 28px; height: 28px; border-radius: 8px; display: grid; place-items: center; flex-shrink: 0; border: 0; background: transparent; color: var(--muted); text-decoration: none; transition: background .15s, color .15s; }
        .tpx .tpx-icon-btn:hover { background: var(--bs-body-bg); color: var(--p-ink); }
        .tpx .tpx-icon-btn.danger:hover { color: var(--bs-danger); }

        .tpx .tpx-search { position: relative; }
        .tpx .tpx-search .fa { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: var(--muted); pointer-events: none; }
        .tpx .tpx-search .form-control { padding-left: 36px; }
        .tpx .tpx-results { margin-top: 6px; border: 1px solid var(--line); border-radius: 12px; max-height: 214px; overflow-y: auto; }
        .tpx .tpx-result { display: flex; align-items: center; gap: 10px; width: 100%; padding: 8px 10px; text-align: left; border: 0; border-bottom: 1px solid var(--line); background: transparent; color: inherit; transition: background .15s; }
        .tpx .tpx-result:last-child { border-bottom: 0; }
        .tpx .tpx-result:hover { background: var(--p-soft); }
        .tpx .tpx-empty { padding: 14px; text-align: center; font-size: 12px; color: var(--muted); }

        .tpx .tpx-amount { display: flex; align-items: center; gap: 8px; padding: 6px 14px; border-radius: 12px; border: 1px solid var(--line); background: var(--bs-body-bg); transition: border-color .15s, box-shadow .15s; }
        .tpx .tpx-amount:focus-within { border-color: var(--p-line); box-shadow: 0 0 0 3px color-mix(in srgb, var(--p) 14%, transparent); }
        .tpx .tpx-amount.is-invalid { border-color: var(--bs-danger); }
        .tpx .tpx-amount .fa { color: var(--muted); font-size: 15px; }
        .tpx .tpx-amount input { flex: 1; min-width: 0; border: 0; outline: 0; background: transparent; padding: 6px 0; text-align: right; font-size: 22px; font-weight: 700; letter-spacing: -.02em; color: var(--bs-body-color); -moz-appearance: textfield; }
        .tpx .tpx-amount input::-webkit-outer-spin-button, .tpx .tpx-amount input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }

        .tpx .tpx-ledger { border-radius: 12px; border: 1px solid var(--line); background: var(--bs-body-bg); overflow: hidden; }
        .tpx .tpx-leg { display: flex; align-items: center; gap: 10px; padding: 10px 12px; }
        .tpx .tpx-leg + .tpx-leg { border-top: 1px dashed var(--line); }
        .tpx .tpx-leg .dot { width: 26px; height: 26px; border-radius: 8px; display: grid; place-items: center; flex-shrink: 0; font-size: 11px; }
        .tpx .tpx-leg.out .dot { background: var(--bs-danger-bg-subtle); color: var(--bs-danger-text-emphasis); }
        .tpx .tpx-leg.in .dot { background: var(--bs-success-bg-subtle); color: var(--bs-success-text-emphasis); }
        .tpx .tpx-leg .nm { font-weight: 600; line-height: 1.25; }
        .tpx .tpx-leg .cap { font-size: 11px; color: var(--muted); }
        .tpx .tpx-leg .v { margin-left: auto; font-weight: 700; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .tpx .tpx-leg.out .v { color: var(--bs-danger-text-emphasis); }
        .tpx .tpx-leg.in .v { color: var(--bs-success-text-emphasis); }
        .tpx .tpx-ledger-foot { padding: 8px 12px; font-size: 11.5px; color: var(--muted); background: var(--bs-tertiary-bg); border-top: 1px solid var(--line); }
        .tpx .tpx-ledger-foot b { color: var(--bs-body-color); font-weight: 600; }

        .tpx .tpx-ft { display: flex; align-items: center; justify-content: flex-end; gap: 8px; padding: 12px 20px; border-top: 1px solid var(--line); background: var(--bs-body-bg); }
        .tpx .min-w-0 { min-width: 0; }
        .tpx .btn-tpx { border-radius: 10px; font-weight: 600; font-size: 13px; padding: 8px 18px; }
        .tpx .btn-tpx-ghost { color: var(--muted); background: transparent; border: 1px solid var(--line); }
        .tpx .btn-tpx-ghost:hover { color: var(--bs-body-color); background: var(--bs-tertiary-bg); }
        .tpx .btn-tpx-brand { color: #fff; background: var(--p); border: 1px solid var(--p); box-shadow: 0 8px 18px -10px var(--p); }
        .tpx .btn-tpx-brand:hover, .tpx .btn-tpx-brand:focus { color: #fff; background: var(--p-deep); border-color: var(--p-deep); }
    </style>
@endonce

<div class="modal" id="TransferPaymentModal" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content tpx">
            @livewire('rent-out.tabs.transfer-payment-modal')
        </div>
    </div>
</div>
@push('scripts')
    <script>
        window.addEventListener('ToggleTransferPaymentModal', event => {
            $('#TransferPaymentModal').modal('toggle');
        });
    </script>
@endpush
