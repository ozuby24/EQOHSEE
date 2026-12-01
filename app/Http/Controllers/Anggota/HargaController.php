<?php

namespace App\Http\Controllers\Anggota;

use App\Http\Controllers\Controller;
use App\Models\Anggota\{Langganan, Paket, Riwayat};
use App\Support\Anggota\{DaftarHarga, Hak, Katalog, Prorata, Siklus, Tagihan, Workspace};
use App\Models\Pembelian\Produk;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Halaman harga Cloud (publik) dan checkout membership (FSD §13).
 * Paket, harga, dan jenis tagihan SELALU diputuskan server — layar hanya
 * mengirim pilihan (paket, siklus, modul, add-on).
 */
class HargaController extends Controller
{
    use AlihBayar;

    public function index(Request $request)
    {
        // Server dedicated tidak menjual Cloud — tampilkan katalog lisensi yang ada.
        if (! Hak::cloud()) return redirect()->route('katalog.publik');

        $u = $request->user();

        return Inertia::render('Harga/Index', [
            'paket'        => DaftarHarga::paket(),
            'tambahan'     => DaftarHarga::tambahan(),
            'perbandingan' => DaftarHarga::perbandingan(),
            'masuk'        => (bool) $u,
            'ringkas'      => Hak::ringkas($u),
            'ppn'          => ['aktif' => (bool) config('anggota.ppn_aktif'), 'persen' => (float) config('anggota.ppn_persen', 11)],
            'kontak'       => config('anggota.kontak') ?: config('hukum.surel'),
            'tautan'       => [
                'daftar'    => route('register'),
                'masuk'     => route('login'),
                'dedicated' => route('katalog.publik'),
                'workspace' => route('workspace.baru'),
                'langganan' => route('langganan'),
                'beranda'   => route('beranda'),
            ],
        ]);
    }

    public function checkout(Request $request, string $paket)
    {
        abort_unless(Hak::cloud(), 404);

        $p = Paket::kode($paket);
        abort_unless($p && $p->aktif && $p->dapat_dibeli_sendiri, 404);

        $u = $request->user();
        if ($tolak = $this->tolak($u)) return $tolak;

        $l = Langganan::hidupUntuk($u->company_id);
        $kuota = (int) (Katalog::paket()[$p->kode]['fitur']['kuota.modul_audit'] ?? 0);

        return Inertia::render('Harga/Checkout', [
            'judul'     => 'Checkout '.$p->nama,
            'subjudul'  => $u->company->name,
            'paket'     => collect(DaftarHarga::paket())->firstWhere('kode', $p->kode),
            'modulAudit' => DaftarHarga::modulAudit(),
            'kuotaModul' => $kuota > 0 && $kuota < count(Katalog::AUDIT) ? $kuota : 0,
            'modulAwal'  => $l ? Siklus::modulPilihan($l) : ['audit.smkp'],
            'bolehTambahan' => in_array($p->kode, Katalog::BOLEH_TAMBAHAN_PAKET, true),
            'tambahan'  => DaftarHarga::tambahan(),
            'langganan' => $l ? [
                'paket' => $l->paket->kode, 'nama' => $l->paket->nama, 'siklus' => $l->siklus,
                'status' => $l->status, 'statusLabel' => $l->label(),
                'berakhir' => $l->berakhir->toDateString(), 'sisaHari' => $l->sisaHari(),
            ] : null,
            'rencana'   => [
                'bulanan' => $this->rencana($l, $p, 'bulanan'),
                'tahunan' => $this->rencana($l, $p, 'tahunan'),
            ],
            'siklusAwal' => $request->query('siklus') === 'tahunan' ? 'tahunan' : 'bulanan',
            /* Kupon dari tautan (?kupon=) atau penawaran lanjut personal (Update 33)
               dipasang sendiri; server tetap memeriksanya seperti kupon ketikan. */
            'kuponAwal' => \App\Models\Anggota\Kupon::bersihkanKode((string) $request->query('kupon'))
                ?: (\App\Support\Anggota\Konversi::penawaran($u)['kode'] ?? ''),
            'ppn'       => ['aktif' => (bool) config('anggota.ppn_aktif'), 'persen' => (float) config('anggota.ppn_persen', 11)],
            'tautan'    => ['bayar' => route('harga.bayar'), 'harga' => route('harga'), 'langganan' => route('langganan'),
                'kupon' => route('harga.kupon')],
        ]);
    }

