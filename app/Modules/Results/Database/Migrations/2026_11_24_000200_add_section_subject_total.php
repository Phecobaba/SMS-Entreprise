<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sections', function (Blueprint $table): void {
            $table->decimal('result_subject_total', 8, 2)->default(100);
        });

        DB::table('sections')->orderBy('id')->each(function (object $section): void {
            $template = DB::table('result_templates')
                ->leftJoin('results', 'results.result_template_id', '=', 'result_templates.id')
                ->where('result_templates.section_id', $section->id)
                ->whereNull('result_templates.retired_at')
                ->select('result_templates.id')
                ->selectRaw('count(results.id) as result_count')
                ->groupBy('result_templates.id')
                ->orderByDesc('result_count')
                ->orderBy('result_templates.id')
                ->first();

            if (! $template) {
                return;
            }

            $total = DB::table('result_template_components')
                ->join('assessment_components', 'assessment_components.id', '=', 'result_template_components.assessment_component_id')
                ->where('result_template_components.result_template_id', $template->id)
                ->sum('assessment_components.max_score');

            if ((float) $total > 0) {
                DB::table('sections')->where('id', $section->id)->update(['result_subject_total' => $total]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('sections', function (Blueprint $table): void {
            $table->dropColumn('result_subject_total');
        });
    }
};
