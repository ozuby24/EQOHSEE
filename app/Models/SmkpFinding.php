<?php

namespace App\Models;

use App\Models\Scopes\IndukAuditTerjangkau;
use App\Support\{Smkp, SmkpKesesuaian, SmkpPlor};
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Temuan audit SMKP beserta tindakan perbaikannya (CAR). */
#[ScopedBy(IndukAuditTerjangkau::class)]
class SmkpFinding extends Model
{
    protected $table = 'smkp_findings';

    public const STATUS = ['Open', 'In Progress', 'Closed'];

    /** Kategori ketidaksesuaian pada Formulir Ketidaksesuaian & Tindak Lanjut. */
    public const KATEGORI = ['kritikal' => 'Kritikal', 'mayor' => 'Mayor', 'minor' => 'Minor'];

    protected $fillable = [
        'audit_id', 'nomor', 'kode_kriteria', 'jenis', 'uraian', 'lokasi', 'divisi', 'departemen', 'bukti', 'deskripsi',
        'akar_masalah', 'tindakan', 'bukti_perbaikan', 'penanggung_jawab', 'target_selesai',
        'tanggal_selesai', 'status', 'verifikasi', 'nomor_tindak_lanjut',
        // Tautan lintas modul EQOHSEE: dokumen terkendali sebagai bukti
        // (tidak ditampilkan antarmuka audit, dipertahankan agar tautan
        // yang sudah ada tidak putus).
        'document_id',
    ];

    protected function casts(): array
    {
        return [
            'target_selesai'  => 'date:Y-m-d',
            'tanggal_selesai' => 'date:Y-m-d',
            // Email pengingat per temuan (port DBEST #54) — diisi auditor, tidak lewat fill().
            'penerima_pengingat' => 'array',
            'pengingat_aktif'    => 'boolean',
        ];
    }

    public function audit(): BelongsTo
    {
        return $this->belongsTo(SmkpAudit::class, 'audit_id');
    }

    /** Dokumen terkendali yang ditautkan sebagai bukti (modul Dokumen EQOHSEE). */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** Kiriman tindak lanjut auditi, terbaru lebih dulu. */
    public function tindakLanjut(): HasMany
    {
        return $this->hasMany(SmkpTindakLanjut::class, 'finding_id')->latest('id');
    }

    /** Pengingat email batas waktu tindak lanjut yang sudah diproses. */
    public function pengingat(): HasMany
    {
        return $this->hasMany(SmkpPengingat::class, 'finding_id');
    }

    /** Nomor tampilan: nomor yang ditetapkan auditor, atau KTS-urutan. */
    public function nomorTampil(int $urutan): string
    {
        return trim((string) $this->nomor) ?: sprintf('KTS-%02d', $urutan);
    }

    /** Urutan tampil: Mayor lalu Minor, masing-masing urut sub-elemen/sub-sub-elemen acuan. */
    public static function banding(self $a, self $b): int
    {
        return [...Smkp::kunciUrutTemuan((string) $a->jenis, (string) $a->kode_kriteria), $a->id]
           <=> [...Smkp::kunciUrutTemuan((string) $b->jenis, (string) $b->kode_kriteria), $b->id];
    }

    public function labelKategori(): string
    {
        return self::KATEGORI[$this->jenis] ?? ucfirst((string) $this->jenis);
    }

    /**
     * Uraian bawaan temuan: parameter penilaian (rubrik pada nilai butir) bersubjek
     * nama perusahaan; Mayor sub-elemen berincian berbutir per rincian.
     */
    public function uraianBawaan(?SmkpAudit $a = null): string
    {
        $a ??= $this->audit;

        return $a ? Smkp::uraianBawaanTemuan((string) $this->kode_kriteria, (array) ($a->hasil ?? []),
            SmkpKesesuaian::namaPerusahaan($a), SmkpKesesuaian::jasa($a)) : '';
    }

