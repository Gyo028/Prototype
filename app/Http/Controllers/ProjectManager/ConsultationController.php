<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\ServiceRequestRequest;
use App\Models\AppointmentOutcome;
use App\Models\AppointmentOutcomeFile;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Services\ConsultationDeadlines;
use App\Services\ConsultationScheduler;
use App\Services\ProjectNotices;
use App\Services\ReservationFees;
use App\Services\StaffNotifier;
use App\Support\DemoMode;
use App\Support\EventTimes;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Project Manager > Projects > Consultation: recording the outcome.
 *
 * The customer books the consultation. From its end time, the Project Manager records it:
 *  - Held: a summary, the customer's decision and, unless the project will not proceed,
 *    whether an ocular visit is needed. Standard events always need one; custom projects
 *    choose. The event details stay as requested unless the PM marks them as changed;
 *    then the agreed values are saved on the service request and the requested ones are
 *    kept in appointment_outcomes.request_changes. An optional PDF or DOCX file can hold
 *    the full consultation notes.
 *      Proceed         → the reservation fee bill is issued
 *      On hold         → the customer is still deciding; see decide()
 *      Do not proceed  → the project is cancelled (a reason is required)
 *  - Rescheduled: the booking is closed with the PM's note as its remarks, and the customer
 *    books again within the same booking week (ConsultationScheduler).
 *  - Customer did not attend: the booking is closed and the project is cancelled; the
 *    customer is emailed to send a new request (ConsultationDeadlines).
 *
 * decide() records the final decision of a project that was put on hold.
 */
class ConsultationController extends Controller
{
    public const OUTCOMES = ['Completed', 'Rescheduled', 'Customer did not attend'];

    /**
     * An agreed standard event date is at least this many months after the consultation: room
     * for the reservation fee and the ocular visit, held at least 2 weeks before the event.
     */
    public const MIN_MONTHS_AFTER_CONSULTATION = 1;

    /** An agreed custom project date is at least this many days after the consultation. */
    public const MIN_DAYS_AFTER_CONSULTATION_CUSTOM = 14;

    public const NOTES_FILE_MAX_MB = 10;

    public const NOTES_FILE_MIMES = ['pdf', 'docx'];

    public function __construct(
        private readonly ConsultationScheduler $scheduler,
        private readonly ReservationFees $reservationFees,
    ) {}

    public function update(Request $request, Project $project): RedirectResponse
    {
        $project->load(['serviceRequest.preliminaryLayout', 'status']);
        $serviceRequest = $project->serviceRequest;

        if ($project->status->status_name !== ProjectStatus::CONSULTATION) {
            throw ValidationException::withMessages(['outcome' => 'The consultation stage of this project is finished.']);
        }

        $booked = $this->scheduler->current($project);
        $held = $this->scheduler->held($project);

        // A held consultation can only be changed while the customer is still deciding.
        if ($held !== null && ! $project->isOnHold()) {
            throw ValidationException::withMessages(['outcome' => 'This consultation was already recorded.']);
        }

        if ($held === null && $booked === null) {
            throw ValidationException::withMessages(['outcome' => 'The customer has not booked a consultation yet.']);
        }

        $schedule = $held ?? $booked;
        $data = $request->validate(self::rules($request, $serviceRequest, $schedule), self::messages());

        // The outcome can be recorded once the consultation has ended.
        if ($held === null) {
            self::ensureEnded($booked);
        }

        $summary = trim($data['summary']);

        // Not held: close the booking so the customer can book again.
        if ($data['outcome'] !== 'Completed') {
            if ($booked === null) {
                throw ValidationException::withMessages(['outcome' => 'There is no booked consultation to close.']);
            }

            $booked->update([
                'schedule_status' => ProjectSchedule::STATUS_CANCELLED,
                'remarks' => Str::limit(($data['outcome'] === 'Rescheduled' ? 'Rescheduled: ' : 'Customer did not attend: ').$summary, 255, ''),
                'changed_by' => $request->user()->id,
            ]);

            // A no-show cancels the project; the customer is asked to send a new request.
            // Rescheduled: the customer books again within the same booking week.
            if ($data['outcome'] === 'Customer did not attend') {
                app(ConsultationDeadlines::class)->cancelNoShow($project);
            }

            return back();
        }

        $decision = ProjectController::DECISIONS[$data['decision']];
        $closing = $decision === Project::DECISION_CANCELLED;
        $file = $request->file('notesFile');
        $folder = sprintf('customers/%d/projects/%d/consultation', $serviceRequest->customer_id, $project->project_id);
        $stored = null;
        $replaced = collect();

        try {
            DB::transaction(function () use ($request, $data, $project, $serviceRequest, $schedule, $summary, $decision, $closing, $file, $folder, &$stored, &$replaced) {
                $schedule->update(['schedule_status' => ProjectSchedule::STATUS_COMPLETED]);

                /** @var AppointmentOutcome $outcome */
                $outcome = $schedule->outcome()->firstOrNew([]);
                $changes = $outcome->request_changes ?? [];

                if (! $closing && $request->boolean('detailsChanged')) {
                    $changes = $this->updateEventDetails($project, $serviceRequest, $data, $changes);
                }

                $outcome->fill([
                    'notes' => self::joinNotes($summary, $data['additionalNotes'] ?? null, $data['decisionReason'] ?? null, $decision),
                    'request_changes' => $changes === [] ? null : $changes,
                    'recorded_by' => $request->user()->id,
                    'recorded_at' => now(),
                ])->save();

                // One notes file per consultation: a new upload (or "remove") replaces the old one.
                if ($file !== null || $request->boolean('removeNotesFile')) {
                    $replaced = $outcome->files()->where('file_type', AppointmentOutcomeFile::TYPE_ATTACHMENT)->get();
                    AppointmentOutcomeFile::query()->whereIn('outcome_file_id', $replaced->pluck('outcome_file_id'))->delete();
                }

                if ($file !== null) {
                    $stored = self::attach($outcome, $file, $folder);
                }

                $this->applyDecision($project, $decision, $closing ? null : self::ocularRequired($serviceRequest, $data));
            });
        } catch (\Throwable $e) {
            if ($stored !== null) {
                Storage::delete($stored); // nothing was saved, so remove the uploaded file again
            }

            throw $e;
        }

        Storage::delete($replaced->pluck('file_path')->all());

        ProjectNotices::consultationRecorded($project->fresh());

        return back();
    }

