<?php

namespace App\Services;

use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Mail\NoticeMail;
use App\Mail\WorkOrderMail;
use App\Models\AppointmentOutcomeFile;
use App\Models\DesignProposal;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectSchedule;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Throwable;

/**
 * Work orders for the Fabrication and Installation Heads ("Manage Project Execution",
 * steps 2 and 4): saving a stage's schedule emails its Head the work order.
 *
 * The email carries two attachments, the generated work order PDF (project, event,
 * dates, and the approved items with quantities, no prices) and the Project
 * Manager's instructions file (PDF or DOCX), plus a link to the project files: the
 * approved design and, for installation, the site assessment report and venue photos.
 * Heads have no accounts, so the link is signed and works without signing in until a
 * week after the event. The Project Manager then gets a work summary confirmation.
 */
class WorkOrders
{
    public const INSTRUCTION_TYPES = ['pdf', 'docx'];

    public const INSTRUCTIONS_MAX_MB = 10;

    /** How long after the event the project files link keeps working. */
    public const LINK_DAYS_AFTER_EVENT = 7;

    public const PHASES = [
        ProjectSchedule::TYPE_FABRICATION => ['title' => 'Fabrication', 'head' => 'Fabrication Head', 'letter' => 'F'],
        ProjectSchedule::TYPE_INSTALLATION => ['title' => 'Installation', 'head' => 'Installation Head', 'letter' => 'I'],
    ];

    /** "WO-S-26-0007-F": the project number with F (fabrication) or I (installation). */
    public static function code(Project $project, string $type): string
    {
        return 'WO-'.preg_replace('/^PRJ-/', '', (string) $project->project_code).'-'.self::PHASES[$type]['letter'];
    }

