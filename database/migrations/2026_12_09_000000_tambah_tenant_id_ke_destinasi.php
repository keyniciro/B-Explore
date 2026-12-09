<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('destinasi', function (Blueprint $table): void {
            // Satu mitra = satu destinasi (unique). NULL = destinasi katalog/demo tanpa pemilik.
            $table->foreignId('tenant_id')->nullable()->unique()->after('kategori_id')
                ->constrained('mitra')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('destinasi', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tenant_id');
        });
    }
};