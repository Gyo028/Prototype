<?php

namespace App\Services;

use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Http\Controllers\ProjectManager\AdditionalChargeController;
use App\Http\Controllers\ProjectManager\DisputeController;
use App\Http\Controllers\ProjectManager\PaymentController;
use App\Http\Controllers\ProjectManager\ProjectController;
use App\Models\Billing;
use App\Models\Contract;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectStatus;
use Illuminate\Support\Collection;

/**
 * Project Manager > Billing & Payments: the data of its three pages, laid out like the
 * customer's Billing & Payments.
 *
 *  - rows()     every project with bills: what needs the Project Manager next (a fixed
 *               number of queries, however many projects there are)
 *  - project()  one project's totals and bills
 *  - bill()     one bill: the payment waiting for verification, earlier payments,
 *               the dispute, and whether a cash or cheque payment can be recorded
 *
 * Bills are paid in full in one payment (QR Ph, cash or cheque).
 */
class ProjectManagerBilling
{
    public const URL = '/project-manager/billing-payments';

    /** A cheque photo: an image or a PDF scan, like the customer's receipts. */
    public const CHEQUE_PHOTO_MIMES = ['jpg', 'jpeg', 'png', 'pdf'];

    public function __construct(private readonly Billings $billings) {}

    public static function billUrl(Billing $billing): string
    {
        return self::URL.'/bills/'.$billing->billing_id;
    }

    public static function paymentCode(Payment $payment): string
    {
        return 'PAY-'.str_pad((string) $payment->payment_id, 4, '0', STR_PAD_LEFT);
    }

    /**
     * The list: one row per project with bills, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        return Project::query()
            ->whereHas('billings')
            ->with(['serviceRequest.customer', 'serviceRequest.eventType', 'status', 'billings.payments'])
            ->latest('project_id')
            ->get()
            ->map(fn (Project $p) => $this->row($p))
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function row(Project $p): array
    {
        $bills = $p->billings->sortBy('billing_id')->values();
        $states = $bills->mapWithKeys(fn (Billing $b) => [$b->billing_id => $this->billings->state($b)]);

        $find = fn (string $state) => $bills->first(fn (Billing $b) => $states[$b->billing_id] === $state);
        $toVerify = $find(Billings::STATE_UNDER_REVIEW);
        $disputed = $find(Billings::STATE_DISPUTED);
        $unpaid = $bills
            ->filter(fn (Billing $b) => in_array($states[$b->billing_id], [Billings::STATE_UNPAID, Billings::STATE_OVERDUE], true))
            ->sortBy(fn (Billing $b) => $b->due_date->toDateString())
            ->first();

        [$status, $label, $bill] = match (true) {
            $toVerify !== null => ['to_verify', 'Verify payment', $toVerify],
            $disputed !== null => ['disputed', $disputed->dispute_status === Billing::DISPUTE_PENDING ? 'Review dispute' : 'Resolve dispute', $disputed],
            $unpaid !== null => [$states[$unpaid->billing_id] === Billings::STATE_OVERDUE ? 'overdue' : 'unpaid', 'Waiting for payment', $unpaid],
            default => ['paid', 'Nothing due', null],
        };

        return [
            'id' => $p->project_id,
            'code' => (string) $p->project_code,
            'title' => CustomerProjectController::titleOf($p->serviceRequest),
            'customer' => $p->serviceRequest->customer?->full_name ?? 'Customer',
            'projectStatus' => ProjectController::STATUS_NAMES[$p->status->status_name] ?? $p->status->status_name,
            'status' => $status, // to_verify | disputed | overdue | unpaid | paid
            'attention' => in_array($status, ['to_verify', 'disputed'], true),
            'next' => [
                'label' => $label,
                'bill' => $bill ? [
                    'id' => $bill->billing_id,
                    'title' => $this->billings->title($bill),
                    'amount' => (float) $bill->amount,
                    'dueDate' => $bill->hasOpenDispute() ? null : $bill->due_date->toDateString(),
                ] : null,
            ],
            // Payment codes, so the search finds a project by any of its payments.
            'paymentCodes' => $bills->flatMap(fn (Billing $b) => $b->payments->map(fn (Payment $pay) => self::paymentCode($pay)))->values()->all(),
        ];
    }

    /**
     * One project's page: the totals and the bills, oldest first.
     *
     * @return array<string, mixed>
     */
    public function project(Project $p): array
    {
        $p->load(['serviceRequest.customer', 'serviceRequest.eventType', 'status', 'billings.payments', 'contracts']);
        $bills = $p->billings->sortBy('billing_id')->values();

        $paid = $bills->filter(fn (Billing $b) => $this->billings->isPaid($b))->sum(fn (Billing $b) => (float) $b->amount);
        $verified = $p->contracts->firstWhere('status', Contract::STATUS_VERIFIED);
        $extras = $bills->where('billing_type', Billing::TYPE_ADDITIONAL_CHARGE)->sum(fn (Billing $b) => (float) $b->amount);
        $unpaid = $bills
            ->reject(fn (Billing $b) => $this->billings->isPaid($b) || $b->status === Billing::STATUS_OVERDUE)
            ->sum(fn (Billing $b) => (float) $b->amount);
        $cancelled = $p->status->status_name === ProjectStatus::CANCELLED;

        return [
            'id' => $p->project_id,
            'code' => (string) $p->project_code,
            'title' => CustomerProjectController::titleOf($p->serviceRequest),
            'customer' => $p->serviceRequest->customer?->full_name ?? 'Customer',
            'projectStatus' => ProjectController::STATUS_NAMES[$p->status->status_name] ?? $p->status->status_name,
            'contractPrice' => $verified ? (float) $verified->contract_data['quotation']['total'] : null,
            'paid' => round($paid, 2),
            // After the contract: the contract price plus additional charges, minus what is paid.
            // Before it: the unpaid bills issued so far.
            'remaining' => $verified
                ? max(0, round((float) $verified->contract_data['quotation']['total'] + $extras - $paid, 2))
                : round($unpaid, 2),
            'bills' => $bills->map(fn (Billing $b) => [
                'id' => $b->billing_id,
                'title' => $this->billings->title($b),
                'kind' => $this->billings->kind($b),
                'amount' => (float) $b->amount,
                'issuedAt' => $b->issued_at->toDateString(),
                'dueDate' => $b->due_date->toDateString(),
                'state' => $this->billings->state($b),
                'url' => self::billUrl($b),
            ])->values()->all(),
            'canAddCharge' => $verified !== null && ! $cancelled,
            'chargeBlockedReason' => $cancelled ? 'This project was cancelled.' : ($verified === null ? 'Additional charges can be added once the contract is verified.' : null),
        ];
    }

