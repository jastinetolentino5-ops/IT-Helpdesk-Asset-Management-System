<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AssetController extends Controller
{
    // GET /api/assets?search=dell&status=available
    public function index(Request $request): JsonResponse
    {
        $query = Asset::with('assignedUser:id,name,email,department')
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->string('category'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($q) use ($search) {
                $q->where('asset_tag', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('brand', 'like', "%{$search}%")
                  ->orWhere('model', 'like', "%{$search}%")
                  ->orWhere('serial_number', 'like', "%{$search}%");
            });
        }

        return response()->json([
            'data' => $query->get(),
        ]);
    }

    // POST /api/assets
    public function store(Request $request): JsonResponse
    {
        if (! in_array($request->user()->role, ['admin', 'technician'])) {
            return response()->json(['message' => 'Forbidden. Only IT staff can create assets.'], 403);
        }

        $validated = $request->validate([
            'asset_tag' => ['required', 'string', 'max:50', 'unique:assets,asset_tag'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:100'],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100', 'unique:assets,serial_number'],
            'status' => ['sometimes', Rule::in(['available', 'assigned', 'in_repair', 'retired'])],
            'purchase_date' => ['nullable', 'date'],
            'warranty_expiry' => ['nullable', 'date'],
            'location' => ['nullable', 'string', 'max:255'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'notes' => ['nullable', 'string'],
        ]);

        if (! empty($validated['assigned_to']) && empty($validated['status'])) {
            $validated['status'] = 'assigned';
        }

        $asset = Asset::create($validated);
        $asset->load('assignedUser:id,name,email,department');

        return response()->json([
            'message' => 'Asset created successfully.',
            'data' => $asset,
        ], 201);
    }

    // GET /api/assets/{asset}
    public function show(Asset $asset): JsonResponse
    {
        $asset->load([
            'assignedUser:id,name,email,department',
            'tickets:id,ticket_number,title,status,priority,asset_id,created_at',
        ]);

        return response()->json([
            'data' => $asset,
        ]);
    }

    // PUT /api/assets/{asset}
    public function update(Request $request, Asset $asset): JsonResponse
    {
        if (! in_array($request->user()->role, ['admin', 'technician'])) {
            return response()->json(['message' => 'Forbidden. Only IT staff can update assets.'], 403);
        }

        $validated = $request->validate([
            'asset_tag' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('assets', 'asset_tag')->ignore($asset->id)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'category' => ['sometimes', 'required', 'string', 'max:100'],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100', Rule::unique('assets', 'serial_number')->ignore($asset->id)],
            'status' => ['sometimes', Rule::in(['available', 'assigned', 'in_repair', 'retired'])],
            'purchase_date' => ['nullable', 'date'],
            'warranty_expiry' => ['nullable', 'date'],
            'location' => ['nullable', 'string', 'max:255'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'notes' => ['nullable', 'string'],
        ]);

        $asset->update($validated);
        $asset->load('assignedUser:id,name,email,department');

        return response()->json([
            'message' => 'Asset updated successfully.',
            'data' => $asset,
        ]);
    }

    // DELETE /api/assets/{asset}
    public function destroy(Request $request, Asset $asset): JsonResponse
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Forbidden. Only admins can delete assets.'], 403);
        }

        $asset->delete();

        return response()->json([
            'message' => 'Asset deleted successfully.',
        ]);
    }
}