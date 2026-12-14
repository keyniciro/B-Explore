{{-- Panel "Cara membayar" untuk uji coba Midtrans Sandbox. Hanya tampil di mode sandbox. --}}
@unless (config('services.midtrans.is_production'))
    @php
        $simulator = 'https://simulator.sandbox.midtrans.com';

        $tautan = fn (string $path): string => '<a href="'.$simulator.$path.'" target="_blank" rel="noopener" class="break-all font-semibold text-emerald-700 underline">'.$simulator.$path.'</a>';
        $kode = fn (string $teks): string => '<code class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-xs text-slate-800">'.e($teks).'</code>';

        $metode = [
            [
                'judul' => 'QRIS, GoPay, ShopeePay',
                'langkah' => [
                    'Klik <strong>Bayar sekarang</strong>, lalu pilih <strong>GoPay/QRIS</strong> (atau <strong>ShopeePay</strong>) di popup.',
                    '<strong>Klik kanan gambar QR</strong> di popup, lalu pilih <strong>Copy image address</strong> (Chrome) atau <strong>Salin alamat gambar</strong>.',
                    'Buka tab baru, lalu buka alamat '.$tautan('/v2/qris/index').'.',
                    '<strong>Tempel</strong> alamat tadi di kolom yang tersedia, lalu klik tombol untuk memproses QR-nya.',
                    'Di halaman rincian (Acquirer, Reference ID, Issuer), klik tombol <strong>Pay</strong>.',
                    'Tutup tab simulator dan kembali ke halaman ini.',
                ],
            ],
            [
                'judul' => 'Kartu kredit / debit',
                'langkah' => [
                    'Klik <strong>Bayar sekarang</strong>, lalu pilih <strong>Kartu kredit/debit</strong> di popup.',
                    'Nomor kartu: '.$kode('4811 1111 1111 1114'),
                    'Berlaku sampai '.$kode('01/30').', CVV '.$kode('123').'.',
                    'Klik bayar. Di halaman verifikasi 3D Secure, isi <strong>OTP</strong> '.$kode('112233').', lalu klik OK.',
                    'Popup menampilkan pembayaran berhasil. Kembali ke halaman ini.',
                ],
                'catatan' => 'Mau menguji pembayaran yang ditolak bank? Pakai kartu '.$kode('4911 1111 1111 1113').' dengan data lainnya sama.',
            ],
            [
                'judul' => 'Virtual Account BCA',
                'langkah' => [
                    'Klik <strong>Bayar sekarang</strong>, pilih <strong>Bank Transfer</strong>, lalu pilih <strong>BCA</strong>.',
                    '<strong>Salin nomor Virtual Account</strong> yang tampil di popup.',
                    'Buka tab baru ke alamat '.$tautan('/bca/va/index').'.',
                    '<strong>Tempel</strong> nomor VA di kolom yang tersedia, lalu ikuti tombol di halaman itu sampai pembayaran dikonfirmasi.',
                    'Kembali ke halaman ini.',
                ],
            ],
            [
                'judul' => 'Virtual Account BNI',
                'langkah' => [
                    'Klik <strong>Bayar sekarang</strong>, pilih <strong>Bank Transfer</strong>, lalu pilih <strong>BNI</strong>.',
                    '<strong>Salin nomor Virtual Account</strong> yang tampil di popup.',
                    'Buka tab baru ke alamat '.$tautan('/bni/va/index').'.',
                    '<strong>Tempel</strong> nomor VA di kolom yang tersedia, lalu ikuti tombol di halaman itu sampai pembayaran dikonfirmasi.',
                    'Kembali ke halaman ini.',
                ],
            ],
            [
                'judul' => 'Virtual Account Permata, BRI, CIMB, dan Mandiri Bill',
                'langkah' => [
                    'Pilih bank yang sama di popup, lalu salin nomor VA-nya (untuk Mandiri Bill: salin <em>company code</em> dan nomor tagihan).',
                    'Buka tab baru ke alamat '.$tautan('/openapi/va/index').', lalu <strong>pilih bank yang sama</strong> di halaman itu.',
                    '<strong>Tempel</strong> nomor VA, lalu ikuti tombol sampai pembayaran dikonfirmasi.',
                    'Khusus Mandiri Bill, buka '.$tautan('/openapi/va/index?bank=mandiri').'. Isi <em>company code</em> di kolom <em>bill code</em> dan nomor tagihan di kolom <em>bill key</em>.',
                    'Kembali ke halaman ini.',
                ],
            ],
            [
                'judul' => 'Indomaret dan Alfamart',
                'langkah' => [
                    'Pilih <strong>Indomaret</strong> atau <strong>Alfamart</strong> di popup, lalu <strong>salin kode pembayaran</strong> yang tampil.',
                    'Buka simulatornya: '.$tautan('/indomaret/phoenix/index').' (Indomaret) atau '.$tautan('/alfamart/index').' (Alfamart).',
                    '<strong>Tempel</strong> kode pembayaran, lalu konfirmasi.',
                    'Kembali ke halaman ini.',
                ],
            ],
            [
                'judul' => 'OVO',
                'langkah' => [
                    'Pilih <strong>OVO</strong> di popup, lalu isi <strong>nomor HP acak</strong> apa pun.',
                    'Pembayaran dianggap berhasil. Kembali ke halaman ini.',
                ],
            ],
        ];
    @endphp

    <div wire:ignore class="mt-5 border-t border-slate-100 pt-4">
        <h3 class="text-sm font-extrabold text-slate-900">Cara membayar (mode uji)</h3>

        <p class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-relaxed text-amber-800">
            Ini transaksi uji Midtrans Sandbox, jadi tidak ada uang yang terpotong.
            <strong>Jangan scan QR atau membayar memakai aplikasi sungguhan</strong>
            (GoPay, Dana, m-banking, dan sejenisnya). Gunakan cara di bawah sesuai metode yang Anda pilih di popup.
        </p>

        <div class="mt-3 space-y-2">
            @foreach ($metode as $m)
                <details name="cara-bayar" class="group rounded-xl border border-slate-200">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-slate-800 hover:bg-slate-50 [&::-webkit-details-marker]:hidden">
                        <span>{{ $m['judul'] }}</span>
                        <svg class="size-4 shrink-0 text-slate-500 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                        </svg>
                    </summary>

                    <div class="px-3 pb-3">
                        <ol class="list-decimal space-y-1.5 pl-5 text-sm leading-relaxed text-slate-700">
                            @foreach ($m['langkah'] as $langkah)
                                <li>{!! $langkah !!}</li>
                            @endforeach
                        </ol>

                        @if (! empty($m['catatan']))
                            <p class="mt-2 text-xs italic text-slate-500">{!! $m['catatan'] !!}</p>
                        @endif
                    </div>
                </details>
            @endforeach
        </div>

        <p class="mt-3 text-xs leading-relaxed text-slate-600">
            <strong>Setelah membayar</strong>, kembali ke halaman ini. Status berubah menjadi
            <strong>Pembayaran diterima</strong> otomatis dalam sekitar 10 detik. Kalau belum berubah, klik
            <strong>Cek status pembayaran</strong>. Batas bayar {{ (int) config('services.midtrans.expiry_menit', 60) }} menit;
            lewat dari itu pesanan kedaluwarsa dan Anda perlu checkout ulang.
        </p>
    </div>
@endunless