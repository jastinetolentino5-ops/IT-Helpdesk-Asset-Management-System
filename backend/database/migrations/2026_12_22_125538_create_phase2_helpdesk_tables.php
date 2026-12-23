<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Configurable SLA targets per priority
        Schema::create('sla_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('priority', 20)->unique(); // low, medium, high, urgent
            $table->unsignedInteger('response_time_minutes');
            $table->unsignedInteger('resolution_time_minutes');
            $table->unsignedTinyInteger('warning_threshold_percent')->default(80);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 2. Add SLA tracking, escalation, reopen, and resolution notes to tickets
        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('sla_policy_id')
                ->nullable()
                ->after('asset_id')
                ->constrained('sla_policies')
                ->nullOnDelete();
            $table->timestamp('response_due_at')->nullable()->index()->after('sla_policy_id');
            $table->timestamp('resolution_due_at')->nullable()->index()->after('response_due_at');
            $table->timestamp('first_responded_at')->nullable()->after('resolution_due_at');
            $table->boolean('sla_response_breached')->default(false)->after('first_responded_at');
            $table->boolean('sla_resolution_breached')->default(false)->after('sla_response_breached');
            $table->timestamp('sla_warning_sent_at')->nullable()->after('sla_resolution_breached');
            $table->boolean('is_escalated')->default(false)->index()->after('sla_warning_sent_at');
            $table->timestamp('escalated_at')->nullable()->after('is_escalated');
            $table->text('escalation_reason')->nullable()->after('escalated_at');
            $table->text('resolution_notes')->nullable()->after('escalation_reason');
            $table->unsignedSmallInteger('reopened_count')->default(0)->after('resolution_notes');
            $table->timestamp('closed_at')->nullable()->after('resolved_at');
        });

        // 3. Complete audit trail of every event on a ticket
        Schema::create('ticket_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 60)->index(); // created, status_changed, assigned, escalated, reopened, resolved, etc.
            $table->text('description');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        // 4. Secure file attachments on tickets
        Schema::create('ticket_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_name');
            $table->string('stored_path');
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->timestamps();
        });

        // 5. In-app Notification Center
        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 60)->index();
            $table->string('title');
            $table->text('message');
            $table->string('link')->nullable();
            $table->string('severity', 20)->default('info'); // info, success, warning, danger
            $table->timestamp('read_at')->nullable()->index();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_notifications');
        Schema::dropIfExists('ticket_attachments');
        Schema::dropIfExists('ticket_activities');

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sla_policy_id');
            $table->dropColumn([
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
                'closed_at',
            ]);
        });

        Schema::dropIfExists('sla_policies');
    }
};