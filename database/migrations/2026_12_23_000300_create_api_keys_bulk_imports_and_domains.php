<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            // The key acts with its creator's rights, checked again on every request.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            // The first characters after the slk_ marker, shown so people can tell keys apart.
            $table->string('prefix', 16);
            // SHA-256 of the whole key. The key itself is shown once and never stored.
            $table->char('token_hash', 64)->unique();
            $table->json('scopes');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'revoked_at']);
        });

        Schema::create('link_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('hostname', 191);
            $table->char('verification_token', 32);
            // Set only while verified. Its unique index lets one workspace at a time serve a host,
            // however many workspaces have claimed it and are still waiting.
            $table->string('verified_hostname', 191)->nullable()->unique();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->unsignedTinyInteger('failed_checks')->default(0);
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason', 500)->nullable();
            $table->foreignId('suspended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['workspace_id', 'hostname']);
            $table->index('hostname');
        });

        Schema::table('short_links', function (Blueprint $table) {
            // Fixed when the link is created, so the printed address never changes.
            $table->foreignId('link_domain_id')->nullable()->after('workspace_id')->constrained('link_domains')->nullOnDelete();
        });

        Schema::create('bulk_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // From the upload form: sending the same form twice returns the first result.
            $table->char('import_key', 36);
            $table->string('filename', 191);
            $table->unsignedInteger('total_rows');
            $table->unsignedInteger('created_count');
            $table->unsignedInteger('failed_count');
            // One entry per data row: line, alias, address or the reason it was refused.
            $table->longText('results');
            $table->timestamps();
            $table->unique(['workspace_id', 'import_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_imports');
        Schema::table('short_links', function (Blueprint $table) {
            $table->dropConstrainedForeignId('link_domain_id');
        });
        Schema::dropIfExists('link_domains');
        Schema::dropIfExists('api_keys');
    }
};
