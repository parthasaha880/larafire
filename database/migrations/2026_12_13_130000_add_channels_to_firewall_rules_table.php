<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rules can be limited to some request channels (web, mobile, api or a custom one).
 * NULL = every channel, which is what generated defaults and existing rules keep.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('firewall_rules', function (Blueprint $table): void {
            $table->json('channels')->nullable()->after('pattern');
        });
    }

    public function down(): void
    {
        Schema::table('firewall_rules', function (Blueprint $table): void {
            $table->dropColumn('channels');
        });
    }
};
