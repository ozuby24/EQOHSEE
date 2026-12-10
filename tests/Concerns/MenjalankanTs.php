<?php

namespace Tests\Concerns;

/**
 * Menjalankan berkas TypeScript layar dengan node sungguhan.
 *
 * Aturan yang ditulis dua kali (satu di PHP yang menagih, satu di
 * TypeScript yang menampilkan) hanya terjaga bila keduanya dijalankan lalu
 * dibandingkan. Rumus yang dibaca ulang oleh uji adalah rumus yang diuji
 * terhadap dirinya sendiri.
 *
 * Node 22.6 ke atas membuang tipe TypeScript sendiri
 * (`--experimental-strip-types`), jadi berkas aslinya yang dijalankan, bukan
 * salinan yang tipenya dihapus dengan ekspresi reguler. Berkas modul
 * disalin ke folder sementara dengan impor tanpa ekstensi ditulis ulang
 * menjadi `.ts`, karena ESM node menolak impor tanpa ekstensi. Berkas di
 * `resources/js` tidak diubah.
 */
trait MenjalankanTs
{
    /**
     * @param string       $badan isi skrip. Boleh mengimpor `./<modul>.ts`; harus mencetak satu baris JSON terakhir.
     * @param list<string> $modul nama berkas (tanpa .ts) di resources/js yang ikut disalin
     * @return array<mixed>       JSON yang dicetak skrip
     */
    protected function jalankanTs(string $badan, array $modul): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));

        if ($node === '') $this->markTestSkipped('node tidak tersedia di mesin ini.');

        $versi = trim((string) shell_exec(escapeshellarg($node).' -p "process.versions.node" 2>/dev/null'));

        if (version_compare($versi, '22.6.0', '<')) {
            $this->markTestSkipped("node {$versi} belum dapat membuang tipe TypeScript (perlu 22.6 ke atas).");
        }

        $dir = sys_get_temp_dir().'/ts-'.bin2hex(random_bytes(6));
        mkdir($dir, 0700, true);

        try {
            file_put_contents($dir.'/package.json', '{"type":"module"}');

            foreach ($modul as $nama) {
                $ts = (string) file_get_contents(resource_path("js/{$nama}.ts"));
                $ts = (string) preg_replace('#from\s+(["\'])\./([A-Za-z0-9_]+)\1#', 'from $1./$2.ts$1', $ts);

                file_put_contents("{$dir}/{$nama}.ts", $ts);
            }

            file_put_contents($dir.'/uji.ts', $badan);

            $keluar = (string) shell_exec(
                'cd '.escapeshellarg($dir).' && NODE_NO_WARNINGS=1 '.escapeshellarg($node)
                .' --experimental-strip-types uji.ts 2>&1'
            );
        } finally {
            foreach (glob($dir.'/*') ?: [] as $berkas) @unlink($berkas);
            @rmdir($dir);
        }

        $baris = array_values(array_filter(array_map('trim', explode("\n", $keluar))));
        $hasil = json_decode((string) end($baris), true);

        $this->assertIsArray($hasil, "Skrip TypeScript tidak mencetak JSON:\n{$keluar}");

        return $hasil;
    }
}
