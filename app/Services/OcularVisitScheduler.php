<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use Illuminate\Support\Carbon;

/**
 * The ocular visit booking rules (Plan Project step 3).
 *
 *  - Only when the consultation said a site visit is needed
 *    (projects.ocular_visit_required = true), after the reservation fee is
 *    verified (status Booked).
 *  - Always face to face, at the customer's venue; 2-hour slots from 9:00 AM to 9:00 PM
 *    (9:00, 11:00, 1:00, 3:00, 5:00 and 7:00), for measuring.
 *  - Travel time: an hour free before and after each visit, so a booked visit also takes
 *    the slots right before and after it.
 *  - Every booking waits for the Project Manager to confirm the date
 *    (ProjectManager\OcularVisitController::confirm).
 *  - The booking window: from the day after the reservation fee was verified, for 14 days,
 *    and at least 14 days before the event (time for the design, contract and fabrication).
 *    Bookings and reschedules must fall in it.
 *  - One site team: an ocular visit is blocked only by another ocular visit (any project);
 *    consultations don't block it.
 *  - Reschedule only, with a reason, until the day before. There is no
 *    cancel: the visit is needed to continue.
 *  - Not booked by the end of the window, or the customer did not attend: the project is
 *    cancelled and the reservation fee is kept (OcularVisitDeadlines).
 *
 * Booking moves the project from Booked to Site Assessment.
 */
class OcularVisitScheduler extends AppointmentScheduler
{
    public const TYPE = ProjectSchedule::TYPE_OCULAR_VISIT;

    public const NOUN = 'ocular visit';

    public const SLOT_MINUTES = 120;

    /** Visits run until 9:00 PM: 2-hour slots from 9:00 AM, 11:00 AM, 1:00, 3:00, 5:00 and 7:00 PM. */
    public const CLOSING_HOUR = 21;

    /**
     * An hour kept free before and after each visit, for the site team to travel. With 2-hour
     * slots, a booked visit also takes the slot before and the slot after it (up to 3 visits a day).
     */
    public const TRAVEL_MINUTES = 60;

    /** The booking window: this many days after the reservation fee was verified. */
    public const BOOKING_DAYS = 14;

    /** The visit must be at least this many days before the event. */
    public const DAYS_BEFORE_EVENT = 14;

    /** The Project Manager moving a visit is not held to the 14-day window, only to the event (forStaff()). */
    private bool $byStaff = false;

    /** The same rules for the Project Manager: any day up to 14 days before the event. */
    public function forStaff(): static
    {
        $copy = clone $this;
        $copy->byStaff = true;

        return $copy;
    }

    /** Statuses in which the customer may book (Site Assessment: e.g. after the PM cancelled the visit). */
    private const BOOKABLE_STATUSES = [ProjectStatus::BOOKED, ProjectStatus::SITE_ASSESSMENT];

    /** The day the reservation fee was verified (Manila). Older rows without one use the bill's last update. */
    public function feeVerifiedOn(Project $project): Carbon
    {
        $fee = $project->reservationFee;
        $at = $fee?->payments()->where('status', Payment::STATUS_VERIFIED)->max('verified_at')
            ?? $fee?->updated_at
            ?? $project->updated_at
            ?? now();

        return Carbon::parse($at)->setTimezone(self::TIMEZONE)->startOfDay();
    }

    /** The last day of the booking window. */
    public function bookBy(Project $project): Carbon
    {
        return $this->feeVerifiedOn($project)->addDays(self::BOOKING_DAYS);
    }

    /** From tomorrow, and not before the day after the fee was verified. */
    public function earliestDate(?Project $project = null): Carbon
    {
        $tomorrow = $this->today()->addDay();

        return $project === null ? $tomorrow : $tomorrow->max($this->feeVerifiedOn($project)->addDay());
    }

    /** The end of the booking window, or 14 days before the event if that comes first. */
    public function latestDate(Project $project): Carbon
    {
        $eventStart = Carbon::parse($project->serviceRequest->start_date->toDateString(), self::TIMEZONE);
        $lastBeforeEvent = $eventStart->subDays(self::DAYS_BEFORE_EVENT);

        return $this->byStaff ? $lastBeforeEvent : $lastBeforeEvent->min($this->bookBy($project));
    }

    /** True once the booking window is over (from the day after bookBy()). */
    public function windowEnded(Project $project): bool
    {
        return $this->today()->gt($this->bookBy($project));
    }

    protected function tooEarlyMessage(Project $project): string
    {
        return 'Please pick a day from tomorrow on.';
    }

    protected function tooLateMessage(Project $project): string
    {
        if ($this->byStaff) {
            return 'The ocular visit must be at least 2 weeks before the event.';
        }

        return 'Please book by '.$this->latestDate($project)->format('D, M j').': the visit is within 2 weeks of your reservation fee and at least 2 weeks before your event.';
    }

    public function rules(Project $project): array
    {
        if ($this->byStaff) {
            return parent::rules($project);
        }

        return [
            'bookBy' => $this->latestDate($project)->toDateString(),
            'bookByText' => 'within 2 weeks of your reservation fee',
        ] + parent::rules($project);
    }

    public function bookingBlockedReason(Project $project): ?string
    {
        $project->loadMissing('status');

        if ($project->ocular_visit_required !== true) {
            return 'No ocular visit is needed for this project.';
        }

        if (! in_array($project->status->status_name, self::BOOKABLE_STATUSES, true)) {
            return in_array($project->status->status_name, [ProjectStatus::CONSULTATION], true)
                ? 'You can book the ocular visit once your reservation fee is verified.'
                : 'The ocular visit stage of this project is finished.';
        }

        if ($this->held($project) !== null) {
            return 'Your ocular visit has already been held.';
        }

        if ($this->current($project) !== null) {
            return 'You already have an ocular visit booked. Reschedule it instead.';
        }

        if ($this->current($project) === null && $this->windowEnded($project)) {
            return 'The booking window ended on '.$this->bookBy($project)->format('D, M j').'.';
        }

        if ($this->earliestDate($project)->gt($this->latestDate($project))) {
            return 'Your event is too close for an ocular visit to be booked online. Please contact us.';
        }

        return null;
    }
}
