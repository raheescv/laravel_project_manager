<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Mpgs\HandleNotificationAction as MpgsHandleNotificationAction;
use App\Actions\Mpgs\HandleReturnAction as MpgsHandleReturnAction;
use App\Actions\Parent\FindStudentAction;
use App\Actions\Parent\GetBillAction;
use App\Actions\Parent\GetPreOrderReportAction;
use App\Actions\Parent\GetStatementAction;
use App\Actions\Parent\ListBillsAction;
use App\Actions\Parent\ListStudentsAction;
use App\Actions\QPay\HandleReturnAction;
use App\Actions\Student\Guardian\SendInviteAction;
use App\Actions\Student\Guardian\SetPasswordAction as GuardianSetPasswordAction;
use App\Actions\Student\Registration\CreateAction as RegistrationCreateAction;
use App\Actions\V1\Parent\BlockCardAction;
use App\Actions\V1\Parent\CancelTopupAction;
use App\Actions\V1\Parent\ChangePasswordAction;
use App\Actions\V1\Parent\ForgotPasswordAction;
use App\Actions\V1\Parent\GetRegistrationFormAction;
use App\Actions\V1\Parent\GetStudentAction;
use App\Actions\V1\Parent\GetTopupAction;
use App\Actions\V1\Parent\IssueTokenAction;
use App\Actions\V1\Parent\LoginAction;
use App\Actions\V1\Parent\SetPasswordAction;
use App\Actions\V1\Parent\StartTopupAction;
use App\Exceptions\ParentPortalException;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Parent\BlockCardRequest;
use App\Http\Requests\V1\Parent\ChangePasswordRequest;
use App\Http\Requests\V1\Parent\ForgotPasswordRequest;
use App\Http\Requests\V1\Parent\LoginRequest;
use App\Http\Requests\V1\Parent\PeriodRequest;
use App\Http\Requests\V1\Parent\SetPasswordRequest;
use App\Http\Requests\V1\Parent\StartTopupRequest;
use App\Http\Requests\V1\Parent\StoreRegistrationRequest;
use App\Http\Resources\V1\Parent\BillDetailResource;
use App\Http\Resources\V1\Parent\BillResource;
use App\Http\Resources\V1\Parent\GuardianResource;
use App\Http\Resources\V1\Parent\TopupResource;
use App\Models\Guardian;
use App\Models\QpayTransaction;
use App\Services\EmailTemplateRenderer;
use App\Services\Payment\QPayClient;
use App\Support\Student\StudentSettings;
use App\Traits\ApiResponseTrait;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The parent portal API (routes/api_v1_parent.php), consumed by the standalone
 * parent_portal app. Every student, bill and top-up is reached through the
 * signed-in parent, so a guessed id is a 404.
 */
#[Group('Parent Portal')]
class ParentPortalController extends Controller
{
    use ApiResponseTrait;

    /**
     * School branding.
     *
     * Public. The school's name, logo, theme colour and currency — what the portal
     * paints before anyone signs in. `portal_logo` is the caterer's logo from
     * Student Settings → Parent Portal (null = the portal's bundled one), and
     * `registration_photo` the photo behind the registration form (null = bundled).
     * `registration_open` says whether new parents can register their children yet.
     * `terms` is the school's terms for parents (sanitised HTML, null = none), which
     * the portal asks a parent to agree to every time they sign in.
     */
    public function school(): JsonResponse
    {
        $base = base_currency();
        $settings = StudentSettings::current();

        return $this->sendSuccess([
            'name' => tenant_cache('company_name', '') ?: config('app.name'),
            'logo' => tenant_cache('logo', null) ?: null,
            'portal_logo' => $settings->portalLogoUrl(),
            'registration_photo' => $settings->registrationPhotoUrl(),
            'accent' => EmailTemplateRenderer::accent(),
            'currency' => [
                'code' => $base['code'] ?? 'QAR',
                'decimals' => currency_decimals(),
            ],
            'contact' => [
                'mobile' => tenant_cache('mobile', null) ?: null,
                'email' => tenant_cache('email', null) ?: null,
            ],
            'registration_open' => $settings->registrationAvailable(),
            'terms' => $settings->preOrderTerms !== '' ? $settings->preOrderTerms : null,
        ], 'School retrieved successfully');
    }

    /**
     * Registration form choices.
     *
     * Public. The schools, classes and divisions a new parent can pick from. No
     * schools means registration is closed.
     */
    public function registrationForm(GetRegistrationFormAction $action): JsonResponse
    {
        return $this->sendSuccess($action->execute(), 'Registration form retrieved successfully');
    }

