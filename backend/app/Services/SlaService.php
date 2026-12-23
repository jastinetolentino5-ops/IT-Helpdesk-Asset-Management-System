<?php

namespace App\Services;

use App\Models\SlaPolicy;
use App\Models\Ticket;
use Carbon\Carbon;

class SlaService
{
    public function __construct(private NotificationService $notifications) {}

    /**
     * Calculate SLA response & resolution deadlines for a ticket priority.
     */
    public function calculateDeadlines(string $priority, ?Carbon $from = null): array
    {
        $base = $from ? $from->copy() : now();
        $policy = SlaPolicy::where('priority', $priority)->where('is_active', true)->first();

        if (! $policy) {
            return [
                'sla_policy_id' => null,
                'response_due_at' => null,
                'resolution_due_at' => null,
            ];
        }

        return [
            'sla_policy_id' => $policy->id,
            'response_due_at' => $base->copy()->addMinutes($policy->response_time_minutes),
            'resolution_due_at' => $base->copy()->addMinutes($policy->resolution_time_minutes),
        ];
    }

    /**
     * Mark first response time (e.g., first IT staff reply or status move to in_progress).
     */
    public function recordFirstResponse(Ticket $ticket): void
    {
        if ($ticket->first_responded_at !== null) {
            return;
        }

        $now = now();
        $breached = $ticket->response_due_at !== null && $now->greaterThan($ticket->response_due_at);

        $ticket->forceFill([
            'first_responded_at' => $now,
            'sla_response_breached' => $breached,
        ])->save();
    }

    /**
     * Scan open/in-progress tickets for SLA warnings and breaches, and fire notifications once.
     */
    public function evaluateOpenTickets(): array
    {
        $now = now();
        $breachesDetected = 0;
        $warningsSent = 0;

        $activeTickets = Ticket::with('slaPolicy')
            ->whereIn('status', ['open', 'in_progress'])
            ->whereNotNull('resolution_due_at')
            ->get();

        foreach ($activeTickets as $ticket) {
            // 1. Check response breach
            if (! $ticket->first_responded_at && $ticket->response_due_at && $now->greaterThan($ticket->response_due_at) && ! $ticket->sla_response_breached) {
                $ticket->update(['sla_response_breached' => true]);
                $breachesDetected++;
                $this->notifySlaEvent($ticket, 'sla_breach', "SLA Response Breached: {$ticket->ticket_number}", "Ticket \"{$ticket->title}\" exceeded its response target.", 'danger');
            }

            // 2. Check resolution breach
            if ($now->greaterThan($ticket->resolution_due_at) && ! $ticket->sla_resolution_breached) {
                $ticket->update(['sla_resolution_breached' => true]);
                $breachesDetected++;
                $this->notifySlaEvent($ticket, 'sla_breach', "SLA Resolution Breached: {$ticket->ticket_number}", "Ticket \"{$ticket->title}\" is now overdue!", 'danger');
                continue;
            }

            // 3. Check approaching deadline warning (e.g., >= 80% elapsed)
            if (! $ticket->sla_warning_sent_at && ! $ticket->sla_resolution_breached) {
                $threshold = ($ticket->slaPolicy?->warning_threshold_percent ?? 80) / 100;
                $totalMins = max(1, $ticket->created_at->diffInMinutes($ticket->resolution_due_at));
                $elapsedMins = $ticket->created_at->diffInMinutes($now);

                if (($elapsedMins / $totalMins) >= $threshold) {
                    $ticket->update(['sla_warning_sent_at' => $now]);
                    $warningsSent++;
                    $this->notifySlaEvent($ticket, 'sla_warning', "SLA Warning: {$ticket->ticket_number}", "Ticket \"{$ticket->title}\" is approaching its SLA resolution deadline.", 'warning');
                }
            }
        }

        return [
            'checked' => $activeTickets->count(),
            'warnings_sent' => $warningsSent,
            'breaches_detected' => $breachesDetected,
        ];
    }

    private function notifySlaEvent(Ticket $ticket, string $type, string $title, string $message, string $severity): void
    {
        $link = "/tickets/{$ticket->id}";

        if ($ticket->assigned_to) {
            $this->notifications->notifyUser($ticket->assigned_to, $type, $title, $message, $link, $severity);
        } else {
            $this->notifications->notifyItStaff($type, $title, $message, $link, $severity);
        }
    }
}