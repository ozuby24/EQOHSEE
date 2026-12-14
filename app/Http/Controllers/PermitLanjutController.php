<?php

namespace App\Http\Controllers;

use App\Models\{ActivityLog, IzinAmbang, IzinAudit, IzinJeda, IzinKerja, IzinPenerbit, IzinPerpanjangan, IzinSerahTerima, TindakLanjut};
use App\Support\{Alur, Izin, Waktu};
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Izin Kerja tahap B (Update 68): penangguhan (stop work) dan
 * kelanjutannya, perpanjangan masa berlaku, serah terima antar-shift,
 * dan audit lapangan izin.
 *
 * Siapa pun boleh menghentikan pekerjaan; melanjutkannya menuntut hak
 * penerbit. Izin yang menuntut uji gas hanya dapat dilanjutkan dengan
 * uji gas yang diambil SETELAH penghentian.
 */
class PermitLanjutController extends Controller
{
    /* ═══════════ penangguhan ═══════════ */

    public function hentikan(Request $request, IzinKerja $izin)
    {
        $data = $request->validate([
            'alasan'     => ['required', Rule::in(array_keys(Izin::ALASAN_JEDA))],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $izin->load(['jeda', 'pekerja']);

        if (!$izin->sudahDisetujui() || $izin->sudahDitutup()) {
            return back()->withErrors(['jeda' => 'Hanya izin yang sudah diterbitkan dan belum ditutup yang dapat dihentikan.']);
        }
        if ($izin->ditangguhkan()) {
            return back()->withErrors(['jeda' => 'Izin ini sedang dihentikan.']);
        }

        $keluar = $this->hentikanIzin($izin, $data['alasan'], $data['keterangan'] ?? null);

        return back()->with('ok', 'Pekerjaan dihentikan.'.($keluar ? " {$keluar} orang tercatat keluar dari area." : ''));
    }

    /** @return int jumlah orang yang dicatat keluar */
    private function hentikanIzin(IzinKerja $izin, string $alasan, ?string $keterangan): int
    {
        $kini = now();
        $diDalam = $izin->pekerjaDiDalam();

        foreach ($diDalam as $p) {
            $p->forceFill(['keluar_pada' => $kini])->save();
        }

        IzinJeda::create([
            'company_id' => $izin->company_id, 'izin_kerja_id' => $izin->id,
            'alasan' => $alasan, 'keterangan' => $keterangan, 'mulai' => $kini,
            'dihentikan_oleh' => auth()->id(), 'orang_dikeluarkan' => $diDalam->count(),
        ]);

        ActivityLog::write('Hentikan izin kerja', $izin->nomor.' — '.(Izin::ALASAN_JEDA[$alasan] ?? $alasan), 'izin');

        return $diDalam->count();
    }

    public function lanjutkan(Request $request, IzinJeda $jeda)
    {
        $catatan = $request->validate(['catatan_lanjut' => ['required', 'string', 'min:5', 'max:1000']])['catatan_lanjut'];

        if (!$jeda->berjalan()) {
            return back()->withErrors(['jeda' => 'Penghentian ini sudah dilanjutkan.']);
        }

        $izin = $jeda->izin()->with('gas')->firstOrFail();

        if ($tolak = $this->wewenang($izin)) return back()->withErrors(['jeda' => $tolak]);

        if ($izin->perluUjiGas()) {
            $uji = $izin->ujiTerakhir();
            if (!$uji || $uji->waktu_uji->lt($jeda->mulai)) {
                return back()->withErrors(['jeda' => 'Ukur ulang gas sesudah penghentian sebelum pekerjaan dilanjutkan.']);
            }
            $h = $uji->periksa(IzinAmbang::berlaku(IzinAmbang::all()));
            if (!$h['lulus'] || !$h['lengkap']) {
                return back()->withErrors(['jeda' => 'Uji gas sesudah penghentian belum lengkap atau masih di luar ambang.']);
            }
        }

        $jeda->forceFill(['selesai' => now(), 'dilanjutkan_oleh' => auth()->id(), 'catatan_lanjut' => $catatan])->save();
        ActivityLog::write('Lanjutkan izin kerja', $izin->nomor, 'izin');

        return back()->with('ok', 'Izin dilanjutkan. Orang perlu dicatat masuk kembali.');
    }

    /* ═══════════ perpanjangan ═══════════ */

    public function ajukanPerpanjangan(Request $request, IzinKerja $izin)
    {
        $data = $request->validate([
            'selesai_baru' => ['required', 'date'],
            'alasan'       => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $izin->load('perpanjangan');

        if (!$izin->sudahDisetujui() || $izin->sudahDitutup()) {
            return back()->withErrors(['perpanjangan' => 'Hanya izin yang sudah diterbitkan dan belum ditutup yang dapat diperpanjang.']);
        }
        if ($izin->perpanjangan->where('status', IzinPerpanjangan::DIAJUKAN)->isNotEmpty()) {
            return back()->withErrors(['perpanjangan' => 'Masih ada permohonan perpanjangan yang menunggu.']);
        }
        if ($izin->perpanjanganDisetujui()->count() >= Izin::PERPANJANGAN_MAKS_KALI) {
            return back()->withErrors(['perpanjangan' => 'Izin ini sudah diperpanjang '.Izin::PERPANJANGAN_MAKS_KALI.' kali. Ajukan izin baru.']);
        }

        // Jam setempat, seperti jam selesai izinnya (JamSetempat).
        $baru = Waktu::isian($data['selesai_baru']);
        if ($baru->lte($izin->selesai)) {
            return back()->withErrors(['selesai_baru' => 'Jam selesai baru harus setelah jam selesai sekarang.']);
        }
        if ($izin->selesaiSemula()->diffInMinutes($baru) > Izin::PERPANJANGAN_MAKS_JAM * 60) {
            return back()->withErrors(['selesai_baru' => 'Perpanjangan melebihi '.Izin::PERPANJANGAN_MAKS_JAM.' jam dari jam selesai semula. Ajukan izin baru.']);
        }

        IzinPerpanjangan::create([
            'company_id' => $izin->company_id, 'izin_kerja_id' => $izin->id,
            'selesai_lama' => $izin->selesai, 'selesai_baru' => $baru,
            'alasan' => $data['alasan'], 'status' => IzinPerpanjangan::DIAJUKAN, 'diajukan_oleh' => auth()->id(),
        ]);
        ActivityLog::write('Ajukan perpanjangan izin', $izin->nomor, 'izin');

        return back()->with('ok', 'Perpanjangan diajukan. Menunggu penerbit.');
    }

    public function tinjauPerpanjangan(Request $request, IzinPerpanjangan $perpanjangan)
    {
        $data = $request->validate([
            'keputusan' => ['required', Rule::in(['setuju', 'tolak'])],
            'catatan'   => ['nullable', 'string', 'max:1000'],
        ]);

        if ($perpanjangan->status !== IzinPerpanjangan::DIAJUKAN) {
            return back()->withErrors(['perpanjangan' => 'Permohonan ini sudah ditinjau.']);
        }
        if ($perpanjangan->diajukan_oleh === auth()->id()) {
            return back()->withErrors(['perpanjangan' => 'Permohonan perpanjangan tidak dapat ditinjau oleh pengajunya sendiri.']);
        }

        $izin = $perpanjangan->izin()->with(['gas', 'jeda'])->firstOrFail();
        if ($tolak = $this->wewenang($izin)) return back()->withErrors(['perpanjangan' => $tolak]);

        if ($data['keputusan'] === 'setuju') {
            if ($izin->sudahDitutup()) {
                return back()->withErrors(['perpanjangan' => 'Izin sudah ditutup.']);
            }
            if ($izin->ditangguhkan()) {
                return back()->withErrors(['perpanjangan' => 'Izin sedang dihentikan. Lanjutkan dulu sebelum diperpanjang.']);
            }
            if ($izin->perluUjiGas() && !$izin->ujiMasihSegar()) {
                return back()->withErrors(['perpanjangan' => 'Uji gas terakhir sudah basi. Ukur ulang sebelum perpanjangan disetujui.']);
            }

            $izin->forceFill(['selesai' => $perpanjangan->selesai_baru])->save();
        }

        $perpanjangan->forceFill([
            'status' => $data['keputusan'] === 'setuju' ? IzinPerpanjangan::DISETUJUI : IzinPerpanjangan::DITOLAK,
            'ditinjau_oleh' => auth()->id(), 'ditinjau_pada' => now(), 'catatan_tinjau' => $data['catatan'] ?? null,
        ])->save();

        ActivityLog::write($data['keputusan'] === 'setuju' ? 'Setujui perpanjangan izin' : 'Tolak perpanjangan izin', $izin->nomor, 'izin');

        return back()->with('ok', $data['keputusan'] === 'setuju'
            ? 'Perpanjangan disetujui. Izin berlaku sampai '.$perpanjangan->selesai_baru->format('d M H:i').'.'
            : 'Perpanjangan ditolak.');
    }

    /* ═══════════ serah terima shift ═══════════ */

    public function serahTerima(Request $request, IzinKerja $izin)
    {
        $data = $request->validate([
            'dari_pengawas'     => ['required', 'string', 'max:150'],
            'ke_pengawas'       => ['required', 'string', 'max:150'],
            'keadaan_pekerjaan' => ['required', 'string', 'min:5', 'max:2000'],
            'bahaya_tersisa'    => ['nullable', 'string', 'max:2000'],
            'isolasi_diperiksa' => ['nullable', 'boolean'],
        ]);

        $izin->load('isolasi');

        if (!$izin->sudahDisetujui() || $izin->sudahDitutup()) {
            return back()->withErrors(['serah' => 'Serah terima hanya untuk izin yang sudah diterbitkan dan belum ditutup.']);
        }
        if (Izin::orangSama($data['dari_pengawas'], $data['ke_pengawas'])) {
            return back()->withErrors(['serah' => 'Pengawas yang menyerahkan dan yang menerima harus orang berbeda.']);
        }
        $data['isolasi_diperiksa'] = (bool) ($data['isolasi_diperiksa'] ?? false);
        if ($izin->isolasiTerpasang()->isNotEmpty() && !$data['isolasi_diperiksa']) {
            return back()->withErrors(['serah' => 'Masih ada gembok terpasang. Pengawas penerima harus memeriksa titik isolasi bersama sebelum menerima izin.']);
        }

        IzinSerahTerima::create($data + [
            'company_id' => $izin->company_id, 'izin_kerja_id' => $izin->id,
            'waktu' => now(), 'dicatat_oleh' => auth()->id(),
        ]);
        $izin->forceFill(['pengawas_lapangan' => $data['ke_pengawas']])->save();

        ActivityLog::write('Serah terima izin', $izin->nomor.' — '.$data['ke_pengawas'], 'izin');

        return back()->with('ok', 'Serah terima tercatat. Pengawas izin sekarang '.$data['ke_pengawas'].'.');
    }

    /* ═══════════ audit lapangan ═══════════ */

    public function simpanAudit(Request $request, IzinKerja $izin)
    {
        $aturan = [
            'auditor'  => ['required', 'string', 'max:150'],
            'temuan'   => ['nullable', 'string', 'max:3000'],
            'hentikan' => ['nullable', 'boolean'],
            'jawaban'  => ['required', 'array'],
        ];
        foreach (array_keys(Izin::BUTIR_AUDIT) as $k) {
            $aturan["jawaban.$k"] = ['required', Rule::in(['ya', 'tidak', 'na'])];
        }
        $data = $request->validate($aturan);

        $izin->load(['jeda', 'pekerja']);

        if (!$izin->sudahDisetujui()) {
            return back()->withErrors(['audit' => 'Audit lapangan dilakukan pada izin yang sudah diterbitkan.']);
        }

        $jawaban = array_intersect_key($data['jawaban'], Izin::BUTIR_AUDIT);
        $skor = Izin::skorAudit($jawaban);
        $hentikan = (bool) ($data['hentikan'] ?? false);

        $audit = IzinAudit::create([
            'company_id' => $izin->company_id, 'izin_kerja_id' => $izin->id, 'waktu' => now(),
            'auditor' => $data['auditor'], 'jawaban' => $jawaban, 'skor' => $skor,
            'temuan' => $data['temuan'] ?? null, 'hentikan' => $hentikan, 'dicatat_oleh' => auth()->id(),
        ]);

        if ($hentikan && !$izin->sudahDitutup() && !$izin->ditangguhkan()) {
            $this->hentikanIzin($izin, 'temuan-inspeksi', 'Audit lapangan: '.($data['temuan'] ?? 'pekerjaan dihentikan auditor'));
        }

        if ($hentikan || $skor < Izin::AMBANG_AUDIT) {
            TindakLanjut::create([
                'company_id' => $izin->company_id, 'user_id' => auth()->id(), 'modul' => 'izin',
                'kode_pemicu' => 'audit-izin-'.$audit->id,
                'judul' => "Audit {$izin->nomor}: skor {$skor}".($hentikan ? ', pekerjaan dihentikan' : ''),
                'prioritas' => $hentikan ? 'tinggi' : 'sedang',
                'penanggung_jawab' => $izin->pengawas_lapangan,
                'target_selesai' => now()->addDays(3)->toDateString(),
                'uraian' => trim(implode('; ', (new IzinAudit(['jawaban' => $jawaban]))->toView()['tidak']).'. '.($data['temuan'] ?? '')),
            ]);
        }

        ActivityLog::write('Audit lapangan izin', $izin->nomor.' — skor '.$skor, 'izin');

        return back()->with('ok', "Audit tersimpan dengan skor {$skor}."
            .($hentikan ? ' Pekerjaan dihentikan.' : '')
            .($hentikan || $skor < Izin::AMBANG_AUDIT ? ' Tindak lanjut dibuat.' : ''));
    }

    public function audit(Request $request)
    {
        $dari = now()->subDays(90)->startOfDay();
        $audit = IzinAudit::query()->with('izin:id,nomor,lokasi,jenis')->where('waktu', '>=', $dari)
            ->orderByDesc('waktu')->limit(300)->get();

        $tidak = [];
        foreach ($audit as $a) {
            foreach (($a->jawaban ?: []) as $k => $j) {
                if ($j === 'tidak') $tidak[$k] = ($tidak[$k] ?? 0) + 1;
            }
        }
        arsort($tidak);

        $perBulan = $audit->groupBy(fn (IzinAudit $a) => $a->waktu->format('Y-m'))
            ->map(fn ($g, $bulan) => [
                'bulan' => Carbon::parse($bulan.'-01')->translatedFormat('M Y'),
                'jumlah' => $g->count(),
                'rata' => (int) round($g->avg('skor')),
            ])->sortKeys()->values();

        return Inertia::render('Izin/Audit', [
            'audit' => $audit->map(fn (IzinAudit $a) => $a->toView() + [
                'url' => route('izin.detail', $a->izin_kerja_id),
            ])->values(),
            'ringkas' => [
                'jumlah' => $audit->count(),
                'rata' => $audit->isEmpty() ? null : (int) round($audit->avg('skor')),
                'lulus' => $audit->filter(fn (IzinAudit $a) => $a->lulus())->count(),
                'hentikan' => $audit->where('hentikan', true)->count(),
                'ambang' => Izin::AMBANG_AUDIT,
            ],
            'seringTidak' => collect($tidak)->take(6)->map(fn ($n, $k) => [
                'butir' => Izin::BUTIR_AUDIT[$k] ?? $k, 'jumlah' => $n,
            ])->values(),
            'perBulan' => $perBulan,
            'tautan' => ['daftar' => route('izin.daftar')],
        ]);
    }

    /* ═══════════ perkakas ═══════════ */

    /** Alasan penolakan bila pengguna ini tidak berhak bertindak sebagai penerbit, atau null. */
    private function wewenang(IzinKerja $izin): ?string
    {
        if (!Alur::peninjau(auth()->user())) {
            return 'Hanya penerbit izin (KTT atau admin) yang dapat melakukan ini.';
        }

        $w = IzinPenerbit::wewenang(auth()->user(), $izin->jenis);

        return $w['boleh'] ? null : $w['alasan'];
    }
}
