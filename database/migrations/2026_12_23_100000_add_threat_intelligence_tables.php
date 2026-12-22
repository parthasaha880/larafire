<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('firewall_logs') && ! Schema::hasColumn('firewall_logs', 'fingerprint')) {
            Schema::table('firewall_logs', function (Blueprint $table) {
                // Same attack, same tool: groups requests from many IPs into one campaign.
                $table->string('fingerprint', 40)->nullable()->index();
            });
        }

        if (! Schema::hasTable('firewall_ip_scores')) {
            Schema::create('firewall_ip_scores', function (Blueprint $table) {
                $table->id();
                $table->string('ip', 45)->unique();
                $table->decimal('score', 8, 2)->default(0);
                $table->unsignedInteger('attacks')->default(0);
                $table->json('rules')->nullable();
                $table->json('stages')->nullable();
                $table->timestamp('last_attack_at')->nullable()->index();
                $table->timestamp('banned_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('firewall_ip_scores');

        if (Schema::hasTable('firewall_logs') && Schema::hasColumn('firewall_logs', 'fingerprint')) {
            Schema::table('firewall_logs', function (Blueprint $table) {
                $table->dropIndex(['fingerprint']);
                $table->dropColumn('fingerprint');
            });
        }
    }
};
