<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rule engine (conditions, actions, schedule, hit counts), incident status on attack logs and the
 * administrator audit trail. Every step checks first, so a half-run migration can run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('firewall_rules')) {
            $columns = [
                'description' => fn (Blueprint $t) => $t->text('description')->nullable(),
                'conditions' => fn (Blueprint $t) => $t->json('conditions')->nullable(),
                'options' => fn (Blueprint $t) => $t->json('options')->nullable(),
                'severity' => fn (Blueprint $t) => $t->string('severity', 20)->nullable(),
                'starts_at' => fn (Blueprint $t) => $t->timestamp('starts_at')->nullable(),
                'expires_at' => fn (Blueprint $t) => $t->timestamp('expires_at')->nullable(),
                'hits' => fn (Blueprint $t) => $t->unsignedBigInteger('hits')->default(0),
                'last_hit_at' => fn (Blueprint $t) => $t->timestamp('last_hit_at')->nullable(),
            ];

            foreach ($columns as $name => $define) {
                if (! Schema::hasColumn('firewall_rules', $name)) {
                    Schema::table('firewall_rules', fn (Blueprint $t) => $define($t));
                }
            }
        }

        if (Schema::hasTable('firewall_logs')) {
            $columns = [
                // open | investigating | resolved | false_positive; null on older rows counts as open.
                'status' => fn (Blueprint $t) => $t->string('status', 20)->nullable()->index(),
                'status_note' => fn (Blueprint $t) => $t->text('status_note')->nullable(),
                'status_by' => fn (Blueprint $t) => $t->unsignedBigInteger('status_by')->nullable(),
                'status_at' => fn (Blueprint $t) => $t->timestamp('status_at')->nullable(),
                // The rule (database row) that matched, when one did.
                'rule_id' => fn (Blueprint $t) => $t->unsignedBigInteger('rule_id')->nullable()->index(),
            ];

            foreach ($columns as $name => $define) {
                if (! Schema::hasColumn('firewall_logs', $name)) {
                    Schema::table('firewall_logs', fn (Blueprint $t) => $define($t));
                }
            }

            if (! $this->hasIndex('firewall_logs', 'firewall_logs_created_at_index')) {
                try {
                    Schema::table('firewall_logs', fn (Blueprint $t) => $t->index('created_at'));
                } catch (\Throwable) {
                    // Some databases name or create it differently; the index only speeds up filters.
                }
            }
        }

        if (! Schema::hasTable('firewall_audit_logs')) {
            Schema::create('firewall_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('user_name')->nullable();
                $table->string('action', 50)->index();
                $table->string('subject_type', 50)->nullable()->index();
                $table->string('subject_id', 64)->nullable();
                $table->string('summary', 500);
                $table->json('before')->nullable();
                $table->json('after')->nullable();
                $table->string('ip', 45)->nullable();
                // Each entry signs the one before it: an edited or deleted entry breaks the chain.
                $table->string('previous_hash', 64)->nullable();
                $table->string('hash', 64);
                $table->timestamp('created_at')->nullable()->index();

                $table->index(['subject_type', 'subject_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('firewall_audit_logs');

        foreach (['firewall_logs' => ['status', 'status_note', 'status_by', 'status_at', 'rule_id'],
            'firewall_rules' => ['description', 'conditions', 'options', 'severity', 'starts_at', 'expires_at', 'hits', 'last_hit_at']] as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    try {
                        Schema::table($table, function (Blueprint $t) use ($table, $column): void {
                            if (in_array($column, ['status', 'rule_id'], true)) {
                                $t->dropIndex($table.'_'.$column.'_index');
                            }
                            $t->dropColumn($column);
                        });
                    } catch (\Throwable) {
                        Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
                    }
                }
            }
        }
    }

    private function hasIndex(string $table, string $name): bool
    {
        try {
            if (method_exists(Schema::class, 'hasIndex')) {
                return Schema::hasIndex($table, $name);
            }
        } catch (\Throwable) {
            return true;
        }

        return true;
    }
};
