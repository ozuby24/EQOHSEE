<?php

namespace App\Support;

use App\Models\ApdDistribusi;
use App\Models\ApdKebutuhan;
use App\Models\ApdObservasi;
use App\Models\ApdPemusnahan;
use App\Models\GudangBarang;
use App\Models\Miners\Pekerja;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Manajemen APD pekerja (Update 81).
 *
 * Mengikuti siklus manajemen APD Permenakertrans PER.08/MEN/VII/2010
 * Pasal 7 ayat (2): identifikasi kebutuhan (matriks per jabatan),
 * penggunaan dan penggantian (distribusi per pekerja dari stok Gudang
 * beserta masa pakainya), inspeksi (observasi kepatuhan), pemusnahan
 * (berita acara, Pasal 8), serta evaluasi dan pelaporan (dasbor).
 *
 * Jenis APD mengikuti Pasal 3. Masa pakai dibaca dari barang Gudangnya
 * (gudang_barang.masa_pakai_bulan), karena masa pakai melekat pada merek
 * dan tipe barang, bukan pada jabatan pemakainya.
 *
 * Ambang hari, target kepatuhan, dan aturan saksi berita acara adalah
 * kebijakan bawaan aplikasi, bukan angka peraturan.
 */
final class Apd
{
    /** Jenis APD, Pasal 3 ayat (1) dan (2): [nama, contoh]. */
    public const JENIS = [
        'kepala'     => ['Pelindung kepala', 'Helm keselamatan'],
        'mata'       => ['Pelindung mata dan muka', 'Kacamata keselamatan, pelindung muka'],
        'telinga'    => ['Pelindung telinga', 'Sumbat atau tutup telinga'],
        'pernapasan' => ['Pelindung pernapasan', 'Masker, respirator, dan filternya'],
        'tangan'     => ['Pelindung tangan', 'Sarung tangan'],
        'kaki'       => ['Pelindung kaki', 'Sepatu keselamatan'],
        'pakaian'    => ['Pakaian pelindung', 'Rompi reflektif, coverall'],
        'jatuh'      => ['Alat pelindung jatuh perorangan', 'Full body harness'],
        'pelampung'  => ['Pelampung', 'Rompi pelampung'],
    ];

    public const SIFAT = [
        'wajib'       => 'Wajib',
        'kondisional' => 'Bila bahayanya ada',
    ];

    public const ALASAN = [
        'baru'         => 'Pembagian pertama',
        'ganti_masa'   => 'Ganti, habis masa pakai',
        'ganti_rusak'  => 'Ganti, rusak',
        'ganti_hilang' => 'Ganti, hilang',
        'tambahan'     => 'Tambahan',
    ];

    /** Alasan yang menggantikan APD lama milik pekerja yang sama. */
    public const ALASAN_GANTI = ['ganti_masa', 'ganti_rusak', 'ganti_hilang'];

    public const STATUS = [
        'dipakai' => 'Dipakai',
        'kembali' => 'Dikembalikan',
        'hilang'  => 'Hilang',
    ];

    /** Keadaan APD yang dikembalikan. */
    public const KONDISI = [
        'aus'            => 'Aus, habis masa pakai',
        'rusak'          => 'Rusak, retak, atau tidak berfungsi',
        'terkontaminasi' => 'Terkontaminasi bahan berbahaya (B3)',
        'baik'           => 'Masih layak (pekerja keluar atau pindah jabatan)',
    ];

    public const METODE = [
        'limbah_b3'  => 'Diserahkan ke pengangkut atau pengolah limbah B3 berizin',
        'dirusak'    => 'Dirusak di tempat lalu dibuang sebagai sampah',
        'daur_ulang' => 'Diserahkan ke pendaur ulang',
    ];

    /** Keadaan kelengkapan seorang pekerja, dari yang paling mendesak. */
    public const KEADAAN = [
        'kurang'        => 'APD wajib kurang',
        'tempo'         => 'Lewat masa pakai',
        'segera'        => 'Segera diganti',
        'lengkap'       => 'Lengkap',
        'tanpa_matriks' => 'Jabatan belum bermatriks',
        'tanpa_jabatan' => 'Tanpa jabatan',
    ];

    /** APD yang masa pakainya habis dalam sekian hari dianggap segera diganti. */
    public const HARI_SEGERA = 30;

    /** Rentang perkiraan kebutuhan pengadaan (hari). */
    public const HARI_PERKIRAAN = 90;

    /** Target kepatuhan pemakaian APD hasil observasi (%). */
    public const TARGET_KEPATUHAN = 95;

