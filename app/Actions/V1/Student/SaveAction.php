<?php

namespace App\Actions\V1\Student;

use App\Actions\Student\CreateAction;
use App\Actions\Student\UpdateAction;
use App\Http\Requests\V1\Student\SaveRequest;
use App\Models\StudentDetail;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Add or edit a student from the app — the web student form's CreateAction /
 * UpdateAction with the camelCase payload mapped to their fields.
 *
 * Only the fields the app edits are passed, so an edit leaves the rest as they
 * are (photo, nationality, school branch, the linked card). A new student
 * belongs to the branch the app is working in.
 */
class SaveAction
{
    /**
     * Fields the app may leave out (its form no longer asks for them): written
     * only when sent, so an edit keeps what the web set. A new student without a
     * status is Active; an edit without one keeps theirs.
     *
     * @var array<string, string>
     */
    private const OPTIONAL_FIELDS = [
        'status' => 'status',
        'mobile' => 'mobile',
        'email' => 'email',
        'idNo' => 'id_no',
        'description' => 'description',
    ];

    /**
     * @return array{message: string, student: array<string, mixed>}
     */
    public function execute(SaveRequest $request, ?int $accountId = null): array
    {
        $user = $request->user();
        $data = [
            'name' => trim((string) $request->validated('name')),
            'admission_no' => trim((string) $request->validated('admissionNo')),
            'gender' => (string) $request->validated('gender', ''),
            'dob' => (string) $request->validated('dob', ''),
            'grade' => trim((string) $request->validated('grade', '')),
            'section' => trim((string) $request->validated('section', '')),
            'guardians' => array_map(fn (array $guardian) => [
                'name' => trim((string) ($guardian['name'] ?? '')),
                'mobile' => trim((string) ($guardian['mobile'] ?? '')),
                'email' => trim((string) ($guardian['email'] ?? '')),
                'relation' => (string) ($guardian['relation'] ?? 'guardian'),
                'is_primary' => (bool) ($guardian['isPrimary'] ?? false),
            ], $request->validated('guardians', [])),
        ];
        foreach (self::OPTIONAL_FIELDS as $key => $column) {
            if ($request->exists($key)) {
                $data[$column] = trim((string) $request->validated($key, ''));
            }
        }
        if ($accountId && ! array_key_exists('status', $data)) {
            $data['status'] = StudentDetail::query()->where('account_id', $accountId)->value('status');
        }
        if (! $accountId) {
            $data['branch_id'] = $user->operatingBranchId($request->input('branch_id'));
        }

        $response = DB::transaction(function () use ($data, $accountId, $user) {
            $response = $accountId
                ? (new UpdateAction())->execute($data, $accountId, (int) $user->id)
                : (new CreateAction())->execute($data, (int) $user->id);
            if (! $response['success']) {
                throw new RuntimeException($response['message']);
            }

            return $response;
        });

        return [
            'message' => $response['message'],
            'student' => (new DetailAction())->execute((int) $response['data']->id),
        ];
    }
}
