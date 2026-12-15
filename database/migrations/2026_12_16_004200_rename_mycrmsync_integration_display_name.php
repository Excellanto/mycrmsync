<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('integrations')) {
            return;
        }

        // Query builder skips Integration's saving hook, which would rewrite the slug from the new name.
        DB::table('integrations')
            ->where('slug', 'mycrmsync')
            ->update([
                'name' => 'SalesCaller',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('integrations')) {
            return;
        }

        DB::table('integrations')
            ->where('slug', 'mycrmsync')
            ->where('name', 'SalesCaller')
            ->update([
                'name' => 'MyCrmSync',
                'updated_at' => now(),
            ]);
    }
};
