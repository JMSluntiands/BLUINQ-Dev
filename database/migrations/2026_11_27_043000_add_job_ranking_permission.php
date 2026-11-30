<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private string $slug = 'job.ranking.view';

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();

        $permissionId = $this->upsertPermission([
            'slug' => $this->slug,
            'name' => 'Ranking',
            'group_key' => 'archi-project',
            'parent_slug' => null,
            'sort_order' => 93,
        ], $now);

        $this->attachToRole('admin', $permissionId);

        if (! Schema::hasTable('permission_role')) {
            return;
        }

        $sourcePermissionIds = DB::table('permissions')
            ->whereIn('slug', ['job.statistic.view', 'job.list.view'])
            ->pluck('id')
            ->all();

        if ($sourcePermissionIds === []) {
            return;
        }

        $roles = DB::table('permission_role')
            ->whereIn('permission_id', $sourcePermissionIds)
            ->pluck('role')
            ->unique()
            ->all();

        foreach ($roles as $role) {
            $this->attachToRole((string) $role, $permissionId);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissionId = DB::table('permissions')->where('slug', $this->slug)->value('id');

        if ($permissionId !== null && Schema::hasTable('permission_role')) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
        }

        DB::table('permissions')->where('slug', $this->slug)->delete();
    }

    /**
     * @param  array{slug: string, name: string, group_key: string, parent_slug: string|null, sort_order: int}  $row
     */
    private function upsertPermission(array $row, mixed $now): int
    {
        $existing = DB::table('permissions')->where('slug', $row['slug'])->first();

        $payload = [
            'name' => $row['name'],
            'status' => 'active',
            'group_key' => $row['group_key'],
            'parent_slug' => $row['parent_slug'],
            'sort_order' => $row['sort_order'],
            'updated_at' => $now,
        ];

        if ($existing) {
            DB::table('permissions')->where('id', $existing->id)->update($payload);

            return (int) $existing->id;
        }

        return (int) DB::table('permissions')->insertGetId([
            ...$payload,
            'slug' => $row['slug'],
            'created_at' => $now,
        ]);
    }

    private function attachToRole(string $role, int $permissionId): void
    {
        if (! Schema::hasTable('permission_role')) {
            return;
        }

        $exists = DB::table('permission_role')
            ->where('role', $role)
            ->where('permission_id', $permissionId)
            ->exists();

        if (! $exists) {
            DB::table('permission_role')->insert([
                'role' => $role,
                'permission_id' => $permissionId,
            ]);
        }
    }
};
