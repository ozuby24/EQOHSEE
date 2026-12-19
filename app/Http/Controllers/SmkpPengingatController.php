<?php

namespace App\Http\Controllers;

use App\Models\{ActivityLog, SmkpAudit, SmkpFinding};
use App\Services\PengingatTindakLanjut;
use Illuminate\Http\Request;

/**
 * Rekap per PIC di halaman Temuan (port DBEST #53/#56), khusus auditor:
 * email pengingat satu PIC berlaku untuk seluruh temuannya pada audit ini,
 * dan "Kirim pengingat" mengirim sekarang pengingat temuan terbuka PIC itu
 * tanpa menunggu jadwal (tidak dicatat sebagai jadwal).
 */
class SmkpPengingatController extends Controller
{
    public function __construct(private PengingatTindakLanjut $layanan) {}

    /** Email pengingat satu PIC: berlaku untuk seluruh temuan PIC itu (terbuka maupun closed). */
    public function simpanPic(Request $request, SmkpAudit $smkp)
    {
        $maks = SmkpFinding::MAKS_PENERIMA;
        $d = $request->validate([
            'pic'            => ['required', 'string', 'max:190'],
            'pengingat_ke'   => ['nullable', 'array', 'max:'.$maks],
            'pengingat_ke.*' => ['required', 'string', 'email:filter', 'max:190'],
        ], [
            'pengingat_ke.max'     => "Paling banyak {$maks} penerima pengingat per PIC.",
            'pengingat_ke.*.email' => 'Alamat email penerima pengingat tidak sah: :input.',
            'pengingat_ke.*.max'   => 'Alamat email penerima pengingat paling banyak 190 karakter.',
        ]);

        $kunci = PengingatTindakLanjut::kunciPic($d['pic']);
        $temuan = $kunci === '' ? collect() : $smkp->findings()->orderBy('id')->get()
            ->filter(fn (SmkpFinding $t) => PengingatTindakLanjut::kunciPic($t->penanggung_jawab) === $kunci)->values();
        if ($temuan->isEmpty()) {
            return back()->with('galat', 'PIC ini tidak ditemukan pada temuan audit ini. Muat ulang halaman lalu coba lagi.');
        }

        $penerima = $this->beriNama($smkp, (array) ($d['pengingat_ke'] ?? []));
        $email = array_column($penerima, 'email');
        $ubah = $temuan->filter(fn (SmkpFinding $t) => array_column($t->penerimaPengingat(), 'email') !== $email);
        foreach ($ubah as $t) {
            $t->penerima_pengingat = $penerima ?: null;
            $t->save();
        }

        $label = PengingatTindakLanjut::labelPic($temuan[0]->penanggung_jawab);
        ActivityLog::write('Ubah email pengingat PIC SMKP', $label.' · '.($email ? implode(', ', $email) : 'mengikuti akun auditi')
            .' · '.$ubah->count().'/'.$temuan->count().' temuan · '.$smkp->namaTampil(), 'smkp');

        return back()->with('ok', $email
            ? 'Email pengingat PIC '.$label.' ('.implode(', ', $email).') berlaku untuk '.$temuan->count().' temuannya.'
            : 'Temuan PIC '.$label.' kembali dikirimi pengingat ke akun auditi perusahaan.');
    }

    /** Kirim sekarang pengingat seluruh temuan terbuka satu PIC. */
    public function kirimPic(Request $request, SmkpAudit $smkp)
    {
        $smkp->loadMissing('company');
        if ($smkp->company?->demo) {
            return back()->with('galat', 'Perusahaan demo tidak dikirimi email pengingat.');
        }
        if (!PengingatTindakLanjut::suratSiap()) {
            return back()->with('galat', 'Server email belum dikonfigurasi (MAIL_MAILER di .env) — pengingat belum dapat dikirim. Hubungi administrator.');
        }

        $kunci = PengingatTindakLanjut::kunciPic(mb_substr((string) $request->input('pic', ''), 0, 190));
        $h = $this->layanan->kirimPic($smkp, $kunci);
        $label = $h['pic'] !== '' ? $h['pic'] : ($kunci !== '' ? $kunci : 'PJ belum ditetapkan');

        if (!$h['temuan']) {
            return back()->with('ok', $h['mati']
                ? 'Email pengingat '.$h['mati'].' temuan PIC '.$label.' dimatikan pada formulir temuannya — tidak ada email yang dikirim.'
                : 'Tidak ada temuan terbuka untuk PIC '.$label.'.');
        }

        $pesan = $h['email']
            ? $h['email'].' email pengingat terkirim untuk '.$h['temuan'].' temuan PIC '.$label.' ('.implode(', ', $h['penerima']).').'
            : 'Belum ada penerima pengingat untuk PIC '.$label.' — isi email pengingat pada baris PIC atau formulir temuannya, atau tetapkan akun auditi perusahaan.';
        if ($h['email'] && $h['tanpaPenerima']) $pesan .= ' '.$h['tanpaPenerima'].' temuan belum punya penerima.';
        if ($h['mati']) $pesan .= ' '.$h['mati'].' temuan dengan pengingat dimatikan tidak ikut.';
        if ($h['gagal']) $pesan .= ' Gagal: '.implode('; ', $h['gagal']);

        ActivityLog::write('Kirim pengingat PIC SMKP', $label.' · '.$h['email'].' email · '.$h['temuan'].' temuan'
            .($h['gagal'] ? ' · gagal: '.implode('; ', $h['gagal']) : '').' · '.$smkp->namaTampil(), 'smkp');

        return back()->with($h['email'] && !$h['gagal'] ? 'ok' : 'galat', $pesan);
    }

    /**
     * Rapikan alamat pilihan lalu beri nama & akun dari calon penerima audit ini (akun
     * auditi perusahaan & induknya, atau email yang sudah dipakai pada temuan lain).
     * Alamat lain disimpan tanpa nama — akun penyewa lain tidak pernah dicari.
     *
     * @return list<array{email:string, nama:string, users_id:int|null}>
     */
    public function beriNama(SmkpAudit $smkp, array $email): array
    {
        $calon = collect($this->layanan->calonPenerima($smkp))->keyBy('email');

        return SmkpFinding::rapikanPenerima(array_map(fn ($e) => [
            'email'    => $e = mb_strtolower(trim((string) $e)),
            'nama'     => (string) ($calon[$e]['nama'] ?? ''),
            'users_id' => $calon[$e]['users_id'] ?? null,
        ], $email));
    }
}
