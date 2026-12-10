<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The AEO Monitor screens sit behind their own "AEO Monitor" permission,
 * granted to the Super Admin role here; other roles get it from
 * Admin Manage > All Admin Role.
 */
return new class extends Migration
{
    private const PERMISSION = 'aeo_monitor';
    private const ROLE = 'Super Admin';

    public function up(): void
    {
        $this->change(fn (array $p) => in_array(self::PERMISSION, $p, true) ? $p : [...$p, self::PERMISSION]);
    }

    public function down(): void
    {
        $this->change(fn (array $p) => array_values(array_diff($p, [self::PERMISSION])));
    }

    private function change(callable $change): void
    {
        if (!Schema::hasTable('admin_roles')) {
            return;
        }
        $role = DB::table('admin_roles')->where('name', self::ROLE)->first();
        $permissions = $role ? json_decode((string) $role->permission, true) : null;
        if (!is_array($permissions)) {
            return;
        }
        DB::table('admin_roles')->where('id', $role->id)->update(['permission' => json_encode(array_values($change($permissions)))]);
    }
};
