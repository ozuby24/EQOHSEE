<?php

namespace App\Http\Controllers\Mohis;

use App\Http\Controllers\Aplikasi\KatalogController;
use App\Models\Company;
use App\Models\Mohis\{Jejak, Keputusan, Pak, Pekerja, Pemeriksaan, TindakLanjut};
use App\Models\User;
use App\Support\Mohis\Katalog;
use App\Support\Perusahaan;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Bagian bersama controller MOHIS.
 *
 * Setiap pintu masuk memeriksa hak MOHIS-nya sendiri lewat wajib(), dan
 * setiap penolakan tercatat di jejak audit berantai (ST-12): mencoba
 * membuka rekam klinis tanpa hak adalah kejadian yang harus dapat
 * diperiksa belakangan, bukan sekadar halaman 403 yang terlupakan.
 *
 * Rekam kesehatan selalu milik satu perusahaan. Baris tanpa perusahaan
 * terlihat oleh SEMUA perusahaan (arti company_id NULL di EQOHSEE), jadi
 * penulisan apa pun tanpa perusahaan ditolak, bukan disimpan sebagai
 * milik bersama.
 */
abstract class BasisMohis extends KatalogController
{
    protected function katalog(): string
    {
        return Katalog::class;
    }

    /**
     * Perusahaan yang dilihat administrator dibaca dari KUERI saja —
     * register pekerja punya kolom `perusahaan` berisi NAMA perusahaan
     * kontraktor. Pembacaan bawaan ikut membaca badan formulir, sehingga
     * nama yang diawali angka terbaca sebagai id perusahaan lain.
     */
    protected function perusahaanAktif(Request $request): ?int
    {
        $u = $request->user();
        if (!$u?->isAdmin()) return $u?->company_id;

        $q = $request->query('perusahaan');
        $diminta = is_string($q) && ctype_digit($q) ? (int) $q : null;
        if ($diminta && Company::withoutGlobalScopes()->whereKey($diminta)->exists()) return $diminta;

        return Perusahaan::terpilih($u) ?? $u->company_id;
    }

    /** Perusahaan tempat rekam BARU disimpan — wajib ada. */
    protected function perusahaanSimpan(Request $request): ?int
    {
        $c = parent::perusahaanSimpan($request);
        if (!$c) {
            throw ValidationException::withMessages([
                'perusahaan' => 'Pilih perusahaan lebih dulu — rekam kesehatan selalu milik satu perusahaan dan tidak boleh tersimpan sebagai data bersama.',
            ]);
        }

        return $c;
    }

    protected function boleh(string $hak): bool
    {
        return Gate::allows('mohis.'.$hak);
    }

    /** Hak MOHIS pengguna untuk halaman. */
    protected function hak(): array
    {
        return collect(Katalog::HAK)->mapWithKeys(fn ($h) => [$h => $this->boleh($h)])->all();
    }

    /**
     * Lanjut bila pengguna memegang SALAH SATU hak; bila tidak, catat
     * penolakannya di jejak audit lalu 403.
     */
    protected function wajib(Request $request, string ...$hak): void
    {
        foreach ($hak as $h) {
            if ($this->boleh($h)) return;
        }

        Jejak::catat($request->user()?->company_id ?? $this->perusahaanAktif($request), 'akses_ditolak', null, null,
            'Butuh hak '.implode(' atau ', $hak).' · '.$request->method().' /'.ltrim($request->path(), '/'));

        abort(403, 'Peran MOHIS Anda tidak mencakup halaman atau tindakan ini.');
    }

    protected function bersama(Request $request, ?int $c): array
    {
        $u = $request->user();
        $data = parent::bersama($request, $c) + [
            'hak' => $this->hak(),
            'peranSaya' => $u?->isAdmin() ? 'Administrator' : (User::PERAN_MOHIS[$u?->mohis_role ?? ''] ?? 'Tanpa peran MOHIS'),
            'hariIni' => Waktu::kini()->toDateString(),
        ];

        /* Administrator tanpa perusahaan terpilih melihat GABUNGAN semua
           perusahaan: lingkup datanya tidak menyaring apa pun. Label
           "Tanpa perusahaan" di situ membuat dasbor yang menjumlahkan
           seluruh perusahaan tampak seperti dasbor milik tak seorang pun. */
        if ($c === null && $u?->isAdmin()) $data['namaPerusahaan'] = 'Semua perusahaan';

        return $data;
    }

