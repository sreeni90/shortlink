<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('short_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            // Aliases stay reserved after deletion: rows are soft deleted and the unique index covers them.
            $table->string('alias', 40)->unique();
            $table->string('destination', 2048);
            $table->string('status', 16)->default('enabled');
            $table->string('password_hash')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason', 500)->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Idempotency key from the create form: a repeated submit returns the first link.
            $table->char('creation_key', 36)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['workspace_id', 'status']);
            $table->unique(['workspace_id', 'creation_key']);
        });

        Schema::create('daily_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('short_link_id')->constrained()->cascadeOnDelete();
            $table->date('day_utc');
            // Host only, never the path or query. An empty string is the direct bucket.
            $table->string('referrer_host', 191)->default('');
            $table->unsignedBigInteger('count')->default(0);
            $table->unique(['short_link_id', 'day_utc', 'referrer_host']);
        });

        Schema::create('abuse_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('short_link_id')->constrained()->cascadeOnDelete();
            $table->string('category', 32);
            $table->text('description');
            $table->char('submission_key', 36)->nullable()->unique();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision', 16)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['resolved_at', 'id']);
        });

        Schema::create('link_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('short_link_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 32);
            $table->unsignedInteger('revision');
            // The destination host only, so secret query parameters are never copied into the audit trail.
            $table->string('destination_host', 191)->nullable();
            $table->timestamp('at')->useCurrent();
            $table->index(['short_link_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('link_changes');
        Schema::dropIfExists('abuse_reports');
        Schema::dropIfExists('daily_visits');
        Schema::dropIfExists('short_links');
    }
};
