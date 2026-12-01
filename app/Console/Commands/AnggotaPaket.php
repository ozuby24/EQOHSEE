<?php

namespace App\Console\Commands;

use App\Models\Anggota\{Fitur, Paket};
use App\Models\Pembelian\Produk;
use App\Support\Anggota\{Hak, Katalog, Workspace};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Menerbitkan paket membership dari App\Support\Anggota\Katalog ke
 * anggota_paket/anggota_fitur, dan butir jualnya ke beli_produk:
 *
 *   ANG-{PAKET}-{BULANAN|TAHUNAN}   jenis paket_anggota
 *   ADD-{KODE}                       jenis tambahan (Paket Safety, Paket ESG)
 *
 * Aman dijalankan ulang:
 *  - harga paket dan butir jual hanya diisi saat barisnya BARU — harga
 *    yang sudah diubah pemilik (Pembelian → Daftar harga) tidak ditimpa;
 *  - fitur yang ditandai diubah_admin tidak ditimpa; selebihnya mengikuti
 *    matriks terbaru di Katalog.
 */
class AnggotaPaket extends Command
{
    protected $signature = 'anggota:paket';

    protected $description = 'Terbitkan paket membership Cloud (Bronze–VVIP), matriks hak, dan butir jualnya';

    /** Add-on yang sudah dapat dibeli lewat checkout pada Tahap 1. */
    private const TAMBAHAN_DIJUAL = ['PAKET_SAFETY', 'PAKET_ESG'];

    public function handle(): int
    {
        $baruPaket = 0; $baruFitur = 0; $ubahFitur = 0; $baruProduk = 0;

        DB::transaction(function () use (&$baruPaket, &$baruFitur, &$ubahFitur, &$baruProduk) {
            foreach (Katalog::paket() as $kode => $def) {
                $paket = Paket::query()->where('kode', $kode)->first();

                if (! $paket) {
                    $paket = Paket::create([
                        'kode' => $kode, 'nama' => $def['nama'], 'lencana' => $def['lencana'],
                        'harga_bulanan' => $def['harga_bulanan'], 'harga_tahunan' => $def['harga_tahunan'],
                        'uji_coba_hari' => Workspace::hariUjiCoba($kode),
                        'dapat_dibeli_sendiri' => $def['dapat_dibeli_sendiri'],
                        'aktif' => true, 'urutan' => $def['urutan'],
                    ]);
                    $baruPaket++;
                } else {
                    /* uji_coba_hari ikut diselaraskan (Update 35): uji coba berpindah
                       dari Gold 14 hari ke Silver 7 hari, dan server lama harus ikut. */
                    $paket->update(['nama' => $def['nama'], 'lencana' => $def['lencana'], 'urutan' => $def['urutan'],
                        'dapat_dibeli_sendiri' => $def['dapat_dibeli_sendiri'],
                        'uji_coba_hari' => Workspace::hariUjiCoba($kode)]);
                }

                $ada = $paket->fitur()->get()->keyBy('kunci');
                foreach ($def['fitur'] as $kunci => $nilai) {
                    $f = $ada->get($kunci);
                    if (! $f) {
                        Fitur::create(['paket_id' => $paket->id, 'kunci' => $kunci, 'nilai' => (string) $nilai]);
                        $baruFitur++;
                    } elseif (! $f->diubah_admin && $f->nilai !== (string) $nilai) {
                        $f->update(['nilai' => (string) $nilai]);
                        $ubahFitur++;
                    }
                }

                /* Butir jual hanya di server Cloud: server dedicated pelanggan
                   tidak menjual membership, dan Daftar Harga-nya tidak boleh
                   tiba-tiba berisi paket Cloud. Saat Cloud dinyalakan, jalankan
                   ulang perintah ini (PASANG Update 28). */
                if (! $def['dapat_dibeli_sendiri'] || ! Hak::cloud()) continue;

                foreach (['bulanan' => 1, 'tahunan' => 12] as $siklus => $bulan) {
                    $harga = $siklus === 'tahunan' ? $def['harga_tahunan'] : $def['harga_bulanan'];
                    if (! $harga) continue;

                    $baruProduk += $this->produk("ANG-{$kode}-".strtoupper($siklus), [
                        'nama' => 'EQOHSEE Cloud '.$def['nama'].' — '.$siklus,
                        'jenis' => Produk::PAKET_ANGGOTA, 'paket_kode' => $kode, 'siklus' => $siklus,
                        'keterangan' => $def['sebutan'], 'masa_bulan' => $bulan, 'urutan' => 100 + $def['urutan'] * 10 + $bulan,
                    ], (int) $harga);
                }
            }

            // Promosi EQOHSEE sendiri untuk iklan pembuka modul (cadangan) — tidak ditimpa bila sudah ada.
            foreach (\App\Support\Iklan\Pembuka::PROMOSI as $kodePromo => $isi) {
                \App\Models\Iklan\Kampanye::query()->firstOrCreate(['kode' => $kodePromo], $isi);
            }

            $urut = 200;
            foreach (Hak::cloud() ? self::TAMBAHAN_DIJUAL : [] as $kode) {
                $def = Katalog::PAKET_TAMBAHAN[$kode];
                $baruProduk += $this->produk("ADD-{$kode}", [
                    'nama' => $def['nama'], 'jenis' => Produk::TAMBAHAN, 'kode_tambahan' => $kode,
                    'keterangan' => 'Add-on Gold/Diamond, per bulan: '.collect($def['kunci'])
                        ->map(fn ($k) => Katalog::namaKunci($k))->implode(', ').'.',
                    'masa_bulan' => 1, 'urutan' => $urut += 10,
                ], (int) $def['harga']);
            }
        });

        Hak::lupakan();

        $this->info("Paket membership: {$baruPaket} paket baru, {$baruFitur} fitur baru, {$ubahFitur} fitur diperbarui, {$baruProduk} butir jual baru.");
        if (Hak::cloud()) {
            // Terlihat di keluaran deploy: .env templat lama (14 hari) langsung ketahuan.
            $uji = Workspace::ujiCoba();
            $this->line("Uji coba workspace baru: {$uji['nama']} {$uji['hari']} hari.");
        } else {
            $this->line('Mode dedicated: paket & matriks hak diterbitkan, butir jual Cloud tidak. '
                .'Setelah ANGGOTA_MODE=cloud, jalankan ulang php artisan anggota:paket.');
        }

        return self::SUCCESS;
    }

    /** @return int 1 bila barisnya baru */
    private function produk(string $kode, array $data, int $harga): int
    {
        $lama = Produk::query()->where('kode', $kode)->first();
        if ($lama) {
            // Harga & keaktifan milik pemilik; hanya identitasnya yang disegarkan.
            $lama->update(collect($data)->except(['masa_bulan'])->all());

            return 0;
        }

        Produk::create($data + ['kode' => $kode, 'modul_kunci' => null, 'harga' => $harga, 'aktif' => $harga > 0]);

        return 1;
    }
}
