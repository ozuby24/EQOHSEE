<?php

namespace App\Http\Controllers\Mohis;

use App\Models\Mohis\{Impor as Berkas, Jejak, Setelan};
use App\Support\Mohis\{Hasil, Impor, Pemberitahuan, Prioritas, Rahma};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Impor MCU dari CSV templat MOHIS — dua tahap.
 *
 * Unggah hanya membuat PRATINJAU: tidak ada rekam klinis yang tersentuh
 * sampai pengguna menekan Terapkan. Berkas yang identik dengan berkas
 * yang sudah diterapkan ditolak; pratinjau yang dibatalkan tidak
 * meninggalkan baris apa pun selain catatan pembatalannya.
 */
class ImporController extends BasisMohis
{
    public const MAKS_KB = 5120;

    public function index(Request $request)
    {
        $this->wajib($request, 'periksa');
        $c = $this->perusahaanAktif($request);

        $daftar = Berkas::query()->when($c, fn ($q) => $q->where('company_id', $c))->with('user:id,name')
            ->orderByDesc('id')->limit(30)
            ->get(['id', 'company_id', 'user_id', 'nama_berkas', 'baris', 'diterima', 'ditolak', 'status', 'ringkasan', 'diterapkan_pada', 'created_at']);

        $pilih = $request->query('id');
        $aktif = is_string($pilih) && ctype_digit($pilih) ? $daftar->firstWhere('id', (int) $pilih) : null;
        $aktif ??= $daftar->firstWhere('status', Berkas::PRATINJAU);

        return Inertia::render('Mohis/Impor', $this->bersama($request, $c) + [
            'daftar' => $daftar->map(fn (Berkas $b) => [
                'id' => $b->id, 'nama' => $b->nama_berkas, 'baris' => $b->baris, 'diterima' => $b->diterima, 'ditolak' => $b->ditolak,
                'status' => $b->status, 'oleh' => $b->user?->name, 'dibuat' => $b->created_at?->toIso8601String(),
                'diterapkan' => $b->diterapkan_pada?->toIso8601String(), 'hasil' => $b->ringkasan['hasil'] ?? null,
            ])->values(),
            'aktif' => $aktif ? [
                'id' => $aktif->id, 'nama' => $aktif->nama_berkas, 'status' => $aktif->status, 'baris' => $aktif->baris,
                'diterima' => $aktif->diterima, 'ditolak' => $aktif->ditolak, 'ringkasan' => $aktif->ringkasan ?? [],
                'dibuat' => $aktif->created_at?->toIso8601String(),
            ] : null,
            'templat' => Impor::TEMPLAT,
            'maksBaris' => Impor::MAKS_BARIS,
            'maksKb' => self::MAKS_KB,
            'kebijakan' => Setelan::untuk($c)->kebijakan_rentang,
            'labelKebijakan' => Rahma::KEBIJAKAN,
            'labelPrioritas' => Prioritas::LABEL,
            'labelStatus' => Hasil::LABEL_STATUS,
            // Label data yang kurang pada pratinjau — kode observasi ditampilkan dengan namanya.
            'kamus' => MohisController::kamusObservasi(),
        ]);
    }

    public function unggah(Request $request)
    {
        $this->wajib($request, 'periksa');
        $c = $this->perusahaanSimpan($request);
        $request->validate(['berkas' => ['required', 'file', 'max:'.self::MAKS_KB, 'extensions:csv,txt']],
            ['berkas.extensions' => 'Berkas harus CSV (.csv atau .txt). Dari Excel: Simpan Sebagai → CSV UTF-8.'], ['berkas' => 'berkas']);

        $f = $request->file('berkas');
        $isi = (string) file_get_contents($f->getRealPath());
        if (str_contains($isi, "\0")) {
            throw ValidationException::withMessages(['berkas' => 'Isi berkas bukan teks CSV — berkas Excel (.xlsx) perlu disimpan ulang sebagai CSV lebih dulu.']);
        }
        // Ekspor Excel lama berkode Windows-1252; ubah ke UTF-8 supaya nama tidak rusak.
        if (!mb_check_encoding($isi, 'UTF-8')) $isi = mb_convert_encoding($isi, 'UTF-8', 'Windows-1252');

        $nama = mb_substr((string) $f->getClientOriginalName(), 0, 190) ?: 'impor.csv';
        $b = Impor::pratinjau($nama, $isi, $c, $request->user()->id, Setelan::untuk($c)->kebijakan_rentang);

        Jejak::catat($c, 'impor', 'impor', $b->id, 'Pratinjau '.$nama.' · '.$b->baris.' baris · '.$b->diterima.' diterima · '.$b->ditolak.' ditolak');

        $kurang = $b->ringkasan['kolom_kurang'] ?? [];
        $pesan = $kurang !== []
            ? ['galat', 'Kolom wajib tidak ada: '.implode(', ', $kurang).'. Gunakan templat MOHIS.']
            : ['ok', 'Pratinjau siap: '.$b->diterima.' baris dapat diterapkan, '.$b->ditolak.' ditolak. Belum ada data yang tersimpan ke rekam klinis.'];

        return redirect()->route('mohis.impor', ['id' => $b->id] + $request->only('perusahaan'))->with($pesan[0], $pesan[1]);
    }

