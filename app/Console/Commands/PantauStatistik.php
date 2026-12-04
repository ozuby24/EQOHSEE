<?php

namespace App\Console\Commands;

use App\Models\{Company, User};
use App\Models\Statistik\{Manpower, Peringatan, Setelan};
use App\Notifications\PemberitahuanMiners;
use App\Services\PengingatTindakLanjut;
use App\Support\Statistik\Kepatuhan;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

/**
 * Pemantau SLA OHSEC Statistik (FSD §2.4): laporan kecelakaan 2×24 jam,
 * KAPTK < 24 jam, jam kerja harian H+1 09.00, laporan bulanan H+5,
 * triwulanan H+30, masa berlaku MCU/kompetensi/izin, dan CAPA.
 *
 * Tiap butir diberitahukan SEKALI per tahap eskalasinya — baris
 * stat_peringatan (perusahaan, aturan, objek, tahap) yang unik menjadi
 * kuncinya, jadi aman dijalankan tiap 15 menit dan penjadwal yang
 * terlewat cukup menyusul. Penerimanya pengguna aktif perusahaan itu
 * dengan peran OHSEC Statistik yang disebut butirnya.
 */
class PantauStatistik extends Command
{
    protected $signature = 'statistik:pantau {--pratinjau : Tampilkan tanpa mencatat dan mengirim}';

    protected $description = 'Periksa tenggat SLA OHSEC Statistik dan beri tahu peran terkait sekali per tahap eskalasi.';

    public function handle(): int
    {
        $baris = [];
        $siap = PengingatTindakLanjut::suratSiap();
        $pratinjau = (bool) $this->option('pratinjau');

        foreach (self::pemakai()->orderBy('name')->get(['id', 'name']) as $c) {
            foreach (Kepatuhan::untuk($c->id)->butir() as $b) {
                if ($b['nada'] === 'hijau') continue;

                if ($pratinjau) {
                    $baris[] = [$c->name, $b['judul'], $b['tahap'], $b['tenggat'] ?? '—', implode(', ', $b['penerima'])];
                    continue;
                }

                try {
                    $p = Peringatan::withoutGlobalScopes()->firstOrCreate(
                        ['company_id' => $c->id, 'aturan' => $b['aturan'], 'objek' => mb_substr($b['objek'], 0, 60), 'tahap' => $b['tahap']],
                        ['nada' => $b['nada'], 'pesan' => mb_substr($b['judul'].' — '.$b['pesan'], 0, 500), 'tenggat' => $b['tenggat']],
                    );
                } catch (QueryException) {
                    continue; // jalan lain sudah mencatatnya pada saat yang sama
                }
                if (!$p->wasRecentlyCreated) continue;

                $kepada = $this->penerima($c->id, $b['penerima']);
                $baris[] = [$c->name, $b['judul'], $b['tahap'], $b['tenggat'] ?? '—', $kepada->pluck('email')->implode(', ') ?: '— belum ada penerima —'];
                if (!$siap) continue;

                $terkirim = 0;
                foreach ($kepada as $u) {
                    try {
                        $u->notify(new PemberitahuanMiners('['.mb_strtoupper($b['tahap']).'] '.$b['judul'], array_values(array_filter([
                            $b['pesan'],
                            $b['perusahaan'] ? 'Perusahaan: '.$b['perusahaan'].'.' : null,
                            $b['tenggat'] ? 'Tenggat: '.$b['tenggat'].' (waktu tambang).' : null,
                            'Acuan: '.$b['acuan'].'.',
                        ])), $b['tautan'] ? parse_url($b['tautan'], PHP_URL_PATH).(parse_url($b['tautan'], PHP_URL_QUERY) ? '?'.parse_url($b['tautan'], PHP_URL_QUERY) : '') : '/statistik/kepatuhan'));
                        $terkirim++;
                    } catch (\Throwable $e) {
                        $this->warn('Gagal mengirim ke '.$u->email.': '.$e->getMessage());
                    }
                }
                $p->forceFill(['penerima' => $terkirim])->save();
            }
        }

        $baris ? $this->table(['Perusahaan', 'Butir', 'Tahap', 'Tenggat', 'Penerima'], $baris)
               : $this->info('Tidak ada tahap eskalasi SLA yang baru.');

        return self::SUCCESS;
    }

    /**
     * Perusahaan yang memakai OHSEC Statistik: punya pengguna berperan
     * Statistik, setelan, atau jam kerja harian. Tanpa saringan ini setiap
     * perusahaan menerima pengingat "laporan statistik bulanan" tiap awal
     * bulan — KTT-nya ikut sebagai penerima — meski modulnya tidak pernah
     * dibuka. Perusahaan contoh dilewati: datanya rekaan, dan penghuninya
     * pengguna bersama yang bukan penanggung jawab tenggat apa pun.
     */
    public static function pemakai()
    {
        return Company::withoutGlobalScopes()->where('demo', false)->where(fn ($q) => $q
            ->whereIn('id', User::withoutGlobalScopes()->whereNotNull('company_id')->whereNotNull('statistik_role')->where('statistik_role', '!=', '')->select('company_id'))
            ->orWhereIn('id', Setelan::withoutGlobalScopes()->whereNotNull('company_id')->select('company_id'))
            ->orWhereIn('id', Manpower::withoutGlobalScopes()->whereNotNull('company_id')->select('company_id')));
    }

    /** Pengguna aktif perusahaan dengan peran Statistik yang diminta; KTT LMS ikut untuk peran ktt. */
    private function penerima(int $c, array $peran)
    {
        if ($peran === []) return collect();

        return User::withoutGlobalScopes()->where('company_id', $c)->where('active', true)
            ->where(fn ($q) => $q->whereIn('statistik_role', $peran)->when(in_array('ktt', $peran, true), fn ($w) => $w->orWhere('lms_role', 'ktt')))
            ->get()->unique('id');
    }
}
