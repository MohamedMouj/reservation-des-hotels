<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->foreignId('ville_id')
                ->nullable()
                ->after('ville')
                ->constrained('villes')
                ->restrictOnDelete();
            $table->decimal('distance_monument_km', 8, 2)
                ->nullable()
                ->after('ville_id');
        });
    }

    public function down(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->dropColumn('distance_monument_km');
            $table->dropConstrainedForeignId('ville_id');
        });
    }
};
