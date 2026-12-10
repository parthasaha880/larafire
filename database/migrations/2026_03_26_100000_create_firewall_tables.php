<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('firewall_ips', function (Blueprint $table) {
            $table->id();
            $table->string('ip', 45)->index();
            $table->string('type', 20)->default('blacklist')->index(); // blacklist|whitelist
            $table->string('reason')->nullable();
            $table->timestamp('blocked_until')->nullable()->index();
            $table->boolean('is_manual')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['ip', 'type']);
        });

        Schema::create('firewall_logs', function (Blueprint $table) {
            $table->id();
            $table->string('ip', 45)->nullable()->index();
            $table->string('level', 20)->default('medium')->index();
            $table->string('middleware', 50)->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('url', 2048)->nullable();
            $table->string('method', 10)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('request')->nullable();
            $table->longText('headers')->nullable();
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->timestamps();
        });

        Schema::create('firewall_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('firewall_settings');
        Schema::dropIfExists('firewall_logs');
        Schema::dropIfExists('firewall_ips');
    }
};
