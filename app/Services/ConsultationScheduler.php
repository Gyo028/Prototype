<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The consultation booking rules (Plan Project step 1).
 * 1-hour slots, 9:00 AM to 4:00 PM starts. The shared rules are in AppointmentScheduler.
 *
 *  - The booking week: from the day after the request was approved to 7 days after it
 *    (and before the event). Bookings and reschedules must fall in that week.
 *  - A slot is taken only by the same Project Manager's consultations and ocular
 *    visits, so two Project Managers can meet customers at the same hour.
 *  - One active consultation per project. The customer can reschedule or cancel,
 *    with a reason, until the day before the appointment.
 *  - Not booked by the end of the week: the project is cancelled
 *    (ConsultationDeadlines, every night), with a reminder 2 days before.
 */
class ConsultationScheduler extends AppointmentScheduler
{
    public const TYPE = ProjectSchedule::TYPE_CONSULTATION;

    public const NOUN = 'consultation';

    public const SLOT_MINUTES = 60;

    /** The booking week: this many days after the approval. */
    public const BOOKING_DAYS = 7;

    /** The day the request was approved (Manila). Older rows without one use the project's creation. */
    public function approvedOn(Project $project): Carbon
    {
        $at = $project->serviceRequest?->reviewed_at ?? $project->created_at ?? now();

        return Carbon::parse($at)->setTimezone(self::TIMEZONE)->startOfDay();
    }

    /** The last day of the booking week. */
    public function bookBy(Project $project): Carbon
    {
        return $this->approvedOn($project)->addDays(self::BOOKING_DAYS);
    }

    /** From tomorrow, and not before the day after the approval. */
    public function earliestDate(?Project $project = null): Carbon
    {
        $tomorrow = $this->today()->addDay();

        return $project === null ? $tomorrow : $tomorrow->max($this->approvedOn($project)->addDay());
    }

    /** The end of the booking week, or the day before the event if that comes first. */
    public function latestDate(Project $project): Carbon
    {
        $eventStart = Carbon::parse($project->serviceRequest->start_date->toDateString(), self::TIMEZONE);

        return $eventStart->subDay()->min($this->bookBy($project));
    }

    /** True once the booking week is over (from the day after bookBy()). */
    public function weekEnded(Project $project): bool
    {
        return $this->today()->gt($this->bookBy($project));
    }

    protected function tooEarlyMessage(Project $project): string
    {
        return 'Please pick a day from tomorrow on.';
    }

    protected function tooLateMessage(Project $project): string
    {
        return 'Please book by '.$this->latestDate($project)->format('D, M j').', within a week of approval.';
    }

    /** Only this project's Project Manager's bookings take a slot. */
    protected function scopeBusy(Builder $query, Project $project): void
    {
        $query->whereHas('project', fn (Builder $q) => $q->where('project_manager_id', $project->project_manager_id));
    }

    public function bookingBlockedReason(Project $project): ?string
    {
        if ((int) $project->current_status_id !== ProjectStatus::idFor(ProjectStatus::CONSULTATION)) {
            return 'The consultation stage of this project is finished.';
        }

        if ($this->held($project) !== null || $project->customer_proceed_decision !== null) {
            return 'Your consultation has already been held.';
        }

        if ($this->current($project) !== null) {
            return 'You already have a consultation booked. Reschedule it instead.';
        }

        if ($this->weekEnded($project)) {
            return 'The booking week ended on '.$this->bookBy($project)->format('D, M j').'.';
        }

        if ($this->earliestDate($project)->gt($this->latestDate($project))) {
            return 'Your event is too close for a consultation to be booked online. Please contact us.';
        }

        return null;
    }

    public function rules(Project $project): array
    {
        return [
            'bookBy' => $this->latestDate($project)->toDateString(),
            'bookByText' => 'within a week of approval',
            // Face to face: Google place suggestions for where to meet, when a key is set.
            'placeSearch' => VenuePlaces::enabled(),
        ] + parent::rules($project);
    }
}
