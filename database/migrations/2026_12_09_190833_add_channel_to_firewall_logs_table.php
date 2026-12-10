<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('firewall_logs', function (Blueprint $table): void {
            $table->string('channel', 20)->nullable()->after('middleware')->index();
        });
    }

    public function down(): void
    {
        Schema::table('firewall_logs', function (Blueprint $table): void {
            $table->dropColumn('channel');
        });
    }
};
