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
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('grade_id')->constrained()->restrictOnDelete();
            $table->foreignId('career_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('enrolled_on');
            $table->string('status', 20)->default('Matriculado');
            $table->date('withdrawn_on')->nullable();
            $table->string('withdrawal_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'academic_year_id']);
        });

        DB::statement("ALTER TABLE enrollments ADD CONSTRAINT chk_enrollments_status CHECK (status IN ('Matriculado', 'Retirado'))");
        DB::statement("ALTER TABLE enrollments ADD CONSTRAINT chk_enrollments_withdrawal_state CHECK ((status = 'Retirado' AND withdrawn_on IS NOT NULL) OR (status = 'Matriculado' AND withdrawn_on IS NULL))");
        DB::statement('ALTER TABLE enrollments ADD CONSTRAINT chk_enrollments_withdrawn_after_enrolled CHECK (withdrawn_on IS NULL OR withdrawn_on >= enrolled_on)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
