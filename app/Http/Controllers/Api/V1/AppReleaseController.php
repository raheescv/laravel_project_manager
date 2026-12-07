<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\AppRelease\LatestVersionRequest;
use App\Services\AppReleaseService;
use App\Traits\ApiResponseTrait;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Mobile - App Release')]
class AppReleaseController extends Controller
{
    use ApiResponseTrait;

    /**
     * Latest published app version.
     *
     * Returns the newest APK copied to the server's release folder, so the app
     * can compare it with its own version and offer the download. `data` is
     * null when nothing has been published yet. Pass `variant` (e.g. `sunmi`)
     * for a device-specific build.
     */
    public function latest(LatestVersionRequest $request, AppReleaseService $releases): JsonResponse
    {
        try {
            $variant = $request->validated('variant');
            $release = $releases->latest($variant);

            if (! $release) {
                return $this->sendSuccess(null, 'No app release published');
            }

            return $this->sendSuccess([
                'version' => $release['version'],
                'variant' => $release['variant'],
                'file_name' => $release['file_name'],
                'size' => $release['size'],
                'sha256' => $release['sha256'],
                'released_at' => date(DATE_ATOM, $release['released_at']),
                'download_url' => route('app.download', array_filter(['variant' => $release['variant']])),
            ], 'Latest app release retrieved successfully');
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to retrieve the latest app release: '.$e->getMessage());
        }
    }
}