    /**
     * Bukti bawaan (O pada PLOR): metode Rencana Audit saja ("hasil tinjauan dokumen,
     * rekaman dan wawancara"), seperti contoh Laporan Audit SMKP — auditor menulis
     * dokumen/rekaman yang menjadi temuan, bukan seluruh daftar dokumen.
     */
    public function buktiBawaan(?SmkpAudit $a = null): string
    {
        $a ??= $this->audit;

        return $a ? SmkpPlor::frasaMetode(SmkpPlor::konteks($a), (string) $this->kode_kriteria) : '';
    }

    /** Lokasi bawaan deskripsi (L pada PLOR): area Rencana Audit, ringkas. */
    public function lokasiRencana(?SmkpAudit $a = null): string
    {
        $a ??= $this->audit;

        return $a ? SmkpPlor::frasaLokasi(SmkpPlor::konteks($a), (string) $this->kode_kriteria) : '';
    }

    /**
     * Deskripsi bertemplat PLOR dari uraian, bukti, lokasi, dan acuan kriteria; lokasi
     * kosong memakai area Rencana Audit kecuali uraian/bukti yang ditulis auditor sudah
     * menyebut dasar & lokasinya (SmkpPlor::lokasiCadangan).
     */
    public function deskripsiOtomatis(string $lokasiRencana = '', ?string $buktiBawaan = null): string
    {
        return Smkp::deskripsiTemuan((string) $this->kode_kriteria, $this->uraian, $this->bukti, $this->lokasi,
            SmkpPlor::lokasiCadangan($lokasiRencana, $this->uraian, $this->bukti, $buktiBawaan));
    }

    /** Lewat target penyelesaian dan belum ditutup. */
    public function terlambat(): bool
    {
        // Menurut tanggal SETEMPAT (App\Support\Waktu): EQOHSEE berjalan UTC,
        // dan "lewat target" pada pukul 00.00–08.00 WITA tidak boleh
        // tertinggal sehari dari kalender orang yang membacanya.
        return $this->status !== 'Closed'
            && $this->target_selesai
            && $this->target_selesai->toDateString() < \App\Support\Waktu::kini()->toDateString();
    }

    /* ---------- email pengingat per temuan (port DBEST #54) ---------- */

    /** Paling banyak penerima pengingat pilihan per temuan (dan per PIC). */
    public const MAKS_PENERIMA = 10;

    /**
     * Penerima email pengingat yang dipilih auditor untuk temuan ini (akun auditi atau
     * email yang diketik): [['email', 'nama', 'users_id']]. Kosong = mengikuti aturan.
     *
     * @return list<array{email:string, nama:string, users_id:int|null}>
     */
    public function penerimaPengingat(): array
    {
        $j = $this->penerima_pengingat;

        return self::rapikanPenerima(is_array($j) ? $j : []);
    }

    /** Email pengingat temuan ini dikirim (sakelar per temuan; bawaan aktif). */
    public function pengingatAktif(): bool
    {
        return $this->pengingat_aktif !== false;
    }

    /**
     * Daftar penerima → bentuk sah: email huruf kecil yang sah, tanpa ganda, paling banyak
     * MAKS_PENERIMA. Butir boleh berupa alamat email saja atau ['email', 'nama', 'users_id'].
     *
     * @return list<array{email:string, nama:string, users_id:int|null}>
     */
    public static function rapikanPenerima(array $daftar): array
    {
        $out = [];
        foreach ($daftar as $p) {
            $p = is_array($p) ? $p : ['email' => $p];
            $email = mb_strtolower(trim((string) ($p['email'] ?? '')));
            if ($email === '' || isset($out[$email]) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) continue;
            $out[$email] = [
                'email'    => $email,
                'nama'     => mb_substr(trim((string) ($p['nama'] ?? '')), 0, 120),
                'users_id' => !empty($p['users_id']) ? (int) $p['users_id'] : null,
            ];
            if (count($out) >= self::MAKS_PENERIMA) break;
        }

        return array_values($out);
    }
}
