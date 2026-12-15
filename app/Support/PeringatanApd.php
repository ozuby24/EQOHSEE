<?php

namespace App\Support;

use App\Models\ApdDistribusi;
use App\Models\ApdObservasi;
use App\Models\ApdPemusnahan;
use App\Models\GudangBarang;
use App\Models\Miners\Pekerja;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Peringatan APD pekerja (Update 81) untuk dasbor APD. Bentuknya sama
 * dengan peringatan modul lain: {kode, level, judul, ket, saran}.
 *
 * Yang diperiksa: pekerja yang belum menerima APD wajibnya, APD yang
 * lewat masa pakai, stok yang tidak cukup untuk penggantian 30 hari ke
 * depan, jabatan berpekerja tanpa matriks, barang APD tanpa jenis,
 * kepatuhan di bawah target, observasi yang tidak dilakukan, APD
 * kembalian yang tertahan menunggu pemusnahan, berita acara B3 tanpa
 * manifes, dan pekerja nonaktif yang belum mengembalikan APD.
 */
final class PeringatanApd
{
    public const TINGGI = 'tinggi';
    public const SEDANG = 'sedang';

    /**
     * @param  Collection<int,array{pekerja:Pekerja, keadaan:array}>|null  $semua  hasil Apd::keadaanSemua()
     * @param  list<array<string,mixed>>|null  $perkiraan  hasil Apd::perkiraan()
     * @return list<array{kode:string, level:string, judul:string, ket:string, saran:string}>
     */
    public static function susun(?Carbon $pada = null, ?Collection $semua = null, ?array $perkiraan = null): array
    {
        $hari = Apd::hari($pada ? Waktu::lokal($pada) : Waktu::kini());
        $semua ??= Apd::keadaanSemua($hari);
        $perkiraan ??= Apd::perkiraan($semua, Apd::stokPerJenis(), $hari);
        $p = [];

        // Pekerja aktif tanpa APD wajib.
        $kurang = $semua->filter(fn (array $s) => $s['keadaan']['keadaan'] === 'kurang');
        if ($kurang->isNotEmpty()) {
            $perJenis = [];
            foreach ($kurang as $s) {
                foreach ($s['keadaan']['baris'] as $b) {
                    if ($b['kurangUnit'] > 0) $perJenis[$b['nama']] = ($perJenis[$b['nama']] ?? 0) + $b['kurangUnit'];
                }
            }
            arsort($perJenis);
            $p[] = [
                'kode'  => 'apd-kurang',
                'level' => self::TINGGI,
                'judul' => $kurang->count().' pekerja belum memegang APD wajib jabatannya',
                'ket'   => implode(', ', array_map(fn ($n, $j) => "{$n} {$j}", array_keys($perJenis), $perJenis)).'.',
                'saran' => 'Serahkan APD-nya dari halaman APD per Pekerja sebelum mereka bekerja. Pekerja wajib memakai APD sesuai bahaya pekerjaannya (Permenakertrans PER.08/MEN/VII/2010 Pasal 6).',
            ];
        }

        // APD yang sudah lewat masa pakai dan masih dipakai.
        $lewat = $semua->sum(fn (array $s) => $s['keadaan']['tempo']);
        if ($lewat > 0) {
            $orang = $semua->filter(fn (array $s) => $s['keadaan']['tempo'] > 0)->count();
            $p[] = [
                'kode'  => 'apd-tempo',
                'level' => self::SEDANG,
                'judul' => "{$lewat} APD melewati masa pakainya dan masih dipakai",
                'ket'   => "Dipegang {$orang} pekerja. Masa pakai dihitung dari tanggal serah dan masa pakai barang di Gudang.",
                'saran' => 'Ganti lewat halaman pekerjanya dengan alasan "habis masa pakai"; APD lamanya tercatat kembali dan menunggu pemusnahan.',
            ];
        }

        // Stok yang tidak cukup untuk 30 hari ke depan.
        foreach ($perkiraan as $k) {
            if ($k['perlu30'] <= 0 || $k['stok'] >= $k['perlu30']) continue;
            $p[] = [
                'kode'  => 'apd-stok-'.$k['jenis'],
                'level' => self::TINGGI,
                'judul' => "Stok {$k['nama']} tidak cukup untuk 30 hari ke depan",
                'ket'   => "Dibutuhkan {$k['perlu30']} ({$k['kurang']} kekurangan APD wajib, {$k['lewat']} lewat masa pakai, {$k['d30']} habis dalam 30 hari); stok gudang ".Apd::angka($k['stok']).'.',
                'saran' => 'Ajukan pengadaan sekarang. Perkiraan 90 hari ada di tabel kebutuhan pengadaan.',
            ];
        }

        // Jabatan yang berpekerja aktif tetapi belum punya matriks.
        $tanpa = $semua->filter(fn (array $s) => $s['pekerja']->jabatan_id !== null && !$s['keadaan']['bermatriks'])
            ->map(fn (array $s) => $s['pekerja']->jabatan?->nama)->filter()->unique()->values();
        if ($tanpa->isNotEmpty()) {
            $p[] = [
                'kode'  => 'apd-matriks',
                'level' => self::SEDANG,
                'judul' => $tanpa->count().' jabatan berpekerja belum punya matriks APD',
                'ket'   => $tanpa->take(6)->implode(', ').($tanpa->count() > 6 ? ', dan lainnya.' : '.'),
                'saran' => 'Isi kebutuhan APD jabatan itu di halaman Matriks APD (identifikasi kebutuhan, Pasal 7 ayat (2) huruf a).',
            ];
        }

        // Barang APD tanpa jenis tidak dapat dibagikan dan tidak terhitung.
        $tanpaJenis = GudangBarang::query()->where('kategori', 'apd')->where('aktif', true)->whereNull('jenis_apd')->pluck('nama');
        if ($tanpaJenis->isNotEmpty()) {
            $p[] = [
                'kode'  => 'apd-tanpa-jenis',
                'level' => self::SEDANG,
                'judul' => $tanpaJenis->count().' barang APD di Gudang belum diberi jenis',
                'ket'   => $tanpaJenis->take(6)->implode(', ').($tanpaJenis->count() > 6 ? ', dan lainnya.' : '.'),
                'saran' => 'Ubah barangnya di Daftar Barang dan pilih jenis APD-nya; biarkan kosong hanya untuk perlengkapan yang bukan APD perorangan.',
            ];
        }

        // Kepatuhan dan keteraturan observasi, 30 hari terakhir.
        $sejak = $hari->copy()->subDays(Apd::HARI_OBSERVASI);
        $observasi = ApdObservasi::query()->where('waktu', '>=', $sejak->format('Y-m-d H:i:s'))->get();
        $rekap = Apd::rekapKepatuhan($observasi);
        if ($rekap['persen'] !== null && $rekap['persen'] < Apd::TARGET_KEPATUHAN) {
            $terendah = collect($rekap['perJenis'])->sortBy('persen')->first();
            $p[] = [
                'kode'  => 'apd-kepatuhan',
                'level' => $rekap['persen'] < Apd::BATAS_GAWAT ? self::TINGGI : self::SEDANG,
                'judul' => 'Kepatuhan pemakaian APD '.Apd::angka($rekap['persen'], 1).'%, di bawah target '.Apd::TARGET_KEPATUHAN.'%',
                'ket'   => "{$rekap['patuh']} dari {$rekap['diamati']} pemakaian benar dalam {$rekap['observasi']} observasi 30 hari terakhir"
                    .($terendah ? "; terendah {$terendah['nama']} ".Apd::angka((float) $terendah['persen'], 1).'%.' : '.'),
                'saran' => 'Perkuat pengawasan dan pembinaan pemakaian APD di area itu, dan periksa apakah APD yang dibagikan nyaman dan sesuai ukuran.',
            ];
        }
        if ($semua->isNotEmpty() && $observasi->isEmpty()) {
            $terakhir = ApdObservasi::query()->orderByDesc('waktu')->value('waktu');
            $p[] = [
                'kode'  => 'apd-observasi',
                'level' => self::SEDANG,
                'judul' => 'Belum ada observasi kepatuhan APD dalam '.Apd::HARI_OBSERVASI.' hari terakhir',
                'ket'   => $terakhir ? 'Observasi terakhir '.Apd::hari($terakhir)->format('d-m-Y').'.' : 'Belum pernah ada observasi kepatuhan APD.',
                'saran' => 'Jadwalkan observasi lapangan: hitung pemakaian yang benar per jenis APD di tiap area kerja (inspeksi, Pasal 7 ayat (2) huruf g).',
            ];
        }

        // APD kembalian yang menunggu pemusnahan.
        // Yang kembali dalam keadaan layak tidak wajib dimusnahkan, jadi tidak diingatkan.
        $tunggu = ApdDistribusi::query()->where('status', 'kembali')->whereNull('pemusnahan_id')->where('kondisi', '!=', 'baik')
            ->where('kembali_pada', '<', $hari->copy()->subDays(Apd::HARI_TUNGGU_MUSNAH)->toDateString())->get();
        if ($tunggu->isNotEmpty()) {
            $b3 = $tunggu->where('kondisi', 'terkontaminasi');
            $p[] = [
                'kode'  => 'apd-musnah',
                'level' => $b3->isNotEmpty() ? self::TINGGI : self::SEDANG,
                'judul' => $tunggu->sum('jumlah').' APD kembalian menunggu pemusnahan lebih dari '.Apd::HARI_TUNGGU_MUSNAH.' hari',
                'ket'   => $b3->isNotEmpty()
                    ? $b3->sum('jumlah').' di antaranya terkontaminasi B3 dan harus disimpan sebagai limbah B3 sampai diserahkan.'
                    : 'Tidak ada yang terkontaminasi B3.',
                'saran' => 'Musnahkan dengan berita acara di halaman Pemusnahan APD (Pasal 8).',
            ];
        }

        // Berita acara B3 yang belum bermanifes.
        foreach (ApdPemusnahan::query()->where('b3', true)->whereNull('manifes')->orderBy('tanggal')->get() as $ba) {
            $p[] = [
                'kode'  => 'apd-manifes-'.$ba->id,
                'level' => self::SEDANG,
                'judul' => "{$ba->nomor}: APD terkontaminasi B3 belum bernomor manifes",
                'ket'   => 'Dimusnahkan '.$ba->tanggal?->format('d-m-Y').($ba->penerima ? ", diserahkan ke {$ba->penerima}." : '.'),
                'saran' => 'Lengkapi nomor manifes elektronik limbah B3 dari pengangkutnya pada berita acara itu.',
            ];
        }

        // Pekerja yang sudah tidak aktif tetapi masih tercatat memegang APD.
        $keluar = Pekerja::query()->where('status', '!=', 'aktif')
            ->whereIn('id', ApdDistribusi::query()->where('status', 'dipakai')->select('pekerja_id'))
            ->pluck('nama');
        if ($keluar->isNotEmpty()) {
            $p[] = [
                'kode'  => 'apd-keluar',
                'level' => self::SEDANG,
                'judul' => $keluar->count().' pekerja nonaktif masih tercatat memegang APD',
                'ket'   => $keluar->take(6)->implode(', ').($keluar->count() > 6 ? ', dan lainnya.' : '.'),
                'saran' => 'Catat pengembalian APD-nya di halaman pekerja tersebut, lalu musnahkan bersama APD kembalian lainnya.',
            ];
        }

        usort($p, fn (array $a, array $b) => ($a['level'] === self::TINGGI ? 0 : 1) <=> ($b['level'] === self::TINGGI ? 0 : 1));

        return $p;
    }
}
