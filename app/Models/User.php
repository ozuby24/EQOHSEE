<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable, \App\Models\Concerns\VerifikasiKode;

    /**
     * Membajak notifikasi verifikasi bawaan.
     *
     * Laravel mengirim tautan bertanda tangan lewat metode ini begitu
     * peristiwa Registered terjadi. Tautan hanya bekerja bila surelnya
     * dibuka di peramban yang sama dengan tempat mendaftar; surel kerja
     * sering dibuka di ponsel lain atau di peramban dalaman sebuah
     * aplikasi, dan sesi di sana kosong.
     *
     * Dibajak di sini, bukan dengan mematikan pendengarnya: alur bawaan
     * tetap utuh — termasuk pada pengiriman ulang — dan tidak ada jalur
     * yang diam-diam masih mengirim tautan lama.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new \App\Notifications\KodeVerifikasiEmail($this->buatKodeVerifikasi()));
    }

    protected $fillable = [
        'name', 'email', 'password',
        // peran terpadu
        'is_admin', 'lms_role', 'audit_role', 'ohse_role', 'energi_role', 'meranti_role', 'propertia_role', 'crocolie_role', 'statistik_role', 'mohis_role', 'company_id',
        // profil (dulu tabel 'profiles')
        'avatar', 'employee_id', 'position', 'department', 'phone', 'active',
        'whatsapp', 'bio', 'tema',
    ];

    // Kode verifikasi tidak pernah ikut terserialisasi — ia rahasia
    // sekali pakai, dan halaman Inertia mengirim seluruh prop ke peramban.
    /* Rahasia dan kode pemulihan dua faktor TIDAK PERNAH ikut
       terserialisasi. Halaman Inertia mengirim seluruh prop ke peramban,
       dan satu $request->user() yang lolos ke prop membocorkan rahasia
       yang membuat lapisan keduanya tidak berarti apa-apa — tanpa gejala
       apa pun, karena situsnya tetap bekerja persis sama. */
    protected $hidden = [
        'password', 'remember_token', 'kode_verifikasi',
        'dua_faktor_rahasia', 'dua_faktor_pemulihan',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at'  => 'datetime',
            'kode_verifikasi_at' => 'datetime',
            'masuk_terakhir_at'  => 'datetime',

            /* Akun demo (Update 52): kapan akun ini berhenti dapat masuk.
               Sengaja TIDAK ikut $fillable — hanya App\Support\Demo\AkunDemo
               yang memasang dan menggesernya. */
            'demo_berakhir_at'   => 'datetime',

            /* Sengaja TIDAK ikut $fillable. Penandanya hanya boleh
               dipasang oleh rute penyelesaian tur, bukan ikut terbawa
               pembaruan profil mana pun — akun yang belum pernah
               melihat pengenalannya tidak boleh diam-diam terhitung
               sudah. */
            'tur_selesai_pada'  => 'datetime',
            'password'          => 'hashed',

            /* Tersandi di basis data. Cadangan yang bocor tidak boleh
               memberi siapa pun kemampuan membuat kode yang sah. */
            'dua_faktor_rahasia'   => 'encrypted',
            'dua_faktor_pemulihan' => 'encrypted:array',
            'dua_faktor_aktif_at'  => 'datetime',

            /* Perisai (Update 88): sengaja TIDAK ikut $fillable — hanya
               App\Support\Perisai\Karantina yang memasang dan melepasnya. */
            'karantina_at'         => 'datetime',
            'karantina_sebelum'    => 'array',
            'is_admin'          => 'boolean',
            'active'            => 'boolean',
        ];
    }

    // Helper peran
    public function isAdmin(): bool   { return (bool) $this->is_admin; }

    /** Superadmin: admin yang alamatnya ada di App\Support\Superadmin. */
    public function isSuperadmin(): bool { return \App\Support\Superadmin::adalah($this); }
    public function isTrainer(): bool { return $this->lms_role === 'trainer'; }
    public function isKtt(): bool     { return $this->lms_role === 'ktt'; }

    /** Peran modul Manajemen Energi & Karbon (kolom energi_role). */
    public const PERAN_ENERGI = [
        'operator'       => 'Operator lapangan — input data aktivitas',
        'verifikator'    => 'Verifikator site — memverifikasi data harian',
        'manajer_energi' => 'Manajer Energi — program, audit, laporan ESDM',
        'petugas_grk'    => 'Petugas GRK / HSE — registri faktor & inventarisasi GRK',
        'keuangan'       => 'Keuangan / Sustainability — PSPK 2, biaya energi',
        'bod'            => 'BOD / Direksi — dasbor kontrol & persetujuan target',
        'auditor_tamu'   => 'Auditor/verifikator eksternal — baca saja',
    ];

    /**
     * Peran aplikasi MERANTI (kolom meranti_role) — empat peran yang sama
     * dengan MERANTI versi Google Apps Script. Kosong = bawaan: lihat dan
     * tambah data, setara Crew, seperti isian lapangan di modul lain.
     */
    public const PERAN_MERANTI = [
        'data_master' => 'Data Master — penuh, kelola data master, peran, log, impor',
        'emc'         => 'EMC — lihat, tambah, ubah, hapus',
        'crew'        => 'Crew — lihat dan tambah data',
        'manager'     => 'Manager — lihat saja',
    ];

    /**
     * Peran aplikasi PROPERTIA (kolom propertia_role). Hak tiap peran
     * ditulis di App\Support\Propertia\Katalog::HAK_PERAN. Kosong =
     * bawaan: lihat dan tambah data.
     */
    public const PERAN_PROPERTIA = [
        'pengelola' => 'Pengelola — penuh, data master, peran, dan log',
        'staf'      => 'Staf (admin, marketing, legal, keuangan) — lihat, tambah, ubah, hapus',
        'lapangan'  => 'Lapangan (supervisor, kepala tukang) — lihat dan tambah data',
        'pemantau'  => 'Pemantau (direksi, owner) — lihat saja',
    ];

    /**
     * Peran aplikasi Crocolie Garage (kolom crocolie_role). Hak tiap
     * peran ditulis di App\Support\Crocolie\Katalog::HAK_PERAN.
     */
    public const PERAN_CROCOLIE = [
        'pemilik'  => 'Pemilik — penuh, voucher, kategori, peran, dan log',
        'admin'    => 'Admin toko — lihat, tambah, ubah, hapus',
        'kemas'    => 'Tim kemas — lihat, tambah, dan memajukan pesanan',
        'pemantau' => 'Pemantau — lihat saja',
    ];

    /**
     * Peran aplikasi OHSEC Statistik (kolom statistik_role). Hak tiap
     * peran ditulis di App\Support\Statistik\Katalog::HAK_PERAN. Kosong =
     * bawaan: lihat dan input draf (jam kerja, absensi sakit, KAPTK).
     */
    public const PERAN_STATISTIK = [
        'ktt'      => 'KTT / PJO — menyetujui jam kerja, mengunci periode, mengesahkan laporan, membuka kunci',
        'hse'      => 'HSE Manager / Officer — verifikasi, kunci lunak, data master, nomor bukti lapor',
        'dokter'   => 'Dokter perusahaan — data medis, PAK, penggabungan spell sakit',
        'admin'    => 'Admin site / timekeeper — input dan ubah data harian',
        'pemantau' => 'Pemantau (direksi, auditor, Inspektur Tambang) — lihat saja',
    ];

    /**
     * Peran aplikasi MOHIS (kolom mohis_role). Hak tiap peran ditulis di
     * App\Support\Mohis\Katalog::HAK_PERAN. Kosong = tidak ada akses sama
     * sekali: rekam kesehatan tidak terbuka untuk peran bawaan. Peran
     * dokter dan paramedis hanya diberikan administrator sistem.
     */
    public const PERAN_MOHIS = [
        'dokter'    => 'Dokter perusahaan — rekam klinis, tanda tangan kelayakan, penetapan PAK, setelan klinis',
        'paramedis' => 'Paramedis / perawat — input & impor MCU, rekam klinis, antrean tindak lanjut',
        'hse'       => 'HSE — surveilans pajanan, status kelayakan, dasbor agregat',
        'hr'        => 'HR — status kelayakan dan pembatasan kerja non-medis saja',
        'eksekutif' => 'Manajemen — dasbor agregat tersupresi saja',
        'pengelola' => 'Pengelola modul — register pekerja, peran non-klinis, log, setelan non-klinis',
    ];

    /** Daftar peran sebuah aplikasi berkatalog (propertia, crocolie, statistik, mohis). */
    public static function peranAplikasi(string $aplikasi): array
    {
        return match ($aplikasi) {
            'propertia' => self::PERAN_PROPERTIA,
            'crocolie' => self::PERAN_CROCOLIE,
            'statistik' => self::PERAN_STATISTIK,
            'mohis' => self::PERAN_MOHIS,
            default => [],
        };
    }

    /**
     * Tim OHSE — satu-satunya yang memutuskan di modul Authority.
     *
     * Dipisah dari isKtt(): rantai paraf kartu masuk dan MCU sengaja
     * berhenti di OHSE saja, bukan di setiap penanda tangan dokumen.
     */
    public function isOhse(): bool    { return $this->ohse_role === 'ohse'; }

    /**
     * Paramedis — yang membaca hasil pemeriksaan, bukan yang memutuskan.
     *
     * Menumpang pada kolom yang sama dengan isOhse(), sehingga keduanya
     * saling meniadakan. Itu disengaja: tahap paramedis ada supaya yang
     * membaca hasil pemeriksaan bukan orang yang memutuskan
     * kelayakannya, dan satu orang yang memegang kedua peran dapat
     * memaraf tahap paramedis lalu menyetujui pengajuannya sendiri
     * sebagai OHSE.
     */
    public function isParamedis(): bool { return $this->ohse_role === 'paramedis'; }

    /* ═══════════ peran audit SMKP (porting Aurorasys) ═══════════
     *
     * Kolom `audit_role` yang sudah ada dipakai ulang, tidak ditambah
     * kolom baru: 'auditor' membuka penyuntingan audit, nilai lain —
     * 'company' ("Perusahaan" di Admin → Pengguna) maupun kosong — berarti
     * auditi: membaca audit perusahaannya, mengunggah bukti, dan
     * menyampaikan tindak lanjut temuan.
     *
     * Pengguna lama dipetakan sekali lewat migrasi
     * 2026_11_07_000003_pindah_data_smkp_aurorasys, agar yang sebelumnya
     * dapat menyunting SMKP tidak terkunci. */

    public const ROLE_AUDITOR = 'auditor';
    public const ROLE_AUDITI  = 'company';

    /** Label peran untuk tampilan; kuncinya yang disimpan. */
    public const ROLES = [
        self::ROLE_AUDITOR => 'Auditor',
        self::ROLE_AUDITI  => 'Auditi (unggah bukti & tindak lanjut)',
    ];

    /**
     * Akun auditi aktif paling banyak per perusahaan (IUP/PJP); akun nonaktif
     * tidak dihitung (Aurorasys). Yang dihitung hanya akun yang DITETAPKAN
     * auditi (`audit_role` = ROLE_AUDITI) — akun EQOHSEE tanpa peran audit
     * adalah pengguna modul lain, bukan wakil auditi, dan tidak menerima
     * pengingat tindak lanjut.
     */
    public const MAKS_AUDITI = 2;

    /** @var array{untuk:string,isi:array<int>}|null */
    private ?array $jangkauanMemo = null;

    /** Auditi: melihat data perusahaannya dan menyampaikan tindak lanjut temuan. */
    public function isAuditi(): bool
    {
        return !$this->bisaAudit();
    }

    /** Boleh mengisi dan mengubah audit SMKP — administrator atau auditor. */
    public function bisaAudit(): bool
    {
        return $this->isAdmin() || $this->audit_role === self::ROLE_AUDITOR;
    }

    public function labelPeran(): string
    {
        if ($this->isAdmin()) return 'Administrator';

        return $this->audit_role === self::ROLE_AUDITOR ? self::ROLES[self::ROLE_AUDITOR] : 'Auditi';
    }

    /**
     * Perusahaan yang terjangkau pengguna ini pada modul audit SMKP.
     *
     * null berarti seluruh perusahaan: administrator yang tidak sedang
     * melihat satu perusahaan (App\Support\Perusahaan::terpilih). Selain
     * itu: perusahaan penempatannya sendiri beserta perusahaan yang
     * `parent_id`-nya menunjuk ke sana — pemegang IUP menjangkau audit
     * PJP yang bekerja di wilayah izinnya, PJP hanya dirinya sendiri.
     * Administrator yang sedang melihat satu perusahaan dibatasi persis
     * seperti pengguna perusahaan itu. Tanpa penempatan, tidak ada yang
     * terjangkau — lebih baik daftar kosong yang jelas sebabnya daripada
     * data perusahaan lain yang ikut terbaca.
     *
     * @return array<int>|null
     */
    public function jangkauan(): ?array
    {
        $milik = $this->isAdmin() ? \App\Support\Perusahaan::terpilih($this) : (int) $this->company_id;
        if ($this->isAdmin() && $milik === null) return null;
        // Auditor luar tanpa perusahaan sendiri: hanya perusahaan yang ditugaskan kepadanya.
        if (!$milik) return $this->isAdmin() ? [] : \App\Support\AturanAksesAudit::tambahan($this);

        // Diingat per objek pengguna (sekali per permintaan), dan ikut
        // berganti bila penempatan/pilihannya berubah.
        $tambah = $this->isAdmin() ? [] : \App\Support\AturanAksesAudit::tambahan($this);
        $kunci = ($this->isAdmin() ? 'lihat:' : 'milik:').$milik.':'.implode(',', $tambah);
        if (($this->jangkauanMemo['untuk'] ?? null) !== $kunci) {
            $this->jangkauanMemo = [
                'untuk' => $kunci,
                'isi'   => array_values(array_unique(array_merge(
                    [$milik],
                    Company::withoutGlobalScopes()->where('parent_id', $milik)->pluck('id')->map(fn ($id) => (int) $id)->all(),
                    // Aturan Akses Audit (port DBEST): perusahaan tempat akun ini ditugaskan.
                    $tambah,
                ))),
            ];
        }

        return $this->jangkauanMemo['isi'];
    }

    /** Apakah perusahaan tertentu berada dalam jangkauan pengguna. */
    public function menjangkau(?int $companyId): bool
    {
        $j = $this->jangkauan();

        return $j === null || ($companyId !== null && in_array($companyId, $j, true));
    }

    // Relasi
    public function company(): BelongsTo     { return $this->belongsTo(Company::class); }
    public function enrollments(): HasMany   { return $this->hasMany(Enrollment::class); }
    public function certificates(): HasMany  { return $this->hasMany(Certificate::class); }
    public function quizAttempts(): HasMany  { return $this->hasMany(QuizAttempt::class); }
    public function moduleCompletions(): HasMany { return $this->hasMany(ModuleCompletion::class); }
}