    /**
     * Register children.
     *
     * Public. Saves each child under the parent. A new parent is approved on the
     * spot (when automatic approval is on) and emailed a set-password link:
     * `approved` is true and `email` says where it went. Otherwise the children wait
     * for staff, and the parent gets the link once they approve. A signed-in parent
     * registering under their own mobile is approved at once (no email needed);
     * `existing_parent` = the mobile belongs to another parent, so the office checks.
     * A signed-in parent may leave `parent` out (the portal's Add a child form): their
     * own record is used.
     *
     * With "password on the form" on, a new parent sends `parent.password` (and its
     * confirmation). Approved on the spot, no email goes out and `session` signs them
     * straight in (same shape as Sign in); otherwise `session` is null and
     * `password_set` says they can sign in with it once the office approves.
     */
    public function register(StoreRegistrationRequest $request, RegistrationCreateAction $action): JsonResponse
    {
        // A hidden field only a bot fills in. It is told the form went through.
        if ($request->filled('contact_ref')) {
            return $this->sendSuccess(null, 'Registration received');
        }

        $response = $action->execute($request->registration(), $request->signedInParent()?->id);

        if (! $response['success']) {
            Log::error('Public student registration failed', ['error' => $response['message']]);

            return $this->sendServerError('We could not save this registration.');
        }

        // Approved on the spot for a parent with no password yet: the set-password email goes out
        // after the response, so a slow mail server never holds the parent's screen.
        $guardian = $response['data'];
        $invited = $response['approved'] && $guardian->isPendingInvite();
        if ($invited) {
            app()->terminating(fn () => (new SendInviteAction())->execute($guardian->id));
        }

        $signedIn = $response['approved'] && $response['password_set'];

        return $this->sendSuccess([
            'approved' => $response['approved'],
            'email' => $invited ? $guardian->email : null,
            'existing_parent' => $response['existing_parent'],
            'password_set' => $response['password_set'],
            'session' => $signedIn ? (new IssueTokenAction())->execute($guardian, true) : null,
        ], $response['message'], Response::HTTP_CREATED);
    }

    /**
     * Sign in.
     *
     * Mobile number (or email) and password. Returns a bearer token that expires
     * after 30 days with `remember`, otherwise after 12 hours. 422 for wrong
     * details, 429 after five failed tries.
     */
    public function login(LoginRequest $request, LoginAction $action): JsonResponse
    {
        try {
            return $this->sendSuccess($action->execute($request), 'Signed in');
        } catch (ValidationException $e) {
            return $this->validationFailure($e);
        } catch (\Throwable $e) {
            return $this->failure($e, 'We could not sign you in. Please try again.');
        }
    }

    /**
     * Forgot password.
     *
     * `login` is the parent's mobile number or email (`mobile` is still accepted).
     * Sends a new set-password link by email / WhatsApp when it belongs to an
     * active parent. The answer never says whether it does.
     */
    public function forgotPassword(ForgotPasswordRequest $request, ForgotPasswordAction $action): JsonResponse
    {
        try {
            $action->execute($request);

            return $this->sendSuccess(null, 'If this mobile number or email is registered with the school, a link to set a new password is on its way by email or WhatsApp.');
        } catch (ValidationException $e) {
            return $this->validationFailure($e);
        } catch (\Throwable $e) {
            return $this->failure($e, 'We could not send the link. Please try again.');
        }
    }

    /**
     * Check a set-password link.
     *
     * Whether the link from the invite / reset email still works, and the parent's
     * name to greet them with.
     */
    public function passwordLink(string $token): JsonResponse
    {
        $guardian = GuardianSetPasswordAction::findByToken($token);

        return $this->sendSuccess([
            'valid' => (bool) $guardian,
            'name' => $guardian?->name,
            'valid_days' => SendInviteAction::VALID_DAYS,
        ], $guardian ? 'Link is valid' : 'This link has expired or was already used.');
    }

    /**
     * Set password.
     *
     * Redeems the one-time link, ends the parent's other sign-ins and signs them in
     * (same response as Sign in).
     */
    public function setPassword(SetPasswordRequest $request, SetPasswordAction $action): JsonResponse
    {
        try {
            return $this->sendSuccess($action->execute($request), 'Your password is set. Welcome!');
        } catch (ParentPortalException $e) {
            return $this->sendError($e->getMessage(), $e->data, 422);
        } catch (\Throwable $e) {
            return $this->failure($e, 'We could not save your password. Please try again.');
        }
    }

    /**
     * The signed-in parent.
     */
    public function me(Request $request): JsonResponse
    {
        return $this->sendSuccess(new GuardianResource($this->guardian($request)), 'Parent retrieved successfully');
    }

