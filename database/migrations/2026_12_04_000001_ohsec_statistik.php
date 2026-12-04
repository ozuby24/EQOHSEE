<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OHSEC Statistik — statistik keselamatan, kesehatan kerja, dan
 * compliance monitoring pertambangan (PRD/FSD MineSafe360).
 *
 * Yang DIMILIKI modul ini: eksposur jam kerja harian, penguncian periode,
 * lapisan statistik atas insiden, absensi sakit beserta spell-nya, PAK,
 * KAPTK, register MCU dan kompetensi, target RKAB, program leading, jejak
 * audit append-only, dan catatan eskalasi SLA.
 *
 * Yang TIDAK dimiliki: insiden, lima kriteria kecelakaan tambang,
 * investigasi SCAT/ICAM, dan CAPA — semuanya tetap di modul Investigasi
 * (inv_*). Modul ini membacanya. stat_kejadian dan stat_korban hanya
 * menambahkan apa yang dibutuhkan statistik — kategori piramida, hari
 * hilang, pembebanan cacat, biaya — tanpa menyalin kejadiannya.
 *
 * Kolom katalog (enam tabel pertama) ditulis sebagai salinan beku, sama
 * dengan PROPERTIA: s:n string(n), t text, i integer, b bigInteger,
 * d2 decimal(15,2), k decimal(10,7) koordinat, dt date.
 */
