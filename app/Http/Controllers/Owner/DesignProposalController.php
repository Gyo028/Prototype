<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProjectManager\DesignProposalController as PmDesignProposalController;
use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Services\DesignDeadlines;
use App\Services\DesignProposals;
use App\Services\InAppNotifications;
use App\Services\ProjectNotices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Owner's review of a design proposal, after the Project Manager approved it. The review
 * is on the project page (Owner > Projects); the sidebar counts the versions waiting.
 *  - Approve (remarks optional): the customer can review it now and is emailed.
 *  - Return for revision (remarks required): it goes back to the Design Specialist with an
 *    automatic deadline for the next version (DesignDeadlines), and they are emailed.
 * The files and the Project Manager's finalized quotation are read-only.
 */
class DesignProposalController extends Controller
{
    /** How many versions wait for the Owner (the count beside Projects in the sidebar). */
    public static function waitingCount(): int
    {
        return self::waitingQuery()
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('design_proposals as newer')
                ->whereColumn('newer.project_id', 'design_proposals.project_id')
                ->whereColumn('newer.version_number', '>', 'design_proposals.version_number')
                ->where('newer.status', DesignProposal::STATUS_SUBMITTED))
            ->count();
    }

    private static function waitingQuery()
    {
        return DesignProposal::query()
            ->where('status', DesignProposal::STATUS_SUBMITTED)
            ->where('pm_review_decision', DesignProposal::APPROVED)
            ->where('owner_review_decision', DesignProposal::PENDING)
            ->whereHas('project.status', fn ($q) => $q->where('status_name', ProjectStatus::DESIGNING));
    }

    public function approve(Request $request, Project $project, DesignProposals $proposals): RedirectResponse
    {
        $data = $request->validate(['remarks' => ['nullable', 'string', 'max:'.DesignProposals::REMARKS_MAX]]);
        $proposal = self::waiting($project);

        $proposals->review($proposal, 'owner', true, self::clean($data['remarks'] ?? null));
        ProjectNotices::proposalReadyForCustomer($project, $proposal->fresh());
        app(InAppNotifications::class)->proposalApprovedByOwner($project, (int) $proposal->version_number);

        return back();
    }

    public function returnForRevision(Request $request, Project $project, DesignProposals $proposals): RedirectResponse
    {
        $data = $request->validate(
            ['remarks' => ['required', 'string', 'max:'.DesignProposals::REMARKS_MAX]],
            ['remarks.required' => 'Revision remarks are required. Tell the Design Specialist what to change.'],
        );
        $proposal = self::waiting($project);

        $proposals->review($proposal, 'owner', false, self::clean($data['remarks']));
        DesignDeadlines::applyAutomatic($project);

        ProjectNotices::revisionRequested($project->fresh(), trim($data['remarks']), 'The Owner');
        app(InAppNotifications::class)->proposalReturnedByOwner($project, trim($data['remarks']));

        return back();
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

    private static function clean(?string $remarks): ?string
    {
        $remarks = trim((string) $remarks);

        return $remarks === '' ? null : $remarks;
    }
}