<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AssetController extends Controller
{
    private const ALLOWED_SORTS = ['asset_tag', 'name', 'category', 'status', 'warranty_expiry', 'created_at'];

    // GET /api/assets?search=dell&status=available&sort_by=created_at&sort_dir=desc&per_page=15
    public function index(Request $request): JsonResponse
    {
        $query = Asset::with('assignedUser:id,name,email,department');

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

        // Safe allowlisted sorting (prevents SQL injection!)
        $sortBy = in_array($request->input('sort_by'), self::ALLOWED_SORTS, true)
            ? $request->input('sort_by')
            : 'created_at';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDir);

        // Support optional ?all=1 for dropdowns, otherwise paginate cleanly
        if ($request->boolean('all')) {
            return response()->json(['data' => $query->get()]);
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    // POST /api/assets
    public function store(Request $request): JsonResponse
    {
        if (! in_array($request->user()->role, ['admin', 'technician'])) {
            return response()->json(['message' => 'Forbidden. Only IT staff can create assets.'], 403);
        }

        $validated = $request->validate([
            'asset_tag' => ['nullable', 'string', 'max:50', 'unique:assets,asset_tag'],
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

        $asset = DB::transaction(function () use ($validated) {
            // Auto-generate asset tag (AST-0004) if left blank!
            if (empty($validated['asset_tag'])) {
                $nextNum = (Asset::withTrashed()->lockForUpdate()->max('id') ?? 0) + 1;
                $validated['asset_tag'] = sprintf('AST-%04d', $nextNum);
            }

            $validated = $this->syncStatusAndAssignment($validated);

            return Asset::create($validated);
        });

        $asset->load('assignedUser:id,name,email,department');

        return response()->json([
            'message' => 'Asset created successfully.',
            'data' => $asset,
        ], 201);
    }

    // GET /api/assets/{asset}
    public function show(Request $request, Asset $asset): JsonResponse
    {
        $user = $request->user();

        $asset->load([
            'assignedUser:id,name,email,department',
            'tickets' => function ($q) use ($user) {
                // Security fix: employees only see their OWN tickets on an asset!
                if ($user->role === 'employee') {
                    $q->where('requester_id', $user->id);
                }
                $q->select('id', 'ticket_number', 'title', 'status', 'priority', 'asset_id', 'requester_id', 'created_at')
                  ->latest();
            },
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

        $validated = $this->syncStatusAndAssignment($validated, $asset);

        $asset->update($validated);
        $asset->load('assignedUser:id,name,email,department');

        return response()->json([
            'message' => 'Asset updated successfully.',
            'data' => $asset,
        ]);
    }

    // DELETE /api/assets/{asset} (Soft delete!)
    public function destroy(Request $request, Asset $asset): JsonResponse
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Forbidden. Only admins can delete assets.'], 403);
        }

        $asset->delete();

        return response()->json([
            'message' => 'Asset archived successfully.',
        ]);
    }

    /**
     * Keep asset status and assigned_to consistent at all times.
     */
    private function syncStatusAndAssignment(array $data, ?Asset $existing = null): array
    {
        $oldStatus = $existing?->status;
        $oldAssigned = $existing?->assigned_to;

        $statusChanged = isset($data['status']) && $data['status'] !== $oldStatus;
        $newStatus = $data['status'] ?? $oldStatus ?? 'available';

        $hasAssigneeKey = array_key_exists('assigned_to', $data);
        $newAssigned = $hasAssigneeKey ? $data['assigned_to'] : $oldAssigned;
        $assigneeChanged = $hasAssigneeKey && $newAssigned != $oldAssigned;

        // 1. If user explicitly CHANGED status to available or retired (without assigning someone), clear assignee
        if ($statusChanged && in_array($newStatus, ['available', 'retired'], true) && ! $assigneeChanged) {
            $data['assigned_to'] = null;
            return $data;
        }

        // 2. If assigned to someone (and not in_repair/retired), automatically mark as 'assigned'
        if (! empty($newAssigned) && ! in_array($newStatus, ['in_repair', 'retired'], true)) {
            $data['status'] = 'assigned';
            return $data;
        }

        // 3. If unassigned while status was 'assigned', automatically mark as 'available'
        if (empty($newAssigned) && $newStatus === 'assigned') {
            $data['status'] = 'available';
        }

        return $data;
    }
}