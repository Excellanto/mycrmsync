<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_tasks', function (Blueprint $table) {
            $table->string('voice_note_file_name')->nullable();
            $table->text('voice_note_storage_path')->nullable();
            $table->string('voice_note_filetype', 32)->nullable();
            $table->string('voice_note_mime_type', 128)->nullable();
            $table->text('voice_note_url')->nullable();
            $table->text('voice_note_url_long')->nullable();
            $table->string('voice_note_short_code', 16)->nullable();
            $table->unsignedInteger('voice_note_duration_sec')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('crm_tasks', function (Blueprint $table) {
            $table->dropColumn([
                'voice_note_file_name',
                'voice_note_storage_path',
                'voice_note_filetype',
                'voice_note_mime_type',
                'voice_note_url',
                'voice_note_url_long',
                'voice_note_short_code',
                'voice_note_duration_sec',
            ]);
        });
    }
};
