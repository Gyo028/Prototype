<?php

namespace App\Services;

use App\Models\DesignProposal;
use App\Models\Project;
use App\Models\ProjectStatus;
use Illuminate\Support\Carbon;

/**
 * The design proposal deadline (projects.design_deadline): the day the Design Specialist
 * is due to submit the next version.
 *
 *  - The Project Manager sets it when assigning the designer: at least 3 days from today.
 *  - When the Project Manager returns a version, they set the next one: at least 2 days.
 *  - When the Owner or the customer returns a version, it is set automatically: 3 working
 *    days. If that leaves fewer than 10 days before the event, 2 working days ("tight
 *    schedule"); if even that reaches the event, it is left empty for the Project Manager.
 *  - Never on a Sunday, a general holiday, the event date or after it.
 *
 * Working days are Monday to Saturday, except holidays. Dates are in Manila time.
 */
class DesignDeadlines
{
    public const FIRST_MIN_DAYS = 3;

    public const REVISION_MIN_DAYS = 2;

    public const AUTO_WORKING_DAYS = 3;

    public const TIGHT_WORKING_DAYS = 2;

    /** Fewer days than this between the deadline and the event: "Tight schedule". */
    public const TIGHT_DAYS = 10;

    public static function today(): Carbon
    {
        return Carbon::now(AppointmentScheduler::TIMEZONE)->startOfDay();
    }

    public static function isOpen(Carbon $day): bool
    {
        return ! $day->isSunday() && ! Holidays::isHoliday($day);
    }

    /** The first day the deadline can be on. */
    public static function earliest(bool $revision): Carbon
    {
        $day = self::today()->addDays($revision ? self::REVISION_MIN_DAYS : self::FIRST_MIN_DAYS);
        while (! self::isOpen($day)) {
            $day->addDay();
        }

        return $day;
    }

    /** The event's first day. */
    public static function eventStart(Project $project): Carbon
    {
        $project->loadMissing('serviceRequest');

        return Carbon::parse($project->serviceRequest->start_date->toDateString(), AppointmentScheduler::TIMEZONE)->startOfDay();
    }

    /** Why the date can't be the deadline, or null when it can. */
    public static function problem(Project $project, string $date, bool $revision): ?string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return 'Pick the deadline.';
        }

        $day = Carbon::parse($date, AppointmentScheduler::TIMEZONE)->startOfDay();

        if ($day->isSunday()) {
            return 'The deadline cannot be on a Sunday.';
        }

        if ($holiday = Holidays::name($day)) {
            return "The deadline cannot be on {$holiday}.";
        }

        $min = $revision ? self::REVISION_MIN_DAYS : self::FIRST_MIN_DAYS;
        if ($day->lt(self::today()->addDays($min))) {
            return "Give the Design Specialist at least {$min} days.";
        }

        if ($day->gte(self::eventStart($project))) {
            return 'The deadline must be before the event date.';
        }

        return null;
    }

    /** The day a number of working days from today. */
    public static function workingDaysFromToday(int $days): Carbon
    {
        $day = self::today();
        while ($days > 0) {
            $day->addDay();
            if (self::isOpen($day)) {
                $days--;
            }
        }

        return $day;
    }

    /**
     * The automatic deadline after a version is returned, or null when there is no
     * time left before the event (the Project Manager then sets it).
     */
    public static function automatic(Project $project): ?Carbon
    {
        $event = self::eventStart($project);
        $date = self::workingDaysFromToday(self::AUTO_WORKING_DAYS);

        if ($date->diffInDays($event, false) < self::TIGHT_DAYS) {
            $date = self::workingDaysFromToday(self::TIGHT_WORKING_DAYS);
        }

        return $date->lt($event) ? $date : null;
    }

    /** Sets the automatic deadline after the Owner or the customer returned a version. */
    public static function applyAutomatic(Project $project): ?Carbon
    {
        $date = self::automatic($project);
        $project->update(['design_deadline' => $date?->toDateString()]);

        return $date;
    }

    /**
     * True while the Design Specialist owes the next version: assigned, and either no
     * version is submitted yet or the newest one was returned. Uses the loaded proposals.
     */
    public static function designerWorking(Project $project): bool
    {
        $project->loadMissing('status');

        if ($project->design_specialist_id === null || $project->status?->status_name !== ProjectStatus::DESIGNING) {
            return false;
        }

        $proposals = $project->relationLoaded('designProposals') ? $project->designProposals : $project->designProposals()->get();
        $latest = $proposals->where('status', DesignProposal::STATUS_SUBMITTED)->sortBy('version_number')->last();

        return $latest === null || collect([$latest->pm_review_decision, $latest->owner_review_decision, $latest->customer_decision])
            ->contains(DesignProposal::REVISION_REQUESTED);
    }

    /**
     * Where the deadline stands while the designer is working, for the pages and the
     * Projects table, or null when nobody owes a version.
     *
     * @return array{date: string|null, daysLeft: int|null, overdue: bool, tight: bool, missing: bool}|null
     */
    public static function state(Project $project): ?array
    {
        if (! self::designerWorking($project)) {
            return null;
        }

        $deadline = $project->design_deadline;
        if ($deadline === null) {
            return ['date' => null, 'daysLeft' => null, 'overdue' => false, 'tight' => false, 'missing' => true];
        }

        $day = Carbon::parse($deadline->toDateString(), AppointmentScheduler::TIMEZONE)->startOfDay();
        $left = (int) self::today()->diffInDays($day, false);

        return [
            'date' => $day->toDateString(),
            'daysLeft' => $left,
            'overdue' => $left < 0,
            'tight' => $day->diffInDays(self::eventStart($project), false) < self::TIGHT_DAYS,
            'missing' => false,
        ];
    }

    /**
     * What the calendar needs for one designer: their other proposal deadlines by day,
     * and the closed days in the window.
     *
     * @return array{busy: array<string, list<string>>, holidays: array<string, string>, earliest: string, revisionEarliest: string, latest: string}
     */
    public static function calendar(Project $project, ?int $designerId): array
    {
        $earliest = self::earliest(false);
        $latest = self::eventStart($project)->subDay();

        $busy = [];
        if ($designerId !== null) {
            Project::query()
                ->where('design_specialist_id', $designerId)
                ->where('project_id', '!=', $project->project_id)
                ->where('current_status_id', ProjectStatus::idFor(ProjectStatus::DESIGNING))
                ->whereNotNull('design_deadline')
                ->whereDate('design_deadline', '>=', self::today()->toDateString())
                ->orderBy('design_deadline')
                ->get(['project_id', 'project_code', 'design_deadline'])
                ->each(function (Project $p) use (&$busy) {
                    $busy[$p->design_deadline->toDateString()][] = (string) $p->project_code;
                });
        }

        return [
            'busy' => $busy,
            'holidays' => Holidays::between(self::today(), $latest->max(self::today())),
            'earliest' => $earliest->toDateString(),
            'revisionEarliest' => self::earliest(true)->toDateString(),
            'latest' => $latest->toDateString(),
        ];
    }
}
