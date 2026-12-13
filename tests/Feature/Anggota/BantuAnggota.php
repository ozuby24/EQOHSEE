<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota\{Langganan, LanggananModul, Paket, Tambahan};
use App\Models\Company;
use App\Models\User;
use App\Support\Anggota\{AksesPaket, Hak};

/** Pembantu bersama uji membership Cloud. */
trait BantuAnggota
{
    protected Company $demo;

    protected function siapkanCloud(): void
    {
        config(['anggota.mode' => 'cloud', 'anggota.gerbang' => 'manual', 'anggota.iklan.pembuka_modul' => true]);
        $this->artisan('anggota:paket')->assertSuccessful();
        $this->demo = Company::create(['name' => 'PT DEMO', 'code' => 'DEMO', 'demo' => true]);
        Hak::lupakan();
    }

    /** Pengguna Bronze di perusahaan demo yang sudah menyelesaikan tur sambutan. */
    protected function bronze(bool $turSelesai = true): User
    {
        $u = User::factory()->create(['company_id' => $this->demo->id, 'email_verified_at' => now()]);
        $u->forceFill(['tur_selesai_pada' => $turSelesai ? now() : null])->save();

        return $u;
    }

    /** Paket gratis: buka modul seolah sudah menonton iklannya (Update 56). Bawaan: Audit SMKP. */
    protected function bukaDenganIklan(User $u, string ...$kunci): User
    {
        foreach ($kunci ?: ['audit.smkp'] as $k) AksesPaket::buka($u, $k);

        return $u;
    }

    protected function admin(): User
    {
        return User::factory()->create(['company_id' => $this->demo->id, 'is_admin' => true, 'email_verified_at' => now()]);
    }

    /** Workspace dengan langganan paket tertentu; pemiliknya dikembalikan. */
    protected function pelanggan(string $paket, string $status = Langganan::AKTIF, array $modul = ['audit.smkp'], array $tambahan = [], string $siklus = 'bulanan'): User
    {
        static $n = 0;
        $n++;

        $c = Company::create(['name' => "PT Pelanggan {$n}", 'code' => "PL{$n}", 'demo' => false]);
        $u = User::factory()->create(['company_id' => $c->id, 'email_verified_at' => now()]);
        $c->forceFill(['pemilik_user_id' => $u->id])->save();

        $l = Langganan::create([
            'company_id' => $c->id, 'paket_id' => Paket::kode($paket)->id, 'siklus' => $siklus, 'status' => $status,
            'mulai' => today()->subDays(18), 'berakhir' => today()->addDays(12),
            'tenggang_sampai' => $status === Langganan::TENGGANG ? today()->addDays(3) : null,
            'terbatas_sampai' => $status === Langganan::TERBATAS ? today()->addDays(20) : null,
            'perpanjang_otomatis' => true,
        ]);
        foreach ($modul as $m) {
            LanggananModul::create(['langganan_id' => $l->id, 'modul' => $m, 'sumber' => 'pilihan', 'mulai' => today()->subDays(18)]);
        }
        foreach ($tambahan as $t) {
            Tambahan::create(['langganan_id' => $l->id, 'kode' => $t, 'jumlah' => 1, 'harga_satuan' => 999000, 'mulai' => today()->subDays(5)]);
        }
        Hak::lupakan();

        return $u;
    }
}
