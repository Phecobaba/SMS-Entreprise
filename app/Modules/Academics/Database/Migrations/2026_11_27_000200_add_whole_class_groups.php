<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_arms', function (Blueprint $table): void {
            $table->boolean('is_whole_class')->default(false)->after('name');
            $table->index(['school_id', 'class_id', 'is_whole_class'], 'class_arms_whole_class_index');
        });
    }

    public function down(): void
    {
        Schema::table('class_arms', function (Blueprint $table): void {
            $table->dropIndex('class_arms_whole_class_index');
            $table->dropColumn('is_whole_class');
        });
    }
};
