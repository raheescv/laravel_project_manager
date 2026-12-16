<?php

namespace App\Services\Appointment;

use App\Models\Product;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * When each service of an appointment takes place. Every service has its own
 * start and end; the appointment runs from the first start to the last end.
 */
class ServiceTimes
{
    /**
     * Gives each service its time: its own `start_time` and `minutes` when sent,
     * else right after the one before it (the first at $start) for as long as
     * the service takes.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public static function inSequence(array $items, CarbonInterface $start): array
    {
        $lengths = self::lengths($items);
        $next = $start;

        return array_map(function (array $item, int $length) use (&$next): array {
            $from = empty($item['start_time']) ? $next : Carbon::parse($item['start_time']);
            $next = $from->copy()->addMinutes((int) ($item['minutes'] ?? 0) ?: $length);
            unset($item['minutes']);

            return [...$item, 'start_time' => self::format($from), 'end_time' => self::format($next)];
        }, $items, $lengths);
    }

    /**
     * Shares the appointment's time out over its services, one after another,
     * by how long each takes: for callers that only know the appointment's window.
     *
     * @param  array<array-key, array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public static function sharing(array $items, CarbonInterface $start, CarbonInterface $end): array
    {
        $items = array_values($items);
        $lengths = self::lengths($items);
        $scale = $start->diffInMinutes($end) / max(1, array_sum($lengths));
        $at = fn (int $minutes): string => self::format($start->copy()->addMinutes((int) round($minutes * $scale)));

        $done = 0;
        foreach ($items as $index => $item) {
            $items[$index] = [...$item, 'start_time' => $at($done), 'end_time' => $at($done += $lengths[$index])];
        }

        return $items;
    }

    /**
     * Whether every service already has its time.
     *
     * @param  array<array-key, array<string, mixed>>  $items
     */
    public static function complete(array $items): bool
    {
        return collect($items)->every(fn (array $item): bool => ! empty($item['start_time']) && ! empty($item['end_time']));
    }

    /**
     * From the first start to the last end.
     *
     * @param  iterable<array-key, mixed>  $items  arrays or models with start_time and end_time
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function window(iterable $items): array
    {
        $items = collect($items);

        return [
            Carbon::parse($items->map(fn ($item): string => self::format(Carbon::parse($item['start_time'])))->min()),
            Carbon::parse($items->map(fn ($item): string => self::format(Carbon::parse($item['end_time'])))->max()),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<int>
     */
    private static function lengths(array $items): array
    {
        $services = Product::query()->whereKey(array_column($items, 'service_id'))->get(['id', 'time'])->keyBy('id');

        return array_map(fn (array $item): int => CalendarService::minutesFor($services->get($item['service_id'])), $items);
    }

    private static function format(CarbonInterface $time): string
    {
        return $time->format('Y-m-d H:i:s');
    }
}
