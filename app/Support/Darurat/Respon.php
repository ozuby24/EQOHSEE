<?php

namespace App\Support\Darurat;

use App\Models\Darurat\{Aktivasi, Jarak, Kontak, Korban, LogEcc, Roster, Sarana, Zona};
use Illuminate\Support\Carbon;

/**
 * Aturan aktivasi darurat dan ECC (Update 65).
 *
 * Yang dihitung di sini, bukan disimpan: zona dari kilometer, siapa yang
 * siaga di zona itu, sarana yang siap di zona itu, faskes terdekat dan
 * menit tempuhnya, waktu respon, dan apakah korban P1 sudah ditangani.
 */
final class Respon
{
    /** Kecepatan ambulans bawaan untuk perkiraan menit tempuh. */
    public const KECEPATAN_BAWAAN = 80;

    /** Jenis sarana yang ditawarkan ECC sebagai unit yang dapat dikerahkan. */
    public const SARANA_RESPON = ['ambulans', 'fire_truck', 'aed', 'scba', 'spinal_board', 'oksigen', 'rope_rescue', 'alat_hidrolik', 'gas_detector'];

    /** Nomor berurut per perusahaan dan tahun: ERA/2026/001, atau SIM/2026/001 untuk simulasi. */
    public static function nomor(bool $simulasi, ?int $companyId, ?Carbon $pada = null): string
    {
        $awalan = ($simulasi ? 'SIM' : 'ERA').'/'.($pada ?? now())->year.'/';
        $tertinggi = 0;
        foreach (Aktivasi::withoutGlobalScopes()->where('company_id', $companyId)->where('nomor', 'like', $awalan.'%')->pluck('nomor') as $n) {
            if (preg_match('/(\d+)$/', (string) $n, $m)) $tertinggi = max($tertinggi, (int) $m[1]);
        }

        return $awalan.sprintf('%03d', $tertinggi + 1);
    }

    /** Tulis satu baris log ECC. */
    public static function catat(Aktivasi $a, string $jenis, string $isi, bool $otomatis = true, ?Carbon $waktu = null): LogEcc
    {
        $u = auth()->user();

        return LogEcc::create([
            'company_id' => $a->company_id, 'aktivasi_id' => $a->id, 'waktu' => $waktu ?? now(),
            'jenis' => $jenis, 'isi' => $isi, 'oleh' => $u?->name, 'otomatis' => $otomatis, 'user_id' => $u?->id,
        ]);
    }

    /** Zona aktivasi: yang dipilih, atau yang mencakup kilometernya. */
    public static function zona(Aktivasi $a): ?Zona
    {
        if ($a->zona_id) return $a->zona;

        return $a->km !== null ? Kesiapan::zonaUntuk((float) $a->km) : null;
    }

    /**
     * Rekomendasi untuk ECC: zona dan Pos FAR, personel siaga di zona itu
     * (atau yang berjaga untuk semua zona), sarana respon yang siap di zona
     * itu, dan faskes rujukan berurut dari yang terdekat.
     *
     * @return array<string,mixed>
     */
    public static function rekomendasi(Aktivasi $a, ?int $kecepatan = null, ?Carbon $kini = null): array
    {
        $kini ??= now();
        $kec = $kecepatan ?: self::KECEPATAN_BAWAAN;
        $zona = self::zona($a);

        $siaga = Kesiapan::siaga($kini)
            ->filter(fn (Roster $r) => $zona === null || $r->zona_id === null || $r->zona_id === $zona->id)
            ->values();

        $sarana = Sarana::query()->whereIn('jenis', self::SARANA_RESPON)
            ->when($zona, fn ($q) => $q->where(fn ($w) => $w->where('zona_id', $zona->id)->orWhereNull('zona_id')))
            ->orderBy('jenis')->orderBy('kode')->get()
            ->map(fn (Sarana $s) => ['s' => $s, 'k' => Kesiapan::sarana($s, $kini)]);

        $faskes = [];
        if ($zona) {
            $jarak = Jarak::query()->where('zona_id', $zona->id)->get()->keyBy('kontak_id');
            $faskes = Kontak::query()->whereIn('id', $jarak->keys())->get()
                ->map(fn (Kontak $k) => [
                    'id' => $k->id, 'nama' => $k->nama, 'telepon' => $k->telepon, 'rujukan' => $k->rujukan,
                    'labelRujukan' => $k->rujukan ? (Katalog::RUJUKAN[$k->rujukan] ?? $k->rujukan) : null,
                    'jarak' => (float) $jarak[$k->id]->jarak_km, 'menit' => $jarak[$k->id]->menit($kec),
                ])->sortBy('jarak')->values()->all();
        }

        return [
            'zona' => $zona ? [
                'id' => $zona->id, 'kode' => $zona->kode, 'nama' => $zona->nama, 'pos' => $zona->pos_far,
                'ambulans' => $zona->ambulans, 'pic' => $zona->pic, 'telepon' => $zona->telepon, 'warna' => $zona->warna,
            ] : null,
            'kecepatan' => $kec,
            'siaga' => $siaga->map(fn (Roster $r) => [
                'nama' => $r->nama, 'posisi' => Katalog::POSISI_ROSTER[$r->posisi] ?? $r->posisi, 'telepon' => $r->telepon,
                'mitra' => $r->mitra?->singkatan ?: $r->mitra?->nama, 'zona' => $r->zona?->kode,
            ])->all(),
            'sarana' => $sarana->map(fn ($x) => [
                'id' => $x['s']->id, 'kode' => $x['s']->kode, 'nama' => $x['s']->nama, 'lokasi' => $x['s']->lokasi,
                'jenis' => Katalog::SARANA[$x['s']->jenis]['label'] ?? $x['s']->jenis,
                'siap' => $x['k']['status'] === Sarana::SIAP, 'alasan' => $x['k']['alasan'],
            ])->values()->all(),
            'faskes' => $faskes,
        ];
    }

