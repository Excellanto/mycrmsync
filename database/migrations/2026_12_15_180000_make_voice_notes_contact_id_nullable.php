<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('voice_notes') || ! Schema::hasColumn('voice_notes', 'contact_id')) {
            return;
        }

        DB::statement('ALTER TABLE voice_notes ALTER COLUMN contact_id DROP NOT NULL');
    }

    public function down(): void
    {
        if (! Schema::hasTable('voice_notes') || ! Schema::hasColumn('voice_notes', 'contact_id')) {
            return;
        }

        DB::statement("UPDATE voice_notes SET contact_id = '' WHERE contact_id IS NULL");
        DB::statement('ALTER TABLE voice_notes ALTER COLUMN contact_id SET NOT NULL');
    }
};
