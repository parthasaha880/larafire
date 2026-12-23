<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MCP activity: every message an AI assistant sends to the LaraFire MCP server (HTTP or stdio),
 * and every connection the server refused.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('firewall_mcp_logs')) {
            return;
        }

        Schema::create('firewall_mcp_logs', function (Blueprint $table) {
            $table->id();
            $table->string('transport', 10);          // http | stdio
            $table->string('client', 150)->nullable(); // name/version from initialize, else the User-Agent
            $table->string('method', 60);
            $table->string('target', 150)->nullable(); // tool, resource URI or prompt
            $table->json('arguments')->nullable();     // secrets masked
            $table->string('status', 10)->index();     // ok | error | denied
            $table->string('message', 255)->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('ip', 45)->nullable()->index();
            $table->string('user_name', 120)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('firewall_mcp_logs');
    }
};