    /** Kepatuhan di bawah angka ini dinilai gawat (%). */
    public const BATAS_GAWAT = 80;

    /** Selang terpanjang antar-observasi kepatuhan (hari). */
    public const HARI_OBSERVASI = 30;

    /** APD kembalian yang menunggu pemusnahan lebih dari sekian hari diingatkan. */
    public const HARI_TUNGGU_MUSNAH = 30;

    /**
     * Yang boleh mengatur matriks, membagikan APD dari stok, dan
     * memusnahkannya: admin, KTT, dan petugas OHSE. Observasi kepatuhan
     * boleh dicatat siapa pun, seperti laporan bahaya.
     */
    public static function bolehKelola(?User $u): bool
    {
        return $u !== null && ($u->isAdmin() || $u->isKtt() || $u->isOhse());
    }

    public static function namaJenis(?string $jenis): string
    {
        return self::JENIS[$jenis][0] ?? (string) $jenis;
    }

    /** Urutan jenis menurut Pasal 3; jenis tak dikenal di belakang. */
    public static function urutJenis(?string $jenis): int
    {
        $i = array_search($jenis, array_keys(self::JENIS), true);

        return $i === false ? 99 : $i;
    }

    /** Batas masa pakai: tanggal serah ditambah masa pakai barangnya; null bila tidak ditetapkan. */
    public static function jatuhTempo(\DateTimeInterface|string|null $tanggal, ?int $bulan): ?Carbon
    {
        if ($tanggal === null || $tanggal === '' || !$bulan || $bulan < 1) return null;

        return self::hari($tanggal)?->addMonthsNoOverflow($bulan);
    }

    /* ══════════════ matriks dan keadaan pekerja ══════════════ */

    /**
     * Matriks yang berlaku bagi sebuah perusahaan, per jabatan.
     *
     * Baris tanpa perusahaan adalah matriks bawaan bersama. Perusahaan
     * yang menyusun baris sendiri untuk sebuah jabatan memakai barisnya
     * sendiri seluruhnya untuk jabatan itu, tidak dicampur dengan
     * bawaannya: satu jabatan, satu sumber. Matriks perusahaan lain yang
     * kebetulan terlihat (induk IUP, atau admin yang melihat seluruhnya)
     * tidak pernah dipakai untuk pekerja perusahaan ini.
     *
     * @param  int|null  $perusahaan  null = bawaan bersama saja
     * @param  Collection<int,ApdKebutuhan>|null  $baris  seluruh baris matriks, dimuat bila null
     * @return Collection<int,Collection<int,ApdKebutuhan>> berkunci jabatan_id
     */
    public static function matriks(?int $perusahaan = null, ?Collection $baris = null): Collection
    {
        $baris ??= ApdKebutuhan::query()->orderBy('id')->get();

        return $baris
            ->groupBy(fn (ApdKebutuhan $k) => (int) $k->jabatan_id)
            ->map(function (Collection $b) use ($perusahaan) {
                $sendiri = $perusahaan === null ? collect() : $b->filter(fn (ApdKebutuhan $k) => (int) $k->company_id === $perusahaan && $k->company_id !== null);
                $pakai = $sendiri->isNotEmpty() ? $sendiri : $b->filter(fn (ApdKebutuhan $k) => $k->company_id === null);

                return $pakai->unique('jenis')->sortBy(fn (ApdKebutuhan $k) => self::urutJenis($k->jenis))->values();
            })
            ->filter(fn (Collection $b) => $b->isNotEmpty());
    }

    /** Perusahaan yang sedang dikelola pengguna: pilihan admin, atau perusahaannya sendiri. */
    public static function perusahaanKini(?User $u = null): ?int
    {
        $u ??= auth()->user();

        return Perusahaan::terpilih($u) ?? ($u?->company_id ? (int) $u->company_id : null);
    }

    /**
     * Baris matriks bagi jabatan seorang pekerja, menurut perusahaan pekerja itu.
     *
     * @param  Collection<int,ApdKebutuhan>|null  $baris  seluruh baris matriks, dimuat bila null
     * @return Collection<int,ApdKebutuhan>|null  null bila belum ada jabatan atau matriksnya
     */
    public static function kebutuhanPekerja(Pekerja $p, ?Collection $baris = null): ?Collection
    {
        if ($p->jabatan_id === null) return null;

        return self::matriks($p->company_id ? (int) $p->company_id : null, $baris)->get((int) $p->jabatan_id);
    }

