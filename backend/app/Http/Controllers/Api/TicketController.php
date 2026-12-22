<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TicketController extends Controller
{
    private const ALLOWED_SORTS = ['ticket_number', 'title', 'category', 'priority', 'status', 'created_at', 'updated_at'];

    // GET /api/tickets?status=open&priority=high&category=Hardware&search=wifi&sort_by=created_at&sort_dir=desc&per_page=15
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Ticket::with([
            'requester:id,name,email,department',
            'assignee:id,name,email',
            'asset:id,asset_tag,name,category',
        ])->withCount('comments');

        if ($user->role === 'employee') {
            $query->where('requester_id', $user->id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->string('priority'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->string('category'));
        }

        if ($request->filled('assigned_to') && $user->role !== 'employee') {
            $query->where('assigned_to', $request->integer('assigned_to'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($q) use ($search) {
                $q->where('ticket_number', 'like', "%{$search}%")
                  ->orWhere('title', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $sortBy = in_array($request->input('sort_by'), self::ALLOWED_SORTS, true)
            ? $request->input('sort_by')
            : 'created_at';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDir);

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

    // POST /api/tickets
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'category' => ['sometimes', 'string', 'max:100'],
            'priority' => ['sometimes', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'asset_id' => ['nullable', 'exists:assets,id'],
            'assigned_to' => ['nullable', 'exists:users,id'],
        ]);

        // Only admin/technician can pre-assign a technician when creating
        $assignedTo = in_array($request->user()->role, ['admin', 'technician'])
            ? ($validated['assigned_to'] ?? null)
            : null;

        // Transaction + lockForUpdate + withTrashed prevents duplicate ticket numbers!
        $ticket = DB::transaction(function () use ($validated, $request, $assignedTo) {
            $nextNumber = (Ticket::withTrashed()->lockForUpdate()->max('id') ?? 0) + 1;
            $ticketNumber = sprintf('TKT-%04d', $nextNumber);

            return Ticket::create([
                'ticket_number' => $ticketNumber,
                'title' => $validated['title'],
                'description' => $validated['description'],
                'category' => $validated['category'] ?? 'Other',
                'priority' => $validated['priority'] ?? 'medium',
                'status' => 'open',
                'requester_id' => $request->user()->id,
                'assigned_to' => $assignedTo,
                'asset_id' => $validated['asset_id'] ?? null,
            ]);
        });

        $ticket->load([
            'requester:id,name,email,department',
            'assignee:id,name,email',
            'asset:id,asset_tag,name,category',
        ]);

        return response()->json([
            'message' => 'Ticket created successfully.',
            'data' => $ticket,
        ], 201);
    }

    // GET /api/tickets/{ticket}
    public function show(Request $request, Ticket $ticket): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'employee' && $ticket->requester_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $ticket->load([
            'requester:id,name,email,department',
            'assignee:id,name,email',
            'asset:id,asset_tag,name,category,status',
            'comments' => function ($query) use ($user) {
                if ($user->role === 'employee') {
                    $query->where('is_internal', false);
                }
                $query->with('user:id,name,role')->oldest();
            },
        ]);

        return response()->json([
            'data' => $ticket,
        ]);
    }

    // PUT /api/tickets/{ticket}
    public function update(Request $request, Ticket $ticket): JsonResponse
    {
        $user = $request->user();

        if (! in_array($user->role, ['admin', 'technician'])) {
            return response()->json(['message' => 'Forbidden. Only IT staff can update tickets.'], 403);
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'required', 'string'],
            'category' => ['sometimes', 'string', 'max:100'],
            'priority' => ['sometimes', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'resolved', 'closed'])],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'asset_id' => ['nullable', 'exists:assets,id'],
        ]);

        if (isset($validated['status'])) {
            if ($validated['status'] === 'resolved' && ! $ticket->resolved_at) {
                $validated['resolved_at'] = now();
            } elseif (in_array($validated['status'], ['open', 'in_progress'])) {
                $validated['resolved_at'] = null;
            }
        }

        $ticket->update($validated);
        $ticket->load([
            'requester:id,name,email,department',
            'assignee:id,name,email',
            'asset:id,asset_tag,name,category',
        ]);

        return response()->json([
            'message' => 'Ticket updated successfully.',
            'data' => $ticket,
        ]);
    }

    // DELETE /api/tickets/{ticket} (Soft delete!)
    public function destroy(Request $request, Ticket $ticket): JsonResponse
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Forbidden. Only admins can delete tickets.'], 403);
        }

        $ticket->delete();

        return response()->json([
            'message' => 'Ticket archived successfully.',
        ]);
    }

    // POST /api/tickets/{ticket}/comments
    public function addComment(Request $request, Ticket $ticket): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'employee' && $ticket->requester_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'comment' => ['required', 'string'],
            'is_internal' => ['sometimes', 'boolean'],
        ]);

        $isInternal = in_array($user->role, ['admin', 'technician'])
            ? ($validated['is_internal'] ?? false)
            : false;

        $comment = $ticket->comments()->create([
            'user_id' => $user->id,
            'comment' => $validated['comment'],
            'is_internal' => $isInternal,
        ]);

        $comment->load('user:id,name,role');

        return response()->json([
            'message' => 'Comment added successfully.',
            'data' => $comment,
        ], 201);
    }
}