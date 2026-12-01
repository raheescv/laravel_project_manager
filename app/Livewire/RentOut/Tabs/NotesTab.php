<?php

namespace App\Livewire\RentOut\Tabs;

use App\Livewire\RentOut\Concerns\ExportsAgreementTab;
use App\Models\RentOut;
use App\Models\RentOutNote;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Component;

class NotesTab extends Component
{
    use ExportsAgreementTab;

    public $rentOutId;

    public $newNote = '';

    public function mount($rentOutId)
    {
        $this->rentOutId = $rentOutId;
    }

    #[On('rent-out-updated')]
    public function refresh() {}

    public function addNote()
    {
        abort_unless(auth()->user()?->can('rent out note.create'), 403);
        if (trim($this->newNote) === '') {
            return;
        }

        try {
            $rentOut = RentOut::find($this->rentOutId);
            DB::beginTransaction();
            $rentOut->notes()->create([
                'tenant_id' => $rentOut->tenant_id,
                'branch_id' => $rentOut->branch_id,
                'note' => $this->newNote,
                'created_by' => Auth::id(),
            ]);
            DB::commit();
            $this->newNote = '';
            $this->dispatch('success', message: 'Note added successfully.');
        } catch (\Exception $e) {
            DB::rollback();
            $this->dispatch('error', message: $e->getMessage());
        }
    }

    public function deleteNote($id)
    {
        abort_unless(auth()->user()?->can('rent out note.delete'), 403);
        try {
            $rentOut = RentOut::find($this->rentOutId);
            DB::beginTransaction();
            $note = $rentOut->notes()->find($id);
            if ($note) {
                $note->delete();
            }
            DB::commit();
            $this->dispatch('success', message: 'Note deleted successfully.');
        } catch (\Exception $e) {
            DB::rollback();
            $this->dispatch('error', message: $e->getMessage());
        }
    }

    protected function exportSlug(): string
    {
        return 'notes';
    }

    protected function exportHeadings(): array
    {
        return ['#', 'Note', 'Created By', 'Created At'];
    }

    protected function exportRows(): array
    {
        $notes = RentOut::with('notes.creator')->find($this->rentOutId)?->notes ?? collect();

        return $notes->values()
            ->map(fn (RentOutNote $note, int $index): array => [
                $index + 1,
                $note->note,
                $note->creator?->name,
                $note->created_at?->format('d-m-Y H:i'),
            ])
            ->all();
    }

    public function render()
    {
        $rentOut = RentOut::with('notes.creator')->find($this->rentOutId);
        $mentionUsers = User::query()->active()->orderBy('name')->pluck('name')->unique()->values();

        return view('livewire.rent-out.tabs.notes-tab', ['rentOut' => $rentOut, 'mentionUsers' => $mentionUsers]);
    }
}
