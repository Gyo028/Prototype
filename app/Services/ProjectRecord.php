<?php

namespace App\Services;

use App\Models\AppointmentOutcomeFile;
use App\Models\Billing;
use App\Models\Contract;
use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * The "Project record" on the customer's Project Details page: one row per
 * step or bill that has happened (finished, approved or in progress), each
 * with up to three key facts and the full details for its pop-up.
 *
 * View-only: every action stays on the project progress page. Steps that
 * haven't started aren't listed; a skipped ocular visit is only mentioned in
 * the note under the rows.
 *
 * Row: { key, label, icon, tone, facts: [{label, value, pill?}], details: Block[] }
 *   tone:  done | current | attention | skipped
 *   pill:  green | gold | blue | red | gray (shows the value as a pill)
 * Block: { type: rows,  title?, rows: [{label, value}] }
 *        { type: text,  title, text }
 *        { type: files, title, files: [{name, url, isImage, isLink?}] }
 *        { type: table, title, items: [{name, note?, qty, amount}], total: {label, value} }
 */
class ProjectRecord
{
    private const IMAGES = ['jpg', 'jpeg', 'png', 'webp'];

    private const METHODS = [Payment::METHOD_QR_PH => 'QR Ph', Payment::METHOD_CASH => 'Cash', Payment::METHOD_CHEQUE => 'Cheque'];

    public function __construct(
        private ProjectProgress $progress,
        private Billings $billings,
        private ExecutionSchedules $execution,
        private DesignProposals $proposals,
        private Contracts $contracts,
    ) {}

    /** @return array{rows: list<array<string, mixed>>, note: string|null} */
    public function for(Project $project): array
    {
        // What the step states read (ProjectProgress), with the reservation fee and the
        // final bill picked out of the project's bills instead of queried again; then
        // the files, items and photos the rows show.
        $this->progress->preload(new EloquentCollection([$project]));
        $project->loadMissing(['schedules.outcome.files', 'designProposals.items', 'designProposals.files']);
        // The bills shown as rows belong to this project: attach it so each bill card
        // doesn't load the project again.
        $project->billings->each(fn (Billing $bill) => $bill->setRelation('project', $project));

        $states = collect($this->progress->for($project)['steps'])->pluck('state', 'key');
        $base = "/customer/projects/{$project->project_id}";
        $rows = [];

        $rows[] = $this->consultation($project, $states['consultation']);

        // Bills come right after the step that issued them.
        $bills = $project->billings->sortBy('billing_id');
        $fee = $bills->where('billing_type', Billing::TYPE_RESERVATION_FEE)->last();
        $rows[] = $fee ? $this->bill($fee) : null;

        $rows[] = $states['ocular_visit'] === ProjectProgress::SKIPPED ? null : $this->ocularVisit($project, $base);
        $rows[] = $this->proposal($project, $base);
        $rows[] = $this->contract($project, $base);

        foreach ($bills->where('billing_type', '!=', Billing::TYPE_RESERVATION_FEE) as $bill) {
            $rows[] = $this->bill($bill);
        }

        foreach ([ProjectSchedule::TYPE_FABRICATION => 'Fabrication', ProjectSchedule::TYPE_INSTALLATION => 'Installation'] as $type => $label) {
            // A step that hasn't started isn't listed, even when it's already scheduled
            // (e.g. installation booked while fabrication is under way): the note says
            // it shows here once it starts.
            $rows[] = ($states[$type] ?? null) === ProjectProgress::LOCKED ? null : $this->work($project, $type, $label, $base);
        }

        $rows = array_values(array_filter($rows));

        return ['rows' => $rows, 'note' => $this->note($project, $states->all(), $rows)];
    }

