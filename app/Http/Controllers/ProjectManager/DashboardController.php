<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/** The Project Manager dashboard: the header only until the business overview is built. */
class DashboardController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('project-manager/dashboard');
    }
}