    /** Naskah siaran radio dari isian ETHANE, siap dibacakan. */
    public static function naskah(Aktivasi $a): string
    {
        $baris = ['Darurat, darurat, darurat. Ini '.($a->pelapor ?: 'pelapor').' melapor ke ECC.'];
        $lokasi = $a->lokasi.($a->km !== null ? ', KM '.rtrim(rtrim(number_format((float) $a->km, 1, '.', ''), '0'), '.') : '');
        $baris[] = 'E, lokasi: '.$lokasi.'.';
        $baris[] = 'T, kejadian: '.($a->kejadian ?: (Katalog::JENIS_SKENARIO[$a->jenis] ?? $a->jenis)).'.';
        $baris[] = 'H, bahaya: '.($a->bahaya ?: 'belum diketahui').'.';
        $baris[] = 'A, akses: '.($a->akses ?: 'belum diketahui').'.';
        $baris[] = 'N, korban: '.$a->jumlah_korban.' orang.';
        $baris[] = 'E, kebutuhan: '.($a->kebutuhan ?: 'menunggu penilaian').'.';
        $baris[] = 'Mohon konfirmasi, ganti.';

        return implode("\n", $baris);
    }

    /** Detik dari laporan sampai korban mulai ditangani. */
    public static function detikTangani(Korban $k, Aktivasi $a): ?int
    {
        return $k->ditangani ? max(0, (int) $a->waktu_lapor->diffInSeconds($k->ditangani)) : null;
    }

    /**
     * Korban yang menuntut perhatian ECC sekarang: P1 atau P2 yang masih
     * di lokasi tanpa penanganan.
     */
    public static function mendesak(Korban $k): bool
    {
        return in_array($k->triase, ['P1', 'P2'], true) && $k->status === 'di_tkp';
    }

    /** "1 j 05 m" atau "12 m 30 d" dari detik. */
    public static function durasi(?int $detik): string
    {
        if ($detik === null) return '—';
        $j = intdiv($detik, 3600);
        $m = intdiv($detik % 3600, 60);
        $d = $detik % 60;

        return $j > 0 ? sprintf('%d j %02d m', $j, $m) : sprintf('%d m %02d d', $m, $d);
    }

    /**
     * Ringkasan aktivasi untuk dasbor: yang sedang terbuka dan angka
     * tahun berjalan dari aktivasi nyata saja.
     *
     * @return array<string,mixed>
     */
    public static function ringkas(?Carbon $kini = null): array
    {
        $kini ??= now();
        $terbuka = Aktivasi::query()->withCount('korban')->where('status', '!=', Aktivasi::DITUTUP)
            ->orderByDesc('waktu_lapor')->get();
        $tahun = Aktivasi::query()->where('simulasi', false)->whereYear('waktu_lapor', $kini->year)->get();
        $respon = $tahun->map(fn (Aktivasi $a) => $a->detikRespon())->filter(fn ($d) => $d !== null);
        $triase = Korban::query()->whereIn('aktivasi_id', $tahun->pluck('id'))
            ->selectRaw('triase, count(*) as n')->groupBy('triase')->pluck('n', 'triase')->all();

        return [
            'terbuka' => $terbuka->map(fn (Aktivasi $a) => [
                'id' => $a->id, 'nomor' => $a->nomor, 'judul' => $a->judul, 'tingkat' => $a->tingkat, 'simulasi' => $a->simulasi,
                'status' => $a->status, 'labelStatus' => Katalog::STATUS_AKTIVASI[$a->status] ?? $a->status,
                'lokasi' => $a->lokasi, 'sejak' => $a->waktu_lapor->format('H:i'), 'korban' => (int) $a->korban_count,
                'url' => route('darurat.aktivasi.ecc', $a->id),
            ])->all(),
            'tahun' => $kini->year,
            'jumlah' => $tahun->count(),
            'responRata' => $respon->isEmpty() ? null : self::durasi((int) round($respon->avg())),
            'triase' => ['P1' => (int) ($triase['P1'] ?? 0), 'P2' => (int) ($triase['P2'] ?? 0), 'P3' => (int) ($triase['P3'] ?? 0), 'P4' => (int) ($triase['P4'] ?? 0)],
        ];
    }
}
