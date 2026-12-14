<?php

namespace App\Support;

use App\Models\Komite\{Anggota, Hadir, Keputusan, Masukan, P5m, P5mHadir, Rapat, Topik};
use App\Models\TindakLanjut;
use App\Support\Komite\Katalog;

/**
 * Data contoh Komite KP & P5M (Update 63).
 *
 * Keadaan yang perlu diperiksa tampilannya: susunan komite dengan satu
 * anggota yang masa jabatannya sudah berakhir; satu rapat disahkan
 * dengan keputusan selesai dan satu terlambat; satu rapat menunggu
 * pengesahan; rapat bulan depan yang masih dijadwalkan; dan beberapa
 * P5M dua regu manual, satu berisi bahaya yang perlu tindakan.
 */
trait ContohKomite
{
    private function komite(): int
    {
        $n = 0;
        $u1 = $this->pengaju?->id ?? $this->peninjau?->id;
        $u2 = $this->peninjau?->id ?? $u1;
        $kini = now();
        $mulai = $kini->copy()->subYear()->startOfYear();

        foreach ([
            ['KTT (Ketua)', 'ketua', 'manajemen', 'Kepala Teknik Tambang', $u2, null],
            ['Sekretaris Komite', 'sekretaris', 'manajemen', 'Supervisor HSE', $u1, null],
            ['Wakil Pekerja Pit 2', 'anggota', 'pekerja', 'Operator', null, null],
            ['Wakil Pekerja Workshop', 'anggota', 'pekerja', 'Mekanik', null, null],
            ['Dept Head Mining', 'anggota', 'manajemen', 'Dept Head', null, null],
            ['Wakil Pekerja Lama', 'anggota', 'pekerja', 'Operator', null, $kini->copy()->subMonths(2)],
        ] as [$nama, $peran, $unsur, $jabatan, $user, $selesai]) {
            $this->baru(Anggota::class, [
                'nama' => $nama, 'peran' => $peran, 'unsur' => $unsur, 'jabatan' => $jabatan, 'user_id' => $user,
                'mulai' => $mulai->toDateString(), 'selesai' => $selesai?->toDateString(), 'nomor_sk' => 'SK/KKP/'.$mulai->year.'/01',
            ]);
            $n++;
        }
        $aktif = Anggota::withoutGlobalScopes()->where('company_id', $this->c->id)->whereNull('selesai')->get();

        $rapat = function (string $kode, \Illuminate\Support\Carbon $tgl, string $status, ?string $pembahasan) use ($u1, $u2) {
            return $this->baru(Rapat::class, [
                'user_id' => $u1, 'kode' => $kode, 'jenis' => 'rutin', 'rencana_tanggal' => $tgl->toDateString(),
                'tanggal' => $status === Rapat::DIJADWALKAN ? null : $tgl->toDateString(), 'tempat' => 'Ruang rapat site',
                'agenda' => Katalog::AGENDA_BAWAAN, 'pembahasan' => $pembahasan, 'status' => $status,
                'notulis_id' => $status === Rapat::DIJADWALKAN ? null : $u1,
                'diajukan_pada' => in_array($status, [Rapat::MENUNGGU, Rapat::DISAHKAN], true) ? $tgl->copy()->addDay() : null,
                'disahkan_oleh' => $status === Rapat::DISAHKAN ? $u2 : null,
                'disahkan_pada' => $status === Rapat::DISAHKAN ? $tgl->copy()->addDays(2) : null,
            ]);
        };

        $tahun = $kini->year;
        $r1 = $rapat("RPT/{$tahun}/001", $kini->copy()->subMonths(2)->day(10), Rapat::DISAHKAN,
            "Kinerja K3: dua nearmiss di jalan angkut, keduanya terkait jarak beriring.\nP5M: kepatuhan regu malam turun karena pergantian pengawas.");
        $r2 = $rapat("RPT/{$tahun}/002", $kini->copy()->subMonth()->day(10), Rapat::MENUNGGU,
            "Tinjauan keputusan lalu: rambu jarak beriring sudah terpasang.\nUsulan pekerja: tambah lampu di area parkir unit.");
        $rapat("RPT/{$tahun}/003", $kini->copy()->addMonth()->day(10), Rapat::DIJADWALKAN, null);
        $n += 3;

        foreach ([$r1, $r2] as $r) {
            foreach ($aktif as $i => $a) {
                $this->baru(Hadir::class, ['rapat_id' => $r->id, 'anggota_id' => $a->id, 'nama' => $a->nama, 'hadir' => $i < 4]);
                $n++;
            }
        }

        foreach ([
            [$r1, 'Pasang rambu jarak beriring 50 m di jalan angkut utama', 'Dept Head Mining', $kini->copy()->subMonth(), 'selesai'],
            [$r1, 'Pelatihan ulang defensive driving untuk operator DT', 'Supervisor HSE', $kini->copy()->subDays(5), 'berjalan'],
            [$r2, 'Tambah lampu penerangan area parkir unit', 'Supervisor Plant', $kini->copy()->addDays(20), 'rencana'],
        ] as [$r, $uraian, $pic, $target, $status]) {
            $k = $this->baru(Keputusan::class, ['rapat_id' => $r->id, 'uraian' => $uraian, 'pic' => $pic, 'target' => $target->toDateString()]);
            $tl = $this->baru(TindakLanjut::class, [
                'user_id' => $u1, 'sumber_type' => Keputusan::class, 'sumber_id' => $k->id, 'modul' => Katalog::MODUL,
                'judul' => 'Keputusan rapat '.$r->kode.': '.$uraian, 'kategori' => 'Keputusan rapat komite', 'prioritas' => 'sedang',
                'status' => $status, 'penanggung_jawab' => $pic, 'target_selesai' => $target->toDateString(), 'uraian' => $uraian,
                'selesai_pada' => $status === 'selesai' ? $target->toDateString() : null,
            ]);
            $k->update(['tindak_lanjut_id' => $tl->id]);
            $n += 2;
        }

        $topik = $this->baru(Topik::class, [
            'judul' => 'Jarak beriring 50 m di jalan angkut', 'isi' => "Jaga jarak minimal 50 m dari unit di depan.\nKurangi kecepatan saat jalan basah.",
            'bulan' => null, 'aktif' => true,
        ]);
        $n++;

        $urut = 0;
        foreach ([
            [3, 'Regu A Pit 2', 'siang', $topik, ['Andi', 'Budi', 'Cahyo', 'Dedi', 'Eko'], [true, true, true, false, true], [['Retakan kecil di tepi jenjang dekat front loading', 'bahaya', true]]],
            [2, 'Regu A Pit 2', 'siang', null, ['Andi', 'Budi', 'Cahyo', 'Dedi', 'Eko'], [true, true, true, true, true], []],
            [2, 'Regu B Workshop', 'malam', null, ['Fajar', 'Gilang', 'Hadi'], [true, true, true], [['Usul tambah kipas di bay las', 'usulan', false]]],
            [1, 'Regu B Workshop', 'malam', $topik, ['Fajar', 'Gilang', 'Hadi'], [true, false, true], []],
        ] as [$mundur, $regu, $shift, $tp, $nama, $hadir, $masukan]) {
            $urut++;
            $tgl = $kini->copy()->subDays($mundur);
            $p = $this->baru(P5m::class, [
                'user_id' => $u1, 'kode' => sprintf('P5M/%d/%04d', $tgl->year, $urut), 'tanggal' => $tgl->toDateString(), 'shift' => $shift,
                'regu_nama' => $regu, 'lokasi' => str_contains($regu, 'Pit') ? 'Pit 2' : 'Workshop',
                'topik_id' => $tp?->id, 'topik' => $tp?->judul ?? (Katalog::topikBulan($tgl->month)[0] ?? 'Keselamatan kerja harian'),
                'jumlah_hadir' => count(array_filter($hadir)), 'jumlah_regu' => count($nama),
            ]);
            $n++;
            foreach ($nama as $i => $nm) {
                $this->baru(P5mHadir::class, ['p5m_id' => $p->id, 'nama' => $nm, 'hadir' => $hadir[$i]]);
                $n++;
            }
            foreach ($masukan as [$uraian, $jenis, $perlu]) {
                $m = $this->baru(Masukan::class, ['p5m_id' => $p->id, 'uraian' => $uraian, 'jenis' => $jenis, 'perlu_tindakan' => $perlu]);
                $n++;
                if ($perlu) {
                    $tl = $this->baru(TindakLanjut::class, [
                        'user_id' => $u1, 'sumber_type' => Masukan::class, 'sumber_id' => $m->id, 'modul' => Katalog::MODUL,
                        'judul' => 'Masukan P5M '.$p->kode.': '.$uraian, 'kategori' => 'Masukan P5M', 'prioritas' => 'tinggi',
                        'status' => 'rencana', 'penanggung_jawab' => $regu, 'target_selesai' => $kini->copy()->addDays(2)->toDateString(), 'uraian' => $uraian,
                    ]);
                    $m->update(['tindak_lanjut_id' => $tl->id]);
                    $n++;
                }
            }
        }

        return $n;
    }
}
