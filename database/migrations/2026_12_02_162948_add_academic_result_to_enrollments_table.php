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
        Schema::table('enrollments', function (Blueprint $table) {
            $table->string('academic_result', 20)->nullable()->after('withdrawal_reason');
            $table->dateTime('result_recorded_at')->nullable()->after('academic_result');
            $table->foreignId('result_recorded_by')->nullable()->after('result_recorded_at')->constrained('users')->restrictOnDelete();
            $table->string('result_notes', 255)->nullable()->after('result_recorded_by');
            $table->foreignId('previous_enrollment_id')->nullable()->after('result_notes')->unique()->constrained('enrollments')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE enrollments ADD CONSTRAINT chk_enrollments_academic_result CHECK (academic_result IS NULL OR academic_result IN ('Aprobado', 'Reprobado'))");
        DB::statement('ALTER TABLE enrollments ADD CONSTRAINT chk_enrollments_result_recorded CHECK (academic_result IS NULL OR (result_recorded_at IS NOT NULL AND result_recorded_by IS NOT NULL))');
        DB::statement("ALTER TABLE enrollments ADD CONSTRAINT chk_enrollments_withdrawn_without_result CHECK (status <> 'Retirado' OR academic_result IS NULL)");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE enrollments DROP CHECK chk_enrollments_withdrawn_without_result');
        DB::statement('ALTER TABLE enrollments DROP CHECK chk_enrollments_result_recorded');
        DB::statement('ALTER TABLE enrollments DROP CHECK chk_enrollments_academic_result');

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropForeign(['previous_enrollment_id']);
            $table->dropUnique(['previous_enrollment_id']);
            $table->dropForeign(['result_recorded_by']);
            $table->dropColumn(['academic_result', 'result_recorded_at', 'result_recorded_by', 'result_notes', 'previous_enrollment_id']);
        });
    }
};
