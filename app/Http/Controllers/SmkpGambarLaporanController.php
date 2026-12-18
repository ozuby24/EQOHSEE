<?php

namespace App\Http\Controllers;

use App\Models\{ActivityLog, SmkpAudit};
use App\Rules\LampiranBukti;
use App\Support\{BerkasUnggah, SmkpGambarLaporan, SmkpTtd};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gambar Laporan Audit (port DBEST #55; lihat App\Support\SmkpGambarLaporan):
 * unggah, ubah judul/pengantar/letak, geser urutan, hapus, dan tampilkan.
 * Rute tulis ada di grup `can:audit` + AksesAuditPerusahaan; semua yang
 * dapat membuka audit dapat melihat gambarnya.
 */
class SmkpGambarLaporanController extends Controller
{
    public function unggah(Request $request, SmkpAudit $smkp)
    {
        $d = $request->validate([
            'berkas'    => ['required', 'file', 'max:'.SmkpGambarLaporan::MAKS_KB, 'extensions:'.implode(',', SmkpGambarLaporan::EKSTENSI), new LampiranBukti()],
            'judul'     => ['nullable', 'string', 'max:200'],
            'pengantar' => ['nullable', 'string', 'max:600'],
            'letak'     => ['nullable', 'string', 'in:'.implode(',', array_keys(SmkpGambarLaporan::LETAK))],
        ], [
            'berkas.required'   => 'Pilih berkas gambar.',
            'berkas.max'        => 'Gambar paling besar '.BerkasUnggah::mb(SmkpGambarLaporan::MAKS_KB * 1024).'.',
            'berkas.extensions' => 'Gambar harus JPG atau PNG.',
            'berkas.uploaded'   => 'Berkas gagal terunggah, coba lagi.',
        ]);
        if (count(SmkpGambarLaporan::daftar($smkp)) >= SmkpGambarLaporan::MAKS) $this->penuh();

        $f = $d['berkas'];
        abort_unless(BerkasUnggah::diskCukup((int) $f->getSize()), 507, 'Ruang penyimpanan server hampir penuh.');
        $ext = strtolower($f->getClientOriginalExtension());
        $jalur = $f->storeAs(SmkpGambarLaporan::folder($smkp->id), Str::random(24).'.'.$ext, 'local');
        abort_if($jalur === false, 500, 'Berkas gagal disimpan.');

        $ukuran = SmkpGambarLaporan::rapikanBerkas($jalur);
        if (!$ukuran) {
            Storage::disk('local')->delete($jalur);
            throw ValidationException::withMessages(['berkas' => 'Berkas tidak dapat dibaca sebagai gambar JPG atau PNG.']);
        }
        $entri = SmkpGambarLaporan::rapikan($d) + [
            'kunci' => bin2hex(random_bytes(8)),
            'jalur' => $jalur,
            'nama'  => BerkasUnggah::namaAman($f->getClientOriginalName(), $ext, 'gambar'),
            'waktu' => now()->format('Y-m-d H:i'),
            'oleh'  => (string) $request->user()->name,
        ] + $ukuran;

        $masuk = $this->tulis($smkp, function (array &$daftar) use ($entri) {
            if (count($daftar) >= SmkpGambarLaporan::MAKS) return false;
            $daftar[] = $entri;

            return true;
        });
        if (!$masuk) {
            Storage::disk('local')->delete($jalur);
            $this->penuh();
        }
        ActivityLog::write('Unggah gambar laporan SMKP', $this->sebut($entri).' · '.$smkp->namaTampil(), 'smkp');

        return back()->with('ok', 'Gambar ditambahkan ke Laporan Audit ('.SmkpGambarLaporan::LETAK[$entri['letak']].').');
    }

    /** Judul, kalimat pengantar, dan letak satu gambar. Pindah letak: menjadi gambar terakhir di letak barunya. */
    public function ubah(Request $request, SmkpAudit $smkp, string $kunci)
    {
        $d = $request->validate([
            'judul'     => ['nullable', 'string', 'max:200'],
            'pengantar' => ['nullable', 'string', 'max:600'],
            'letak'     => ['required', 'string', 'in:'.implode(',', array_keys(SmkpGambarLaporan::LETAK))],
        ]);
        $baru = SmkpGambarLaporan::rapikan($d);
        $g = $this->tulis($smkp, function (array &$daftar) use ($kunci, $baru) {
            foreach ($daftar as $i => $x) {
                if (($x['kunci'] ?? null) !== $kunci) continue;
                $daftar[$i] = $baru + $x;
                if (SmkpGambarLaporan::letak($x['letak'] ?? null) !== $baru['letak']) {
                    $pindah = $daftar[$i];
                    array_splice($daftar, $i, 1);
                    $daftar[] = $pindah;
                }

                return $baru + $x;
            }

            return null;
        });
        abort_if($g === null, 404);
        ActivityLog::write('Ubah gambar laporan SMKP', $this->sebut($g).' · '.$smkp->namaTampil(), 'smkp');

        return back()->with('ok', 'Keterangan gambar tersimpan.');
    }

    /** Tukar urutan dengan gambar sebelumnya atau berikutnya pada letak yang sama. */
    public function geser(Request $request, SmkpAudit $smkp, string $kunci)
    {
        $arah = $request->validate(['arah' => ['required', 'in:naik,turun']])['arah'] === 'naik' ? -1 : 1;
        $g = $this->tulis($smkp, function (array &$daftar) use ($kunci, $arah) {
            foreach ($daftar as $i => $x) {
                if (($x['kunci'] ?? null) !== $kunci) continue;
                $letak = SmkpGambarLaporan::letak($x['letak'] ?? null);
                for ($j = $i + $arah; $j >= 0 && $j < count($daftar); $j += $arah) {
                    if (SmkpGambarLaporan::letak($daftar[$j]['letak'] ?? null) === $letak) {
                        $daftar[$i] = $daftar[$j];
                        $daftar[$j] = $x;
                        break;
                    }
                }

                return $x;
            }

            return null;
        });
        abort_if($g === null, 404);

        return back();
    }

    public function hapus(SmkpAudit $smkp, string $kunci)
    {
        $g = $this->tulis($smkp, function (array &$daftar) use ($kunci) {
            foreach ($daftar as $i => $x) {
                if (($x['kunci'] ?? null) === $kunci) {
                    array_splice($daftar, $i, 1);

                    return $x;
                }
            }

            return null;
        });
        abort_if($g === null, 404);
        if (SmkpGambarLaporan::milik($smkp, $g['jalur'] ?? null)) Storage::disk('local')->delete($g['jalur']);
        ActivityLog::write('Hapus gambar laporan SMKP', $this->sebut($g).' · '.$smkp->namaTampil(), 'smkp');

        return back()->with('ok', 'Gambar dihapus dari Laporan Audit.');
    }

    public function lihat(SmkpAudit $smkp, string $kunci)
    {
        $g = SmkpGambarLaporan::cari($smkp, $kunci);
        abort_unless($g, 404);

        return BerkasUnggah::kirim($g['jalur'], (string) ($g['nama'] ?? ''), (string) ($g['mime'] ?? '') ?: null, true);
    }

    /**
     * Baca-ubah-tulis daftar gambar dengan kunci baris audit (seperti tanda
     * tangan formulir). $ubah(array &$daftar) mengembalikan null (gambar
     * tidak ada) atau false (ditolak): tidak ada yang ditulis.
     */
    private function tulis(SmkpAudit $smkp, \Closure $ubah): mixed
    {
        return DB::transaction(function () use ($smkp, $ubah) {
            $a = SmkpAudit::query()->whereKey($smkp->id)->lockForUpdate()->firstOrFail();
            $t = SmkpTtd::rapikanAuditi((array) ($a->ttd_formulir ?? []), $a);
            $daftar = array_values(array_filter((array) ($t[SmkpGambarLaporan::KUNCI] ?? []), 'is_array'));
            $hasil = $ubah($daftar);
            if ($hasil === null || $hasil === false) return $hasil;
            if ($daftar) {
                $t[SmkpGambarLaporan::KUNCI] = array_values($daftar);
            } else {
                unset($t[SmkpGambarLaporan::KUNCI]);
            }
            $a->ttd_formulir = $t ?: null;
            $a->save();

            return $hasil;
        });
    }

    private function penuh(): never
    {
        throw ValidationException::withMessages(['berkas' => 'Paling banyak '.SmkpGambarLaporan::MAKS.' gambar per laporan. Hapus gambar yang tidak dipakai lebih dulu.']);
    }

    private function sebut(array $g): string
    {
        return 'Gambar '.(($g['judul'] ?? '') !== '' ? '"'.mb_substr((string) $g['judul'], 0, 80).'"' : (string) ($g['nama'] ?? ''));
    }
}
