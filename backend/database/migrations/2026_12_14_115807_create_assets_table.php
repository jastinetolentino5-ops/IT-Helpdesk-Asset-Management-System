<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->string('asset_tag')->unique();          // e.g., AST-0001
            $table->string('name');                         // e.g., Dell Latitude 5540
            $table->string('category');                     // e.g., Laptop, Monitor, Printer
            $table->string('brand')->nullable();            // e.g., Dell, HP, Lenovo
            $table->string('model')->nullable();            // e.g., Latitude 5540
            $table->string('serial_number')->unique()->nullable();
            $table->enum('status', ['available', 'assigned', 'in_repair', 'retired'])
                  ->default('available');
            $table->date('purchase_date')->nullable();
            $table->date('warranty_expiry')->nullable();
            $table->string('location')->nullable();         // e.g., HQ - 2nd Floor
            $table->foreignId('assigned_to')
                  ->nullable()
                  ->constrained('users')
                  ->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
    }
};