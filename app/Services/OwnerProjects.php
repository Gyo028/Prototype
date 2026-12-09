<?php

namespace App\Services;

use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Http\Controllers\ProjectManager\EventDateController;
use App\Http\Controllers\ProjectManager\ProjectController as PmProjectController;
use App\Models\AppointmentOutcomeFile;
use App\Models\Billing;
use App\Models\Contract;
use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;

/**
 * The Owner's read-only project page, laid out like the customer's: the header with a
 * status band, the 7 steps (ProjectProgress decides their states), and the selected
 * step's details. Each step shows only what is finished, approved or final:
 *  - Consultation: the recorded outcome, and the reservation fee.
 *  - Ocular Visit: the recorded site assessment.
 *  - Proposal: the version waiting for the Owner (with Approve / Return), or else the
 *    version the customer approved.
 *  - Contract: the verified contract, the final bill and any additional charges.
 *  - Fabrication / Installation: the phases marked done.
 *  - Completed: what was billed, paid and still unpaid.
 * Each part loads on its own, so the page can send only the current step's part with
 * the page and the rest right after it (Owner\ProjectController).
 */
class OwnerProjects
{
    /** The step-row descriptions, from the Owner's side. */
    private const DESCRIPTIONS = [
        'consultation' => 'The Project Manager meets the customer to talk through the event.',
        'ocular_visit' => 'The team visits the venue to take measurements and check the site.',
        'design' => 'The Design Specialist prepares the design proposal and final quotation.',
        'contract' => 'The customer signs the contract; work starts once it is verified.',
        'fabrication' => 'The team builds and prepares the pieces for the event.',
        'installation' => 'The team sets up at the venue.',
        'completed' => 'The event is done.',
    ];

    /** Which parts each step shows: the current step's come with the page. */
    public const PARTS = [
        'consultation' => ['consultation', 'bills'],
        'ocular_visit' => ['siteAssessment'],
        'design' => ['proposal'],
        'contract' => ['contract', 'bills'],
        'fabrication' => ['execution'],
        'installation' => ['execution'],
        'completed' => ['bills', 'execution'],
    ];

    private const CHANGE_LABELS = ['date' => 'Event date', 'time' => 'Event time', 'venue' => 'Venue', 'guests' => 'Guests', 'budget' => 'Budget'];

    private const FILE_CATEGORIES = [
        DesignProposalFile::CATEGORY_2D => '2D design',
        DesignProposalFile::CATEGORY_3D => '3D visualization',
        DesignProposalFile::CATEGORY_OTHER => 'Other',
    ];

    public function __construct(private Billings $billings, private ProjectProgress $progress, private ProjectManagerLists $lists) {}

    /**
     * The header, the steps and the band.
     *
     * @return array{project: array<string, mixed>, steps: list<array<string, mixed>>, currentStep: string, band: array{text: string|null, attention: bool}}
     */
    public function page(Project $p): array
    {
        $p->loadMissing(['status', 'serviceRequest.customer', 'serviceRequest.eventType', 'projectManager', 'designSpecialist']);
        $r = $p->serviceRequest;
        $statusName = $p->status->status_name;
        $progress = $this->progress->for($p);
        $row = $this->lists->projects(forOwner: true, only: $p->project_id)[0] ?? null;

        return [
            'project' => [
                'id' => $p->project_id,
                'code' => (string) $p->project_code,
                'title' => CustomerProjectController::titleOf($r),
                'custom' => $r->isCustom(),
                'customer' => $r->customer?->full_name ?? '—',
                'startDate' => $r->start_date->toDateString(),
                'endDate' => $r->end_date->toDateString(),
                'venue' => (string) $r->venue,
                'status' => PmProjectController::STATUS_NAMES[$statusName] ?? $statusName,
                'cancelled' => $statusName === ProjectStatus::CANCELLED,
                // The latest move of the event to a later date, with the reason.
                'eventMove' => EventDateController::latest($p),
                // Completed with the final bill still to be paid: unpaid, under_review, disputed or overdue.
                'finalBillState' => $statusName === ProjectStatus::COMPLETED ? $this->unpaidFinalBill($p) : null,
                'handledBy' => ['projectManager' => $p->projectManager?->full_name, 'designer' => $p->designSpecialist?->full_name],
            ],
            // The customer's steps, worded for the Owner; only the short note under each is kept.
            'steps' => collect($progress['steps'])->map(fn (array $s) => [
                ...$s,
                'description' => self::DESCRIPTIONS[$s['key']] ?? $s['description'],
                'summary' => null,
                'details' => [],
            ])->all(),
            'currentStep' => $progress['currentStep'],
            'band' => ['text' => $row['next'] ?? null, 'attention' => (bool) ($row['attention'] ?? false)],
        ];
    }

