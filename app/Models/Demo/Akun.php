<?php

namespace App\Models\Demo;

use App\Models\{Company, User};
use Illuminate\Database\Eloquent\Model;

/**
 * Satu pendaftar akun demo beserta data prospeknya (PASANG Update 52).
 *
 * Akun dan sandbox-nya sementara; baris ini tidak. Sesudah `demo:rapikan`
 * membuang sandbox, user_id dan company_id menjadi null dan data prospek
 * tetap dapat dibaca di Admin → Akun Demo.
 */
class Akun extends Model
{
    protected $table = 'demo_akun';

    public const CONTOH_DIMUAT = 'dimuat';
    public const CONTOH_GAGAL  = 'gagal';
    public const CONTOH_MATI   = 'mati';

    protected $fillable = [
        'tautan_id', 'user_id', 'company_id',
        'nama_perusahaan', 'bidang_usaha', 'nama_pic', 'jabatan', 'email', 'kontak',
        'modul_diminati', 'kebutuhan', 'berakhir_pada', 'status_contoh',
    ];

    protected function casts(): array
    {
        return [
            'modul_diminati'     => 'array',
            'berakhir_pada'      => 'datetime',
            'dinonaktifkan_pada' => 'datetime',
            'dibersihkan_pada'   => 'datetime',
        ];
    }

    public function user()    { return $this->belongsTo(User::class); }
    public function company() { return $this->belongsTo(Company::class)->withoutGlobalScopes(); }
    public function tautan()  { return $this->belongsTo(Tautan::class, 'tautan_id'); }

    /** aktif | berakhir | dibersihkan */
    public function status(): string
    {
        return match (true) {
            (bool) $this->dibersihkan_pada => 'dibersihkan',
            $this->berakhir_pada->isPast() => 'berakhir',
            default => 'aktif',
        };
    }
}
