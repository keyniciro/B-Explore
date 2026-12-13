<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table): void {
            $table->string('snap_token', 100)->nullable()->after('referensi');
            $table->string('snap_redirect_url', 500)->nullable()->after('snap_token');
            $table->timestamp('kedaluwarsa_pada')->nullable()->after('dibayar_pada');
        });
    }

    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $table): void {
            $table->dropColumn(['snap_token', 'snap_redirect_url', 'kedaluwarsa_pada']);
        });
    }
};