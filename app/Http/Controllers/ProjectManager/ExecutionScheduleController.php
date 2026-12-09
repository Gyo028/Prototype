<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Models\AppointmentOutcomeFile;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Services\ConsultationScheduler;
use App\Services\ExecutionSchedules;
use App\Services\ProjectNotices;
use App\Services\WorkOrders;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;

/**
 * Project Manager > Projects > Fabrication and Installation ("Manage Project Execution").
 *
 *  - Fabrication: the Fabrication Head, the instructions for the Head (PDF or DOCX) and a
 *    due date. The Head plans the work with the team; the start date is the day the work
 *    order is sent.
 *  - Installation: can be scheduled once fabrication has a due date. The Installation Head,
 *    the instructions, and one set-up day, from the day after fabrication is due to the
 *    event day (standard) or the first day of the run (custom project, so the display is
 *    up when the run opens).
 *  - Egress (pull-out) is not scheduled: it is the event's last day, after the event (the
 *    last day of the run for a custom project), shown on the page, the calendar and the
 *    Installation Head's work order (egressDate).
 *  - Site scope (custom projects, chosen with the installation): set up and pull out, set
 *    up only (no egress) or delivery only (the stage is called Delivery, no egress).
 *    Standard events always set up and pull out.
 *  - The activity is the project's title. Saving a stage emails its Head the work order
 *    (App\Services\WorkOrders).
 *  - Reschedule: one stage, with a reason; the Head and instructions can change too. The
 *    customer is emailed the new dates and the Head the updated work order.
 *  - A Head with other work around the same days is a warning on the calendar
 *    (headCalendar), not a block.
 */
class ExecutionScheduleController extends Controller
{
    public const PHASES = [
        ProjectSchedule::TYPE_FABRICATION => ['title' => 'Fabrication', 'head' => 'Fabrication Head'],
        ProjectSchedule::TYPE_INSTALLATION => ['title' => 'Installation', 'head' => 'Installation Head'],
    ];

    /** Schedules one stage and sends its Head the work order. */
    public function store(Request $request, Project $project, string $phase, ExecutionSchedules $execution, WorkOrders $orders): RedirectResponse
    {
        abort_unless(isset(self::PHASES[$phase]), 404);
        $project->loadMissing(['status', 'serviceRequest']);

        $fabrication = $execution->current($project, ProjectSchedule::TYPE_FABRICATION);
        $installation = $execution->current($project, ProjectSchedule::TYPE_INSTALLATION);
        $data = $request->validate(...self::rulesFor($project, $phase, $fabrication, $installation, true, $request->input('scope')));

        if ($phase === ProjectSchedule::TYPE_FABRICATION) {
            self::ensureOpen($project, [ProjectStatus::FABRICATING]);
        } else {
            self::ensureOpen($project, [ProjectStatus::FABRICATING, ProjectStatus::INSTALLING]);
            if ($fabrication === null) {
                throw ValidationException::withMessages(['schedule' => 'Schedule fabrication first.']);
            }
        }
        if ($execution->current($project, $phase)) {
            throw ValidationException::withMessages(['schedule' => self::PHASES[$phase]['title'].' is already scheduled. Reschedule it instead.']);
        }

        [$start, $end] = self::dates($phase, $data);
        $schedule = DB::transaction(function () use ($data, $project, $phase, $execution, $orders, $request, $start, $end) {
            self::saveScope($project, $phase, $data);
            $schedule = $execution->schedule($project, $phase, $start, $end, $request->user());
            $schedule->update(['assigned_employee_id' => (int) $data['headId'], 'activity' => self::activity($project)]);
            $orders->storeInstructions($schedule, $request->file('instructions'));

            return $schedule;
        });

        self::sendWorkOrders([$schedule], $orders);

        return back();
    }

