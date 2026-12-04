<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProjectManager\DesignProposalController as PmDesignProposalController;
use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Services\DesignProposals;
use App\Services\ProjectNotices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Owner review of the design proposal.
 * Leader (Nov 30): the order is Project Manager → Owner → customer; if any of them asks for
 * revisions, the proposal goes back to the Design Specialist.
 * Decided with the user (Nov 30):
 *   - a "Design Proposals" sidebar page lists the versions waiting for the Owner;
 *   - the Owner sees the files and the PM's finalized quotation read-only, then approves
 *     (remarks optional) or returns it for revision (remarks required);
 *   - returning emails the Design Specialist (no other emails).
 * Uses the group's DesignProposals::review($proposal, 'owner', …).
 */
class DesignProposalController extends Controller
{
    private const FILE_CATEGORIES = [
        DesignProposalFile::CATEGORY_2D => '2D design',
        DesignProposalFile::CATEGORY_3D => '3D visualization',
        DesignProposalFile::CATEGORY_OTHER => 'Other',
    ];

    /** The versions waiting for the Owner, first come, first served. */
    public function index(): Response
    {
        $waiting = DesignProposal::query()
            ->where('status', DesignProposal::STATUS_SUBMITTED)
            ->where('pm_review_decision', DesignProposal::APPROVED)
            ->where('owner_review_decision', DesignProposal::PENDING)
            ->whereHas('project.status', fn ($q) => $q->where('status_name', ProjectStatus::DESIGNING))
            ->with(['project.serviceRequest.customer', 'project.serviceRequest.eventType'])
            ->orderBy('pm_reviewed_at')
            ->get()
            // Only a project's newest version can be waiting.
            ->filter(fn (DesignProposal $d) => PmDesignProposalController::latest($d->project)?->design_proposal_id === $d->design_proposal_id)
            ->values()
            ->map(fn (DesignProposal $d) => [
                'projectId' => $d->project_id,
                'projectCode' => (string) $d->project->project_code,
                'title' => self::title($d->project),
                'customer' => $d->project->serviceRequest?->customer?->full_name ?? '—',
                'version' => $d->version_number,
                'total' => (float) $d->quotation_amount,
                'pmApprovedAt' => $d->pm_reviewed_at?->toIso8601String(),
            ])
            ->all();

        return Inertia::render('owner/design-proposals', ['proposals' => $waiting]);
    }

    /** The review page of a project's newest version. */
    public function show(Project $project): Response
    {
        $d = self::reviewable($project);
        $project->loadMissing(['serviceRequest.customer', 'serviceRequest.eventType', 'projectManager']);
        $d->loadMissing(['items', 'files', 'designSpecialist']);
        $request = $project->serviceRequest;

        $status = match ($d->owner_review_decision) {
            DesignProposal::APPROVED => 'Approved',
            DesignProposal::REVISION_REQUESTED => 'Returned for Revision',
            default => $project->status->status_name === ProjectStatus::DESIGNING ? 'Waiting for your review' : 'Closed',
        };

        return Inertia::render('owner/design-proposal-show', ['proposal' => [
            'projectId' => $project->project_id,
            'projectCode' => (string) $project->project_code,
            'title' => self::title($project),
            'customer' => $request?->customer?->full_name ?? '—',
            'eventDate' => $request?->start_date?->toDateString(),
            'venue' => $request?->venue ?? '—',
            'version' => $d->version_number,
            'status' => $status,
            'submittedBy' => $d->designSpecialist?->full_name ?? 'Design Specialist',
            'submittedAt' => ($d->submitted_at ?? $d->updated_at)->toIso8601String(),
            'files' => $d->files->where('is_current', true)->values()->map(fn (DesignProposalFile $f) => [
                'name' => $f->file_name,
                'url' => "/owner/design-proposals/{$project->project_id}/files/{$f->proposal_file_id}",
                'category' => self::FILE_CATEGORIES[$f->file_category] ?? 'Other',
            ])->all(),
            'externalLink' => $d->external_link,
            'quotation' => [
                'items' => $d->items->map(fn ($i) => [
                    'id' => 'item-'.$i->item_id,
                    'description' => $i->item_name,
                    'quantity' => (int) $i->quantity,
                    'unitPrice' => (float) $i->unit_price,
                ])->values()->all(),
                'discount' => 0,
            ],
            'pmReview' => [
                'remarks' => $d->pm_remarks,
                'reviewedBy' => $project->projectManager?->full_name ?? 'Project Manager',
                'reviewedAt' => ($d->pm_reviewed_at ?? $d->updated_at)->toIso8601String(),
            ],
            'ownerReview' => $d->owner_review_decision === DesignProposal::PENDING ? null : [
                'decision' => $d->owner_review_decision === DesignProposal::APPROVED ? 'approve' : 'return',
                'remarks' => $d->owner_remarks,
                'reviewedAt' => ($d->owner_reviewed_at ?? $d->updated_at)->toIso8601String(),
            ],
        ]]);
    }

