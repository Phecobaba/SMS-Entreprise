<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_components', function (Blueprint $table): void {
            $table->unsignedSmallInteger('display_order')->default(0)->after('max_score');
            $table->index(['school_id', 'section_id', 'display_order'], 'assessment_component_display_order_index');
        });

        DB::table('assessment_components')->select('school_id', 'section_id')->distinct()->orderBy('school_id')->orderBy('section_id')
            ->each(function (object $scope): void {
                $ids = DB::table('assessment_components')
                    ->where('school_id', $scope->school_id)->where('section_id', $scope->section_id)
                    ->orderBy('id')->pluck('id');
                foreach ($ids as $index => $id) {
                    DB::table('assessment_components')->where('id', $id)->update(['display_order' => $index + 1]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('assessment_components', function (Blueprint $table): void {
            $table->dropIndex('assessment_component_display_order_index');
            $table->dropColumn('display_order');
        });
    }
};