    /** Moves one stage (a reason is required) and sends its Head the updated work order. */
    public function reschedule(Request $request, Project $project, string $phase, ExecutionSchedules $execution, WorkOrders $orders): RedirectResponse
    {
        abort_unless(isset(self::PHASES[$phase]), 404);
        $project->loadMissing(['status', 'serviceRequest']);

        $current = $execution->current($project, $phase);
        $fabrication = $execution->current($project, ProjectSchedule::TYPE_FABRICATION);
        $installation = $execution->current($project, ProjectSchedule::TYPE_INSTALLATION);

        [$rules, $messages] = self::rulesFor($project, $phase, $fabrication, $installation, false, $request->input('scope'));
        $data = $request->validate($rules + [
            'reason' => ['required', 'string', 'max:'.ExecutionSchedules::REASON_MAX],
        ], $messages + [
            'reason.required' => 'Give the reason for rescheduling.',
            'reason.max' => 'The reason can be up to '.ExecutionSchedules::REASON_MAX.' characters.',
        ]);

        self::ensureOpen($project);
        if ($current === null) {
            throw ValidationException::withMessages(['schedule' => 'This stage has no schedule yet.']);
        }
        if ($current->schedule_status === ProjectSchedule::STATUS_COMPLETED) {
            throw ValidationException::withMessages(['schedule' => self::PHASES[$phase]['title'].' is already done.']);
        }

        [$start, $end] = self::dates($phase, $data, $current);
        $new = DB::transaction(function () use ($data, $project, $phase, $current, $execution, $orders, $request, $start, $end) {
            self::saveScope($project, $phase, $data);
            $new = $execution->reschedule($current, $start, $end, $data['reason'], $request->user());
            $new->update(['assigned_employee_id' => (int) $data['headId'], 'activity' => self::activity($project)]);
            $request->hasFile('instructions')
                ? $orders->storeInstructions($new, $request->file('instructions'))
                : $orders->keepInstructions($current, $new);

            return $new;
        });

        ProjectNotices::phaseRescheduled($project, $phase, $start, $end, trim($data['reason']));
        self::sendWorkOrders([$new], $orders);

        return back();
    }

