<?php

use App\Modules\Accounting\Services\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // An Accounting role only: never grant Judibas administrator privileges,
        // company memberships, or exemptions from posting and evidence checks.
        if (DB::table('accounting_roles')->where('slug', 'accounting_admin')->exists()) {
            return;
        }
        [$name, $permissions] = Permissions::presets()['accounting_admin'];
        DB::table('accounting_roles')->insert([
            'slug' => 'accounting_admin',
            'name' => $name,
            'permissions' => json_encode($permissions),
            'protected' => true,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (DB::table('accounting_members')->where('role', 'accounting_admin')->exists()) {
            throw new RuntimeException('Reassign temporary Accounting Admin users before removing this role.');
        }
        DB::table('accounting_roles')->where('slug', 'accounting_admin')->delete();
    }
};
