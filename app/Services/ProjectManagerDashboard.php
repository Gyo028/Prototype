<?php

namespace App\Services;

use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Models\Billing;
use App\Models\Contract;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use Illuminate\Support\Carbon;

/**
 * The Project Manager's dashboard: this week's schedule, the request pipeline for a month
 * or a quarter, unpaid bills, the deadlines of the next 7 days, and the ongoing projects
 * by stage. Everything but the pipeline shows the present, whatever period is picked.
 */
class ProjectManagerDashboard
{
    /** Days shown in "This week", today included. */
    public const WEEK_DAYS = 7;

    /** Days ahead "Coming deadlines" looks; past-due ones are always shown. */
    public const DEADLINE_DAYS = 7;

    /** Unpaid bills listed; the rest are counted. */
    public const BILLS_SHOWN = 5;

    public const MILESTONE_LABELS = [
        'event' => 'Event day',
        'consultation' => 'Consultation',
        'ocular' => 'Ocular visit',
        'fabrication' => 'Fabrication',
        'installation' => 'Installation',
        'delivery' => 'Delivery',
        'egress' => 'Pull-out',
    ];

    public function __construct(
        private readonly CalendarMilestones $milestones,
        private readonly Billings $billings,
        private readonly OwnerDashboard $owner,
        private readonly ProjectManagerDashboardStatements $statements,
    ) {}

    private function today(): Carbon
    {
        return Carbon::now(AppointmentScheduler::TIMEZONE)->startOfDay();
    }

    /* ---------------- Period (the pipeline only) ---------------- */

    /**
     * The pipeline's period, or this month when none (or an invalid one) is given.
     *
     * @return array{type: string, value: string, label: string}
     */
    public function period(?string $type, ?string $value): array
    {
        $valid = ($type === 'month' && $value !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value))
            || ($type === 'quarter' && $value !== null && preg_match('/^\d{4}-Q[1-4]$/', $value));

        $period = $valid ? ['type' => $type, 'value' => $value] : ['type' => 'month', 'value' => $this->today()->format('Y-m')];