    /** The final bill's state while it is still to be paid, or null. */
    private function unpaidFinalBill(Project $p): ?string
    {
        $bill = $p->finalBill()->first();
        $state = $bill ? $this->billings->state($bill) : null;

        return $state === Billings::STATE_PAID ? null : $state;
    }

    private function fileUrl(Project $p, AppointmentOutcomeFile $f): string
    {
        return "/owner/projects/{$p->project_id}/files/{$f->outcome_file_id}";
    }

    /** The held consultation's recorded outcome, or null. */
    public function consultation(Project $p): ?array
    {
        $held = $p->schedules()
            ->where('schedule_type', ProjectSchedule::TYPE_CONSULTATION)
            ->where('schedule_status', ProjectSchedule::STATUS_COMPLETED)
            ->with('outcome.files')
            ->latest('start_datetime')
            ->first();
        $outcome = $held?->outcome;
        if ($outcome === null) {
            return null;
        }

        [$summary, $additional] = PmProjectController::splitNotes($outcome->notes);
        $file = $outcome->files->firstWhere('file_type', AppointmentOutcomeFile::TYPE_ATTACHMENT);

        return [
            'date' => $held->start_datetime->toDateString(),
            'mode' => $held->meeting_mode,
            'decision' => array_search($p->customer_proceed_decision, PmProjectController::DECISIONS, true) ?: 'On hold',
            'summary' => trim($summary),
            'additionalNotes' => $additional ? trim($additional) : null,
            // What the consultation changed from the original request: "Guests: 150 → 200"
            'changes' => $outcome->request_changes
                ? collect($outcome->request_changes)->map(fn (array $c, string $key) => (self::CHANGE_LABELS[$key] ?? ucfirst($key)).": {$c['from']} → {$c['to']}")->values()->all()
                : null,
            'notesFile' => $file ? ['name' => $file->file_name, 'url' => $this->fileUrl($p, $file)] : null,
        ];
    }

    /** The recorded site assessment, or null. */
    public function siteAssessment(Project $p): ?array
    {
        $visit = $p->schedules()
            ->where('schedule_type', ProjectSchedule::TYPE_OCULAR_VISIT)
            ->where('schedule_status', ProjectSchedule::STATUS_COMPLETED)
            ->with('outcome.files')
            ->latest('start_datetime')
            ->first();
        $outcome = $visit?->outcome;
        $report = $outcome?->files->firstWhere('file_type', AppointmentOutcomeFile::TYPE_REPORT);
        if ($report === null) {
            return null;
        }

        return [
            'date' => $visit->start_datetime->toDateString(),
            'findings' => $outcome->notes,
            'report' => ['name' => $report->file_name, 'url' => $this->fileUrl($p, $report)],
            'photos' => $outcome->files->where('file_type', AppointmentOutcomeFile::TYPE_PHOTO)
                ->map(fn (AppointmentOutcomeFile $f) => ['id' => $f->outcome_file_id, 'name' => $f->file_name, 'url' => $this->fileUrl($p, $f)])
                ->values()->all(),
        ];
    }

