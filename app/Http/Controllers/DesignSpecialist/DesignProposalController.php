<?php

namespace App\Http\Controllers\DesignSpecialist;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProjectManager\DesignProposalController as PmDesignProposalController;
<<<<<<< HEAD
use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Backlog #23: Submit the design proposal.
 * The Design Specialist uploads the 2D design (required), optional 3D visualization / other
 * files, an optional external link, and the quotation lines. Each submit is a new version:
 *   version 1 first, then a new version each time the Project Manager or the customer returns it.
 * After submitting, the version goes to the Project Manager (backlog #24, PM side).
 */
class DesignProposalController extends Controller
{
    private const FILE_RULES = ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:20480']; // 20 MB each

    public function store(Request $request, Project $project): RedirectResponse
    {
        ProjectController::ensureAssigned($request, $project);
        $employee = ProjectController::employee($request);
        $project->load('status', 'designProposals', 'serviceRequest');

        if (! ProjectController::canSubmit($project)) {
            throw ValidationException::withMessages([
                'proposal' => 'A design cannot be submitted now: '.strtolower(ProjectController::designState($project)['label']).'.',
            ]);
        }

        $data = $request->validate([
            'design2d' => ['required', 'array', 'min:1', 'max:10'],
            'design2d.*' => self::FILE_RULES,
            'visualization3d' => ['nullable', 'array', 'max:10'],
            'visualization3d.*' => self::FILE_RULES,
            'otherFiles' => ['nullable', 'array', 'max:10'],
            'otherFiles.*' => self::FILE_RULES,
            'externalLink' => ['nullable', 'url', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.name' => ['required', 'string', 'max:150'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.unitPrice' => ['required', 'numeric', 'gt:0', 'max:'.PmDesignProposalController::MAX_AMOUNT],
        ], [
            'design2d.required' => 'Upload at least one 2D design file.',
            'design2d.min' => 'Upload at least one 2D design file.',
            '*.*.mimes' => 'Files must be PDF, JPG, PNG or WEBP.',
            '*.*.max' => 'Each file can be up to 20 MB.',
            'items.required' => 'Add at least one quotation line.',
            'items.min' => 'Add at least one quotation line.',
            'items.*.name.required' => 'Every quotation line needs an item name.',
            'items.*.quantity.*' => 'Every quotation line needs a quantity of at least 1.',
            'items.*.unitPrice.*' => 'Every quotation line needs a price.',
        ]);

        $lines = collect($data['items'])->values()->map(fn (array $item, int $i) => [
            'item_name' => trim($item['name']),
            'description' => self::clean($item['description'] ?? null),
            'quantity' => (int) $item['quantity'],
            'unit' => self::clean($item['unit'] ?? null),
            'unit_price' => round((float) $item['unitPrice'], 2),
            'subtotal' => round((int) $item['quantity'] * (float) $item['unitPrice'], 2),
            'sort_order' => $i + 1,
        ]);

        if ($lines->sum('subtotal') > PmDesignProposalController::MAX_AMOUNT) {
            throw ValidationException::withMessages(['items' => 'The quotation total is too large.']);
        }

        $version = (int) $project->designProposals->max('version_number') + 1;
        $folder = sprintf('customers/%d/projects/%d/design/v%d', $project->serviceRequest->customer_id, $project->project_id, $version);

        // Store the files first; remove them again if saving the version fails.
        $stored = [];
        foreach ([
            'design2d' => DesignProposalFile::CATEGORY_2D,
            'visualization3d' => DesignProposalFile::CATEGORY_3D,
            'otherFiles' => DesignProposalFile::CATEGORY_OTHER,
        ] as $field => $category) {
            foreach ($request->file($field, []) as $file) {
                /** @var UploadedFile $file */
                $stored[] = ['file_category' => $category, 'file_name' => $file->getClientOriginalName(), 'file_path' => $file->store($folder)];
            }
        }

        try {
            DB::transaction(function () use ($project, $employee, $version, $lines, $stored, $data) {
                $proposal = $project->designProposals()->create([
                    'design_specialist_id' => $employee->employee_id,
                    'version_number' => $version,
                    'quotation_amount' => round($lines->sum('subtotal'), 2),
                    'status' => DesignProposal::STATUS_SUBMITTED,
                    'submitted_at' => now(),
                    'external_link' => self::clean($data['externalLink'] ?? null),
                    // A new version starts every review over: Project Manager → customer.
                    'pm_review_decision' => DesignProposal::PENDING,
                    'owner_review_decision' => DesignProposal::PENDING,
                    'customer_decision' => DesignProposal::PENDING,
                ]);

                $proposal->items()->createMany($lines->all());
                $proposal->files()->createMany(array_map(fn ($f) => $f + ['is_current' => true], $stored));
            });
        } catch (\Throwable $e) {
            Storage::delete(array_column($stored, 'file_path'));
            throw $e;
        }

        return back()->with('success', "Version {$version} was submitted to the Project Manager.");
    }

    private static function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
=======
use App\Models\DesignProposalFile;
use App\Models\Project;
use App\Services\DesignSpecialistProposals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Save draft / Submit the design proposal (Design Specialist side).
 *   1. The 2D design proposal and the quotation are submitted for the Project Manager's review.
 *   2. The 3D visualization is optional: a PDF or raw file, or a Drive or OneDrive link.
 *   3. Files over 10 MB or of an unsupported type are rejected with a message.
 *   4. It cannot be submitted without the 2D design and the quotation.
 *
 * The rules themselves live in DesignSpecialistProposals.
 */
class DesignProposalController extends Controller
{
    public function save(Request $request, Project $project, DesignSpecialistProposals $proposals): RedirectResponse
    {
        $designer = ProjectController::ensureAssigned($request, $project);
        $maxKb = DesignSpecialistProposals::MAX_MB * 1024;

        // Acceptance criterion 3: size and type of the uploaded files.
        $data = $request->validate([
            'action' => ['required', 'in:draft,submit'],
            'design2d' => ['nullable', 'file', 'extensions:'.implode(',', DesignSpecialistProposals::TYPES_2D), 'max:'.$maxKb],
            'design3d' => ['nullable', 'file', 'extensions:'.implode(',', DesignSpecialistProposals::TYPES_3D), 'max:'.$maxKb],
            'remove3d' => ['nullable', 'boolean'],
            'externalLink' => ['nullable', 'url:http,https', 'max:500'],
            'designerNotes' => ['nullable', 'string', 'max:'.DesignSpecialistProposals::NOTES_MAX],
            'items' => ['nullable', 'array', 'max:'.DesignSpecialistProposals::MAX_ITEMS],
            'items.*.name' => ['nullable', 'string', 'max:150'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.unitPrice' => ['nullable', 'numeric', 'min:0', 'max:'.PmDesignProposalController::MAX_AMOUNT],
        ], [
            'design2d.extensions' => 'The 2D design must be a PDF, JPG, PNG or DOCX file.',
            'design2d.max' => 'The 2D design must be '.DesignSpecialistProposals::MAX_MB.' MB or smaller.',
            'design2d.uploaded' => 'The 2D design must be '.DesignSpecialistProposals::MAX_MB.' MB or smaller.',
            'design3d.extensions' => 'The 3D visualization must be a PDF, an image or a supported 3D file ('.implode(', ', DesignSpecialistProposals::TYPES_3D).').',
            'design3d.max' => 'The 3D visualization must be '.DesignSpecialistProposals::MAX_MB.' MB or smaller. For a bigger file, add a Drive or OneDrive link instead.',
            'design3d.uploaded' => 'The 3D visualization must be '.DesignSpecialistProposals::MAX_MB.' MB or smaller. For a bigger file, add a Drive or OneDrive link instead.',
            'externalLink.url' => 'Enter a full link, starting with https://',
            'designerNotes.max' => 'The note can be up to '.DesignSpecialistProposals::NOTES_MAX.' characters.',
            'items.max' => 'The quotation can have up to '.DesignSpecialistProposals::MAX_ITEMS.' lines.',
            'items.*.name.max' => 'An item name can be up to 150 characters.',
            'items.*.quantity.*' => 'Every quantity must be a whole number of at least 1.',
            'items.*.unit.max' => 'A unit can be up to 20 characters (for example: set, pc).',
            'items.*.unitPrice.*' => 'Every price must be a number.',
        ]);

        $proposals->save(
            $project,
            $designer,
            $data,
            $request->file('design2d'),
            $request->file('design3d'),
            $data['action'] === 'submit',
        );

        return back();
    }

    /** Opens a design proposal file of this project (?download=1 to download it). */
    public function file(Request $request, Project $project, DesignProposalFile $file): StreamedResponse
    {
        ProjectController::ensureAssigned($request, $project);
        $file->loadMissing('proposal');
        abort_unless((int) $file->proposal->project_id === (int) $project->project_id, 404);
        abort_unless(Storage::exists($file->file_path), 404);

        return $request->boolean('download') || ! $file->isViewable()
            ? Storage::download($file->file_path, $file->file_name)
            : Storage::response($file->file_path, $file->file_name);
    }
}
>>>>>>> 6e7726949847dd7ceaaebb88dfb950450ce110d3
