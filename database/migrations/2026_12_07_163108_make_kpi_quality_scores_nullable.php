<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kpi_evaluations', function (Blueprint $table) {
            $table->decimal('quality_score', 5, 2)
                ->nullable()
                ->default(null)
                ->change();

            $table->decimal('final_score', 5, 2)
                ->nullable()
                ->default(null)
                ->change();
        });

        Schema::table('kpi_evaluation_details', function (Blueprint $table) {
            $table->decimal('score', 5, 2)
                ->nullable()
                ->default(null)
                ->change();
        });
    }

    public function down(): void
    {
        // Pastikan data NULL diisi dahulu sebelum
        // mengembalikan kolom menjadi NOT NULL.
        DB::table('kpi_evaluations')
            ->whereNull('quality_score')
            ->update(['quality_score' => 0]);

        DB::table('kpi_evaluations')
            ->whereNull('final_score')
            ->update(['final_score' => 0]);

        DB::table('kpi_evaluation_details')
            ->whereNull('score')
            ->update(['score' => 0]);

        Schema::table('kpi_evaluations', function (Blueprint $table) {
            $table->decimal('quality_score', 5, 2)
                ->default(0)
                ->nullable(false)
                ->change();

            $table->decimal('final_score', 5, 2)
                ->default(0)
                ->nullable(false)
                ->change();
        });

        Schema::table('kpi_evaluation_details', function (Blueprint $table) {
            $table->decimal('score', 5, 2)
                ->default(0)
                ->nullable(false)
                ->change();
        });
    }
};