    /**
     * Pratinjau kupon di checkout (Update 30). Yang dikirim hanya aturan
     * potongannya — pemeriksaan yang menentukan diulang saat tagihan terbit.
     */
    public function kupon(Request $request)
    {
        abort_unless(Hak::cloud(), 404);

        $data = $request->validate([
            'paket'  => ['required', 'string', Rule::in(['silver', 'gold', 'diamond', 'SILVER', 'GOLD', 'DIAMOND'])],
            'siklus' => ['required', Rule::in(['bulanan', 'tahunan'])],
            'kupon'  => ['required', 'string', 'max:30'],
        ]);

        $u = $request->user();
        $p = Paket::kode($data['paket']);
        abort_unless($p && $p->aktif && $p->dapat_dibeli_sendiri && $u->company, 404);

        $cek = \App\Models\Anggota\Kupon::periksa($data['kupon'], $u->company, $p, $data['siklus']);
        if (! $cek['kupon']) {
            return response()->json(['message' => $cek['galat'] ?? 'Kupon tidak dapat dipakai.',
                'errors' => ['kupon' => [$cek['galat'] ?? 'Kupon tidak dapat dipakai.']]], 422);
        }

        $k = $cek['kupon'];

        return response()->json(['kupon' => [
            'kode' => $k->kode, 'jenis' => $k->jenis, 'nilai' => $k->nilai,
            'maksPotongan' => $k->maks_potongan, 'label' => $k->label(),
        ]]);
    }

    public function bayar(Request $request)
    {
        abort_unless(Hak::cloud(), 404);

        $data = $request->validate([
            'paket'      => ['required', 'string', Rule::in(['silver', 'gold', 'diamond', 'SILVER', 'GOLD', 'DIAMOND'])],
            'siklus'     => ['required', Rule::in(['bulanan', 'tahunan'])],
            'modul'      => ['array', 'max:6'],
            'modul.*'    => ['string', Rule::in(array_keys(Katalog::AUDIT))],
            'tambahan'   => ['array', 'max:2'],
            'tambahan.*' => ['string', Rule::in(['PAKET_SAFETY', 'PAKET_ESG'])],
            'kupon'      => ['nullable', 'string', 'max:30'],
        ]);

        $u = $request->user();
        if ($tolak = $this->tolak($u)) return $tolak;

        $p = Paket::kode($data['paket']);
        abort_unless($p && $p->aktif && $p->dapat_dibeli_sendiri, 404);

        $l = Langganan::hidupUntuk($u->company_id);
        $r = $this->rencana($l, $p, $data['siklus']);
        $modul = array_values(array_unique($data['modul'] ?? []));

        $kuota = (int) (Katalog::paket()[$p->kode]['fitur']['kuota.modul_audit'] ?? 0);
        if ($kuota > 0 && $kuota < count(Katalog::AUDIT) && count($modul) !== $kuota) {
            return back()->with('galat', "Pilih tepat {$kuota} modul audit untuk paket {$p->nama}.");
        }

        /* Kupon diperiksa ulang di sini — pratinjau di layar bisa saja
           dibuka sebelum kuotanya habis atau masa berlakunya lewat. */
        $kupon = null;
        if (filled($data['kupon'] ?? null) && in_array($r['jenis'], ['baru', 'upgrade'], true)) {
            $cek = \App\Models\Anggota\Kupon::periksa($data['kupon'], $u->company, $p, $r['siklus']);
            if (! $cek['kupon']) return back()->withErrors(['kupon' => $cek['galat']]);
            $kupon = $cek['kupon'];
        }

        try {
            switch ($r['jenis']) {
                case 'sama':
                    return back()->with('galat', 'Paket dan siklus ini sudah aktif. Perpanjangan ditagih otomatis dari halaman Langganan.');

                case 'turun':
                    $l->update(['paket_berikutnya_id' => $p->id, 'siklus_berikutnya' => $r['siklus']]);
                    Riwayat::catat($l, 'downgrade_dijadwalkan', [
                        'user_id' => $u->id, 'oleh' => 'user', 'paket_lama_id' => $l->paket_id, 'paket_baru_id' => $p->id,
                        'data' => ['siklus' => $r['siklus'], 'berlaku' => $l->berakhir->toDateString()],
                    ]);

                    return redirect()->route('langganan')->with('sukses',
                        "Perubahan ke {$p->nama} dijadwalkan mulai {$l->berakhir->translatedFormat('j F Y')}. Hingga itu paket sekarang tetap berlaku.");

                case 'upgrade':
                    return $this->keBayar(Tagihan::upgrade($l, $u, $p, $r['siklus'], $kupon), "Upgrade ke {$p->nama}.");

                default:
                    return $this->keBayar(
                        Tagihan::langgananBaru($u->company, $u, $p, $r['siklus'], $modul, $data['tambahan'] ?? [], $kupon),
                        "Langganan {$p->nama}.",
                    );
            }
        } catch (\RuntimeException $e) {
            report($e);

            return back()->with('galat', 'Paket belum dapat dibeli saat ini — hubungi admin EQOHSEE. ('.$e->getMessage().')');
        }
    }

