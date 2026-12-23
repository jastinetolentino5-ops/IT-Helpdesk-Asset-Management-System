<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\SlaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller
{
    private const ALLOWED_SORTS = ['ticket_number', 'title', 'category', 'priority', 'status', 'resolution_due_at', 'created_at', 'updated_at'];

    public function __construct(
        private SlaService $slaService,
        private NotificationService $notifications
    ) {}

    // GET /api/tickets?status=open&priority=high&overdue=1&escalated=1&search=wifi
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Ticket::with([
            'requester:id,name,email,department',
            'assignee:id,name,email',
            'asset:id,asset_tag,name,category',
        ])->withCount(['comments', 'attachments']);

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

        if ($request->boolean('escalated')) {
            $query->where('is_escalated', true);
        }

        if ($request->boolean('overdue')) {
            $query->whereIn('status', ['open', 'in_progress'])
                ->whereNotNull('resolution_due_at')
                ->where('resolution_due_at', '<', now());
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

        $actor = $request->user();
        $priority = $validated['priority'] ?? 'medium';
        $assignedTo = in_array($actor->role, ['admin', 'technician'])
            ? ($validated['assigned_to'] ?? null)
            : null;

        $ticket = DB::transaction(function () use ($validated, $actor, $priority, $assignedTo) {
            $nextNumber = (Ticket::withTrashed()->lockForUpdate()->max('id') ?? 0) + 1;
            $ticketNumber = sprintf('TKT-%04d', $nextNumber);
            $deadlines = $this->slaService->calculateDeadlines($priority);

            $ticket = Ticket::create([
                'ticket_number' => $ticketNumber,
                'title' => $validated['title'],
                'description' => $validated['description'],
                'category' => $validated['category'] ?? 'Other',
                'priority' => $priority,
                'status' => 'open',
                'requester_id' => $actor->id,
                'assigned_to' => $assignedTo,
                'asset_id' => $validated['asset_id'] ?? null,
                ...$deadlines,
            ]);

            $this->logActivity($ticket, $actor->id, 'created', "{$actor->name} submitted ticket {$ticket->ticket_number} ({$priority} priority).");

            return $ticket;
        });

        // Notify IT staff about the new ticket (and specific technician if pre-assigned)
        $this->notifications->notifyItStaff(
            'ticket_created',
            "New Ticket: {$ticket->ticket_number}",
            "{$actor->name} submitted: {$ticket->title}",
            "/tickets/{$ticket->id}",
            $priority === 'urgent' ? 'danger' : 'info',
            $actor->id
        );

        if ($ticket->assigned_to && $ticket->assigned_to !== $actor->id) {
            $this->notifications->notifyUser(
                $ticket->assigned_to,
                'ticket_assigned',
                "Ticket Assigned: {$ticket->ticket_number}",
                "You have been assigned to \"{$ticket->title}\".",
                "/tickets/{$ticket->id}",
                'info'
            );
        }

        $ticket->load([
            'requester:id,name,email,department',
            'assignee:id,name,email',
            'asset:id,asset_tag,name,category',
            'slaPolicy',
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
            'slaPolicy',
            'attachments.user:id,name,role',
            'activities' => function ($query) use ($user) {
                if ($user->role === 'employee') {
                    $query->where('action', '!=', 'internal_note');
                }
                $query->with('user:id,name,role');
            },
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
        $actor = $request->user();

        if (! in_array($actor->role, ['admin', 'technician'])) {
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
            'resolution_notes' => ['nullable', 'string'],
        ]);

        $oldStatus = $ticket->status;
        $oldPriority = $ticket->priority;
        $oldAssignee = $ticket->assigned_to;

        // Recalculate SLA deadlines if priority changed
        if (isset($validated['priority']) && $validated['priority'] !== $oldPriority) {
            $validated = array_merge($validated, $this->slaService->calculateDeadlines($validated['priority'], $ticket->created_at));
        }

        // Handle status timestamps & SLA resolution breach check
        if (isset($validated['status'])) {
            if ($validated['status'] === 'resolved' && ! $ticket->resolved_at) {
                $validated['resolved_at'] = now();
                if ($ticket->resolution_due_at && now()->greaterThan($ticket->resolution_due_at)) {
                    $validated['sla_resolution_breached'] = true;
                }
            } elseif ($validated['status'] === 'closed') {
                $validated['closed_at'] = now();
                if (! $ticket->resolved_at) {
                    $validated['resolved_at'] = now();
                }
            } elseif (in_array($validated['status'], ['open', 'in_progress'])) {
                $validated['resolved_at'] = null;
                $validated['closed_at'] = null;
            }
        }

        $ticket->update($validated);

        // Moving to in_progress counts as IT first response for SLA
        if ($ticket->status === 'in_progress' && $oldStatus !== 'in_progress') {
            $this->slaService->recordFirstResponse($ticket);
        }

        // Record activity logs & notifications for each meaningful change
        if (isset($validated['status']) && $validated['status'] !== $oldStatus) {
            $this->logActivity($ticket, $actor->id, 'status_changed', "{$actor->name} changed status from {$oldStatus} to {$validated['status']}.");

            if ($ticket->requester_id !== $actor->id) {
                $this->notifications->notifyUser(
                    $ticket->requester_id,
                    'ticket_status_updated',
                    "Ticket {$ticket->ticket_number} Updated",
                    "Status changed to " . str_replace('_', ' ', $validated['status']) . ".",
                    "/tickets/{$ticket->id}",
                    $validated['status'] === 'resolved' ? 'success' : 'info'
                );
            }
        }

        if (isset($validated['priority']) && $validated['priority'] !== $oldPriority) {
            $this->logActivity($ticket, $actor->id, 'priority_changed', "{$actor->name} changed priority from {$oldPriority} to {$validated['priority']}.");
        }

        if (array_key_exists('assigned_to', $validated) && $validated['assigned_to'] != $oldAssignee) {
            $assigneeName = $validated['assigned_to']
                ? (User::find($validated['assigned_to'])?->name ?? 'Technician')
                : 'Unassigned';
            $this->logActivity($ticket, $actor->id, 'assigned', "{$actor->name} assigned ticket to {$assigneeName}.");

            if ($validated['assigned_to'] && $validated['assigned_to'] != $actor->id) {
                $this->notifications->notifyUser(
                    (int) $validated['assigned_to'],
                    'ticket_assigned',
                    "Ticket Assigned: {$ticket->ticket_number}",
                    "{$actor->name} assigned you to \"{$ticket->title}\".",
                    "/tickets/{$ticket->id}",
                    'info'
                );
            }
        }

        return $this->show($request, $ticket->fresh());
    }

    // POST /api/tickets/{ticket}/resolve (IT staff resolves with required resolution notes)
    public function resolve(Request $request, Ticket $ticket): JsonResponse
    {
        $actor = $request->user();
        if (! in_array($actor->role, ['admin', 'technician'])) {
            return response()->json(['message' => 'Forbidden. Only IT staff can resolve tickets.'], 403);
        }

        $validated = $request->validate([
            'resolution_notes' => ['required', 'string', 'min:5'],
        ]);

        $this->slaService->recordFirstResponse($ticket);

        $now = now();
        $breached = $ticket->resolution_due_at !== null && $now->greaterThan($ticket->resolution_due_at);

        $ticket->update([
            'status' => 'resolved',
            'resolution_notes' => $validated['resolution_notes'],
            'resolved_at' => $now,
            'sla_resolution_breached' => $ticket->sla_resolution_breached || $breached,
        ]);

        $this->logActivity($ticket, $actor->id, 'resolved', "{$actor->name} resolved the ticket: {$validated['resolution_notes']}");

        if ($ticket->requester_id !== $actor->id) {
            $this->notifications->notifyUser(
                $ticket->requester_id,
                'ticket_resolved',
                "Ticket Resolved: {$ticket->ticket_number}",
                "{$actor->name} marked your ticket as resolved.",
                "/tickets/{$ticket->id}",
                'success'
            );
        }

        return $this->show($request, $ticket->fresh());
    }

    // POST /api/tickets/{ticket}/reopen (Requester or IT staff can reopen a resolved/closed ticket)
    public function reopen(Request $request, Ticket $ticket): JsonResponse
    {
        $actor = $request->user();

        if ($actor->role === 'employee' && $ticket->requester_id !== $actor->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if (! in_array($ticket->status, ['resolved', 'closed'], true)) {
            return response()->json(['message' => 'Only resolved or closed tickets can be reopened.'], 422);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5'],
        ]);

        $ticket->update([
            'status' => 'open',
            'resolved_at' => null,
            'closed_at' => null,
            'reopened_count' => $ticket->reopened_count + 1,
        ]);

        $this->logActivity($ticket, $actor->id, 'reopened', "{$actor->name} reopened the ticket: {$validated['reason']}");

        if ($ticket->assigned_to && $ticket->assigned_to !== $actor->id) {
            $this->notifications->notifyUser(
                $ticket->assigned_to,
                'ticket_reopened',
                "Ticket Reopened: {$ticket->ticket_number}",
                "{$actor->name} reopened \"{$ticket->title}\".",
                "/tickets/{$ticket->id}",
                'warning'
            );
        } else {
            $this->notifications->notifyItStaff(
                'ticket_reopened',
                "Ticket Reopened: {$ticket->ticket_number}",
                "{$actor->name} reopened \"{$ticket->title}\".",
                "/tickets/{$ticket->id}",
                'warning',
                $actor->id
            );
        }

        return $this->show($request, $ticket->fresh());
    }

    // POST /api/tickets/{ticket}/escalate (IT staff escalates ticket to urgent + notifies admins)
    public function escalate(Request $request, Ticket $ticket): JsonResponse
    {
        $actor = $request->user();
        if (! in_array($actor->role, ['admin', 'technician'])) {
            return response()->json(['message' => 'Forbidden. Only IT staff can escalate tickets.'], 403);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5'],
        ]);

        $deadlines = $this->slaService->calculateDeadlines('urgent', $ticket->created_at);

        $ticket->update([
            'is_escalated' => true,
            'escalated_at' => now(),
            'escalation_reason' => $validated['reason'],
            'priority' => 'urgent',
            ...$deadlines,
        ]);

        $this->logActivity($ticket, $actor->id, 'escalated', "{$actor->name} escalated ticket to URGENT: {$validated['reason']}");

        $this->notifications->notifyItStaff(
            'ticket_escalated',
            "Ticket Escalated: {$ticket->ticket_number}",
            "{$actor->name} escalated \"{$ticket->title}\": {$validated['reason']}",
            "/tickets/{$ticket->id}",
            'danger',
            $actor->id
        );

        return $this->show($request, $ticket->fresh());
    }

    // DELETE /api/tickets/{ticket} (Soft delete!)
    public function destroy(Request $request, Ticket $ticket): JsonResponse
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Forbidden. Only admins can archive tickets.'], 403);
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

        $isStaff = in_array($user->role, ['admin', 'technician']);
        $isInternal = $isStaff ? ($validated['is_internal'] ?? false) : false;

        $comment = $ticket->comments()->create([
            'user_id' => $user->id,
            'comment' => $validated['comment'],
            'is_internal' => $isInternal,
        ]);

        // First public reply by IT staff satisfies SLA response time!
        if ($isStaff && ! $isInternal) {
            $this->slaService->recordFirstResponse($ticket);
        }

        $this->logActivity(
            $ticket,
            $user->id,
            $isInternal ? 'internal_note' : 'commented',
            $isInternal ? "{$user->name} added an internal IT note." : "{$user->name} posted a reply."
        );

        // Notify the other party (never notify employees about internal IT notes!)
        if (! $isInternal) {
            if ($isStaff && $ticket->requester_id !== $user->id) {
                $this->notifications->notifyUser(
                    $ticket->requester_id,
                    'ticket_comment',
                    "New Reply on {$ticket->ticket_number}",
                    "{$user->name} replied to your ticket.",
                    "/tickets/{$ticket->id}",
                    'info'
                );
            } elseif (! $isStaff && $ticket->assigned_to) {
                $this->notifications->notifyUser(
                    $ticket->assigned_to,
                    'ticket_comment',
                    "Employee Replied on {$ticket->ticket_number}",
                    "{$user->name} commented on \"{$ticket->title}\".",
                    "/tickets/{$ticket->id}",
                    'info'
                );
            }
        }

        $comment->load('user:id,name,role');

        return response()->json([
            'message' => 'Comment added successfully.',
            'data' => $comment,
        ], 201);
    }

    // POST /api/tickets/{ticket}/attachments
    public function uploadAttachment(Request $request, Ticket $ticket): JsonResponse
    {
        $user = $request->user();
        if ($user->role === 'employee' && $ticket->requester_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $request->validate([
            'file' => [
                'required',
                'file',
                'max:5120', // 5 MB max
                'mimes:jpg,jpeg,png,gif,webp,pdf,txt,csv,doc,docx,xls,xlsx,log',
            ],
        ]);

        $file = $request->file('file');
        // Stored on PRIVATE 'local' disk (storage/app/private) — requires auth to download!
        $path = $file->store("ticket-attachments/{$ticket->id}", 'local');

        $attachment = $ticket->attachments()->create([
            'user_id' => $user->id,
            'original_name' => $file->getClientOriginalName(),
            'stored_path' => $path,
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => $file->getSize(),
        ]);

        $this->logActivity($ticket, $user->id, 'attachment_added', "{$user->name} attached file \"{$attachment->original_name}\".");

        $attachment->load('user:id,name,role');

        return response()->json([
            'message' => 'File uploaded successfully.',
            'data' => $attachment,
        ], 201);
    }

    // GET /api/tickets/{ticket}/attachments/{attachment}
    public function downloadAttachment(Request $request, Ticket $ticket, TicketAttachment $attachment): StreamedResponse|JsonResponse
    {
        $user = $request->user();
        if ($attachment->ticket_id !== $ticket->id) {
            return response()->json(['message' => 'Attachment not found on this ticket.'], 404);
        }
        if ($user->role === 'employee' && $ticket->requester_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (! Storage::disk('local')->exists($attachment->stored_path)) {
            return response()->json(['message' => 'File no longer exists on server.'], 404);
        }

        return Storage::disk('local')->download($attachment->stored_path, $attachment->original_name);
    }

    // DELETE /api/tickets/{ticket}/attachments/{attachment}
    public function deleteAttachment(Request $request, Ticket $ticket, TicketAttachment $attachment): JsonResponse
    {
        $user = $request->user();
        if ($attachment->ticket_id !== $ticket->id) {
            return response()->json(['message' => 'Attachment not found.'], 404);
        }
        if ($user->role !== 'admin' && $attachment->user_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        Storage::disk('local')->delete($attachment->stored_path);
        $name = $attachment->original_name;
        $attachment->delete();

        $this->logActivity($ticket, $user->id, 'attachment_removed', "{$user->name} removed attachment \"{$name}\".");

        return response()->json(['message' => 'Attachment removed.']);
    }

    private function logActivity(Ticket $ticket, ?int $userId, string $action, string $description, ?array $metadata = null): void
    {
        $ticket->activities()->create([
            'user_id' => $userId,
            'action' => $action,
            'description' => $description,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }
}