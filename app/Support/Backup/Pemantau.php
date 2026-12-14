<?php

namespace App\Support\Backup;

use App\Models\Backup\{Jalan, Salinan, Tujuan};
use App\Models\Pengaturan;
use App\Support\Waktu;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Angka dashboard dan pemeriksaan berkala (`backup:pantau`).
 */
final class Pemantau
{
    /** Backup penuh sukses terakhir (sukses atau sebagian). */
    public static function suksesTerakhir(string $profil = 'penuh'): ?Jalan
    {
        return Jalan::query()->where('profil', $profil)->whereIn('status', ['sukses', 'sebagian'])
            ->latest('selesai_pada')->first();
    }

    /** @return array<string,mixed> */
    public static function ringkas(): array
    {
        $terakhir = Jalan::query()->latest('id')->first();
        $penuh = self::suksesTerakhir('penuh');
        $umurJam = $penuh?->selesai_pada ? round($penuh->selesai_pada->diffInMinutes(now(), true) / 60, 1) : null;

        $tigaPuluh = Jalan::query()->where('created_at', '>=', now()->subDays(30))->where('pemicu', 'jadwal')->get(['status']);
        $selesai = $tigaPuluh->whereIn('status', Jalan::SELESAI)->count();
        $sukses = $tigaPuluh->where('status', 'sukses')->count();

        $sebelum = $penuh ? Jalan::query()->where('profil', 'penuh')->whereIn('status', ['sukses', 'sebagian'])
            ->where('id', '<', $penuh->id)->latest('id')->first() : null;

        $luar = $penuh ? $penuh->salinan()->where('status', 'sukses')
            ->whereHas('tujuan', fn ($q) => $q->where('jenis', '!=', 'lokal'))->with('tujuan')->get()
            ->map(fn (Salinan $s) => $s->tujuan?->nama)->filter()->values()->all() : [];

        $uji = json_decode((string) Pengaturan::ambil('backup.verifikasi_terakhir', ''), true);

        return [
            'terakhir' => $terakhir ? [
                'kode' => $terakhir->kode, 'status' => $terakhir->status, 'tahap' => $terakhir->tahap,
                'persen' => $terakhir->persen, 'profil' => $terakhir->profil,
                'waktu' => self::jam($terakhir->selesai_pada ?? $terakhir->created_at),
            ] : null,
            'umurJam'      => $umurJam,
            'ambangJam'    => Setelan::ambangJam(),
            'ukuran'       => $penuh?->ukuran_byte,
            'ukuranTeks'   => Format::ukuran($penuh?->ukuran_byte),
            'selisihPersen'=> ($penuh && $sebelum && $sebelum->ukuran_byte) ? round(($penuh->ukuran_byte - $sebelum->ukuran_byte) / $sebelum->ukuran_byte * 100, 1) : null,
            'suksesPersen' => $selesai > 0 ? round($sukses / $selesai * 100, 1) : null,
            'jalanJadwal'  => $selesai,
            'salinanLuar'  => $luar,
            'ujiPulih'     => is_array($uji) ? $uji : null,
        ];
    }

    /** Seri 30 hari untuk grafik: satu titik per backup penuh. @return list<array<string,mixed>> */
    public static function seri(int $hari = 30): array
    {
        return Jalan::query()->where('profil', 'penuh')->whereIn('status', ['sukses', 'sebagian'])
            ->where('created_at', '>=', now()->subDays($hari))->orderBy('id')->get()
            ->map(fn (Jalan $j) => [
                'kode'   => $j->kode,
                'tanggal'=> $j->created_at->copy()->setTimezone(Waktu::zona())->format('d M'),
                'mb'     => round(($j->ukuran_byte ?? 0) / 1048576, 1),
                'menit'  => round(($j->durasi_detik ?? 0) / 60, 1),
                'berkas' => $j->jumlah_berkas,
            ])->values()->all();
    }

