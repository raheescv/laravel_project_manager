<?php

namespace App\Http\Controllers;

use App\Models\EmailLog;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LogController extends Controller
{
    public function inventory(): View
    {
        return view('log.inventory');
    }

    public function jobs(): View
    {
        return view('log.jobs');
    }

    public function failedJobs(): View
    {
        return view('log.failed-jobs');
    }

    public function emails(): View
    {
        return view('log.emails');
    }

    /**
     * A file a logged email carried, as the recipient received it: PDFs and images open in
     * the browser, anything else (e.g. an Excel report) downloads. The row is found through
     * the tenant scope, so another tenant's attachments are never reachable.
     */
    public function emailAttachment(int $emailLog, int $index): StreamedResponse
    {
        $log = EmailLog::query()->findOrFail($emailLog);
        $file = $log->attachments[$index] ?? null;
        abort_unless(is_array($file) && filled($file['path'] ?? null) && Storage::disk('local')->exists($file['path']), 404);

        $name = (string) ($file['name'] ?? basename($file['path']));
        $inline = in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif'], true);

        return $inline
            ? Storage::disk('local')->response($file['path'], $name)
            : Storage::disk('local')->download($file['path'], $name);
    }
}
