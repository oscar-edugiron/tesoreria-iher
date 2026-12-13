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
            $table->decimal('public_price', 10, 2)->nullable()->after('is_active');
        });

        DB::statement("ALTER TABLE charge_concepts ADD CONSTRAINT chk_charge_concepts_public_price CHECK (public_price IS NULL OR (public_price > 0 AND kind = 'Otro'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE charge_concepts DROP CHECK chk_charge_concepts_public_price');

        Schema::table('charge_concepts', function (Blueprint $table) {
            $table->dropColumn('public_price');
        });
    }
};