    /** The line under the rows: what's still to come, and a skipped visit. */
    private function note(Project $project, array $states, array $rows): ?string
    {
        $parts = [];
        $shown = array_column($rows, 'key');
        $upcoming = [];

        foreach (['ocular_visit' => 'the ocular visit', 'design' => 'the proposal', 'contract' => 'the contract', 'fabrication' => 'fabrication', 'installation' => 'installation'] as $key => $name) {
            if (! in_array($key, $shown, true) && in_array($states[$key] ?? null, [ProjectProgress::LOCKED, ProjectProgress::CURRENT], true)) {
                $upcoming[] = $name;
            }
        }

        if ($upcoming !== [] && ! $project->status->is_terminal) {
            $parts[] = ucfirst($this->listOf($upcoming)).' '.(count($upcoming) === 1 ? 'shows' : 'show').' here once '.(count($upcoming) === 1 ? 'it starts' : 'they start').'.';
        }

        if (($states['ocular_visit'] ?? null) === ProjectProgress::SKIPPED) {
            $parts[] = "The ocular visit wasn't needed, so it isn't listed.";
        }

        return $parts === [] ? null : implode(' ', $parts);
    }

    /* ------------------------------------------------------------------ */

    private function consultation(Project $project, string $state): ?array
    {
        $s = $this->held($project, ProjectSchedule::TYPE_CONSULTATION) ?? $this->booked($project, ProjectSchedule::TYPE_CONSULTATION);

        if ($s === null) {
            return null;
        }

        $held = $s->schedule_status === ProjectSchedule::STATUS_COMPLETED;
        $decision = match ($project->customer_proceed_decision) {
            Project::DECISION_PROCEED => 'Proceed',
            Project::DECISION_HOLD => 'On hold',
            Project::DECISION_CANCELLED => 'Cancelled',
            default => $held ? 'Being recorded' : null,
        };
        $mode = $s->meeting_mode === ProjectSchedule::MODE_ONLINE ? 'Online' : 'Face to face';

        return $this->row('consultation', 'Consultation', 'messages', $held ? 'done' : 'current', [
            $this->fact($held ? 'Held' : 'Booked', $this->day($s->start_datetime).' · '.$s->start_datetime->format('g:i A')),
            $this->fact('Meeting', $mode),
            $decision ? $this->fact('Decision', $decision) : $this->fact('Status', 'Booked', 'blue'),
        ], [
            $this->rows(null, array_filter([
                ['Date', $this->day($s->start_datetime, true)],
                ['Time', $s->start_datetime->format('g:i A').' – '.$s->end_datetime->format('g:i A')],
                ['Meeting', $mode],
                $s->meeting_place ? [$s->meeting_mode === ProjectSchedule::MODE_ONLINE ? 'Link' : 'Place', $s->meeting_place] : null,
                $decision ? ['Your decision', $decision] : null,
                $project->ocular_visit_required !== null ? ['Ocular visit', $project->ocular_visit_required ? 'Needed' : 'Not needed'] : null,
            ])),
        ]);
    }

    private function ocularVisit(Project $project, string $base): ?array
    {
        $s = $this->held($project, ProjectSchedule::TYPE_OCULAR_VISIT) ?? $this->booked($project, ProjectSchedule::TYPE_OCULAR_VISIT);

        if ($s === null) {
            return null;
        }

        $held = $s->schedule_status === ProjectSchedule::STATUS_COMPLETED;
        $outcome = $held ? $s->outcome : null;
        $file = fn (AppointmentOutcomeFile $f) => $this->file($f->file_name, "{$base}/site-assessment/files/{$f->outcome_file_id}");
        $ownership = match ($s->venue_ownership) {
            ProjectSchedule::VENUE_OWN_PROPERTY => 'Own property',
            ProjectSchedule::VENUE_THIRD_PARTY => 'Third party',
            default => null,
        };

        $details = [$this->rows(null, array_filter([
            ['Date', $this->day($s->start_datetime, true)],
            ['Time', $s->start_datetime->format('g:i A').' – '.$s->end_datetime->format('g:i A')],
            $ownership ? ['Venue', $ownership] : null,
            ['Status', $held ? 'Visited' : ($s->schedule_status === ProjectSchedule::STATUS_PENDING ? 'Waiting for our team to confirm' : 'Confirmed')],
            $outcome ? ['Site assessment', 'Recorded '.$this->day($outcome->recorded_at, true)] : null,
        ]))];

        if ($outcome) {
            if ($outcome->notes) {
                $details[] = $this->text('Assessment notes', $outcome->notes);
            }

            $files = $outcome->files->sortBy(fn ($f) => $f->file_type === AppointmentOutcomeFile::TYPE_REPORT ? 0 : 1)->map($file)->values()->all();

            if ($files !== []) {
                $details[] = $this->files('Report and photos', $files);
            }
        }

        return $this->row('ocular_visit', 'Ocular visit', 'map-pin', $held ? 'done' : 'current', [
            $this->fact($held ? 'Visited' : 'Booked', $this->day($s->start_datetime).' · '.$s->start_datetime->format('g:i A')),
            $ownership ? $this->fact('Venue', $ownership) : null,
            $this->fact('Assessment', $outcome ? 'Recorded' : ($held ? 'Being recorded' : 'After the visit'), $outcome ? 'green' : 'gray'),
        ], $details);
    }

