<?php

namespace App\Services;

use App\Mail\CustomerNoticeMail;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The ocular visit booking window (OcularVisitScheduler), kept every night
 * (routes/console.php):
 *  - remind():         2 days before the window ends, a reminder to book;
 *  - cancelUnbooked(): once the window is over with nothing booked, the project is cancelled.
 * cancelNoShow() cancels a project right away when the customer did not attend
 * (ProjectManager\SiteAssessmentController).
 *
 * In both cases the reservation fee is kept, as the agreement says, and the customer is
 * asked to send a new request if they still want us.
 */
class OcularVisitDeadlines
{
    /** The reminder goes out this many days before the last day to book. */
    public const REMIND_DAYS_BEFORE = 2;

    public const UNBOOKED_REMARK = 'No ocular visit was booked within 2 weeks of the reservation fee.';

    public const NO_SHOW_REMARK = 'The customer did not attend the ocular visit.';

    private const FEE_KEPT = 'As stated in our agreement, the reservation fee is not refundable.';

    public function __construct(private OcularVisitScheduler $scheduler) {}

    /** Emails every customer whose booking window ends in 2 days. Returns how many were sent. */
    public function remind(): int
    {
        $remindOn = $this->scheduler->today()->addDays(self::REMIND_DAYS_BEFORE)->toDateString();
        $sent = 0;

        foreach ($this->waiting() as $project) {
            $bookBy = $this->scheduler->latestDate($project);

            if ($this->scheduler->bookBy($project)->toDateString() !== $remindOn || $bookBy->lt($this->scheduler->earliestDate($project))) {
                continue;
            }

            $sent += (int) ProjectNotices::send($this->email($project), new CustomerNoticeMail(
                subjectLine: 'Book your ocular visit by '.$bookBy->format('D, M j').' · '.$project->serviceRequest->request_code,
                tone: CustomerNoticeMail::TONE_WARNING,
                badge: 'Reminder',
                heading: 'Book your ocular visit by '.$bookBy->format('D, M j'),
                firstName: $this->firstName($project),
                intro: 'your reservation fee is paid, and the next step is a visit by our team to your venue. Please book it by '
                    .$bookBy->format('l, F j').', or this project will be cancelled. '.self::FEE_KEPT,
                rows: $this->rows($project),
                buttonText: 'Book my ocular visit',
                buttonUrl: route('customer.projects.show', $project),
                why: 'You got this because your reservation fee was paid.',
            ));
        }

        return $sent;
    }

    /** Cancels the projects whose booking window is over with nothing booked. Returns how many. */
    public function cancelUnbooked(): int
    {
        $cancelled = 0;

        foreach ($this->waiting() as $project) {
            if (! $this->scheduler->windowEnded($project)) {
                continue;
            }

            $this->cancel($project, self::UNBOOKED_REMARK);
            $cancelled++;

            ProjectNotices::send($this->email($project), $this->cancelledMail(
                $project,
                'no ocular visit was booked within 2 weeks of your reservation fee ('.$this->scheduler->bookBy($project)->format('F j').'), so we have cancelled this project.',
            ));
        }

        return $cancelled;
    }

    /** The customer did not attend: the project is cancelled and the customer is emailed. */
    public function cancelNoShow(Project $project): void
    {
        $project->loadMissing('serviceRequest.customer.user', 'serviceRequest.eventType');
        $this->cancel($project, self::NO_SHOW_REMARK);

        ProjectNotices::send($this->email($project), $this->cancelledMail(
            $project,
            'you were not at the venue for your ocular visit, so we have cancelled this project.',
        ));
    }

    /**
     * Projects that need an ocular visit, with the fee paid, and no visit booked or held.
     *
     * @return Collection<int, Project>
     */
    private function waiting(): Collection
    {
        return Project::query()
            ->with(['serviceRequest.customer.user', 'serviceRequest.eventType', 'reservationFee'])
            ->whereIn('current_status_id', [ProjectStatus::idFor(ProjectStatus::BOOKED), ProjectStatus::idFor(ProjectStatus::SITE_ASSESSMENT)])
            ->where('ocular_visit_required', true)
            ->whereDoesntHave('schedules', fn ($q) => $q
                ->where('schedule_type', ProjectSchedule::TYPE_OCULAR_VISIT)
                ->whereIn('schedule_status', [...ProjectSchedule::ACTIVE_STATUSES, ProjectSchedule::STATUS_COMPLETED]))
            ->get();
    }

    private function cancel(Project $project, string $remark): void
    {
        DB::transaction(function () use ($project, $remark) {
            $project->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::CANCELLED)]);
            $project->schedules()
                ->where('schedule_type', ProjectSchedule::TYPE_EVENT)
                ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
                ->update(['schedule_status' => ProjectSchedule::STATUS_CANCELLED, 'remarks' => $remark]);
        });

        app(StaffNotifier::class)->projectClosed($project, false, $remark);
    }

    private function cancelledMail(Project $project, string $why): CustomerNoticeMail
    {
        return new CustomerNoticeMail(
            subjectLine: 'Your project was cancelled · '.$project->serviceRequest->request_code,
            tone: CustomerNoticeMail::TONE_DANGER,
            badge: 'Project cancelled',
            heading: 'Your project was cancelled',
            firstName: $this->firstName($project),
            intro: $why.' '.self::FEE_KEPT.' If you would still like us to style your event, please send a new request.',
            rows: $this->rows($project),
            buttonText: 'Send a new request',
            buttonUrl: route('customer.new-request'),
            why: 'You got this because you sent a service request.',
        );
    }

    /** @return list<array{0: string, 1: string}> */
    private function rows(Project $project): array
    {
        $r = $project->serviceRequest;

        return array_values(array_filter([
            $project->project_code ? ['Project', (string) $project->project_code] : null,
            ['Request', (string) $r->request_code],
            $r->isCustom() ? ['Project title', (string) $r->project_title] : ['Event', $r->eventType?->event_type_name ?? 'Event'],
            ['Date', $r->start_date->format('D, M j, Y')],
            ['Venue', (string) $r->venue],
        ]));
    }

    private function firstName(Project $project): string
    {
        $first = trim((string) $project->serviceRequest->customer?->first_name);

        return $first !== '' ? $first : 'there';
    }

    private function email(Project $project): ?string
    {
        return $project->serviceRequest->customer?->user?->email;
    }
}
