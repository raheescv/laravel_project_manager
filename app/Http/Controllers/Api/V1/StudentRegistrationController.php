<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Student\Registration\DecideAction;
use App\Actions\V1\Student\Registration\ListAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Student\RegistrationIndexRequest;
use App\Traits\ApiResponseTrait;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

#[Group('Mobile - Students')]
class StudentRegistrationController extends Controller
{
    use ApiResponseTrait;

    /**
     * List waiting registrations.
     *
     * One row per family from the public registration form with children still
     * pending: the parent (new to the school or existing) and each child. Filter
     * by `search`, `school` (branch id) and `parent_type` (`new` / `existing`).
     * `stats` and `schools` count everything waiting, whatever the filters.
     */
    public function index(ListAction $action, RegistrationIndexRequest $request): JsonResponse
    {
        try {
            return $this->sendSuccess($action->execute($request), 'Registrations retrieved');
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to list registrations: '.$e->getMessage());
        }
    }

    /**
     * Approve a family.
     *
     * The children become active students. A parent new to the school is sent
     * their portal invite; `delivered` says whether it reached them (null when
     * the parent already had a login), and `message` says what happened.
     */
    public function approve(DecideAction $action, Request $request, int $guardian): JsonResponse
    {
        try {
            $result = $action->approve($guardian, (int) $request->user()->id);

            // The message is in `data` too: it carries the invite outcome the app shows.
            return $this->sendSuccess(['guardian_id' => $guardian, 'delivered' => $result['delivered'], 'message' => $result['message']], $result['message']);
        } catch (ModelNotFoundException) {
            return $this->sendNotFoundError('Registration not found.');
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to approve the registration: '.$e->getMessage());
        }
    }

    /**
     * Reject a family.
     *
     * Removes the pending children (freeing their registration numbers) and a
     * parent who came only from the form. Enrolled students and existing parents
     * are never touched.
     */
    public function reject(DecideAction $action, Request $request, int $guardian): JsonResponse
    {
        try {
            $message = $action->reject($guardian, (int) $request->user()->id);

            return $this->sendSuccess(['guardian_id' => $guardian, 'message' => $message], $message);
        } catch (ModelNotFoundException) {
            return $this->sendNotFoundError('Registration not found.');
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to reject the registration: '.$e->getMessage());
        }
    }
}