        return [...$period, 'label' => $this->owner->label($period['type'], $period['value'])];
    }

    /**
     * Months and quarters from the first service request up to now, newest first.
     *
     * @return array{month: list<array{value: string, label: string}>, quarter: list<array{value: string, label: string}>}
     */
    public function periods(): array
    {
        $first = ServiceRequest::query()->min('request_date');
        $today = $this->today();
        $start = $first ? Carbon::parse($first)->startOfMonth() : $today->copy()->startOfMonth();
        if ($start->gt($today)) {
            $start = $today->copy()->startOfMonth();
        }

        $periods = ['month' => [], 'quarter' => []];
        for ($m = $today->copy()->startOfMonth(); $m->gte($start); $m->subMonthNoOverflow()) {
            $periods['month'][] = ['value' => $m->format('Y-m'), 'label' => $m->format('F Y')];
            $q = $m->year.'-Q'.$m->quarter;
            if (! in_array($q, array_column($periods['quarter'], 'value'), true)) {
                $periods['quarter'][] = ['value' => $q, 'label' => $this->owner->label('quarter', $q)];
            }
        }

        return $periods;
    }

    /* ---------------- Request pipeline ---------------- */

    /**
     * Requests received in the period, and how far those same requests have gone since:
     * approved, booked (reservation fee verified) and contract verified.
     *
     * @param  array{type: string, value: string, label: string}  $period
     * @return array{label: string, received: int, pending: int, approved: int, rejected: int, booked: int, contracted: int, rate: int, statement: string}
     */
    public function pipeline(array $period): array
    {
        [$start, $end] = $this->range($period);

        $requests = ServiceRequest::query()
            ->select(['service_request_id', 'request_status', 'request_date'])
            ->whereBetween('request_date', [$start->toDateString(), $end->toDateString()])
            ->with([
                'project:project_id,service_request_id,current_status_id',
                'project.status:status_id,status_name,sequence_order',
                'project.reservationFee',
                'project.reservationFee.payments',
                'project.contracts:contract_id,project_id,status',
            ])
            ->get();

        $bookedOrder = ProjectStatus::query()->where('status_name', ProjectStatus::BOOKED)->value('sequence_order');

        $approved = $requests->where('request_status', ServiceRequest::STATUS_APPROVED);
        $booked = $approved->filter(function (ServiceRequest $r) use ($bookedOrder) {
            $project = $r->project;
            if (! $project) {
                return false;
            }
            if ($project->reservationFee && $this->billings->isPaid($project->reservationFee)) {
                return true;
            }
            $status = $project->status;

            // Projects past Booked paid their fee, even where no bill was recorded (older data).
            return $status && $status->status_name !== ProjectStatus::CANCELLED && $status->sequence_order >= $bookedOrder;
        });
        $contracted = $approved->filter(fn (ServiceRequest $r) => $r->project?->contracts->contains('status', Contract::STATUS_VERIFIED));

        $figures = [
            'received' => $requests->count(),
            'pending' => $requests->where('request_status', ServiceRequest::STATUS_PENDING)->count(),
            'approved' => $approved->count(),
            'rejected' => $requests->where('request_status', ServiceRequest::STATUS_REJECTED)->count(),
            'booked' => $booked->count(),
            'contracted' => $contracted->count(),
        ];

        return [
            'label' => $period['label'],
            ...$figures,
            'rate' => $figures['approved'] > 0 ? (int) floor($figures['booked'] / $figures['approved'] * 100) : 0,
            'statement' => $this->statements->pipeline($figures, $period['label']),
        ];
    }

    /* ---------------- This week ---------------- */

    /**
     * Milestones from today through the next 6 days, grouped by day. Work that started
     * earlier and is still running shows under today.
     *
     * @return list<array{date: string, items: list<array<string, mixed>>}>
     */
    public function week(): array
    {
        $today = $this->today();
        $last = $today->copy()->addDays(self::WEEK_DAYS - 1);

        $all = collect($this->milestones->forMonth($today->copy()->startOfMonth()));
        if ($last->month !== $today->month) {
            $all = $all->concat($this->milestones->forMonth($last->copy()->startOfMonth()));
        }

        $items = $all->unique(fn ($m) => $m['type'].':'.$m['id'])
            ->filter(fn ($m) => $m['startDate'] <= $last->toDateString() && $m['endDate'] >= $today->toDateString())
            ->map(function ($m) use ($today) {
                $day = max($m['startDate'], $today->toDateString());
                $span = $m['startDate'] !== $m['endDate'];

                return [
                    'day' => $day,
                    'projectId' => $m['projectId'],
                    'code' => $m['code'],
                    'title' => $m['title'],
                    'type' => $m['type'],
                    'label' => self::MILESTONE_LABELS[$m['type']] ?? ucfirst($m['type']),
                    'time' => $m['time'],
                    'until' => $span ? $m['endDate'] : null,
                    'continues' => $m['startDate'] < $today->toDateString(),
                ];
            })
            ->sortBy(fn ($m) => $m['day'].' '.($m['time'] ?? '00:00').' '.$m['code'])
            ->values();

        return $items->groupBy('day')
            ->map(fn ($group, $day) => ['date' => $day, 'items' => $group->map(fn ($m) => collect($m)->except('day')->all())->values()->all()])
            ->values()
            ->all();
    }

    /* ---------------- Unpaid bills ---------------- */

    /**
     * Bills not yet paid, overdue first and then by due date, on projects that are not
     * cancelled.
     *
     * @return array{total: float, count: int, shown: list<array<string, mixed>>}
     */
    public function unpaidBills(): array
    {
        $today = $this->today();
        $cancelledId = ProjectStatus::idFor(ProjectStatus::CANCELLED);

        $bills = Billing::query()
            ->select(['billing_id', 'project_id', 'amount', 'billing_type', 'status', 'due_date', 'description', 'dispute_status', 'issued_at'])
            ->where('status', '!=', Billing::STATUS_PAID)
            ->whereHas('project', fn ($q) => $q->where('current_status_id', '!=', $cancelledId))
            ->with([
                'payments',
                'project:project_id,project_code,service_request_id',
            ])
            ->get()
            ->reject(fn (Billing $b) => $this->billings->isPaid($b))
            ->sortBy(fn (Billing $b) => ($b->due_date?->toDateString() ?? '9999-12-31').' '.$b->billing_id)
            ->values();

        $types = [
            Billing::TYPE_RESERVATION_FEE => 'Reservation fee',
            Billing::TYPE_FINAL_BILLING => 'Final bill',
            Billing::TYPE_ADDITIONAL_CHARGE => 'Additional charge',
        ];

        return [
            'total' => round((float) $bills->sum(fn (Billing $b) => (float) $b->amount), 2),
            'count' => $bills->count(),
            'shown' => $bills->take(self::BILLS_SHOWN)->map(function (Billing $b) use ($today, $types) {
                $state = $this->billings->state($b);
                $daysLate = $b->due_date && $b->due_date->lt($today) ? (int) $b->due_date->diffInDays($today) : 0;

                return [
                    'id' => $b->billing_id,
                    'code' => (string) $b->project?->project_code,
                    'type' => $types[$b->billing_type] ?? 'Bill',
                    'amount' => (float) $b->amount,
                    'dueDate' => $b->due_date?->toDateString(),
                    'daysLate' => $daysLate,
                    'note' => match ($state) {
                        Billings::STATE_UNDER_REVIEW => 'Payment to verify',
                        Billings::STATE_DISPUTED => 'Disputed',
                        default => null,
                    },
                ];
            })->values()->all(),
        ];
    }

    /* ---------------- Coming deadlines ---------------- */

    /**
     * Design deadlines the Design Specialist still owes a version for, and fabrication or
     * installation target dates not yet done: up to 7 days ahead, plus any that have passed.
     *
     * @return list<array{kind: string, projectId: int, code: string, title: string, date: string, overdue: bool, who: string|null}>
     */
    public function deadlines(): array
    {
        $today = $this->today();
        $until = $today->copy()->addDays(self::DEADLINE_DAYS)->toDateString();
        $title = ['serviceRequest:service_request_id,customer_id,event_type_id,request_type,project_title', 'serviceRequest.customer:customer_id,first_name,last_name', 'serviceRequest.eventType:event_type_id,event_type_name'];

        $design = Project::query()
            ->whereNotNull('design_deadline')
            ->where('design_deadline', '<=', $until)
            ->where('current_status_id', ProjectStatus::idFor(ProjectStatus::DESIGNING))
            ->with(['status', 'designProposals', 'designSpecialist:employee_id,first_name,last_name', ...$title])
            ->get()
            ->filter(fn (Project $p) => DesignDeadlines::designerWorking($p))
            ->map(fn (Project $p) => [
                'kind' => 'Design deadline',
                'projectId' => $p->project_id,
                'code' => (string) $p->project_code,
                'title' => CustomerProjectController::titleOf($p->serviceRequest),
                'date' => Carbon::parse($p->design_deadline)->toDateString(),
                'overdue' => Carbon::parse($p->design_deadline)->lt($today),
                'who' => $p->designSpecialist?->full_name,
            ]);

        $work = ProjectSchedule::query()
            ->whereIn('schedule_type', [ProjectSchedule::TYPE_FABRICATION, ProjectSchedule::TYPE_INSTALLATION])
            ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
            ->whereNull('completed_at')
            ->where('end_datetime', '<=', $until.' 23:59:59')
            ->whereHas('project', fn ($q) => $q->where('current_status_id', '!=', ProjectStatus::idFor(ProjectStatus::CANCELLED)))
            ->with(['project:project_id,project_code,service_request_id', ...array_map(fn ($r) => "project.{$r}", $title)])
            ->get()
            ->map(fn (ProjectSchedule $s) => [
                'kind' => $s->schedule_type === ProjectSchedule::TYPE_FABRICATION ? 'Fabrication target' : 'Installation target',
                'projectId' => $s->project_id,
                'code' => (string) $s->project->project_code,
                'title' => CustomerProjectController::titleOf($s->project->serviceRequest),
                'date' => $s->end_datetime->toDateString(),
                'overdue' => $s->end_datetime->copy()->startOfDay()->lt($today),
                'who' => null,
            ]);

        return $design->concat($work)
            ->sortBy(fn ($d) => $d['date'].' '.$d['code'])
            ->values()
            ->all();
    }

    /* ---------------- Ongoing projects ---------------- */

    /**
     * Ongoing projects by stage (completed and cancelled left out), with the statement.
     *
     * @return array{total: int, stages: list<array{label: string, count: int, phase: string}>, statement: string}
     */
    public function ongoing(): array
    {
        $stages = collect($this->owner->projects()['stages'])->reject(fn ($s) => $s['phase'] === 'closed')->values()->all();

        return [
            'total' => (int) array_sum(array_column($stages, 'count')),
            'stages' => $stages,
            'statement' => $this->statements->ongoing($stages),
        ];
    }

    /**
     * @param  array{type: string, value: string}  $period
     * @return array{0: Carbon, 1: Carbon}
     */
    private function range(array $period): array
    {
        if ($period['type'] === 'quarter') {
            [$year, $q] = explode('-Q', $period['value']);
            $start = Carbon::create((int) $year, ((int) $q - 1) * 3 + 1, 1)->startOfDay();

            return [$start, $start->copy()->endOfQuarter()->startOfDay()];
        }

        $start = Carbon::createFromFormat('Y-m-d', "{$period['value']}-01")->startOfDay();

        return [$start, $start->copy()->endOfMonth()->startOfDay()];
    }
}
