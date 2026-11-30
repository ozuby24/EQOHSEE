<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Anggota\{Kupon, Paket};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Kupon promo checkout EQOHSEE Cloud (PASANG Update 30). */
class KuponController extends Controller
{
    public function index()
    {
        $potongan = DB::table('anggota_kupon_pakai as k')
            ->join('beli_pesanan as p', 'p.id', '=', 'k.pesanan_id')
            ->where('p.status', \App\Models\Pembelian\Pesanan::LUNAS)
            ->groupBy('k.kupon_id')
            ->selectRaw('k.kupon_id, COUNT(*) as lunas, SUM(k.potongan) as potongan')
            ->get()->keyBy('kupon_id');

        return Inertia::render('Admin/Kupon', [
            'judul'    => 'Kupon Promo',
            'subjudul' => 'Potongan sekali di checkout langganan baru atau upgrade EQOHSEE Cloud',
            'kupon'    => Kupon::query()->latest('id')->get()->map(fn (Kupon $k) => [
                'id' => $k->id, 'kode' => $k->kode, 'label' => $k->label(), 'jenis' => $k->jenis, 'nilai' => $k->nilai,
                'paket' => $k->paket, 'siklus' => $k->siklus, 'maksPakai' => $k->maks_pakai,
                'maksPerWorkspace' => $k->maks_per_workspace,
                'mulai' => $k->mulai?->toDateString(), 'berakhir' => $k->berakhir?->toDateString(),
                'aktif' => $k->aktif, 'catatan' => $k->catatan,
                'terpakai' => $k->terpakai(),
                'lunas' => (int) ($potongan[$k->id]->lunas ?? 0),
                'potongan' => (int) ($potongan[$k->id]->potongan ?? 0),
                'tautanAktif' => route('admin.kupon.aktif', $k->id),
            ])->values(),
            'pilihan' => [
                'paket' => Paket::query()->where('dapat_dibeli_sendiri', true)->orderBy('urutan')->get(['kode', 'nama'])
                    ->map(fn ($p) => ['nilai' => $p->kode, 'label' => $p->nama])->values(),
            ],
            'tautan' => ['simpan' => route('admin.kupon.simpan'), 'monetisasi' => route('admin.monetisasi')],
        ]);
    }

    public function simpan(Request $request)
    {
        $request->merge(['kode' => Kupon::bersihkanKode($request->input('kode'))]);

        $data = $request->validate([
            'kode'               => ['required', 'string', 'min:3', 'max:30', Rule::unique('anggota_kupon', 'kode')],
            'jenis'              => ['required', Rule::in([Kupon::PERSEN, Kupon::NOMINAL])],
            'nilai'              => ['required', 'integer', 'min:1', $request->input('jenis') === Kupon::PERSEN ? 'max:100' : 'max:100000000'],
            'maks_potongan'      => ['nullable', 'integer', 'min:1000'],
            'paket'              => ['nullable', 'array'],
            'paket.*'            => ['string', Rule::exists('anggota_paket', 'kode')],
            'siklus'             => ['nullable', Rule::in(['bulanan', 'tahunan'])],
            'maks_pakai'         => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'maks_per_workspace' => ['required', 'integer', 'min:1', 'max:100'],
            'mulai'              => ['nullable', 'date'],
            'berakhir'           => ['nullable', 'date', 'after_or_equal:mulai'],
            'catatan'            => ['nullable', 'string', 'max:150'],
        ], [
            'kode.unique' => 'Kode kupon itu sudah dipakai.',
            'nilai.max'   => 'Persen potongan paling besar 100.',
        ]);

        $k = Kupon::create($data + [
            'paket' => ($data['paket'] ?? []) ?: null,
            'aktif' => true,
            'dibuat_oleh' => $request->user()->id,
        ]);

        ActivityLog::write('Buat kupon', $k->kode.' · '.$k->label(), 'sistem');

        return back()->with('ok', "Kupon {$k->kode} dibuat.");
    }

    public function aktif(Request $request, Kupon $kupon)
    {
        $kupon->update(['aktif' => ! $kupon->aktif]);
        ActivityLog::write($kupon->aktif ? 'Aktifkan kupon' : 'Nonaktifkan kupon', $kupon->kode, 'sistem');

        return back()->with('ok', "Kupon {$kupon->kode} ".($kupon->aktif ? 'diaktifkan' : 'dinonaktifkan').'.');
    }
}
