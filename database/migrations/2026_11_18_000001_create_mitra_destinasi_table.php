<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tautan mitra -> destinasi yang dikelolanya. Diisi saat admin menyetujui mitra
        // (satu mitra satu destinasi, dibuat bersamaan). Tabel lama tidak diubah.
        Schema::create('mitra_destinasi', function (Blueprint $table): void {
            $table->foreignId('mitra_id')->constrained('mitra')->cascadeOnDelete();
            $table->foreignId('destinasi_id')->constrained('destinasi')->restrictOnDelete();
            $table->timestamps();

            $table->primary(['mitra_id', 'destinasi_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mitra_destinasi');
    }
};
