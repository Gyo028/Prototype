<?php

namespace App\Http\Controllers\TechnicalAdmin;

use App\Http\Controllers\Controller;
use App\Services\DatabaseBackups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Technical Admin > Backups: the database backups (newest first, 15 per page), backing up
 * now (the result shows as a toast and the list updates), and downloading a backup's zip file.
 */
class BackupController extends Controller
{
    public function __construct(private readonly DatabaseBackups $backups) {}

    public function index(Request $request): Response
    {
        return Inertia::render('technical-admin/backups', $this->backups->overview(max(1, (int) $request->query('page', 1))));
    }

    public function store(): RedirectResponse
    {
        $result = $this->backups->runNow();

        Inertia::flash('toast', ['type' => $result['ok'] ? 'success' : 'error', 'message' => $result['message']]);

        return back();
    }

    public function download(Request $request): StreamedResponse
    {
        $response = $this->backups->download((string) $request->query('path', ''));

        abort_if($response === null, 404);

        return $response;
    }
}
