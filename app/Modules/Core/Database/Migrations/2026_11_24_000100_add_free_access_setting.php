<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_settings', function (Blueprint $table): void {
            $table->boolean('allow_access_without_payment')->default(false);
        });

        DB::table('school_settings')
            ->where('result_access_payment_rule', 'None')
            ->update(['allow_access_without_payment' => true]);
    }

    public function down(): void
    {
        Schema::table('school_settings', function (Blueprint $table): void {
            $table->dropColumn('allow_access_without_payment');
        });
    }
};
