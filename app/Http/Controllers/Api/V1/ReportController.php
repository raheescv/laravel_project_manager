<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Report\GetAction;
use App\Actions\V1\Report\WalletAction;
use App\Exports\StudentWalletReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Report\GetRequest;
use App\Http\Requests\V1\Report\WalletExcelRequest;
use App\Traits\ApiResponseTrait;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

#[Group('Mobile - Admin')]
class ReportController extends Controller
{
    use ApiResponseTrait;

    /**
     * Fetch reports.
     *
     * Fetches a system-wide analytical report based on the requested breakdown type.
     */
    public function index(GetAction $action, GetRequest $request): JsonResponse
    {
        try {
            $result = $action->execute($request);

            return $this->sendSuccess($result, 'Report generated successfully');
        } catch (\Throwable $e) {
            // Catch \Throwable (not just \Exception) so TypeErrors/Errors are logged
            // too; sendServerError otherwise swallows the real cause with no trace.
            Log::error('API v1 report failed', [
                'type' => $request->input('type'),
                'exception' => $e,
            ]);

            return $this->sendServerError('Failed to generate report: '.$e->getMessage());
        }
    }

    /**
     * Student wallet report as Excel.
     *
     * Every active student's card for the period — opening, added, spent, paid
     * pre-orders served after the period and the closing balance — as the same
     * .xlsx the web Student Wallet report exports.
     */
    public function walletExcel(WalletExcelRequest $request): BinaryFileResponse|JsonResponse
    {
        try {
            $start = $request->validated('startDate');
            $end = $request->validated('endDate');
            $filters = WalletAction::filters($start, $end, $request->validated('sort'), $request->validated('direction') ?? 'asc');
            $name = 'student-wallet'.($start ? '_'.$start : '').($end ? '_'.$end : '').'.xlsx';

            return Excel::download(new StudentWalletReportExport($filters), $name);
        } catch (\Throwable $e) {
            Log::error('API v1 wallet excel failed', ['exception' => $e]);

            return $this->sendServerError('Failed to export the wallet report: '.$e->getMessage());
        }
    }
}
