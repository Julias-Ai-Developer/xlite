<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $allModules = ['dashboard', 'expenses', 'items', 'trash', 'household'];
        $allActions = ['expense_create', 'expense_edit', 'expense_trash', 'expense_restore', 'item_create', 'item_edit', 'item_delete'];
        $decode = static function (?string $value, array $known): array {
            if ($value === null) {
                return $known;
            }
            $decoded = json_decode($value, true);

            return is_array($decoded) ? array_values(array_intersect($known, array_filter($decoded, 'is_string'))) : [];
        };

        DB::transaction(function () use ($allModules, $allActions, $decode) {
            DB::table('household_user as membership')->join('users', 'users.id', '=', 'membership.user_id')
                ->where('membership.role', 'member')->whereNull('membership.household_role_id')
                ->select('membership.id as membership_id', 'membership.household_id', 'membership.user_id', 'membership.modules', 'membership.permissions', 'users.name')
                ->orderBy('membership.id')->lockForUpdate()->chunkById(200, function ($members) use ($allModules, $allActions, $decode) {
                    foreach ($members as $member) {
                        $base = 'Member - '.mb_substr(trim($member->name) ?: 'Member', 0, 45).' ('.$member->user_id.')';
                        $name = $base;
                        $suffix = 2;
                        while (DB::table('household_roles')->where('household_id', $member->household_id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
                            $name = mb_substr($base, 0, 72).' '.($suffix++);
                        }
                        $roleId = DB::table('household_roles')->insertGetId([
                            'household_id' => $member->household_id, 'name' => $name,
                            'modules' => json_encode($decode($member->modules, $allModules)),
                            'permissions' => json_encode($decode($member->permissions, $allActions)),
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        DB::table('household_user')->where('id', $member->membership_id)->whereNull('household_role_id')->update(['household_role_id' => $roleId]);
                    }
                }, 'membership.id', 'membership_id');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Rolling back could discard role changes made after migration.');
    }
};
