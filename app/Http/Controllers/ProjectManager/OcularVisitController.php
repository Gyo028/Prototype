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
 *  - confirmDocuments  both site access documents are right: they are approved and the
 *                      pending visit is confirmed
 *  - requestReupload   one or both are wrong: the picked files go back to the customer
 *                      with the reason (the others count as approved); the visit stays
 *                      pending until the new files are confirmed
 *  - reschedule        moves the visit to a free slot, with a reason (for example when the
 *                      documents have not arrived); the old booking stays in the history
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

    public function confirmDocuments(Request $request, Project $project): RedirectResponse
    {
        $visit = $this->thirdPartyVisit($project);
        $current = collect($this->documents->current($project));

        if ($current->contains(null)) {
            throw ValidationException::withMessages(['documents' => 'Both documents must be uploaded before they can be confirmed.']);
        }

        if ($current->contains(fn (SiteAccessDocument $d) => $d->status === SiteAccessDocument::STATUS_REJECTED)) {
            throw ValidationException::withMessages(['documents' => 'A new file was requested. Wait for the customer to upload it.']);
        }

        DB::transaction(function () use ($current, $request) {
            foreach ($current as $document) {
                if ($document->status === SiteAccessDocument::STATUS_SUBMITTED) {
                    $this->review($document, true, $request);
                }
            }
        });

        $confirmed = $this->documents->confirmIfReady($project);
        if ($confirmed) {
            ProjectNotices::ocularVisitConfirmed($project, $visit->refresh());
        }

        return back();
    }

    public function requestReupload(Request $request, Project $project): RedirectResponse
    {
        $this->thirdPartyVisit($project);

        $data = $request->validate([
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['string', Rule::in(array_keys(SiteAccessDocument::TYPES))],
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'types.required' => 'Pick the file or files that need replacing.',
            'types.min' => 'Pick the file or files that need replacing.',
            'reason.required' => 'Give the reason. The customer will read it.',
        ]);

        $reason = trim($data['reason']);
        $current = $this->documents->current($project);
        $labels = [];

        foreach ($data['types'] as $type) {
            if (($current[$type] ?? null)?->status !== SiteAccessDocument::STATUS_SUBMITTED) {
                throw ValidationException::withMessages(['types' => 'Only a file that is waiting to be checked can be sent back.']);
            }
        }

        DB::transaction(function () use ($current, $data, $reason, $request, &$labels) {
            foreach ($current as $type => $document) {
                $picked = in_array($type, $data['types'], true);

                if ($picked) {
                    $labels[] = SiteAccessDocument::TYPES[$type];
                }

                // A picked file goes back with the reason; a file not picked counts as right.
                if ($document !== null && $document->status === SiteAccessDocument::STATUS_SUBMITTED) {
                    $this->review($document, ! $picked, $request, $picked ? $reason : null);
                }
            }
        });

        ProjectNotices::documentsReuploadRequested($project, $labels, $reason);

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
            if ($problem = $this->scheduler->slotProblem($project, $data['date'], $data['time'], $current->schedule_id)) {
                throw ValidationException::withMessages(['time' => $problem]);
            }

            $current->update([
                'schedule_status' => ProjectSchedule::STATUS_CANCELLED,
                'remarks' => 'Rescheduled by the Project Manager: '.$reason,
                'changed_by' => $request->user()->id,
            ]);

            [$start, $end] = $this->scheduler->slotBounds($data['date'], $data['time']);
            $ownership = $current->venue_ownership ?? ProjectSchedule::VENUE_OWN_PROPERTY;

            return $project->schedules()->create([
                'schedule_type' => ProjectSchedule::TYPE_OCULAR_VISIT,
                'start_datetime' => $start,
                'end_datetime' => $end,
                'schedule_status' => $this->documents->visitStatusFor($project->unsetRelation('siteAccessDocuments'), $ownership),
                'meeting_mode' => ProjectSchedule::MODE_FACE_TO_FACE,
                'venue_ownership' => $ownership,
                'changed_by' => $request->user()->id,
            ]);
        });

        ProjectNotices::ocularVisitRescheduled($project, $current, $new, $reason);

        return back();
    }

    /** The booked visit at a third-party venue, or a message why the documents can't be handled. */
    private function thirdPartyVisit(Project $project): ProjectSchedule
    {
        $visit = $this->scheduler->current($project);

        if ($visit === null || $visit->venue_ownership !== ProjectSchedule::VENUE_THIRD_PARTY) {
            throw ValidationException::withMessages(['documents' => 'There is no booked visit at a rented or third-party venue.']);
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
