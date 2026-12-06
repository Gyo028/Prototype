<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\ContractSignRequest;
use App\Http\Requests\Customer\ContractUploadRequest;
use App\Models\Contract;
use App\Models\Project;
use App\Services\Contracts;
use App\Services\StaffNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Customer > My Projects > Contract.
 *
 * The customer reads the contract PDF, then signs it electronically or uploads
 * a signed copy; signing emails the Project Manager to verify it. If a detail is
 * wrong, the customer reports it before signing: their own name, contact number
 * and address are corrected in My Profile, the event details by the Project
 * Manager. The final bill comes with the contract and is paid on Billing &
 * Payments, any time before the project is completed.
 */
class ContractController extends Controller
{
    public function __construct(
        private Contracts $contracts,
        private StaffNotifier $notifier,
    ) {}

    public function sign(ContractSignRequest $request, Project $project): RedirectResponse
    {
        ProjectController::ensureOwned($request, $project);

        $contract = $this->contracts->current($project);

        if ($reason = $this->contracts->signBlockedReason($project, $contract)) {
            return back()->withErrors(['contract' => $reason]);
        }

        // The name under the signature is the customer's name on their account.
        $this->contracts->signElectronically($contract, $request->strokes(), $project->serviceRequest->customer->full_name);
        $this->notifier->contractSigned($project, $contract);

        return back();
    }

    public function upload(ContractUploadRequest $request, Project $project): RedirectResponse
    {
        ProjectController::ensureOwned($request, $project);

        $contract = $this->contracts->current($project);

        if ($reason = $this->contracts->signBlockedReason($project, $contract)) {
            return back()->withErrors(['contract' => $reason]);
        }

        $this->contracts->upload($contract, $request->file('file'));
        $this->notifier->contractSigned($project, $contract);

        return back();
    }

    /** Reports a wrong detail in the unsigned contract to the Project Manager. */
    public function report(Request $request, Project $project): RedirectResponse
    {
        ProjectController::ensureOwned($request, $project);

        $data = $request->validate([
            'note' => ['required', 'string', 'max:'.Contracts::REMARKS_MAX],
        ], [
            'note.required' => 'Tell us what is wrong in the contract.',
            'note.max' => 'Keep it to '.Contracts::REMARKS_MAX.' characters or fewer.',
        ]);

        $contract = $this->contracts->current($project);

        if ($contract === null || $contract->status !== Contract::STATUS_ISSUED || $this->contracts->signBlockedReason($project, $contract) !== null) {
            return back()->withErrors(['note' => 'This contract can no longer be corrected.']);
        }

        $this->contracts->requestCorrection($contract, $data['note']);
        $this->notifier->contractCorrectionRequested($project, $contract);

        return back();
    }

    /**
     * Opens a contract version's PDF; ?signed=1 opens the customer's signed copy
     * and ?executed=1 the fully signed contract (with the Owner's signature).
     * Add &download=1 to download.
     */
    public function file(Request $request, Project $project, Contract $contract): StreamedResponse
    {
        ProjectController::ensureOwned($request, $project);
        abort_unless((int) $contract->project_id === (int) $project->project_id, 404);

        $which = $request->boolean('executed') ? 'executed' : ($request->boolean('signed') ? 'signed' : 'contract');
        $path = match ($which) {
            'executed' => $contract->executed_contract_path,
            'signed' => $contract->signed_contract_path,
            default => $contract->contract_file_path,
        };

        abort_unless($path && Storage::exists($path), 404);

        $name = $contract->downloadName($which);

        return $request->boolean('download') ? Storage::download($path, $name) : Storage::response($path, $name);
    }
}
