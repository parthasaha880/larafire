<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IP lists keep their past: deleting an entry only soft-deletes it, and every create, edit,
 * delete and restore is written to firewall_ip_histories (append-only, never edited).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('firewall_ips', function (Blueprint $table): void {
            $table->softDeletes();
        });

        // A soft-deleted row keeps its ip + type, so the same IP can be listed again afterwards.
        Schema::table('firewall_ips', function (Blueprint $table): void {
            $table->dropUnique(['ip', 'type']);
            $table->index(['ip', 'type']);
        });

        Schema::create('firewall_ip_histories', function (Blueprint $table): void {
            $table->id();
            // No foreign key: history outlives the entry it describes.
            $table->unsignedBigInteger('firewall_ip_id')->nullable()->index();
            $table->string('ip', 45)->index();
            $table->string('type', 20)->nullable();
            $table->string('action', 20)->index(); // created | updated | deleted | restored
            $table->json('changes')->nullable();    // {field: {old, new}}
            $table->json('snapshot')->nullable();   // the entry after the change (before, for deleted)
            $table->string('source', 20)->nullable(); // admin | console | auto-block
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('user_ip', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('firewall_ip_histories');

        // Deleted entries would clash with the restored unique (ip, type) index.
        DB::table('firewall_ips')->whereNotNull('deleted_at')->delete();

        Schema::table('firewall_ips', function (Blueprint $table): void {
            $table->dropIndex(['ip', 'type']);
            $table->dropSoftDeletes();
        });

        Schema::table('firewall_ips', function (Blueprint $table): void {
            $table->unique(['ip', 'type']);
        });
    }
};
