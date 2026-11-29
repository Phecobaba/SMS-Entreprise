<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table): void {
            $table->boolean('admission_open')->default(true)->after('position');
            $table->index(['school_id', 'admission_open'], 'class_admission_open_idx');
        });

        Schema::table('applications', function (Blueprint $table): void {
            $table->foreignId('class_id')->nullable()->after('applied_level_id');
            $table->index(['school_id', 'class_id'], 'application_class_idx');
            $table->foreign(['school_id', 'class_id'], 'application_class_fk')
                ->references(['school_id', 'id'])->on('classes');
        });

        Schema::create('exam_class', function (Blueprint $table): void {
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('exam_id');
            $table->foreignId('class_id');
            $table->primary(['exam_id', 'class_id']);
            $table->index(['school_id', 'class_id']);
            $table->foreign(['school_id', 'exam_id'], 'exam_class_exam_fk')
                ->references(['school_id', 'id'])->on('exams')->cascadeOnDelete();
            $table->foreign(['school_id', 'class_id'], 'exam_class_class_fk')
                ->references(['school_id', 'id'])->on('classes')->cascadeOnDelete();
        });

        DB::table('classes')->select(['id', 'name'])->orderBy('id')->each(function (object $class): void {
            $key = preg_replace('/[^A-Z0-9]/', '', strtoupper($class->name));
            if ($key === 'SS3') {
                DB::table('classes')->where('id', $class->id)->update(['admission_open' => false]);
            }
        });

        $this->backfillExamClasses();
    }

    public function backfillExamClasses(): void
    {
        DB::table('exam_level')->orderBy('exam_id')->orderBy('level_id')->each(function (object $link): void {
            $classes = DB::table('classes')->where('school_id', $link->school_id)
                ->where('academic_level_id', $link->level_id)->pluck('id');
            foreach ($classes as $classId) {
                DB::table('exam_class')->insertOrIgnore([
                    'school_id' => $link->school_id,
                    'exam_id' => $link->exam_id,
                    'class_id' => $classId,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_class');
        Schema::table('applications', function (Blueprint $table): void {
            $table->dropForeign('application_class_fk');
            $table->dropIndex('application_class_idx');
            $table->dropColumn('class_id');
        });
        Schema::table('classes', function (Blueprint $table): void {
            $table->dropIndex('class_admission_open_idx');
            $table->dropColumn('admission_open');
        });
    }
};