    /**
     * One bill's page.
     *
     * @return array<string, mixed>
     */
    public function bill(Billing $billing): array
    {
        $billing->load([
            'payments.recordedBy',
            'project.serviceRequest.customer.user',
            'project.serviceRequest.eventType',
            'project.serviceRequest.preliminaryLayout',
            'project.status',
            'project.billings',
            'project.contracts',
        ]);
        $project = $billing->project;
        $state = $this->billings->state($billing);
        $kind = $this->billings->kind($billing);
        $pending = $billing->payments->firstWhere('status', Payment::STATUS_SUBMITTED);
        [$details, $reason] = $kind === Billings::KIND_ADDITIONAL_CHARGE
            ? AdditionalChargeController::split($billing->description)
            : [null, null];
        $customer = $project->serviceRequest->customer;
        $blocked = self::recordBlockedReason($billing);

        return [
            'project' => [
                'id' => $project->project_id,
                'code' => (string) $project->project_code,
                'title' => CustomerProjectController::titleOf($project->serviceRequest),
                'customer' => [
                    'name' => $customer?->full_name ?? 'Customer',
                    'firstName' => $customer?->first_name ?: 'the customer',
                    'email' => $customer?->user?->email,
                    'phone' => $customer?->contact_number,
                ],
                'projectStatus' => ProjectController::STATUS_NAMES[$project->status->status_name] ?? $project->status->status_name,
                'billingUrl' => self::URL.'/projects/'.$project->project_id,
            ],
            'bill' => [
                'id' => $billing->billing_id,
                'title' => $this->billings->title($billing, $kind),
                'kind' => $kind,
                'amount' => (float) $billing->amount,
                'issuedAt' => $billing->issued_at->toDateString(),
                'dueDate' => $billing->due_date->toDateString(),
                'state' => $state,
                'pastDue' => $state !== Billings::STATE_PAID && ! $billing->hasOpenDispute() && app(ReservationFees::class)->isPastDue($billing),
                'basis' => $this->basis($billing, $kind),
                'details' => $details,
                'reason' => $reason,
                'paidOn' => $billing->payments->firstWhere('status', Payment::STATUS_VERIFIED)?->payment_date->toDateString(),
            ],
            'pending' => $pending ? $this->payment($pending) : null,
            'canDecide' => $pending !== null && $project->status->status_name !== ProjectStatus::CANCELLED,
            'history' => $billing->payments
                ->where('status', '!=', Payment::STATUS_SUBMITTED)
                ->sortByDesc('payment_id')
                ->map(fn (Payment $pay) => $this->payment($pay))
                ->values()
                ->all(),
            'dispute' => $billing->dispute_status !== null
                ? DisputeController::page($project, $billing, $this->billings->title($billing, $kind))
                : null,
            'record' => [
                'canRecord' => $blocked === null,
                'blockedReason' => $blocked,
                'photo' => ['maxMb' => (int) config('payments.receipt.max_mb', 5), 'types' => self::CHEQUE_PHOTO_MIMES],
            ],
        ];
    }

