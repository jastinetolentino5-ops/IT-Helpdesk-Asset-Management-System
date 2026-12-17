<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    // GET /api/dashboard
    public function stats(Request $request): JsonResponse
    {
        $user = $request->user();

        // Scope tickets for regular employees so they only see their own stats
        $ticketBase = Ticket::query();
        if ($user->role === 'employee') {
            $ticketBase->where('requester_id', $user->id);
        }

        // 1. Top summary cards
        $summary = [
            'total_assets' => Asset::count(),
            'available_assets' => Asset::where('status', 'available')->count(),
            'assigned_assets' => Asset::where('status', 'assigned')->count(),
            'in_repair_assets' => Asset::where('status', 'in_repair')->count(),
            'total_tickets' => (clone $ticketBase)->count(),
            'open_tickets' => (clone $ticketBase)->where('status', 'open')->count(),
            'in_progress_tickets' => (clone $ticketBase)->where('status', 'in_progress')->count(),
            'resolved_tickets' => (clone $ticketBase)->whereIn('status', ['resolved', 'closed'])->count(),
        ];

        // 2. Charts data (formatted as { name, value } for Recharts!)
        $ticketsByStatus = (clone $ticketBase)
            ->select('status as name', DB::raw('COUNT(*) as value'))
            ->groupBy('status')
            ->get();

        $ticketsByPriority = (clone $ticketBase)
            ->select('priority as name', DB::raw('COUNT(*) as value'))
            ->groupBy('priority')
            ->get();

        $assetsByCategory = Asset::select('category as name', DB::raw('COUNT(*) as value'))
            ->groupBy('category')
            ->get();

        $assetsByStatus = Asset::select('status as name', DB::raw('COUNT(*) as value'))
            ->groupBy('status')
            ->get();

        // 3. Latest 5 tickets for the dashboard table
        $recentTickets = (clone $ticketBase)
            ->with(['requester:id,name', 'assignee:id,name', 'asset:id,asset_tag,name'])
            ->latest()
            ->take(5)
            ->get();

        return response()->json([
            'summary' => $summary,
            'tickets_by_status' => $ticketsByStatus,
            'tickets_by_priority' => $ticketsByPriority,
            'assets_by_category' => $assetsByCategory,
            'assets_by_status' => $assetsByStatus,
            'recent_tickets' => $recentTickets,
        ]);
    }

    // GET /api/users (for assignment dropdowns in React)
    public function users(Request $request): JsonResponse
    {
        $query = User::select('id', 'name', 'email', 'role', 'department')
            ->orderBy('name');

        // Optional filter: /api/users?role=technician
        if ($request->filled('role')) {
            $query->where('role', $request->string('role'));
        }

        return response()->json([
            'data' => $query->get(),
        ]);
    }
}