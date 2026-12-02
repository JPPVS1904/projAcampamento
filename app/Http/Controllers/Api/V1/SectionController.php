<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Section;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SectionController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Section::orderBy('order')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'order' => ['required', 'integer', 'min:0'],
        ]);

        $section = Section::create($validated);

        return response()->json(['data' => $section], 201);
    }

    public function update(Request $request, Section $section): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'order' => ['sometimes', 'required', 'integer', 'min:0'],
        ]);

        $section->update($validated);

        return response()->json(['data' => $section->fresh()]);
    }

    public function destroy(Section $section): Response
    {
        $section->delete();

        return response()->noContent();
    }
}
