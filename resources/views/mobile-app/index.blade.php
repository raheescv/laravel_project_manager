<x-app-layout>
    <div class="content__header content__boxed overlapping">
        <div class="content__wrap">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Mobile App</li>
                </ol>
            </nav>
            <h1 class="page-title mb-0 mt-2">Mobile App</h1>
            <p class="lead">Download the Android app and install it on a phone or tablet.</p>
        </div>
    </div>

    <div class="content__boxed">
        <div class="content__wrap">
            @if (! $release && ! $sunmiRelease)
                <div class="alert alert-warning d-flex align-items-center gap-2 mb-0">
                    <i class="fa fa-exclamation-triangle"></i>
                    <span>No app version has been published yet. Ask your administrator to upload the latest build.</span>
                </div>
            @else
                <div class="row g-3">
                    <div class="col-lg-5">
                        @foreach (array_filter(['Android' => $release, 'Sunmi device' => $sunmiRelease]) as $label => $build)
                            @php($link = route('app.download', array_filter(['variant' => $build['variant']])))
                            <div class="card mb-3">
                                <div class="card-body text-center">
                                    <div class="text-muted small text-uppercase fw-semibold">{{ $label }}</div>
                                    <div class="h3 mb-1 mt-1">Version {{ $build['version'] }}</div>
                                    <div class="text-muted small mb-3">
                                        {{ \Illuminate\Support\Number::fileSize($build['size'], 1) }}
                                        · Released {{ \Illuminate\Support\Carbon::createFromTimestamp($build['released_at'])->format('d M Y') }}
                                    </div>

                                    <div class="d-inline-block p-2 bg-white border rounded mb-2">
                                        {!! \DNS2D::getBarcodeSVG($link, 'QRCODE', 5, 5) !!}
                                    </div>
                                    <div class="text-muted small mb-3">Scan with the phone's camera to download</div>

                                    <div class="d-flex flex-wrap justify-content-center gap-2">
                                        <a href="{{ $link }}" class="btn btn-primary">
                                            <i class="fa fa-download me-1"></i> Download APK
                                        </a>
                                        <button type="button" class="btn btn-outline-secondary" data-copy-link="{{ $link }}">
                                            <i class="fa fa-clipboard me-1"></i> Copy link
                                        </button>
                                    </div>
                                    <div class="mt-2"><code class="small text-break">{{ $link }}</code></div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="col-lg-7">
                        <div class="card mb-3">
                            <div class="card-header">
                                <h5 class="card-title mb-0"><i class="fa fa-mobile me-2"></i>Install on an Android phone</h5>
                            </div>
                            <div class="card-body">
                                <ol class="mb-0 ps-3">
                                    <li class="mb-2">On the phone, <strong>scan the QR code</strong> with the camera, or open the link above in <strong>Chrome</strong>.</li>
                                    <li class="mb-2">The APK starts downloading. If Chrome warns <em>"File might be harmful"</em>, tap <strong>Download anyway</strong>.</li>
                                    <li class="mb-2">When it finishes, tap <strong>Open</strong> in the notification, or open <strong>Files → Downloads</strong> and tap the APK.</li>
                                    <li class="mb-2">If the phone says <em>"not allowed to install unknown apps"</em>, tap <strong>Settings</strong>, turn on <strong>Allow from this source</strong>, then go back.</li>
                                    <li class="mb-2">Tap <strong>Install</strong>. If Play Protect warns about an unrecognised app, tap <strong>More details → Install anyway</strong>.</li>
                                    <li>Open the app and sign in with your username and password, or your PIN.</li>
                                </ol>
                            </div>
                        </div>

                        <div class="card mb-3">
                            <div class="card-header">
                                <h5 class="card-title mb-0"><i class="fa fa-refresh me-2"></i>Update to a new version</h5>
                            </div>
                            <div class="card-body">
                                <ol class="mb-3 ps-3">
                                    <li class="mb-2">When a new version is published, the app shows <strong>"Update available"</strong> in <strong>Settings</strong>.</li>
                                    <li class="mb-2">Tap it. The new APK downloads in the browser.</li>
                                    <li>Open the download and tap <strong>Update</strong>. Your sign-in and data are kept.</li>
                                </ol>
                                <div class="alert alert-warning mb-0 small">
                                    <i class="fa fa-exclamation-triangle me-1"></i>
                                    <strong>Do not uninstall the old app first.</strong> Install the new one over it. Uninstalling deletes sales that are still waiting to sync while offline.
                                </div>
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title mb-0"><i class="fa fa-question-circle me-2"></i>If something goes wrong</h5>
                            </div>
                            <div class="card-body">
                                <ul class="mb-0 ps-3">
                                    <li class="mb-2"><strong>"App not installed"</strong>: free up storage space and try again. If it still fails, sync any pending sales, then uninstall the old app and install again.</li>
                                    <li class="mb-2"><strong>The file opens as a .zip</strong>, or nothing happens: download it again in Chrome instead of another browser.</li>
                                    <li class="mb-2"><strong>No "Update available" in Settings</strong>: older versions don't have the update check. Install this version once from the link above.</li>
                                    <li><strong>iPhone / iPad</strong>: this download is Android only. iOS apps can't be installed from a link.</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    @push('scripts')
        <script>
            document.querySelectorAll('[data-copy-link]').forEach(function (button) {
                button.addEventListener('click', function () {
                    navigator.clipboard.writeText(button.dataset.copyLink)
                        .then(function () { toastr.success('Link copied'); })
                        .catch(function () { toastr.error('Could not copy the link'); });
                });
            });
        </script>
    @endpush
</x-app-layout>
