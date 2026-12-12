<?php

namespace App\Http\Controllers;

use App\Models\Work;
use App\Models\WorkStatusOption;
use Illuminate\Http\RedirectResponse;

class WorkStatusOptionController extends Controller
{
    public function destroy(WorkStatusOption $workStatusOption): RedirectResponse
    {
        $this->authorize('create', Work::class);

        $workStatusOption->delete();

        return back()->with('toast', "Status \"{$workStatusOption->name}\" removed.");
    }
}
