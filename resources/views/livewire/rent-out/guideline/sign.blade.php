<div>
    @php $uid = $document . '_' . $role . '_' . $rentOutId; @endphp
    @if ($signatureUrl)
        <img class="sign-img" src="{{ $signatureUrl }}" alt="signature">
        @can('rent out checklist.edit')
            <div class="no-print">
                <button type="button" class="btn btn-link btn-sm text-danger p-0" wire:click="clear" wire:loading.attr="disabled"
                    wire:confirm="Clear this signature? It will need to be signed again.">
                    <i class="fa fa-eraser me-1"></i>Clear signature
                </button>
            </div>
        @endcan
    @else
        <style>
            .gdpad-{{ $uid }} {
                width: 100%;
                height: 160px;
                padding: .4rem;
                background: #f8f9fa;
                border: 1px dashed #b9a875;
                border-radius: 8px;
            }

            #gdpad_{{ $uid }} {
                display: block;
                width: 100%;
                height: 100%;
                background: #fff;
                border-radius: 6px;
                touch-action: none;
            }
        </style>
        <div class="no-print">
            <div class="gdpad-{{ $uid }}" wire:ignore>
                <canvas id="gdpad_{{ $uid }}"></canvas>
            </div>
            <div class="d-flex justify-content-between align-items-center gap-2 mt-2">
                <small class="text-muted"><i class="fa fa-hand-pointer-o me-1"></i>{{ \App\Enums\RentOut\GuidelineSignatory::from($role)->label() }} signs in the box</small>
                @can('rent out checklist.edit')
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="gdclear_{{ $uid }}">Clear</button>
                        <button type="button" class="btn btn-primary btn-sm" id="gdsubmit_{{ $uid }}" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="save">Sign &amp; Submit</span>
                            <span wire:loading wire:target="save"><i class="fa fa-spinner fa-spin"></i> Saving…</span>
                        </button>
                    </div>
                @endcan
            </div>
        </div>
        <script>
            (function () {
                var uid = @json($uid);
                var canvas = document.getElementById('gdpad_' + uid);
                if (!canvas || canvas.dataset.sigInit) {
                    return;
                }
                canvas.dataset.sigInit = '1';
                var pad = new SignaturePad(canvas);

                function resizeCanvas() {
                    var ratio = Math.max(window.devicePixelRatio || 1, 1);
                    canvas.width = canvas.offsetWidth * ratio;
                    canvas.height = canvas.offsetHeight * ratio;
                    canvas.getContext('2d').scale(ratio, ratio);
                    pad.clear();
                }
                window.addEventListener('resize', resizeCanvas);
                resizeCanvas();

                var clearButton = document.getElementById('gdclear_' + uid);
                var submitButton = document.getElementById('gdsubmit_' + uid);
                if (clearButton) {
                    clearButton.addEventListener('click', function () {
                        pad.clear();
                    });
                }
                if (submitButton) {
                    submitButton.addEventListener('click', function () {
                        if (pad.isEmpty()) {
                            alert('Please sign in the box first.');
                            return;
                        }
                        Promise.resolve(@this.set('signature', pad.toDataURL('image/png'))).then(function () {
                            @this.save();
                        });
                    });
                }
            })();
        </script>
    @endif
    @error('signature')
        <div class="no-print text-danger small mt-1">* {{ $message }}</div>
    @enderror
</div>
