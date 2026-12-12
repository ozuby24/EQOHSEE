<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Mohis\Pekerja;
use App\Models\User;
use App\Support\{Alur, DataContoh};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Isi data contoh MOHIS pada perusahaan contoh yang belum berisi MOHIS.
 *
 * Perusahaan contoh yang dipasang sebelum MOHIS ada (Update 41) tidak
 * punya satu pun pekerja MOHIS sampai data contohnya dimuat ulang, dan
 * memuat ulang SELURUH data contoh ikut membuang suntingan peragaan di
 * modul lain. Perintah ini hanya mengisi tabel MOHIS-nya lewat
 * DataContoh::muatMohis.
 *
 * AMAN DIULANG, dan karena itu dijalankan deploy.sh: perusahaan yang
 * sudah punya pekerja MOHIS dilewati, kecuali dengan --ulang. Hanya
 * perusahaan bertanda contoh (`demo`) yang tersentuh; perusahaan
 * sungguhan tidak pernah.
 */
class IsiContohMohis extends Command
{
    protected $signature = 'mohis:contoh
        {--perusahaan=* : ID perusahaan contoh yang dikerjakan saja}
        {--ulang : Muat ulang walau perusahaannya sudah berisi data MOHIS}';

    protected $description = 'Isi data contoh MOHIS (52 pekerja rekaan, MCU, pajanan, PAK) pada perusahaan contoh tanpa menyentuh modul lain.';

    public function handle(): int
    {
        $id = array_values(array_filter(array_map('intval', (array) $this->option('perusahaan'))));
        $perusahaan = Company::withoutGlobalScopes()->where('demo', true)->where('sandbox_demo', false)
            ->when($id !== [], fn ($q) => $q->whereIn('id', $id))
            ->orderBy('id')->get();

        if ($perusahaan->isEmpty()) {
            $this->line('  Tidak ada perusahaan contoh'.($id !== [] ? ' dengan ID itu' : '')
                .'. Tandai satu perusahaan sebagai perusahaan contoh di Admin › Sistem, lalu jalankan ulang.');

            return self::SUCCESS;
        }

        $gagal = 0;
        foreach ($perusahaan as $c) {
            $ada = Pekerja::withoutGlobalScopes()->where('company_id', $c->id)->count();
            if ($ada > 0 && !$this->option('ulang')) {
                $this->line(sprintf('  %-36s sudah berisi %d pekerja MOHIS, dilewati', $c->name, $ada));

                continue;
            }

            try {
                $hasil = DB::transaction(fn () => DataContoh::muatMohis($c, $this->peninjau($c)));
            } catch (\Throwable $e) {
                $gagal++;
                $this->error(sprintf('  %-36s gagal: %s', $c->name, $e->getMessage()));

                continue;
            }

            $n = Pekerja::withoutGlobalScopes()->where('company_id', $c->id)->count();
            $this->info(sprintf('  %-36s %d pekerja, %d baris MOHIS dibuat', $c->name, $n, $hasil['dibuat']));
            foreach ($hasil['catatan'] as $catatan) {
                $this->warn('    catatan: '.$catatan);
            }
        }

        return $gagal > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Yang "menekan tombol muat": KTT atau administrator perusahaan itu,
     * lalu akun pertamanya. Tanda tangan dokter tetap diambil dari
     * pemegang peran dokter MOHIS bila ada (lihat ContohMohis).
     */
    private function peninjau(Company $c): ?User
    {
        $orang = User::withoutGlobalScopes()->where('company_id', $c->id)->orderBy('id')->get();

        return $orang->first(fn (User $u) => Alur::peninjau($u)) ?? $orang->first();
    }
}
