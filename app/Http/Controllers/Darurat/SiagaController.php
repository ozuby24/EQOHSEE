<?php

namespace App\Http\Controllers\Darurat;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Darurat\{Kontak, Papan, Roster, Sarana, Soal, Zona};
use App\Support\Darurat\{Katalog, Kesiapan};
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Papan siaga publik (Update 66), dibuka tanpa masuk lewat token acak.
 *
 * Yang ditampilkan hanya yang memang ditempel di pos: saluran darurat,
 * kontak darurat, Pos FAR dan PIC zona, personel siaga beserta nomor
 * kerjanya (bila papan mengizinkan), titik kumpul, ETHANE, triase, dan
 * kuis singkat dari soal yang ditandai publik. Tidak ada data korban,
 * aktivasi, atau nilai ujian.
 *
 * Semua kueri ditulis dengan company_id papan secara tegas, sebab tidak
 * ada pengguna masuk yang dapat dipakai scope perusahaan.
 */
class SiagaController extends Controller
{
    public const JUMLAH_KUIS = 5;

    public function __invoke(Request $request, string $token)
    {
        $p = Papan::withoutGlobalScopes()->where('token', $token)->where('aktif', true)->first();
        abort_unless($p, 404);
        $cid = $p->company_id;
        $c = Company::query()->find($cid);
        $kini = now();

        $zona = Zona::withoutGlobalScopes()->where('company_id', $cid)
            ->when($p->zona_id, fn ($q) => $q->whereKey($p->zona_id))->orderBy('km_awal')->get();

        ['shift' => $shift, 'tanggal' => $tgl] = Kesiapan::shiftKini($kini);
        $siaga = $p->tampil_siaga ? Roster::withoutGlobalScopes()->with(['zona' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('company_id', $cid)->where('shift', $shift)
            ->whereDate('mulai', '<=', $tgl->toDateString())->whereDate('selesai', '>=', $tgl->toDateString())
            ->when($p->zona_id, fn ($q) => $q->where(fn ($w) => $w->where('zona_id', $p->zona_id)->orWhereNull('zona_id')))
            ->orderByRaw("case posisi when 'leader' then 0 when 'paramedis' then 1 when 'pengemudi' then 2 else 3 end")->orderBy('nama')->get() : collect();

        $kuis = $p->tampil_kuis ? Soal::withoutGlobalScopes()->where('company_id', $cid)->where('aktif', true)->where('publik', true)
            ->inRandomOrder()->limit(self::JUMLAH_KUIS)->get() : collect();

        return Inertia::render('Darurat/Siaga', [
            'mode' => $request->query('mode') === 'pajangan' ? 'pajangan' : 'biasa',
            'papan' => ['nama' => $p->nama, 'perusahaan' => $c?->nama_pendek ?: $c?->name, 'utama' => $c?->channel_darurat],
            'kontak' => Kontak::withoutGlobalScopes()->where('company_id', $cid)->orderBy('urutan')->orderBy('nama')->get()
                ->map(fn (Kontak $k) => ['nama' => $k->nama, 'jenis' => Katalog::JENIS_KONTAK[$k->jenis] ?? $k->jenis, 'telepon' => $k->telepon])->all(),
            'zona' => $zona->map(fn (Zona $z) => [
                'kode' => $z->kode, 'nama' => $z->nama, 'km' => $z->km_awal.'–'.$z->km_akhir, 'pos' => $z->pos_far,
                'ambulans' => $z->ambulans, 'pic' => $z->pic, 'telepon' => $z->telepon, 'warna' => $z->warna,
            ])->all(),
            'siaga' => [
                'tampil' => $p->tampil_siaga, 'shift' => Katalog::SHIFT_ROSTER[$shift],
                'orang' => $siaga->map(fn (Roster $r) => [
                    'nama' => $r->nama, 'posisi' => Katalog::POSISI_ROSTER[$r->posisi] ?? $r->posisi, 'telepon' => $r->telepon, 'zona' => $r->zona?->kode,
                ])->all(),
            ],
            'titikKumpul' => Sarana::withoutGlobalScopes()->where('company_id', $cid)->where('jenis', 'titik_kumpul')
                ->when($p->zona_id, fn ($q) => $q->where(fn ($w) => $w->where('zona_id', $p->zona_id)->orWhereNull('zona_id')))
                ->orderBy('kode')->get(['kode', 'nama', 'lokasi'])->map(fn ($s) => ['kode' => $s->kode, 'nama' => $s->nama, 'lokasi' => $s->lokasi])->all(),
            'ethane' => Katalog::ETHANE,
            'triase' => collect(Katalog::TRIASE)->map(fn ($t, $k) => ['kode' => $k] + $t)->values()->all(),
            'prinsip' => Katalog::PRINSIP_3A,
            'alur' => Katalog::ALUR_RESPON,
            'kuis' => $kuis->map(fn (Soal $s) => [
                'id' => $s->id, 'pertanyaan' => $s->pertanyaan, 'pertanyaan_en' => $s->pertanyaan_en, 'opsi' => $s->opsi,
                'jawaban' => $s->jawaban, 'penjelasan' => $s->penjelasan,
            ])->values()->all(),
        ]);
    }
}
