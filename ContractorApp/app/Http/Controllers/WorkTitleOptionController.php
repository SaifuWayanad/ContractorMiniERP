<?php

namespace App\Http\Controllers;

use App\Models\WorkTitleOption;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkTitleOptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', \App\Models\Work::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
        ]);

        $option = WorkTitleOption::firstOrCreate(
            ['contractor_id' => $request->user()->contractor_id, 'name' => trim($validated['name'])],
            []
        );

        return response()->json(['id' => $option->id, 'name' => $option->name]);
    }

    public function destroy(Request $request, WorkTitleOption $workTitleOption): JsonResponse
    {
        $this->authorize('create', \App\Models\Work::class);

        $workTitleOption->delete();

        return response()->json(['ok' => true]);
    }
}
