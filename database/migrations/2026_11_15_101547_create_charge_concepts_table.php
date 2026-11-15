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
        Schema::create('charge_concepts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('kind', 20);
            $table->boolean('is_active')->default(true);
            $table->string('unique_kind', 20)->nullable()->storedAs("if(kind <> 'Otro', kind, null)")->unique();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE charge_concepts ADD CONSTRAINT chk_charge_concepts_kind CHECK (kind IN ('Matrícula', 'Mensualidad', 'Libros', 'Otro'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('charge_concepts');
    }
};
