<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Miners\Subkontraktor;
use App\Models\Pjp;
use App\Models\PjpKontrak;
use App\Models\PjpKontrakSyarat;
use App\Rules\DalamPerusahaan;
use App\Support\Alur;
use App\Support\Csms;
use App\Support\CsmsPantau;
use App\Support\PeringatanCsms;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * CSMS kontraktor tahap A (Update 79): register kontrak kerja PJP, penilaian
 * risiko pekerjaan, syarat pra-kerja, dan izin mulai kerja.
 *
 * Alurnya: kontrak didaftarkan (rencana) → syarat diperiksa satu per satu
 * (mobilisasi) → KTT atau admin menerbitkan izin mulai kerja bila PJP layak
 * untuk tingkat risikonya dan seluruh syarat wajib terpenuhi (berjalan) →
 * siapa pun boleh menghentikan pekerjaan yang tidak aman (dihentikan), dan
 * hanya KTT atau admin yang melanjutkannya → selesai.
 */
class PjpKontrakController extends Controller
{
    public function index(Request $request)
    {
        $saring = $request->query('status');
        $saring = is_string($saring) && isset(Csms::STATUS[$saring]) ? $saring : null;

        $semua = PjpKontrak::query()
            ->with(['pjp', 'syarats', 'subkontraktor:id,nama'])
            ->orderByDesc('mulai')->orderByDesc('id')
            ->get();

        $nilai = [];
        $tenaga = [];
        $baris = $semua->map(function (PjpKontrak $k) use (&$nilai, &$tenaga) {
            $nilai[$k->pjp_id] ??= Csms::nilaiPjp($k->pjp);
            $t = $k->mnr_subkontraktor_id ? ($tenaga[$k->mnr_subkontraktor_id] ??= Csms::tenagaKerja($k->mnr_subkontraktor_id)) : null;
            $syarat = Csms::syarat($k, $t);
            $gerbang = Csms::gerbang($k, $syarat, $nilai[$k->pjp_id]['skor'], $nilai[$k->pjp_id]['legalitas']);
            $wajib = array_filter($syarat, fn ($s) => $s['wajib']);

            return self::ringkasKontrak($k) + [
                'skorPjp'     => (float) $nilai[$k->pjp_id]['skor']['persentase'],
                'kategoriPjp' => $nilai[$k->pjp_id]['skor']['kategori_risiko'],
                'layak'       => Csms::layak((float) $nilai[$k->pjp_id]['skor']['persentase'], $k->tingkat_risiko),
                'wajib'       => count($wajib),
                'terpenuhi'   => count(array_filter($wajib, fn ($s) => $s['status'] === 'terpenuhi' && !$s['kedaluwarsa'])),
                'bolehMulai'  => $gerbang['boleh'],
                'pekerja'     => $t ? ['jumlah' => $t['jumlah'], 'siap' => $t['siap']] : null,
            ];
        });

        $perStatus = array_fill_keys(array_keys(Csms::STATUS), 0);
        $perTingkat = array_fill_keys(array_keys(Csms::TINGKAT), 0);
        foreach ($baris as $b) {
            $perStatus[$b['status']] = ($perStatus[$b['status']] ?? 0) + 1;
            if (in_array($b['status'], Csms::AKTIF, true)) $perTingkat[$b['tingkat']] = ($perTingkat[$b['tingkat']] ?? 0) + 1;
        }
        $praKerja = $baris->filter(fn ($b) => in_array($b['status'], Csms::PRA_KERJA, true));

        return Inertia::render('Pjp/Kontrak', [
            'judul'    => 'Kontrak & Mobilisasi Kontraktor',
            'subjudul' => 'CSMS: penilaian risiko pekerjaan, kelayakan PJP, syarat pra-kerja, dan izin mulai kerja.',

            'kontrak' => $baris->when($saring, fn ($c) => $c->where('status', $saring))->values()->all(),
            'ringkas' => [
                'jumlah'     => $baris->count(),
                'aktif'      => $baris->whereIn('status', Csms::AKTIF)->count(),
                'perStatus'  => $perStatus,
                'perTingkat' => $perTingkat,
                'siapMulai'  => $praKerja->where('bolehMulai', true)->count(),
                'tertahan'   => $praKerja->where('bolehMulai', false)->count(),
                'belumLayak' => $baris->whereIn('status', Csms::AKTIF)->where('layak', false)->count(),
            ],
            'alerts' => PeringatanCsms::susun(),
            'saring' => ['status' => $saring ?? ''],
            'opsi'   => $this->opsi(),
            'tautan' => self::tautanNav() + [
                'simpan' => route('pjp.kontrak.simpan'),
                'detail' => route('pjp.kontrak.detail', ['kontrak' => '__ID__']),
            ],
        ]);
    }