    /** The final decision of a project that was put on hold: Proceed or Do not proceed. */
    public function decide(Request $request, Project $project): RedirectResponse
    {
        $project->load(['serviceRequest', 'status']);
        $serviceRequest = $project->serviceRequest;
        $held = $this->scheduler->held($project);

        if ($project->status->status_name !== ProjectStatus::CONSULTATION || $held === null || ! $project->isOnHold()) {
            throw ValidationException::withMessages(['decision' => 'This project is not waiting for the customer\'s decision.']);
        }

        $data = $request->validate([
            'decision' => ['required', Rule::in(['Proceed', 'Do not proceed'])],
            'ocularVisitRequired' => $serviceRequest->isCustom() ? ['required_if:decision,Proceed', 'nullable', 'boolean'] : ['nullable'],
            'decisionReason' => ['nullable', 'required_if:decision,Do not proceed', 'string', 'max:1000'],
        ], self::messages());

        $decision = ProjectController::DECISIONS[$data['decision']];
        $closing = $decision === Project::DECISION_CANCELLED;

        DB::transaction(function () use ($request, $data, $project, $serviceRequest, $held, $decision, $closing) {
            if ($closing) {
                $outcome = $held->outcome()->firstOrNew([]);
                [$summary, $additional] = ProjectController::splitNotes($outcome->notes);
                $outcome->fill([
                    'notes' => self::joinNotes($summary, $additional, $data['decisionReason'], $decision),
                    'recorded_by' => $request->user()->id,
                    'recorded_at' => now(),
                ])->save();
            }

            $this->applyDecision($project, $decision, $closing ? null : self::ocularRequired($serviceRequest, $data));
        });

        ProjectNotices::consultationRecorded($project->fresh());

        return back();
    }