    /**
     * Sends each stage's work order; a stage that couldn't be sent stays saved, and the
     * Project Manager is told to resend it from its card.
     *
     * @param  list<ProjectSchedule>  $schedules
     */
    private static function sendWorkOrders(array $schedules, WorkOrders $orders): void
    {
        $problems = [];
        foreach ($schedules as $schedule) {
            try {
                $orders->send($schedule);
            } catch (RuntimeException $e) {
                $problems[] = self::PHASES[$schedule->schedule_type]['title'].': '.$e->getMessage();
            }
        }

        if ($problems) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => 'The schedule was saved, but a work order was not sent. '.implode(' ', $problems)]);
        }
    }

    /**
     * The active Fabrication and Installation Heads to choose from.
     *
     * @return list<array<string, mixed>>
     */
    public static function heads(): array
    {
        $positions = array_flip(array_map(fn ($p) => $p['head'], self::PHASES));

        return Employee::query()
            ->where('employee_status', 'active')
            ->whereHas('position', fn (Builder $q) => $q->whereIn('position_name', array_keys($positions)))
            ->with('position:position_id,position_name')
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get()
            ->map(fn (Employee $e) => [
                'id' => $e->employee_id,
                'name' => $e->full_name,
                'phase' => $positions[$e->position->position_name],
                'email' => $e->email ?: null,
            ])
            ->values()
            ->all();
    }

    /**
     * One Head's other fabrication and installation work (not this project's), for the date
     * picker: fabrication due days and installation days, so an overlap shows as a warning.
     *
     * @return array{headId: int, work: list<array<string, string>>, busy: array<string, list<string>>}
     */
    public static function headCalendar(Project $project, int $headId): array
    {
        $from = Carbon::now(ConsultationScheduler::TIMEZONE)->subMonth()->startOfDay();

        $work = ProjectSchedule::query()
            ->select(['schedule_id', 'project_id', 'schedule_type', 'start_datetime', 'end_datetime'])
            ->with('project:project_id,project_code')
            ->where('assigned_employee_id', $headId)
            ->where('project_id', '!=', $project->project_id)
            ->whereIn('schedule_type', array_keys(self::PHASES))
            ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
            ->where('end_datetime', '>=', $from)
            ->orderBy('start_datetime')
            ->limit(200)
            ->get();

        // Fabrication shows on its due day; installation on each set-up day.
        $busy = [];
        foreach ($work as $s) {
            $code = (string) $s->project->project_code;
            if ($s->schedule_type === ProjectSchedule::TYPE_FABRICATION) {
                $busy[$s->end_datetime->toDateString()][] = "{$code} fabrication due";

                continue;
            }
            for ($d = $s->start_datetime->copy()->startOfDay(); $d->lte($s->end_datetime); $d = $d->addDay()) {
                $busy[$d->toDateString()][] = "{$code} installation";
            }
        }

        return [
            'headId' => $headId,
            'work' => $work->map(fn (ProjectSchedule $s) => [
                'code' => (string) $s->project->project_code,
                'stage' => strtolower(self::PHASES[$s->schedule_type]['title']),
                'start' => $s->start_datetime->toDateString(),
                'end' => $s->end_datetime->toDateString(),
            ])->all(),
            'busy' => $busy,
        ];
    }

    /**
     * The two stages in the page's shape, or null while nothing is scheduled.
     *
     * @return array<string, mixed>|null
     */
    public static function page(Project $project, ExecutionSchedules $execution): ?array
    {
        $current = [];
        foreach (array_keys(self::PHASES) as $key) {
            $current[$key] = $execution->current($project, $key);
        }
        if (! array_filter($current)) {
            return null;
        }

        $base = "/project-manager/projects/{$project->project_id}";
        $page = [];

        foreach (array_keys(self::PHASES) as $key) {
            $s = $current[$key];
            $page[$key] = $s === null ? null : [
                'id' => $s->schedule_id,
                'startDate' => $s->start_datetime->toDateString(),
                'targetDate' => $s->end_datetime->toDateString(),
                'state' => $execution->state($s), // scheduled | in_progress | done
                // Set for the event's old date: the event moved, so these days need changing.
                'needsReschedule' => (bool) $s->needs_reschedule,
                'headId' => $s->assigned_employee_id,
                'headName' => $s->assignedEmployee?->full_name,
                'headEmail' => $s->assignedEmployee?->email ?: null,
                'workOrder' => [
                    'code' => WorkOrders::code($project, $key),
                    'sentAt' => $s->work_order_sent_at?->toIso8601String(),
                    'pdfUrl' => $s->work_order_pdf_path ? "{$base}/work-orders/{$s->schedule_id}/pdf" : null,
                    'instructions' => $s->instructions_file_path ? [
                        'name' => (string) $s->instructions_file_name,
                        'url' => "{$base}/work-orders/{$s->schedule_id}/instructions",
                    ] : null,
                ],
                'completion' => $s->schedule_status === ProjectSchedule::STATUS_COMPLETED ? [
                    'by' => $s->outcome?->recordedBy?->name ?? 'Project Manager',
                    'at' => ($s->completed_at ?? $s->end_datetime)->toIso8601String(),
                    'note' => $s->outcome?->notes,
                    'photos' => ($s->outcome?->files ?? collect())
                        ->where('file_type', AppointmentOutcomeFile::TYPE_PHOTO)
                        ->map(fn (AppointmentOutcomeFile $f) => [
                            'id' => $f->outcome_file_id,
                            'name' => $f->file_name,
                            'url' => "{$base}/site-assessment/files/{$f->outcome_file_id}",
                        ])->values()->all(),
                ] : null,
                // Earlier dates, newest first, with why they moved.
                'changes' => $execution->changes($project, $key)->map(fn (ProjectSchedule $c) => [
                    'reason' => (string) $c->remarks,
                    'startDate' => $c->start_datetime->toDateString(),
                    'targetDate' => $c->end_datetime->toDateString(),
                    'by' => $c->changedBy?->name ?? 'Project Manager',
                ])->values()->all(),
            ];
        }

        return $page;
    }

    /**
     * The rules and messages for one stage.
     *  - Fabrication: a due date from today, before installation starts (when scheduled)
     *    and by the event's last day.
     *  - Installation: one set-up day after fabrication is due, by the event day (standard)
     *    or the run's first day (custom project).
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private static function rulesFor(Project $project, string $phase, ?ProjectSchedule $fabrication, ?ProjectSchedule $installation, bool $instructionsRequired, ?string $scope = null): array
    {
        $head = self::PHASES[$phase]['head'];
        $eventEnd = ($project->serviceRequest->end_date ?? $project->serviceRequest->start_date)->toDateString();
        $event = Carbon::parse($eventEnd)->format('M j, Y');
        $day = fn (?ProjectSchedule $s, string $which) => $s ? ($which === 'start' ? $s->start_datetime : $s->end_datetime)->toDateString() : null;

        $rules = [
            'headId' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($head) {
                if (! self::headsOf($head)->whereKey($value)->exists()) {
                    $fail("Choose a {$head}.");
                }
            }],
            'instructions' => WorkOrders::instructionsRule($instructionsRequired),
        ];
        $messages = [
            'headId.required' => "Assign the {$head}.",
            'instructions.required' => "Upload the instructions for the {$head} (PDF or DOCX).",
            'instructions.extensions' => 'The instructions must be a PDF or DOCX file.',
            'instructions.max' => 'The instructions file can be up to '.WorkOrders::INSTRUCTIONS_MAX_MB.' MB.',
            'instructions.uploaded' => 'The instructions file can be up to '.WorkOrders::INSTRUCTIONS_MAX_MB.' MB.',
        ];

        if ($phase === ProjectSchedule::TYPE_FABRICATION) {
            $installStart = $installation && $installation->schedule_status !== ProjectSchedule::STATUS_COMPLETED ? $day($installation, 'start') : null;
            $rules['targetDate'] = array_values(array_filter([
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.Carbon::now(ConsultationScheduler::TIMEZONE)->toDateString(),
                'before_or_equal:'.$eventEnd,
                $installStart ? 'before:'.$installStart : null,
                // A custom project's display is set up by the run's first day, so fabrication is due before it.
                ! $installStart && $project->serviceRequest->isCustom() ? 'before:'.self::latestSetUpDay($project) : null,
            ]));
            $messages += [
                'targetDate.required' => 'Choose the due date.',
                'targetDate.date_format' => 'Choose the due date.',
                'targetDate.after_or_equal' => 'The due date cannot be in the past.',
                'targetDate.before_or_equal' => "Fabrication must be done by the event ({$event}).",
                'targetDate.before' => $installStart
                    ? 'Fabrication must be due before installation starts ('.Carbon::parse($installStart)->format('M j, Y').').'
                    : 'Fabrication must be due before the run starts ('.Carbon::parse(self::latestSetUpDay($project))->format('M j, Y').').',
            ];

            return [$rules, $messages];
        }

        $fabricationDue = $day($fabrication, 'end');
        $latest = self::latestSetUpDay($project);
        if ($project->serviceRequest->isCustom()) {
            $rules['scope'] = ['required', 'in:'.implode(',', Project::SCOPES)];
            $messages['scope.required'] = 'Choose what our team does at the venue.';
            $messages['scope.in'] = 'Choose what our team does at the venue.';
        }
        $what = $project->serviceRequest->isCustom() && $scope === Project::SCOPE_DELIVERY ? 'delivery' : 'set-up';
        $rules['startDate'] = array_values(array_filter(['required', 'date_format:Y-m-d', $fabricationDue ? 'after:'.$fabricationDue : null, 'before_or_equal:'.$latest]));
        $messages += [
            'startDate.required' => "Choose the {$what} day.",
            'startDate.date_format' => "Choose the {$what} day.",
            'startDate.after' => ucfirst($what === 'delivery' ? 'delivery' : 'installation').' is after fabrication is due ('.($fabricationDue ? Carbon::parse($fabricationDue)->format('M j, Y') : '').').',
            'startDate.before_or_equal' => $project->serviceRequest->isCustom()
                ? ($what === 'delivery' ? 'Deliver' : 'Set up').' by the first day of the run ('.Carbon::parse($latest)->format('M j, Y').').'
                : "Installation must be done by the event ({$event}).",
        ];

        return [$rules, $messages];
    }

    /** The stage's activity: the project's title. */
    private static function activity(Project $project): string
    {
        return mb_substr(CustomerProjectController::titleOf($project->serviceRequest), 0, 255);
    }

    /** Active employees with the given position. @return Builder<Employee> */
    private static function headsOf(string $position): Builder
    {
        return Employee::query()
            ->where('employee_status', 'active')
            ->whereHas('position', fn (Builder $q) => $q->where('position_name', $position));
    }

    /**
     * The stage's start and end. Fabrication starts the day its work order is first sent
     * (today, or the original start when rescheduled) and ends on the due date. Installation
     * is the one set-up day.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private static function dates(string $phase, array $data, ?ProjectSchedule $current = null): array
    {
        $tz = ConsultationScheduler::TIMEZONE;

        if ($phase === ProjectSchedule::TYPE_FABRICATION) {
            $end = Carbon::parse($data['targetDate'], $tz)->endOfDay();
            $start = $current
                ? Carbon::parse($current->start_datetime->toDateString(), $tz)->startOfDay()
                : Carbon::now($tz)->startOfDay();

            return [$start->gt($end) ? $end->copy()->startOfDay() : $start, $end];
        }

        // Installation: one set-up day.
        $setUp = Carbon::parse($data['startDate'], $tz);

        return [$setUp->copy()->startOfDay(), $setUp->copy()->endOfDay()];
    }

    /** A custom project's site scope, chosen with the installation; standard events keep the default. */
    private static function saveScope(Project $project, string $phase, array $data): void
    {
        if ($phase === ProjectSchedule::TYPE_INSTALLATION && isset($data['scope']) && $project->serviceRequest->isCustom()) {
            $project->update(['site_scope' => $data['scope']]);
        }
    }

    /** The last day installation can be on: the event day, or a custom project's first day of the run. */
    public static function latestSetUpDay(Project $project): string
    {
        $request = $project->serviceRequest;

        return $request->isCustom() ? $request->start_date->toDateString() : ($request->end_date ?? $request->start_date)->toDateString();
    }

    /** Egress (pull-out): the event's last day, after the event; a custom project's last day of the run. */
    public static function egressDate(Project $project): string
    {
        $request = $project->serviceRequest;

        return ($request->end_date ?? $request->start_date)->toDateString();
    }

    /** @param  list<string>|null  $allowed  the statuses the project must be in */
    private static function ensureOpen(Project $project, ?array $allowed = null): void
    {
        $project->loadMissing('status');
        $status = $project->status->status_name;

        if ($allowed !== null && ! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages(['schedule' => 'Fabrication can be scheduled once the contract is verified.']);
        }
        if (in_array($status, [ProjectStatus::COMPLETED, ProjectStatus::CANCELLED], true)) {
            throw ValidationException::withMessages(['schedule' => 'This project is '.strtolower($status).'.']);
        }
    }
}
