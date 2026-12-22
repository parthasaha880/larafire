<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-tenant support: rules, IP list entries, attack logs and audit entries can belong to one
 * tenant (null = shared by all, or no tenancy). Safe to run again.
 */
return new class extends Migration
{
    private const TABLES = ['firewall_rules', 'firewall_ips', 'firewall_logs', 'firewall_audit_logs'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'tenant_id')) {
                Schema::table($table, function (Blueprint $t): void {
                    $t->string('tenant_id', 100)->nullable()->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'tenant_id')) {
                Schema::table($table, function (Blueprint $t) use ($table): void {
                    $t->dropIndex($table.'_tenant_id_index');
                    $t->dropColumn('tenant_id');
                });
            }
        }
    }
};
