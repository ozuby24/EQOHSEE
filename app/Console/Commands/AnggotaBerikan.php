<?php

namespace App\Console\Commands;

use App\Models\Anggota\Paket;
use App\Models\Company;
use App\Models\User;
use App\Support\Anggota\Siklus;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Berikan paket secara manual tanpa tagihan — pelanggan kontrak VVIP,
 * pelanggan lama yang dipindah ke Cloud, atau kompensasi. Dicatat di
 * anggota_riwayat sebagai ubah_admin beserta alasannya.
 *
 *   php artisan anggota:berikan GOLD PTABC --sampai=2027-12-31 --alasan="Pelanggan awal"
 *   php artisan anggota:berikan DIAMOND --semua-perusahaan --bulan=12 --alasan="Migrasi ke Cloud"
 */
class AnggotaBerikan extends Command
{
    protected $signature = 'anggota:berikan
        {paket : SILVER/GOLD/DIAMOND/VVIP}
        {perusahaan? : Kode atau id perusahaan (tidak dipakai bersama --semua-perusahaan)}
        {--sampai= : Tanggal berakhir (YYYY-MM-DD)}
        {--bulan=12 : Lama berlaku bila --sampai tidak diisi}
        {--siklus= : bulanan/tahunan/kontrak (bawaan: kontrak untuk VVIP, tahunan selainnya)}
        {--alasan= : Alasan pemberian — wajib}
        {--admin= : Surel admin yang memberikan (untuk jejak)}
        {--semua-perusahaan : Semua perusahaan non-demo yang belum berlangganan}';

    protected $description = 'Berikan paket membership Cloud kepada perusahaan tanpa tagihan (dicatat di riwayat)';

    public function handle(): int
    {
        $paket = Paket::kode((string) $this->argument('paket'));
        if (! $paket) {
            $this->error('Paket tidak dikenal. Jalankan php artisan anggota:paket lebih dulu.');

            return self::FAILURE;
        }

        $alasan = trim((string) $this->option('alasan'));
        if ($alasan === '') {
            $this->error('Isi --alasan: setiap pemberian manual harus dapat dijelaskan di riwayat.');

            return self::FAILURE;
        }

        $sampai = $this->option('sampai')
            ? Carbon::parse((string) $this->option('sampai'))->startOfDay()
            : today()->addMonthsNoOverflow(max(1, (int) $this->option('bulan')));
        if (! $sampai->isFuture()) {
            $this->error('Tanggal berakhir harus di masa depan.');

            return self::FAILURE;
        }

        $siklus = $this->option('siklus') ?: ($paket->kode === Paket::VVIP ? 'kontrak' : 'tahunan');
        if (! in_array($siklus, ['bulanan', 'tahunan', 'kontrak'], true)) {
            $this->error('Siklus harus bulanan, tahunan, atau kontrak.');

            return self::FAILURE;
        }

        $admin = $this->option('admin') ? User::query()->where('email', $this->option('admin'))->first() : null;

        if ($this->option('semua-perusahaan')) {
            $daftar = Company::query()->where('demo', false)
                ->whereDoesntHave('langgananHidup')->get();
        } else {
            $kunci = (string) $this->argument('perusahaan');
            if ($kunci === '') {
                $this->error('Sebutkan kode/id perusahaan, atau pakai --semua-perusahaan.');

                return self::FAILURE;
            }
            $c = Company::query()->where('code', $kunci)->orWhere('id', ctype_digit($kunci) ? (int) $kunci : 0)->first();
            if (! $c) {
                $this->error("Perusahaan {$kunci} tidak ditemukan.");

                return self::FAILURE;
            }
            if ($c->demo) {
                $this->error('Perusahaan demo adalah rumah bersama pengguna Bronze — tidak dapat berlangganan.');

                return self::FAILURE;
            }
            $daftar = collect([$c]);
        }

        foreach ($daftar as $c) {
            Siklus::berikan($c, $paket, $siklus, $sampai, $admin, $alasan);
            $this->line("  {$c->name}: {$paket->nama} sampai {$sampai->toDateString()}");
        }

        $this->info($daftar->count().' perusahaan diberi paket '.$paket->kode.'.');

        return self::SUCCESS;
    }
}
