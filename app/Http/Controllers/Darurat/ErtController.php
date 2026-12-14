<?php

namespace App\Http\Controllers\Darurat;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Darurat\{Anggota, Jarak, Kompetensi, Kontak, Mitra, Pelatihan, Peserta, Posisi, Roster, Tim, Zona};
use App\Models\Miners\Pekerja;
use App\Support\Darurat\{Katalog, Kesiapan};
use App\Support\Perusahaan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Tanggap Darurat tahap A (Update 64): organisasi ERT.
 *
 * Struktur komando dan kontraktor mitra, roster jaga, zona operasi
 * dengan Pos FAR dan jarak ke faskes rujukan, serta kompetensi,
 * pelatihan, dan kesiapan fisik anggota.
 *
 * Semua rujukan ke baris lain (induk jabatan, mitra, anggota, zona,
 * faskes) dibaca lewat scope perusahaan, sehingga id milik perusahaan
 * lain terbaca sebagai tidak ada, bukan sebagai rujukan yang sah.
 */
class ErtController extends Controller
{
    /* ═══════════ struktur komando dan mitra ═══════════ */

    public function struktur(Request $request)
    {
        $posisi = Posisi::query()->with('mitra:id,nama,singkatan')->orderBy('urutan')->orderBy('id')->get();
        $mitra = Mitra::query()->withCount('anggota')->orderBy('urutan')->orderBy('nama')->get();
        $kini = now();

        return Inertia::render('Darurat/Struktur', [
            'judul'    => 'Struktur Komando ERT',
            'subjudul' => 'Jabatan dari ERMC sampai fungsi tim, tugasnya, dan kontraktor mitra',
            'posisi' => $posisi->map(fn (Posisi $p) => [
                'id' => $p->id, 'induk_id' => $p->induk_id, 'lapis' => $p->lapis, 'labelLapis' => Katalog::LAPIS_POSISI[$p->lapis] ?? $p->lapis,
                'jabatan' => $p->jabatan, 'singkatan' => $p->singkatan, 'fungsi' => $p->fungsi,
                'labelFungsi' => $p->fungsi ? (Katalog::PERAN_TIM[$p->fungsi] ?? $p->fungsi) : null,
                'nama' => $p->nama, 'telepon' => $p->telepon, 'mitra_id' => $p->mitra_id, 'mitra' => $p->mitra?->singkatan ?: $p->mitra?->nama,
                'pekerja_id' => $p->pekerja_id, 'tugas' => array_values($p->tugas ?? []), 'urutan' => $p->urutan,
                'urlUbah' => route('darurat.posisi.ubah', $p->id), 'urlHapus' => route('darurat.posisi.hapus', $p->id),
            ])->all(),
            'mitra' => $mitra->map(fn (Mitra $m) => [
                'id' => $m->id, 'nama' => $m->nama, 'singkatan' => $m->singkatan, 'pic' => $m->pic, 'jabatan_pic' => $m->jabatan_pic,
                'telepon' => $m->telepon, 'jumlah_personel' => $m->jumlah_personel, 'sumber_daya' => $m->sumber_daya,
                'nomor_perjanjian' => $m->nomor_perjanjian, 'berlaku_sampai' => $m->berlaku_sampai?->toDateString(),
                'berlakuLabel' => $m->berlaku_sampai?->translatedFormat('d M Y'),
                'perjanjianLewat' => $m->berlaku_sampai !== null && $m->berlaku_sampai->lt($kini->copy()->startOfDay()),
                'aktif' => $m->aktif, 'urutan' => $m->urutan, 'anggotaTerdaftar' => (int) $m->anggota_count,
                'urlUbah' => route('darurat.mitra.ubah', $m->id), 'urlHapus' => route('darurat.mitra.hapus', $m->id),
            ])->all(),
            'opsi' => [
                'lapis'  => Katalog::opsi(Katalog::LAPIS_POSISI),
                'fungsi' => Katalog::opsi(Katalog::PERAN_TIM),
                'mitra'  => $mitra->map(fn (Mitra $m) => ['nilai' => (string) $m->id, 'label' => $m->nama])->all(),
                'pekerja' => $this->opsiPekerja(),
            ],
            'tautan' => [
                'posisi' => route('darurat.posisi.simpan'), 'baku' => route('darurat.struktur.baku'),
                'mitra' => route('darurat.mitra.simpan'), 'dasbor' => route('darurat.index'), 'tim' => route('darurat.tim'),
                'cetak' => route('darurat.ert.cetak'),
            ],
        ]);
    }

    public function posisiSimpan(Request $request)
    {
        $p = Posisi::create($this->validasiPosisi($request, null) + ['company_id' => $this->perusahaanId()]);
        ActivityLog::write('Tambah jabatan struktur ERT', $p->jabatan, 'darurat');

        return back(303)->with('ok', 'Jabatan '.$p->jabatan.' tersimpan.');
    }

    public function posisiUbah(Request $request, int $posisi)
    {
        $p = Posisi::query()->findOrFail($posisi);
        $p->update($this->validasiPosisi($request, $p));

        return back(303)->with('ok', 'Jabatan '.$p->jabatan.' diperbarui.');
    }

