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
        Schema::create('enrollment_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_enrollment_id')->unique()->constrained('enrollments')->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('target_academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('career_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('decision', 20);
            $table->string('status', 20)->default('Propuesta');
            $table->foreignId('created_enrollment_id')->nullable()->unique()->constrained('enrollments')->restrictOnDelete();
            $table->string('notes', 255)->nullable();
            $table->boolean('manually_set')->default(false);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['target_academic_year_id', 'status']);
        });

        DB::statement("ALTER TABLE enrollment_proposals ADD CONSTRAINT chk_enrollment_proposals_decision CHECK (decision IN ('Matricular', 'No continúa'))");
        DB::statement("ALTER TABLE enrollment_proposals ADD CONSTRAINT chk_enrollment_proposals_status CHECK (status IN ('Propuesta', 'Confirmada', 'Descartada'))");
        DB::statement("ALTER TABLE enrollment_proposals ADD CONSTRAINT chk_enrollment_proposals_grade_required CHECK (decision <> 'Matricular' OR grade_id IS NOT NULL)");
        DB::statement("ALTER TABLE enrollment_proposals ADD CONSTRAINT chk_enrollment_proposals_confirmed CHECK (status <> 'Confirmada' OR (confirmed_at IS NOT NULL AND confirmed_by IS NOT NULL))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('enrollment_proposals');
    }
};
