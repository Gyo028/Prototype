<?php

namespace App\Models;

use App\Models\Concerns\HasYearlyCode;
use App\Support\EventTimes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $service_request_id
 * @property string|null $request_code e.g. "REQ-S-26-0001" (type, year created + number, restarting every year); set right after it is created
 * @property int $customer_id
 * @property string $request_type standard | custom
 * @property int|null $event_type_id
 * @property string|null $project_title
 * @property string $request_date
 * @property string $start_date
 * @property string $end_date
 * @property string|null $event_start_time HH:MM:SS
 * @property string|null $event_end_time HH:MM:SS
 * @property string $venue
 * @property string|null $venue_place_id Google place id, when the venue was picked from the suggestions
 * @property string|null $venue_latitude
 * @property string|null $venue_longitude
 * @property int|null $guest_count
 * @property string $budget_min decimal, e.g. "50000.00"
 * @property string|null $budget_max null means "no upper limit"
 * @property string|null $project_description
 * @property string $request_status pending | approved | rejected
 * @property string|null $pm_remarks
 */
class ServiceRequest extends Model
{
    use HasYearlyCode;

    public const CODE_PREFIX = 'REQ';

    public const CODE_COLUMN = 'request_code';

    public const TYPE_STANDARD = 'standard';

    public const TYPE_CUSTOM = 'custom';

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const BUDGET_RANGES = [
        'Below ₱50,000' => [0, 50000],
        '₱50,000 – ₱100,000' => [50000, 100000],
        '₱100,000 – ₱250,000' => [100000, 250000],
        '₱250,000 – ₱500,000' => [250000, 500000],
        'Above ₱500,000' => [500000, null],
    ];

    protected $primaryKey = 'service_request_id';

    protected $fillable = [
        'customer_id',
        'request_type',
        'event_type_id',
        'project_title',
        'request_date',
        'start_date',
        'end_date',
        'event_start_time',
        'event_end_time',
        'venue',
        'venue_place_id',
        'venue_latitude',
        'venue_longitude',
        'guest_count',
        'budget_min',
        'budget_max',
        'project_description',
        'request_status',
        'pm_remarks',
        'reviewed_at',
    ];

    /** A venue changed by hand no longer matches the place picked from the suggestions. */
    protected static function booted(): void
    {
        static::saving(function (ServiceRequest $r) {
            if ($r->exists && $r->isDirty('venue') && ! $r->isDirty('venue_place_id')) {
                $r->venue_place_id = null;
                $r->venue_latitude = null;
                $r->venue_longitude = null;
            }
        });
    }

    /**
     * A Google Maps link for the venue: the picked place (coordinates and place id)
     * when the customer chose it from the suggestions, otherwise a search for the
     * venue as typed. Null when there is no venue.
     */
    public function venueMapUrl(): ?string
    {
        $venue = trim((string) $this->venue);
        if ($venue === '') {
            return null;
        }

        $query = $this->venue_latitude !== null && $this->venue_longitude !== null
            ? ['query' => $this->venue_latitude.','.$this->venue_longitude, 'query_place_id' => $this->venue_place_id]
            : ['query' => $venue];

        return 'https://www.google.com/maps/search/?'.http_build_query(['api' => 1] + array_filter($query), '', '&', PHP_QUERY_RFC3986);
    }

    protected function casts(): array
    {
        return [
            'request_date' => 'date:Y-m-d',
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'budget_min' => 'decimal:2',
            'budget_max' => 'decimal:2',
            'venue_latitude' => 'decimal:7',
            'venue_longitude' => 'decimal:7',
            'reviewed_at' => 'datetime',
        ];
    }

        /**
     * The budget labels a request type offers. Custom projects start at
     * ₱50,000, so they skip the first range.
     *
     * @return list<string>
     */
    public static function budgetChoices(string $type): array
    {
        $labels = array_keys(self::BUDGET_RANGES);

        return $type === self::TYPE_CUSTOM ? array_slice($labels, 1) : $labels;
    }

    /** The reservation fee is this share of the request's initial quotation or budget. */
    public const RESERVATION_FEE_RATE = 0.10;

    /** The "Exact amount" budget choice: the customer typed one amount instead of picking a range. */
    public const BUDGET_EXACT = 'exact';

    /** The lowest exact budget, per request type: the Event Styling fee, and custom projects' lowest range. */
    public const MIN_EXACT_BUDGET = [self::TYPE_STANDARD => 10000, self::TYPE_CUSTOM => 50000];

    /** An exact budget is saved as one amount in both columns (a range never has min = max). */
    public function hasExactBudget(): bool
    {
        return $this->budget_max !== null && (float) $this->budget_min === (float) $this->budget_max;
    }

    /**
     * 10% of:
     *  - Standard Event Styling: the initial quotation (the Event Styling fee,
     *    services and priced assets saved with the preliminary layout);
     *  - Custom Projects (and standard requests saved before layouts): the
     *    exact budget, or the budget range's maximum, or its minimum for
     *    "Above ₱500,000" (no maximum).
     */
    public function reservationFee(): float
    {
        $layout = $this->isCustom() ? null : $this->preliminaryLayout;
        $base = $layout !== null ? $layout->total_initial_cost : ($this->budget_max ?? $this->budget_min);

        return round((float) $base * (float) config('payments.reservation_fee.rate', self::RESERVATION_FEE_RATE), 2);
    }

    /** What the reservation fee is 10% of, for the customer's screens: "your initial quotation" or "your budget". */
    public function reservationFeeBasis(): string
    {
        return ! $this->isCustom() && $this->preliminaryLayout !== null ? 'your initial quotation' : 'your budget';
    }

    public function isCustom(): bool
    {
        return $this->request_type === self::TYPE_CUSTOM;
    }

    /**
     * The event's calendar entry: from the start of the first day to the end of the last
     * for a custom project; the event date with its times for a standard event, ending on
     * the next day when it runs past midnight (6:00 PM – 2:00 AM).
     *
     * @return array{start_datetime: string, end_datetime: string}
     */
    public function eventSpan(): array
    {
        $start = $this->start_date->toDateString();

        if ($this->isCustom()) {
            return ['start_datetime' => $start.' 00:00:00', 'end_datetime' => ($this->end_date ?? $this->start_date)->toDateString().' 23:59:59'];
        }

        $from = substr((string) $this->event_start_time, 0, 5);
        $to = substr((string) $this->event_end_time, 0, 5);

        return [
            'start_datetime' => $start.' '.$from.':00',
            'end_datetime' => EventTimes::endDate($start, $from, $to).' '.$to.':00',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /** @return BelongsTo<EventType, $this> */
    public function eventType(): BelongsTo
    {
        return $this->belongsTo(EventType::class, 'event_type_id');
    }

    /** @return HasMany<ServiceRequestFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(ServiceRequestFile::class, 'service_request_id');
    }

    /** @return HasMany<ServiceRequestService, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(ServiceRequestService::class, 'service_request_id');
    }

    /** The preliminary 2D layout (standard requests). @return HasOne<PreliminaryLayout, $this> */
    public function preliminaryLayout(): HasOne
    {
        return $this->hasOne(PreliminaryLayout::class, 'service_request_id');
    }

    /** The project created when this request was approved. @return HasOne<Project, $this> */
    /** The code's type letter: S (standard) or C (custom). */
    protected function codeType(): ?string
    {
        return $this->request_type;
    }

    public function project(): HasOne
    {
        return $this->hasOne(Project::class, 'service_request_id');
    }
}