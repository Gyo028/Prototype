<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\DesignProposalItem;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Services\DesignDeadlines;
use App\Services\DesignProposals;
use App\Services\ProjectNotices;
use App\Services\QuotationPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Project Manager > Projects > Proposal: reviewing the version the Design Specialist submitted.
 *  - Approve: the Project Manager finalizes the quotation lines (each needs a name, a
 *    quantity and a price; no discount). The lines come in two sections: Design and decor
 *    (the designer's lines, which the PM can adjust) and Logistics and venue (setup costs
 *    the PM adds from the ocular visit, such as the ingress/egress fee; may be empty).
 *    The Owner reviews it next and is emailed.
 *  - Return for revision: remarks and the next version's deadline are required; the
 *    Design Specialist is emailed both.
 * After the Owner approves, the customer reviews it (DesignProposals).
 */
class DesignProposalController extends Controller
{
    /** decimal(10,2) columns: quotation_amount, unit_price, subtotal */
    public const MAX_AMOUNT = 99999999.99;

    public function approve(Request $request, Project $project, DesignProposals $proposals): RedirectResponse
    {
        $proposal = self::waitingForReview($project);

        $remarks = $request->validate(['remarks' => ['nullable', 'string', 'max:'.DesignProposals::REMARKS_MAX]])['remarks'] ?? null;
        $lines = self::quotationLines($request);

        DB::transaction(function () use ($proposal, $lines, $remarks, $proposals) {
            $proposal->load('items');
            $existing = $proposal->items->keyBy('item_id');
            $kept = [];

            foreach ($lines as $i => $line) {
                $values = [
                    'section' => $line['section'],
                    'item_name' => $line['name'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unitPrice'],
                    'subtotal' => $line['subtotal'],
                    'sort_order' => $i + 1,
                ];
                // A line sent without a unit keeps the one it has.
                if ($line['unit'] !== false) {
                    $values['unit'] = $line['unit'];
                }

                // A line the designer wrote keeps its description; a new line has none.
                if ($line['itemId'] !== null && $existing->has($line['itemId'])) {
                    $existing[$line['itemId']]->update($values);
                    $kept[] = $line['itemId'];
                } else {
                    $proposal->items()->create($values + ['description' => null, 'unit' => null]);
                }
            }

            $proposal->items()->whereNotIn('item_id', $kept)->whereIn('item_id', $existing->keys())->delete();
            $proposal->update(['quotation_amount' => round(collect($lines)->sum('subtotal'), 2)]);

            $proposals->review($proposal, 'pm', true, self::clean($remarks));
        });

        ProjectNotices::proposalAwaitingOwner($project, $proposal->fresh());

        return back();
    }

    public function returnForRevision(Request $request, Project $project, DesignProposals $proposals): RedirectResponse
    {
        $data = $request->validate(
            ['remarks' => ['required', 'string', 'max:'.DesignProposals::REMARKS_MAX], 'deadline' => ['required', 'string']],
            [
                'remarks.required' => 'Revision remarks are required. Tell the Design Specialist what to change.',
                'deadline.required' => 'Pick the deadline for the next version.',
            ],
        );

        $proposal = self::waitingForReview($project);

        if ($problem = DesignDeadlines::problem($project, $data['deadline'], revision: true)) {
            throw ValidationException::withMessages(['deadline' => $problem]);
        }

        DB::transaction(function () use ($proposals, $proposal, $project, $data) {
            $proposals->review($proposal, 'pm', false, self::clean($data['remarks']));
            $project->update(['design_deadline' => $data['deadline']]);
        });

        ProjectNotices::revisionRequested($project->fresh(), trim($data['remarks']));

        return back();
    }

    /** Opens a design proposal file (add ?download=1 to download it). */
    public function file(Request $request, Project $project, DesignProposalFile $file): StreamedResponse
    {
        $file->loadMissing('proposal');
        abort_unless((int) $file->proposal->project_id === (int) $project->project_id, 404);
        abort_unless(Storage::exists($file->file_path), 404);

        return $request->boolean('download') || ! $file->isViewable()
            ? Storage::download($file->file_path, $file->file_name)
            : Storage::response($file->file_path, $file->file_name);
    }

    /** The finalized quotation as a PDF, once the Project Manager approved the newest version. */
    public function quotation(Project $project, QuotationPdf $pdf): Response
    {
        $proposal = self::latest($project);
        abort_unless($proposal !== null && $proposal->pm_review_decision === DesignProposal::APPROVED, 404);

        return response($pdf->render($proposal), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename($proposal).'"',
        ]);
    }