    public function simpan(Request $request)
    {
        $data = $this->validasi($request);
        $pjp = Pjp::query()->findOrFail($data['pjp_id']);

        if (PjpKontrak::query()->where('nomor', $data['nomor'])->exists()) {
            throw ValidationException::withMessages(['nomor' => 'Nomor kontrak ini sudah terdaftar.']);
        }

        $k = PjpKontrak::create($this->isian($data) + [
            'company_id' => $pjp->company_id ?? $request->user()?->company_id,
            'pjp_id'     => $pjp->id,
            'user_id'    => $request->user()?->id,
            'status'     => 'rencana',
        ]);

        ActivityLog::write('Daftar kontrak PJP', "{$k->nomor} {$k->judul} ({$pjp->nama_perusahaan})", 'pjp');

        return redirect()->route('pjp.kontrak.detail', $k)
            ->with('ok', 'Kontrak terdaftar dengan tingkat risiko '.Csms::TINGKAT[$k->tingkat_risiko].'. Periksa syarat pra-kerjanya.');
    }

    public function detail(Request $request, PjpKontrak $kontrak)
    {
        $kontrak->load(['pjp', 'syarats.pemeriksa:id,name', 'subkontraktor:id,nama', 'pemberiIzin:id,name', 'penghenti:id,name', 'pencatat:id,name']);

        $nilai = Csms::nilaiPjp($kontrak->pjp);
        $tenaga = $kontrak->mnr_subkontraktor_id ? Csms::tenagaKerja($kontrak->mnr_subkontraktor_id) : null;
        $syarat = Csms::syarat($kontrak, $tenaga);
        $gerbang = Csms::gerbang($kontrak, $syarat, $nilai['skor'], $nilai['legalitas']);
        $faktor = $kontrak->faktorTerpilih();
        $persen = (float) $nilai['skor']['persentase'];

        return Inertia::render('Pjp/KontrakDetail', [
            'judul'    => $kontrak->nomor.' · '.$kontrak->judul,
            'subjudul' => ($kontrak->pjp?->nama_perusahaan ?? 'PJP').' · risiko '.Csms::TINGKAT[$kontrak->tingkat_risiko]
                .' · '.(Csms::STATUS[$kontrak->status] ?? $kontrak->status),

            'kontrak' => self::ringkasKontrak($kontrak) + [
                'pjp_id'               => $kontrak->pjp_id,
                'mnr_subkontraktor_id' => $kontrak->mnr_subkontraktor_id,
                'lingkup'              => $kontrak->lingkup,
                'pengawas'             => $kontrak->pengawas,
                'pj_kontraktor'        => $kontrak->pj_kontraktor,
                'jumlah_pekerja'       => $kontrak->jumlah_pekerja,
                'faktor'               => $faktor,
                'tingkatHitung'        => Csms::tingkat($faktor),
                'catatan'              => $kontrak->catatan,
                'pencatat'             => $kontrak->pencatat?->name,
                'izinPada'             => $kontrak->izin_mulai_pada?->format('d-m-Y H:i'),
                'izinOleh'             => $kontrak->pemberiIzin?->name,
                'izinCatatan'          => $kontrak->izin_catatan,
                'dihentikanPada'       => $kontrak->dihentikan_pada?->format('d-m-Y H:i'),
                'dihentikanOleh'       => $kontrak->penghenti?->name,
                'dihentikanAlasan'     => $kontrak->dihentikan_alasan,
                'selesaiPada'          => $kontrak->selesai_pada?->format('d-m-Y H:i'),
            ],
            'pjp' => [
                'id'          => $kontrak->pjp?->id,
                'nama'        => $kontrak->pjp?->nama_perusahaan,
                'status'      => $kontrak->pjp?->status,
                'statusLabel' => Pjp::STATUS[$kontrak->pjp?->status ?? ''] ?? $kontrak->pjp?->status,
                'skor'        => $persen,
                'kategori'    => $nilai['skor']['kategori_risiko'],
                'layak'       => Csms::layak($persen, $kontrak->tingkat_risiko),
                'legalitas'   => $nilai['legalitas'],
            ],
            'syarat'  => $syarat,
            'tenaga'  => $tenaga,
            'gerbang' => $gerbang,
            'bolehSetuju' => Alur::peninjau($request->user()),
            'pantau'  => self::ringkasPantau(CsmsPantau::keadaan($kontrak->load(['inspeksis', 'kinerjas', 'evaluasi'])))
                + ['evaluasi' => $kontrak->evaluasi?->ringkas()],
            'opsi'    => $this->opsi(),
            'tautan'  => self::tautanNav() + self::tautanKontrak($kontrak) + [
                'ubah'      => route('pjp.kontrak.ubah', $kontrak),
                'syarat'    => route('pjp.kontrak.syarat', $kontrak),
                'mulai'     => route('pjp.kontrak.mulai', $kontrak),
                'hentikan'  => route('pjp.kontrak.hentikan', $kontrak),
                'lanjutkan' => route('pjp.kontrak.lanjutkan', $kontrak),
                'selesai'   => route('pjp.kontrak.selesai', $kontrak),
                'hapus'     => route('pjp.kontrak.hapus', $kontrak),
                'pjpDetail' => $kontrak->pjp ? route('pjp.detail', $kontrak->pjp) : route('pjp.daftar'),
                'checklist' => $kontrak->pjp ? route('pjp.checklist', $kontrak->pjp) : route('pjp.persyaratan'),
            ],
        ]);
    }

