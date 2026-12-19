<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Mail\NoticeMail;
use App\Models\Billing;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Services\ConsultationScheduler;
use App\Services\Contracts;
use App\Services\ProjectManagerBilling;
use App\Services\ProjectNotices;
use App\Services\StaffNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Project Manager > Billing & Payments > a bill: the payments.
 *
 *  - verify   a QR Ph payment the customer sent: needs a valid receipt (an image or a PDF);
 *             the customer is emailed a payment confirmation
 *  - reject   needs remarks; the customer is emailed them and can pay again
 *  - record   a cash or cheque payment received in person, for the bill's full amount,
 *             saved as verified (a cheque also needs its number and a photo of it)
 *
 * Bills are paid in full in one payment. A paid reservation fee books the project and
 * confirms its event date; a verified final bill lets fabrication start once the contract
 * is verified. Payments can still be recorded on a completed project, since completion
 * and payment are tracked separately.
 */
class PaymentController extends Controller
{
    /** Receipt files that can be verified (the customer's upload allows pdf, jpg, jpeg, png). */
    public const RECEIPT_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    public function verify(Request $request, Project $project, Payment $payment, Contracts $contracts): RedirectResponse
    {
        $data = $request->validate(['remarks' => ['nullable', 'string', 'max:255']]);
        $billing = self::billingOf($project, $payment);

        // A missing or invalid receipt cannot be verified.
        if (! self::receiptIsValid($payment)) {
            throw ValidationException::withMessages([
                'receipt' => 'This payment has no valid receipt (an image or a PDF), so it cannot be verified. Reject it and ask the customer to send a new one.',
            ]);
        }

        DB::transaction(function () use ($payment, $billing, $project, $data) {
            $payment->update([
                'status' => Payment::STATUS_VERIFIED,
                'verified_at' => Carbon::now(ConsultationScheduler::TIMEZONE),
                'remarks' => self::clean($data['remarks'] ?? null),
            ]);

            self::settle($billing, $project);
        });

        if ($billing->billing_type === Billing::TYPE_FINAL_BILLING) {
            $contracts->startFabricationIfReady($project);
        }

        self::sendConfirmation($project, $billing->fresh(), $payment->fresh());
        app(StaffNotifier::class)->paymentReceived($billing->fresh(), $payment->fresh());

        return back();
    }

    public function reject(Request $request, Project $project, Payment $payment): RedirectResponse
    {
        $data = $request->validate(
            ['remarks' => ['required', 'string', 'max:255']],
            ['remarks.required' => 'Remarks are required when rejecting a payment. Tell the customer what is wrong.'],
        );

        $billing = self::billingOf($project, $payment);

        $payment->update([
            'status' => Payment::STATUS_REJECTED,
            'remarks' => self::clean($data['remarks']),
        ]);

        self::sendRejection($project, $billing, $payment->fresh());

        return back();
    }

    /**
     * A cash or cheque payment the customer paid in person, for the bill's full amount.
     * The amount, method, date and (for cheques) the cheque number and photo are saved as
     * verified. billingId null means the reservation fee.
     */
    public function record(Request $request, Project $project, Contracts $contracts): RedirectResponse
    {
        $photo = config('payments.receipt.max_mb', 5);
        $data = $request->validate([
            'billingId' => ['nullable', 'integer'],
            'method' => ['required', 'in:Cash,Cheque'],
            'paidOn' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Carbon::now(ConsultationScheduler::TIMEZONE)->toDateString()],
            'chequeNo' => ['nullable', 'required_if:method,Cheque', 'string', 'max:100'],
            'chequePhoto' => [
                'nullable', 'required_if:method,Cheque', 'file',
                'mimes:'.implode(',', ProjectManagerBilling::CHEQUE_PHOTO_MIMES), 'max:'.((int) $photo * 1024),
            ],
        ], [
            'method.required' => 'Select the payment method.',
            'paidOn.required' => 'Enter the date the payment was received.',
            'paidOn.before_or_equal' => 'The payment date cannot be in the future.',
            'chequeNo.required_if' => 'Enter the cheque number.',
            'chequePhoto.required_if' => 'Upload a photo of the cheque.',
            'chequePhoto.mimes' => 'The cheque photo must be a JPG, PNG or PDF file.',
            'chequePhoto.max' => 'The cheque photo must be '.$photo.' MB or smaller.',
        ]);

