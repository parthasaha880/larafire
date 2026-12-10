<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('firewall_rules', function (Blueprint $table) {
            $table->id();
            $table->string('group', 50)->index();
            $table->string('name');
            $table->string('action', 20)->default('block')->index(); // block|allow
            $table->string('match_type', 20)->default('regex'); // regex|contains|wildcard
            $table->string('pattern', 1000);
            $table->boolean('is_enabled')->default(true)->index();
            $table->boolean('is_default')->default(false)->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['group', 'action', 'is_enabled'], 'firewall_rules_group_action_enabled');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('firewall_rules');
    }
};
