<?php

namespace App\Models;

use App\Support\BerkasUnggah;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu berkas bukti kelengkapan untuk satu butir kriteria audit. Tidak
 * bercakupan sendiri: selalu dibaca lewat audit induknya, yang membawa
 * batas perusahaan pengguna.
 */
class SmkpBukti extends Model
{
    protected $table = 'smkp_bukti';

    /** Folder berkas di disk privat 'local'; satu folder per audit. */
    public const FOLDER = 'bukti-audit';

    public const MENUNGGU = 'menunggu';
    public const DITERIMA = 'diterima';
    public const DITOLAK  = 'ditolak';

    public const STATUS = [
        self::MENUNGGU => 'Menunggu verifikasi',
        self::DITERIMA => 'Diterima',
        self::DITOLAK  => 'Perlu perbaikan',
    ];

    protected $fillable = [
        'audit_id', 'kode', 'user_id', 'path', 'nama', 'mime', 'ukuran', 'keterangan',
        'status', 'catatan', 'diverifikasi_oleh', 'diverifikasi_pada',
        'dokumen', 'tautan', 'pakai', 'sidik',
    ];

    /** Jenis berkas yang tampil sebagai gambar (miniatur & pratinjau). */
    public const GAMBAR = ['image/jpeg', 'image/png', 'image/webp'];

    /** Tautan bukti yang diterima: Google Drive & Google Docs saja (port DBEST #41). */
    public const HOST_TAUTAN = ['drive.google.com', 'docs.google.com'];

    /** Kunci asing bertipe bilangan: pencocokan audit & pengunggah memakai perbandingan ketat. */
    protected function casts(): array
    {
        return [
            'audit_id' => 'integer', 'user_id' => 'integer', 'diverifikasi_oleh' => 'integer',
            'ukuran' => 'integer', 'diverifikasi_pada' => 'datetime', 'pakai' => 'array',
        ];
    }

    public function audit(): BelongsTo
    {
        return $this->belongsTo(SmkpAudit::class, 'audit_id');
    }

    public function pengunggah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function verifikator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diverifikasi_oleh');
    }

    public static function folder(int $auditId): string
    {
        return self::FOLDER.'/'.$auditId;
    }

    /** Berkas gambar (miniatur di daftar bukti). */
    public function gambar(): bool
    {
        return !$this->adalahTautan() && in_array($this->mime, self::GAMBAR, true);
    }

    /** Bukti berupa tautan Google Drive, bukan berkas tersimpan. */
    public function adalahTautan(): bool
    {
        return trim((string) $this->tautan) !== '';
    }

    /** Tautan https ke Google Drive/Docs tanpa kredensial, porta, atau karakter berbahaya. */
    public static function tautanSah(mixed $url): bool
    {
        $url = trim((string) $url);
        if ($url === '' || mb_strlen($url) > 1000 || preg_match('/[\s<>"\'\\\\\x00-\x1F\x7F]/u', $url)) return false;
        $p = parse_url($url);

        return is_array($p) && strtolower((string) ($p['scheme'] ?? '')) === 'https'
            && in_array(strtolower((string) ($p['host'] ?? '')), self::HOST_TAUTAN, true)
            && !isset($p['user']) && !isset($p['pass']) && !isset($p['port']);
    }

    /** Alamat pratinjau Google Drive untuk tautan berkas, folder, atau Google Docs ('' bila tidak dikenali). */
    public static function tautanPratinjau(mixed $url): string
    {
        if (!self::tautanSah($url)) return '';
        $p = parse_url(trim((string) $url));
        $host = strtolower((string) ($p['host'] ?? ''));
        $jalur = (string) ($p['path'] ?? '');
        $q = [];
        parse_str((string) ($p['query'] ?? ''), $q);
        $id = '[A-Za-z0-9_-]{10,200}';
        if ($host === 'docs.google.com') {
            return preg_match('~^/(document|spreadsheets|presentation)/(?:u/\d+/)?d/('.$id.')(?:/|$)~', $jalur, $m)
                ? 'https://docs.google.com/'.$m[1].'/d/'.$m[2].'/preview' : '';
        }
        if (preg_match('~^/file/(?:u/\d+/)?d/('.$id.')(?:/|$)~', $jalur, $m)) return 'https://drive.google.com/file/d/'.$m[1].'/preview';
        if (preg_match('~^/drive/(?:u/\d+/)?folders/('.$id.')(?:/|$)~', $jalur, $m)) return 'https://drive.google.com/embeddedfolderview?id='.$m[1].'#list';
        if (in_array($jalur, ['/open', '/uc'], true) && is_string($q['id'] ?? null) && preg_match('~^'.$id.'$~', $q['id'])) {
            return 'https://drive.google.com/file/d/'.$q['id'].'/preview';
        }

        return '';
    }

    /**
     * Pratinjau tanpa mengunduh: ['jenis' => gambar|pdf|drive, 'url'] atau null.
     * PDF & gambar dibuka dari server (?lihat=1), tautan lewat halaman pratinjau Drive.
     */
    public function pratinjau(string $alamatUnduh): ?array
    {
        if ($this->adalahTautan()) {
            $u = self::tautanPratinjau($this->tautan);

            return $u !== '' ? ['jenis' => 'drive', 'url' => $u] : null;
        }
        if (!in_array($this->mime, [...BerkasUnggah::PRATINJAU, BerkasUnggah::PDF], true)) return null;

        return ['jenis' => $this->gambar() ? 'gambar' : 'pdf', 'url' => $alamatUnduh.'?lihat=1'];
    }

    /**
     * Kunci "berkas yang sama persis" untuk menampilkan salinan sekali: sidik isi,
     * tautan, atau nama & ukuran berkas lama (tanpa akhiran salinan " (1)").
     */
    public function kunciSama(): ?string
    {
        $sidik = trim((string) $this->sidik);
        if ($sidik !== '') return 'sidik:'.$sidik;
        $tautan = trim((string) $this->tautan);
        if ($tautan !== '') return 'tautan:'.mb_strtolower(rtrim($tautan, '/'));
        $nama = mb_strtolower(trim((string) $this->nama));
        if ($nama === '' || (int) $this->ukuran <= 0) return null;

        return 'nama:'.preg_replace('/\s*\(\d{1,3}\)(?=\.[a-z0-9]{1,5}$)/u', '', $nama).'|'.(int) $this->ukuran;
    }
}
