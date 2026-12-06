<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Student\DeleteAction;
use App\Actions\Student\GetStatementAction;
use App\Actions\Student\ManualEntryAction;
use App\Actions\V1\Student\DetailAction;
use App\Actions\V1\Student\ListAction;
use App\Actions\V1\Student\SaveAction;
use App\Actions\V1\Student\TopupAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Student\IndexRequest;
use App\Http\Requests\V1\Student\SaveRequest;
use App\Http\Requests\V1\Student\StatementRequest;
use App\Http\Requests\V1\Student\TopupRequest;
use App\Traits\ApiResponseTrait;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

#[Group('Mobile - Students')]
class StudentController extends Controller
{
    use ApiResponseTrait;

    /**
     * List students.
     *
     * Paginated, filtered like the web student list (search by name, admission
     * no, card or parent; grade; section; status; card status `none` / `active`
     * / `blocked`), each row with its card balance. `grades` and `sections`
     * carry the values the filters can take.
     */
    public function index(ListAction $action, IndexRequest $request): JsonResponse
    {
        try {
            return $this->sendSuccess($action->execute($request), 'Students retrieved');
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to list students: '.$e->getMessage());
        }
    }

    /**
     * Show a student.
     *
     * The card summary (balance, overdraft limit, what can be spent, card
     * status), the guardians, and `topup_methods` — the payment methods a
     * top-up can be recorded in.
     */
    public function show(DetailAction $action, int $account): JsonResponse
    {
        try {
            return $this->sendSuccess($action->execute($account), 'Student retrieved');
        } catch (ModelNotFoundException) {
            return $this->sendNotFoundError('Student not found.');
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to load the student: '.$e->getMessage());
        }
    }

    /**
     * Card statement.
     *
     * Balance brought forward, every ledger line on the card in the period
     * (top-ups, purchases, returns, refunds) with a running balance, and the
     * closing balance — the same figures as the web Statement tab.
     */
    public function statement(DetailAction $detail, GetStatementAction $action, StatementRequest $request, int $account): JsonResponse
    {
        try {
            $detail->execute($account);

            return $this->sendSuccess(
                $action->execute($account, $request->validated('from_date'), $request->validated('to_date')),
                'Statement retrieved',
            );
        } catch (ModelNotFoundException) {
            return $this->sendNotFoundError('Student not found.');
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to load the statement: '.$e->getMessage());
        }
    }

    /**
     * Record a top-up or deduction.
     *
     * Money taken at (or paid back from) the counter, posted to the student's
     * ledger like the web "Record top-up". `add` needs `student topup.create`,
     * `deduct` needs `student topup.refund`; a deduction may not take the card
     * below zero. Returns the student with the new balance.
     */
    public function topup(TopupAction $action, TopupRequest $request, int $account): JsonResponse
    {
        $permission = $request->validated('direction') === ManualEntryAction::DEDUCT ? 'student topup.refund' : 'student topup.create';
        if (! $request->user()->can($permission)) {
            return $this->sendForbiddenError('You do not have permission to '.($permission === 'student topup.refund' ? 'deduct from' : 'top up').' a student card.');
        }

        try {
            $result = $action->execute($account, $request);

            return $this->sendSuccess($result['student'], $result['message']);
        } catch (ModelNotFoundException) {
            return $this->sendNotFoundError('Student not found.');
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to record the entry: '.$e->getMessage());
        }
    }

    /**
     * Add a student.
     *
     * The web student form's fields the app edits (name, admission no, gender,
     * date of birth, class, status, contact, QID, notes) and the parents, who
     * are matched by mobile so brothers and sisters share one portal login.
     * The student belongs to the branch the app is working in. Returns the
     * student as `show` does.
     */
    public function store(SaveAction $action, SaveRequest $request): JsonResponse
    {
        try {
            $result = $action->execute($request);

            return $this->sendSuccess($result['student'], $result['message'], 201);
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to add the student: '.$e->getMessage());
        }
    }

    /**
     * Edit a student.
     *
     * Same payload as adding one. `guardians` replaces the student's parents;
     * the photo, nationality, school branch and the linked card are left as
     * they are.
     */
    public function update(SaveAction $action, SaveRequest $request, int $account): JsonResponse
    {
        try {
            (new DetailAction())->execute($account);
            $result = $action->execute($request, $account);

            return $this->sendSuccess($result['student'], $result['message']);
        } catch (ModelNotFoundException) {
            return $this->sendNotFoundError('Student not found.');
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to update the student: '.$e->getMessage());
        }
    }

    /**
     * Delete a student.
     *
     * Only a student enrolled by mistake: one with card purchases is refused,
     * and one with card transactions is refused unless the user also holds
     * `student.delete with transactions` (which removes those journals whole).
     * Otherwise mark the student inactive instead.
     */
    public function destroy(Request $request, int $account): JsonResponse
    {
        try {
            (new DetailAction())->execute($account);
            $deleteTransactions = (bool) $request->user()->can('student.delete with transactions');
            $response = DB::transaction(function () use ($account, $request, $deleteTransactions) {
                $response = (new DeleteAction())->execute($account, (int) $request->user()->id, $deleteTransactions);
                if (! $response['success']) {
                    throw new RuntimeException($response['message']);
                }

                return $response;
            });

            return $this->sendSuccess(['account_id' => $account], $response['message']);
        } catch (ModelNotFoundException) {
            return $this->sendNotFoundError('Student not found.');
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to delete the student: '.$e->getMessage());
        }
    }
}