    /**
     * Change password.
     *
     * The current password and the new one (twice). The parent stays signed in on
     * this device; every other sign-in ends. 422 for a wrong current password,
     * 429 after five wrong tries.
     */
    public function changePassword(ChangePasswordRequest $request, ChangePasswordAction $action): JsonResponse
    {
        try {
            $action->execute($request);

            return $this->sendSuccess(null, 'Your password is changed. Other phones and computers were signed out.');
        } catch (ValidationException $e) {
            return $this->validationFailure($e);
        } catch (\Throwable $e) {
            return $this->failure($e, 'We could not change your password. Please try again.');
        }
    }

    /**
     * Sign out.
     *
     * Revokes the token used for this request.
     */
    public function logout(Request $request): JsonResponse
    {
        $this->guardian($request)->currentAccessToken()->delete();

        return $this->sendSuccess(null, 'Signed out');
    }

    /**
     * My children.
     *
     * Each child linked to the parent, with card status, balance and what the card
     * can spend now (balance + the school's overdraft limit).
     */
    public function students(Request $request): JsonResponse
    {
        try {
            return $this->sendSuccess((new ListStudentsAction())->execute($this->guardian($request)), 'Students retrieved successfully');
        } catch (\Throwable $e) {
            return $this->failure($e, 'We could not load your children. Please try again.');
        }
    }

    /**
     * One child.
     *
     * The home summary plus the overdraft limit, when the card was blocked, and the
     * online top-up range (`topup.enabled` is false when the school has not set it up).
     */
    public function student(Request $request, int $account, GetStudentAction $action): JsonResponse
    {
        try {
            return $this->sendSuccess($action->execute($this->guardian($request), $account), 'Student retrieved successfully');
        } catch (NotFoundHttpException) {
            return $this->sendNotFoundError('Student not found');
        } catch (\Throwable $e) {
            return $this->failure($e, 'We could not load this child. Please try again.');
        }
    }

    /**
     * Bills.
     *
     * The child's completed purchases in a month (`month=YYYY-MM`, default this
     * month), newest first, 15 per page, from every canteen.
     */
    public function bills(PeriodRequest $request, int $account): JsonResponse
    {
        try {
            $student = (new FindStudentAction())->execute($this->guardian($request), $account);
            [$from, $to] = $request->period();
            $bills = (new ListBillsAction())->execute($student->id, $from, $to);

            return $this->sendSuccess([
                'data' => BillResource::collection($bills->items()),
                'pagination' => [
                    'current_page' => $bills->currentPage(),
                    'last_page' => $bills->lastPage(),
                    'per_page' => $bills->perPage(),
                    'total' => $bills->total(),
                    'has_more_pages' => $bills->hasMorePages(),
                ],
                'period' => ['from' => $from, 'to' => $to],
            ], 'Bills retrieved successfully');
        } catch (NotFoundHttpException) {
            return $this->sendNotFoundError('Student not found');
        } catch (\Throwable $e) {
            return $this->failure($e, 'We could not load the bills. Please try again.');
        }
    }

    /**
     * One bill.
     *
     * Its lines, discount, tax, total and how it was paid.
     */
    public function bill(Request $request, int $account, int $sale): JsonResponse
    {
        try {
            $student = (new FindStudentAction())->execute($this->guardian($request), $account);

            return $this->sendSuccess(new BillDetailResource((new GetBillAction())->execute($student->id, $sale)), 'Bill retrieved successfully');
        } catch (NotFoundHttpException) {
            return $this->sendNotFoundError('Bill not found');
        } catch (\Throwable $e) {
            return $this->failure($e, 'We could not load this bill. Please try again.');
        }
    }

    /**
     * Pre-order report.
     *
     * The child's paid pre-order days in a month (`month=YYYY-MM`, default this
     * month), oldest first, each with its meals and bill; `items` adds the meals
     * up, and `days_count` / `items_count` / `total` are the month's totals.
     * A cancelled (refunded) order is not listed.
     */
    public function preOrderReport(PeriodRequest $request, int $account): JsonResponse
    {
        try {
            $student = (new FindStudentAction())->execute($this->guardian($request), $account);
            [$from, $to] = $request->period();

            return $this->sendSuccess([
                ...(new GetPreOrderReportAction())->execute($student->id, $from, $to),
                'period' => ['from' => $from, 'to' => $to],
            ], 'Pre-order report retrieved successfully');
        } catch (NotFoundHttpException) {
            return $this->sendNotFoundError('Student not found');
        } catch (\Throwable $e) {
            return $this->failure($e, 'We could not load the pre-order report. Please try again.');
        }
    }

