<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE enrollments DROP CHECK chk_enrollments_status');
        DB::statement('ALTER TABLE enrollments DROP CHECK chk_enrollments_withdrawal_state');

        Schema::rename('enrollments', 'prematriculas');

        DB::statement("UPDATE prematriculas SET status = 'Prematriculado' WHERE status = 'Matriculado'");
        DB::statement("ALTER TABLE prematriculas MODIFY status VARCHAR(20) NOT NULL DEFAULT 'Prematriculado'");

        DB::statement("ALTER TABLE prematriculas ADD CONSTRAINT chk_prematriculas_status CHECK (status IN ('Prematriculado', 'Retirado'))");
        DB::statement("ALTER TABLE prematriculas ADD CONSTRAINT chk_prematriculas_withdrawal_state CHECK ((status = 'Retirado' AND withdrawn_on IS NOT NULL) OR (status = 'Prematriculado' AND withdrawn_on IS NULL))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE prematriculas DROP CHECK chk_prematriculas_status');
        DB::statement('ALTER TABLE prematriculas DROP CHECK chk_prematriculas_withdrawal_state');

        DB::statement("UPDATE prematriculas SET status = 'Matriculado' WHERE status = 'Prematriculado'");
        DB::statement("ALTER TABLE prematriculas MODIFY status VARCHAR(20) NOT NULL DEFAULT 'Matriculado'");

        Schema::rename('prematriculas', 'enrollments');

        DB::statement("ALTER TABLE enrollments ADD CONSTRAINT chk_enrollments_status CHECK (status IN ('Matriculado', 'Retirado'))");
        DB::statement("ALTER TABLE enrollments ADD CONSTRAINT chk_enrollments_withdrawal_state CHECK ((status = 'Retirado' AND withdrawn_on IS NOT NULL) OR (status = 'Matriculado' AND withdrawn_on IS NULL))");
    }
};