    /**
     * Keadaan APD seorang pekerja: tiap jenis yang dibutuhkan jabatannya
     * ditambah jenis lain yang sedang dipegangnya.
     *
     * Jenis wajib KURANG bila jumlah yang dipegang di bawah kebutuhannya,
     * LEWAT bila ada yang melewati masa pakai, SEGERA bila masa pakainya
     * habis dalam HARI_SEGERA hari. Jenis "bila bahayanya ada" yang belum
     * dipegang tidak dihitung kurang. APD yang dipegang di luar matriks
     * tetap diperiksa masa pakainya: harness yang kedaluwarsa tetap
     * berbahaya walau jabatannya tidak mewajibkannya.
     *
     * @param  Collection<int,ApdKebutuhan>|null  $kebutuhan  baris matriks jabatannya; null = jabatan belum bermatriks
     * @param  Collection<int,ApdDistribusi>  $dipakai  APD berstatus dipakai milik pekerja ini
     * @return array{keadaan:string, baris:list<array<string,mixed>>, kurang:int, tempo:int, segera:int, bermatriks:bool}
     */
    public static function keadaan(Pekerja $p, ?Collection $kebutuhan, Collection $dipakai, ?Carbon $hari = null): array
    {
        $hari = self::hari($hari ?? Waktu::kini());
        $perJenis = $dipakai->groupBy('jenis');
        $baris = [];

        foreach ($kebutuhan ?? collect() as $k) {
            $baris[$k->jenis] = self::barisJenis($k->jenis, $k->sifat, (int) $k->jumlah, $k->keterangan, $perJenis->get($k->jenis, collect()), $hari);
        }
        foreach ($perJenis as $jenis => $item) {
            if (!isset($baris[$jenis])) $baris[$jenis] = self::barisJenis((string) $jenis, 'lain', 0, null, $item, $hari);
        }
        uksort($baris, fn ($a, $b) => self::urutJenis((string) $a) <=> self::urutJenis((string) $b));

        $kurang = 0;
        $tempo = 0;
        $segera = 0;
        $terburuk = null;
        $peringkat = ['kurang' => 0, 'tempo' => 1, 'segera' => 2, 'lengkap' => 3];
        foreach ($baris as $b) {
            $kurang += $b['kurangUnit'];
            $tempo += $b['tempo'];
            $segera += $b['segera'];
            if (!isset($peringkat[$b['status']])) continue;
            if ($terburuk === null || $peringkat[$b['status']] < $peringkat[$terburuk]) $terburuk = $b['status'];
        }

        if ($p->jabatan_id === null || $kebutuhan === null || $kebutuhan->isEmpty()) {
            $dasar = $p->jabatan_id === null ? 'tanpa_jabatan' : 'tanpa_matriks';
            $keadaan = in_array($terburuk, ['tempo', 'segera'], true) ? $terburuk : $dasar;
        } else {
            $keadaan = $terburuk ?? 'lengkap';
        }

        return [
            'keadaan' => $keadaan, 'baris' => array_values($baris), 'kurang' => $kurang, 'tempo' => $tempo, 'segera' => $segera,
            'bermatriks' => $p->jabatan_id !== null && $kebutuhan !== null && $kebutuhan->isNotEmpty(),
        ];
    }

    /**
     * @param  Collection<int,ApdDistribusi>  $item
     * @return array<string,mixed>
     */
    private static function barisJenis(string $jenis, string $sifat, int $perlu, ?string $keterangan, Collection $item, Carbon $hari): array
    {
        $ada = (int) $item->sum('jumlah');
        $tempo = 0;
        $segera = 0;
        $terdekat = null;
        foreach ($item as $d) {
            $sisa = Waktu::sisaHari($d->jatuh_tempo, $hari);
            if ($sisa === null) continue;
            if ($sisa < 0) $tempo += (int) $d->jumlah;
            elseif ($sisa <= self::HARI_SEGERA) $segera += (int) $d->jumlah;
            if ($terdekat === null || $sisa < $terdekat['sisa']) $terdekat = ['sisa' => $sisa, 'tanggal' => $d->jatuh_tempo];
        }

        $status = match (true) {
            $sifat === 'wajib' && $ada < $perlu => 'kurang',
            $sifat === 'kondisional' && $ada === 0 => 'opsional',
            $tempo > 0 => 'tempo',
            $segera > 0 => 'segera',
            default => 'lengkap',
        };

        return [
            'jenis'      => $jenis,
            'nama'       => self::namaJenis($jenis),
            'sifat'      => $sifat,
            'sifatLabel' => self::SIFAT[$sifat] ?? 'Di luar matriks',
            'keterangan' => $keterangan,
            'perlu'      => $perlu,
            'ada'        => $ada,
            'kurangUnit' => $sifat === 'wajib' ? max(0, $perlu - $ada) : 0,
            'tempo'      => $tempo,
            'segera'     => $segera,
            'jatuhTempo' => $terdekat ? self::hari($terdekat['tanggal'])->format('d-m-Y') : null,
            'sisa'       => $terdekat['sisa'] ?? null,
            'status'     => $status,
        ];
    }

