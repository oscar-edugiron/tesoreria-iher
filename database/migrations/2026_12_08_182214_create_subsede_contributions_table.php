<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Entregas de dinero de las subsedes a la sede. No se editan ni se
     * eliminan: se anulan con motivo y autor. `months` guarda los números de
     * mes (2 a 11) ordenados y separados por coma, solo para el aporte de
     * mensualidad.
     */
    public function up(): void
    {
        Schema::create('subsede_contributions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('number')->unique();
            $table->foreignId('subsede_id')->constrained('subsedes')->restrictOnDelete();
            $table->string('subsede_name', 100);
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->string('concept', 30);
            $table->string('months', 40)->nullable();
            $table->unsignedInteger('students_count');
            $table->decimal('amount', 10, 2);
            $table->string('delivered_by', 150);
            $table->dateTime('received_at');
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->string('received_by_name', 255);
            $table->string('notes', 255)->nullable();
            $table->string('status', 20)->default('Emitido');
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('voided_by_name', 255)->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->char('submission_token', 36)->unique();
            $table->timestamps();

            $table->index('received_at');
            $table->index(['subsede_id', 'academic_year_id']);
        });

        $table = 'subsede_contributions';
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_subsede_contributions_amount_positive CHECK (amount > 0)");
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_subsede_contributions_students_positive CHECK (students_count > 0)");
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_subsede_contributions_concept CHECK (concept IN ('Matrícula', 'Libros', 'Aporte de mensualidad'))");
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_subsede_contributions_status CHECK (status IN ('Emitido', 'Anulado'))");
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_subsede_contributions_months CHECK ((concept = 'Aporte de mensualidad' AND months IS NOT NULL AND months REGEXP '^([2-9]|10|11)(,([2-9]|10|11))*\$') OR (concept <> 'Aporte de mensualidad' AND months IS NULL))");
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_subsede_contributions_void_state CHECK ((status = 'Emitido' AND voided_at IS NULL AND voided_by IS NULL AND voided_by_name IS NULL AND void_reason IS NULL) OR (status = 'Anulado' AND voided_at IS NOT NULL AND voided_by IS NOT NULL AND voided_by_name IS NOT NULL AND void_reason IS NOT NULL))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subsede_contributions');
    }
};
