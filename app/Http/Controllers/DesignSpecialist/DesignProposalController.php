<?php

namespace App\Http\Controllers\DesignSpecialist;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProjectManager\DesignProposalController as PmDesignProposalController;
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