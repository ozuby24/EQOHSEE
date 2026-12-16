<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Backup\{Jadwal, Jalan, Salinan, Tujuan};
use App\Models\Pengaturan;
use App\Support\Backup\{Format, Pemantau, Pemberitahu, Penyusun, Setelan};
use App\Support\Backup\Tujuan\{AppsScript, GoogleDrive, S3, Sftp};
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Throwable;

/**
 * Administrasi › Sistem & Keamanan › Backup Data (PASANG Update 73).
 *
 * Dashboard pemantauan, rincian tiap jalan, unduh arsip, dan pengaturan
 * (sandi arsip, jadwal, tujuan, retensi, pemberitahuan). Restore TIDAK
 * ada di sini: hanya lewat `php artisan backup:pulihkan` di server.
 */
class BackupController extends Controller
{
    public function index(Request $request)
    {
        $saring = $request->validate([
            'status' => ['nullable', 'in:sukses,sebagian,gagal,berjalan,antri,dibatalkan'],
            'profil' => ['nullable', 'in:penuh,db,berkas'],
        ]);

        $halaman = Jalan::query()->with('salinan.tujuan')
            ->when($saring['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($saring['profil'] ?? null, fn ($q, $p) => $q->where('profil', $p))
            ->latest('id')->paginate(20)->withQueryString();

        $riwayat = [
            'baris'   => collect($halaman->items())->map(fn (Jalan $j) => $this->baris($j))->values(),
            'halaman' => [
                'kini'   => $halaman->currentPage(),
                'akhir'  => $halaman->lastPage(),
                'total'  => $halaman->total(),
                'tautan' => array_map(fn ($t) => [
                    'label' => $t['label'], 'url' => $t['url'], 'aktif' => (bool) $t['active'],
                ], $halaman->linkCollection()->all()),
            ],
        ];

        return Inertia::render('Admin/Backup/Dasbor', [
            'judul'    => 'Backup Data',
            'subjudul' => 'Arsip ZIP terenkripsi seluruh data server, salinan di luar VPS, dan pemantauannya',
            'ringkas'  => Pemantau::ringkas(),
            'seri'     => Pemantau::seri(),
            'kalender' => Pemantau::kalender(),
            'tujuan'   => Tujuan::query()->orderBy('id')->get()->map(fn (Tujuan $t) => $this->ringkasTujuan($t, true))->values(),
            'jadwal'   => $this->daftarJadwal(),
            'riwayat'  => $riwayat,
            'saring'   => ['status' => $saring['status'] ?? '', 'profil' => $saring['profil'] ?? ''],
            'kondisi'  => [
                'siap'        => Setelan::siap(),
                'mailer'      => Pemberitahu::mailerAktif(),
                'berjalan'    => Penyusun::adaYangBerjalan(),
                'aesDidukung' => defined('ZipArchive::EM_AES_256'),
                'disk'        => $this->disk(),
            ],
        ]);
    }

    public function rinci(Jalan $jalan)
    {
        $jalan->load('salinan.tujuan', 'pemulai');

        return Inertia::render('Admin/Backup/Rinci', [
            'judul'    => 'Backup '.$jalan->kode,
            'subjudul' => (Jalan::PROFIL[$jalan->profil] ?? $jalan->profil).' · '.Pemantau::jam($jalan->created_at),
            'jalan'    => $this->baris($jalan) + [
                'log'        => collect($jalan->log ?? [])->map(fn ($l) => ['w' => Pemantau::jam(\Illuminate\Support\Carbon::parse($l['w'])), 'p' => $l['p']])->values(),
                'sha256'     => $jalan->sha256,
                'commit'     => $jalan->commit_aplikasi,
                'manifest'   => $jalan->manifest_ringkas,
                'sumber'     => Format::ukuran($jalan->ukuran_sumber_byte),
                'db'         => Format::ukuran($jalan->ukuran_db_byte),
                'pemulai'    => $jalan->pemulai?->name,
                'galat'      => $jalan->galat,
                'mulai'      => Pemantau::jam($jalan->mulai_pada),
                'selesai'    => Pemantau::jam($jalan->selesai_pada),
            ],
        ]);
    }

    /** Progres untuk polling dari dashboard dan halaman rincian. */
    public function status(Jalan $jalan)
    {
        return response()->json([
            'status' => $jalan->status, 'tahap' => $jalan->tahap, 'persen' => $jalan->persen,
            'selesai' => in_array($jalan->status, Jalan::SELESAI, true),
        ]);
    }

    public function jalankan(Request $request)
    {
        $data = $request->validate(['profil' => ['required', 'in:penuh,db,berkas']]);

        if (! Setelan::siap()) {
            return back()->withErrors(['profil' => 'Atur sandi arsip dulu di Pengaturan Backup.']);
        }
        if (Penyusun::adaYangBerjalan()) {
            return back()->withErrors(['profil' => 'Masih ada backup yang berjalan atau mengantre.']);
        }

        $jalan = Penyusun::buatJalan($data['profil'], 'manual', $request->user()?->id);
        ActivityLog::write('backup.antre', "{$jalan->kode} ({$jalan->profil}) diantrekan dari layar", 'backup');

        return back()->with('ok', 'Backup diantrekan dan mulai paling lambat dalam satu menit. Progresnya tampil di halaman ini.');
    }

    /** Unduh arsip lokal. Rutenya dijaga password.confirm (ketik ulang sandi akun). */
    public function unduh(Request $request, Jalan $jalan)
    {
        /* Sesudah konfirmasi sandi (halaman Inertia), Laravel mengalihkan ke
           sini lewat XHR Inertia. Berkas biner tidak bisa dikirim lewat XHR,
           jadi peramban diminta membuka alamat ini sebagai kunjungan biasa. */
        if ($request->header('X-Inertia')) return Inertia::location($request->fullUrl());

        abort_unless($jalan->adaLokal(), 404, 'Arsip lokal sudah tidak ada (terhapus retensi).');

        ActivityLog::write('backup.unduh', $jalan->kode.' · '.Format::ukuran($jalan->ukuran_byte), 'backup');
        Pemberitahu::sekaliPer('unduh:'.$jalan->id.':'.$request->user()?->id, 1, '[EQOHSEE] Backup diunduh: '.$jalan->kode,
            'Arsip '.$jalan->kode.' ('.Format::ukuran($jalan->ukuran_byte).') diunduh dari layar Backup Data.'
            ."\nOleh: ".($request->user()?->name ?? '-').' ('.($request->user()?->email ?? '-').')'
            ."\nIP: ".$request->ip());

        return response()->download($jalan->jalur_lokal, $jalan->nama_arsip ?? basename($jalan->jalur_lokal), [
            'Content-Type'  => 'application/zip',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function simpanPermanen(Jalan $jalan)
    {
        $jalan->update(['simpan_permanen' => ! $jalan->simpan_permanen]);
        ActivityLog::write('backup.simpan', $jalan->kode.': '.($jalan->simpan_permanen ? 'simpan permanen' : 'ikut retensi'), 'backup');

        return back()->with('ok', $jalan->simpan_permanen ? 'Backup ini dikecualikan dari retensi.' : 'Backup ini kembali mengikuti retensi.');
    }

    public function hapus(Request $request, Jalan $jalan)
    {
        $request->validate(['sandi_akun' => ['required', 'current_password']], ['sandi_akun.current_password' => 'Sandi akun salah.']);
        abort_if($jalan->berjalan(), 422, 'Backup yang sedang berjalan tidak dapat dihapus.');

        $gagal = 0;
        foreach ($jalan->salinan()->with('tujuan')->where('status', 'sukses')->get() as $s) {
            try {
                $s->tujuan?->penggerak()->hapus((string) $s->id_jarak_jauh);
                $s->update(['status' => 'dihapus', 'dihapus_pada' => now(), 'alasan_hapus' => 'manual']);
            } catch (Throwable $e) {
                $gagal++;
                $s->update(['galat' => 'Gagal dihapus: '.mb_substr($e->getMessage(), 0, 300)]);
            }
        }
        if ($jalan->adaLokal()) @unlink($jalan->jalur_lokal);
        $jalan->update(['jalur_lokal' => null, 'simpan_permanen' => false]);

        ActivityLog::write('backup.hapus', $jalan->kode, 'backup');

        return back()->with('ok', $gagal ? "Arsip dihapus; {$gagal} salinan jarak jauh gagal dihapus." : 'Arsip dan seluruh salinannya dihapus.');
    }

    /* ───────── pengaturan ───────── */

    public function pengaturan(Request $request)
    {
        return Inertia::render('Admin/Backup/Pengaturan', [
            'judul'    => 'Pengaturan Backup',
            'subjudul' => 'Sandi arsip, jadwal, tujuan penyimpanan, retensi, dan pemberitahuan',
            'setelan'  => [
                'sandiAda'          => Setelan::siap(),
                'sertakanEnv'       => Setelan::sertakanEnv(),
                'penerimaBawaan'    => Setelan::penerima(),
                'ambangJam'         => Setelan::ambangJam(),
                'heartbeat'         => (string) Pengaturan::ambil('backup.heartbeat', ''),
            ],
            'jadwal'  => $this->daftarJadwal(),
            'tujuan'  => Tujuan::query()->orderBy('id')->get()->map(fn (Tujuan $t) => $this->ringkasTujuan($t, false) + [
                'retensi' => $t->aturanRetensi(),
                'folder'  => $t->folder,
                's3'      => $t->jenis === 's3' ? array_intersect_key($t->kredensial ?? [], array_flip(['endpoint', 'bucket', 'region', 'path_style'])) : null,
                'sftp'    => $t->jenis === 'sftp' ? array_intersect_key($t->kredensial ?? [], array_flip(['host', 'port', 'user', 'known_hosts', 'kunci_publik'])) : null,
                'gas'     => $t->jenis === 'gas' ? ['url' => $t->kredensial['url'] ?? null] : null,
            ])->values(),
            'skripDrive'  => is_file(base_path('deploy/backup-drive-apps-script.gs')) ? (string) file_get_contents(base_path('deploy/backup-drive-apps-script.gs')) : '',
            'rahasiaBaru' => \Illuminate\Support\Str::random(40),
            'google' => [
                'siap'     => GoogleDrive::siapDikonfigurasi(),
                'kembali'  => route('backup.google.kembali'),
            ],
            's3Paket' => S3::paketTersedia(),
            'rclone'  => Sftp::rcloneTersedia(),
            'mailer'  => Pemberitahu::mailerAktif(),
            'zona'    => Waktu::zona(),
        ]);
    }

    public function simpanPengaturan(Request $request)
    {
        $data = $request->validate([
            'sandi_akun'       => ['required', 'current_password'],
            'sandi_baru'       => ['nullable', 'string', 'min:12', 'max:200', 'confirmed'],
            'sudah_disimpan'   => ['nullable', 'boolean'],
            'sertakan_env'     => ['required', 'boolean'],
            'ambang_jam'       => ['required', 'integer', 'min:2', 'max:720'],
            'heartbeat'        => ['nullable', 'url:https', 'max:500'],
        ], [
            'sandi_akun.current_password' => 'Sandi akun salah.',
            'sandi_baru.min' => 'Sandi arsip minimal 12 karakter.',
            'sandi_baru.confirmed' => 'Ulangan sandi arsip tidak sama.',
        ]);

        if (filled($data['sandi_baru'] ?? null)) {
            if (! $request->boolean('sudah_disimpan')) {
                return back()->withErrors(['sudah_disimpan' => 'Centang dulu bahwa sandi arsip sudah disimpan di tempat lain. Tanpa sandi itu, backup tidak bisa dibuka.']);
            }
            Pengaturan::simpanRahasia(Setelan::SANDI, $data['sandi_baru']);
        }

        Pengaturan::simpan([
            'backup.sertakan_env' => $request->boolean('sertakan_env') ? '1' : '0',
            'backup.ambang_jam'   => (string) $data['ambang_jam'],
            'backup.heartbeat'    => trim((string) ($data['heartbeat'] ?? '')),
        ]);

        ActivityLog::write('backup.pengaturan', filled($data['sandi_baru'] ?? null) ? 'Sandi arsip diganti, pengaturan disimpan' : 'Pengaturan disimpan', 'backup');

        return back()->with('ok', filled($data['sandi_baru'] ?? null)
            ? 'Sandi arsip disimpan. Arsip lama tetap memakai sandi lamanya.'
            : 'Pengaturan backup disimpan.');
    }

    public function simpanJadwal(Request $request)
    {
        $data = $request->validate([
            'jadwal'                 => ['array', 'max:10'],
            'jadwal.*.id'            => ['nullable', 'integer'],
            'jadwal.*.nama'          => ['required', 'string', 'max:100'],
            'jadwal.*.profil'        => ['required', 'in:penuh,db,berkas'],
            'jadwal.*.ekspresi_cron' => ['required', 'string', 'max:100'],
            'jadwal.*.aktif'         => ['required', 'boolean'],
            'jadwal.*.hapus'         => ['nullable', 'boolean'],
        ]);

        foreach ($data['jadwal'] ?? [] as $i => $j) {
            if (! Jadwal::ekspresiSah($j['ekspresi_cron'])) {
                return back()->withErrors(["jadwal.{$i}.ekspresi_cron" => "Ekspresi cron tidak sah: {$j['ekspresi_cron']}"]);
            }
        }

        foreach ($data['jadwal'] ?? [] as $j) {
            $baris = ! empty($j['id']) ? Jadwal::find($j['id']) : null;
            if (! empty($j['hapus'])) { $baris?->delete(); continue; }

            $isi = ['nama' => $j['nama'], 'profil' => $j['profil'], 'ekspresi_cron' => trim($j['ekspresi_cron']), 'aktif' => (bool) $j['aktif']];
            $baris ? $baris->update($isi) : Jadwal::create($isi);
        }

        ActivityLog::write('backup.pengaturan', 'Jadwal backup diubah', 'backup');

        return back()->with('ok', 'Jadwal backup disimpan.');
    }

    public function simpanTujuan(Request $request, ?Tujuan $tujuan = null)
    {
        $data = $request->validate([
            'jenis'      => [$tujuan ? 'nullable' : 'required', 'in:s3,sftp,gas'],
            'nama'       => ['required', 'string', 'max:100'],
            'aktif'      => ['required', 'boolean'],
            'folder'     => ['nullable', 'string', 'max:200'],
            'harian'     => ['required', 'integer', 'min:0', 'max:365'],
            'mingguan'   => ['required', 'integer', 'min:0', 'max:104'],
            'bulanan'    => ['required', 'integer', 'min:0', 'max:120'],
            'endpoint'   => ['nullable', 'url:https', 'max:300'],
            'bucket'     => ['nullable', 'string', 'max:100'],
            'region'     => ['nullable', 'string', 'max:50'],
            'key'        => ['nullable', 'string', 'max:200'],
            'secret'     => ['nullable', 'string', 'max:300'],
            'path_style' => ['nullable', 'boolean'],
            'host'       => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-:\[\]]+$/'],
            'port'       => ['nullable', 'integer', 'min:1', 'max:65535'],
            'user'       => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._\-]+$/'],
            'known_hosts'=> ['nullable', 'string', 'max:4000'],
            'kunci_baru' => ['nullable', 'boolean'],
            'url'        => ['nullable', 'string', 'max:255', 'regex:'.AppsScript::POLA_URL],
            'rahasia'    => ['nullable', 'string', 'min:24', 'max:200', 'regex:/^[A-Za-z0-9_-]+$/'],
        ], [
            'url.regex'     => 'URL harus alamat aplikasi web Apps Script yang berakhir /exec, misalnya https://script.google.com/macros/s/.../exec.',
            'rahasia.min'   => 'Kata rahasia minimal 24 karakter.',
            'rahasia.regex' => 'Kata rahasia hanya boleh huruf, angka, garis bawah, dan tanda hubung.',
        ]);

        $jenis = $tujuan?->jenis ?? $data['jenis'];
        if ($tujuan?->jenis === 'lokal' && ! $data['aktif']) {
            return back()->withErrors(['aktif' => 'Tujuan lokal selalu aktif: arsip disusun di sana sebelum disalin.']);
        }
        if ($jenis === 'lokal' && $data['harian'] < 1) {
            return back()->withErrors(['harian' => 'Simpan minimal satu arsip lokal.']);
        }

        $isi = [
            'nama' => $data['nama'], 'aktif' => (bool) $data['aktif'],
            'retensi' => ['harian' => (int) $data['harian'], 'mingguan' => (int) $data['mingguan'], 'bulanan' => (int) $data['bulanan']],
        ];

        if ($jenis === 's3') {
            $lama = $tujuan?->kredensial ?? [];
            $isi['folder'] = trim((string) ($data['folder'] ?? ''), '/') ?: 'eqohsee-backup';
            $isi['kredensial'] = [
                'endpoint'   => $data['endpoint'] ?? ($lama['endpoint'] ?? null),
                'bucket'     => $data['bucket'] ?? ($lama['bucket'] ?? null),
                'region'     => $data['region'] ?? ($lama['region'] ?? 'auto'),
                'key'        => filled($data['key'] ?? null) ? $data['key'] : ($lama['key'] ?? null),
                'secret'     => filled($data['secret'] ?? null) ? $data['secret'] : ($lama['secret'] ?? null),
                'path_style' => $request->boolean('path_style', true),
            ];
        }

        if ($jenis === 'sftp') {
            $lama = $tujuan?->kredensial ?? [];
            $host = filled($data['host'] ?? null) ? $data['host'] : ($lama['host'] ?? null);
            $user = filled($data['user'] ?? null) ? $data['user'] : ($lama['user'] ?? null);
            if (! $host || ! $user) {
                return back()->withErrors(['host' => 'Host dan pengguna server tujuan wajib diisi.']);
            }

            $isi['folder'] = trim((string) ($data['folder'] ?? ''), '/') ?: 'eqohsee-backup';
            $isi['kredensial'] = [
                'host'         => $host,
                'port'         => (int) ($data['port'] ?? ($lama['port'] ?? 22)),
                'user'         => $user,
                'known_hosts'  => array_key_exists('known_hosts', $data) ? trim((string) $data['known_hosts']) : ($lama['known_hosts'] ?? ''),
                'kunci_privat' => $lama['kunci_privat'] ?? null,
                'kunci_publik' => $lama['kunci_publik'] ?? null,
            ];

            if (empty($isi['kredensial']['kunci_privat']) || $request->boolean('kunci_baru')) {
                try {
                    [$isi['kredensial']['kunci_privat'], $isi['kredensial']['kunci_publik']] = Sftp::buatKunci();
                } catch (Throwable $e) {
                    return back()->withErrors(['host' => $e->getMessage()]);
                }
            }
        }

        if ($jenis === 'gas') {
            $lama = $tujuan?->kredensial ?? [];
            $url = filled($data['url'] ?? null) ? $data['url'] : ($lama['url'] ?? null);
            $rahasia = filled($data['rahasia'] ?? null) ? $data['rahasia'] : ($lama['rahasia'] ?? null);
            if (! $url || ! $rahasia) {
                return back()->withErrors(['url' => 'URL aplikasi web dan kata rahasia wajib diisi.']);
            }
            $isi['folder'] = null;
            $isi['kredensial'] = ['url' => $url, 'rahasia' => $rahasia];
        }

        $baru = ! $tujuan;
        $tujuan ? $tujuan->update($isi) : ($tujuan = Tujuan::create($isi + ['jenis' => $jenis, 'status_koneksi' => 'belum']));
        Cache::forget('backup:kuota:'.$tujuan->id);

        // Tujuan menentukan ke mana data perusahaan dikirim: setiap perubahan
        // dikabarkan ke semua administrator.
        Pemberitahu::kirim('[EQOHSEE] Tujuan backup '.($baru ? 'ditambah' : 'diubah').': '.$tujuan->nama,
            'Jenis: '.(Tujuan::JENIS[$tujuan->jenis] ?? $tujuan->jenis)."\nFolder: ".($tujuan->folder ?: '-')
            ."\nOleh: ".($request->user()?->name ?? '-').' ('.($request->user()?->email ?? '-').')'
            ."\nIP: ".$request->ip());
        ActivityLog::write('backup.pengaturan', "Tujuan {$tujuan->nama} disimpan", 'backup');

        return back()->with('ok', "Tujuan {$tujuan->nama} disimpan.");
    }

    public function ujiTujuan(Tujuan $tujuan)
    {
        try {
            $pesan = $tujuan->penggerak()->uji();
            $tujuan->update(['status_koneksi' => 'ok', 'pesan_koneksi' => null, 'diuji_pada' => now()]);
            Cache::forget('backup:kuota:'.$tujuan->id);

            return back()->with('ok', $tujuan->nama.': '.$pesan);
        } catch (Throwable $e) {
            $tujuan->update([
                'status_koneksi' => $tujuan->status_koneksi === 'perlu_hubung' ? 'perlu_hubung' : 'galat',
                'pesan_koneksi' => mb_substr($e->getMessage(), 0, 500), 'diuji_pada' => now(),
            ]);

            return back()->withErrors(['tujuan' => $tujuan->nama.': '.$e->getMessage()]);
        }
    }

    public function hapusTujuan(Request $request, Tujuan $tujuan)
    {
        $request->validate(['sandi_akun' => ['required', 'current_password']], ['sandi_akun.current_password' => 'Sandi akun salah.']);
        if ($tujuan->jenis === 'lokal') return back()->withErrors(['tujuan' => 'Tujuan lokal tidak dapat dihapus.']);

        $nama = $tujuan->nama;
        $tujuan->delete(); // salinan yang ada di sana tidak disentuh; hanya pencatatannya yang hilang
        ActivityLog::write('backup.tujuan.putus', $nama, 'backup');

        return back()->with('ok', "Tujuan {$nama} diputus. Berkas yang sudah ada di sana tidak dihapus.");
    }

    /* ───────── Google Drive OAuth ───────── */

    public function googleHubungkan(Request $request)
    {
        abort_unless(GoogleDrive::siapDikonfigurasi(), 422, 'GOOGLE_DRIVE_CLIENT_ID dan GOOGLE_DRIVE_CLIENT_SECRET belum diisi di .env server.');

        $state = Str::random(40);
        $request->session()->put('backup.google.state', $state);

        // Inertia::location: aman baik dari kunjungan biasa maupun dari XHR
        // Inertia sesudah konfirmasi sandi (pengalihan lintas asal lewat XHR gagal).
        return Inertia::location(GoogleDrive::urlIzin($state, route('backup.google.kembali')));
    }

    public function googleKembali(Request $request)
    {
        $state = $request->session()->pull('backup.google.state');
        if (! $state || ! hash_equals($state, (string) $request->query('state'))) {
            return redirect()->route('admin.backup.pengaturan')->withErrors(['tujuan' => 'Sesi penghubungan Google tidak cocok. Ulangi dari tombol Hubungkan.']);
        }
        if ($request->query('error')) {
            return redirect()->route('admin.backup.pengaturan')->withErrors(['tujuan' => 'Izin Google Drive tidak diberikan.']);
        }

        try {
            $token = GoogleDrive::tukarKode((string) $request->query('code'), route('backup.google.kembali'));

            $tujuan = Tujuan::query()->where('jenis', 'gdrive')->first() ?? new Tujuan([
                'jenis' => 'gdrive', 'nama' => 'Google Drive', 'aktif' => true,
                'retensi' => Tujuan::RETENSI_BAWAAN['gdrive'],
            ]);
            $kred = $tujuan->kredensial ?? [];
            $kred['refresh_token'] = $token['refresh_token'];
            $tujuan->kredensial = $kred;
            $tujuan->status_koneksi = 'ok';
            $tujuan->pesan_koneksi = null;
            $tujuan->save();

            $pesan = $tujuan->penggerak()->uji();
            ActivityLog::write('backup.tujuan.hubung', 'Google Drive '.$tujuan->akun_label, 'backup');

            return redirect()->route('admin.backup.pengaturan')->with('ok', 'Google Drive terhubung. '.$pesan);
        } catch (Throwable $e) {
            return redirect()->route('admin.backup.pengaturan')->withErrors(['tujuan' => 'Gagal menghubungkan Google Drive: '.$e->getMessage()]);
        }
    }

    /* ───────── bantu ───────── */

    /** @return array<string,mixed> */
    private function baris(Jalan $j): array
    {
        return [
            'kode'     => $j->kode,
            'profil'   => $j->profil,
            'profilLabel' => Jalan::PROFIL[$j->profil] ?? $j->profil,
            'pemicu'   => $j->pemicu,
            'status'   => $j->status,
            'tahap'    => $j->tahap,
            'persen'   => $j->persen,
            'waktu'    => Pemantau::jam($j->created_at),
            'ukuran'   => Format::ukuran($j->ukuran_byte),
            'durasi'   => Format::durasi($j->durasi_detik),
            'berkas'   => $j->jumlah_berkas,
            'permanen' => $j->simpan_permanen,
            'lokal'    => $j->adaLokal(),
            'salinan'  => $j->salinan->map(fn (Salinan $s) => [
                'tujuan' => $s->tujuan?->nama ?? 'Tujuan terhapus',
                'jenis'  => $s->tujuan?->jenis,
                'status' => $s->status,
                'cocok'  => $s->checksum_cocok,
                'galat'  => $s->galat,
                'ukuran' => Format::ukuran($s->ukuran_byte),
            ])->values(),
        ];
    }

    /** @return array<string,mixed> */
    private function ringkasTujuan(Tujuan $t, bool $denganKuota): array
    {
        $terakhir = Salinan::query()->where('tujuan_id', $t->id)->where('status', 'sukses')->latest('selesai_pada')->first();
        $kuota = null;
        if ($denganKuota && $t->aktif && $t->status_koneksi !== 'perlu_hubung') {
            $kuota = Cache::remember('backup:kuota:'.$t->id, now()->addMinutes(10), function () use ($t) {
                try { return $t->penggerak()->kuota(); } catch (Throwable) { return null; }
            });
        }

        return [
            'id'      => $t->id,
            'jenis'   => $t->jenis,
            'jenisLabel' => Tujuan::JENIS[$t->jenis] ?? $t->jenis,
            'nama'    => $t->nama,
            'aktif'   => $t->aktif,
            'status'  => $t->status_koneksi,
            'pesan'   => $t->pesan_koneksi,
            'akun'    => $t->akun_label,
            'diuji'   => Pemantau::jam($t->diuji_pada),
            'terakhir'=> Pemantau::jam($terakhir?->selesai_pada),
            'jumlah'  => Salinan::query()->where('tujuan_id', $t->id)->where('status', 'sukses')->count(),
            'kuota'   => $kuota ? [
                'terpakai' => Format::ukuran($kuota['terpakai']),
                'batas'    => Format::ukuran($kuota['batas']),
                'persen'   => $kuota['batas'] ? round($kuota['terpakai'] / $kuota['batas'] * 100, 1) : null,
            ] : null,
        ];
    }

    /** @return list<array<string,mixed>> */
    private function daftarJadwal(): array
    {
        return Jadwal::query()->orderBy('id')->get()->map(fn (Jadwal $j) => [
            'id' => $j->id, 'nama' => $j->nama, 'profil' => $j->profil, 'ekspresi_cron' => $j->ekspresi_cron,
            'aktif' => $j->aktif, 'terakhir' => Pemantau::jam($j->terakhir_pada),
            'berikutnya' => Pemantau::jam($j->berikutnya()),
        ])->values()->all();
    }

    /** @return array{sisa:?string, total:?string, persen:?float} */
    private function disk(): array
    {
        $folder = (string) config('backup.folder');
        $cek = is_dir($folder) ? $folder : storage_path();
        $total = @disk_total_space($cek);
        $sisa = @disk_free_space($cek);

        return [
            'sisa'   => $sisa !== false ? Format::ukuran((int) $sisa) : null,
            'total'  => $total ? Format::ukuran((int) $total) : null,
            'persen' => ($total && $sisa !== false) ? round(($total - $sisa) / $total * 100, 1) : null,
        ];
    }
}