    /**
     * Why a cash or cheque payment can't be recorded for this bill now, or null when it can.
     * Expects the bill's payments and its project's status to be loaded.
     */
    public static function recordBlockedReason(Billing $billing): ?string
    {
        $billing->loadMissing(['payments', 'project.status']);
        $paid = $billing->status === Billing::STATUS_PAID || $billing->payments->contains('status', Payment::STATUS_VERIFIED);

        return match (true) {
            $paid => 'This bill is already paid.',
            $billing->hasOpenDispute() => 'This bill is on hold while its dispute is reviewed.',
            $billing->payments->contains('status', Payment::STATUS_SUBMITTED) => 'A payment for this bill is waiting for verification. Verify or reject it first.',
            $billing->project->status->status_name === ProjectStatus::CANCELLED => 'This project was cancelled.',
            $billing->status === Billing::STATUS_OVERDUE => 'This bill is overdue.',
            default => null,
        };
    }

    /** What the amount is based on, in one line. */
    private function basis(Billing $billing, string $kind): ?string
    {
        $project = $billing->project;
        $request = $project->serviceRequest;
        $peso = fn (float $n) => '₱'.number_format($n, fmod($n, 1.0) === 0.0 ? 0 : 2);

        if ($kind === Billings::KIND_RESERVATION_FEE) {
            $percent = (int) round((float) config('payments.reservation_fee.rate', 0.10) * 100);
            $layout = $request->isCustom() ? null : $request->preliminaryLayout;

            return $layout !== null
                ? "{$percent}% of the initial quotation ({$peso((float) $layout->total_initial_cost)})"
                : "{$percent}% of the budget ({$peso((float) ($request->budget_max ?? $request->budget_min))})";
        }

        if ($kind === Billings::KIND_FINAL) {
            $contract = $project->contracts->where('status', Contract::STATUS_VERIFIED)->sortByDesc('version_number')->first()
                ?? $project->contracts->sortByDesc('version_number')->first();
            $total = $contract?->contract_data['quotation']['total'] ?? null;
            $fee = $project->billings->firstWhere('billing_type', Billing::TYPE_RESERVATION_FEE);

            if ($total === null) {
                return null;
            }

            return $fee
                ? "Contract price {$peso((float) $total)} less the reservation fee {$peso((float) $fee->amount)}"
                : "Contract price {$peso((float) $total)}";
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function payment(Payment $pay): array
    {
        $name = $pay->receipt_file_name ?: ($pay->receipt_file_path ? basename($pay->receipt_file_path) : null);
        $ext = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));

        return [
            'id' => $pay->payment_id,
            'code' => self::paymentCode($pay),
            'amount' => (float) $pay->amount_paid,
            'method' => match ($pay->payment_method) {
                Payment::METHOD_CASH => 'Cash',
                Payment::METHOD_CHEQUE => 'Cheque',
                default => 'QR Ph',
            },
            // QR Ph: the reference number; cheque: the cheque number; cash: none.
            'reference' => $pay->payment_method === Payment::METHOD_CASH ? null : $pay->payment_reference,
            'paidOn' => $pay->payment_date->toDateString(),
            'submittedAt' => $pay->submitted_at->toIso8601String(),
            'status' => $pay->status, // submitted | verified | rejected
            'remarks' => $pay->remarks,
            'recordedBy' => $pay->payment_method !== Payment::METHOD_QR_PH ? $pay->recordedBy?->name : null,
            'decidedAt' => $pay->verified_at?->toIso8601String(),
            'receipt' => $pay->receipt_file_path ? [
                'name' => $name,
                'url' => "/project-manager/payments/{$pay->payment_id}/receipt",
                'isImage' => in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true),
                'valid' => PaymentController::receiptIsValid($pay),
            ] : null,
        ];
    }

    /**
     * The project's bills as small cards for the project page (reservation fee, final bill,
     * additional charges), each linking to its page here.
     *
     * @param  Collection<int, Billing>  $bills  with their payments loaded
     * @return list<array<string, mixed>>
     */
    public function cards(Collection $bills): array
    {
        return $bills->sortBy('billing_id')->map(fn (Billing $b) => [
            'id' => $b->billing_id,
            'title' => $this->billings->title($b),
            'kind' => $this->billings->kind($b),
            'amount' => (float) $b->amount,
            'dueDate' => $b->due_date->toDateString(),
            'state' => $this->billings->state($b),
            'url' => self::billUrl($b),
        ])->values()->all();
    }
}