    private function proposal(Project $project, string $base): ?array
    {
        $visible = $this->proposals->visible($project);
        $approved = $visible->firstWhere('customer_decision', DesignProposal::APPROVED);
        $p = $approved ?? $visible->last();

        if ($p === null) {
            return null;
        }

        $decision = match ($p->customer_decision) {
            DesignProposal::APPROVED => ['Approved', 'green'],
            DesignProposal::REVISION_REQUESTED => ['Revision asked', 'gold'],
            default => ['Waiting for you', 'gold'],
        };

        $current = $p->files->where('is_current', true);
        $files = $current->whereIn('file_category', [DesignProposalFile::CATEGORY_2D, DesignProposalFile::CATEGORY_3D])
            ->map(fn (DesignProposalFile $f) => $this->file($f->file_name, "{$base}/design-files/{$f->proposal_file_id}"))
            ->values()->all();

        if ($p->external_link) {
            $files[] = ['name' => '3D design (link)', 'url' => $p->external_link, 'isImage' => false, 'isLink' => true];
        }

        $details = [$this->rows(null, array_filter([
            ['Version', $p->version_number.' of '.$visible->count()],
            $p->submitted_at ? ['Sent to you', $this->day($p->submitted_at, true)] : null,
            ['Decision', $decision[0]],
            $p->decision_date ? ['Decided on', $this->day($p->decision_date, true)] : null,
        ]))];

        if ($files !== []) {
            $details[] = $this->files('Design files', $files);
        }

        $details[] = [
            'type' => 'table',
            'title' => 'Quotation',
            'items' => $p->items->map(fn ($i) => [
                'name' => $i->item_name,
                'note' => $i->section === 'logistics' ? 'Logistics and venue' : $i->description,
                'qty' => $i->unit ? "{$i->quantity} {$i->unit}" : (string) $i->quantity,
                'amount' => $this->peso((float) $i->subtotal),
            ])->values()->all(),
            'total' => ['label' => 'Total', 'value' => $this->peso((float) $p->quotation_amount)],
        ];

        return $this->row('design', 'Proposal', 'palette', $approved ? 'done' : 'attention', [
            $this->fact('Version', $p->version_number.' of '.$visible->count()),
            $this->fact('Price', $this->peso((float) $p->quotation_amount)),
            $approved && $p->decision_date
                ? $this->fact('Approved', $this->day($p->decision_date))
                : $this->fact('Status', $decision[0], $decision[1]),
        ], $details);
    }

