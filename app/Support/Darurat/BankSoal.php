<?php

namespace App\Support\Darurat;

use App\Models\Darurat\{Bab, Soal, Ujian, Sesi, Kompetensi};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Bank soal dan ujian ERT (Update 66).
 *
 * Soal diimpor perusahaan dari berkas XLSX atau CSV dengan kolom:
 * kode_bab, bab, no, pertanyaan, pertanyaan_en, a, b, c, d, jawaban
 * (penjelasan opsional). Baris yang sama (bab dan nomor sama) diperbarui,
 * bukan digandakan, sehingga berkas yang diperbaiki dapat diimpor ulang.
 */
final class BankSoal
{
    public const KOLOM = ['kode_bab', 'bab', 'no', 'pertanyaan', 'pertanyaan_en', 'a', 'b', 'c', 'd', 'jawaban', 'penjelasan'];

    /** Batas baris sekali impor. */
    public const BATAS = 5000;

    /**
     * Baca berkas menjadi baris bernama kolom. Baris judul wajib ada.
     *
     * @return list<array<string,string>>
     */
    public static function baca(string $jalur, ?string $ekstensi = null): array
    {
        // Berkas unggahan sementara tidak berekstensi, jadi pembacanya
        // dipilih dari ekstensi nama aslinya bila diketahui.
        $jenis = match (strtolower((string) $ekstensi)) {
            'csv', 'txt' => 'Csv', 'xlsx' => 'Xlsx', 'xls' => 'Xls', default => null,
        };
        $buku = $jenis ? IOFactory::createReader($jenis)->load($jalur) : IOFactory::load($jalur);
        $isi = $buku->getActiveSheet()->toArray(null, true, false, false);
        if (!$isi) return [];

        $judul = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($isi));
        $baris = [];
        foreach ($isi as $r) {
            $b = [];
            foreach ($judul as $i => $k) {
                if ($k !== '') $b[$k] = trim((string) ($r[$i] ?? ''));
            }
            if (implode('', $b) === '') continue;
            $baris[] = $b;
            if (count($baris) > self::BATAS) break;
        }

        return $baris;
    }

    /**
     * Impor baris ke bank soal perusahaan. Baris yang tidak lengkap
     * dilewati dan dilaporkan nomornya.
     *
     * @param list<array<string,string>> $baris
     * @return array{baru:int, diperbarui:int, bab:int, dilewati:list<string>}
     */
    public static function impor(array $baris, ?int $companyId): array
    {
        $hasil = ['baru' => 0, 'diperbarui' => 0, 'bab' => 0, 'dilewati' => []];

        DB::transaction(function () use ($baris, $companyId, &$hasil) {
            $bab = Bab::query()->get()->keyBy('kode');
            $urut = (int) Bab::query()->max('urutan');

            foreach ($baris as $i => $r) {
                $no = $i + 2;
                $kode = strtoupper(mb_substr($r['kode_bab'] ?? '', 0, 10));
                $jawab = strtolower(trim($r['jawaban'] ?? ''));
                $opsi = [];
                foreach (Soal::PILIHAN as $p) $opsi[$p] = $r[$p] ?? '';

                if ($kode === '' || ($r['pertanyaan'] ?? '') === '' || in_array('', $opsi, true) || !in_array($jawab, Soal::PILIHAN, true)) {
                    $hasil['dilewati'][] = 'baris '.$no;
                    continue;
                }

                if (!$bab->has($kode)) {
                    $bab[$kode] = Bab::create(['company_id' => $companyId, 'kode' => $kode, 'nama' => mb_substr(($r['bab'] ?? '') ?: 'Bab '.$kode, 0, 250), 'urutan' => ++$urut]);
                    $hasil['bab']++;
                }
                $b = $bab[$kode];
                $nomor = ctype_digit((string) ($r['no'] ?? '')) ? (int) $r['no'] : null;

                $isi = [
                    'pertanyaan' => $r['pertanyaan'], 'pertanyaan_en' => ($r['pertanyaan_en'] ?? '') ?: null,
                    'opsi' => $opsi, 'jawaban' => $jawab, 'penjelasan' => ($r['penjelasan'] ?? '') ?: null,
                ];
                $ada = $nomor !== null ? Soal::query()->where('bab_id', $b->id)->where('nomor', $nomor)->first() : null;
                if ($ada) {
                    $ada->update($isi);
                    $hasil['diperbarui']++;
                } else {
                    Soal::create($isi + ['company_id' => $companyId, 'bab_id' => $b->id, 'nomor' => $nomor]);
                    $hasil['baru']++;
                }
            }
        });

        return $hasil;
    }

    /**
     * Pilih soal acak untuk satu sesi dari bab paket ujian.
     *
     * @return list<int>
     */
    public static function pilih(Ujian $u): array
    {
        return Soal::query()->where('aktif', true)
            ->when($u->bab, fn ($q, $bab) => $q->whereIn('bab_id', $bab))
            ->inRandomOrder()->limit($u->jumlah_soal)->pluck('id')->all();
    }

    /**
     * Nilai satu sesi. Soal yang tidak dijawab dihitung salah. Bila lulus
     * dan paket menerbitkan kompetensi untuk anggota ERT, kompetensinya
     * diterbitkan sekali.
     */
    public static function nilai(Sesi $s, array $jawaban, ?Carbon $kini = null): Sesi
    {
        $kini ??= now();
        $u = $s->ujian;
        $kunci = Soal::withoutGlobalScopes()->whereIn('id', $s->soal)->pluck('jawaban', 'id');
        $bersih = [];
        $benar = 0;
        foreach ($s->soal as $id) {
            $j = strtolower((string) ($jawaban[$id] ?? $jawaban[(string) $id] ?? ''));
            $bersih[(string) $id] = in_array($j, Soal::PILIHAN, true) ? $j : null;
            if ($bersih[(string) $id] !== null && $bersih[(string) $id] === ($kunci[$id] ?? null)) $benar++;
        }
        $jumlah = max(1, count($s->soal));
        $skor = round($benar / $jumlah * 100, 1);
        $lulus = $skor >= $u->ambang_lulus;

        DB::transaction(function () use ($s, $u, $bersih, $benar, $skor, $lulus, $kini) {
            $s->update(['jawaban' => $bersih, 'benar' => $benar, 'skor' => $skor, 'lulus' => $lulus, 'selesai' => $kini]);

            if ($lulus && $u->kompetensi && $s->anggota_id && !$s->kompetensi_id) {
                $k = Kompetensi::create([
                    'company_id' => $s->company_id, 'anggota_id' => $s->anggota_id, 'kompetensi' => $u->kompetensi,
                    'nomor' => $u->kode.'/'.$s->id, 'lembaga' => 'Ujian internal '.$u->kode,
                    'terbit' => $kini->toDateString(),
                    'berlaku_sampai' => $u->masa_berlaku_bulan ? $kini->copy()->addMonths($u->masa_berlaku_bulan)->toDateString() : null,
                ]);
                $s->update(['kompetensi_id' => $k->id]);
            }
        });

        return $s;
    }

    /** Sesi yang lewat durasinya tanpa dikumpulkan. */
    public static function lewatWaktu(Sesi $s, ?Carbon $kini = null): bool
    {
        $akhir = $s->berakhirPada();

        return $s->selesai === null && $akhir !== null && ($kini ?? now())->gt($akhir->copy()->addSeconds(30));
    }
}
