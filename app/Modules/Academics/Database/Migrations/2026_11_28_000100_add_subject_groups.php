<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table): void {
            $table->string('group_label', 100)->nullable()->after('name');
            $table->unsignedSmallInteger('display_order')->default(0)->after('group_label');
            $table->index(['school_id', 'section_id', 'group_label', 'display_order'], 'subjects_group_order_index');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table): void {
            $table->dropIndex('subjects_group_order_index');
            $table->dropColumn(['group_label', 'display_order']);
        });
    }
};