    public function posisiHapus(int $posisi)
    {
        $p = Posisi::query()->findOrFail($posisi);

        /* Bawahan naik satu lapis ke induk jabatan yang dihapus, supaya
           cabang struktur tidak terputus dan melayang tanpa atasan. */
        DB::transaction(function () use ($p) {
            Posisi::query()->where('induk_id', $p->id)->update(['induk_id' => $p->induk_id]);
            ActivityLog::write('Hapus jabatan struktur ERT', $p->jabatan, 'darurat');
            $p->delete();
        });

        return back(303)->with('ok', 'Jabatan dihapus. Bawahannya dipindah ke atasan jabatan itu.');
    }

    /** Memasang kerangka struktur bawaan, hanya bila belum ada satu jabatan pun. */
    public function strukturBaku(Request $request)
    {
        abort_if(Posisi::query()->exists(), 409, 'Struktur sudah ada. Kerangka bawaan hanya untuk struktur yang masih kosong.');
        $cid = $this->perusahaanId();

        DB::transaction(function () use ($cid) {
            $id = [];
            foreach (Katalog::STRUKTUR_BAKU as $i => [$kunci, $induk, $lapis, $jabatan, $singkatan, $fungsi, $tugas]) {
                $id[$kunci] = Posisi::create([
                    'company_id' => $cid, 'induk_id' => $induk ? $id[$induk] : null, 'lapis' => $lapis, 'jabatan' => $jabatan,
                    'singkatan' => $singkatan, 'fungsi' => $fungsi, 'tugas' => $tugas, 'urutan' => $i,
                ])->id;
            }
        });
        ActivityLog::write('Pasang kerangka struktur ERT', count(Katalog::STRUKTUR_BAKU).' jabatan', 'darurat');

        return back(303)->with('ok', 'Kerangka struktur terpasang. Isi nama dan nomor tiap jabatan.');
    }