    /** The newest submitted version, or null (drafts are the designer's own). */
    public static function latest(Project $project): ?DesignProposal
    {
        $proposals = $project->relationLoaded('designProposals') ? $project->designProposals : $project->designProposals()->get();

        return $proposals->where('status', DesignProposal::STATUS_SUBMITTED)->sortBy('version_number')->last();
    }

    /** The version the Project Manager can decide on now, or a message why not. */
    private static function waitingForReview(Project $project): DesignProposal
    {
        $project->loadMissing('status');
        $fail = fn (string $message) => throw ValidationException::withMessages(['remarks' => $message]);

        if ($project->status->status_name !== ProjectStatus::DESIGNING) {
            $fail('The design proposal can no longer be reviewed (the project is '.strtolower($project->status->status_name).').');
        }

        $proposal = self::latest($project);

        if ($proposal === null) {
            $fail('The Design Specialist has not submitted a design proposal yet.');
        }

        if ($proposal->pm_review_decision !== DesignProposal::PENDING) {
            $fail('This version has already been reviewed.');
        }

        return $proposal;
    }

    /**
     * The finalized quotation lines: every line needs a name, a quantity and a price.
     *
     * @return list<array{itemId: int|null, name: string, quantity: int, unitPrice: float, subtotal: float}>
     */
    private static function quotationLines(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'quotation.items' => ['required', 'array', 'min:1', 'max:100'],
            'quotation.items.*.id' => ['nullable', 'string', 'max:60'],
            'quotation.items.*.description' => ['required', 'string', 'max:150'],
            'quotation.items.*.section' => ['nullable', 'string', 'in:'.implode(',', DesignProposalItem::SECTIONS)],
            'quotation.items.*.unit' => ['nullable', 'string', 'max:20'],
            'quotation.items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'quotation.items.*.unitPrice' => ['required', 'numeric', 'gt:0', 'max:'.self::MAX_AMOUNT],
        ], [
            'quotation.items.required' => 'Add at least one line to the quotation.',
            'quotation.items.min' => 'Add at least one line to the quotation.',
            'quotation.items.*.description.required' => 'Every line needs a description.',
            'quotation.items.*.description.max' => 'A line description can be up to 150 characters.',
            'quotation.items.*.section.in' => 'Every line must be in Design and decor or Logistics and venue.',
            'quotation.items.*.unit.max' => 'A unit can be up to 20 characters.',
            'quotation.items.*.quantity.*' => 'Every line needs a quantity of at least 1.',
            'quotation.items.*.unitPrice.*' => 'Every line needs a price.',
        ]);

        if ($validator->fails()) {
            throw ValidationException::withMessages(['quotation' => 'The quotation is incomplete: '.$validator->errors()->first()]);
        }

        $lines = collect($request->input('quotation.items'))->map(function (array $item) {
            $quantity = (int) $item['quantity'];
            $price = round((float) $item['unitPrice'], 2);
            $id = preg_match('/^item-(\d+)$/', (string) ($item['id'] ?? ''), $m) ? (int) $m[1] : null;

            $unit = trim((string) ($item['unit'] ?? ''));

            return [
                'itemId' => $id,
                'section' => ($item['section'] ?? null) === DesignProposalItem::SECTION_LOGISTICS ? DesignProposalItem::SECTION_LOGISTICS : DesignProposalItem::SECTION_DECOR,
                'name' => trim((string) $item['description']),
                'unit' => ! array_key_exists('unit', $item) ? false : ($unit === '' ? null : $unit),
                'quantity' => $quantity,
                'unitPrice' => $price,
                'subtotal' => round($quantity * $price, 2),
            ];
        });

        if ($lines->contains(fn ($l) => $l['name'] === '')) {
            throw ValidationException::withMessages(['quotation' => 'The quotation is incomplete: Every line needs a description.']);
        }

        if ($lines->contains(fn ($l) => $l['subtotal'] > self::MAX_AMOUNT) || $lines->sum('subtotal') > self::MAX_AMOUNT) {
            throw ValidationException::withMessages(['quotation' => 'The quotation total is too large.']);
        }

        if (! $lines->contains('section', DesignProposalItem::SECTION_DECOR)) {
            throw ValidationException::withMessages(['quotation' => 'The quotation is incomplete: Design and decor needs at least one line.']);
        }

        // Design and decor first, then Logistics and venue, each in the order given.
        return $lines->sortBy(fn ($l, $i) => [$l['section'] === DesignProposalItem::SECTION_LOGISTICS ? 1 : 0, $i])->values()->all();
    }

    private static function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}