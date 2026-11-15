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
        Schema::create('charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('charge_concept_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('month')->nullable();
            $table->string('description', 255);
            $table->decimal('amount', 10, 2);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->unsignedTinyInteger('month_key')->storedAs('ifnull(month, 0)');
            $table->timestamps();

            $table->index('student_id');
            $table->unique(['enrollment_id', 'charge_concept_id', 'month_key'], 'charges_enrollment_concept_month_unique');
        });

        DB::statement('ALTER TABLE charges ADD CONSTRAINT chk_charges_amount_positive CHECK (amount > 0)');
        DB::statement('ALTER TABLE charges ADD CONSTRAINT chk_charges_month_range CHECK (month IS NULL OR month BETWEEN 2 AND 11)');
        DB::statement('ALTER TABLE charges ADD CONSTRAINT chk_charges_void_state CHECK ((voided_at IS NULL AND voided_by IS NULL AND void_reason IS NULL) OR (voided_at IS NOT NULL AND voided_by IS NOT NULL AND void_reason IS NOT NULL))');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('charges');
    }
};
