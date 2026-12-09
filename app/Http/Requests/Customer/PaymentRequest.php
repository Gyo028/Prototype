<?php

namespace App\Http\Requests\Customer;

use App\Http\Controllers\Customer\ProjectController;
use App\Models\Billing;
use App\Models\Payment;
use App\Services\ReservationFees;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A QR Ph payment for a bill.
 * The amount must match the bill (paid in full); whether the bill can be
 * paid at all is checked by ReservationFees.
 *
 * The reference number: spaces removed and letters uppercased; letters and digits,
 * with a dash only between groups (1234-5678); at least 6 digits; and not already
 * used on another payment unless that one was rejected (dashes ignored when comparing).
 */
class PaymentRequest extends FormRequest
{
    /** A reference number has at least this many digits (GCash 13, Maya 12, banks 6 or more). */
    public const REFERENCE_MIN_DIGITS = 6;

    /** True when another payment, not rejected, already has this reference (dashes and case ignored). */
    public static function referenceUsed(string $reference): bool
    {
        $plain = str_replace('-', '', strtoupper($reference));

        return Payment::query()
            ->where('status', '!=', Payment::STATUS_REJECTED)
            ->whereRaw("replace(upper(payment_reference), '-', '') = ?", [$plain])
            ->exists();
    }

    public function authorize(): bool
    {
        // Someone else's bill is "not found" before any check runs, so the reference
        // number check can't tell a stranger whether a reference was used.
        $billing = $this->route('billing');
        if ($billing instanceof Billing) {
            $billing->loadMissing('project.serviceRequest');
            ProjectController::ensureOwned($this, $billing->project);
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reference'))) {
            // Bank and e-wallet apps show reference numbers with spaces ("1234 567 890123"): one format for the PM.
            $this->merge(['reference' => strtoupper((string) preg_replace('/\s+/', '', $this->input('reference')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $today = app(ReservationFees::class)->today()->toDateString();
        $maxKb = (int) config('payments.receipt.max_mb', 5) * 1024;

        return [
            'reference' => [
                'required', 'string', 'max:30', 'regex:/^[A-Z0-9]+(-[A-Z0-9]+)*$/',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (preg_match_all('/\d/', (string) $value) < self::REFERENCE_MIN_DIGITS) {
                        $fail('The reference number looks too short. Copy it exactly from your receipt.');
                    }
                },
                function (string $attribute, mixed $value, Closure $fail) {
                    if (self::referenceUsed((string) $value)) {
                        $fail('This reference number was already used for another payment.');
                    }
                },
            ],
            'paymentDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'amount' => ['required', 'numeric', 'min:1'],
            'receipt' => ['required', 'file', 'mimes:'.implode(',', config('payments.receipt.mimes', ['pdf', 'jpg', 'jpeg', 'png'])), 'max:'.$maxKb],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $maxMb = (int) config('payments.receipt.max_mb', 5);

        return [
            'reference.required' => 'Enter the reference number from your payment receipt.',
            'reference.max' => 'The reference number can be up to 30 characters.',
            'reference.regex' => 'Use letters and numbers. A dash can only go between groups, like 1234-5678.',
            'paymentDate.required' => 'Enter the date you paid.',
            'paymentDate.before_or_equal' => 'The payment date cannot be in the future.',
            'amount.required' => 'Enter the amount you paid.',
            'receipt.required' => 'Upload your payment receipt.',
            'receipt.mimes' => 'The receipt must be a PDF, JPG or PNG file.',
            'receipt.max' => "The receipt must be {$maxMb} MB or smaller.",
            'receipt.uploaded' => "The receipt could not be uploaded. It must be {$maxMb} MB or smaller.",
        ];
    }
}
