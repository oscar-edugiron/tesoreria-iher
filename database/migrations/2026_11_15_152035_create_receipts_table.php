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
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('number')->unique();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('student_name', 255);
            $table->string('student_dni', 13)->nullable();
            $table->dateTime('issued_at');
            $table->decimal('total', 10, 2);
            $table->string('payment_method', 30);
            $table->string('payment_reference', 100)->nullable();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->string('received_by_name', 255);
            $table->string('status', 20)->default('Emitido');
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('voided_by_name', 255)->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->char('submission_token', 36)->unique();
            $table->timestamps();

            $table->index('student_id');
            $table->index('issued_at');
        });

        DB::statement('ALTER TABLE receipts ADD CONSTRAINT chk_receipts_total_positive CHECK (total > 0)');
        DB::statement("ALTER TABLE receipts ADD CONSTRAINT chk_receipts_status CHECK (status IN ('Emitido', 'Anulado'))");
        DB::statement("ALTER TABLE receipts ADD CONSTRAINT chk_receipts_payment_method CHECK (payment_method IN ('Efectivo', 'Depósito bancario', 'Transferencia'))");
        DB::statement("ALTER TABLE receipts ADD CONSTRAINT chk_receipts_void_state CHECK ((status = 'Emitido' AND voided_at IS NULL AND voided_by IS NULL AND voided_by_name IS NULL AND void_reason IS NULL) OR (status = 'Anulado' AND voided_at IS NOT NULL AND voided_by IS NOT NULL AND voided_by_name IS NOT NULL AND void_reason IS NOT NULL))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('receipts');
    }
};
