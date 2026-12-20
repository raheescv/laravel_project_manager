<?php

namespace App\Http\Controllers;

use App\Actions\Employee\Duty\MarkOffAction;
use App\Actions\Employee\Duty\SaveRosterAction;
use App\Http\Requests\Employee\MarkOffRequest;
use App\Http\Requests\Employee\SaveDutyRosterRequest;
use App\Models\Branch;
use App\Services\Employee\DutyRoster;
use App\Traits\ApiResponseTrait;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Employee → Duty Roster: a Vue page (resources/js/duty-roster.js) that reads
 * a week at a time and saves the changed employees in one go.
 */
class EmployeeDutyRosterController extends Controller
{
    use ApiResponseTrait;

    public function index(): View
    {
        $config = [
            'today' => now()->toDateString(),
            'week' => request()->date('week', 'Y-m-d')?->toDateString(),
            'branch' => Branch::query()->whereKey(session('branch_id'))->value('name'),
            'can' => ['edit' => Auth::user()->can('employee duty roster.edit')],
            'urls' => [
                'data' => route('users::employee::duty-roster.data'),
                'save' => route('users::employee::duty-roster.save'),
                'workingDay' => Auth::user()->can('configuration.settings') ? route('settings::working_day::index') : null,
                'serviceStaff' => Auth::user()->can('employee service staff.view') ? route('users::employee::service-staff') : null,
            ],
        ];

        return view('user.duty-roster', compact('config'));
    }

    public function data(Request $request): JsonResponse
    {
        $request->validate(['week' => ['nullable', 'date_format:Y-m-d']]);

        return $this->sendSuccess($this->roster()->week(Carbon::parse($request->input('week', now()->toDateString()))), 'Duty roster');
    }

    public function save(SaveDutyRosterRequest $request): JsonResponse
    {
        $roster = $this->roster();

        try {
            DB::beginTransaction();
            $response = (new SaveRosterAction())->execute($request->validated(), $roster->staffIds(), Auth::id());
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
            DB::commit();

            return $this->sendSuccess($roster->week(Carbon::parse($request->validated('week'))), $response['message']);
        } catch (\Throwable $th) {
            DB::rollBack();

            return $this->sendError($th->getMessage(), [], 422);
        }
    }

    /**
     * From the salon calendar: an employee is off on one day or several, or
     * back on their weekly pattern. Says how many bookings they still have then.
     */
    public function markOff(MarkOffRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $response = (new MarkOffAction())->execute($request->validated(), $this->roster()->staffIds(), Auth::id());
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
            DB::commit();

            return $this->sendSuccess($response['data'], $response['message']);
        } catch (\Throwable $th) {
            DB::rollBack();

            return $this->sendError($th->getMessage(), [], 422);
        }
    }

    private function roster(): DutyRoster
    {
        return new DutyRoster((int) session('branch_id'));
    }
}
