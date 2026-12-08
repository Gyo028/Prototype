<?php

namespace App\Services;

use App\Models\Project;
use App\Models\SiteAccessDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Site access documents for an ocular visit: the customer's authorization letter and the
 * venue permit.
 *
 *  - Optional for every visit: the customer uploads them when booking or later, until the
 *    day before the visit. The old file is kept (replaced_at set).
 *  - Every booked visit waits for the Project Manager, who reviews the date and any files
 *    and confirms the visit (ProjectManager\OcularVisitController::confirm).
 *  - Our team can ask for a document, sent or not (request()): a sent file goes back with
 *    the reason; a missing one becomes a 'requested' row with no file. The visit can't be
 *    confirmed until the customer sends what was asked for.
 */
class SiteAccessDocuments
{
    public function __construct(private OcularVisitScheduler $scheduler) {}

    /** The current file of each type: ['authorization_letter' => doc|null, 'venue_permit' => doc|null]. @return array<string, SiteAccessDocument|null> */
    public function current(Project $project): array
    {
        $docs = $project->relationLoaded('siteAccessDocuments')
            ? $project->siteAccessDocuments
            : $project->siteAccessDocuments()->get();

        $current = $docs->whereNull('replaced_at');

        return collect(SiteAccessDocument::TYPES)
            ->map(fn ($label, string $type) => $current->firstWhere('document_type', $type))
            ->all();
    }

    /** Replaced files of a type, newest first (our team's requests, which have no file, are left out). */
    public function history(Project $project, string $type): Collection
    {
        $docs = $project->relationLoaded('siteAccessDocuments')
            ? $project->siteAccessDocuments
            : $project->siteAccessDocuments()->get();

        return $docs->where('document_type', $type)->whereNotNull('replaced_at')->whereNotNull('file_path')->values();
    }

    public function allApproved(Project $project): bool
    {
        return collect($this->current($project))->every(fn (?SiteAccessDocument $d) => $d?->status === SiteAccessDocument::STATUS_APPROVED);
    }

    /** True when a file is missing or was rejected (the customer has something to do). */
    public function needsUpload(Project $project): bool
    {
        return collect($this->current($project))->contains(fn (?SiteAccessDocument $d) => $d === null || $d->status === SiteAccessDocument::STATUS_REJECTED);
    }

    /** True when our team is waiting for a file from the customer (requested, or not accepted). */
    public function awaitsCustomer(Project $project): bool
    {
        return collect($this->current($project))->contains(fn (?SiteAccessDocument $d) => $d?->awaitsCustomer() === true);
    }

    /**
     * Our team asks for a document: a file waiting to be checked is sent back, a missing
     * one is requested (a row with no file). Either way the reason goes with it.
     */
    public function request(Project $project, string $type, string $reason, User $by): void
    {
        $current = $this->current($project)[$type] ?? null;

        if ($current !== null && $current->file_path !== null) {
            $this->review($current, false, $by, $reason);

            return;
        }

        $project->siteAccessDocuments()->create([
            'document_type' => $type,
            'file_name' => null,
            'file_path' => null,
            'status' => SiteAccessDocument::STATUS_REQUESTED,
            'remarks' => $reason,
            'uploaded_by' => null,
            'uploaded_at' => now(),
            'reviewed_by' => $by->id,
            'reviewed_at' => now(),
        ]);
        $project->unsetRelation('siteAccessDocuments');
    }

    /** Why the customer can't upload a document now, or null when they can. */
    public function uploadBlockedReason(Project $project): ?string
    {
        $visit = $this->scheduler->current($project);

        if ($visit === null) {
            return 'Book your ocular visit first.';
        }

        return $this->scheduler->changeBlockedReason($project, $visit);
    }

    /** Saves a new file of a type, replacing the current one. The Project Manager reviews it. */
    public function store(Project $project, string $type, UploadedFile $file, User $user): SiteAccessDocument
    {
        $project->loadMissing('serviceRequest');
        $folder = sprintf('customers/%d/projects/%d/site-access', $project->serviceRequest->customer_id, $project->project_id);
        $path = $file->store($folder);

        try {
            return DB::transaction(function () use ($project, $type, $file, $user, $path) {
                $project->siteAccessDocuments()
                    ->where('document_type', $type)
                    ->whereNull('replaced_at')
                    ->update(['replaced_at' => now()]);

                $document = $project->siteAccessDocuments()->create([
                    'document_type' => $type,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'status' => SiteAccessDocument::STATUS_SUBMITTED,
                    'uploaded_by' => $user->id,
                    'uploaded_at' => now(),
                ]);

                $project->unsetRelation('siteAccessDocuments');

                return $document;
            });
        } catch (\Throwable $e) {
            Storage::delete($path);

            throw $e;
        }
    }

    /** For the Project Manager side: approve or reject a file (a reason is required when rejecting). */
    public function review(SiteAccessDocument $document, bool $approve, User $reviewer, ?string $remarks = null): void
    {
        $document->update([
            'status' => $approve ? SiteAccessDocument::STATUS_APPROVED : SiteAccessDocument::STATUS_REJECTED,
            'remarks' => $approve ? null : $remarks,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ]);
    }
}
