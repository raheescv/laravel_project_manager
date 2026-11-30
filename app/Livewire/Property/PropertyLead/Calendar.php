<?php

namespace App\Livewire\Property\PropertyLead;

use App\Models\PropertyLead;
use App\Support\LeadOptions;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Livewire\Component;

class Calendar extends Component
{
    /** Lead statuses that put a meeting on the calendar and count as a task. */
    public const MEETING_STATUSES = ['Visit Scheduled', 'Follow Up', 'Call Back', 'Follow Up For Visit'];

    /**
     * Keyed on meeting_date, not meeting_datetime: that column is generated from
     * date + time and stays NULL when no time was entered, which hid those
     * meetings from the calendar while "Today's Tasks" still counted them.
     *
     * @return Builder<PropertyLead>
     */
    protected function meetingsQuery(): Builder
    {
        return PropertyLead::query()
            ->whereNotNull('meeting_date')
            ->whereIn('status', self::MEETING_STATUSES)
            ->when(session('branch_id'), fn ($q) => $q->where('branch_id', session('branch_id')));
    }

    public function getData(Request $request): JsonResponse
    {
        $leads = $this->meetingsQuery()
            ->with('assignee:id,name')
            ->when($request->employee_id, fn ($q, $v) => $q->where('assigned_to', $v))
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->when($request->type, fn ($q, $v) => $q->where('type', $v))
            ->when($request->start, fn ($q, $v) => $q->whereDate('meeting_date', '>=', Carbon::parse($v)->toDateString()))
            ->when($request->end, fn ($q, $v) => $q->whereDate('meeting_date', '<', Carbon::parse($v)->toDateString()))
            ->select('id', 'name', 'mobile', 'assigned_to', 'meeting_date', 'meeting_time', 'status', 'type')
            ->get();

        $events = $leads->map(function ($lead) {
            $event = [
                'id' => $lead->id,
                'title' => trim(($lead->name ?? '').' - '.($lead->mobile ?? '').' - '.($lead->assignee->name ?? '')),
                'url' => route('property::lead::edit', $lead->id),
                'classNames' => [$this->cssClass($lead->status)],
                'extendedProps' => [
                    'assignee' => $lead->assignee->name ?? 'Unassigned',
                    'mobile' => $lead->mobile,
                    'status' => $lead->status,
                    'type' => $lead->type,
                ],
            ];

            if (blank($lead->meeting_time)) {
                return $event + ['start' => $lead->meeting_date->format('Y-m-d'), 'allDay' => true];
            }

            $start = Carbon::parse($lead->meeting_date->format('Y-m-d').' '.$lead->meeting_time);

            // Wall-clock, no offset: FullCalendar draws in the viewer's
            // device timezone and would otherwise shift every meeting.
            return $event + [
                'start' => $start->format('Y-m-d\TH:i:s'),
                'end' => $start->copy()->addHour()->format('Y-m-d\TH:i:s'),
            ];
        });

        return response()->json($events);
    }

    protected function cssClass(?string $status): string
    {
        return match ($status) {
            'Visit Scheduled' => 'lead-event-visit-scheduled',
            'Follow Up' => 'lead-event-follow-up',
            'Call Back' => 'lead-event-call-back',
            'Follow Up For Visit' => 'lead-event-follow-up-visit',
            default => 'lead-event-default',
        };
    }

    public function render()
    {
        $leadsThisMonth = PropertyLead::query()
            ->when(session('branch_id'), fn ($q) => $q->where('branch_id', session('branch_id')))
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->count();

        $todaysTasks = $this->meetingsQuery()
            ->whereDate('meeting_date', now()->toDateString())
            ->count();

        return view('livewire.property.property-lead.calendar', [
            'statuses' => array_combine(self::MEETING_STATUSES, self::MEETING_STATUSES),
            'types' => leadTypes(),
            'salesUsers' => LeadOptions::assignees(),
            'leadsThisMonth' => $leadsThisMonth,
            'todaysTasks' => $todaysTasks,
        ]);
    }
}
