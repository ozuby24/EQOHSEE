<script setup lang="ts">
/**
 * Laporan Evaluasi Temuan Bahaya dan Inspeksi — lembar cetak.
 *
 * Yang dibawa ke rapat P2K3 / tinjauan manajemen. Datanya SAMA PERSIS
 * dengan layar Evaluasi Temuan (satu EvaluasiTemuanController::data()),
 * hanya disusun sebagai laporan bernomor: identitas periode, indeks
 * beserta komponennya, kesimpulan dan rekomendasi, lalu tabel-tabel
 * pendukung. Grafik layar diganti tabel — di atas kertas yang dibaca
 * dan diparaf adalah angka, bukan panjang batang.
 */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import KopCetak from '../../Components/KopCetak.vue';
import type { HalamanCetakEvaluasiBahaya } from '../../types';
import { angka, persen, LABEL_NADA } from '../../evaluasiBahaya';

defineOptions({ layout: BlankLayout });

const props = defineProps<HalamanCetakEvaluasiBahaya>();

const panah = (arah: string) => (arah === 'naik' ? '▲' : arah === 'turun' ? '▼' : '=');
const satuan = (s: string) => (s === '%' ? '%' : s ? ` ${s}` : '');
</script>

<template>
  <Head :title="`Laporan Evaluasi Temuan — ${periode.label}`" />

  <PrintShell title="Laporan Evaluasi Temuan Bahaya dan Inspeksi" :kembali="kembali">
    <article class="ev-lembar">
      <KopCetak :dok="dok" />

      <header class="ev-kepala">
        <p class="ev-kecil">Evaluasi pengendalian bahaya · hazard report dan temuan inspeksi</p>
        <p class="ev-periode">{{ periode.label }}</p>
        <p class="ev-kecil">{{ periode.rentang }} · {{ lingkup }}</p>
      </header>

      <!-- A. Identitas -->
      <section class="ev-blok">
        <h2 class="ev-judul">A. Identitas Laporan</h2>
        <table class="ev-tabel ev-identitas">
          <tbody>
            <tr><th>Periode evaluasi</th><td>{{ periode.label }} ({{ periode.rentang }})</td>
                <th>Lingkup</th><td>{{ lingkup }}</td></tr>
            <tr><th>Pembanding</th><td>{{ periode.lalu ?? 'Tidak ada' }}</td>
                <th>Dicetak</th><td>{{ dicetak }}</td></tr>
          </tbody>
        </table>
      </section>

      <!-- B. Indeks -->
      <section class="ev-blok">
        <h2 class="ev-judul">B. Indeks Kinerja Pengendalian Bahaya</h2>
        <div class="ev-indeks">
          <div class="ev-skor" :class="`is-${indeks.nada}`">
            <span class="ev-skor-angka">{{ angka(indeks.skor) }}</span>
            <span class="ev-skor-dari">dari 100</span>
            <span class="ev-skor-grade">{{ indeks.grade ? `${indeks.grade} · ` : '' }}{{ indeks.predikat }}</span>
            <span v-if="indeks.lalu !== null" class="ev-skor-dari">periode sebelumnya {{ angka(indeks.lalu) }}</span>
          </div>
          <table class="ev-tabel">
            <thead>
              <tr><th class="kiri">Komponen</th><th>Bobot</th><th>Nilai</th><th class="kiri">Keterangan</th></tr>
            </thead>
            <tbody>
              <tr v-for="k in indeks.komponen" :key="k.kunci">
                <td class="kiri tebal">{{ k.label }}</td>
                <td>{{ k.bobot }}</td>
                <td class="tebal">{{ k.nilai === null ? 'tidak dinilai' : persen(k.nilai) }}</td>
                <td class="kiri redup">{{ k.ket }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="ev-catatan">
          Rata-rata berbobot; komponen yang belum dapat dinilai dikeluarkan dan bobotnya dibagi ulang
          (dinilai atas {{ indeks.bobotTerpakai }} dari 100 bobot). Grade: A ≥ 90 · B ≥ 70 · C ≥ 50 · D &lt; 50.
        </p>
      </section>

      <!-- C. Ringkasan -->
      <section class="ev-blok">
        <h2 class="ev-judul">C. Indikator Utama</h2>
        <table class="ev-tabel">
          <thead>
            <tr><th class="kiri">Indikator</th><th>Periode ini</th><th>Sebelumnya</th><th>Perubahan</th><th class="kiri">Keterangan</th></tr>
          </thead>
          <tbody>
            <tr v-for="k in kartu" :key="k.kunci">
              <td class="kiri tebal">{{ k.label }}</td>
              <td class="tebal">{{ k.nilai }}{{ k.nilai !== '—' ? satuan(k.satuan) : '' }}</td>
              <td>{{ k.delta?.lalu ?? '—' }}</td>
              <td :class="k.delta ? `is-${k.delta.nada}` : ''">{{ k.delta ? `${panah(k.delta.arah)} ${k.delta.teks}` : '—' }}</td>
              <td class="kiri redup">{{ k.ket }}</td>
            </tr>
          </tbody>
        </table>
      </section>

      <!-- D. Kesimpulan -->
      <section class="ev-blok">
        <h2 class="ev-judul">D. Kesimpulan dan Rekomendasi</h2>
        <ol class="ev-simpulan">
          <li v-for="(s, i) in kesimpulan" :key="i">
            <span class="ev-tanda" :class="`is-${s.nada}`">{{ LABEL_NADA[s.nada] }}</span>
            <b>{{ s.judul }}.</b> {{ s.teks }}
            <span v-if="s.aksi" class="ev-aksi"><i>Rekomendasi:</i> {{ s.aksi }}</span>
          </li>
        </ol>
      </section>

      <!-- E. Tindak lanjut -->
      <section class="ev-blok">
        <h2 class="ev-judul">E. Tindak Lanjut per Tingkat Risiko</h2>
        <table class="ev-tabel">
          <thead>
            <tr>
              <th class="kiri">Tingkat</th><th>Tenggat</th><th>Laporan</th><th>Ditutup</th><th>Penutupan</th>
              <th>Dinilai</th><th>Tepat</th><th>Terlambat</th><th>Tepat tenggat</th>
              <th>Rerata hari</th><th>Median hari</th><th>Terbuka</th><th>Lewat</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="s in sla" :key="s.risiko" :class="{ 'is-total': s.level === null }">
              <td class="kiri tebal">{{ s.risiko }}{{ s.level ? ` (${s.level})` : '' }}</td>
              <td>{{ s.hari ? `${s.hari} × 24 jam` : '—' }}</td>
              <td>{{ s.total }}</td><td>{{ s.ditutup }}</td><td>{{ persen(s.penutupan) }}</td>
              <td>{{ s.dinilai }}</td><td>{{ s.tepat }}</td><td>{{ s.terlambat }}</td>
              <td class="tebal">{{ persen(s.tepatPct) }}</td>
              <td>{{ angka(s.rerataHari) }}</td><td>{{ angka(s.medianHari) }}</td>
              <td>{{ s.terbuka }}</td><td :class="{ 'is-bahaya': s.lewat }">{{ s.lewat }}</td>
            </tr>
          </tbody>
        </table>

        <div class="ev-dua">
          <div>
            <h3 class="ev-sub">Umur temuan terbuka ({{ umur.terbuka }})</h3>
            <table class="ev-tabel">
              <thead>
                <tr><th class="kiri">Umur</th><th v-for="t in umur.baris[0]?.tumpuk ?? []" :key="t.label">{{ t.label }}</th><th>Jumlah</th><th>Lewat</th></tr>
              </thead>
              <tbody>
                <tr v-for="b in umur.baris" :key="b.label">
                  <td class="kiri">{{ b.label }}</td>
                  <td v-for="t in b.tumpuk" :key="t.label">{{ t.nilai }}</td>
                  <td class="tebal">{{ b.total }}</td><td :class="{ 'is-bahaya': b.lewat }">{{ b.lewat }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div>
            <h3 class="ev-sub">Arus 12 bulan</h3>
            <table class="ev-tabel ev-rapat">
              <thead><tr><th class="kiri">Bulan</th><th>Masuk</th><th>Ditutup</th><th>Inspeksi</th><th>Sisa</th></tr></thead>
              <tbody>
                <tr v-for="t in tren" :key="t.kunci">
                  <td class="kiri">{{ t.bulan }}</td><td>{{ t.hazard }}</td><td>{{ t.ditutup }}</td>
                  <td>{{ t.inspeksi }}</td><td class="tebal">{{ t.sisa }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <h3 class="ev-sub">Prioritas tindak lanjut</h3>
        <table class="ev-tabel">
          <thead>
            <tr><th class="kiri">Kode</th><th>Level</th><th>Status</th><th class="kiri">Lokasi</th><th class="kiri">Perusahaan</th>
                <th class="kiri">Uraian</th><th>Batas akhir</th><th>Lewat</th></tr>
          </thead>
          <tbody>
            <tr v-for="p in prioritas" :key="p.kode">
              <td class="kiri tebal">{{ p.kode }}</td><td>{{ p.level ?? '—' }}</td><td>{{ p.status }}</td>
              <td class="kiri">{{ p.lokasi }}</td><td class="kiri">{{ p.perusahaan }}</td>
              <td class="kiri redup">{{ p.deskripsi }}</td><td>{{ p.batasAkhir ?? '—' }}</td>
              <td :class="{ 'is-bahaya': p.lewatHari }">{{ p.lewatHari ? `${p.lewatHari} hari` : '—' }}</td>
            </tr>
            <tr v-if="!prioritas.length"><td colspan="8" class="redup">Tidak ada temuan terbuka.</td></tr>
          </tbody>
        </table>
      </section>

      <!-- F. Pola -->
      <section class="ev-blok">
        <h2 class="ev-judul">F. Pola Temuan</h2>
        <div class="ev-dua">
          <div>
            <h3 class="ev-sub">Kategori × tingkat risiko</h3>
            <table class="ev-tabel">
              <thead><tr><th class="kiri">Kategori</th><th v-for="k in matriks.kolom" :key="k.label">{{ k.label }}</th><th>Total</th></tr></thead>
              <tbody>
                <tr v-for="b in matriks.baris" :key="b.kategori">
                  <td class="kiri">{{ b.kategori }}</td><td v-for="(n, j) in b.sel" :key="j">{{ n }}</td><td class="tebal">{{ b.total }}</td>
                </tr>
                <tr v-if="!matriks.baris.length"><td :colspan="matriks.kolom.length + 2" class="redup">Belum ada data.</td></tr>
              </tbody>
            </table>
          </div>
          <div>
            <h3 class="ev-sub">Pareto penyebab ({{ pareto.total }} tercatat · {{ pareto.penentu }} penentu ±80%)</h3>
            <table class="ev-tabel">
              <thead><tr><th>Jenis</th><th class="kiri">Penyebab</th><th>n</th><th>%</th><th>Kumulatif</th></tr></thead>
              <tbody>
                <tr v-for="b in pareto.baris" :key="b.jenis + b.label" :class="{ 'is-penentu': b.penentu }">
                  <td>{{ b.jenis }}</td><td class="kiri">{{ b.label }}</td><td>{{ b.nilai }}</td>
                  <td>{{ persen(b.pct) }}</td><td>{{ persen(b.kumulatif) }}</td>
                </tr>
                <tr v-if="!pareto.baris.length"><td colspan="5" class="redup">Belum ada penyebab yang diuraikan.</td></tr>
              </tbody>
            </table>
          </div>
        </div>

        <h3 class="ev-sub">Lokasi paling berbobot risiko (dari {{ lokasi.jumlahLokasi }} lokasi)</h3>
        <table class="ev-tabel">
          <thead>
            <tr><th>#</th><th class="kiri">Lokasi</th><th>Bobot</th><th>Hazard</th><th>Inspeksi</th><th>Tinggi</th>
                <th>Terbuka</th><th>Lewat</th><th>Penutupan</th></tr>
          </thead>
          <tbody>
            <tr v-for="(l, i) in lokasi.baris" :key="l.lokasi">
              <td>{{ i + 1 }}</td><td class="kiri tebal">{{ l.lokasi }}</td><td>{{ l.bobot }}</td><td>{{ l.hazard }}</td>
              <td>{{ l.inspeksi }}</td><td :class="{ 'is-bahaya': l.tinggi }">{{ l.tinggi }}</td><td>{{ l.terbuka }}</td>
              <td :class="{ 'is-bahaya': l.lewat }">{{ l.lewat }}</td><td>{{ persen(l.penutupan) }}</td>
            </tr>
            <tr v-if="!lokasi.baris.length"><td colspan="9" class="redup">Belum ada data.</td></tr>
          </tbody>
        </table>
      </section>

      <!-- G. Rapor -->
      <section class="ev-blok">
        <h2 class="ev-judul">G. Rapor Perusahaan Terlapor</h2>
        <table class="ev-tabel">
          <thead>
            <tr><th>#</th><th class="kiri">Perusahaan</th><th>Indeks</th><th>Grade</th><th>Laporan</th><th>Tinggi</th>
                <th>Terbuka</th><th>Lewat</th><th>Penutupan</th><th>Tepat tenggat</th><th>Rerata hari</th><th>Kepatuhan inspeksi</th></tr>
          </thead>
          <tbody>
            <tr v-for="r in rapor" :key="r.nama">
              <td>{{ r.peringkat }}</td><td class="kiri tebal">{{ r.nama }}</td><td class="tebal">{{ angka(r.skor) }}</td>
              <td :class="`is-${r.nada}`">{{ r.grade ?? '—' }}</td><td>{{ r.total }}</td><td>{{ r.tinggi }}</td>
              <td>{{ r.terbuka }}</td><td :class="{ 'is-bahaya': r.lewat }">{{ r.lewat }}</td>
              <td>{{ persen(r.penutupan) }}</td><td>{{ persen(r.tepat) }}</td><td>{{ angka(r.rerataHari) }}</td>
              <td>{{ persen(r.kepatuhan) }}</td>
            </tr>
            <tr v-if="!rapor.length"><td colspan="12" class="redup">Belum ada data.</td></tr>
          </tbody>
        </table>
      </section>

      <!-- H. Partisipasi, mutu, inspeksi -->
      <section class="ev-blok">
        <h2 class="ev-judul">H. Partisipasi, Mutu Pengendalian, dan Kelengkapan Data</h2>
        <div class="ev-tiga">
          <div>
            <h3 class="ev-sub">Partisipasi ({{ partisipasi.pelapor }} pelapor · {{ angka(partisipasi.rerata) }} laporan/orang)</h3>
            <table class="ev-tabel">
              <thead><tr><th class="kiri">Saluran</th><th>n</th><th>%</th></tr></thead>
              <tbody>
                <tr v-for="s in partisipasi.saluran" :key="s.label"><td class="kiri">{{ s.label }}</td><td>{{ s.nilai }}</td><td>{{ s.pct }}%</td></tr>
              </tbody>
            </table>
            <table class="ev-tabel ev-sela">
              <thead><tr><th class="kiri">Departemen</th><th>Laporan</th><th>Pelapor</th><th>Tinggi</th></tr></thead>
              <tbody>
                <tr v-for="d in partisipasi.departemen" :key="d.label">
                  <td class="kiri">{{ d.label }}</td><td>{{ d.laporan }}</td><td>{{ d.pelapor }}</td><td>{{ d.tinggi }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div>
            <h3 class="ev-sub">Hirarki pengendalian ({{ pengendalian.total }} laporan)</h3>
            <table class="ev-tabel">
              <thead><tr><th class="kiri">Hirarki</th><th>n</th><th>%</th></tr></thead>
              <tbody>
                <tr v-for="p in pengendalian.potong" :key="p.label"><td class="kiri">{{ p.label }}</td><td>{{ p.nilai }}</td><td>{{ p.pct }}%</td></tr>
                <tr class="is-total"><td class="kiri">Pengendalian kuat</td><td colspan="2">{{ persen(pengendalian.kuatPct) }}</td></tr>
                <tr><td class="kiri">Kuat pada risiko tinggi</td><td colspan="2">{{ persen(pengendalian.kuatTinggiPct) }}</td></tr>
              </tbody>
            </table>
            <h3 class="ev-sub">Waktu temuan</h3>
            <table class="ev-tabel">
              <thead><tr><th class="kiri">Blok jam</th><th>n</th></tr></thead>
              <tbody>
                <tr v-for="b in waktu.blok" :key="b.label"><td class="kiri">{{ b.label }} ({{ b.rentang }})</td><td>{{ b.nilai }}</td></tr>
                <tr v-if="waktu.tanpaJam"><td class="kiri redup">Tanpa jam</td><td>{{ waktu.tanpaJam }}</td></tr>
              </tbody>
            </table>
          </div>
          <div>
            <h3 class="ev-sub">Kelengkapan data · {{ persen(kualitas.skor) }}</h3>
            <table class="ev-tabel">
              <thead><tr><th class="kiri">Isian</th><th>Terisi</th><th>%</th></tr></thead>
              <tbody>
                <tr v-for="b in kualitas.baris" :key="b.kunci">
                  <td class="kiri">{{ b.label }}</td><td>{{ b.terisi }}/{{ b.dasar }}</td><td>{{ persen(b.pct) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- I. Inspeksi & berulang -->
      <section class="ev-blok">
        <h2 class="ev-judul">I. Inspeksi dan Temuan Berulang</h2>
        <div class="ev-dua">
          <div>
            <table class="ev-tabel ev-identitas">
              <tbody>
                <tr><th>Inspeksi dijalankan</th><td>{{ inspeksi.dijalankan }}</td><th>Butir diperiksa</th><td>{{ inspeksi.diperiksa }}</td></tr>
                <tr><th>Sesuai / tidak sesuai</th><td>{{ inspeksi.sesuai }} / {{ inspeksi.tidakSesuai }}</td><th>N/A</th><td>{{ inspeksi.na }}</td></tr>
                <tr><th>Kepatuhan</th><td class="tebal">{{ persen(inspeksi.kepatuhan) }}</td><th>Dinaikkan jadi hazard</th><td>{{ persen(inspeksi.dinaikkanPct) }}</td></tr>
                <tr><th>Tinggi belum dinaikkan</th><td :class="{ 'is-bahaya': inspeksi.tinggiBelumNaik }" colspan="3">{{ inspeksi.tinggiBelumNaik }}</td></tr>
              </tbody>
            </table>
            <table class="ev-tabel ev-sela">
              <thead><tr><th class="kiri">Parameter paling sering tidak sesuai</th><th>n</th></tr></thead>
              <tbody>
                <tr v-for="p in inspeksi.parameter" :key="p.label"><td class="kiri">{{ p.label }}</td><td>{{ p.nilai }}</td></tr>
                <tr v-if="!inspeksi.parameter.length"><td colspan="2" class="redup">Tidak ada butir tidak sesuai.</td></tr>
              </tbody>
            </table>
          </div>
          <div>
            <table class="ev-tabel ev-identitas">
              <tbody>
                <tr><th>Kelompok berulang ({{ berulang.bulan }} bln)</th><td>{{ berulang.kelompok }}</td></tr>
                <tr><th>Temuan terlibat</th><td>{{ berulang.terlibat }}</td></tr>
                <tr><th>Kambuh sesudah ditangani</th><td :class="{ 'is-bahaya': berulang.kambuh }">{{ berulang.kambuh }}</td></tr>
                <tr><th>Berulang ≥ 3 bulan</th><td>{{ berulang.menahun }}</td></tr>
              </tbody>
            </table>
            <table class="ev-tabel ev-sela">
              <thead><tr><th class="kiri">Kelompok teratas</th><th>n</th><th>Bulan</th><th>Kambuh</th></tr></thead>
              <tbody>
                <tr v-for="g in berulang.teratas" :key="g.sumber + g.lokasi + g.perihal">
                  <td class="kiri">{{ g.perihal }} — {{ g.lokasi }}</td><td>{{ g.jumlah }}</td><td>{{ g.bulan }}</td><td>{{ g.kambuh }}</td>
                </tr>
                <tr v-if="!berulang.teratas.length"><td colspan="4" class="redup">Tidak ada temuan berulang.</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- tanda tangan -->
      <div class="ev-ttd">
        <div v-for="peran in ['Disusun oleh', 'Diperiksa oleh', 'Disetujui oleh']" :key="peran" class="ev-ttd-kotak">
          <p class="ev-ttd-peran">{{ peran }}</p>
          <div class="ev-ttd-ruang"></div>
          <p class="ev-ttd-nama">&nbsp;</p>
          <p class="ev-ttd-jabatan">Nama / jabatan / tanggal</p>
        </div>
      </div>
    </article>
  </PrintShell>
</template>

<style scoped>
.ev-lembar {
  background: #fff; padding: 1.4rem 1.6rem 1.6rem;
  font-size: 9.5px; color: #1B1817; line-height: 1.38;
}

.ev-kepala { text-align: center; border-bottom: 1px solid #D6D3D1; padding: .35rem 0 .55rem; margin-bottom: .6rem; }
.ev-kecil { font-size: 8.5px; color: #78716C; }
.ev-periode { font-size: 14px; font-weight: 800; margin: .1rem 0; }

.ev-blok { margin-bottom: .7rem; break-inside: auto; }
.ev-judul {
  background: #1C1917; color: #E7E5E4; font-size: 8.5px; font-weight: 800; letter-spacing: .06em;
  text-transform: uppercase; padding: .22rem .5rem; margin-bottom: .35rem;
}
.ev-sub { font-size: 8.5px; font-weight: 800; text-transform: uppercase; color: #57534E; margin: .45rem 0 .2rem; }
.ev-catatan { font-size: 8px; color: #78716C; margin-top: .25rem; }

.ev-tabel { width: 100%; border-collapse: collapse; break-inside: auto; }
.ev-tabel th, .ev-tabel td { border: 1px solid #D6D3D1; padding: .16rem .32rem; text-align: right; vertical-align: top; }
.ev-tabel thead th {
  background: #F5F5F4; font-size: 7.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .03em;
  text-align: right;
}
.ev-tabel tr { break-inside: avoid; page-break-inside: avoid; }
.ev-tabel .kiri { text-align: left; }
.ev-tabel .tebal { font-weight: 700; }
.ev-tabel .redup { color: #78716C; }
.ev-tabel tr.is-total td { background: #FAFAF9; font-weight: 700; }
.ev-tabel tr.is-penentu td { font-weight: 700; }
.ev-rapat td, .ev-rapat th { padding-top: .1rem; padding-bottom: .1rem; }
.ev-sela { margin-top: .35rem; }

.ev-identitas th {
  width: 18%; background: #F5F5F4; text-align: left; font-size: 7.5px; font-weight: 800;
  text-transform: uppercase; letter-spacing: .03em;
}
.ev-identitas td { text-align: left; }

.ev-indeks { display: grid; grid-template-columns: 9.5rem 1fr; gap: .6rem; align-items: start; }
.ev-skor {
  display: flex; flex-direction: column; align-items: center; gap: .1rem; text-align: center;
  border: 1.5px solid; border-radius: 6px; padding: .5rem .4rem;
}
.ev-skor-angka { font-size: 26px; font-weight: 800; line-height: 1; }
.ev-skor-dari { font-size: 8px; color: #78716C; }
.ev-skor-grade { font-size: 10.5px; font-weight: 800; }

.is-baik { color: #15803D; border-color: #15803D; }
.is-perhatian { color: #B45309; border-color: #B45309; }
.is-bahaya { color: #B91C1C; border-color: #B91C1C; font-weight: 700; }
.is-netral { color: #57534E; border-color: #A8A29E; }

.ev-simpulan { margin: 0; padding-left: 1.1rem; }
.ev-simpulan li { list-style: decimal; margin-bottom: .28rem; break-inside: avoid; page-break-inside: avoid; }
.ev-tanda {
  display: inline-block; font-size: 7px; font-weight: 800; text-transform: uppercase; letter-spacing: .05em;
  border: 1px solid; border-radius: 99px; padding: 0 .35rem; margin-right: .25rem;
}
.ev-aksi { display: block; color: #44403C; margin-top: .08rem; }

.ev-dua { display: grid; grid-template-columns: 1fr 1fr; gap: .6rem; margin-top: .35rem; }
.ev-tiga { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .55rem; }

.ev-ttd {
  display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .9rem;
  margin-top: .9rem; break-inside: avoid; page-break-inside: avoid;
}
.ev-ttd-kotak { text-align: center; }
.ev-ttd-peran { font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #57534E; }
.ev-ttd-ruang { height: 2.4rem; }
.ev-ttd-nama { border-top: 1px solid #1B1817; padding-top: .15rem; font-weight: 700; }
.ev-ttd-jabatan { font-size: 8px; color: #57534E; }

@media print {
  .ev-lembar { padding: 0; }
  .ev-judul { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .ev-tabel thead th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}
</style>
