<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\SiteAccessDocument;
use App\Services\OcularVisitScheduler;
use App\Services\ProjectNotices;
use App\Services\SiteAccessDocuments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Project Manager > Projects > Ocular Visit: the booked visit.
 *
 *  - confirm           every booking waits for this: the date is fine, any site access
 *                      documents waiting to be checked are approved, and the visit is confirmed
 *  - requestDocuments  asks for documents, sent or not: a missing one is requested, a sent
 *                      one goes back with the reason (the others count as approved); the
 *                      visit can't be confirmed until the customer sends them
 *  - reschedule        moves the visit to another free slot, with a reason; the new date is
 *                      confirmed (our team picked it); the old booking stays in the history
 *
 * The customer is emailed each change.
 */
class OcularVisitController extends Controller
{
    public const REASON_MAX = 500;

    public function __construct(
        private readonly OcularVisitScheduler $scheduler,
        private readonly SiteAccessDocuments $documents,
    ) {}

    /**
     * Confirms the booked visit: the date is fine, and any files waiting to be checked are
     * approved. A visit already confirmed just has its new files approved.
     */
    public function confirm(Request $request, Project $project): RedirectResponse
    {
        $visit = $this->bookedVisit($project);
        $current = collect($this->documents->current($project))->filter();

        if ($current->contains(fn (SiteAccessDocument $d) => $d->awaitsCustomer())) {
            throw ValidationException::withMessages(['documents' => 'You asked for a document. Wait for the customer to upload it before confirming.']);
        }

        $wasPending = $visit->schedule_status === ProjectSchedule::STATUS_PENDING;

        DB::transaction(function () use ($current, $request, $visit, $wasPending) {
            foreach ($current as $document) {
                if ($document->status === SiteAccessDocument::STATUS_SUBMITTED) {
                    $this->review($document, true, $request);
                }
            }

            if ($wasPending) {
                $visit->update(['schedule_status' => ProjectSchedule::STATUS_CONFIRMED, 'changed_by' => $request->user()->id]);
            }
        });

        if ($wasPending) {
            ProjectNotices::ocularVisitConfirmed($project, $visit->refresh());
        }

        return back();
    }

    /**
     * Asks the customer for documents: a missing one is requested, a file waiting to be
     * checked goes back with the reason (the files not picked count as right). The visit
     * can't be confirmed until the customer sends what was asked for.
     */
    public function requestDocuments(Request $request, Project $project): RedirectResponse
    {
        $this->bookedVisit($project);

        $data = $request->validate([
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['string', Rule::in(array_keys(SiteAccessDocument::TYPES))],
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'types.required' => 'Pick the document or documents you need.',
            'types.min' => 'Pick the document or documents you need.',
            'reason.required' => 'Give the reason. The customer will read it.',
        ]);

        $reason = trim($data['reason']);
        $current = $this->documents->current($project);

        foreach ($data['types'] as $type) {
            if (($current[$type] ?? null)?->awaitsCustomer()) {
                throw ValidationException::withMessages(['types' => 'You already asked for this document. Wait for the customer to send it.']);
            }
        }

        DB::transaction(function () use ($project, $current, $data, $reason, $request) {
            foreach ($data['types'] as $type) {
                $this->documents->request($project, $type, $reason, $request->user());
            }

            // A file not picked that is waiting to be checked counts as right.
            foreach ($current as $type => $document) {
                if (! in_array($type, $data['types'], true) && $document?->status === SiteAccessDocument::STATUS_SUBMITTED) {
                    $this->review($document, true, $request);
                }
            }
        });

        $labels = array_map(fn (string $type) => SiteAccessDocument::TYPES[$type], $data['types']);
        ProjectNotices::documentsRequested($project, $labels, $reason);

        return back();
    }

    public function reschedule(Request $request, Project $project): RedirectResponse
    {
        $project->loadMissing('status');
        $current = $this->scheduler->current($project);

        if ($current === null || $project->status->status_name !== ProjectStatus::SITE_ASSESSMENT) {
            throw ValidationException::withMessages(['ocularVisit' => 'There is no booked ocular visit to move.']);
        }

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:'.self::REASON_MAX],
        ], [
            'date.required' => 'Pick the new date.',
            'time.required' => 'Pick the new time.',
            'reason.required' => 'Give the reason. The customer will read it.',
        ]);

        $reason = trim($data['reason']);

        $new = DB::transaction(function () use ($request, $project, $current, $data, $reason) {
            // Our team can move it past the customer's booking window, up to 2 weeks before the event.
            if ($problem = $this->scheduler->forStaff()->slotProblem($project, $data['date'], $data['time'], $current->schedule_id)) {
                throw ValidationException::withMessages(['time' => $problem]);
            }

            $current->update([
                'schedule_status' => ProjectSchedule::STATUS_CANCELLED,
                'remarks' => 'Rescheduled by the Project Manager: '.$reason,
                'changed_by' => $request->user()->id,
            ]);

            [$start, $end] = $this->scheduler->slotBounds($data['date'], $data['time']);

            // Our team picked the new date, so it is confirmed.
            return $project->schedules()->create([
                'schedule_type' => ProjectSchedule::TYPE_OCULAR_VISIT,
                'start_datetime' => $start,
                'end_datetime' => $end,
                'schedule_status' => ProjectSchedule::STATUS_CONFIRMED,
                'meeting_mode' => ProjectSchedule::MODE_FACE_TO_FACE,
                'venue_ownership' => $current->venue_ownership,
                'changed_by' => $request->user()->id,
            ]);
        });

        ProjectNotices::ocularVisitRescheduled($project, $current, $new, $reason);

        return back();
    }

    /** The booked visit (pending or confirmed), or a message why it can't be handled. */
    private function bookedVisit(Project $project): ProjectSchedule
    {
        $visit = $this->scheduler->current($project);

        if ($visit === null) {
            throw ValidationException::withMessages(['documents' => 'There is no booked ocular visit.']);
        }

        return $visit;
    }

    private function review(SiteAccessDocument $document, bool $approve, Request $request, ?string $remarks = null): void
    {
        $document->update([
            'status' => $approve ? SiteAccessDocument::STATUS_APPROVED : SiteAccessDocument::STATUS_REJECTED,
            'remarks' => $approve ? null : $remarks,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);
    }
}
