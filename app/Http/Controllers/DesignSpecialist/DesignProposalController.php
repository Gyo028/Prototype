<?php

namespace App\Http\Controllers\DesignSpecialist;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProjectManager\DesignProposalController as PmDesignProposalController;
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
