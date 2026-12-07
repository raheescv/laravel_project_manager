<?php

namespace App\Http\Controllers;

use App\Services\AppReleaseService;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AppDownloadController extends Controller
{
    /**
     * The Mobile App page: the newest APK, its QR code, and the install steps.
     */
    public function index(AppReleaseService $releases): View
    {
        return view('mobile-app.index', [
            'release' => $releases->latest(),
            'sunmiRelease' => $releases->latest('sunmi'),
        ]);
    }

    /**
     * Stream the newest APK from the release folder. Public on purpose: staff
     * open this link (or its QR code) on a phone that has no login yet.
     */
    public function download(AppReleaseService $releases, ?string $variant = null): StreamedResponse
    {
        $release = $releases->latest($variant);
        abort_unless($release, 404, 'No app release has been published yet.');

        return $releases->disk()->download($release['path'], $release['file_name'], [
            'Content-Type' => AppReleaseService::MIME_TYPE,
            'Cache-Control' => 'no-store',
        ]);
    }
}