    public function ubah(Request $request, PjpKontrak $kontrak)
    {
        if ($kontrak->status === 'selesai') {
            throw ValidationException::withMessages(['status' => 'Kontrak yang sudah selesai tidak dapat diubah.']);
        }

        $data = $this->validasi($request);

        if ((int) $data['pjp_id'] !== $kontrak->pjp_id && !$kontrak->praKerja()) {
            throw ValidationException::withMessages(['pjp_id' => 'PJP tidak dapat diganti sesudah izin mulai kerja terbit.']);
        }
        if (PjpKontrak::query()->where('nomor', $data['nomor'])->whereKeyNot($kontrak->id)->exists()) {
            throw ValidationException::withMessages(['nomor' => 'Nomor kontrak ini sudah terdaftar.']);
        }

        $lama = $kontrak->tingkat_risiko;
        $kontrak->update($this->isian($data) + ['pjp_id' => (int) $data['pjp_id']]);

        ActivityLog::write('Ubah kontrak PJP', "{$kontrak->nomor} {$kontrak->judul}", 'pjp');

        $pesan = $lama !== $kontrak->tingkat_risiko
            ? 'Kontrak diperbarui. Tingkat risiko berubah dari '.Csms::TINGKAT[$lama].' menjadi '.Csms::TINGKAT[$kontrak->tingkat_risiko].'; periksa syarat wajibnya.'
            : 'Kontrak diperbarui.';

        return back()->with('ok', $pesan);
    }