    /** Teks kueri sederhana — larik dan teks kepanjangan diabaikan. */
    protected function teksKueri(Request $request, string $kunci, int $maks = 100): ?string
    {
        $v = $request->query($kunci);

        return is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $maks) : null;
    }

    /** Pekerja milik perusahaan aktif, atau 404. */
    protected function pekerja(Request $request, int $id): Pekerja
    {
        $c = $this->perusahaanAktif($request);

        return Pekerja::query()->whereKey($id)->when($c, fn ($q) => $q->where('company_id', $c))->firstOrFail();
    }

    /* ═══════════ daftar katalog dengan hak MOHIS ═══════════ */

    /** Hak untuk melihat daftar sebuah modul katalog. */
    private function hakLihat(string $modul): array
    {
        return $modul === 'pajanan' ? ['pajanan'] : ['tambah', 'master'];
    }

    public function daftar(Request $request, string $modul)
    {
        $this->wajib($request, ...$this->hakLihat($modul));

        return parent::daftar($request, $modul);
    }

    public function csv(Request $request, string $modul)
    {
        $this->wajib($request, ...$this->hakLihat($modul));
        Jejak::catat($this->perusahaanAktif($request), 'ekspor', $modul, null, 'Ekspor CSV '.(Katalog::modul($modul)['judul'] ?? $modul));

        return parent::csv($request, $modul);
    }

    public function simpan(Request $request, string $modul)
    {
        if ($modul === 'pajanan') $this->wajib($request, 'pajanan');

        return parent::simpan($request, $modul);
    }

    public function perbarui(Request $request, string $modul, int $id)
    {
        if ($modul === 'pajanan') $this->wajib($request, 'pajanan');

        return parent::perbarui($request, $modul, $id);
    }

    /**
     * Pekerja yang sudah punya rekam kesehatan tidak dapat dihapus:
     * menghapusnya akan ikut menghapus seluruh pemeriksaan, keputusan
     * kelayakan, dan kasus PAK-nya. Statusnya yang diubah.
     */
    public function hapus(Request $request, string $modul, int $id)
    {
        if ($modul === 'pajanan') $this->wajib($request, 'pajanan');

        if ($modul === 'pekerja') {
            $ada = Pemeriksaan::withoutGlobalScopes()->where('pekerja_id', $id)->exists()
                || Keputusan::withoutGlobalScopes()->where('pekerja_id', $id)->exists()
                || Pak::withoutGlobalScopes()->where('pekerja_id', $id)->exists()
                || TindakLanjut::withoutGlobalScopes()->where('pekerja_id', $id)->exists();
            if ($ada) {
                return back()->with('galat', 'Pekerja ini sudah punya rekam kesehatan, jadi tidak dapat dihapus. Ubah statusnya menjadi Nonaktif atau Purna Kerja — rekam medisnya tetap tersimpan.');
            }
        }

        return parent::hapus($request, $modul, $id);
    }

    /**
     * Rasio pajanan dihitung server: hasil ukur ÷ NAB, kecuali bising
     * yang memakai dosis nilai tukar 3 dB (Permenaker 5/2018: 85 dBA
     * 8 jam, 88 dBA 4 jam, …). Satuan harus cocok dengan agennya.
     */
    protected function olah(string $modul, array $data, ?Model $lama, ?int $c): array
    {
        $hari = Waktu::kini()->toDateString();

        if ($modul === 'pekerja') {
            $lahir = self::tanggal($data['tanggal_lahir'] ?? null);
            $mulai = self::tanggal($data['mulai_kerja'] ?? null);
            if ($lahir && $lahir > $hari) {
                throw ValidationException::withMessages(['tanggal_lahir' => 'Tanggal lahir tidak boleh di masa depan.']);
            }
            if ($lahir && $mulai && $mulai < $lahir) {
                throw ValidationException::withMessages(['mulai_kerja' => 'Mulai kerja tidak boleh sebelum tanggal lahir.']);
            }
            // Disimpan sebagai 'Y-m-d' persis: kueri MOHIS membandingkan tanggal sebagai teks.
            if (array_key_exists('tanggal_lahir', $data)) $data['tanggal_lahir'] = $lahir;
            if (array_key_exists('mulai_kerja', $data)) $data['mulai_kerja'] = $mulai;

            return $data;
        }

        if ($modul !== 'pajanan') return $data;

        $sah = Katalog::SATUAN_PER_AGEN[$data['agen']] ?? [];
        if ($sah !== [] && !in_array($data['satuan'], $sah, true)) {
            throw ValidationException::withMessages(['satuan' => "Satuan {$data['agen']} harus ".implode(' atau ', $sah).'.']);
        }
        $data['tanggal'] = self::tanggal($data['tanggal'] ?? null);
        if (($data['tanggal'] ?? '') > $hari) {
            throw ValidationException::withMessages(['tanggal' => 'Tanggal ukur tidak boleh di masa depan.']);
        }

        $nilai = (float) $data['nilai'];
        $nab = (float) $data['nab'];
        $rasio = $data['agen'] === 'Bising' ? 2 ** (($nilai - $nab) / 3) : $nilai / $nab;
        if ($rasio > 1000) {
            throw ValidationException::withMessages(['nilai' => 'Hasil ukur lebih dari 1.000× NAB — periksa kembali angka dan satuannya.']);
        }
        $data['rasio'] = round($rasio, 3);

        return $data;
    }

    /** Tanggal tervalidasi ('date') sebagai 'Y-m-d' untuk dibandingkan. */
    protected static function tanggal(mixed $v): ?string
    {
        return is_string($v) && trim($v) !== '' ? \Illuminate\Support\Carbon::parse($v)->toDateString() : null;
    }

    /** Isian saran (datalist) dari register pekerja dan pajanan perusahaan aktif. */
    protected function saran(string $nama, ?int $c): Collection
    {
        $pekerja = fn (string $kolom) => Pekerja::query()->when($c, fn ($q) => $q->where('company_id', $c))->whereNotNull($kolom)->distinct()->limit(300)->pluck($kolom);

        return match ($nama) {
            'departemen', 'site', 'perusahaan', 'jabatan' => $pekerja($nama),
            'seg' => $pekerja('seg')->merge(\App\Models\Mohis\Pajanan::query()->when($c, fn ($q) => $q->where('company_id', $c))->whereNotNull('seg')->distinct()->limit(300)->pluck('seg')),
            default => collect(),
        };
    }
}