        public function approve(Request $request, Project $project, DesignProposals $proposals): RedirectResponse
    {
        $data = $request->validate(['remarks' => ['nullable', 'string', 'max:'.DesignProposals::REMARKS_MAX]]);
        $proposal = self::waiting($project);

        $proposals->review($proposal, 'owner', true, self::clean($data['remarks'] ?? null));

        return to_route('owner.design-proposals.index');
    }

    public function returnForRevision(Request $request, Project $project, DesignProposals $proposals): RedirectResponse
    {
        $data = $request->validate(
            ['remarks' => ['required', 'string', 'max:'.DesignProposals::REMARKS_MAX]],
            ['remarks.required' => 'Revision remarks are required. Tell the Design Specialist what to change.'],
        );
        $proposal = self::waiting($project);

        $proposals->review($proposal, 'owner', false, self::clean($data['remarks']));

        // Leader (Nov 30): it goes back to the Design Specialist.
        ProjectNotices::revisionRequested($project, trim($data['remarks']), 'The Owner');

        return to_route('owner.design-proposals.index');
    }

    /** Opens a design proposal file (add ?download=1 to download it). */
    public function file(Request $request, Project $project, DesignProposalFile $file): StreamedResponse
    {
        $file->loadMissing('proposal');
        abort_unless((int) $file->proposal->project_id === (int) $project->project_id, 404);
        abort_unless($file->proposal->pm_review_decision === DesignProposal::APPROVED, 404);
        abort_unless(Storage::exists($file->file_path), 404);

        return $request->boolean('download') || ! $file->isViewable()
            ? Storage::download($file->file_path, $file->file_name)
            : Storage::response($file->file_path, $file->file_name);
    }

    /** The newest version, once the PM approved it; otherwise 404 (the Owner reviews after the PM). */
    private static function reviewable(Project $project): DesignProposal
    {
        $project->loadMissing('status');
        $d = PmDesignProposalController::latest($project);
        abort_unless($d !== null && $d->pm_review_decision === DesignProposal::APPROVED, 404);

        return $d;
    }

    /** The version the Owner can decide on now, or a message why not. */
    private static function waiting(Project $project): DesignProposal
    {
        $d = self::reviewable($project);

        if ($project->status->status_name !== ProjectStatus::DESIGNING) {
            throw ValidationException::withMessages(['remarks' => 'The design proposal can no longer be reviewed (the project is '.strtolower($project->status->status_name).').']);
        }
        if ($d->owner_review_decision !== DesignProposal::PENDING) {
            throw ValidationException::withMessages(['remarks' => 'This version has already been reviewed.']);
        }

        return $d;
    }

    /** Same title rule as the PM side: the event type, or the typed title of a custom request. */
    private static function title(Project $project): string
    {
        $r = $project->serviceRequest;

        return $r === null ? 'Project' : ($r->isCustom() ? (string) $r->project_title : ($r->eventType?->event_type_name ?? 'Event'));
    }

    private static function clean(?string $remarks): ?string
    {
        $remarks = trim((string) $remarks);

        return $remarks === '' ? null : $remarks;
    }
}