    public function syarat(Request $request, PjpKontrak $kontrak)
    {
        $data = $request->validate([
            'kunci'          => ['required', Rule::in(array_keys(Csms::SYARAT))],
            'status'         => ['required', Rule::in(array_keys(Csms::STATUS_SYARAT))],
            'bukti'          => ['nullable', 'string', 'max:200'],
            'berlaku_sampai' => ['nullable', 'date'],
            'catatan'        => ['nullable', 'string', 'max:1000'],
        ]);

        if ($kontrak->status === 'selesai') {
            throw ValidationException::withMessages(['kunci' => 'Kontrak yang sudah selesai tidak dapat diubah.']);
        }

        $def = Csms::SYARAT[$data['kunci']];
        if ($def[3] !== null && $kontrak->mnr_subkontraktor_id) {
            throw ValidationException::withMessages(['kunci' => 'Butir ini diperiksa otomatis dari Miners untuk subkontraktor kontrak ini.']);
        }

        $wajib = in_array($data['kunci'], Csms::syaratWajib($kontrak->tingkat_risiko, $kontrak->faktorTerpilih()), true);
        if ($data['status'] === 'tidak_berlaku' && $wajib) {
            throw ValidationException::withMessages(['status' => 'Butir ini wajib untuk tingkat risiko dan faktor bahaya kontrak ini.']);
        }
        if ($data['status'] === 'tidak_berlaku' && blank($data['catatan'] ?? null)) {
            throw ValidationException::withMessages(['catatan' => 'Tulis alasan butir ini tidak berlaku.']);
        }
        if ($data['status'] === 'terpenuhi' && blank($data['bukti'] ?? null)) {
            throw ValidationException::withMessages(['bukti' => 'Sebutkan buktinya: nomor dokumen, tanggal rapat, atau nama berkas.']);
        }

        $berlaku = Waktu::tanggal($data['berlaku_sampai'] ?? null);
        if ($data['status'] === 'terpenuhi' && $berlaku && (Waktu::sisaHari($berlaku) ?? 0) < 0) {
            throw ValidationException::withMessages(['berlaku_sampai' => 'Masa berlakunya sudah lewat; bukti ini tidak dapat dipakai.']);
        }

        PjpKontrakSyarat::query()->updateOrCreate(
            ['pjp_kontrak_id' => $kontrak->id, 'kunci' => $data['kunci']],
            [
                'company_id'     => $kontrak->company_id,
                'status'         => $data['status'],
                'bukti'          => $data['bukti'] ?? null,
                'berlaku_sampai' => $berlaku,
                'catatan'        => $data['catatan'] ?? null,
                'diperiksa_oleh' => $request->user()?->id,
                'diperiksa_pada' => now(),
            ],
        );

        if ($kontrak->status === 'rencana') $kontrak->update(['status' => 'mobilisasi']);

        return back()->with('ok', Csms::SYARAT[$data['kunci']][0].': '.Csms::STATUS_SYARAT[$data['status']].'.');
    }

    public function mulai(Request $request, PjpKontrak $kontrak)
    {
        abort_unless(Alur::peninjau($request->user()), 403, 'Izin mulai kerja diterbitkan oleh KTT atau admin.');
        $data = $request->validate(['catatan' => ['nullable', 'string', 'max:1000']]);

        if (!$kontrak->praKerja()) {
            throw ValidationException::withMessages(['gerbang' => 'Izin mulai kerja hanya untuk kontrak yang belum berjalan.']);
        }
        $this->pastikanGerbang($kontrak);

        $kontrak->forceFill([
            'status'           => 'berjalan',
            'izin_mulai_pada'  => now(),
            'izin_mulai_oleh'  => $request->user()?->id,
            'izin_catatan'     => $data['catatan'] ?? null,
            // Awal masa kerja untuk laporan bulanan; tidak ikut berganti saat dilanjutkan.
            'mulai_kerja_pada' => $kontrak->mulai_kerja_pada ?? now(),
        ])->save();

        ActivityLog::write('Izin mulai kerja kontrak PJP', "{$kontrak->nomor} {$kontrak->judul}", 'pjp');

        return back()->with('ok', 'Izin mulai kerja diterbitkan. Kontrak berstatus Berjalan.');
    }

