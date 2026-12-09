<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('grades', function (Blueprint $table) {
            $table->boolean('requires_career')->default(false)->after('is_final');
        });

        Schema::create('career_grade', function (Blueprint $table) {
            $table->id();
            $table->foreignId('career_id')->constrained()->restrictOnDelete();
            $table->foreignId('grade_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['career_id', 'grade_id']);
        });

        Schema::table('careers', function (Blueprint $table) {
            $table->foreignId('final_grade_id')->nullable()->after('is_active')->constrained('grades')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('careers', function (Blueprint $table) {
            $table->dropForeign(['final_grade_id']);
            $table->dropColumn('final_grade_id');
        });

        Schema::dropIfExists('career_grade');

        Schema::table('grades', function (Blueprint $table) {
            $table->dropColumn('requires_career');
        });
    }
};
