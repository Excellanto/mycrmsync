<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_tag_colors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('tag_key');
            $table->string('color', 7);
            $table->timestamps();

            $table->unique(['tenant_id', 'tag_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_tag_colors');
    }
};
