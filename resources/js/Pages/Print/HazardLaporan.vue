<script setup lang="ts">
/**
 * Lembar satu laporan bahaya — padanan "Download PDF" pada kartu
 * Hazard Report v3.0.
 *
 * Register laporan bahaya mendaftar banyak temuan tanpa gambar dan
 * berguna di rapat. Lembar ini menjawab pertanyaan yang berbeda:
 * "tunjukkan temuan ini dan buktinya" — identitas pelapor, kapan dan di
 * mana, tingkat risiko beserta tenggatnya, rekomendasi, foto temuan,
 * dan foto tindak lanjut yang menutupnya. Disimpan ke PDF lewat dialog
 * cetak peramban.
 *
 * Satu halaman bila memungkinkan: lembar yang dilampirkan ke surel atau
 * diarsipkan berurusan dengan HALAMAN, dan halaman kedua yang tercecer
 * tidak dapat dikenali sebagai milik laporan yang mana — karena itu
 * kodenya ikut tercetak di kaki tiap blok foto.
 */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';

defineOptions({ layout: BlankLayout });

defineProps<{
  dok: Record<string, unknown> | null;
  r: {
    kode: string; tanggal: string | null; waktu: string | null; lokasi: string | null;
    kategori: string | null; risiko: string | null; level: string | null; sla: string | null;
    status: string | null; deskripsi: string | null; hirarki: string | null; rekomendasi: string | null;
    batasAkhir: string | null; lewatTenggat: boolean;
    pelapor: {
      nama: string | null; nrp: string | null; jabatan: string | null;
      departemen: string | null; perusahaan: string | null;
    };
    tujuan: string | null; terlapor: string | null;
    unsafeAction: string[]; unsafeCondition: string[];
    foto: string[]; fotoTindakLanjut: string[];
    catatanPenutupan: string | null; penutup: string | null; ditutup: string | null;
  };
  kembali: string;
}>();

const LEVEL: Array<{ risiko: string; level: string; ket: string }> = [
  { risiko: 'Tinggi', level: 'AAA', ket: 'Prgs. 1 × 24 jam' },
  { risiko: 'Sedang', level: 'AA',  ket: 'Prgs. 3 × 24 jam' },
  { risiko: 'Rendah', level: 'A',   ket: 'Prgs. 7 × 24 jam' },
];

const nadaStatus = (s: string | null) =>
  s === 'Closed' ? 'is-ok' : s === 'In Progress' ? 'is-proses' : 'is-buka';
</script>

