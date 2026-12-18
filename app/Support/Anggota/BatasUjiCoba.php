<?php

namespace App\Support\Anggota;

use App\Models\Anggota\Langganan;
use App\Models\SmkpAudit;
use App\Models\User;
use App\Support\SmkpTahap;
use Illuminate\Http\Request;

/**
 * Batas uji coba workspace (PASANG Update 35).
 *
 * Uji coba adalah promosi: cukup untuk MERASAKAN aplikasinya, bukan untuk
 * menyelesaikan pekerjaan yang dibayar. Selama status langganan UJI_COBA:
 *
 *  - audit SMKP satu saja (satu IUJP yang diaudit) — `kuota`;
 *  - mengisi dan melihat sampai Tahap I, dan mencetak SATU dokumen:
 *    Berita Acara Tahap I — `cetak`;
 *  - Tahap II ke atas (rapat lapangan, penilaian elemen, temuan, bukti,
 *    evaluasi, laporan, tindak lanjut) dan pindah tahap — `lanjut`.
 *
 * Seluruhnya terbuka seketika begitu tagihan Silver/Gold lunas: status
 * berganti AKTIF dan data yang diisi selama uji coba tetap utuh — batas
 * ini tidak pernah menyentuh datanya, hanya pintunya.
 *
 * Diperiksa PastikanHak untuk setiap rute — tidak ada controller yang
 * perlu mengingatnya. Modul terbuka (Dashboard, Learning Center,
 * Personalia, Pembelian) tidak tersentuh: sertifikat kursus dan faktur
 * tetap dapat diunduh.
 */
final class BatasUjiCoba
{
    public const KUOTA  = 'kuota';
    public const CETAK  = 'cetak';
    public const LANJUT = 'lanjut';

    /** Satu-satunya cetakan modul berbayar yang terbuka selama uji coba. */
    public const CETAK_BOLEH = ['smkp.berita-acara'];

    /** Rute audit SMKP sesudah Tahap I. */
    public const SMKP_LANJUT = [
        'smkp.rapat', 'smkp.rapat.simpan', 'smkp.rapat.hapus',
        'smkp.nilai', 'smkp.nilai.simpan',
        'smkp.temuan', 'smkp.temuan.angkat', 'smkp.temuan.nomorUlang', 'smkp.temuan.simpan', 'smkp.temuan.hapus',
        'smkp.bukti', 'smkp.bukti.unggah', 'smkp.bukti.hapus', 'smkp.bukti.unduh', 'smkp.bukti.verifikasi',
        'smkp.evaluasi', 'smkp.formulir', 'smkp.formulir.simpan', 'smkp.kesesuaian-ofi',
        'smkp.laporan', 'smkp.laporan.simpan', 'smkp.laporan.isian',
        'smkp.respon', 'smkp.respon.simpan', 'smkp.respon.cetak',
        'smkp.tindak-lanjut', 'smkp.tindak-lanjut.kirim', 'smkp.tindak-lanjut.hapus', 'smkp.tindak-lanjut.unduh',
        'asisten.smkp.bukti', 'asisten.smkp.butir', 'asisten.smkp.temuan',
    ];

    /** Segmen nama rute cetak, ekspor, dan unduhan laporan. */
    private const SEGMEN_CETAK = [
        'cetak', 'cetak-kartu', 'ekspor', 'export', 'csv', 'pdf', 'excel', 'unduh', 'download', 'surat', 'lembar', 'print',
    ];

    /** Akun ini sedang memakai langganan uji coba (Cloud, bukan admin)? */
    public static function berlaku(?User $u): bool
    {
        return $u !== null && ! $u->isAdmin() && Hak::cloud()
            && Hak::langganan($u)?->status === Langganan::UJI_COBA;
    }

    /**
     * Alasan permintaan ini ditolak selama uji coba, atau null bila boleh.
     *
     * @param  ?string  $kunciModul  kunci hak modul alamat ini (PetaHak); null = modul terbuka
     */
    public static function alasan(Request $r, ?string $kunciModul): ?string
    {
        $nama = (string) $r->route()?->getName();
        if ($nama === '' || in_array($nama, self::CETAK_BOLEH, true)) return null;

        if (in_array($nama, self::SMKP_LANJUT, true)) return self::LANJUT;

        if ($nama === 'smkp.tahap' && (int) $r->input('tahap') > SmkpTahap::PERMULAAN) return self::LANJUT;

        /* Satu audit selama uji coba; dihitung dalam lingkup workspace pengguna.
           Yang memang tidak boleh membuat audit dibiarkan ditolak perannya (403). */
        if (in_array($nama, ['smkp.create', 'smkp.store'], true) && $r->user()?->bisaAudit()
            && SmkpAudit::query()->exists()) {
            return self::KUOTA;
        }

        if ($kunciModul !== null && array_intersect(array_slice(explode('.', $nama), 1), self::SEGMEN_CETAK)) {
            return self::CETAK;
        }

        return null;
    }

    /** Judul & uraian layar Terkunci untuk alasan ini. */
    public static function pesan(string $alasan): array
    {
        $u = Workspace::ujiCoba();

        return match ($alasan) {
            self::KUOTA => [
                'judul'  => 'Uji coba mencakup satu audit',
                'uraian' => "Uji coba {$u['nama']} dipakai untuk satu audit SMKP (satu IUJP). Untuk mengaudit perusahaan lain, bayar paket {$u['nama']} atau Gold — audit yang sudah Anda isi tetap ada.",
            ],
            self::CETAK => [
                'judul'  => 'Cetak & ekspor terbuka setelah berlangganan',
                'uraian' => "Selama uji coba {$u['nama']}, dokumen yang dapat dicetak hanya Berita Acara Tahap I. Laporan, formulir, dan ekspor lainnya terbuka begitu pembayaran lunas.",
            ],
            default => [
                'judul'  => 'Tahap II audit terbuka setelah berlangganan',
                'uraian' => "Uji coba {$u['nama']} berhenti di Berita Acara Tahap I. Rapat lapangan, penilaian elemen, temuan, bukti, evaluasi, dan laporan terbuka begitu pembayaran {$u['nama']} atau Gold lunas — data Tahap I yang sudah Anda isi tetap ada.",
            ],
        };
    }
}
