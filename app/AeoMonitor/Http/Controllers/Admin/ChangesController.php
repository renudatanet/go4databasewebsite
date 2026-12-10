<?php

namespace App\AeoMonitor\Http\Controllers\Admin;

use App\AeoMonitor\Models\Change;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** What changed on the site between runs: titles, descriptions, canonicals, robots, H1s, schema, share images. */
final class ChangesController
{
    public function index(Request $request): View
    {
        $path = is_string($value = $request->query('path')) ? trim($value) : '';

        return view('aeo-monitor::admin.changes', [
            'changes' => Change::when($path !== '', fn ($q) => $q->where('path', 'like', '%' . addcslashes($path, '%_\\') . '%'))
                ->latest('created_at')->orderBy('path')->paginate(50)->withQueryString(),
            'path' => $path,
        ]);
    }
}