    /**
     * Card statement.
     *
     * The balance brought forward, then one row for every move of the card's money
     * in the month with a running balance, and the closing balance. Written for a
     * parent: a purchase is one row (not its gross, tax and discount lines), each
     * row says in plain words what happened and carries its bill when there is one,
     * and `added` / `spent` are the month's two totals. Gateway references and
     * accounting remarks stay in the books.
     */
    public function statement(PeriodRequest $request, int $account): JsonResponse
    {
        try {
            $student = (new FindStudentAction())->execute($this->guardian($request), $account);
            [$from, $to] = $request->period();
            $statement = (new GetStatementAction())->execute($student->id, $from, $to);

            return $this->sendSuccess([
                'opening' => $statement['opening'],
                'closing' => $statement['closing'],
                'added' => $statement['added'],
                'spent' => $statement['spent'],
                'rows' => $statement['rows'],
                'period' => ['from' => $from, 'to' => $to],
            ], 'Statement retrieved successfully');
        } catch (NotFoundHttpException) {
            return $this->sendNotFoundError('Student not found');
        } catch (\Throwable $e) {
            return $this->failure($e, 'We could not load the statement. Please try again.');
        }
    }

    /**
     * Block a lost card.
     *
     * Refused at the canteen from the next tap. A parent can block but never
     * unblock — only the school office can. Returns the child as in "One child".
     */
    public function blockCard(BlockCardRequest $request, int $account, BlockCardAction $action, GetStudentAction $student): JsonResponse
    {
        try {
            $guardian = $this->guardian($request);
            $message = $action->execute($guardian, $account, $request->validated('reason'));

            return $this->sendSuccess($student->execute($guardian, $account), $message);
        } catch (NotFoundHttpException) {
            return $this->sendNotFoundError('Student not found');
        } catch (ParentPortalException $e) {
            return $this->sendError($e->getMessage(), $e->data, 422);
        } catch (\Throwable $e) {
            return $this->failure($e, 'We could not block the card. Please call the school office.');
        }
    }

    /**
     * Start a top-up.
     *
     * Opens a QPay payment and returns the form to post to QPay (`payment.url` +
     * `payment.fields`). QPay returns the parent to the portal's `#/topups/{pun}`.
     * 422 when the amount is outside the school's range, an earlier top-up is still
     * being confirmed, or online top-up is not set up. While an earlier top-up is
     * still being confirmed the error carries `data.retry_at` (ISO 8601), the moment
     * paying becomes possible again — the portal counts down to it — and `data.pun`,
     * that earlier top-up's reference, which the portal links to `#/topups/{pun}`.
     * A credit card top-up held by a debit card one also carries `data.confirmable`:
     * resend it with `confirm_pending: true` once the parent confirms they did not pay
     * the debit card one.
     */
    public function startTopup(StartTopupRequest $request, int $account, StartTopupAction $action): JsonResponse
    {
        try {
            return $this->sendSuccess($action->execute($request, $this->guardian($request), $account), 'Top-up started', 201);
        } catch (NotFoundHttpException) {
            return $this->sendNotFoundError('Student not found');
        } catch (ParentPortalException $e) {
            return $this->sendError($e->getMessage(), $e->data, 422);
        } catch (\Throwable $e) {
            return $this->failure($e, 'We could not start the payment. Please try again.');
        }
    }

    /**
     * Top-up result.
     *
     * Where a top-up stands. Poll while `status` is `pending`: QPay's result can
     * arrive a moment after the parent is back. `balance` is the card's new balance
     * once it succeeded.
     */
    public function topup(Request $request, string $pun, GetTopupAction $action): JsonResponse
    {
        try {
            return $this->sendSuccess(new TopupResource($action->execute($this->guardian($request), $pun)), 'Top-up retrieved successfully');
        } catch (ModelNotFoundException) {
            return $this->sendNotFoundError('Top-up not found');
        } catch (\Throwable $e) {
            return $this->failure($e, 'We could not load this payment. Please try again.');
        }
    }

