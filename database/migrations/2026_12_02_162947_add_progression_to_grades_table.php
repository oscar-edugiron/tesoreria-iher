<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('grades', function (Blueprint $table) {
            $table->foreignId('next_grade_id')->nullable()->after('sort_order')->constrained('grades')->restrictOnDelete();
            $table->boolean('is_final')->default(false)->after('next_grade_id');
        });

        DB::statement('ALTER TABLE grades ADD CONSTRAINT chk_grades_next_or_final CHECK (NOT (next_grade_id IS NOT NULL AND is_final = 1))');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE grades DROP CHECK chk_grades_next_or_final');

        Schema::table('grades', function (Blueprint $table) {
            $table->dropForeign(['next_grade_id']);
            $table->dropColumn(['next_grade_id', 'is_final']);
        });
    }
};