    private function validasiPosisi(Request $request, ?Posisi $diri): array
    {
        $v = $request->validate([
            'induk_id'   => ['nullable', 'integer'],
            'lapis'      => ['required', Rule::in(array_keys(Katalog::LAPIS_POSISI))],
            'jabatan'    => ['required', 'string', 'max:160'],
            'singkatan'  => ['nullable', 'string', 'max:20'],
            'fungsi'     => ['nullable', Rule::in(array_keys(Katalog::PERAN_TIM))],
            'nama'       => ['nullable', 'string', 'max:150'],
            'telepon'    => ['nullable', 'string', 'max:30'],
            'mitra_id'   => ['nullable', 'integer'],
            'pekerja_id' => ['nullable', 'integer'],
            'tugas'      => ['nullable', 'array', 'max:20'],
            'tugas.*'    => ['nullable', 'string', 'max:400'],
            'urutan'     => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $induk = !empty($v['induk_id']) ? Posisi::query()->find($v['induk_id']) : null;
        if ($induk && $diri) {
            /* Jabatan tidak boleh menjadi atasan dirinya sendiri, langsung
               maupun lewat bawahannya: struktur itu akan berputar dan
               tidak pernah sampai ke puncak. */
            for ($cek = $induk, $langkah = 0; $cek && $langkah < 50; $cek = $cek->induk, $langkah++) {
                if ($cek->id === $diri->id) {
                    throw ValidationException::withMessages(['induk_id' => 'Atasan tidak boleh jabatan ini sendiri atau bawahannya.']);
                }
            }
        }
        $v['induk_id'] = $induk?->id;
        $v['mitra_id'] = !empty($v['mitra_id']) ? Mitra::query()->find($v['mitra_id'])?->id : null;

        $p = !empty($v['pekerja_id']) ? Pekerja::query()->find($v['pekerja_id']) : null;
        $v['pekerja_id'] = $p?->id;
        $v['nama'] = trim((string) ($v['nama'] ?? '')) ?: $p?->nama;
        $v['telepon'] = ($v['telepon'] ?? null) ?: $p?->telepon;
        $v['tugas'] = array_values(array_filter(array_map(fn ($t) => trim((string) $t), $v['tugas'] ?? []), fn ($t) => $t !== ''));
        $v['urutan'] ??= 0;

        return $v;
    }

    public function mitraSimpan(Request $request)
    {
        $m = Mitra::create($this->validasiMitra($request) + ['company_id' => $this->perusahaanId()]);
        ActivityLog::write('Tambah kontraktor mitra ERT', $m->nama, 'darurat');

        return back(303)->with('ok', 'Mitra '.$m->nama.' tersimpan.');
    }

    public function mitraUbah(Request $request, int $mitra)
    {
        $m = Mitra::query()->findOrFail($mitra);
        $m->update($this->validasiMitra($request));

        return back(303)->with('ok', 'Mitra '.$m->nama.' diperbarui.');
    }

    public function mitraHapus(int $mitra)
    {
        $m = Mitra::query()->findOrFail($mitra);
        abort_if($m->roster()->exists(), 409, 'Mitra ini masih punya jadwal roster. Nonaktifkan saja supaya riwayatnya tetap ada.');
        ActivityLog::write('Hapus kontraktor mitra ERT', $m->nama, 'darurat');
        $m->delete();

        return back(303)->with('ok', 'Mitra dihapus.');
    }

    private function validasiMitra(Request $request): array
    {
        $v = $request->validate([
            'nama'             => ['required', 'string', 'max:160'],
            'singkatan'        => ['nullable', 'string', 'max:20'],
            'pic'              => ['nullable', 'string', 'max:150'],
            'jabatan_pic'      => ['nullable', 'string', 'max:120'],
            'telepon'          => ['nullable', 'string', 'max:30'],
            'jumlah_personel'  => ['nullable', 'integer', 'min:0', 'max:9999'],
            'sumber_daya'      => ['nullable', 'string', 'max:2000'],
            'nomor_perjanjian' => ['nullable', 'string', 'max:80'],
            'berlaku_sampai'   => ['nullable', 'date'],
            'aktif'            => ['boolean'],
            'urutan'           => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
        $v['aktif'] = $request->boolean('aktif', true);
        $v['urutan'] ??= 0;

        return $v;
    }

    /* ═══════════ roster jaga ═══════════ */

    public function roster(Request $request)
    {
        $kini = now();
        $bulan = $this->bulan($request);
        $awal = $bulan->copy()->startOfMonth();
        $akhir = $bulan->copy()->endOfMonth();
        $mitra = (int) $request->query('mitra', 0);
        $shift = (string) $request->query('shift', '');
        if (!array_key_exists($shift, Katalog::SHIFT_ROSTER)) $shift = '';

        $baris = Roster::query()->with(['mitra:id,nama,singkatan', 'zona:id,kode,nama'])
            ->whereDate('mulai', '<=', $akhir->toDateString())->whereDate('selesai', '>=', $awal->toDateString())
            ->when($mitra > 0, fn ($q) => $q->where('mitra_id', $mitra))
            ->when($shift !== '', fn ($q) => $q->where('shift', $shift))
            ->orderBy('mulai')->orderBy('shift')->orderBy('nama')->get();

        $sekarang = Kesiapan::shiftKini($kini);

        return Inertia::render('Darurat/Roster', [
            'judul'    => 'Roster Jaga ERT',
            'subjudul' => 'Jadwal siaga per shift, perusahaan, dan zona',
            'f' => ['bulan' => $bulan->format('Y-m'), 'mitra' => $mitra ?: '', 'shift' => $shift],
            'bulanLabel' => $bulan->translatedFormat('F Y'),
            'sekarang' => [
                'shift' => Katalog::SHIFT_ROSTER[$sekarang['shift']],
                'tanggal' => $sekarang['tanggal']->translatedFormat('l, d M Y'),
                'jam' => sprintf('%02d.00 sampai %02d.00', $sekarang['shift'] === 'siang' ? Katalog::JAM_SIANG : Katalog::JAM_MALAM,
                    $sekarang['shift'] === 'siang' ? Katalog::JAM_MALAM : Katalog::JAM_SIANG),
            ],
            'siaga' => Kesiapan::siaga($kini)->map(fn (Roster $r) => $this->barisRoster($r))->values()->all(),
            'roster' => $baris->map(fn (Roster $r) => $this->barisRoster($r))->all(),
            'opsi' => [
                'anggota' => Anggota::query()->with('mitra:id,nama')->orderBy('nama')->get(['id', 'nama', 'telepon', 'mitra_id'])
                    ->map(fn (Anggota $a) => ['nilai' => (string) $a->id, 'label' => $a->nama, 'telepon' => $a->telepon, 'mitra_id' => $a->mitra_id])->all(),
                'mitra'  => Mitra::query()->orderBy('urutan')->orderBy('nama')->get(['id', 'nama'])->map(fn ($m) => ['nilai' => (string) $m->id, 'label' => $m->nama])->all(),
                'zona'   => $this->opsiZona(),
                'posisi' => Katalog::opsi(Katalog::POSISI_ROSTER),
                'shift'  => Katalog::opsi(Katalog::SHIFT_ROSTER),
            ],
            'tautan' => ['daftar' => route('darurat.roster'), 'simpan' => route('darurat.roster.simpan'), 'salin' => route('darurat.roster.salin'), 'dasbor' => route('darurat.index')],
        ]);
    }

    private function barisRoster(Roster $r): array
    {
        return [
            'id' => $r->id, 'nama' => $r->nama, 'posisi' => $r->posisi, 'labelPosisi' => Katalog::POSISI_ROSTER[$r->posisi] ?? $r->posisi,
            'telepon' => $r->telepon, 'shift' => $r->shift, 'labelShift' => Katalog::SHIFT_ROSTER[$r->shift] ?? $r->shift,
            'mulai' => $r->mulai->toDateString(), 'selesai' => $r->selesai->toDateString(),
            'rentang' => $r->mulai->translatedFormat('d M').' sampai '.$r->selesai->translatedFormat('d M Y'),
            'anggota_id' => $r->anggota_id, 'mitra_id' => $r->mitra_id, 'zona_id' => $r->zona_id,
            'mitra' => $r->mitra?->singkatan ?: $r->mitra?->nama, 'zona' => $r->zona ? $r->zona->kode.' · '.$r->zona->nama : null,
            'catatan' => $r->catatan,
            'urlUbah' => route('darurat.roster.ubah', $r->id), 'urlHapus' => route('darurat.roster.hapus', $r->id),
        ];
    }

    public function rosterSimpan(Request $request)
    {
        $r = Roster::create($this->validasiRoster($request) + ['company_id' => $this->perusahaanId()]);

        return back(303)->with('ok', $r->nama.' masuk roster '.$r->mulai->translatedFormat('d M').'.');
    }

    public function rosterUbah(Request $request, int $roster)
    {
        $r = Roster::query()->findOrFail($roster);
        $r->update($this->validasiRoster($request));

        return back(303)->with('ok', 'Roster '.$r->nama.' diperbarui.');
    }

    public function rosterHapus(int $roster)
    {
        $r = Roster::query()->findOrFail($roster);
        $r->delete();

        return back(303)->with('ok', 'Baris roster dihapus.');
    }

    /**
     * Menyalin roster satu minggu ke minggu sesudahnya: baris yang mulai
     * dalam tujuh hari sejak tanggal `dari` digeser tujuh hari. Baris yang
     * sudah ada di minggu tujuan untuk orang dan shift yang sama tidak
     * digandakan.
     */
    public function rosterSalin(Request $request)
    {
        $v = $request->validate(['dari' => ['required', 'date']]);
        $dari = Carbon::parse($v['dari'])->startOfDay();
        $sampai = $dari->copy()->addDays(6);
        $cid = $this->perusahaanId();
        $n = 0;

        DB::transaction(function () use ($dari, $sampai, $cid, &$n) {
            $sumber = Roster::query()->whereDate('mulai', '>=', $dari->toDateString())->whereDate('mulai', '<=', $sampai->toDateString())->get();
            foreach ($sumber as $r) {
                $mulai = $r->mulai->copy()->addDays(7);
                $ada = Roster::query()->where('nama', $r->nama)->where('shift', $r->shift)->whereDate('mulai', $mulai->toDateString())->exists();
                if ($ada) continue;
                Roster::create([
                    'company_id' => $r->company_id ?? $cid, 'anggota_id' => $r->anggota_id, 'mitra_id' => $r->mitra_id, 'zona_id' => $r->zona_id,
                    'nama' => $r->nama, 'posisi' => $r->posisi, 'telepon' => $r->telepon, 'shift' => $r->shift, 'catatan' => $r->catatan,
                    'mulai' => $mulai->toDateString(), 'selesai' => $r->selesai->copy()->addDays(7)->toDateString(),
                ]);
                $n++;
            }
        });

        return back(303)->with('ok', $n ? $n.' baris roster disalin ke minggu berikutnya.' : 'Tidak ada baris baru yang perlu disalin.');
    }

    private function validasiRoster(Request $request): array
    {
        $v = $request->validate([
            'anggota_id' => ['nullable', 'integer'],
            'nama'       => ['nullable', 'string', 'max:150'],
            'posisi'     => ['required', Rule::in(array_keys(Katalog::POSISI_ROSTER))],
            'telepon'    => ['nullable', 'string', 'max:30'],
            'mitra_id'   => ['nullable', 'integer'],
            'zona_id'    => ['nullable', 'integer'],
            'shift'      => ['required', Rule::in(array_keys(Katalog::SHIFT_ROSTER))],
            'mulai'      => ['required', 'date'],
            'selesai'    => ['required', 'date', 'after_or_equal:mulai'],
            'catatan'    => ['nullable', 'string', 'max:300'],
        ]);

        $a = !empty($v['anggota_id']) ? Anggota::query()->find($v['anggota_id']) : null;
        $v['anggota_id'] = $a?->id;
        $v['nama'] = trim((string) ($v['nama'] ?? '')) ?: (string) $a?->nama;
        $v['telepon'] = ($v['telepon'] ?? null) ?: $a?->telepon;
        $v['mitra_id'] = !empty($v['mitra_id']) ? Mitra::query()->find($v['mitra_id'])?->id : $a?->mitra_id;
        $v['zona_id'] = !empty($v['zona_id']) ? Zona::query()->find($v['zona_id'])?->id : null;

        if ($v['nama'] === '') {
            throw ValidationException::withMessages(['nama' => 'Pilih anggota ERT, atau isi nama.']);
        }

        return $v;
    }

    /* ═══════════ zona, Pos FAR, dan jarak ke faskes ═══════════ */

    public function zona(Request $request)
    {
        $zona = Zona::query()->orderBy('km_awal')->orderBy('urutan')->get();
        $faskes = Kontak::query()->whereIn('jenis', ['rumah_sakit', 'klinik'])->orderBy('urutan')->orderBy('nama')->get();
        $jarak = Jarak::query()->get()->keyBy(fn (Jarak $j) => $j->zona_id.'-'.$j->kontak_id);

        return Inertia::render('Darurat/Zona', [
            'judul'    => 'Zona dan Pos FAR',
            'subjudul' => 'Cakupan ambulans per kilometer, PIC zona, dan waktu tempuh ke faskes rujukan',
            'zona' => $zona->map(fn (Zona $z) => [
                'id' => $z->id, 'kode' => $z->kode, 'nama' => $z->nama, 'km_awal' => $z->km_awal, 'km_akhir' => $z->km_akhir,
                'pos_far' => $z->pos_far, 'cakupan' => $z->cakupan, 'ambulans' => $z->ambulans, 'pic' => $z->pic, 'telepon' => $z->telepon,
                'warna' => $z->warna, 'urutan' => $z->urutan,
                'urlUbah' => route('darurat.zona.ubah', $z->id), 'urlHapus' => route('darurat.zona.hapus', $z->id),
            ])->all(),
            'faskes' => $faskes->map(fn (Kontak $k) => [
                'id' => $k->id, 'nama' => $k->nama, 'jenis' => Katalog::JENIS_KONTAK[$k->jenis] ?? $k->jenis, 'telepon' => $k->telepon,
                'rujukan' => $k->rujukan, 'labelRujukan' => $k->rujukan ? (Katalog::RUJUKAN[$k->rujukan] ?? $k->rujukan) : null,
            ])->all(),
            'jarak' => $jarak->map(fn (Jarak $j) => $j->jarak_km)->all(),
            'kecepatan' => Katalog::KECEPATAN,
            'kriteria' => Katalog::KRITERIA_RUJUKAN,
            'opsi' => ['warna' => Katalog::opsi(Katalog::WARNA_ZONA)],
            'tautan' => [
                'simpan' => route('darurat.zona.simpan'), 'jarak' => route('darurat.jarak.simpan'),
                'kontak' => route('darurat.kontak'), 'dasbor' => route('darurat.index'),
            ],
        ]);
    }

    public function zonaSimpan(Request $request)
    {
        $v = $this->validasiZona($request, null);
        $z = Zona::create($v + ['company_id' => $this->perusahaanId()]);
        ActivityLog::write('Tambah zona darurat', $z->kode.' — '.$z->nama, 'darurat');

        return back(303)->with('ok', 'Zona '.$z->kode.' tersimpan.');
    }

    public function zonaUbah(Request $request, int $zona)
    {
        $z = Zona::query()->findOrFail($zona);
        $z->update($this->validasiZona($request, $z));

        return back(303)->with('ok', 'Zona '.$z->kode.' diperbarui.');
    }

    public function zonaHapus(int $zona)
    {
        $z = Zona::query()->findOrFail($zona);
        ActivityLog::write('Hapus zona darurat', $z->kode, 'darurat');
        $z->delete();

        return back(303)->with('ok', 'Zona dan data jaraknya dihapus.');
    }

    private function validasiZona(Request $request, ?Zona $diri): array
    {
        $v = $request->validate([
            'kode'     => ['required', 'string', 'max:20'],
            'nama'     => ['required', 'string', 'max:120'],
            'km_awal'  => ['required', 'numeric', 'min:0', 'max:9999'],
            'km_akhir' => ['required', 'numeric', 'min:0', 'max:9999', 'gte:km_awal'],
            'pos_far'  => ['nullable', 'string', 'max:160'],
            'cakupan'  => ['nullable', 'string', 'max:300'],
            'ambulans' => ['nullable', 'string', 'max:300'],
            'pic'      => ['nullable', 'string', 'max:300'],
            'telepon'  => ['nullable', 'string', 'max:60'],
            'warna'    => ['required', Rule::in(array_keys(Katalog::WARNA_ZONA))],
            'urutan'   => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
        $v['kode'] = strtoupper(trim($v['kode']));
        $v['urutan'] ??= 0;

        $kembar = Zona::query()->where('kode', $v['kode'])->when($diri, fn ($q) => $q->whereKeyNot($diri->id))->exists();
        if ($kembar) throw ValidationException::withMessages(['kode' => 'Kode zona sudah dipakai.']);

        /* Rentang kilometer tidak boleh bertumpuk: satu titik kejadian
           harus menunjuk tepat satu Pos FAR, bukan dua yang saling
           mengira yang lain berangkat. */
        $tumpuk = Zona::query()->when($diri, fn ($q) => $q->whereKeyNot($diri->id))->get()
            ->first(fn (Zona $z) => $v['km_awal'] <= $z->km_akhir && $v['km_akhir'] >= $z->km_awal);
        if ($tumpuk) {
            throw ValidationException::withMessages(['km_awal' => 'Rentang kilometer bertumpuk dengan zona '.$tumpuk->kode.' (KM '.$tumpuk->km_awal.' sampai '.$tumpuk->km_akhir.').']);
        }

        return $v;
    }

    /** Menyimpan satu sel matriks jarak. Jarak kosong menghapus selnya. */
    public function jarakSimpan(Request $request)
    {
        $v = $request->validate([
            'zona_id'   => ['required', 'integer'],
            'kontak_id' => ['required', 'integer'],
            'jarak_km'  => ['nullable', 'numeric', 'min:0', 'max:9999'],
        ]);
        $z = Zona::query()->findOrFail($v['zona_id']);
        $k = Kontak::query()->whereIn('jenis', ['rumah_sakit', 'klinik'])->findOrFail($v['kontak_id']);

        if ($v['jarak_km'] === null || $v['jarak_km'] === '') {
            Jarak::query()->where('zona_id', $z->id)->where('kontak_id', $k->id)->delete();
        } else {
            Jarak::query()->updateOrCreate(
                ['company_id' => $z->company_id, 'zona_id' => $z->id, 'kontak_id' => $k->id],
                ['jarak_km' => $v['jarak_km']],
            );
        }

        return back(303)->with('ok', 'Jarak '.$z->kode.' ke '.$k->nama.' tersimpan.');
    }

    /* ═══════════ kompetensi, pelatihan, kesiapan fisik ═══════════ */

    public function kompetensi(Request $request)
    {
        $kini = now();
        $anggota = Anggota::query()->with(['tim:id,nama,peran,kompetensi_wajib', 'kompetensi', 'mitra:id,nama,singkatan'])
            ->orderBy('tim_id')->orderByDesc('pimpinan_regu')->orderBy('nama')->get();

        /* Kolom matriks: kompetensi yang diwajibkan salah satu regu, atau
           yang sudah dimiliki seseorang. Kolom yang tidak dipakai siapa
           pun hanya memperlebar tabel. */
        $kolom = collect();
        foreach ($anggota as $a) {
            $kolom = $kolom->merge($a->tim?->kompetensi_wajib ?? [])->merge($a->kompetensi->pluck('kompetensi'));
        }
        $kolom = collect(array_keys(Katalog::KOMPETENSI))->filter(fn ($k) => $kolom->contains($k))->values();

        $baris = $anggota->map(function (Anggota $a) use ($kini, $kolom) {
            $wajib = array_values($a->tim?->kompetensi_wajib ?? []);
            $kes = Kesiapan::anggota($a, $wajib, $kini);
            $sel = [];
            foreach ($kolom as $k) {
                $milik = $a->kompetensi->where('kompetensi', $k);
                $sah = $milik->first(fn (Kompetensi $x) => $x->berlaku($kini));
                $status = $sah ? (($sah->berlaku_sampai && $sah->berlaku_sampai->lte($kini->copy()->addDays(Kesiapan::AMBANG_SEGERA))) ? 'segera' : 'berlaku')
                    : ($milik->isNotEmpty() ? 'lewat' : 'kosong');
                $sel[$k] = ['status' => $status, 'wajib' => in_array($k, $wajib, true), 'sampai' => ($sah ?? $milik->first())?->berlaku_sampai?->translatedFormat('d M Y')];
            }

            return [
                'id' => $a->id, 'nama' => $a->nama, 'jabatan' => $a->jabatan, 'regu' => $a->tim?->nama,
                'peran' => $a->tim ? (Katalog::PERAN_TIM[$a->tim->peran] ?? $a->tim->peran) : null,
                'mitra' => $a->mitra?->singkatan ?: $a->mitra?->nama, 'golongan_darah' => $a->golongan_darah,
                'status' => $kes['status'], 'kurang' => $kes['kurang'], 'segera' => $kes['segera'], 'sel' => $sel,
                'fisik' => [
                    'mcu_tanggal' => $a->mcu_tanggal?->toDateString(), 'mcu_hasil' => $a->mcu_hasil,
                    'mcu_berlaku_sampai' => $a->mcu_berlaku_sampai?->toDateString(),
                    'fit_test_tanggal' => $a->fit_test_tanggal?->toDateString(), 'fit_test_hasil' => $a->fit_test_hasil,
                    'fit_test_berlaku_sampai' => $a->fit_test_berlaku_sampai?->toDateString(), 'golongan_darah' => $a->golongan_darah,
                ],
                'labelMcu' => $a->mcu_hasil ? Katalog::HASIL_MCU[$a->mcu_hasil] ?? $a->mcu_hasil : null,
                'mcuSampai' => $a->mcu_berlaku_sampai?->translatedFormat('d M Y'),
                'sertifikat' => $a->kompetensi->sortBy('kompetensi')->map(fn (Kompetensi $k) => [
                    'id' => $k->id, 'kompetensi' => $k->kompetensi,
                    'label' => $k->kompetensi === 'lainnya' ? ($k->nama_lain ?: 'Lainnya') : (Katalog::KOMPETENSI[$k->kompetensi] ?? $k->kompetensi),
                    'nama_lain' => $k->nama_lain, 'nomor' => $k->nomor, 'lembaga' => $k->lembaga,
                    'terbit' => $k->terbit?->toDateString(), 'berlaku_sampai' => $k->berlaku_sampai?->toDateString(),
                    'sampaiLabel' => $k->berlaku_sampai?->translatedFormat('d M Y'), 'berlaku' => $k->berlaku($kini),
                    'dariPelatihan' => $k->pelatihan_id !== null,
                    'urlUbah' => route('darurat.kompetensi.ubah', $k->id), 'urlHapus' => route('darurat.kompetensi.hapus', $k->id),
                ])->values()->all(),
                'urlKompetensi' => route('darurat.kompetensi.simpan', $a->id), 'urlFisik' => route('darurat.fisik', $a->id),
            ];
        })->values();

        $pelatihan = Pelatihan::query()->with(['peserta.anggota:id,nama'])->orderByDesc('tanggal')->orderByDesc('id')->limit(50)->get();

        return Inertia::render('Darurat/Kompetensi', [
            'judul'    => 'Kompetensi ERT',
            'subjudul' => 'Matriks kompetensi per anggota, pelatihan, dan kesiapan fisik',
            'ringkas' => [
                'total'  => $baris->count(),
                'siap'   => $baris->where('status', 'siap')->count(),
                'segera' => $baris->where('status', 'segera')->count(),
                'belum'  => $baris->where('status', 'belum')->count(),
                'lewat'  => $baris->sum(fn ($b) => collect($b['sel'])->where('status', 'lewat')->count()),
            ],
            'kolom' => $kolom->map(fn ($k) => ['kunci' => $k, 'label' => Katalog::KOMPETENSI[$k]])->all(),
            'anggota' => $baris->all(),
            'pelatihan' => $pelatihan->map(fn (Pelatihan $p) => [
                'id' => $p->id, 'kode' => $p->kode, 'judul' => $p->judul, 'tanggal' => $p->tanggal->translatedFormat('d M Y'),
                'kompetensi' => $p->kompetensi ? (Katalog::KOMPETENSI[$p->kompetensi] ?? $p->kompetensi) : null,
                'jam' => $p->jam, 'penyelenggara' => $p->penyelenggara, 'lokasi' => $p->lokasi, 'masa_berlaku_bulan' => $p->masa_berlaku_bulan,
                'peserta' => $p->peserta->map(fn (Peserta $x) => [
                    'id' => $x->id, 'nama' => $x->anggota?->nama, 'hadir' => $x->hadir, 'lulus' => $x->lulus, 'nilai' => $x->nilai,
                ])->values()->all(),
                'urlHasil' => route('darurat.pelatihan.hasil', $p->id), 'urlHapus' => route('darurat.pelatihan.hapus', $p->id),
            ])->all(),
            'opsi' => [
                'kompetensi' => Katalog::opsi(Katalog::KOMPETENSI),
                'mcu' => Katalog::opsi(Katalog::HASIL_MCU),
                'fitTest' => Katalog::opsi(Katalog::HASIL_FIT_TEST),
                'anggota' => $anggota->map(fn (Anggota $a) => ['nilai' => (string) $a->id, 'label' => $a->nama.($a->tim ? ' · '.$a->tim->nama : '')])->all(),
            ],
            'tautan' => ['pelatihan' => route('darurat.pelatihan.simpan'), 'tim' => route('darurat.tim'), 'dasbor' => route('darurat.index')],
        ]);
    }

    public function kompetensiSimpan(Request $request, int $anggota)
    {
        $a = Anggota::query()->findOrFail($anggota);
        $k = Kompetensi::create($this->validasiKompetensi($request) + ['company_id' => $a->company_id, 'anggota_id' => $a->id]);

        return back(303)->with('ok', 'Kompetensi '.$a->nama.' tersimpan.');
    }

    public function kompetensiUbah(Request $request, int $kompetensi)
    {
        $k = Kompetensi::query()->findOrFail($kompetensi);
        $k->update($this->validasiKompetensi($request));

        return back(303)->with('ok', 'Kompetensi diperbarui.');
    }

    public function kompetensiHapus(int $kompetensi)
    {
        $k = Kompetensi::query()->findOrFail($kompetensi);
        Peserta::query()->where('kompetensi_id', $k->id)->update(['kompetensi_id' => null]);
        $k->delete();

        return back(303)->with('ok', 'Kompetensi dihapus.');
    }

    private function validasiKompetensi(Request $request): array
    {
        $v = $request->validate([
            'kompetensi'     => ['required', Rule::in(array_keys(Katalog::KOMPETENSI))],
            'nama_lain'      => ['nullable', 'required_if:kompetensi,lainnya', 'string', 'max:160'],
            'nomor'          => ['nullable', 'string', 'max:80'],
            'lembaga'        => ['nullable', 'string', 'max:160'],
            'terbit'         => ['nullable', 'date'],
            'berlaku_sampai' => ['nullable', 'date', 'after_or_equal:terbit'],
        ]);
        if ($v['kompetensi'] !== 'lainnya') $v['nama_lain'] = null;

        return $v;
    }

    public function fisikSimpan(Request $request, int $anggota)
    {
        $a = Anggota::query()->findOrFail($anggota);
        $v = $request->validate([
            'golongan_darah'          => ['nullable', Rule::in(['A', 'B', 'AB', 'O', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'mcu_tanggal'             => ['nullable', 'date'],
            'mcu_hasil'               => ['nullable', Rule::in(array_keys(Katalog::HASIL_MCU))],
            'mcu_berlaku_sampai'      => ['nullable', 'date'],
            'fit_test_tanggal'        => ['nullable', 'date'],
            'fit_test_hasil'          => ['nullable', Rule::in(array_keys(Katalog::HASIL_FIT_TEST))],
            'fit_test_berlaku_sampai' => ['nullable', 'date'],
        ]);
        $a->update($v);

        return back(303)->with('ok', 'Kesiapan fisik '.$a->nama.' diperbarui.');
    }

    public function pelatihanSimpan(Request $request)
    {
        $v = $request->validate([
            'judul'              => ['required', 'string', 'max:200'],
            'kompetensi'         => ['nullable', Rule::in(array_keys(Katalog::KOMPETENSI))],
            'tanggal'            => ['required', 'date'],
            'jam'                => ['nullable', 'numeric', 'min:0', 'max:999'],
            'penyelenggara'      => ['nullable', 'string', 'max:160'],
            'lokasi'             => ['nullable', 'string', 'max:160'],
            'masa_berlaku_bulan' => ['nullable', 'integer', 'min:1', 'max:240'],
            'catatan'            => ['nullable', 'string', 'max:2000'],
            'peserta'            => ['nullable', 'array', 'max:500'],
            'peserta.*'          => ['integer'],
        ]);
        $cid = $this->perusahaanId();
        $peserta = Anggota::query()->whereIn('id', $v['peserta'] ?? [])->pluck('id');
        unset($v['peserta']);

        $p = DB::transaction(function () use ($v, $cid, $peserta, $request) {
            $tahun = Carbon::parse($v['tanggal'])->year;
            $p = Pelatihan::create($v + [
                'company_id' => $cid, 'user_id' => $request->user()->id,
                'kode' => $this->kodeBerikut(Pelatihan::class, "PLT/{$tahun}/", $cid),
            ]);
            foreach ($peserta as $id) {
                Peserta::create(['company_id' => $cid, 'pelatihan_id' => $p->id, 'anggota_id' => $id, 'hadir' => true]);
            }

            return $p;
        });
        ActivityLog::write('Tambah pelatihan ERT', $p->kode.' — '.$p->judul, 'darurat');

        return back(303)->with('ok', 'Pelatihan '.$p->kode.' tersimpan dengan '.$peserta->count().' peserta.');
    }

    public function pelatihanHapus(int $pelatihan)
    {
        $p = Pelatihan::query()->findOrFail($pelatihan);

        /* Kompetensi yang lahir dari pelatihan ini tetap tinggal: sertifikat
           yang sudah terbit tidak gugur hanya karena catatan pelatihannya
           dihapus. Tautannya saja yang dilepas (nullOnDelete). */
        ActivityLog::write('Hapus pelatihan ERT', $p->kode, 'darurat');
        $p->delete();

        return back(303)->with('ok', 'Pelatihan dihapus. Sertifikat yang sudah terbit tetap tercatat.');
    }

    /**
     * Hasil pelatihan per peserta. Peserta yang hadir dan lulus pada
     * pelatihan yang memberi kompetensi mendapat catatan kompetensi,
     * berlaku sampai tanggal pelatihan ditambah masa berlakunya. Bila
     * kelulusannya dibatalkan, kompetensi yang lahir dari sini ikut
     * dicabut.
     */
    public function pelatihanHasil(Request $request, int $pelatihan)
    {
        $p = Pelatihan::query()->findOrFail($pelatihan);
        $v = $request->validate([
            'peserta'          => ['required', 'array'],
            'peserta.*.id'     => ['required', 'integer'],
            'peserta.*.hadir'  => ['required', 'boolean'],
            'peserta.*.lulus'  => ['nullable', 'boolean'],
            'peserta.*.nilai'  => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        DB::transaction(function () use ($p, $v) {
            $baris = Peserta::query()->where('pelatihan_id', $p->id)->get()->keyBy('id');
            foreach ($v['peserta'] as $isi) {
                $x = $baris->get($isi['id']);
                if (!$x) continue;

                $hadir = (bool) $isi['hadir'];
                $lulus = $hadir ? ($isi['lulus'] ?? null) : false;
                $x->fill(['hadir' => $hadir, 'lulus' => $lulus === null ? null : (bool) $lulus, 'nilai' => $isi['nilai'] ?? null]);

                if ($p->kompetensi && $x->lulus === true && !$x->kompetensi_id) {
                    $k = Kompetensi::create([
                        'company_id' => $p->company_id, 'anggota_id' => $x->anggota_id, 'pelatihan_id' => $p->id,
                        'kompetensi' => $p->kompetensi, 'nama_lain' => $p->kompetensi === 'lainnya' ? $p->judul : null,
                        'nomor' => $p->kode, 'lembaga' => $p->penyelenggara, 'terbit' => $p->tanggal->toDateString(),
                        'berlaku_sampai' => $p->masa_berlaku_bulan ? $p->tanggal->copy()->addMonths($p->masa_berlaku_bulan)->toDateString() : null,
                    ]);
                    $x->kompetensi_id = $k->id;
                } elseif ($x->lulus !== true && $x->kompetensi_id) {
                    Kompetensi::query()->whereKey($x->kompetensi_id)->where('pelatihan_id', $p->id)->delete();
                    $x->kompetensi_id = null;
                }
                $x->save();
            }
        });

        return back(303)->with('ok', 'Hasil pelatihan '.$p->kode.' tersimpan.');
    }

    /* ═══════════ bantu ═══════════ */

    private function opsiPekerja(): array
    {
        return Pekerja::query()->where('status', 'aktif')->orderBy('nama')->limit(1000)->get(['id', 'nama', 'telepon'])
            ->map(fn ($p) => ['nilai' => (string) $p->id, 'label' => $p->nama, 'telepon' => $p->telepon])->all();
    }

    private function opsiZona(): array
    {
        return Zona::query()->orderBy('km_awal')->get(['id', 'kode', 'nama'])
            ->map(fn ($z) => ['nilai' => (string) $z->id, 'label' => $z->kode.' · '.$z->nama])->all();
    }

    private function bulan(Request $request): Carbon
    {
        $b = (string) $request->query('bulan', '');

        return preg_match('/^\d{4}-\d{2}$/', $b) ? Carbon::createFromFormat('Y-m-d', $b.'-01')->startOfDay() : now()->startOfMonth();
    }

    private function perusahaanId(): ?int
    {
        $u = auth()->user();

        return $u?->isAdmin() ? (Perusahaan::terpilih($u) ?? $u->company_id) : $u?->company_id;
    }

    private function kodeBerikut(string $kelas, string $awalan, ?int $companyId): string
    {
        $tertinggi = 0;
        $kode = $kelas::withoutGlobalScopes()->where('company_id', $companyId)->where('kode', 'like', $awalan.'%')->pluck('kode');
        foreach ($kode as $k) {
            if (preg_match('/(\d+)$/', (string) $k, $m)) $tertinggi = max($tertinggi, (int) $m[1]);
        }

        return $awalan.sprintf('%03d', $tertinggi + 1);
    }
}