    /** Siapa pun boleh menghentikan pekerjaan yang tidak aman. */
    public function hentikan(Request $request, PjpKontrak $kontrak)
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:1000']]);

        if ($kontrak->status !== 'berjalan') {
            throw ValidationException::withMessages(['alasan' => 'Hanya kontrak yang sedang berjalan yang dapat dihentikan.']);
        }

        $kontrak->forceFill([
            'status'            => 'dihentikan',
            'dihentikan_pada'   => now(),
            'dihentikan_oleh'   => $request->user()?->id,
            'dihentikan_alasan' => $data['alasan'],
        ])->save();

        ActivityLog::write('Hentikan pekerjaan kontrak PJP', "{$kontrak->nomor}: {$data['alasan']}", 'pjp');

        return back()->with('ok', 'Pekerjaan dihentikan. KTT atau admin yang dapat melanjutkannya.');
    }

    public function lanjutkan(Request $request, PjpKontrak $kontrak)
    {
        abort_unless(Alur::peninjau($request->user()), 403, 'Pekerjaan dilanjutkan oleh KTT atau admin.');
        $data = $request->validate(['tindakan' => ['required', 'string', 'max:1000']]);

        if ($kontrak->status !== 'dihentikan') {
            throw ValidationException::withMessages(['tindakan' => 'Hanya kontrak yang dihentikan yang dapat dilanjutkan.']);
        }
        $this->pastikanGerbang($kontrak, 'tindakan');

        $kontrak->forceFill([
            'status'           => 'berjalan',
            'izin_mulai_pada'  => now(),
            'izin_mulai_oleh'  => $request->user()?->id,
            'izin_catatan'     => 'Dilanjutkan: '.$data['tindakan'],
            'mulai_kerja_pada' => $kontrak->mulai_kerja_pada ?? $kontrak->izin_mulai_pada ?? now(),
        ])->save();

        ActivityLog::write('Lanjutkan pekerjaan kontrak PJP', "{$kontrak->nomor}: {$data['tindakan']}", 'pjp');

        return back()->with('ok', 'Pekerjaan dilanjutkan.');
    }

    public function selesai(Request $request, PjpKontrak $kontrak)
    {
        abort_unless(Alur::peninjau($request->user()), 403, 'Kontrak ditutup oleh KTT atau admin.');

        if (!in_array($kontrak->status, ['berjalan', 'dihentikan'], true)) {
            throw ValidationException::withMessages(['status' => 'Hanya kontrak yang sudah berjalan yang dapat ditutup.']);
        }

        $kontrak->forceFill(['status' => 'selesai', 'selesai_pada' => now()])->save();

        ActivityLog::write('Tutup kontrak PJP', "{$kontrak->nomor} {$kontrak->judul}", 'pjp');

        return back()->with('ok', 'Kontrak ditutup sebagai selesai.');
    }

    public function hapus(PjpKontrak $kontrak)
    {
        $nama = "{$kontrak->nomor} {$kontrak->judul}";
        $kontrak->delete();

        ActivityLog::write('Hapus kontrak PJP', $nama, 'pjp');

        return redirect()->route('pjp.kontrak')->with('ok', 'Kontrak dihapus.');
    }

    /* ---------- bantu ---------- */

    /** Tautan bilah pindah modul PJP, dipakai bersama halaman PJP lain. */
    public static function tautanNav(): array
    {
        return [
            'beranda'     => route('pjp.index'),
            'persyaratan' => route('pjp.persyaratan'),
            'pelaporan'   => route('pjp.pelaporan'),
            'evaluasi'    => route('pjp.evaluasi'),
            'kontrak'     => route('pjp.kontrak'),
            'kinerja'     => route('pjp.kinerja'),
            'daftar'      => route('pjp.daftar'),
            'baru'        => route('pjp.baru'),
            'bantuan'     => route('pjp.bantuan'),
        ];
    }

    /** Tautan bilah halaman sebuah kontrak: ringkasan, inspeksi, kinerja, dan evaluasi. */
    public static function tautanKontrak(PjpKontrak $k): array
    {
        return [
            'kontrakDetail'   => route('pjp.kontrak.detail', $k),
            'kontrakInspeksi' => route('pjp.kontrak.inspeksi', $k),
            'kontrakKinerja'  => route('pjp.kontrak.kinerja', $k),
            'kontrakEvaluasi' => route('pjp.kontrak.evaluasi', $k),
        ];
    }

    private function pastikanGerbang(PjpKontrak $k, string $kolom = 'gerbang'): void
    {
        $k->loadMissing(['pjp', 'syarats']);
        $nilai = Csms::nilaiPjp($k->pjp);
        $tenaga = $k->mnr_subkontraktor_id ? Csms::tenagaKerja($k->mnr_subkontraktor_id) : null;
        $g = Csms::gerbang($k, Csms::syarat($k, $tenaga), $nilai['skor'], $nilai['legalitas']);

        if (!$g['boleh']) {
            throw ValidationException::withMessages([$kolom => 'Izin belum dapat diterbitkan: '.implode(' ', $g['alasan'])]);
        }
    }

    /**
     * Keadaan pemantauan (CsmsPantau::keadaan) dalam bentuk yang dikirim ke
     * halaman: detail kontrak dan dasbor Kinerja kontraktor (Update 80).
     */
    public static function ringkasPantau(array $keadaan, ?\Illuminate\Support\Carbon $hari = null): array
    {
        $berikut = $keadaan['berikut'];

        return [
            'inspeksi'         => $keadaan['inspeksi'],
            'inspeksiTerakhir' => $keadaan['terakhir']?->waktu?->format('d-m-Y'),
            'skorTerakhir'     => $keadaan['terakhir']?->skor,
            'inspeksiBerikut'  => $berikut?->format('d-m-Y'),
            'sisaInspeksi'     => $berikut ? Waktu::sisaHari($berikut, $hari ?? CsmsPantau::hari(Waktu::kini())) : null,
            'laporanKurang'    => count($keadaan['belumLapor']),
            'bulanKurang'      => array_map(fn (string $b) => CsmsPantau::namaBulan($b), $keadaan['belumLapor']),
            'temuanTerbuka'    => $keadaan['terbuka'],
            'temuanTerlambat'  => $keadaan['terlambat']->count(),
        ];
    }

    /** Ringkasan kontrak yang dipakai bersama halaman kontrak dan pemantauannya. */
    public static function ringkasKontrak(PjpKontrak $k): array
    {
        return [
            'id'           => $k->id,
            'nomor'        => $k->nomor,
            'judul'        => $k->judul,
            'pjp'          => $k->pjp?->nama_perusahaan,
            'pjpId'        => $k->pjp_id,
            'subkontraktor'=> $k->subkontraktor?->nama,
            'lokasi'       => $k->lokasi,
            'mulai'        => $k->mulai?->format('Y-m-d'),
            'selesai'      => $k->selesai?->format('Y-m-d'),
            'sisaMulai'    => Waktu::sisaHari($k->mulai),
            'sisaSelesai'  => Waktu::sisaHari($k->selesai),
            'status'       => $k->status,
            'statusLabel'  => Csms::STATUS[$k->status] ?? $k->status,
            'tingkat'      => $k->tingkat_risiko,
            'tingkatLabel' => Csms::TINGKAT[$k->tingkat_risiko] ?? $k->tingkat_risiko,
        ];
    }

    private function opsi(): array
    {
        return [
            'status'  => Csms::STATUS,
            'tingkat' => Csms::TINGKAT,
            'statusSyarat' => Csms::STATUS_SYARAT,
            'faktor'  => collect(Csms::FAKTOR)->map(fn ($f, $k) => ['kunci' => $k, 'label' => $f[0], 'bobot' => $f[1]])->values()->all(),
            /* Skor tiap PJP ikut dikirim supaya formulir dapat memberi tahu
               sejak awal bahwa PJP terpilih belum layak untuk tingkat
               risiko hasil penilaian; server tetap memeriksanya sendiri
               saat izin mulai kerja diminta. */
            'pjp'     => Pjp::query()->orderBy('nama_perusahaan')->get()
                ->map(function (Pjp $p) {
                    $skor = $p->smkpScore();

                    return [
                        'id' => $p->id, 'nama' => $p->nama_perusahaan, 'status' => $p->status,
                        'skor' => (float) $skor['persentase'], 'kategori' => $skor['kategori_risiko'],
                        'maks' => Csms::tingkatMaks((float) $skor['persentase']),
                    ];
                })->all(),
            'subkontraktor' => collect(Subkontraktor::pilihan())->map(fn ($nama, $id) => ['id' => (int) $id, 'nama' => $nama])->values()->all(),
        ];
    }

    private function validasi(Request $request): array
    {
        return $request->validate([
            'pjp_id'               => ['required', 'integer', new DalamPerusahaan('pjps')],
            'mnr_subkontraktor_id' => ['nullable', 'integer', new DalamPerusahaan('mnr_subkontraktor')],
            'nomor'                => ['required', 'string', 'max:60'],
            'judul'                => ['required', 'string', 'max:200'],
            'lingkup'              => ['nullable', 'string', 'max:3000'],
            'lokasi'               => ['nullable', 'string', 'max:150'],
            'pengawas'             => ['nullable', 'string', 'max:120'],
            'pj_kontraktor'        => ['nullable', 'string', 'max:120'],
            'mulai'                => ['required', 'date'],
            'selesai'              => ['nullable', 'date', 'after_or_equal:mulai'],
            'jumlah_pekerja'       => ['nullable', 'integer', 'min:1', 'max:5000'],
            'faktor'               => ['nullable', 'array'],
            'faktor.*'             => ['string', Rule::in(array_keys(Csms::FAKTOR))],
            'tingkat_pilihan'      => ['nullable', Rule::in(array_keys(Csms::TINGKAT))],
            'catatan'              => ['nullable', 'string', 'max:3000'],
        ]);
    }

    /** Isian yang disimpan, dengan tingkat risiko dihitung dari faktornya. */
    private function isian(array $data): array
    {
        $faktor = array_values(array_intersect(array_keys(Csms::FAKTOR), (array) ($data['faktor'] ?? [])));

        return [
            'mnr_subkontraktor_id' => $data['mnr_subkontraktor_id'] ?? null,
            'nomor'          => trim($data['nomor']),
            'judul'          => trim($data['judul']),
            'lingkup'        => $data['lingkup'] ?? null,
            'lokasi'         => $data['lokasi'] ?? null,
            'pengawas'       => $data['pengawas'] ?? null,
            'pj_kontraktor'  => $data['pj_kontraktor'] ?? null,
            'mulai'          => Waktu::tanggal($data['mulai']),
            'selesai'        => Waktu::tanggal($data['selesai'] ?? null),
            'jumlah_pekerja' => $data['jumlah_pekerja'] ?? null,
            'faktor'         => $faktor,
            'tingkat_risiko' => Csms::tingkatAkhir($faktor, $data['tingkat_pilihan'] ?? null),
            'catatan'        => $data['catatan'] ?? null,
        ];
    }
}
