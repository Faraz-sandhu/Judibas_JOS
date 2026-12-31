<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Add identity only. Standard Accounting book/chart setup remains explicit.
        // Never copy transactions, auto-grant product access, or change another company.
        DB::transaction(function () {
            if (! DB::table('communication_companies')->whereRaw('LOWER(name) = ?', ['judibas it services'])->exists()) {
                DB::table('communication_companies')->insert([
                    'name' => 'Judibas IT Services',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        // An adopted company may now own financial history; never delete it on rollback.
        throw new RuntimeException('Judibas IT Services identity must be retained; review removal explicitly.');
    }
};