<template>
  <Head :title="`Laporan Bahaya ${r.kode}`" />

  <PrintShell :title="`Laporan Bahaya ${r.kode}`" :kembali="kembali">
    <article class="hz-lembar">
      <KopCetak :dok="dok" />

      <table class="hz-identitas">
        <tbody>
          <tr>
            <th>ID Laporan</th><td class="num"><b>{{ r.kode }}</b></td>
            <th>Tanggal / Waktu</th><td>{{ r.tanggal ?? '—' }}<template v-if="r.waktu"> · {{ r.waktu }}</template></td>
          </tr>
          <tr>
            <th>Lokasi</th><td>{{ r.lokasi ?? '—' }}</td>
            <th>Kategori</th><td>{{ r.kategori ?? '—' }}</td>
          </tr>
          <tr>
            <th>Ditujukan kepada</th>
            <td>{{ r.tujuan ?? '—' }}<template v-if="r.terlapor && r.terlapor !== r.tujuan"> ({{ r.terlapor }})</template></td>
            <th>Status</th>
            <td><span class="hz-status" :class="nadaStatus(r.status)">{{ r.status ?? '—' }}</span></td>
          </tr>
        </tbody>
      </table>

      <!-- Pelapor -->
      <div class="hz-blok">
        <div class="hz-judul">DATA PELAPOR</div>
        <table class="hz-identitas hz-rapat">
          <tbody>
            <tr>
              <th>Nama</th><td>{{ r.pelapor.nama ?? '—' }}</td>
              <th>NRP</th><td class="num">{{ r.pelapor.nrp ?? '—' }}</td>
            </tr>
            <tr>
              <th>Jabatan</th><td>{{ r.pelapor.jabatan ?? '—' }}</td>
              <th>Departemen</th><td>{{ r.pelapor.departemen ?? '—' }}</td>
            </tr>
            <tr>
              <th>Perusahaan</th><td colspan="3">{{ r.pelapor.perusahaan ?? '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Tingkat risiko: ketiganya dicetak, yang berlaku dicentang —
           seperti kartu WA v3.0, supaya pembaca tahu ADA tingkat lain. -->
      <div class="hz-blok hz-dua">
        <div>
          <div class="hz-judul">LEVEL RISIKO</div>
          <ul class="hz-level">
            <li v-for="l in LEVEL" :key="l.level" :class="r.risiko === l.risiko ? 'is-pilih' : ''">
              <span class="hz-kotak">{{ r.risiko === l.risiko ? '✓' : '' }}</span>
              <b>{{ l.level }}</b> · {{ l.risiko }} <i>({{ l.ket }})</i>
            </li>
          </ul>
          <p class="hz-tenggat">
            Batas akhir perbaikan: <b :class="r.lewatTenggat ? 'is-lewat' : ''">{{ r.batasAkhir ?? '—' }}</b>
            <template v-if="r.lewatTenggat"> — LEWAT TENGGAT</template>
          </p>
        </div>

        <div>
          <div class="hz-judul">BAHAYA TERKAIT</div>
          <template v-if="r.unsafeAction.length || r.unsafeCondition.length">
            <p v-if="r.unsafeAction.length" class="hz-sub">Tindakan tidak aman</p>
            <ul class="hz-daftar">
              <li v-for="(x, i) in r.unsafeAction" :key="`a${i}`">{{ x }}</li>
            </ul>
            <p v-if="r.unsafeCondition.length" class="hz-sub">Kondisi tidak aman</p>
            <ul class="hz-daftar">
              <li v-for="(x, i) in r.unsafeCondition" :key="`c${i}`">{{ x }}</li>
            </ul>
          </template>
          <p v-else class="hz-sunyi">Tidak diuraikan lewat daftar — lihat deskripsi.</p>
        </div>
      </div>

      <div class="hz-blok">
        <div class="hz-judul">DESKRIPSI BAHAYA</div>
        <p class="hz-teks">{{ r.deskripsi ?? '—' }}</p>
      </div>

      <div class="hz-blok">
        <div class="hz-judul">REKOMENDASI TINDAKAN PERBAIKAN<template v-if="r.hirarki"> · {{ r.hirarki.toUpperCase() }}</template></div>
        <p class="hz-teks">{{ r.rekomendasi ?? '—' }}</p>
      </div>

      <div v-if="r.foto.length" class="hz-blok">
        <div class="hz-judul">FOTO TEMUAN</div>
        <div class="hz-foto">
          <figure v-for="(f, i) in r.foto.slice(0, 6)" :key="i">
            <img :src="f" :alt="`Foto temuan ${i + 1}`">
            <figcaption>{{ r.kode }} · temuan {{ i + 1 }}</figcaption>
          </figure>
        </div>
      </div>

      <div class="hz-blok" :class="r.status === 'Closed' ? 'hz-tutup' : ''">
        <div class="hz-judul">TINDAKAN YANG TELAH DILAKUKAN</div>
        <p class="hz-teks">
          {{ r.catatanPenutupan || '(wajib dishare di group evident apabila sudah ditindaklanjuti)' }}
        </p>
        <p v-if="r.ditutup" class="hz-ket">Ditutup oleh <b>{{ r.penutup ?? '—' }}</b> pada {{ r.ditutup }}.</p>

        <div v-if="r.fotoTindakLanjut.length" class="hz-foto">
          <figure v-for="(f, i) in r.fotoTindakLanjut.slice(0, 6)" :key="i">
            <img :src="f" :alt="`Foto tindak lanjut ${i + 1}`">
            <figcaption>{{ r.kode }} · tindak lanjut {{ i + 1 }}</figcaption>
          </figure>
        </div>
      </div>

      <section class="hz-ttd">
        <div class="hz-ttd-kotak">
          <div class="hz-ttd-peran">Pelapor</div>
          <div class="hz-ttd-ruang"></div>
          <div class="hz-ttd-nama">{{ r.pelapor.nama ?? '' }}</div>
          <div class="hz-ttd-jabatan">{{ r.pelapor.jabatan ?? '' }}</div>
        </div>
        <div class="hz-ttd-kotak">
          <div class="hz-ttd-peran">Penanggung jawab perbaikan</div>
          <div class="hz-ttd-ruang"></div>
          <div class="hz-ttd-nama">&nbsp;</div>
          <div class="hz-ttd-jabatan">{{ r.tujuan ?? '' }}</div>
        </div>
        <div class="hz-ttd-kotak">
          <div class="hz-ttd-peran">Diverifikasi OHSE</div>
          <div class="hz-ttd-ruang"></div>
          <div class="hz-ttd-nama">{{ r.penutup ?? '' }}&nbsp;</div>
          <div class="hz-ttd-jabatan">&nbsp;</div>
        </div>
      </section>
    </article>
  </PrintShell>
</template>

<style scoped>
.hz-lembar {
  background: #fff;
  padding: 1.4rem 1.6rem 1.6rem;
  font-size: 9.5px;
  color: #1B1817;
  line-height: 1.35;
}

.hz-identitas { width: 100%; border-collapse: collapse; margin-bottom: .45rem; table-layout: fixed; }
.hz-identitas th,
.hz-identitas td { border: 1px solid #D6D3D1; padding: .2rem .4rem; text-align: left; vertical-align: top; }
.hz-identitas th {
  width: 16%; background: #F5F5F4; font-weight: 700;
  font-size: 8px; text-transform: uppercase; letter-spacing: .03em;
}
.hz-rapat { margin-bottom: 0; }

.hz-blok { border: 1px solid #D6D3D1; margin-bottom: .45rem; padding: 0 0 .3rem; }
.hz-dua { display: grid; grid-template-columns: 1fr 1fr; gap: 0; padding: 0; }
.hz-dua > div { padding-bottom: .3rem; }
.hz-dua > div + div { border-left: 1px solid #D6D3D1; }

.hz-judul {
  background: #1C1917; color: #E7E5E4;
  font-size: 8px; font-weight: 800; letter-spacing: .06em;
  padding: .2rem .45rem; margin-bottom: .25rem;
}

.hz-teks { margin: 0; padding: .1rem .45rem; white-space: pre-line; }
.hz-ket  { margin: .2rem 0 0; padding: 0 .45rem; color: #57534E; font-size: 8.5px; }
.hz-sub  { margin: .15rem .45rem 0; font-size: 8px; font-weight: 800; text-transform: uppercase; color: #57534E; }
.hz-sunyi { margin: 0; padding: .1rem .45rem; color: #A8A29E; }

.hz-daftar { margin: .1rem 0 .15rem; padding: 0 .45rem 0 1.2rem; }
.hz-daftar li { list-style: disc; }

.hz-level { margin: 0; padding: 0 .45rem; list-style: none; }
.hz-level li { display: flex; align-items: center; gap: .35rem; padding: .08rem 0; color: #78716C; }
.hz-level li.is-pilih { color: #1B1817; font-weight: 700; }
.hz-level i { font-style: normal; color: #A8A29E; font-weight: 400; }
.hz-kotak {
  display: inline-grid; place-items: center;
  width: .85rem; height: .85rem; border: 1px solid #78716C; border-radius: 2px;
  font-size: 9px; font-weight: 800; color: #B91C1C;
}

.hz-tenggat { margin: .25rem .45rem 0; }
.is-lewat { color: #B91C1C; }

.hz-status { display: inline-block; padding: .02rem .4rem; border-radius: 99px; font-weight: 800; color: #fff; }
.hz-status.is-ok     { background: #15803D; }
.hz-status.is-proses { background: #B45309; }
.hz-status.is-buka   { background: #B91C1C; }

.hz-tutup { border-color: #15803D; }
.hz-tutup .hz-judul { background: #15803D; color: #fff; }

.hz-foto {
  display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .35rem;
  padding: .3rem .45rem 0;
}
.hz-foto figure { margin: 0; break-inside: avoid; page-break-inside: avoid; }
.hz-foto img { width: 100%; height: 118px; object-fit: cover; border: 1px solid #D6D3D1; border-radius: 3px; }
.hz-foto figcaption { font-size: 7.5px; color: #78716C; margin-top: .1rem; }

.hz-ttd {
  display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .8rem;
  margin-top: .55rem; break-inside: avoid; page-break-inside: avoid;
}
.hz-ttd-kotak { text-align: center; }
.hz-ttd-peran { font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #57534E; }
.hz-ttd-ruang { height: 1.6rem; }
.hz-ttd-nama { border-top: 1px solid #1B1817; padding-top: .15rem; font-weight: 700; }
.hz-ttd-jabatan { font-size: 8px; color: #57534E; }

@media print {
  .hz-lembar { padding: 0; }
  .hz-blok { break-inside: avoid; page-break-inside: avoid; }
}
</style>
