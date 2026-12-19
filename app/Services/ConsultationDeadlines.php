<?php

namespace App\Services;

use App\Mail\CustomerNoticeMail;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The consultation booking week (ConsultationScheduler), kept every night
 * (routes/console.php):
 *  - remind():         2 days before the week ends, a reminder to book;
 *  - cancelUnbooked(): once the week is over with nothing booked, the project is cancelled
 *                      and the customer is asked to send a new request if they still want us.
 * cancelNoShow() cancels a project right away when the customer did not attend
 * (ProjectManager\ConsultationController).
 */
class ConsultationDeadlines
{
    /** The reminder goes out this many days before the last day to book. */
    public const REMIND_DAYS_BEFORE = 2;

    public const UNBOOKED_REMARK = 'No consultation was booked within a week of approval.';

    public const NO_SHOW_REMARK = 'The customer did not attend the consultation.';

    public function __construct(private ConsultationScheduler $scheduler) {}

    /** Emails every customer whose booking week ends in 2 days. Returns how many were sent. */
    public function remind(): int
    {
        $remindOn = $this->scheduler->today()->addDays(self::REMIND_DAYS_BEFORE)->toDateString();
        $sent = 0;

        foreach ($this->waiting() as $project) {
            $bookBy = $this->scheduler->bookBy($project);

            if ($bookBy->toDateString() !== $remindOn || $this->scheduler->latestDate($project)->lt($this->scheduler->earliestDate($project))) {
                continue;
            }

            $sent += (int) ProjectNotices::send($this->email($project), new CustomerNoticeMail(
                subjectLine: 'Book your consultation by '.$bookBy->format('D, M j').' · '.$project->serviceRequest->request_code,
                tone: CustomerNoticeMail::TONE_WARNING,
                badge: 'Reminder',
                heading: 'Book your consultation by '.$bookBy->format('D, M j'),
                firstName: $this->firstName($project),
                intro: 'your request was approved, and the next step is a 1-hour consultation with our team. Please book it by '
                    .$bookBy->format('l, F j').', or this project will be cancelled.',
                rows: $this->rows($project),
                buttonText: 'Book my consultation',
                buttonUrl: route('customer.projects.show', $project),
                why: 'You got this because your request was approved.',
            ));
        }

        return $sent;
    }

    /** Cancels the projects whose booking week is over with nothing booked. Returns how many. */
    public function cancelUnbooked(): int
    {
        $cancelled = 0;

        foreach ($this->waiting() as $project) {
            if (! $this->scheduler->weekEnded($project)) {
                continue;
            }

            $this->cancel($project, self::UNBOOKED_REMARK);
            $cancelled++;

            ProjectNotices::send($this->email($project), $this->cancelledMail(
                $project,
                'no consultation was booked within a week of approval ('.$this->scheduler->bookBy($project)->format('F j').'), so we have cancelled this project.',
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
            'you were not able to attend your consultation, so we have cancelled this project.',
        ));
    }

    /**
     * Projects at the consultation step with no booking, held consultation or decision.
     *
     * @return Collection<int, Project>
     */
    private function waiting(): Collection
    {
        return Project::query()
            ->with(['serviceRequest.customer.user', 'serviceRequest.eventType'])
            ->where('current_status_id', ProjectStatus::idFor(ProjectStatus::CONSULTATION))
            ->whereNull('customer_proceed_decision')
            ->whereDoesntHave('schedules', fn ($q) => $q
                ->where('schedule_type', ProjectSchedule::TYPE_CONSULTATION)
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
            intro: $why.' If you would still like us to style your event, please send a new request.',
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
