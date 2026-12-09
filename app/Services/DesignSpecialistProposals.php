<?php

namespace App\Services;

use App\Http\Controllers\DesignSpecialist\ProjectController;
use App\Http\Controllers\ProjectManager\DesignProposalController as PmDesignProposalController;
use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\DesignProposalItem;
use App\Models\Employee;
use App\Models\PreliminaryLayoutItem;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ServiceRequestService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The Design Specialist submits the 2D design proposal, the project
 * quotation and the optional 3D visualization.
 *
 *   - one 2D design file (PDF, JPG, PNG or DOCX); the 3D visualization is optional, as a
 *     PDF / raw file or a Drive or OneDrive link;
 *   - 10 MB per file (anything bigger goes in as a link);
 *   - Save draft: the version being prepared is a draft (status = draft) that only the
 *     Design Specialist sees; Submit sends it to the Project Manager (and emails them);
 *   - quotation lines: item, quantity, unit (set, pc...) and unit price.
 *
 * A version can be prepared only while it is the Design Specialist's turn: nothing
 * submitted yet, or the newest version was returned (by the PM, the Owner or the customer).
 */
class DesignSpecialistProposals
{
    public const MAX_MB = 10;

    public const TYPES_2D = ['pdf', 'jpg', 'jpeg', 'png', 'docx'];

    public const TYPES_3D = ['pdf', 'jpg', 'jpeg', 'png', 'skp', 'obj', 'fbx', '3ds', 'max', 'blend', 'dwg', 'glb', 'gltf', 'zip'];

    public const MAX_ITEMS = 100;

    public const NOTES_MAX = 1000;

    /** Suggested in the Unit field; anything else can be typed (the unit is a label: subtotal = quantity × unit price). */
    public const UNITS = ['set', 'pc', 'lot', 'roll', 'sqm', 'm', 'pax'];

    public function __construct(private StaffNotifier $notifier) {}

    /** True when the Design Specialist can prepare (draft or submit) the next version. */
    public function canEdit(Project $project): bool
    {
        $project->loadMissing('status');

        return $project->status?->status_name === ProjectStatus::DESIGNING
            && ProjectController::designStatus($project)['needsAction'];
    }

    /**
     * The Proposal tab: the draft being prepared, the remarks of the returned version,
     * what the quotation can be copied from, and every submitted version.
     *
     * @return array<string, mixed>
     */
    public function page(Project $project): array
    {
        // The versions themselves only (no lines or files): the table needs neither.
        $project->loadMissing(['designProposals', 'status']);

        $submitted = $project->designProposals
            ->where('status', DesignProposal::STATUS_SUBMITTED)
            ->sortByDesc('version_number')
            ->values();
        $latest = $submitted->first();
        $draft = $project->designProposals->firstWhere('status', DesignProposal::STATUS_DRAFT);
        $canEdit = $this->canEdit($project);
        $state = $latest ? self::versionState($latest) : null;

        return [
            'canEdit' => $canEdit,
            'nextVersion' => ($latest?->version_number ?? 0) + 1,
            'returned' => $latest && $state['key'] === 'revision' ? [
                'version' => $latest->version_number,
                'by' => $state['by'],
                'remarks' => $state['remarks'],
                'at' => $state['at'],
            ] : null,
            'draft' => $draft && $canEdit ? $this->draftData($project, $draft) : null,
            // "Copy from …" comes separately (copyFrom, deferred): it reads the lines to copy.
            // The table only: one version's files, reviews and quotation load when it's opened (versionDetail).
            'history' => $submitted->map(fn (DesignProposal $d) => self::versionRow($d))->all(),
            'upload' => [
                'maxMb' => self::MAX_MB,
                'types2d' => self::TYPES_2D,
                'types3d' => self::TYPES_3D,
                'notesMax' => self::NOTES_MAX,
                'units' => self::UNITS,
            ],
        ];
    }