    /**
     * Keadaan seluruh pekerja aktif sekaligus, dengan satu kueri untuk
     * tiap tabel. Dipakai bersama dasbor, daftar pekerja, dan
     * peringatan, supaya ketiganya menghitung dengan cara yang sama.
     *
     * @return Collection<int,array{pekerja:Pekerja, keadaan:array}> berkunci id pekerja
     */
    public static function keadaanSemua(?Carbon $hari = null, ?Collection $baris = null): Collection
    {
        $hari = self::hari($hari ?? Waktu::kini());
        $baris ??= ApdKebutuhan::query()->orderBy('id')->get();
        $pekerja = Pekerja::query()->aktif()
            ->with(['jabatan:id,nama', 'departemen:id,nama', 'subkontraktor:id,nama'])
            ->orderBy('nama')->get();
        $dipakai = ApdDistribusi::query()->where('status', 'dipakai')
            ->whereIn('pekerja_id', $pekerja->pluck('id'))->get()->groupBy('pekerja_id');

        // Satu matriks per perusahaan pekerja, dihitung sekali.
        $perPerusahaan = [];

        return $pekerja->mapWithKeys(function (Pekerja $p) use ($baris, $dipakai, $hari, &$perPerusahaan) {
            $cid = $p->company_id ? (int) $p->company_id : 0;
            $perPerusahaan[$cid] ??= self::matriks($cid ?: null, $baris);
            $kebutuhan = $p->jabatan_id ? $perPerusahaan[$cid]->get((int) $p->jabatan_id) : null;

            return [$p->id => [
                'pekerja' => $p,
                'keadaan' => self::keadaan($p, $kebutuhan, $dipakai->get($p->id, collect()), $hari),
            ]];
        });
    }

    /* ══════════════ stok dan perkiraan ══════════════ */

    /**
     * Saldo stok tiap jenis APD dari barang Gudang yang aktif.
     *
     * @param  Collection<int,GudangBarang>|null  $barang  dimuat bila null
     * @return array<string,float>
     */
    public static function stokPerJenis(?Collection $barang = null): array
    {
        $barang ??= self::barangApd();
        $stok = array_fill_keys(array_keys(self::JENIS), 0.0);
        foreach ($barang as $b) {
            if ($b->jenis_apd && isset($stok[$b->jenis_apd])) $stok[$b->jenis_apd] += max(0.0, Gudang::stok($b));
        }

        return $stok;
    }

    /** @return Collection<int,GudangBarang> barang APD aktif beserta mutasinya */
    public static function barangApd(): Collection
    {
        return GudangBarang::query()->with('mutasi')->where('kategori', 'apd')->where('aktif', true)->orderBy('nama')->get();
    }

    /**
     * Perkiraan kebutuhan pengadaan per jenis: APD yang sudah lewat masa
     * pakai, yang habis dalam 30 dan HARI_PERKIRAAN hari, ditambah
     * kekurangan APD wajib, dibandingkan dengan stok gudang.
     *
     * @param  Collection<int,array{pekerja:Pekerja, keadaan:array}>  $semua  hasil keadaanSemua()
     * @param  array<string,float>  $stok  hasil stokPerJenis()
     * @return list<array<string,mixed>>
     */
    public static function perkiraan(Collection $semua, array $stok, ?Carbon $hari = null): array
    {
        $hari = self::hari($hari ?? Waktu::kini());
        $hasil = [];
        foreach (array_keys(self::JENIS) as $j) {
            $hasil[$j] = ['jenis' => $j, 'nama' => self::namaJenis($j), 'kurang' => 0, 'lewat' => 0, 'd30' => 0, 'd90' => 0];
        }

        $id = $semua->keys()->all();
        $dipakai = $id === [] ? collect() : ApdDistribusi::query()->where('status', 'dipakai')->whereIn('pekerja_id', $id)->get();
        foreach ($dipakai as $d) {
            if (!isset($hasil[$d->jenis])) continue;
            $sisa = Waktu::sisaHari($d->jatuh_tempo, $hari);
            if ($sisa === null) continue;
            if ($sisa < 0) $hasil[$d->jenis]['lewat'] += (int) $d->jumlah;
            elseif ($sisa <= 30) $hasil[$d->jenis]['d30'] += (int) $d->jumlah;
            elseif ($sisa <= self::HARI_PERKIRAAN) $hasil[$d->jenis]['d90'] += (int) $d->jumlah;
        }
        foreach ($semua as $s) {
            foreach ($s['keadaan']['baris'] as $b) {
                if (isset($hasil[$b['jenis']])) $hasil[$b['jenis']]['kurang'] += (int) $b['kurangUnit'];
            }
        }

        foreach ($hasil as $j => &$h) {
            $h['perlu30'] = $h['kurang'] + $h['lewat'] + $h['d30'];
            $h['perlu90'] = $h['perlu30'] + $h['d90'];
            $h['stok'] = round((float) ($stok[$j] ?? 0), 2);
            $h['selisih90'] = round($h['stok'] - $h['perlu90'], 2);
        }
        unset($h);

        return array_values($hasil);
    }

