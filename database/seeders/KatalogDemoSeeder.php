<?php

namespace Database\Seeders;

use App\Models\Destinasi;
use App\Models\GambarDestinasi;
use App\Models\JadwalPaket;
use App\Models\JenisTiket;
use App\Models\Mitra;
use App\Models\PaketWisata;
use Illuminate\Database\Seeder;

/**
 * Data demo katalog (destinasi, tiket, paket, jadwal) sampai CRUD mitra selesai.
 * Bergantung pada mitra demo dari DatabaseSeeder/MitraSeeder.
 */
class KatalogDemoSeeder extends Seeder
{
    public function run(): void
    {
        $ijen = Mitra::where('slug', 'loket-kawah-ijen')->first();
        $contoh = Mitra::where('slug', 'wisata-contoh')->first();

        if (! $ijen || ! $contoh) {
            $this->command?->warn('Mitra demo belum ada. Jalankan: php artisan db:seed');

            return;
        }

        // ---- Destinasi ----
        $destinasi = [];
        foreach ([
            ['slug' => 'kawah-ijen', 'nama' => 'Kawah Ijen', 'alamat' => 'Licin, Banyuwangi',
                'gambar' => 'https://images.unsplash.com/photo-1506744038136-46273834b3fb?auto=format&fit=crop&w=800&q=80'],
            ['slug' => 'de-djawatan', 'nama' => 'De Djawatan', 'alamat' => 'Benculuk, Banyuwangi',
                'gambar' => 'https://images.unsplash.com/photo-1511497584788-876760111969?auto=format&fit=crop&w=800&q=80'],
            ['slug' => 'kali-sawah-adventure', 'nama' => 'Kali Sawah Adventure', 'alamat' => 'Benculuk, Banyuwangi',
                'gambar' => 'https://images.unsplash.com/photo-1500530855697-b586d89ba3ee?auto=format&fit=crop&w=800&q=80'],
        ] as $d) {
            $model = Destinasi::updateOrCreate(
                ['slug' => $d['slug']],
                ['nama' => $d['nama'], 'alamat' => $d['alamat'], 'status' => Destinasi::STATUS_AKTIF],
            );

            GambarDestinasi::updateOrCreate(
                ['destinasi_id' => $model->id, 'is_sampul' => true],
                ['path' => $d['gambar'], 'urutan' => 0],
            );

            $destinasi[$d['slug']] = $model;
        }

        // ---- Tiket (1 baris deskripsi = 1 fasilitas) ----
        foreach ([
            [$ijen, 'kawah-ijen', 'Tiket Masuk Kawah Ijen', 100000, 500,
                "E-Ticket masuk resmi Taman Wisata Alam Kawah Ijen\nBerlaku untuk 1 hari kunjungan\nBantuan layanan pelanggan selama jadwal kunjungan"],
            [$ijen, 'kawah-ijen', 'Tiket Shuttle Banyuwangi–Ijen (PP)', 120000, 60,
                "Armada Toyota HiAce ber-AC & kursi reclining\nBagasi kabin & koper per penumpang\nPenjemputan langsung di stasiun/hotel area kota"],
            [$contoh, 'de-djawatan', 'Tiket Masuk De Djawatan', 85000, 300,
                "E-Ticket masuk resmi destinasi terverifikasi\nBerlaku untuk 1 hari kunjungan"],
            [$contoh, 'kali-sawah-adventure', 'Tiket Kali Sawah Adventure', 150000, 80,
                "Tiket masuk & wahana sungai\nPeralatan keselamatan dasar"],
        ] as [$mitra, $slugDestinasi, $nama, $harga, $kuota, $deskripsi]) {
            JenisTiket::updateOrCreate(
                ['tenant_id' => $mitra->id, 'destinasi_id' => $destinasi[$slugDestinasi]->id, 'nama' => $nama],
                ['deskripsi' => $deskripsi, 'harga' => $harga, 'kuota_harian' => $kuota, 'status' => JenisTiket::STATUS_AKTIF],
            );
        }

        // ---- Paket + jadwal ----
        foreach ([
            [$ijen, 'paket-kawah-ijen-de-djawatan', 'Paket Tour Kawah Ijen & De Djawatan', 550000, ['kawah-ijen', 'de-djawatan'],
                "Transportasi antar-jemput (PP) area Banyuwangi\nTiket masuk Kawah Ijen & De Djawatan\nPemandu lokal berlisensi & masker gas respirator\nHeadlamp, air mineral, dan dokumentasi foto"],
            [$contoh, 'paket-kali-sawah-wisata-alam', 'Paket Tour Kali Sawah & Wisata Alam', 320000, ['kali-sawah-adventure'],
                "Mobil ber-AC + BBM & driver lokal\nTiket masuk Kali Sawah Adventure & wahana sungai\n1x makan siang khas Banyuwangi & air mineral\nAsuransi perjalanan wisata dasar"],
        ] as [$mitra, $slug, $nama, $harga, $slugDestinasi, $deskripsi]) {
            $paket = PaketWisata::updateOrCreate(
                ['tenant_id' => $mitra->id, 'slug' => $slug],
                [
                    'nama' => $nama,
                    'deskripsi' => $deskripsi,
                    'harga' => $harga,
                    'durasi_hari' => 1,
                    'min_peserta' => 1,
                    'maks_peserta' => 20,
                    'status' => PaketWisata::STATUS_AKTIF,
                ],
            );

            $sync = [];
            foreach ($slugDestinasi as $urutan => $s) {
                $sync[$destinasi[$s]->id] = ['urutan' => $urutan + 1];
            }
            $paket->destinasi()->sync($sync);

            // Jadwal harian 90 hari ke depan (tidak menimpa kuota_terisi yang sudah ada).
            for ($i = 1; $i <= 90; $i++) {
                JadwalPaket::firstOrCreate(
                    ['paket_id' => $paket->id, 'tanggal_berangkat' => now()->addDays($i)->toDateString()],
                    ['kuota' => 20, 'kuota_terisi' => 0, 'status' => JadwalPaket::STATUS_DIBUKA],
                );
            }
        }
    }
}