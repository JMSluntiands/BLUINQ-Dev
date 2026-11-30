<?php

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private string $slug = 'settings.scoring-rules.view';

    /** @var array<string, int> */
    private array $defaults = [
        'WD' => 10,
        'DA' => 7,
        'SD' => 7,
        'SK' => 5,
        'FX' => 1,
        'VO' => 2,
        'ID' => 5,
        'PS' => 4,
        'ST' => 4,
        'OTHER' => 2,
    ];

    public function up(): void
    {
        if (! Schema::hasTable('scoring_rules')) {
            Schema::create('scoring_rules', function (Blueprint $table) {
                $table->id();
                $table->string('type', 32);
                $table->unsignedInteger('points')->default(0);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->unique('type');
            });
        }

        $now = now();
        $sort = 1;
        foreach ($this->defaults as $type => $points) {
            $exists = DB::table('scoring_rules')->where('type', $type)->exists();
            if ($exists) {
                DB::table('scoring_rules')->where('type', $type)->update([
                    'points' => $points,
                    'sort_order' => $sort,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('scoring_rules')->insert([
                    'type' => $type,
                    'points' => $points,
                    'sort_order' => $sort,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            $sort++;
        }

        if (! Schema::hasTable('permissions') || ! Schema::hasTable('permission_role')) {
            return;
        }

        $payload = [
            'name' => 'Settings — Scoring Rules',
            'status' => 'active',
            'sort_order' => 40,
            'updated_at' => $now,
        ];

        if (Schema::hasColumn('permissions', 'group_key')) {
            $payload['group_key'] = 'workflow-settings';
            $payload['parent_slug'] = null;
        }

        $permission = DB::table('permissions')->where('slug', $this->slug)->first();

        if ($permission === null) {
            $id = (int) DB::table('permissions')->insertGetId(array_merge($payload, [
                'slug' => $this->slug,
                'created_at' => $now,
            ]));
        } else {
            $id = (int) $permission->id;
            DB::table('permissions')->where('id', $id)->update($payload);
        }

        $alreadyLinkedAdmin = DB::table('permission_role')
            ->where('role', UserRole::Admin->value)
            ->where('permission_id', $id)
            ->exists();

        if (! $alreadyLinkedAdmin) {
            DB::table('permission_role')->insert([
                'role' => UserRole::Admin->value,
                'permission_id' => $id,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('scoring_rules');

        if (! Schema::hasTable('permissions')) {
            return;
        }

        $id = DB::table('permissions')->where('slug', $this->slug)->value('id');
        if (! $id) {
            return;
        }

        if (Schema::hasTable('permission_role')) {
            DB::table('permission_role')->where('permission_id', $id)->delete();
        }

        DB::table('permissions')->where('id', $id)->delete();
    }
};