    private function contract(Project $project, string $base): ?array
    {
        $c = $this->contracts->verified($project) ?? $this->contracts->current($project);

        if ($c === null) {
            return null;
        }

        $verified = $c->status === Contract::STATUS_VERIFIED;
        $status = match ($c->status) {
            Contract::STATUS_VERIFIED => ['Verified', 'green'],
            Contract::STATUS_SIGNED => ['Under review', 'blue'],
            Contract::STATUS_REJECTED => ['Sign again', 'red'],
            default => ['To sign', 'gold'],
        };

        $files = [];
        $url = "{$base}/contracts/{$c->contract_id}/file";

        if ($c->executed_contract_path) {
            $files[] = $this->file($c->downloadName('executed'), "{$url}?executed=1");
        } elseif ($c->signed_contract_path) {
            $files[] = $this->file($c->downloadName('signed'), "{$url}?signed=1");
        } else {
            $files[] = $this->file($c->downloadName(), $url);
        }

        return $this->row('contract', 'Contract', 'file-certificate', $verified ? 'done' : 'attention', [
            $this->fact('Number', $c->code()),
            $c->signed_at ? $this->fact('Signed', $this->day($c->signed_at)) : $this->fact('Issued', $this->day($c->issued_at)),
            $verified && $c->verified_at ? $this->fact('Verified', $this->day($c->verified_at)) : $this->fact('Status', $status[0], $status[1]),
        ], [
            $this->rows(null, array_filter([
                ['Contract', $c->code().' · version '.$c->version_number],
                ['Contract price', $this->peso((float) ($c->contract_data['quotation']['total'] ?? 0))],
                ['Issued', $this->day($c->issued_at, true)],
                $c->signed_at ? ['Signed', $this->day($c->signed_at, true).($c->sign_method === Contract::METHOD_ELECTRONIC ? ' · e-signed' : ' · signed copy uploaded')] : null,
                $c->verified_at ? ['Verified', $this->day($c->verified_at, true)] : null,
                ['Status', $status[0]],
            ])),
            $this->files($c->executed_contract_path ? 'Fully signed contract' : 'Contract', $files),
        ]);
    }

    private function bill(Billing $bill): array
    {
        $state = $this->billings->state($bill);
        $status = match ($state) {
            Billings::STATE_PAID => ['Paid', 'green'],
            Billings::STATE_UNDER_REVIEW => ['Under review', 'blue'],
            Billings::STATE_DISPUTED => ['Disputed', 'red'],
            Billings::STATE_OVERDUE => ['Overdue', 'red'],
            default => ['Unpaid', 'gold'],
        };
        $paid = $bill->payments->firstWhere('status', Payment::STATUS_VERIFIED);
        $title = $this->billings->title($bill);
        $final = $bill->billing_type === Billing::TYPE_FINAL_BILLING;

        $payments = $bill->payments->sortByDesc('payment_id')->map(fn (Payment $p) => [
            'label' => $this->day($p->payment_date, true).' · '.(self::METHODS[$p->payment_method] ?? ucfirst((string) $p->payment_method)),
            'value' => $this->peso((float) $p->amount_paid).' · '.match ($p->status) {
                Payment::STATUS_VERIFIED => 'verified',
                Payment::STATUS_REJECTED => 'not accepted',
                default => 'under review',
            },
        ])->values()->all();

        $details = [$this->rows(null, array_filter([
            ['Amount', $this->peso((float) $bill->amount)],
            ['Status', $status[0]],
            [$paid ? 'Was due' : ($final ? 'Pay by' : 'Due'), $this->day($bill->due_date, true)],
            $paid ? ['Paid', $this->day($paid->payment_date, true)] : null,
            $paid?->payment_reference ? ['Reference', $paid->payment_reference] : null,
        ]))];

        if ($payments !== []) {
            $details[] = ['type' => 'rows', 'title' => 'Payments sent', 'rows' => $payments];
        }

        $details[] = $this->files('Bill', [['name' => "Open the {$title} on Billing & Payments", 'url' => "/customer/billing/{$bill->billing_id}", 'isImage' => false, 'isLink' => true]]);

        return $this->row($final ? 'final_bill' : "bill_{$bill->billing_id}", $title, $final ? 'cash' : 'receipt', $paid ? 'done' : 'attention', [
            $this->fact('Amount', $this->peso((float) $bill->amount)),
            $this->fact('Status', $status[0], $status[1]),
            $paid ? $this->fact('Paid', $this->day($paid->payment_date)) : $this->fact($final ? 'Pay by' : 'Due', $this->day($bill->due_date)),
        ], $details);
    }

