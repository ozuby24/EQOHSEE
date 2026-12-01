<?php

namespace App\Support\Anggota;

use App\Models\Anggota\{Kupon, Langganan};
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Mesin konversi Bronze → berbayar (PASANG Update 33).
 *
 * Dua kelompok pengguna gratis butuh dorongan yang berbeda, dan memberi
 * keduanya pesan yang sama membuang tayangan:
 *
 *  - belum pernah uji coba → dorongan termurah adalah uji coba (Silver
 *    7 hari sejak Update 35, tanpa pembayaran). Pop-up pembuka menjagokan itu.
 *  - uji coba sudah habis TANPA membayar → mereka sudah merasakan
 *    produknya dan memutuskan tidak (atau belum) membayar harga penuh.
 *    Mereka mendapat penawaran lanjut personal: kupon satu workspace,
 *    diskon untuk pembayaran pertama, berlaku beberapa hari. Yang
 *    membayar sebelum uji coba habis tidak pernah menerimanya — diskon
 *    tidak diberikan kepada yang sudah bersedia membayar penuh.
 *
 * Penawaran tampil di surel "uji coba berakhir", pop-up pembuka, chip di
 * bilah atas, halaman Harga & Langganan, dan terpasang sendiri di checkout.
 */
final class Konversi
{
    /** Terbitkan — sekali per workspace — penawaran lanjut saat uji coba berakhir tanpa pembayaran. */
    public static function tawarkanLanjut(Langganan $l): ?Kupon
    {
        $persen = (int) config('anggota.lanjut_persen', 25);
        $hari = (int) config('anggota.lanjut_hari', 7);
        $c = $l->company;
        if ($persen <= 0 || $hari <= 0 || ! $c || $c->demo || ! Hak::cloud()) return null;

        // Sekali per workspace: penawaran yang pernah terbit tidak diterbitkan ulang.
        $ada = Kupon::query()->where('company_id', $c->id)->where('asal', Kupon::ASAL_LANJUT)->latest('id')->first();
        if ($ada) return $ada;

        return Kupon::create([
            'kode' => self::kodeBaru(), 'jenis' => Kupon::PERSEN, 'nilai' => min(90, $persen),
            'paket' => null, 'siklus' => null, 'maks_pakai' => 1, 'maks_per_workspace' => 1,
            'mulai' => today(), 'berakhir' => today()->addDays($hari - 1),
            'aktif' => true, 'catatan' => 'Penawaran lanjut sesudah uji coba',
            'company_id' => $c->id, 'asal' => Kupon::ASAL_LANJUT,
        ]);
    }

    /**
     * Penawaran yang sedang berlaku untuk akun ini — hanya pemilik workspace
     * yang tidak sedang berlangganan (atau uji coba).
     *
     * @return array{kode:string, label:string, berakhir:?string, sisaHari:int, paket:string, tautan:string, tautanGold:string}|null
     */
    public static function penawaran(?User $u): ?array
    {
        if (! $u || $u->isAdmin() || ! Hak::cloud() || ! Workspace::pemilik($u)) return null;
        $c = $u->company;
        if (Langganan::hidupUntuk($c->id)) return null;

        $k = Kupon::penawaranUntuk($c);
        if (! $k) return null;

        return [
            'kode'     => $k->kode,
            'label'    => $k->label(),
            'berakhir' => $k->berakhir?->toDateString(),
            'sisaHari' => $k->berakhir ? max(0, (int) today()->diffInDays($k->berakhir, false)) + 1 : 0,
            /* Lanjut paket yang dicoba (Silver sejak Update 35); Gold sebagai naik kelas. */
            'paket'      => Workspace::ujiCoba()['nama'],
            'tautan'     => route('harga.checkout', ['paket' => strtolower(Workspace::paketUjiCoba()), 'kupon' => $k->kode]),
            'tautanGold' => route('harga.checkout', ['paket' => 'gold', 'kupon' => $k->kode]),
        ];
    }

    /**
     * Akun ini dapat memulai uji coba sekarang: belum pernah, dan belum
     * berada di workspace (uji coba lahir dari "Buat workspace"). Anggota
     * workspace orang lain tidak ditawari tombol yang hanya berujung galat.
     */
    public static function bisaUjiCoba(?User $u): bool
    {
        if (! $u || $u->isAdmin() || ! Hak::cloud()) return false;

        return (! $u->company || $u->company->demo) && ! Workspace::pernahUjiCoba($u);
    }

    private static function kodeBaru(): string
    {
        do {
            $kode = 'LANJUT-'.strtoupper(Str::random(6));
        } while (Kupon::query()->where('kode', $kode)->exists() || preg_match('/[^A-Z0-9-]/', $kode));

        return $kode;
    }
}
