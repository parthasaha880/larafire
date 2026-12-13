<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('firewall_logs', 'country_code')) {
            Schema::table('firewall_logs', function (Blueprint $table): void {
                $table->string('country_code', 2)->nullable()->after('channel')->index();
            });
        }

        try {
            \Illuminate\Support\Facades\Cache::forget('larafire.logs.has_country_code');
        } catch (\Throwable) {
            // No cache store yet: the flag simply expires.
        }

        // Older logs kept the country inside the stored request (request._geo.country_code).
        DB::table('firewall_logs')
            ->select(['id', 'request'])
            ->whereNull('country_code')
            ->whereNotNull('request')
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $request = json_decode((string) $row->request, true);
                    $code = is_array($request) ? strtoupper((string) ($request['_geo']['country_code'] ?? '')) : '';

                    if (preg_match('/^[A-Z]{2}$/', $code) === 1) {
                        DB::table('firewall_logs')->where('id', $row->id)->update(['country_code' => $code]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('firewall_logs', function (Blueprint $table): void {
            $table->dropIndex(['country_code']);
            $table->dropColumn('country_code');
        });
    }
};
