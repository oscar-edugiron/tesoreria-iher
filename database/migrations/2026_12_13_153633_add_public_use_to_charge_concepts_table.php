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
        Schema::table('charge_concepts', function (Blueprint $table) {
            $table->string('public_use', 30)->nullable()->after('public_price');
        });

        // Los conceptos que ya tienen precio se reparten: los de certificaciones
        // y constancias van a «Certificaciones»; el resto, a «Venta al público».
        DB::statement("UPDATE charge_concepts SET public_use = CASE WHEN LOWER(name) LIKE '%certific%' OR LOWER(name) LIKE '%constancia%' THEN 'Certificaciones' ELSE 'Venta al público' END WHERE public_price IS NOT NULL");

        DB::statement("ALTER TABLE charge_concepts ADD CONSTRAINT chk_charge_concepts_public_use CHECK ((public_price IS NULL AND public_use IS NULL) OR (public_price IS NOT NULL AND public_use IS NOT NULL AND public_use IN ('Venta al público', 'Certificaciones')))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE charge_concepts DROP CHECK chk_charge_concepts_public_use');

        Schema::table('charge_concepts', function (Blueprint $table) {
            $table->dropColumn('public_use');
        });
    }
};
