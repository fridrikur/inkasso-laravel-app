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
        Schema::create('kreditor_sags_import_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kreditor_id')
                ->constrained('kreditors')
                ->cascadeOnDelete();
            $table->boolean('import_enabled')->default(false);
            $table->timestamps();

            $table->unique('kreditor_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kreditor_sags_import_settings');
    }
};