    /**
     * Saves the version being prepared; with $submit, sends it to the Project Manager.
     *
     * @param  array{items?: array<int, array<string, mixed>>, externalLink?: ?string, remove3d?: bool, designerNotes?: ?string}  $data
     */
    public function save(Project $project, Employee $designer, array $data, ?UploadedFile $file2d, ?UploadedFile $file3d, bool $submit): DesignProposal
    {
        if (! $this->canEdit($project)) {
            throw ValidationException::withMessages(['proposal' => 'The design proposal can no longer be changed: it is not your turn on this project.']);
        }

        $project->loadMissing(['designProposals.files', 'serviceRequest']);
        $draft = $project->designProposals->firstWhere('status', DesignProposal::STATUS_DRAFT);
        $next = ($project->designProposals->where('status', DesignProposal::STATUS_SUBMITTED)->max('version_number') ?? 0) + 1;

        $items = $this->lines($data['items'] ?? []);
        $current2d = $draft?->files->first(fn (DesignProposalFile $f) => $f->file_category === DesignProposalFile::CATEGORY_2D && $f->is_current);
        $current3d = $draft?->files->first(fn (DesignProposalFile $f) => $f->file_category === DesignProposalFile::CATEGORY_3D && $f->is_current);
        $remove3d = (bool) ($data['remove3d'] ?? false);
        $link = self::clean($data['externalLink'] ?? null);
        $notes = self::clean($data['designerNotes'] ?? null);

        // Acceptance criterion 4: no submission without the 2D design and a complete quotation.
        if ($submit) {
            $errors = [];
            if ($file2d === null && $current2d === null) {
                $errors['design2d'] = 'Upload the 2D design proposal before submitting.';
            }
            if ($items === []) {
                $errors['items'] = 'Add at least one line to the quotation before submitting.';
            } elseif (collect($items)->contains(fn ($l) => $l['name'] === '' || $l['unitPrice'] <= 0)) {
                $errors['items'] = 'Every quotation line needs an item name, a quantity and a price before submitting.';
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        $folder = sprintf('customers/%d/projects/%d/design-proposal/v%d', $project->serviceRequest->customer_id, $project->project_id, $next);
        $stored = [];
        $removed = [];

        try {
            $proposal = DB::transaction(function () use ($project, $designer, $draft, $next, $items, $file2d, $file3d, $current2d, $current3d, $remove3d, $link, $notes, $submit, $folder, &$stored, &$removed) {
                $proposal = $draft ?? new DesignProposal(['project_id' => $project->project_id]);
                $proposal->fill([
                    'design_specialist_id' => $designer->employee_id,
                    'version_number' => $next,
                    'external_link' => $link,
                    'designer_notes' => $notes,
                    'quotation_amount' => round(collect($items)->sum('subtotal'), 2),
                    'status' => $submit ? DesignProposal::STATUS_SUBMITTED : DesignProposal::STATUS_DRAFT,
                    'submitted_at' => $submit ? Carbon::now(ConsultationScheduler::TIMEZONE) : null,
                ]);
                $proposal->save();
                // A save bumps updated_at even when only the files or lines changed ("Saved at …").
                $proposal->touch();

                // The quotation lines are replaced as a whole.
                $proposal->items()->delete();
                foreach ($items as $i => $line) {
                    $proposal->items()->create([
                        'item_name' => $line['name'] === '' ? 'Untitled item' : $line['name'],
                        'description' => null,
                        'quantity' => $line['quantity'],
                        'unit' => $line['unit'],
                        'unit_price' => $line['unitPrice'],
                        'subtotal' => $line['subtotal'],
                        'sort_order' => $i + 1,
                    ]);
                }

                // One 2D file: a new upload replaces the old one.
                if ($file2d !== null) {
                    $path = $file2d->store($folder);
                    $stored[] = $path;
                    if ($current2d) {
                        $removed[] = $current2d->file_path;
                        $current2d->delete();
                    }
                    $proposal->files()->create(['file_category' => DesignProposalFile::CATEGORY_2D, 'file_name' => self::name($file2d), 'file_path' => $path, 'is_current' => true]);
                }

                // The optional 3D file: replaced by a new upload, or removed.
                if ($file3d !== null || ($remove3d && $current3d)) {
                    if ($current3d) {
                        $removed[] = $current3d->file_path;
                        $current3d->delete();
                    }
                    if ($file3d !== null) {
                        $path = $file3d->store($folder);
                        $stored[] = $path;
                        $proposal->files()->create(['file_category' => DesignProposalFile::CATEGORY_3D, 'file_name' => self::name($file3d), 'file_path' => $path, 'is_current' => true]);
                    }
                }

                return $proposal;
            });
        } catch (Throwable $e) {
            Storage::delete($stored); // nothing was saved, so remove the uploaded files again
            throw $e;
        }

        Storage::delete($removed);

        if ($submit) {
            $project->unsetRelation('designProposals');
            $this->notifier->proposalSubmitted($project, $proposal->fresh());
        }

        return $proposal;
    }

    /**
     * Where one submitted version stands, for its history row and the remarks box.
     *
     * @return array{key: string, label: string, by: ?string, remarks: ?string, at: ?string}
     */
    public static function versionState(DesignProposal $d): array
    {
        $iso = fn ($t) => $t?->toIso8601String();

        // Returned by whoever reviewed last (the review order is PM → Owner → customer).
        foreach ([
            ['customer_decision', 'customer_remarks', 'decision_date', 'the customer'],
            ['owner_review_decision', 'owner_remarks', 'owner_reviewed_at', 'the Owner'],
            ['pm_review_decision', 'pm_remarks', 'pm_reviewed_at', 'the Project Manager'],
        ] as [$decision, $remarks, $at, $by]) {
            if ($d->{$decision} === DesignProposal::REVISION_REQUESTED) {
                return ['key' => 'revision', 'label' => 'Returned by '.$by, 'by' => $by, 'remarks' => $d->{$remarks}, 'at' => $iso($d->{$at})];
            }
        }

        return match (true) {
            $d->pm_review_decision === DesignProposal::PENDING => ['key' => 'pm_review', 'label' => 'With the Project Manager', 'by' => null, 'remarks' => null, 'at' => null],
            $d->owner_review_decision === DesignProposal::PENDING => ['key' => 'owner_review', 'label' => 'With the Owner', 'by' => null, 'remarks' => null, 'at' => null],
            $d->customer_decision === DesignProposal::PENDING => ['key' => 'customer_review', 'label' => 'With the customer', 'by' => null, 'remarks' => null, 'at' => null],
            default => ['key' => 'approved', 'label' => 'Approved', 'by' => 'the customer', 'remarks' => $d->customer_remarks, 'at' => $iso($d->decision_date)],
        };
    }

    /** One row of the version history table. @return array<string, mixed> */
    public static function versionRow(DesignProposal $d): array
    {
        $state = self::versionState($d);

        return [
            'id' => $d->design_proposal_id,
            'version' => $d->version_number,
            'submittedAt' => ($d->submitted_at ?? $d->updated_at)?->toIso8601String(),
            'total' => (float) $d->quotation_amount,
            'state' => ['key' => $state['key'], 'label' => $state['label']],
        ];
    }

    /**
     * One submitted version, for its pop-up: the files, every review so far (in review
     * order, with who reviewed it) and the quotation lines. Null when there is no such version.
     *
     * @return array<string, mixed>|null
     */
    public function versionDetail(Project $project, int $version, ?callable $fileUrl = null): ?array
    {
        $d = $project->designProposals()
            ->where('status', DesignProposal::STATUS_SUBMITTED)
            ->where('version_number', $version)
            ->with(['items', 'files', 'designSpecialist'])
            ->first();

        if ($d === null) {
            return null;
        }

        $project->loadMissing(['projectManager', 'serviceRequest.customer']);
        $iso = fn ($t) => $t?->toIso8601String();

        // Every review so far, in order. The Owner's review does not store who reviewed it.
        $reviews = [];
        foreach ([
            ['Project Manager', $project->projectManager?->full_name, 'pm_review_decision', 'pm_remarks', 'pm_reviewed_at'],
            ['Owner', null, 'owner_review_decision', 'owner_remarks', 'owner_reviewed_at'],
            ['Customer', $project->serviceRequest?->customer?->full_name, 'customer_decision', 'customer_remarks', 'decision_date'],
        ] as [$role, $name, $decision, $remarks, $at]) {
            if ($d->{$decision} !== DesignProposal::PENDING) {
                $reviews[] = [
                    'role' => $role,
                    'name' => $name,
                    'approved' => $d->{$decision} === DesignProposal::APPROVED,
                    'remarks' => $d->{$remarks},
                    'at' => $iso($d->{$at}),
                ];
            }
        }

        return self::versionRow($d) + [
            'submittedBy' => $d->designSpecialist?->full_name ?? 'Design Specialist',
            'reviews' => $reviews,
            'files' => $this->filesData($project, $d, $fileUrl),
            'externalLink' => $d->external_link,
            'notes' => $d->designer_notes,
            'items' => $d->items->map(fn (DesignProposalItem $i) => self::itemData($i))->values()->all(),
            // The PM edits the lines when approving (backlog #24).
            'finalizedByPm' => $d->pm_review_decision === DesignProposal::APPROVED,
        ];
    }

    /** @return array<string, mixed> */
    private function draftData(Project $project, DesignProposal $d): array
    {
        $d->loadMissing(['items', 'files']);
        $files = collect($this->filesData($project, $d));

        return [
            'id' => $d->design_proposal_id,
            'savedAt' => $d->updated_at?->toIso8601String(),
            'design2d' => $files->firstWhere('category', '2d'),
            'design3d' => $files->firstWhere('category', '3d'),
            'externalLink' => $d->external_link,
            'notes' => $d->designer_notes,
            'items' => $d->items->map(fn (DesignProposalItem $i) => self::itemData($i))->values()->all(),
        ];
    }

    /** @return list<array{id: int, name: string, category: string, url: string, viewable: bool}> */
    private function filesData(Project $project, DesignProposal $d, ?callable $fileUrl = null): array
    {
        // The Design Specialist's own file links unless another page gives its own (the Project Manager's).
        $fileUrl ??= fn (DesignProposalFile $f) => "/design-specialist/projects/{$project->project_id}/proposal-files/{$f->proposal_file_id}";

        return $d->files->where('is_current', true)->values()->map(fn (DesignProposalFile $f) => [
            'id' => $f->proposal_file_id,
            'name' => $f->file_name,
            'viewable' => $f->isViewable(),
            'category' => match ($f->file_category) {
                DesignProposalFile::CATEGORY_2D => '2d',
                DesignProposalFile::CATEGORY_3D => '3d',
                default => 'other',
            },
            'url' => $fileUrl($f),
        ])->all();
    }

    /**
     * What "Copy" fills the quotation with: the newest submitted version's lines, or,
     * before version 1, the customer's initial quotation (services and layout assets).
     *
     * @return array{label: string, items: list<array<string, mixed>>}|null
     */
    public function copyFrom(Project $project): ?array
    {
        if (! $this->canEdit($project)) {
            return null;
        }

        $project->loadMissing('designProposals');
        $latest = $project->designProposals
            ->where('status', DesignProposal::STATUS_SUBMITTED)
            ->sortByDesc('version_number')
            ->first();

        return $this->copySource($project, $latest);
    }

    /** @return array{label: string, items: list<array<string, mixed>>}|null */
    private function copySource(Project $project, ?DesignProposal $latest): ?array
    {
        if ($latest !== null) {
            $latest->loadMissing('items');

            return [
                'label' => 'Copy from version '.$latest->version_number,
                // The designer copies only the design and decor lines; the Project Manager adds the logistics.
                'items' => $latest->items->where('section', '!=', DesignProposalItem::SECTION_LOGISTICS)->map(fn (DesignProposalItem $i) => self::itemData($i))->values()->all(),
            ];
        }

        $r = $project->serviceRequest;
        if ($r === null) {
            return null;
        }
        $r->loadMissing(['services.service', 'preliminaryLayout.items.asset']);

        $items = $r->services->map(fn (ServiceRequestService $s) => [
            'name' => $s->service?->service_name ?? 'Service',
            'quantity' => max(1, (int) $s->quantity),
            'unit' => $s->service?->pricing_type === 'per_unit' ? $s->service?->unit_type : null,
            'unitPrice' => (float) $s->unit_price,
        ])->concat(($r->preliminaryLayout?->items ?? collect())->sortBy('layout_item_id')->map(fn (PreliminaryLayoutItem $i) => [
            'name' => $i->isCustom() ? (string) $i->custom_item_name : ($i->asset?->asset_name ?? 'Design asset'),
            'quantity' => max(1, (int) $i->quantity),
            'unit' => null,
            // Other items ("to be priced") come without a price.
            'unitPrice' => $i->unit_price === null ? 0.0 : (float) $i->unit_price,
        ]))->values()->all();

        return $items === [] ? null : ['label' => 'Copy from the initial quotation', 'items' => $items];
    }

    /** @return array{name: string, quantity: int, unit: ?string, unitPrice: float} */
    private static function itemData(DesignProposalItem $i): array
    {
        return ['name' => $i->item_name, 'quantity' => (int) $i->quantity, 'unit' => $i->unit, 'unitPrice' => (float) $i->unit_price, 'section' => $i->section ?: DesignProposalItem::SECTION_DECOR];
    }

    /**
     * The quotation lines as sent; blank lines are dropped. A draft may have lines
     * without a price yet (saved as 0); Submit checks they are complete.
     *
     * @param  array<int, array<string, mixed>>  $raw
     * @return list<array{name: string, quantity: int, unit: ?string, unitPrice: float, subtotal: float}>
     */
    private function lines(array $raw): array
    {
        $lines = collect($raw)->map(function ($item) {
            $item = is_array($item) ? $item : [];
            $quantity = max(1, (int) ($item['quantity'] ?? 1));
            $price = round((float) ($item['unitPrice'] ?? 0), 2);

            return [
                'name' => mb_substr(trim((string) ($item['name'] ?? '')), 0, 150),
                'quantity' => $quantity,
                'unit' => self::clean($item['unit'] ?? null),
                'unitPrice' => $price,
                'subtotal' => round($quantity * $price, 2),
            ];
        })->reject(fn ($l) => $l['name'] === '' && $l['unitPrice'] == 0 && $l['unit'] === null)->values();

        if ($lines->contains(fn ($l) => $l['subtotal'] > PmDesignProposalController::MAX_AMOUNT) || $lines->sum('subtotal') > PmDesignProposalController::MAX_AMOUNT) {
            throw ValidationException::withMessages(['items' => 'The quotation total is too large.']);
        }

        return $lines->all();
    }

    private static function name(UploadedFile $file): string
    {
        return mb_substr($file->getClientOriginalName(), 0, 255);
    }

    private static function clean(mixed $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
