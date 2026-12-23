<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Services\SlaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SlaPolicyController extends Controller
{
    // GET /api/sla-policies
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => SlaPolicy::orderBy('response_time_minutes')->get(),
        ]);
    }

    // PUT /api/sla-policies/{slaPolicy} (Admin only)
    public function update(Request $request, SlaPolicy $slaPolicy): JsonResponse
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Forbidden. Only admins can configure SLA policies.'], 403);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'response_time_minutes' => ['sometimes', 'required', 'integer', 'min:5', 'max:43200'],
            'resolution_time_minutes' => ['sometimes', 'required', 'integer', 'min:15', 'max:129600'],
            'warning_threshold_percent' => ['sometimes', 'required', 'integer', 'min:50', 'max:95'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $slaPolicy->update($validated);

        return response()->json([
            'message' => 'SLA policy updated successfully.',
            'data' => $slaPolicy,
        ]);
    }

    // POST /api/sla-policies/evaluate (Admin & Technician — triggers live breach/warning check!)
    public function evaluate(Request $request, SlaService $slaService): JsonResponse
    {
        if (! in_array($request->user()->role, ['admin', 'technician'])) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $result = $slaService->evaluateOpenTickets();

        $totalWithSla = Ticket::whereNotNull('resolution_due_at')->count();
        $breached = Ticket::whereNotNull('resolution_due_at')
            ->where(function ($q) {
                $q->where('sla_resolution_breached', true)
                  ->orWhere('sla_response_breached', true);
            })->count();

        $result['compliance_rate'] = $totalWithSla > 0
            ? round((($totalWithSla - $breached) / $totalWithSla) * 100, 1)
            : 100.0;

        return response()->json([
            'message' => 'SLA evaluation completed.',
            'data' => $result,
        ]);
    }
}