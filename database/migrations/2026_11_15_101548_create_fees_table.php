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
        Schema::create('fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('grade_id')->constrained()->restrictOnDelete();
            $table->foreignId('career_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('charge_concept_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('career_key')->storedAs('ifnull(career_id, 0)');
            $table->timestamps();

            $table->unique(['academic_year_id', 'grade_id', 'career_key', 'charge_concept_id'], 'fees_year_grade_career_concept_unique');
        });

        DB::statement('ALTER TABLE fees ADD CONSTRAINT chk_fees_amount_positive CHECK (amount > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fees');
    }
};