    /** Pratinjau milik perusahaan aktif, atau 404. */
    private function berkas(Request $request, int $id): Berkas
    {
        $c = $this->perusahaanAktif($request);

        return Berkas::query()->whereKey($id)->when($c, fn ($q) => $q->where('company_id', $c))->firstOrFail();
    }

    public function terapkan(Request $request, int $id)
    {
        $this->wajib($request, 'periksa');
        $b = $this->berkas($request, $id);
        if (!$b->company_id) throw ValidationException::withMessages(['berkas' => 'Berkas impor tanpa perusahaan tidak dapat diterapkan.']);

        $hasil = DB::transaction(function () use ($b) {
            // Kunci baris berkas: dua klik Terapkan tidak boleh menulis dua kali.
            $kini = Berkas::withoutGlobalScopes()->whereKey($b->id)->lockForUpdate()->first();
            if (!$kini || $kini->status !== Berkas::PRATINJAU) {
                throw ValidationException::withMessages(['berkas' => 'Berkas ini sudah diterapkan atau dibatalkan.']);
            }
            if ((int) $kini->diterima === 0) {
                throw ValidationException::withMessages(['berkas' => 'Tidak ada baris yang dapat diterapkan dari berkas ini.']);
            }
            $sama = Berkas::withoutGlobalScopes()->where('company_id', $kini->company_id)->where('sidik', $kini->sidik)
                ->where('status', Berkas::DITERAPKAN)->value('diterapkan_pada');
            if ($sama) {
                throw ValidationException::withMessages(['berkas' => 'Berkas yang sama persis sudah pernah diterapkan — tidak diterapkan dua kali.']);
            }

            return Impor::terapkan($kini);
        });

        // Pemberitahuan sesudah transaksi selesai: surel tidak boleh mendahului datanya.
        $dikirim = 0;
        foreach ($hasil['urgent'] as $t) $dikirim += Pemberitahuan::kirim($t);

        Jejak::catat($b->company_id, 'impor', 'impor', $b->id,
            'Terapkan '.$b->nama_berkas.' · '.$hasil['dibuat'].' pemeriksaan · '.$hasil['dilewati'].' dilewati · '.$hasil['pekerja_baru'].' pekerja baru · '.count($hasil['urgent']).' URGENT');

        return redirect()->route('mohis.impor', ['id' => $b->id] + $request->only('perusahaan'))->with('ok',
            $hasil['dibuat'].' pemeriksaan tersimpan dan dinilai'.($hasil['dilewati'] ? ', '.$hasil['dilewati'].' dilewati karena sudah ada' : '')
            .($hasil['pekerja_baru'] ? ', '.$hasil['pekerja_baru'].' pekerja baru terdaftar' : '').'.'
            .(count($hasil['urgent']) ? ' '.count($hasil['urgent']).' temuan URGENT masuk antrean'.($dikirim ? ' dan dokter sudah diberi tahu.' : '.') : ''));
    }

    public function batal(Request $request, int $id)
    {
        $this->wajib($request, 'periksa');
        $b = $this->berkas($request, $id);
        if ($b->status !== Berkas::PRATINJAU) return back()->with('galat', 'Hanya pratinjau yang dapat dibatalkan.');

        $b->forceFill(['status' => Berkas::DIBATALKAN, 'data' => null])->save();
        Jejak::catat($b->company_id, 'impor', 'impor', $b->id, 'Batalkan pratinjau '.$b->nama_berkas);

        return redirect()->route('mohis.impor', $request->only('perusahaan'))->with('ok', 'Pratinjau '.$b->nama_berkas.' dibatalkan. Tidak ada data yang tersimpan.');
    }

    /** Templat CSV berisi kepala kolom dan dua baris contoh sintetis. */
    public function templat(Request $request)
    {
        $this->wajib($request, 'periksa');

        return response()->streamDownload(function () {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, Impor::TEMPLAT, ',', '"', '');
            foreach (Impor::CONTOH as $r) fputcsv($f, $r, ',', '"', '');
            fclose($f);
        }, 'templat-impor-mcu-mohis.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
