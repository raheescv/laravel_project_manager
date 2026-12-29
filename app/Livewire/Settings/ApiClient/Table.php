<?php

namespace App\Livewire\Settings\ApiClient;

use App\Actions\Settings\ApiClient\CreateAction;
use App\Actions\Settings\ApiClient\DeleteAction;
use App\Actions\Settings\ApiClient\IssueTokenAction;
use App\Actions\Settings\ApiClient\RevokeTokenAction;
use App\Actions\Settings\ApiClient\UpdateAction;
use App\Models\ApiClient;
use App\Models\PropertyGroup;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Table extends Component
{
    use WithPagination;

    /** Which step the pop-up shows: form (add or edit), token (renew) or created (copy the new token). */
    #[Locked]
    public string $step = 'form';

    public string $name = '';

    /** @var list<int|string> */
    public array $property_group_ids = [];

    /** The client the pop-up is open for; null while adding a new one. */
    #[Locked]
    public ?int $editingId = null;

    public int $days = 365;

    /** The token just issued: shown once, gone when the pop-up closes. */
    #[Locked]
    public ?string $newToken = null;

    #[Locked]
    public ?string $newTokenFor = null;

    protected $paginationTheme = 'bootstrap';

    public function add(): void
    {
        abort_unless(auth()->user()?->can('api client.create'), 403);

        $this->resetForm();
        $this->dispatch('api-client-modal-open');
    }

    public function create(): void
    {
        abort_unless(auth()->user()?->can('api client.create'), 403);

        $this->run(function (): string {
            $client = $this->unwrap((new CreateAction())->execute([
                'name' => $this->name,
                'property_group_ids' => $this->property_group_ids,
            ], Auth::id()));
            $this->issue($client);

            return 'API client created';
        });
    }

    public function edit(int $id): void
    {
        abort_unless(auth()->user()?->can('api client.create'), 403);

        $client = ApiClient::with('groups:id')->findOrFail($id);
        $this->resetForm();
        $this->editingId = $client->id;
        $this->name = $client->name;
        $this->property_group_ids = $client->groups->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->dispatch('api-client-modal-open');
    }

    public function update(): void
    {
        abort_unless(auth()->user()?->can('api client.create'), 403);

        $this->run(function (): string {
            $this->unwrap((new UpdateAction())->execute([
                'name' => $this->name,
                'property_group_ids' => $this->property_group_ids,
            ], (int) $this->editingId, Auth::id()));
            $this->dispatch('api-client-modal-close');

            return 'Saved. The current token keeps working.';
        });
    }

    public function resetForm(): void
    {
        $this->reset('step', 'name', 'property_group_ids', 'editingId', 'days', 'newToken', 'newTokenFor');
    }

    public function renew(int $id): void
    {
        abort_unless(auth()->user()?->can('api client.create'), 403);

        $client = ApiClient::findOrFail($id);
        $this->resetForm();
        $this->editingId = $client->id;
        $this->name = $client->name;
        $this->step = 'token';
        $this->dispatch('api-client-modal-open');
    }

    public function replaceToken(): void
    {
        abort_unless(auth()->user()?->can('api client.create'), 403);

        $this->run(function (): string {
            $this->issue(ApiClient::findOrFail((int) $this->editingId));

            return 'New token created. The old one no longer works.';
        });
    }

    public function revoke(int $id): void
    {
        abort_unless(auth()->user()?->can('api client.revoke'), 403);

        $this->run(function () use ($id): string {
            $this->unwrap((new RevokeTokenAction())->execute($id, Auth::id()));

            return 'Access revoked.';
        });
    }

    public function delete(int $id): void
    {
        abort_unless(auth()->user()?->can('api client.revoke'), 403);

        $this->run(function () use ($id): string {
            $this->unwrap((new DeleteAction())->execute($id));

            return 'API client deleted.';
        });
    }

    private function issue(ApiClient $client): void
    {
        $this->newToken = $this->unwrap((new IssueTokenAction())->execute($client->id, $this->days, Auth::id()));
        $this->newTokenFor = $client->name;
        $this->step = 'created';
    }

    /** @param  callable(): string  $work */
    private function run(callable $work): void
    {
        try {
            DB::beginTransaction();
            $message = $work();
            DB::commit();
            $this->dispatch('success', ['message' => $message]);
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->reset('newToken', 'newTokenFor');
            $this->dispatch('error', ['message' => $th->getMessage()]);
        }
    }

    /** @param  array{success: bool, message: string, data?: mixed}  $response */
    private function unwrap(array $response): mixed
    {
        if (! $response['success']) {
            throw new \Exception($response['message']);
        }

        return $response['data'] ?? null;
    }

    public function render(): View
    {
        return view('livewire.settings.api-client.table', [
            'clients' => ApiClient::with(['groups:id,name', 'activeToken'])->latest('id')->paginate(20),
            'groups' => PropertyGroup::orderBy('name')->pluck('name', 'id'),
            'lifetimes' => ApiClient::TOKEN_LIFETIMES,
            'endpoint' => route('api.v1.partner.units.index'),
        ]);
    }
}
