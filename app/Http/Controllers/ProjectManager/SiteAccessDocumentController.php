<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\SiteAccessDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Opens a site access document (the authorization letter or the venue permit) the
 * customer uploaded for a visit at a third-party venue. Confirming the documents or
 * asking for a new upload is in OcularVisitController.
 */
class SiteAccessDocumentController extends Controller
{
    /** Opens the document (add ?download=1 to download it). */
    public function show(Request $request, Project $project, SiteAccessDocument $document): StreamedResponse
    {
        abort_unless((int) $document->project_id === (int) $project->project_id, 404);
        // A request from our team has no file yet.
        abort_unless($document->file_path !== null && Storage::exists($document->file_path), 404);

        return $request->boolean('download') || ! $document->isViewable()
            ? Storage::download($document->file_path, $document->file_name)
            : Storage::response($document->file_path, $document->file_name);
    }
}
