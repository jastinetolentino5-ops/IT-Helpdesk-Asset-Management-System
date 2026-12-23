<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'ticket_number',
    'title',
    'description',
    'category',
    'priority',
    'status',
    'requester_id',
    'assigned_to',
    'asset_id',
    'sla_policy_id',
    'response_due_at',
    'resolution_due_at',
    'first_responded_at',
    'sla_response_breached',
    'sla_resolution_breached',
    'sla_warning_sent_at',
    'is_escalated',
    'escalated_at',
    'escalation_reason',
    'resolution_notes',
    'reopened_count',
    'resolved_at',
    'closed_at',
])]
class Ticket extends Model
{
    use HasFactory, SoftDeletes;

    protected $appends = ['is_overdue', 'sla_status'];

    protected function casts(): array
    {
        return [
            'response_due_at' => 'datetime',
            'resolution_due_at' => 'datetime',
            'first_responded_at' => 'datetime',
            'sla_warning_sent_at' => 'datetime',
            'escalated_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
            'sla_response_breached' => 'boolean',
            'sla_resolution_breached' => 'boolean',
            'is_escalated' => 'boolean',
        ];
    }

    // Dynamic computed attribute: true if an active ticket passed its resolution deadline!
    public function getIsOverdueAttribute(): bool
    {
        if (in_array($this->status, ['resolved', 'closed'], true)) {
            return (bool) $this->sla_resolution_breached;
        }

        return $this->resolution_due_at !== null && now()->greaterThan($this->resolution_due_at);
    }

    // Dynamic SLA badge state: 'met', 'breached', 'warning', or 'on_track'
    public function getSlaStatusAttribute(): string
    {
        if (! $this->resolution_due_at) {
            return 'none';
        }

        if ($this->is_overdue || $this->sla_resolution_breached || $this->sla_response_breached) {
            return 'breached';
        }

        if (in_array($this->status, ['resolved', 'closed'], true)) {
            return 'met';
        }

        $totalMinutes = max(1, $this->created_at?->diffInMinutes($this->resolution_due_at) ?? 60);
        $elapsedMinutes = $this->created_at?->diffInMinutes(now()) ?? 0;

        return ($elapsedMinutes / $totalMinutes) >= 0.8 ? 'warning' : 'on_track';
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    public function slaPolicy(): BelongsTo
    {
        return $this->belongsTo(SlaPolicy::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(TicketActivity::class)->latest('created_at');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class)->latest();
    }
}