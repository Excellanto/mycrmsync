<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_tasks', function (Blueprint $table) {
            $table->timestamp('due_at')->nullable()->change();
            $table->boolean('is_assignment')->default(false);
            $table->index(['tenant_id', 'contact_id', 'is_assignment']);
        });
    }

    public function down(): void
    {
        Schema::table('crm_tasks', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'contact_id', 'is_assignment']);
            $table->dropColumn('is_assignment');
            $table->timestamp('due_at')->nullable(false)->change();
        });
    }
};
