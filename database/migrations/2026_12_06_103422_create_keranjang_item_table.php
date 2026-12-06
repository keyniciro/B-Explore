<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('keranjang_item', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pengguna_id')->constrained('users')->cascadeOnDelete();
            $table->string('jenis_produk', 20); // tiket|paket
            $table->unsignedBigInteger('produk_id'); // jenis_tiket.id atau paket_wisata.id
            $table->date('tanggal'); // tanggal kunjungan (tiket) / tanggal berangkat (paket)
            $table->unsignedInteger('jumlah')->default(1);
            // Snapshot saat ditambahkan: deteksi perubahan harga & fallback nama bila produk dihapus.
            $table->unsignedBigInteger('harga_saat_ditambah');
            $table->string('nama_saat_ditambah', 150);
            $table->timestamps();

            // Produk yang sama di tanggal yang sama digabung jadi satu baris.
            $table->unique(['pengguna_id', 'jenis_produk', 'produk_id', 'tanggal'], 'keranjang_item_unik');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('keranjang_item');
    }
};