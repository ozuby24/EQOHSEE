<?php

namespace App\Http\Controllers;

use App\Models\{SmkpAudit, User};
use App\Support\{AturanAksesAudit, SmkpAutosimpan, SmkpRespon, SmkpTahap, Tema};
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/**
 * Respon Manajemen auditi atas hasil Audit Internal SMKP Minerba (port
 * DBEST #24): halaman isian, simpan (termasuk simpan otomatis), dan cetak
 * surat berkop perusahaan beserta Word-nya. Isi dan aturan teks bawaan ada di
 * App\Support\SmkpRespon.
 *
 * Disunting tim audit (auditor yang ditugaskan dan administrator) maupun
 * auditi perusahaan itu, karena surat ini tanggapan manajemen auditi.
 */
class SmkpResponController extends SmkpController
{
    public function halaman(Request $request, SmkpAudit $smkp)
    {
        $smkp->load('company');
        $bawaan = SmkpRespon::bawaan($smkp);
        $data = SmkpRespon::data($smkp);
        [$status, $siap] = SmkpRespon::status($smkp);

        return Inertia::render('Smkp/Respon', [
            'audit'       => $this->ringkasAudit($smkp),
            'versiSimpan' => SmkpAutosimpan::versi($smkp->fresh() ?? $smkp, 'respon'),
            'judul'       => SmkpRespon::judul($smkp),
            'isian'       => SmkpRespon::isian($smkp, $bawaan),
            'bawaan'      => $bawaan,
            'penanda'     => SmkpRespon::penandaTangan($smkp),
            'data'        => $data + [
                'kalimatTemuan' => SmkpRespon::kalimatTemuan($data['temuan']),
                'butirKinerja'  => SmkpTahap::butirKinerja(),
            ],
            'saran'       => SmkpRespon::saran($smkp, $data),
            'status'      => ['teks' => $status, 'siap' => $siap],
            'batas'       => ['teks' => SmkpRespon::MAKS_TEKS, 'butir' => SmkpRespon::MAKS_BUTIR, 'tembusan' => SmkpRespon::MAKS_TEMBUSAN],
            'bisaSunting' => self::bolehSunting($request->user(), $smkp),
        ]);
    }

    public function simpan(Request $request, SmkpAudit $smkp)
    {
        abort_unless(self::bolehSunting($request->user(), $smkp), 403, 'Akun Anda tidak dapat mengubah Respon Manajemen audit ini.');
        if ($b = SmkpAutosimpan::bentrok($request, $smkp, 'respon')) return $b;

        $request->validate([
            'pembuka'      => ['nullable', 'string', 'max:'.SmkpRespon::MAKS_TEKS],
            'pengantar'    => ['nullable', 'string', 'max:'.SmkpRespon::MAKS_TEKS],
            'penutup'      => ['nullable', 'string', 'max:'.SmkpRespon::MAKS_TEKS],
            'butir'        => ['nullable', 'array', 'max:'.SmkpRespon::MAKS_BUTIR],
            'butir.*'      => ['nullable', 'string', 'max:2000'],
            'tembusan'     => ['nullable', 'array', 'max:'.SmkpRespon::MAKS_TEMBUSAN],
            'tembusan.*'   => ['nullable', 'string', 'max:300'],
            'tembusan_ada' => ['nullable', 'boolean'],
            'nama'         => ['nullable', 'string', 'max:150'],
            'jabatan'      => ['nullable', 'string', 'max:150'],
            'tempat'       => ['nullable', 'string', 'max:100'],
            'tanggal'      => ['nullable', 'date_format:Y-m-d'],
        ], [
            'butir.max'           => 'Butir respon paling banyak '.SmkpRespon::MAKS_BUTIR.'.',
            'butir.*.max'         => 'Satu butir respon paling panjang 2.000 karakter.',
            'tembusan.max'        => 'Tembusan paling banyak '.SmkpRespon::MAKS_TEMBUSAN.' baris.',
            'tembusan.*.max'      => 'Satu baris tembusan paling panjang 300 karakter.',
            'tanggal.date_format' => 'Tanggal surat tidak sah.',
        ]);

        $smkp->load('company');
        $smkp->update(['respon' => SmkpRespon::bersih($request->all(), $smkp)]);
        if ($j = SmkpAutosimpan::selesai($request, $smkp, 'respon')) return $j;

        $kurang = SmkpRespon::lengkap(SmkpRespon::isian($smkp));

        return redirect()->route('smkp.respon', $smkp)->with('ok', $kurang
            ? 'Respon Manajemen tersimpan. Masih perlu diisi: '.implode(', ', $kurang).'.'
            : 'Respon Manajemen tersimpan.');
    }