return new class extends Migration
{
    /** @return array<string, array<string, string>> */
    private function katalog(): array
    {
        return [
            'stat_perusahaan' => ['nama' => 's:150', 'kode' => 's:30', 'jenis' => 's:20', 'induk' => 's:150', 'no_izin' => 's:100',
                'berlaku_sampai' => 'dt', 'pjo' => 's:150', 'no_pengesahan' => 's:100', 'telepon' => 's:40', 'status' => 's:20', 'keterangan' => 't'],
            'stat_area' => ['kode' => 's:30', 'nama' => 's:150', 'site' => 's:100', 'kategori' => 's:40', 'lat' => 'k', 'lng' => 'k',
                'pic' => 's:150', 'status' => 's:20', 'keterangan' => 't'],
            'stat_target' => ['tahun' => 'i', 'perusahaan' => 's:150', 'fr_maks' => 'd2', 'sr_maks' => 'd2', 'jam_kerja' => 'b',
                'kecelakaan_maks' => 'i', 'anggaran_kp' => 'b', 'realisasi_kp' => 'b', 'keterangan' => 't'],
            'stat_program' => ['periode' => 'dt', 'perusahaan' => 's:150', 'jenis' => 's:60', 'rencana' => 'i', 'realisasi' => 'i', 'capaian' => 'i', 'keterangan' => 's:300'],
            'stat_mcu' => ['pekerja' => 's:150', 'nrp' => 's:40', 'perusahaan' => 's:150', 'jabatan' => 's:120', 'golongan' => 's:20', 'jenis' => 's:20',
                'tanggal' => 'dt', 'hasil' => 's:30', 'berlaku_sampai' => 'dt', 'klinik' => 's:150', 'pembatasan' => 's:300', 'asal_ref' => 's:80'],
            'stat_kompetensi' => ['pekerja' => 's:150', 'nrp' => 's:40', 'perusahaan' => 's:150', 'jenis' => 's:60', 'nomor' => 's:100',
                'terbit' => 'dt', 'berlaku_sampai' => 'dt', 'penerbit' => 's:150', 'keterangan' => 's:300', 'asal_ref' => 's:80'],
        ];
    }

    public function up(): void
    {
        foreach ($this->katalog() as $nama => $kolom) {
            Schema::create($nama, function (Blueprint $t) use ($kolom) {
                $t->id();
                $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                foreach ($kolom as $k => $jenis) {
                    $c = match (true) {
                        str_starts_with($jenis, 's:') => $t->string($k, (int) substr($jenis, 2)),
                        $jenis === 't' => $t->text($k),
                        $jenis === 'i' => $t->integer($k),
                        $jenis === 'b' => $t->bigInteger($k),
                        $jenis === 'd2' => $t->decimal($k, 15, 2),
                        $jenis === 'k' => $t->decimal($k, 10, 7),
                        $jenis === 'dt' => $t->date($k),
                    };
                    $c->nullable();
                }
                $t->timestamps();
                $t->index(['company_id', array_key_first($kolom)]);
                foreach (['perusahaan', 'berlaku_sampai', 'nrp'] as $k) {
                    if (isset($kolom[$k])) $t->index(['company_id', $k]);
                }
                if (isset($kolom['asal_ref'])) $t->unique(['company_id', 'asal_ref']);
            });
        }

        /* ── Eksposur jam kerja harian ──
           Satu baris per kombinasi (tanggal, perusahaan pelapor, area,
           golongan pekerja, shift) — FSD §2.1. Perusahaan pelapor ditulis
           sebagai nama, bukan kunci asing: IUJP yang punya akun sendiri
           mengisinya dengan namanya, pemegang IUP yang menginput atas nama
           kontraktor tanpa akun menulis nama kontraktornya. Area dan
           perusahaan tidak boleh NULL — NULL tidak pernah sama dengan
           NULL di indeks unik, dan dua baris "tanpa area" akan lolos. */
        Schema::create('stat_manpower', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->date('tanggal');
            $t->string('perusahaan', 150)->default('');
            $t->string('area', 120)->default('');
            $t->string('kategori', 20);
            $t->string('shift', 10);
            $t->unsignedInteger('hadir')->default(0);
            $t->decimal('durasi_shift', 5, 2)->default(0);
            $t->decimal('jam_reguler', 12, 2)->default(0);
            $t->decimal('jam_lembur', 12, 2)->default(0);
            $t->decimal('jam_izin', 12, 2)->default(0);
            $t->decimal('jam_total', 12, 2)->default(0);
            $t->string('alasan_darurat', 300)->nullable();
            $t->string('status', 16)->default('draf');
            $t->dateTime('diajukan_pada')->nullable();
            $t->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('diverifikasi_pada')->nullable();
            $t->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('disetujui_pada')->nullable();
            $t->foreignId('disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->string('catatan', 500)->nullable();
            $t->timestamps();

            $t->unique(['company_id', 'tanggal', 'perusahaan', 'area', 'kategori', 'shift'], 'stat_manpower_unik');
            $t->index(['company_id', 'status']);
            $t->index(['company_id', 'perusahaan', 'tanggal']);
        });

        /* ── Periode bulanan: kunci lunak/keras dan potret statistiknya ──
           Potret disimpan saat kunci keras: bulan yang sudah dilaporkan ke
           KaIT tidak boleh berubah angkanya hanya karena tanggal kembali
           bekerja seorang korban disunting sebulan kemudian. */
        Schema::create('stat_periode', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->char('bulan', 7);
            $t->string('kunci', 10)->default('terbuka');
            $t->dateTime('dikunci_pada')->nullable();
            $t->foreignId('dikunci_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->json('potret')->nullable();
            $t->timestamps();

            $t->unique(['company_id', 'bulan']);
        });

        /* Berita acara revisi data — membuka kunci keras hanya dengan
           persetujuan KTT (FSD §2.1 C). */
        Schema::create('stat_buka_kunci', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('periode_id')->constrained('stat_periode')->cascadeOnDelete();
            $t->text('alasan');
            $t->foreignId('diminta_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 12)->default('menunggu');
            $t->foreignId('diputus_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('diputus_pada')->nullable();
            $t->string('catatan_putusan', 500)->nullable();
            $t->timestamps();

            $t->index(['company_id', 'status']);
        });

        /* Laporan berkala ke KaIT / MINERS: bulanan (H+5) dan triwulanan
           (H+30). Pengesahan KTT dan nomor bukti lapor menutup SLA-nya. */
        Schema::create('stat_laporan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('jenis', 12);
            $t->string('periode', 7);
            $t->dateTime('disahkan_pada')->nullable();
            $t->foreignId('disahkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->string('no_bukti', 100)->nullable();
            $t->dateTime('dikirim_pada')->nullable();
            $t->string('catatan', 500)->nullable();
            $t->timestamps();

            $t->unique(['company_id', 'jenis', 'periode']);
        });

        /* ── Lapisan statistik atas insiden modul Investigasi ── */
        Schema::create('stat_kejadian', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('insiden_id')->unique()->constrained('inv_insiden')->cascadeOnDelete();
            $t->string('kategori', 30)->nullable();
            $t->string('perusahaan', 150)->nullable();
            $t->string('area', 120)->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->boolean('hipo')->default(false);
            $t->decimal('biaya_langsung', 16, 2)->nullable();
            $t->decimal('biaya_tidak_langsung', 16, 2)->nullable();
            $t->dateTime('diverifikasi_pada')->nullable();
            $t->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->text('catatan')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'kategori']);
        });

        Schema::create('stat_korban', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('insiden_id')->constrained('inv_insiden')->cascadeOnDelete();
            $t->foreignId('orang_id')->unique()->constrained('inv_insiden_orang')->cascadeOnDelete();
            $t->date('mulai_hilang')->nullable();
            $t->date('kembali_bertugas')->nullable();
            $t->boolean('meninggal')->default(false);
            $t->boolean('cacat_tetap')->default(false);
            $t->json('beban_cacat')->nullable();
            $t->boolean('patah_tulang_kritis')->default(false);
            $t->boolean('pendarahan_dalam')->default(false);
            $t->boolean('luka_berat')->default(false);
            $t->boolean('sendi_lepas')->default(false);
            $t->string('catatan', 500)->nullable();
            $t->timestamps();

            $t->index(['company_id', 'insiden_id']);
        });

        /* ── Kesehatan kerja: spell dan absensi sakit ──
           Diagnosis rinci dan alasan medis disimpan TERENKRIPSI (cast
           `encrypted`): yang terbaca tanpa kunci aplikasi hanya golongan
           ICD-10 untuk agregat. */
        Schema::create('stat_spell', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('pekerja', 150);
            $t->string('nrp', 40);
            $t->string('perusahaan', 150)->nullable();
            $t->string('golongan_icd', 10)->nullable();
            $t->text('diagnosis')->nullable();
            $t->boolean('pak')->default(false);
            $t->date('mulai');
            $t->date('selesai');
            $t->unsignedInteger('hari_hilang')->default(0);
            $t->unsignedSmallInteger('jumlah_absen')->default(0);
            $t->foreignId('digabung_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('digabung_pada')->nullable();
            $t->text('alasan_gabung')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'mulai']);
            $t->index(['company_id', 'nrp']);
        });

        Schema::create('stat_absen_sakit', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('spell_id')->nullable()->constrained('stat_spell')->nullOnDelete();
            $t->string('pekerja', 150);
            $t->string('nrp', 40);
            $t->string('perusahaan', 150)->nullable();
            $t->date('mulai');
            $t->date('selesai');
            $t->unsignedInteger('hari')->default(0);
            $t->string('asal', 12)->default('penyakit');
            $t->string('golongan_icd', 10)->nullable();
            $t->text('diagnosis')->nullable();
            $t->string('no_surat', 100)->nullable();
            $t->string('dokter', 150)->nullable();
            $t->timestamps();

            $t->index(['company_id', 'mulai']);
            $t->index(['company_id', 'nrp']);
        });

        Schema::create('stat_pak', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('pekerja', 150);
            $t->string('nrp', 40)->nullable();
            $t->string('perusahaan', 150)->nullable();
            $t->date('tanggal');
            $t->string('golongan_icd', 10)->nullable();
            $t->text('diagnosis')->nullable();
            $t->string('paparan', 200)->nullable();
            $t->string('dokter', 150)->nullable();
            $t->string('status', 16)->default('dugaan');
            $t->dateTime('dilaporkan_pada')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'tanggal']);
        });

        Schema::create('stat_kaptk', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->dateTime('waktu');
            $t->string('pekerja', 150);
            $t->string('nrp', 40)->nullable();
            $t->string('perusahaan', 150)->nullable();
            $t->string('area', 120)->nullable();
            $t->text('uraian')->nullable();
            $t->string('tindakan', 500)->nullable();
            $t->dateTime('dilaporkan_pada')->nullable();
            $t->timestamps();

            $t->index(['company_id', 'waktu']);
        });

        /* Setelan per perusahaan: durasi shift standar, pagar kelelahan,
           tenggat input harian. */
        Schema::create('stat_setelan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->unique()->constrained()->nullOnDelete();
            $t->json('durasi_shift')->nullable();
            $t->decimal('batas_jam_shift', 4, 1)->default(14);
            $t->decimal('batas_jam_minggu', 5, 1)->default(60);
            $t->string('jam_tenggat', 5)->default('09:00');
            $t->timestamps();
        });

        /* Jejak audit APPEND-ONLY — FSD/PRD: angka jam kerja yang sudah
           disetujui, verifikasi klasifikasi, penggabungan spell, dan
           kunci periode. Tidak ada rute ubah atau hapus untuknya. */
        Schema::create('stat_jejak', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nama_pengguna', 150)->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('objek', 40);
            $t->unsignedBigInteger('objek_id')->nullable();
            $t->string('aksi', 40);
            $t->json('sebelum')->nullable();
            $t->json('sesudah')->nullable();
            $t->text('alasan')->nullable();
            $t->timestamp('created_at')->nullable();

            $t->index(['company_id', 'created_at']);
            $t->index(['objek', 'objek_id']);
        });

        /* Eskalasi SLA yang sudah dikirim — satu baris per aturan, objek,
           dan tahap, supaya pemantau 15 menitan tidak mengirim ulang. */
        Schema::create('stat_peringatan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('aturan', 30);
            $t->string('objek', 60);
            $t->string('tahap', 20);
            $t->string('nada', 10);
            $t->string('pesan', 500);
            $t->dateTime('tenggat')->nullable();
            $t->unsignedSmallInteger('penerima')->default(0);
            $t->timestamps();

            $t->unique(['company_id', 'aturan', 'objek', 'tahap'], 'stat_peringatan_unik');
        });

        if (!Schema::hasColumn('users', 'statistik_role')) {
            Schema::table('users', function (Blueprint $t) {
                $t->string('statistik_role', 20)->nullable()->after('crocolie_role');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'statistik_role')) {
            Schema::table('users', function (Blueprint $t) {
                $t->dropColumn('statistik_role');
            });
        }

        foreach (['stat_peringatan', 'stat_jejak', 'stat_setelan', 'stat_kaptk', 'stat_pak', 'stat_absen_sakit', 'stat_spell',
            'stat_korban', 'stat_kejadian', 'stat_laporan', 'stat_buka_kunci', 'stat_periode', 'stat_manpower'] as $nama) {
            Schema::dropIfExists($nama);
        }

        foreach (array_reverse(array_keys($this->katalog())) as $nama) {
            Schema::dropIfExists($nama);
        }
    }
};
