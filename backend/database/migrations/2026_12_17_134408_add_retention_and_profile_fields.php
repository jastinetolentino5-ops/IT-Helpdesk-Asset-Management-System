<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add activation flag + extra profile fields to users
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->index()->after('department');
            $table->string('phone', 30)->nullable()->after('is_active');
            $table->string('job_title', 120)->nullable()->after('phone');
            $table->timestamp('last_login_at')->nullable()->after('job_title');
        });

        // Add soft deletes (deleted_at) to assets and tickets
        Schema::table('assets', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_active']);
            $table->dropColumn(['is_active', 'phone', 'job_title', 'last_login_at']);
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};