    /** Status terburuk per hari, 30 hari terakhir. @return list<array{tanggal:string,label:string,status:?string,jumlah:int}> */
    public static function kalender(int $hari = 30): array
    {
        $zona = Waktu::zona();
        $per = Jalan::query()->where('created_at', '>=', now()->subDays($hari + 1))->get(['status', 'created_at'])
            ->groupBy(fn (Jalan $j) => $j->created_at->copy()->setTimezone($zona)->toDateString());

        $urutan = ['gagal' => 3, 'sebagian' => 2, 'sukses' => 1];
        $hasil = [];
        for ($i = $hari - 1; $i >= 0; $i--) {
            $t = now($zona)->subDays($i);
            $kunci = $t->toDateString();
            $isi = $per->get($kunci, collect());
            $terburuk = $isi->filter(fn ($j) => isset($urutan[$j->status]))->sortByDesc(fn ($j) => $urutan[$j->status])->first()?->status;
            $hasil[] = ['tanggal' => $kunci, 'label' => $t->format('d M'), 'status' => $terburuk, 'jumlah' => $isi->count()];
        }

        return $hasil;
    }

    /** Pemeriksaan per jam: backup terlalu tua, ruang disk, kuota, izin Drive. @return list<string> peringatan yang dikirim */
    public static function periksa(): array
    {
        if (! Schema::hasTable('backup_jalan')) return [];

        $dikirim = [];
        $url = route('admin.backup');

        if (! Setelan::siap()) return $dikirim; // belum dinyalakan: tidak ada yang perlu diingatkan

        $penuh = self::suksesTerakhir('penuh');
        $ambang = Setelan::ambangJam();
        if (! $penuh || $penuh->selesai_pada->lt(now()->subHours($ambang))) {
            $umur = $penuh ? $penuh->selesai_pada->diffForHumans() : 'belum pernah';
            if (Pemberitahu::sekaliPer('tua', 24, '[EQOHSEE] Tidak ada backup penuh yang sukses',
                "Backup penuh terakhir yang sukses: {$umur}. Ambang peringatan {$ambang} jam.\n\nPeriksa: {$url}")) {
                $dikirim[] = 'tua';
            }
        }

        $folder = (string) config('backup.folder');
        $cek = is_dir($folder) ? $folder : storage_path();
        $total = @disk_total_space($cek);
        $sisa = @disk_free_space($cek);
        if ($total && $sisa !== false && $sisa / $total < 0.15) {
            if (Pemberitahu::sekaliPer('disk', 24, '[EQOHSEE] Ruang disk VPS tinggal sedikit',
                'Ruang kosong '.Format::ukuran((int) $sisa).' ('.round($sisa / $total * 100).'%). Backup bisa gagal bila disk penuh.'."\n\n{$url}")) {
                $dikirim[] = 'disk';
            }
        }

        foreach (Tujuan::query()->where('aktif', true)->where('jenis', '!=', 'lokal')->get() as $t) {
            if ($t->status_koneksi === 'perlu_hubung') {
                if (Pemberitahu::sekaliPer('hubung-'.$t->id, 24, "[EQOHSEE] {$t->nama} perlu dihubungkan ulang",
                    ($t->pesan_koneksi ?? 'Izin akses tujuan backup tidak berlaku lagi.')."\n\n{$url}")) {
                    $dikirim[] = 'hubung-'.$t->id;
                }
                continue;
            }

            try {
                $k = $t->penggerak()->kuota();
            } catch (Throwable) {
                $k = null;
            }
            if ($k && $k['batas'] && $k['terpakai'] / $k['batas'] > 0.85) {
                if (Pemberitahu::sekaliPer('kuota-'.$t->id, 24, "[EQOHSEE] Kuota {$t->nama} hampir penuh",
                    'Terpakai '.round($k['terpakai'] / $k['batas'] * 100).'%. Kurangi retensi atau tambah kuota.'."\n\n{$url}")) {
                    $dikirim[] = 'kuota-'.$t->id;
                }
            }
        }

        return $dikirim;
    }

    public static function jam($t): ?string
    {
        return $t ? $t->copy()->setTimezone(Waktu::zona())->format('d M Y H:i') : null;
    }
}
