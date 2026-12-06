<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/** Placeholder page for modules scheduled in later build phases. */
class ComingSoonController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('coming-soon', [
            'title' => $request->route()->defaults['title'] ?? 'This module',
            'phase' => $request->route()->defaults['phase'] ?? null,
        ]);
    }
}