    /** The version waiting for the Owner, or else the one the customer approved. */
    public function proposal(Project $p): ?array
    {
        $p->loadMissing(['status', 'designProposals', 'projectManager', 'serviceRequest.preliminaryLayout']);
        $waiting = ProjectManagerLists::awaitingOwner($p, $p->status->status_name);
        $d = $waiting ?? $p->designProposals
            ->where('status', DesignProposal::STATUS_SUBMITTED)
            ->where('customer_decision', DesignProposal::APPROVED)
            ->sortByDesc('version_number')
            ->first();

        if ($d === null) {
            return null;
        }

        $d->loadMissing(['items', 'files', 'designSpecialist']);

        return [
            'version' => $d->version_number,
            // The same statuses as the Project Manager's card, so its tracker and parts are reused.
            'status' => $waiting ? 'Awaiting Owner' : 'Approved',
            'submittedBy' => $d->designSpecialist?->full_name ?? 'Design Specialist',
            'submittedAt' => ($d->submitted_at ?? $d->updated_at)->toIso8601String(),
            'notes' => (string) $d->designer_notes,
            'files' => $d->files->where('is_current', true)->values()->map(fn (DesignProposalFile $f) => [
                'name' => $f->file_name,
                'url' => "/owner/design-proposals/{$p->project_id}/files/{$f->proposal_file_id}",
                'category' => self::FILE_CATEGORIES[$f->file_category] ?? 'Other',
            ])->all(),
            'externalLink' => $d->external_link,
            'quotation' => [
                'items' => $d->items->map(fn ($i) => [
                    'id' => 'item-'.$i->item_id,
                    'section' => $i->section ?: 'decor',
                    'description' => $i->item_name,
                    'quantity' => (int) $i->quantity,
                    'unit' => $i->unit,
                    'unitPrice' => (float) $i->unit_price,
                ])->values()->all(),
                'discount' => 0,
            ],
            'review' => [
                'decision' => 'approve',
                'remarks' => $d->pm_remarks,
                'reviewedBy' => $p->projectManager?->full_name ?? 'Project Manager',
                'reviewedAt' => ($d->pm_reviewed_at ?? $d->updated_at)->toIso8601String(),
            ],
            'approvedAt' => $waiting ? null : $d->decision_date?->toIso8601String(),
            'estimate' => PmProjectController::estimate($p),
        ];
    }

    /** The verified contract, or null. */
    public function contract(Project $p): ?array
    {
        $c = $p->contracts()->where('status', Contract::STATUS_VERIFIED)->orderByDesc('version_number')->first();
        if ($c === null) {
            return null;
        }

        return [
            'code' => $c->code(),
            'version' => $c->version_number,
            'amount' => (float) ($c->contract_data['quotation']['total'] ?? 0),
            'verifiedAt' => ($c->verified_at ?? $c->reviewed_at ?? $c->updated_at)->toIso8601String(),
            'file' => $c->signed_contract_path ? [
                'name' => $c->downloadName('signed'),
                'url' => "/owner/projects/{$p->project_id}/contracts/{$c->contract_id}/file",
            ] : null,
        ];
    }

    /**
     * Every issued bill, paid or not, with the totals.
     *
     * @return array{items: list<array<string, mixed>>, billed: float, paid: float, unpaid: float}
     */
    public function bills(Project $p): array
    {
        $items = $p->billings()
            ->whereNotNull('issued_at')
            ->with('payments')
            ->orderBy('issued_at')
            ->orderBy('billing_id')
            ->get()
            ->map(function (Billing $b) {
                $paid = $this->billings->isPaid($b);
                $verified = $b->payments->where('status', Payment::STATUS_VERIFIED)->sortByDesc('verified_at')->first();

                return [
                    'id' => $b->billing_id,
                    'kind' => $this->billings->kind($b),
                    'title' => $this->billings->title($b),
                    'amount' => (float) $b->amount,
                    'status' => $paid ? 'Paid' : ($b->status === Billing::STATUS_OVERDUE ? 'Overdue' : 'Unpaid'),
                    'paidOn' => $paid ? ($verified?->verified_at ?? $verified?->payment_date ?? $b->updated_at)?->toDateString() : null,
                    'dueDate' => $b->due_date?->toDateString(),
                ];
            })->values();

        $billed = round((float) $items->sum('amount'), 2);
        $paid = round((float) $items->where('status', 'Paid')->sum('amount'), 2);

        return ['items' => $items->all(), 'billed' => $billed, 'paid' => $paid, 'unpaid' => round($billed - $paid, 2)];
    }

    /** @return list<array{id: int, phase: string, startDate: string, endDate: string}> the fabrication and installation phases marked done */
    public function execution(Project $p): array
    {
        return $p->schedules()
            ->whereIn('schedule_type', [ProjectSchedule::TYPE_FABRICATION, ProjectSchedule::TYPE_INSTALLATION])
            ->where('schedule_status', ProjectSchedule::STATUS_COMPLETED)
            ->orderBy('start_datetime')
            ->get()
            ->map(fn (ProjectSchedule $s) => [
                'id' => $s->schedule_id,
                'phase' => $s->schedule_type === ProjectSchedule::TYPE_FABRICATION ? 'fabrication' : 'installation',
                'startDate' => $s->start_datetime->toDateString(),
                'endDate' => $s->end_datetime->toDateString(),
            ])->values()->all();
    }
}