    /** Surat Respon Manajemen siap cetak; ?unduh=word langsung mengunduh Word. */
    public function cetak(Request $request, SmkpAudit $smkp)
    {
        $smkp->load('company');
        $audit = $this->ringkasAudit($smkp);
        $isi = SmkpRespon::isian($smkp);
        $p = SmkpRespon::penandaTangan($smkp);
        $tanggal = $isi['tanggal'] !== '' ? Carbon::createFromFormat('Y-m-d', $isi['tanggal'])->translatedFormat('d F Y') : '';

        return Inertia::render('Print/Smkp/ResponManajemen', [
            'audit'  => $audit,
            'judul'  => SmkpRespon::judul($smkp),
            'isi'    => [
                'pembuka'   => $isi['pembuka'],
                'pengantar' => $isi['pengantar'],
                'butir'     => $isi['butir'],
                'penutup'   => $isi['penutup'],
                'tembusan'  => $isi['tembusan'],
            ],
            'pihak'  => [
                'kunci'      => $p['kunci'],
                'nama'       => $isi['nama'],
                'jabatan'    => $isi['jabatan'],
                // Tempat & tanggal kosong dicetak bertitik untuk diisi tangan.
                'tempat'     => ($isi['tempat'] !== '' ? $isi['tempat'] : '……………').', '.($tanggal !== '' ? $tanggal : '……………………'),
                'perusahaan' => SmkpRespon::perusahaan($smkp),
            ],
            'salam'   => SmkpRespon::SALAM,
            'logo'    => $audit['perusahaan']['logo'],
            'kaki'    => self::kaki($smkp, (string) $audit['perusahaan']['alamat']),
            'kurang'  => SmkpRespon::lengkap($isi),
            'ttd'     => $this->isianTtd($request, $smkp),
            'kembali' => route('smkp.respon', $smkp),
        ]);
    }

    /** Kaki surat: nama perusahaan (warna tema perusahaan) lalu baris alamat. */
    private static function kaki(SmkpAudit $a, string $alamat): array
    {
        $kaki = [['t' => SmkpRespon::perusahaan($a), 'tebal' => true, 'warna' => Tema::hex($a->company?->theme_color) ?? '#0B2D4D']];
        foreach (preg_split('/\R/u', trim($alamat)) ?: [] as $baris) {
            $baris = trim($baris);
            if ($baris !== '' && $baris !== '—') $kaki[] = ['t' => $baris, 'warna' => '#64748B'];
        }

        return array_slice($kaki, 0, 4);
    }

    /**
     * Tim audit yang berwenang atas perusahaan ini, atau auditi perusahaan itu
     * (pengunggah yang ditugaskan bila Aturan Akses Audit berlaku).
     */
    public static function bolehSunting(User $u, SmkpAudit $a): bool
    {
        $cid = $a->company_id ? (int) $a->company_id : null;
        if ($u->bisaAudit()) return AturanAksesAudit::bolehAudit($u, $cid);

        return $u->isAuditi() && $cid !== null && AturanAksesAudit::bolehUnggah($u, $cid);
    }
}