        $billing = $data['billingId'] === null
            ? $project->billings()->where('billing_type', Billing::TYPE_RESERVATION_FEE)->first()
            : $project->billings()->whereKey($data['billingId'])->first();

        if ($billing === null) {
            throw ValidationException::withMessages(['target' => 'Select the bill this payment is for.']);
        }

        if ($reason = ProjectManagerBilling::recordBlockedReason($billing)) {
            throw ValidationException::withMessages(['target' => $reason]);
        }

        $cheque = $data['method'] === 'Cheque';
        $file = $cheque ? $request->file('chequePhoto') : null;
        $folder = sprintf('customers/%d/projects/%d/payments', $project->serviceRequest->customer_id, $project->project_id);
        $stored = $file?->store($folder);

        try {
            DB::transaction(function () use ($request, $project, $billing, $data, $cheque, $file, $stored) {
                $now = Carbon::now(ConsultationScheduler::TIMEZONE);

                $billing->payments()->create([
                    'amount_paid' => round((float) $billing->amount, 2), // always the full amount
                    'payment_reference' => $cheque ? trim((string) $data['chequeNo']) : 'Cash',
                    'payment_date' => $data['paidOn'],
                    'receipt_file_name' => $file ? mb_substr($file->getClientOriginalName(), 0, 150) : null,
                    'receipt_file_path' => $stored,
                    'submitted_at' => $now,
                    'payment_method' => $cheque ? Payment::METHOD_CHEQUE : Payment::METHOD_CASH,
                    'status' => Payment::STATUS_VERIFIED,
                    'verified_at' => $now,
                    'recorded_by' => $request->user()->id,
                ]);

                self::settle($billing, $project->loadMissing('status'));
            });
        } catch (\Throwable $e) {
            if ($stored) {
                Storage::delete($stored); // nothing was saved, so remove the uploaded photo again
            }

            throw $e;
        }

        if ($billing->billing_type === Billing::TYPE_FINAL_BILLING) {
            $contracts->startFabricationIfReady($project);
        }

        $recorded = $billing->payments()->latest('payment_id')->first();
        self::sendConfirmation($project, $billing->fresh(), $recorded);
        if ($recorded) {
            app(StaffNotifier::class)->paymentReceived($billing->fresh(), $recorded);
        }

