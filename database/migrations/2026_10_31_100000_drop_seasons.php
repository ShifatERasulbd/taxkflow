<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $actions = ['create', 'read', 'update', 'delete'];

    public function up(): void
    {
        if (Schema::hasColumn('products', 'season_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('season_id');
            });
        }

        Schema::dropIfExists('seasons');

        $slugs = array_map(fn ($action) => "{$action}-seasons", $this->actions);
        $permissionIds = DB::table('permissions')->whereIn('slug', $slugs)->pluck('id')->all();

        if (! empty($permissionIds)) {
            DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        }

        DB::table('permissions')->whereIn('slug', $slugs)->delete();
    }

    public function down(): void
    {
        if (! Schema::hasTable('seasons')) {
            Schema::create('seasons', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasColumn('products', 'season_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->integer('season_id')->nullable();
            });
        }

        foreach ($this->actions as $action) {
            DB::table('permissions')->updateOrInsert(
                ['slug' => "{$action}-seasons"],
                [
                    'name' => ucfirst($action) . ' Seasons',
                    'category' => 'seasons',
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }
    }
};
