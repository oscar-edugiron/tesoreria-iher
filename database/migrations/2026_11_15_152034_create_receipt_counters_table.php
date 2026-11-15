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
     * Tabla de una sola fila: el contador correlativo de recibos. Se bloquea
     * con lockForUpdate dentro de la transacción del cobro, de modo que una
     * reversión no consume número.
     */
    public function up(): void
    {
        Schema::create('receipt_counters', function (Blueprint $table) {
            // Sin auto-incremento: MySQL no permite un CHECK sobre esa columna.
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });

        DB::statement('ALTER TABLE receipt_counters ADD CONSTRAINT chk_receipt_counters_single_row CHECK (id = 1)');

        DB::table('receipt_counters')->insert(['id' => 1, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('receipt_counters');
    }
};