        return back();
    }

    /**
     * After a payment is verified: the bill is paid once covered. A paid reservation fee
     * books the project and confirms its event date, so the date is taken on the calendar.
     */
    public static function settle(Billing $billing, Project $project): void
    {
        $verified = (float) $billing->payments()->where('status', Payment::STATUS_VERIFIED)->sum('amount_paid');
        if ($verified >= (float) $billing->amount) {
            $billing->update(['status' => Billing::STATUS_PAID]);
        }

        if ($billing->billing_type !== Billing::TYPE_RESERVATION_FEE || $billing->fresh()->status !== Billing::STATUS_PAID) {
            return;
        }

        $project->loadMissing('status');
        if ($project->status->status_name === ProjectStatus::CONSULTATION) {
            $project->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::BOOKED)]);
        }

        $project->schedules()
            ->where('schedule_type', ProjectSchedule::TYPE_EVENT)
            ->where('schedule_status', ProjectSchedule::STATUS_TENTATIVE)
            ->update(['schedule_status' => ProjectSchedule::STATUS_CONFIRMED]);
    }

    /**
     * Emails the customer a payment confirmation (verified QR Ph, cash or cheque).
     * After the reservation fee is paid it also prompts them to book the ocular visit.
     */
    public static function sendConfirmation(Project $project, Billing $billing, ?Payment $payment): void
    {
        if ($payment === null) {
            return;
        }

        $project->loadMissing('serviceRequest.customer');
        $paid = (float) $billing->payments()->where('status', Payment::STATUS_VERIFIED)->sum('amount_paid');
        $balance = max(0, round((float) $billing->amount - $paid, 2));
        $method = match ($payment->payment_method) {
            Payment::METHOD_CASH => 'Cash',
            Payment::METHOD_CHEQUE => 'Cheque no. '.$payment->payment_reference,
            default => 'QR Ph (ref. '.$payment->payment_reference.')',
        };

        $lines = ['We received and verified your payment. Thank you!'];
        if ($billing->billing_type === Billing::TYPE_RESERVATION_FEE && $balance <= 0) {
            $lines[] = 'Your event date is confirmed. Please log in and book your ocular visit.';
        }

        ProjectNotices::toCustomer($project, new NoticeMail(
            subjectLine: "Payment confirmation · {$project->project_code}",
            heading: 'Payment confirmation',
            greeting: 'Hi '.($project->serviceRequest?->customer?->full_name ?? 'there').',',
            lines: $lines,
            details: [
                'Project' => (string) $project->project_code,
                'Bill' => self::billName($billing),
                'Amount paid' => ProjectNotices::peso((float) $payment->amount_paid),
                'Payment method' => $method,
                'Payment date' => Carbon::parse($payment->payment_date)->format('M j, Y'),
                'Remaining balance of this bill' => ProjectNotices::peso($balance),
            ],
        ));
    }

    /** Emails the customer that their payment was not accepted, with the remarks, so they can pay again. */
    public static function sendRejection(Project $project, Billing $billing, Payment $payment): void
    {
        $project->loadMissing('serviceRequest.customer');

        ProjectNotices::toCustomer($project, new NoticeMail(
            subjectLine: "Your payment was not accepted · {$project->project_code}",
            heading: 'Your payment was not accepted',
            greeting: 'Hi '.($project->serviceRequest?->customer?->full_name ?? 'there').',',
            lines: [
                'We checked the payment you sent and could not accept it. Please see the remarks below.',
                'Please log in and send a new payment for this bill by its due date.',
            ],
            details: [
                'Project' => (string) $project->project_code,
                'Bill' => self::billName($billing),
                'Amount' => ProjectNotices::peso((float) $payment->amount_paid),
                'Reference no.' => (string) $payment->payment_reference,
                'Remarks' => (string) $payment->remarks,
                'Due date' => $billing->due_date->format('M j, Y'),
            ],
        ));
    }

    /** Opens a payment's receipt or cheque photo (add ?download=1 to download it). */
    public function receipt(Request $request, Payment $payment): StreamedResponse
    {
        abort_unless($payment->receipt_file_path && Storage::exists($payment->receipt_file_path), 404);

        return $request->boolean('download')
            ? Storage::download($payment->receipt_file_path, $payment->receipt_file_name)
            : Storage::response($payment->receipt_file_path, $payment->receipt_file_name);
    }

    /** "Reservation fee", "Final bill", or the additional charge's details. */
    private static function billName(Billing $billing): string
    {
        return match ($billing->billing_type) {
            Billing::TYPE_RESERVATION_FEE => 'Reservation Fee',
            Billing::TYPE_FINAL_BILLING => 'Final bill',
            default => AdditionalChargeController::split($billing->description)[0] ?? 'Additional charge',
        };
    }

    /** The payment's bill, after checking it belongs to this project and still waits for a decision. */
    private static function billingOf(Project $project, Payment $payment): Billing
    {
        $billing = $payment->billing;
        abort_unless($billing && (int) $billing->project_id === (int) $project->project_id, 404);

        // Decided already (e.g. two tabs, or a double click).
        if ($payment->status !== Payment::STATUS_SUBMITTED) {
            throw ValidationException::withMessages(['remarks' => 'This payment has already been '.$payment->status.'.']);
        }

        $project->loadMissing('status');
        if ($project->status->status_name === ProjectStatus::CANCELLED) {
            throw ValidationException::withMessages(['remarks' => 'This project was cancelled.']);
        }

        return $billing;
    }

    /** True when there is a receipt file with an image or PDF extension. */
    public static function receiptIsValid(Payment $payment): bool
    {
        $name = $payment->receipt_file_name ?: $payment->receipt_file_path;

        return $payment->receipt_file_path !== null
            && in_array(strtolower(pathinfo((string) $name, PATHINFO_EXTENSION)), self::RECEIPT_EXTENSIONS, true);
    }

    private static function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