    private function work(Project $project, string $type, string $label, string $base): ?array
    {
        $s = $this->execution->current($project, $type);

        if ($s === null) {
            return null;
        }

        $state = $this->execution->state($s);
        $days = (int) $s->start_datetime->copy()->startOfDay()->diffInDays($s->end_datetime->copy()->startOfDay()) + 1;
        $today = now(ConsultationScheduler::TIMEZONE)->startOfDay();
        $dayNo = min($days, (int) $s->start_datetime->copy()->startOfDay()->diffInDays($today) + 1);
        $status = match ($state) {
            'done' => ['Done', 'green'],
            'in_progress' => ['In progress', 'blue'],
            default => ['Scheduled', 'gray'],
        };

        $dates = $this->day($s->start_datetime).($days > 1 ? ' – '.$this->day($s->end_datetime) : '');
        $details = [$this->rows(null, array_filter([
            ['Dates', $this->day($s->start_datetime, true).($days > 1 ? ' – '.$this->day($s->end_datetime, true) : '')],
            ['Length', $days.' '.($days === 1 ? 'day' : 'days')],
            ['Status', $state === 'done' ? 'Done on '.$this->day($s->completed_at ?? $s->end_datetime, true) : $status[0]],
        ]))];

        $moves = $this->execution->changes($project, $type);

        if ($moves->isNotEmpty()) {
            $details[] = ['type' => 'rows', 'title' => 'Schedule moves', 'rows' => $moves->map(fn (ProjectSchedule $m) => [
                'label' => 'Was '.$this->day($m->start_datetime).' – '.$this->day($m->end_datetime),
                'value' => $m->remarks ?: 'No reason given',
            ])->values()->all()];
        }

        $outcome = $state === 'done' ? $s->outcome : null;

        if ($outcome?->notes) {
            $details[] = $this->text('Note from our team', $outcome->notes);
        }

        $photos = $outcome?->files->where('file_type', AppointmentOutcomeFile::TYPE_PHOTO)
            ->map(fn (AppointmentOutcomeFile $f) => $this->file($f->file_name, "{$base}/work-photos/{$f->outcome_file_id}"))
            ->values()->all() ?? [];

        if ($photos !== []) {
            $details[] = $this->files('Photos', $photos);
        }

        return $this->row($type, $label, $type === ProjectSchedule::TYPE_FABRICATION ? 'hammer' : 'tools', $state === 'done' ? 'done' : 'current', [
            $this->fact('Dates', $dates),
            $state === 'in_progress'
                ? $this->fact('Progress', "Day {$dayNo} of {$days}")
                : $this->fact('Length', $days.' '.($days === 1 ? 'day' : 'days')),
            $this->fact('Status', $status[0], $status[1]),
        ], $details);
    }

    /* ------------------------------------------------------------------ */

    private function held(Project $project, string $type): ?ProjectSchedule
    {
        return $project->schedules->where('schedule_type', $type)
            ->where('schedule_status', ProjectSchedule::STATUS_COMPLETED)
            ->sortByDesc('start_datetime')->first();
    }

    private function booked(Project $project, string $type): ?ProjectSchedule
    {
        return $project->schedules->where('schedule_type', $type)
            ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
            ->sortByDesc('start_datetime')->first();
    }

    private function row(string $key, string $label, string $icon, string $tone, array $facts, array $details): array
    {
        return ['key' => $key, 'label' => $label, 'icon' => $icon, 'tone' => $tone, 'facts' => array_values(array_filter($facts)), 'details' => $details];
    }

    private function fact(string $label, string $value, ?string $pill = null): array
    {
        return ['label' => $label, 'value' => $value, 'pill' => $pill];
    }

    /** @param  array<int, array{0: string, 1: string}>  $pairs */
    private function rows(?string $title, array $pairs): array
    {
        return ['type' => 'rows', 'title' => $title, 'rows' => array_values(array_map(fn ($p) => ['label' => $p[0], 'value' => $p[1]], $pairs))];
    }

    private function text(string $title, string $text): array
    {
        return ['type' => 'text', 'title' => $title, 'text' => $text];
    }

    private function files(string $title, array $files): array
    {
        return ['type' => 'files', 'title' => $title, 'files' => $files];
    }

    private function file(string $name, string $url): array
    {
        return ['name' => $name, 'url' => $url, 'isImage' => in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::IMAGES, true), 'isLink' => false];
    }

    private function listOf(array $items): string
    {
        $last = array_pop($items);

        return $items === [] ? $last : implode(', ', $items).' and '.$last;
    }

    private function day(CarbonInterface $date, bool $long = false): string
    {
        return $date->format($long ? 'M j, Y' : 'M j');
    }

    private function peso(float $amount): string
    {
        return '₱'.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
    }
}
