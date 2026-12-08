<?php

namespace App\Models;

use App\Models\Concerns\HasYearlyCode;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $payment_id
 * @property string|null $payment_code e.g. "PAY-S-26-0001" (type of the project, year submitted + number, restarting every year); set right after it is created
 * @property int $billing_id
 * @property string $amount_paid decimal
 * @property string $payment_reference e.g. the QR Ph reference number from the customer's app
 * @property \Carbon\CarbonInterface $payment_date
 * @property string|null $receipt_file_name
 * @property string|null $receipt_file_path
 * @property \Carbon\CarbonInterface $submitted_at
 * @property string $payment_method qr_ph | cash | cheque
 * @property string $status submitted | verified | rejected
 * @property int|null $recorded_by
 * @property \Carbon\CarbonInterface|null $verified_at
 * @property string|null $remarks the reason when rejected
 */
class Payment extends Model
{
    use HasYearlyCode;

    public const CODE_PREFIX = 'PAY';

    public const CODE_COLUMN = 'payment_code';

    /** Paid by scanning the business's QR Ph code with any bank or e-wallet app. */
    public const METHOD_QR_PH = 'qr_ph';

    public const METHOD_CASH = 'cash';

    public const METHOD_CHEQUE = 'cheque';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_REJECTED = 'rejected';

    protected $primaryKey = 'payment_id';

    public $timestamps = false;

    protected $fillable = [
        'billing_id',
        'amount_paid',
        'payment_reference',
        'payment_date',
        'receipt_file_name',
        'receipt_file_path',
        'submitted_at',
        'payment_method',
        'status',
        'recorded_by',
        'verified_at',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'amount_paid' => 'decimal:2',
            'payment_date' => 'datetime',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    /** The code's type letter comes from the project's service request: S (standard) or C (custom). */
    protected function codeType(): ?string
    {
        return ServiceRequest::query()
            ->join('projects', 'projects.service_request_id', '=', 'service_requests.service_request_id')
            ->join('billings', 'billings.project_id', '=', 'projects.project_id')
            ->where('billings.billing_id', $this->billing_id)
            ->value('service_requests.request_type');
    }

    /** Payments have no created_at: the year is the year the payment was submitted. */
    protected function yearlyCodeDate(): CarbonInterface
    {
        $submitted = $this->getAttribute('submitted_at');

        return $submitted instanceof CarbonInterface ? $submitted : Carbon::now();
    }

    /** @return BelongsTo<Billing, $this> */
    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class, 'billing_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