    /** Saves the decision: Proceed issues the reservation fee, Do not proceed cancels the project. */
    private function applyDecision(Project $project, string $decision, ?bool $ocularRequired): void
    {
        $project->update(array_filter([
            'customer_proceed_decision' => $decision,
            'ocular_visit_required' => $ocularRequired,
        ], fn ($value) => $value !== null));

        if ($decision === Project::DECISION_PROCEED) {
            $this->reservationFees->issue($project->fresh('serviceRequest.preliminaryLayout'));
        }

        if ($decision === Project::DECISION_CANCELLED) {
            $project->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::CANCELLED)]);
            $project->schedules()
                ->where('schedule_type', ProjectSchedule::TYPE_EVENT)
                ->update(['schedule_status' => ProjectSchedule::STATUS_CANCELLED]);
            app(StaffNotifier::class)->projectClosed($project, false, 'The customer chose not to proceed after the consultation.');
        }
    }

    /** Standard events always need an ocular visit; custom projects follow the Project Manager's choice. */
    private static function ocularRequired(ServiceRequest $serviceRequest, array $data): bool
    {
        return $serviceRequest->isCustom() ? (bool) ($data['ocularVisitRequired'] ?? false) : true;
    }

    /** Recording waits for the booked consultation's end time (Philippine time), unless demo mode is on. */
    private static function ensureEnded(ProjectSchedule $booked): void
    {
        if (DemoMode::isOn()) {
            return;
        }

        $end = Carbon::parse($booked->end_datetime->format('Y-m-d H:i:s'), ConsultationScheduler::TIMEZONE);

        if ($end->isFuture()) {
            throw ValidationException::withMessages([
                'outcome' => 'The consultation ends on '.$end->format('M j, Y, g:i A').'. Record the outcome once it has ended.',
            ]);
        }
    }

    /** @return array<string, mixed> */
    private static function rules(Request $request, ServiceRequest $serviceRequest, ProjectSchedule $schedule): array
    {
        $rules = [
            'outcome' => ['required', Rule::in(self::OUTCOMES)],
            'summary' => ['required', 'string', 'max:2000'],
        ];

        if ($request->input('outcome') !== 'Completed') {
            return $rules;
        }

        $custom = $serviceRequest->isCustom();
        $closing = $request->input('decision') === 'Do not proceed';

        $rules += [
            'decision' => ['required', Rule::in(array_keys(ProjectController::DECISIONS))],
            'decisionReason' => ['nullable', 'required_if:decision,Do not proceed', 'string', 'max:1000'],
            'additionalNotes' => ['nullable', 'string', 'max:2000'],
            'ocularVisitRequired' => $custom && ! $closing ? ['required', 'boolean'] : ['nullable', 'boolean'],
            'detailsChanged' => ['nullable', 'boolean'],
            'notesFile' => ['nullable', 'file', 'mimes:'.implode(',', self::NOTES_FILE_MIMES), 'max:'.(self::NOTES_FILE_MAX_MB * 1024)],
            'removeNotesFile' => ['nullable', 'boolean'],
        ];

        if ($closing || ! $request->boolean('detailsChanged')) {
            return $rules;
        }

        // The agreed date: not in the past, and at least 1 month after the consultation
        // (custom projects: 2 weeks), like the request form.
        $today = Carbon::today(ConsultationScheduler::TIMEZONE);
        $held = Carbon::parse($schedule->start_datetime->toDateString(), ConsultationScheduler::TIMEZONE);
        $afterConsultation = $serviceRequest->isCustom()
            ? $held->addDays(self::MIN_DAYS_AFTER_CONSULTATION_CUSTOM)
            : $held->addMonthsNoOverflow(self::MIN_MONTHS_AFTER_CONSULTATION);
        $earliest = ($afterConsultation->greaterThan($today) ? $afterConsultation : $today)->toDateString();
        $type = $serviceRequest->request_type;

        return $rules + [
            'eventDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$earliest],
            'endDate' => $custom ? ['required', 'date_format:Y-m-d', 'after_or_equal:eventDate'] : ['nullable'],
            'startTime' => $custom ? ['nullable'] : ['required', 'date_format:H:i'],
            'endTime' => $custom ? ['nullable'] : ['bail', 'required', 'date_format:H:i', self::minimumLength($request)],
            'venue' => ['required', 'string', 'max:255'],
            'guests' => $serviceRequest->guest_count === null ? ['nullable', 'integer', 'min:1'] : ['required', 'integer', 'min:1', 'max:100000'],
            'budget' => ['required', Rule::in([...ServiceRequest::budgetChoices($type), ServiceRequest::BUDGET_EXACT])],
            'budgetExact' => [
                'nullable', 'required_if:budget,'.ServiceRequest::BUDGET_EXACT, 'numeric', 'decimal:0,2',
                'min:'.ServiceRequest::MIN_EXACT_BUDGET[$type], 'max:99999999.99',
            ],
        ];
    }

    /** A standard event runs at least as long as the request form requires, and may end past midnight (EventTimes). */
    private static function minimumLength(Request $request): Closure
    {
        return EventTimes::rule(fn () => $request->input('startTime'));
    }

    /** @return array<string, string> */
    private static function messages(): array
    {
        return [
            'outcome.required' => 'Select whether the consultation was held.',
            'summary.required' => 'Write a short summary or note.',
            'ocularVisitRequired.required' => 'Specify whether an ocular visit is required.',
            'ocularVisitRequired.required_if' => 'Specify whether an ocular visit is required.',
            'decision.required' => 'Select the customer\'s decision.',
            'decisionReason.required_if' => 'Give the reason the project will not proceed.',
            'eventDate.after_or_equal' => 'The event date must be at least 1 month after the consultation (custom projects: 2 weeks), and not in the past.',
            'endDate.after_or_equal' => 'The end date cannot be before the start date.',
            'budgetExact.required_if' => 'Enter the exact budget.',
            'budgetExact.min' => 'The exact budget is below the minimum for this type of request.',
            'notesFile.mimes' => 'The notes file must be a PDF or DOCX file.',
            'notesFile.max' => 'The notes file must be '.self::NOTES_FILE_MAX_MB.' MB or smaller.',
        ];
    }

    /**
     * Saves the agreed event details on the service request, moves the event schedule to
     * match, and returns the requested → agreed changes. A field keeps the value the
     * customer first requested; a field changed back to it is dropped.
     *
     * @param  array<string, array{from: string, to: string}>  $changes
     * @return array<string, array{from: string, to: string}>
     */
    private function updateEventDetails(Project $project, ServiceRequest $serviceRequest, array $data, array $changes): array
    {
        $custom = $serviceRequest->isCustom();
        $before = self::detailTexts($serviceRequest);

        [$min, $max] = ($data['budget'] ?? null) === ServiceRequest::BUDGET_EXACT
            ? [(float) $data['budgetExact'], (float) $data['budgetExact']]
            : ServiceRequest::BUDGET_RANGES[$data['budget']];
        $endDate = $custom ? $data['endDate'] : $data['eventDate'];

        $serviceRequest->update([
            'start_date' => $data['eventDate'],
            'end_date' => $endDate,
            'event_start_time' => $custom ? null : $data['startTime'].':00',
            'event_end_time' => $custom ? null : $data['endTime'].':00',
            'venue' => trim($data['venue']),
            'guest_count' => $serviceRequest->guest_count === null ? null : (int) $data['guests'],
            'budget_min' => $min,
            'budget_max' => $max,
        ]);

        $project->schedules()
            ->where('schedule_type', ProjectSchedule::TYPE_EVENT)
            ->update($serviceRequest->fresh()->eventSpan());

        $after = self::detailTexts($serviceRequest->fresh());

        foreach ($after as $key => $to) {
            $from = $changes[$key]['from'] ?? $before[$key];

            if ($from === $to) {
                unset($changes[$key]);
            } else {
                $changes[$key] = ['from' => $from, 'to' => $to];
            }
        }

        return $changes;
    }

    /**
     * The event details as they read on the pages, to compare and to keep.
     *
     * @return array<string, string>
     */
    public static function detailTexts(ServiceRequest $r): array
    {
        $date = fn (CarbonInterface $d) => $d->format('M j, Y');
        $time = fn (?string $t) => $t ? Carbon::createFromFormat('H:i:s', strlen($t) === 5 ? $t.':00' : $t)->format('g:i A') : '';

        $texts = [
            'date' => $r->isCustom() && ! $r->start_date->isSameDay($r->end_date)
                ? $date($r->start_date).' – '.$date($r->end_date)
                : $date($r->start_date),
        ];

        if (! $r->isCustom()) {
            $texts['time'] = $time($r->event_start_time).' – '.$time($r->event_end_time);
        }

        $texts['venue'] = (string) $r->venue;

        if ($r->guest_count !== null) {
            $texts['guests'] = (string) $r->guest_count;
        }

        $texts['budget'] = self::budgetText($r);

        return $texts;
    }

    /** "₱180,000" (exact), the range's label, or "₱x – ₱y". */
    private static function budgetText(ServiceRequest $r): string
    {
        $peso = fn (float $n) => '₱'.number_format($n, fmod($n, 1.0) === 0.0 ? 0 : 2);

        if ($r->hasExactBudget()) {
            return $peso((float) $r->budget_min);
        }

        foreach (ServiceRequest::BUDGET_RANGES as $label => [$min, $max]) {
            $sameMax = $max === null ? $r->budget_max === null : ($r->budget_max !== null && (float) $r->budget_max === (float) $max);
            if ((float) $r->budget_min === (float) $min && $sameMax) {
                return $label;
            }
        }

        return $peso((float) $r->budget_min).($r->budget_max === null ? ' and above' : ' – '.$peso((float) $r->budget_max));
    }

    private static function attach(AppointmentOutcome $outcome, UploadedFile $file, string $folder): string
    {
        $path = $file->store($folder);

        $outcome->files()->create([
            'file_type' => AppointmentOutcomeFile::TYPE_ATTACHMENT,
            'file_name' => mb_substr($file->getClientOriginalName(), 0, 150),
            'file_path' => $path,
        ]);

        return $path;
    }

    /** The summary, the special requests and the reason, in one notes text (see ProjectController::splitNotes). */
    private static function joinNotes(string $summary, ?string $additional, ?string $reason, string $decision): string
    {
        $notes = trim($summary);

        if (trim((string) $additional) !== '') {
            $notes .= ProjectController::NOTE_ADDITIONAL.trim($additional);
        }

        if ($decision === Project::DECISION_CANCELLED && trim((string) $reason) !== '') {
            $notes .= ProjectController::NOTE_REASON.trim($reason);
        }

        return $notes;
    }
}
