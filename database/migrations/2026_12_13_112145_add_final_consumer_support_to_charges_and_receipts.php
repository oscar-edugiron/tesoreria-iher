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
     * Aditiva: los cargos y recibos existentes conservan su estudiante y las
     * columnas nuevas quedan nulas.
     */
    public function up(): void
    {
        Schema::table('charges', function (Blueprint $table) {
            $table->unsignedSmallInteger('quantity')->nullable()->after('amount');
            $table->decimal('unit_price', 10, 2)->nullable()->after('quantity');
        });

        // La clave foránea y el índice de student_id se conservan.
        DB::statement('ALTER TABLE charges MODIFY student_id BIGINT UNSIGNED NULL');
        DB::statement('ALTER TABLE charges ADD CONSTRAINT chk_charges_final_consumer CHECK (student_id IS NOT NULL OR enrollment_id IS NULL)');
        DB::statement('ALTER TABLE charges ADD CONSTRAINT chk_charges_quantity_range CHECK (quantity IS NULL OR quantity BETWEEN 1 AND 999)');
        DB::statement('ALTER TABLE charges ADD CONSTRAINT chk_charges_unit_price CHECK (unit_price IS NULL OR unit_price > 0)');
        DB::statement('ALTER TABLE charges ADD CONSTRAINT chk_charges_quantity_pair CHECK ((quantity IS NULL AND unit_price IS NULL) OR (quantity IS NOT NULL AND unit_price IS NOT NULL AND amount = quantity * unit_price))');

        Schema::table('receipts', function (Blueprint $table) {
            $table->string('payer_name', 255)->nullable()->after('student_dni');
        });

        DB::statement('ALTER TABLE receipts MODIFY student_id BIGINT UNSIGNED NULL');
    }

    /**
     * Reverse the migrations.
     *
     * Falla si ya existen cargos o recibos sin estudiante: primero hay que
     * resolverlos, porque no se pueden asignar a nadie.
     */
    public function down(): void
    {
        // MySQL no revierte DDL: se comprueba todo antes de tocar nada.
        if (DB::table('charges')->whereNull('student_id')->exists() || DB::table('receipts')->whereNull('student_id')->exists()) {
            throw new RuntimeException('No se puede revertir: existen cargos o recibos de consumidor final (sin estudiante). Resuélvalos antes de revertir la migración.');
        }

        DB::statement('ALTER TABLE receipts MODIFY student_id BIGINT UNSIGNED NOT NULL');

        Schema::table('receipts', function (Blueprint $table) {
            $table->dropColumn('payer_name');
        });

        DB::statement('ALTER TABLE charges DROP CHECK chk_charges_quantity_pair');
        DB::statement('ALTER TABLE charges DROP CHECK chk_charges_unit_price');
        DB::statement('ALTER TABLE charges DROP CHECK chk_charges_quantity_range');
        DB::statement('ALTER TABLE charges DROP CHECK chk_charges_final_consumer');
        DB::statement('ALTER TABLE charges MODIFY student_id BIGINT UNSIGNED NOT NULL');

        Schema::table('charges', function (Blueprint $table) {
            $table->dropColumn(['quantity', 'unit_price']);
        });
    }
};
