<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** icon + tone drive the Departments card avatar; backfills the seeded departments with their designed look */
return new class extends Migration
{
    private const SEEDED = [
        'IT Department' => ['laptop', 'violet'],
        'Operations'    => ['settings', 'blue'],
        'Sales'         => ['tag', 'orange'],
        'Marketing'     => ['megaphone', 'pink'],
        'Warehouse'     => ['chart', 'teal'],
        'HR'            => ['users', 'blue'],
    ];

    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            if (! Schema::hasColumn('departments', 'icon')) {
                $table->string('icon', 20)->default('users')->after('description');
            }
            if (! Schema::hasColumn('departments', 'tone')) {
                $table->string('tone', 20)->default('violet')->after('icon');
            }
        });

        foreach (self::SEEDED as $name => [$icon, $tone]) {
            DB::table('departments')->where('name', $name)
                ->where('icon', 'users')->where('tone', 'violet')
                ->update(['icon' => $icon, 'tone' => $tone]);
        }
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $drop = array_values(array_filter(['icon', 'tone'], fn ($c) => Schema::hasColumn('departments', $c)));
            if ($drop) {
                $table->dropColumn($drop);
            }
        });
    }
};