    /** Validation rules for an instructions upload. */
    public static function instructionsRule(bool $required): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'extensions:'.implode(',', self::INSTRUCTION_TYPES), 'max:'.(self::INSTRUCTIONS_MAX_MB * 1024)];
    }

    /** Stores the instructions file on the schedule. */
    public function storeInstructions(ProjectSchedule $schedule, UploadedFile $file): void
    {
        $name = mb_substr($file->getClientOriginalName(), 0, 255);
        $path = $file->store($this->folder($schedule));

        $schedule->update(['instructions_file_name' => $name, 'instructions_file_path' => $path]);
    }

    /** A rescheduled stage keeps the earlier instructions file. */
    public function keepInstructions(ProjectSchedule $from, ProjectSchedule $to): void
    {
        $to->update(['instructions_file_name' => $from->instructions_file_name, 'instructions_file_path' => $from->instructions_file_path]);
    }

    /**
     * Makes the work order PDF and emails it, with the instructions file and the project
     * files link, to the stage's Head, then sends the Project Manager the work summary.
     * Throws a RuntimeException with a message for the Project Manager when it can't.
     */
    public function send(ProjectSchedule $schedule): void
    {
        $schedule->loadMissing(['assignedEmployee', 'project.serviceRequest.customer', 'project.serviceRequest.eventType', 'project.projectManager.user']);
        $project = $schedule->project;
        $type = $schedule->schedule_type;
        $head = $schedule->assignedEmployee;

        if ($head === null) {
            throw new RuntimeException('No '.self::PHASES[$type]['head'].' is assigned.');
        }
        if (! filter_var($head->email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException("{$head->full_name} has no email address in the employee records.");
        }
        if (! $schedule->instructions_file_path || ! Storage::exists($schedule->instructions_file_path)) {
            throw new RuntimeException('Upload the instructions for the Head first.');
        }

        $now = Carbon::now(ConsultationScheduler::TIMEZONE);
        $order = $this->details($schedule, $head, $now);

        $pdfPath = $this->folder($schedule).'/'.$order['code'].'.pdf';
        Storage::put($pdfPath, $this->renderPdf($order));
        $schedule->update(['work_order_pdf_path' => $pdfPath]);

        try {
            Mail::to($head->email)->send(new WorkOrderMail($order + ['filesUrl' => $this->filesUrl($schedule)], [
                ['path' => $pdfPath, 'name' => $order['code'].'.pdf'],
                ['path' => $schedule->instructions_file_path, 'name' => (string) $schedule->instructions_file_name],
            ]));
        } catch (Throwable $e) {
            report($e);

            throw new RuntimeException("The work order could not be emailed to {$head->full_name}. Check the mail settings, then resend it.");
        }

        $schedule->update(['work_order_sent_at' => $now]);
        $this->sendWorkSummary($schedule, $order, (string) $head->email);
    }

    /** The signed link to the project files page, valid until a week after the event. */
    public function filesUrl(ProjectSchedule $schedule): string
    {
        return URL::temporarySignedRoute('work-orders.files', $this->linkExpiry($schedule->project), ['schedule' => $schedule->schedule_id]);
    }

    /** A signed link to one file on that page (to view, or to download), with the same expiry. */
    public function fileUrl(ProjectSchedule $schedule, string $kind, ?int $id = null, bool $download = false): string
    {
        return URL::temporarySignedRoute('work-orders.file', $this->linkExpiry($schedule->project), array_filter([
            'schedule' => $schedule->schedule_id,
            'kind' => $kind,
            'id' => $id,
            'download' => $download ? 1 : null,
        ], fn ($v) => $v !== null));
    }

    public function linkExpiry(Project $project): Carbon
    {
        $request = $project->serviceRequest;
        $last = $request->end_date ?? $request->start_date;

        return Carbon::parse($last->toDateString(), ConsultationScheduler::TIMEZONE)->addDays(self::LINK_DAYS_AFTER_EVENT)->endOfDay();
    }

    /** The approved design version (the customer approved it), or null. */
    public function approvedDesign(Project $project): ?DesignProposal
    {
        return $project->designProposals()
            ->where('customer_decision', DesignProposal::APPROVED)
            ->with(['files' => fn ($q) => $q->where('is_current', true), 'items'])
            ->orderByDesc('version_number')
            ->first();
    }

    /**
     * The site assessment report and venue photos (installation only).
     *
     * @return Collection<int, AppointmentOutcomeFile>
     */
    public function siteFiles(ProjectSchedule $schedule): Collection
    {
        if ($schedule->schedule_type !== ProjectSchedule::TYPE_INSTALLATION) {
            return collect();
        }

        $visit = $schedule->project->schedules()
            ->where('schedule_type', ProjectSchedule::TYPE_OCULAR_VISIT)
            ->where('schedule_status', ProjectSchedule::STATUS_COMPLETED)
            ->with('outcome.files')
            ->latest('schedule_id')
            ->first();

        return ($visit?->outcome?->files ?? collect())
            ->whereIn('file_type', [AppointmentOutcomeFile::TYPE_REPORT, AppointmentOutcomeFile::TYPE_PHOTO])
            ->sortBy(fn (AppointmentOutcomeFile $f) => [$f->file_type === AppointmentOutcomeFile::TYPE_REPORT ? 0 : 1, $f->outcome_file_id])
            ->values();
    }

    /** @return array<string, mixed> what the PDF and the email show */
    private function details(ProjectSchedule $schedule, Employee $head, Carbon $now): array
    {
        $project = $schedule->project;
        $request = $project->serviceRequest;
        $type = $schedule->schedule_type;
        $design = $this->approvedDesign($project);
        $time = fn (?string $t) => $t ? Carbon::createFromFormat('H:i', substr($t, 0, 5))->format('g:i A') : null;
        $eventDays = $request->end_date && ! $request->end_date->isSameDay($request->start_date)
            ? $request->start_date->format('M j').' – '.$request->end_date->format('M j, Y')
            : $request->start_date->format('M j, Y');

        return [
            'code' => self::code($project, $type),
            // A delivery-only custom project calls the installation stage Delivery.
            'phase' => $type === ProjectSchedule::TYPE_INSTALLATION && $project->isDeliveryOnly() ? 'Delivery' : self::PHASES[$type]['title'],
            'project' => (string) $project->project_code,
            'title' => CustomerProjectController::titleOf($request),
            'event' => trim(($request->isCustom() ? 'Custom project' : ($request->eventType?->event_type_name ?? 'Event')).' · '.$eventDays
                .($request->event_start_time ? ' · '.$time($request->event_start_time).' – '.$time($request->event_end_time) : '')),
            'customer' => $request->customer?->full_name ?? 'Customer',
            'venue' => (string) $request->venue,
            // Fabrication: a due date (the Head plans the work). Installation: the set-up day,
            // and the egress (pull-out) on the event's last day.
            'datesLabel' => match (true) {
                $type === ProjectSchedule::TYPE_FABRICATION => 'Due by',
                $project->isDeliveryOnly() => 'Delivery day',
                default => $schedule->start_datetime->isSameDay($schedule->end_datetime) ? 'Set-up day' : 'Set-up days',
            },
            // No egress when the client keeps the decor (set up only) or it is only delivered.
            'egress' => $type === ProjectSchedule::TYPE_INSTALLATION && $project->hasEgress()
                ? ($request->end_date ?? $request->start_date)->format('D, M j, Y').($request->isCustom() ? ', the last day of the run' : ', after the event ends')
                : null,
            'dates' => $type === ProjectSchedule::TYPE_FABRICATION || $schedule->start_datetime->isSameDay($schedule->end_datetime)
                ? $schedule->end_datetime->format('D, M j, Y')
                : $schedule->start_datetime->format('D, M j').' – '.$schedule->end_datetime->format('D, M j, Y'),
            // What to build and set up: the design and decor lines (not the logistics costs).
            'items' => $design ? $design->items->where('section', '!=', 'logistics')->sortBy('sort_order')->values()->map(fn ($i) => [
                'name' => $i->item_name,
                'description' => $i->description,
                'quantity' => (int) $i->quantity,
                'unit' => $i->unit,
            ])->all() : [],
            'instructionsFile' => (string) $schedule->instructions_file_name,
            'head' => $head->full_name,
            'headFirst' => $head->first_name,
            'manager' => $project->projectManager?->full_name ?? 'Project Manager',
            'managerContact' => (string) ($project->projectManager?->contact_number ?? ''),
            'sentAt' => $now->format('M j, Y g:i A'),
            'linkUntil' => $this->linkExpiry($project)->format('M j, Y'),
        ];
    }

    private function renderPdf(array $order): string
    {
        $view = ['o' => $order, 'business' => config('contract.business'), 'logo' => $this->imageDataUri(config('contract.logo'))];

        if (config('contract.fake_pdf')) {
            // Tests: render the template (so its errors still show) but skip dompdf, which is slow.
            $html = view('pdf.work-order', $view)->render();

            return "%PDF-1.4\n% test placeholder\n".'% '.md5($html)."\n%%EOF\n";
        }

        return Pdf::loadView('pdf.work-order', $view)->setPaper('a4')->output();
    }

    /** The work summary confirmation for the Project Manager. */
    private function sendWorkSummary(ProjectSchedule $schedule, array $order, string $headEmail): void
    {
        $manager = $schedule->project->projectManager;

        ProjectNotices::send($manager?->email ?: $manager?->user?->email, new NoticeMail(
            subjectLine: "Work summary: {$order['code']} sent · {$order['project']}",
            heading: 'Work order sent',
            greeting: 'Hi '.($manager?->first_name ?? 'there').',',
            lines: ['This confirms the work order below was emailed to the assigned Head, with the work order PDF, your instructions file and the link to the project files.'],
            details: [
                'Work order' => $order['code'],
                'Project' => $order['project'],
                'Stage' => $order['phase'],
                'Sent to' => "{$order['head']} ({$headEmail})",
                $order['datesLabel'] => $order['dates'],
            ] + ($order['egress'] ? ['Egress (pull-out)' => $order['egress']] : []) + [
                'Instructions file' => $order['instructionsFile'],
                'Sent on' => $order['sentAt'],
            ],
        ));
    }

    private function folder(ProjectSchedule $schedule): string
    {
        $project = $schedule->project;

        return sprintf(
            'customers/%d/projects/%d/%s/work-order',
            $project->serviceRequest()->value('customer_id'),
            $project->project_id,
            $schedule->schedule_type,
        );
    }

    /** A JPG or PNG file as a data URI for the PDF, or null if it is missing. */
    private function imageDataUri(?string $file): ?string
    {
        if (! $file || ! is_file($file)) {
            return null;
        }

        $mime = strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'png' ? 'image/png' : 'image/jpeg';

        return "data:{$mime};base64,".base64_encode((string) file_get_contents($file));
    }
}
