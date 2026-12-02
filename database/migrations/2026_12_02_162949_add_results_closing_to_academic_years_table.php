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
        Schema::table('academic_years', function (Blueprint $table) {
            $table->dateTime('results_closed_at')->nullable()->after('is_active');
            $table->foreignId('results_closed_by')->nullable()->after('results_closed_at')->constrained('users')->restrictOnDelete();
            $table->dateTime('results_reopened_at')->nullable()->after('results_closed_by');
            $table->foreignId('results_reopened_by')->nullable()->after('results_reopened_at')->constrained('users')->restrictOnDelete();
            $table->string('results_reopen_reason', 255)->nullable()->after('results_reopened_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('academic_years', function (Blueprint $table) {
            $table->dropForeign(['results_closed_by']);
            $table->dropForeign(['results_reopened_by']);
            $table->dropColumn(['results_closed_at', 'results_closed_by', 'results_reopened_at', 'results_reopened_by', 'results_reopen_reason']);
        });
    }
};
