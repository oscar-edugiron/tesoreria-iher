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
        Schema::create('document_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('charge_concept_id')->constrained()->restrictOnDelete();
            $table->foreignId('charge_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('receipt_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('declared_year')->nullable();
            $table->string('declared_grade', 100)->nullable();
            $table->string('declared_career', 150)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('payer_name', 255)->nullable();
            $table->string('payer_dni', 13)->nullable();
            $table->string('status', 30)->default('Pendiente de verificación');
            $table->foreignId('verified_enrollment_id')->nullable()->constrained('enrollments')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('rejection_reason', 255)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->foreignId('delivered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('receipt_id');
        });

        DB::statement("ALTER TABLE document_requests ADD CONSTRAINT chk_document_requests_status CHECK (status IN ('Pendiente de verificación', 'Verificada', 'Rechazada', 'Entregada'))");
        DB::statement('ALTER TABLE document_requests ADD CONSTRAINT chk_document_requests_declared_year CHECK (declared_year IS NULL OR declared_year BETWEEN 1950 AND 2100)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_requests');
    }
};
