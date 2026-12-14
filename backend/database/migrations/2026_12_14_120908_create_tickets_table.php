<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_number')->unique();      // e.g., TKT-0001
            $table->string('title');                        // e.g., Laptop won't connect to Wi-Fi
            $table->text('description');                    // Full details of the issue
            $table->string('category')->default('Other');   // Hardware, Software, Network, Access, Other
            $table->enum('priority', ['low', 'medium', 'high', 'urgent'])
                  ->default('medium');
            $table->enum('status', ['open', 'in_progress', 'resolved', 'closed'])
                  ->default('open');
            $table->foreignId('requester_id')
                  ->constrained('users')
                  ->cascadeOnDelete();
            $table->foreignId('assigned_to')
                  ->nullable()
                  ->constrained('users')
                  ->nullOnDelete();
            $table->foreignId('asset_id')
                  ->nullable()
                  ->constrained('assets')
                  ->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();   // Useful for dashboard charts later!
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};