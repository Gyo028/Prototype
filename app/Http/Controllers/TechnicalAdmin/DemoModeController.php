<?php

namespace App\Http\Controllers\TechnicalAdmin;

use App\Http\Controllers\Controller;
use App\Support\DemoMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Technical Admin > Demo Mode: one switch that lifts the start-time rules for recording outcomes. */
class DemoModeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('technical-admin/demo-mode', [
            'on' => DemoMode::isOn(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $on = $request->validate(['on' => ['required', 'boolean']])['on'];

        DemoMode::set((bool) $on);

        return back()->with('success', $on ? 'Demo mode is on.' : 'Demo mode is off.');
    }
}
