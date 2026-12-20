<?php

namespace App\Actions\Ticket;

use App\Models\Ticket;
use Exception;
use Illuminate\Support\Facades\DB;

class ReorderAction
{
    /**
     * Put the listed cards of one column in the given order, top first.
     *
     * The cards swap their existing sort values among themselves, so cards the
     * board did not show (filtered out, or past the column limit) keep their place.
     *
     * @param  list<int>  $ids
     * @return array{success: bool, message: string}
     */
    public function execute(string $status, array $ids): array
    {
        try {
            DB::transaction(function () use ($status, $ids): void {
                $ids = array_values(array_unique(array_map('intval', $ids)));
                $tickets = Ticket::query()->where('status', $status)->whereIn('id', $ids)->lockForUpdate()->get(['id', 'sort_order'])->keyBy('id');
                if ($tickets->count() !== count($ids)) {
                    throw new Exception('The board changed in the meantime — reload and try again.', 1);
                }

                $slots = $tickets->pluck('sort_order')->sortDesc()->values()->all();
                foreach ($slots as $index => $slot) {
                    if ($index > 0 && $slot >= $slots[$index - 1]) {
                        $slots[$index] = $slots[$index - 1] - 1;
                    }
                }

                foreach ($ids as $index => $id) {
                    if ($tickets[$id]->sort_order !== $slots[$index]) {
                        Ticket::query()->whereKey($id)->update(['sort_order' => $slots[$index]]);
                    }
                }
            });

            $return['success'] = true;
            $return['message'] = 'Order saved.';
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