    /**
     * Cancel a top-up.
     *
     * For a parent who opened QPay's page and left without paying. Allowed once the
     * payment is 20 minutes old: QPay is asked, and only its answer that it never
     * received the payment cancels it (`status` becomes `failed`). If QPay says it
     * was paid, the card is credited and `status` is `success`. 422 with
     * `data.retry_at` (ISO 8601) while it is too early or QPay gave no answer.
     */
    public function cancelTopup(Request $request, string $pun, CancelTopupAction $action): JsonResponse
    {
        try {
            $transaction = $action->execute($this->guardian($request), $pun);
            $message = match ($transaction->status) {
                QpayTransaction::STATUS_FAILED => 'Payment cancelled. QPay confirmed no money was taken.',
                QpayTransaction::STATUS_SUCCESS => 'QPay says this payment went through, so it was added to the card.',
                default => 'QPay has answered: the payment is '.strtolower($transaction->statusLabel()).'.',
            };

            return $this->sendSuccess(new TopupResource($transaction), $message);
        } catch (ModelNotFoundException) {
            return $this->sendNotFoundError('Top-up not found');
        } catch (ParentPortalException $e) {
            return $this->sendError($e->getMessage(), $e->data, 422);
        } catch (\Throwable $e) {
            return $this->failure($e, 'We could not cancel this payment. Please try again.');
        }
    }

    /**
     * QPay return.
     *
     * QPay posts the payment result here from the parent's browser (no token: it is
     * authenticated by QPay's secure hash and re-checked with the inquiry API), and
     * the browser is sent on to the portal's result page.
     */
    public function qpayReturn(Request $request): Response
    {
        $raw = (string) $request->getContent();
        $pun = QPayClient::parseResponse($raw)['values']['PUN'] ?? null;

        $failed = false;
        try {
            $transaction = (new HandleReturnAction())->execute($raw);
        } catch (\Throwable $e) {
            // Left pending: the scheduled inquiry (qpay:inquire-pending) settles it,
            // and the result page keeps checking.
            report($e);
            [$transaction, $failed] = [null, true];
        }

        $link = StudentSettings::current()->portalLink(match (true) {
            (bool) $transaction => 'topups/'.$transaction->pun,
            $failed && filled($pun) => 'topups/'.rawurlencode($pun),
            default => '?payment=unmatched',
        });

        if (! $link) {
            Log::warning('QPay return with no parent portal address to send the parent to', ['pun' => $pun]);

            return response('Payment received. Open the parent portal to see the result.', 200)->header('Content-Type', 'text/plain');
        }

        return redirect()->away($link);
    }

    /**
     * Credit card return.
     *
     * The Mastercard Gateway sends the parent's browser here from its payment page
     * (after paying, or `final=1` after their last declined try). The order is read
     * back from the gateway and settled, and the browser is sent on to the portal's
     * result page.
     */
    public function mpgsReturn(Request $request, string $pun): Response
    {
        return $this->backFromCardPage($pun, cancelled: false, final: $request->boolean('final'));
    }

    /**
     * Credit card cancel.
     *
     * The parent pressed Cancel on the card payment page, or it timed out. Settled
     * like a return; a payment the gateway holds no money for becomes `cancelled`.
     */
    public function mpgsCancel(string $pun): Response
    {
        return $this->backFromCardPage($pun, cancelled: true);
    }

    /**
     * Credit card webhook.
     *
     * The Mastercard Gateway posts a checkout's outcome here, server to server.
     * Answered 2xx once handled (or not ours), 401 for a wrong secret and 503 when
     * the order could not be read back, so the gateway sends it again.
     */
    public function mpgsNotification(Request $request): JsonResponse
    {
        try {
            $response = (new MpgsHandleNotificationAction())->execute($request->header('X-Notification-Secret'), $request->json()->all());
        } catch (\Throwable $e) {
            return $this->failure($e, 'Notification could not be processed');
        }

        return $response['success']
            ? $this->sendSuccess(null, $response['message'])
            : $this->sendError($response['message'], [], $response['status']);
    }

    private function backFromCardPage(string $pun, bool $cancelled, bool $final = false): Response
    {
        try {
            $transaction = (new MpgsHandleReturnAction())->execute($pun, $cancelled, $final);
        } catch (\Throwable $e) {
            // Left pending: the scheduled inquiry settles it, and the result page keeps checking.
            report($e);
            $transaction = QpayTransaction::where('pun', $pun)->first();
        }

        $link = StudentSettings::current()->portalLink($transaction ? 'topups/'.$transaction->pun : '?payment=unmatched');
        if (! $link) {
            Log::warning('Card payment return with no parent portal address to send the parent to', ['pun' => $pun]);

            return response('Payment received. Open the parent portal to see the result.', 200)->header('Content-Type', 'text/plain');
        }

        return redirect()->away($link);
    }

    private function guardian(Request $request): Guardian
    {
        return $request->user('parent');
    }

    private function validationFailure(ValidationException $e): JsonResponse
    {
        return $this->sendError((string) collect($e->errors())->flatten()->first(), $e->errors(), $e->status);
    }

    private function failure(\Throwable $e, string $message): JsonResponse
    {
        report($e);

        return $this->sendServerError($message);
    }
}
