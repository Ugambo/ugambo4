<?php

namespace App\Http\Controllers\Records;

use App\Http\Controllers\Controller;
use App\Services\Records\GlobalSearch;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** One search across the e-Office, each module through its own access rules. */
class SearchController extends Controller
{
    public function index(Request $request, GlobalSearch $search): View
    {
        $user = $request->user();
        $labels = $search->labels($user);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'in' => ['nullable', 'string', 'in:'.implode(',', array_keys($labels))],
        ]);
        $term = trim((string) ($data['q'] ?? ''));
        $groups = $term !== '' ? $search->search($user, $term, $data['in'] ?? null) : [];

        if ($term !== '') {
            activity('search')->causedBy($user)->event('searched')
                ->withProperties(['q' => $term, 'in' => $data['in'] ?? null, 'found' => array_sum(array_column($groups, 'count'))])->log('Searched');
        }

        return view('search.index', [
            'term' => $term, 'in' => $data['in'] ?? null, 'labels' => $labels, 'groups' => $groups,
            'tooShort' => $term !== '' && GlobalSearch::words($term) === [],
        ]);
    }
}
