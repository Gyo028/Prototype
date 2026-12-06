<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\ServiceRequestRequest;
use App\Models\Contract;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Services\Contracts;
use App\Services\ProjectNotices;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Project Manager > Projects > Contract.
 *
 *  - Before the customer signs: the Project Manager can correct the event details
 *    (venue, guest count, event time). The project's details are updated and a
 *    corrected version replaces the unsigned one; the customer is emailed.
 *  - Once signed: the Project Manager reads the signed copy and verifies it, or
 *    rejects it with a reason (required). Verifying makes the fully signed PDF and
 *    moves the project to Fabricating; rejecting issues the next version to sign.
 *    The customer is emailed either way.
 */
class ContractController extends Controller
{
    public function approve(Request $request, Project $project, Contracts $contracts): RedirectResponse
    {
        $contracts->review(self::waitingForReview($project, $contracts), true, $request->user());
        ProjectNotices::contractReviewed($project, true);

        return back();
    }

    public function reject(Request $request, Project $project, Contracts $contracts): RedirectResponse
    {
        $data = $request->validate([
            'remarks' => ['required', 'string', 'max:'.Contracts::REMARKS_MAX],
        ], [
            'remarks.required' => 'Tell the customer why the signed contract was not accepted.',
        ]);

        $remarks = trim($data['remarks']);
        $contracts->review(self::waitingForReview($project, $contracts), false, $request->user(), $remarks);
        ProjectNotices::contractReviewed($project, false, $remarks);

        return back();
    }

    /**
     * Corrects the event details printed on the unsigned contract. The price, items and
     * event dates come from the approved quotation and the schedule, so they stay as they are.
     */
    public function details(Request $request, Project $project, Contracts $contracts): RedirectResponse
    {
        $project->loadMissing(['status', 'serviceRequest']);
        $serviceRequest = $project->serviceRequest;
        $custom = $serviceRequest->isCustom();

        $data = $request->validate([
            'venue' => ['required', 'string', 'max:255'],
            ...($custom ? [] : [
                'guests' => ['required', 'integer', 'min:1', 'max:100000'],
                'startTime' => ['required', 'date_format:H:i'],
                'endTime' => ['bail', 'required', 'date_format:H:i', self::longEnough($request)],
            ]),
        ], [
            'venue.required' => 'Enter the venue.',
            'guests.*' => 'Enter the expected number of guests.',
            'startTime.*' => 'Choose a valid start time.',
            'endTime.required' => 'Choose a valid end time.',
            'endTime.date_format' => 'Choose a valid end time.',
        ]);

        $contract = $contracts->current($project);

        if ($project->status->status_name !== ProjectStatus::CONTRACT || $contract?->status !== Contract::STATUS_ISSUED) {
            throw ValidationException::withMessages(['venue' => 'The contract can only be corrected before the customer signs it.']);
        }

        $changes = array_filter([
            'venue' => trim($data['venue']),
            'guest_count' => $custom ? null : (int) $data['guests'],
            'event_start_time' => $custom ? null : $data['startTime'].':00',
            'event_end_time' => $custom ? null : $data['endTime'].':00',
        ], fn ($value) => $value !== null);

        $current = [
            'venue' => $serviceRequest->venue,
            'guest_count' => $serviceRequest->guest_count === null ? null : (int) $serviceRequest->guest_count,
            'event_start_time' => $serviceRequest->event_start_time ? substr($serviceRequest->event_start_time, 0, 5).':00' : null,
            'event_end_time' => $serviceRequest->event_end_time ? substr($serviceRequest->event_end_time, 0, 5).':00' : null,
        ];

        if (array_intersect_key($current, $changes) === $changes) {
            throw ValidationException::withMessages(['venue' => 'Nothing was changed.']);
        }

        DB::transaction(function () use ($serviceRequest, $changes, $contracts, $contract) {
            $serviceRequest->update($changes);
            $contracts->reissue($contract, 'Event details corrected by the Project Manager.');
        });

        ProjectNotices::contractCorrected($project->fresh());

        return back();
    }

    /**
     * Opens a contract version's file: the customer's signed copy by default,
     * ?file=contract the unsigned PDF, ?file=executed the fully signed one.
     * Add ?download=1 to download it.
     */
    public function file(Request $request, Project $project, Contract $contract): StreamedResponse
    {
        abort_unless((int) $contract->project_id === (int) $project->project_id, 404);

        $which = in_array($request->query('file'), ['contract', 'executed'], true) ? $request->query('file') : 'signed';
        $path = match ($which) {
            'contract' => $contract->contract_file_path,
            'executed' => $contract->executed_contract_path,
            default => $contract->signed_contract_path,
        };
        abort_unless($path && Storage::exists($path), 404);

        $name = $contract->downloadName($which);
        $viewable = $which !== 'signed' || in_array($contract->signedExtension(), ['pdf', 'jpg', 'jpeg', 'png'], true);

        return $request->boolean('download') || ! $viewable
            ? Storage::download($path, $name)
            : Storage::response($path, $name);
    }

    /** The end time is at least the event's minimum length after the start time. */
    private static function longEnough(Request $request): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($request) {
            $start = $request->input('startTime');

            if (! is_string($start) || ! preg_match('/^\d{2}:\d{2}$/', $start)) {
                return;
            }

            $minutes = fn (string $t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);

            if ($minutes($value) - $minutes($start) < ServiceRequestRequest::MIN_EVENT_HOURS * 60) {
                $fail('The event must run at least '.ServiceRequestRequest::MIN_EVENT_HOURS.' hours.');
            }
        };
    }

    /** The signed version the Project Manager can decide on now, or a message why not. */
    private static function waitingForReview(Project $project, Contracts $contracts): Contract
    {
        $project->loadMissing('status');
        $fail = fn (string $message) => throw ValidationException::withMessages(['remarks' => $message]);

        if ($project->status->status_name !== ProjectStatus::CONTRACT) {
            $fail('The contract can no longer be reviewed (the project is '.strtolower($project->status->status_name).').');
        }

        $contract = $contracts->current($project);

        if ($contract === null || $contract->status === Contract::STATUS_ISSUED) {
            $fail('The customer has not signed the contract yet.');
        }

        if ($contract->status !== Contract::STATUS_SIGNED) {
            $fail('This contract has already been reviewed.');
        }

        return $contract;
    }
}