    /* ══════════════ kepatuhan ══════════════ */

    /**
     * Rekap observasi kepatuhan: jumlah pemakaian yang diamati dan yang
     * benar, seluruhnya dan per jenis.
     *
     * @param  iterable<ApdObservasi>  $observasi
     * @return array{observasi:int, diamati:int, patuh:int, persen:?float, perJenis:list<array{jenis:string,nama:string,diamati:int,patuh:int,persen:?float}>}
     */
    public static function rekapKepatuhan(iterable $observasi): array
    {
        $per = array_fill_keys(array_keys(self::JENIS), ['diamati' => 0, 'patuh' => 0]);
        $n = 0;
        foreach ($observasi as $o) {
            $n++;
            foreach ((array) $o->hasil as $j => $h) {
                if (!isset($per[$j])) continue;
                $per[$j]['diamati'] += (int) ($h['diamati'] ?? 0);
                $per[$j]['patuh'] += (int) ($h['patuh'] ?? 0);
            }
        }

        $diamati = array_sum(array_column($per, 'diamati'));
        $patuh = array_sum(array_column($per, 'patuh'));
        $perJenis = [];
        foreach ($per as $j => $h) {
            if ($h['diamati'] === 0) continue;
            $perJenis[] = ['jenis' => $j, 'nama' => self::namaJenis($j), 'diamati' => $h['diamati'], 'patuh' => $h['patuh'], 'persen' => self::persen($h['patuh'], $h['diamati'])];
        }

        return ['observasi' => $n, 'diamati' => $diamati, 'patuh' => $patuh, 'persen' => self::persen($patuh, $diamati), 'perJenis' => $perJenis];
    }

    public static function persen(int|float $bagian, int|float $total): ?float
    {
        return $total > 0 ? round($bagian / $total * 100, 1) : null;
    }

    /** Angka gaya Indonesia; nol di belakang koma dibuang (12,50 menjadi 12,5; 12,00 menjadi 12). */
    public static function angka(float $v, int $desimal = 2): string
    {
        $teks = number_format($v, $desimal, ',', '.');

        return $desimal > 0 ? rtrim(rtrim($teks, '0'), ',') : $teks;
    }

    /* ══════════════ pemusnahan ══════════════ */

    /** Nomor berita acara berikutnya: BA-APD/{tahun}/{bulan}/{urut}, berurut per perusahaan dan bulan. */
    public static function nomorBa(Carbon $tanggal): string
    {
        $awal = self::hari($tanggal)->startOfMonth();
        // Kolom DATE tersimpan sebagai 'Y-m-d 00:00:00' di SQLite: batas atasnya
        // bulan berikutnya (eksklusif), bukan tanggal terakhir bulan ini.
        $urut = ApdPemusnahan::query()
            ->where('tanggal', '>=', $awal->toDateString())
            ->where('tanggal', '<', $awal->copy()->addMonthNoOverflow()->toDateString())
            ->count() + 1;

        do {
            $nomor = sprintf('BA-APD/%s/%03d', $awal->format('Y/m'), $urut++);
        } while (ApdPemusnahan::query()->where('nomor', $nomor)->exists());

        return $nomor;
    }

    /* ══════════════ bantu ══════════════ */

    /** Tanggal setempat tengah malam dari tanggal atau waktu apa pun. */
    public static function hari(\DateTimeInterface|string|null $v): ?Carbon
    {
        if ($v === null || $v === '') return null;
        $teks = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : substr((string) $v, 0, 10);

        return Carbon::parse($teks, Waktu::zona())->startOfDay();
    }
}