    /**
     * Apa yang terjadi bila workspace ini memilih paket & siklus itu —
     * dan berapa tagihannya. Dipakai pratinjau layar DAN keputusan POST,
     * sehingga yang dijanjikan layar sama dengan yang ditagih.
     *
     * @return array{jenis:string, siklus:string, jumlah:?int, catatan:?string}
     */
    private function rencana(?Langganan $l, Paket $p, string $siklus): array
    {
        $harga = fn (Paket $x, string $s) => (int) (Tagihan::produkPaket($x->kode, $s)?->harga ?? $x->hargaSiklus($s) ?? 0);
        $hidupBayar = $l && in_array($l->status, [Langganan::AKTIF, Langganan::TENGGANG], true);

        if (! $hidupBayar) {
            return ['jenis' => 'baru', 'siklus' => $siklus, 'jumlah' => $harga($p, $siklus),
                'catatan' => $l?->status === Langganan::UJI_COBA ? 'Uji coba berakhir dan langganan berbayar mulai saat lunas.' : null];
        }

        $lama = $l->paket;
        if ($p->peringkat() < $lama->peringkat() || ($p->id === $lama->id && $l->siklus === 'tahunan' && $siklus === 'bulanan')) {
            return ['jenis' => 'turun', 'siklus' => $siklus, 'jumlah' => null,
                'catatan' => 'Berlaku mulai periode berikutnya ('.$l->berakhir->translatedFormat('j F Y').'); tanpa pengembalian dana.'];
        }

        if ($p->id === $lama->id && $siklus === $l->siklus) {
            return ['jenis' => 'sama', 'siklus' => $siklus, 'jumlah' => null, 'catatan' => 'Paket ini sedang aktif.'];
        }

        // Upgrade dari tahunan tetap tahunan — sisa periode tahunan tidak boleh hangus.
        if ($l->siklus === 'tahunan') $siklus = 'tahunan';

        $hari = Prorata::hari($l->mulai, $l->berakhir);
        $hargaLama = (int) ($l->harga_terkunci ?? $harga($lama, $l->siklus));

        if ($siklus !== $l->siklus) {
            $kredit = Prorata::kredit($hargaLama, $hari['sisa'], $hari['total']);

            return ['jenis' => 'upgrade', 'siklus' => $siklus, 'jumlah' => max(0, $harga($p, $siklus) - $kredit),
                'catatan' => 'Periode tahunan baru mulai saat lunas; sisa periode sekarang dikreditkan Rp '.number_format($kredit, 0, ',', '.').'.'];
        }

        return ['jenis' => 'upgrade', 'siklus' => $siklus,
            'jumlah' => Prorata::tagihan($hargaLama, $harga($p, $siklus), $hari['sisa'], $hari['total']),
            'catatan' => "Prorata {$hari['sisa']} dari {$hari['total']} hari tersisa; tanggal berakhir tetap ".$l->berakhir->translatedFormat('j F Y').'.'];
    }

    /** Hanya pemilik workspace (bukan perusahaan demo) yang membeli. */
    private function tolak($u)
    {
        if (! $u->company || $u->company->demo) {
            return redirect()->route('workspace.baru')
                ->with('galat', 'Buat workspace perusahaan Anda lebih dulu — tagihan diterbitkan atas nama workspace.');
        }

        if (! Workspace::pemilik($u)) {
            return redirect()->route('langganan')
                ->with('galat', 'Hanya pemilik workspace yang dapat membeli atau mengubah paket.');
        }

        return null;
    }
}
