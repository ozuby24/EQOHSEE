<script setup lang="ts">
/*
  Dashboard PROPERTIA.

  Empat angka yang dibaca direksi developer lebih dulu: stok kavling,
  penjualan, uang yang sudah masuk terhadap piutang, dan progres
  pembangunan. Lalu status kavling, funnel lead, penjualan per bulan,
  KPR, kinerja campaign, dan pengingat terpusat.
*/
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Panggung from '../../Components/Energi/Panggung.vue';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import Lencana from '../../Components/Aplikasi/Lencana.vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Donat from '../../Grafik/Donat.vue';
import Kolom from '../../Grafik/Kolom.vue';
import Batang from '../../Grafik/Batang.vue';
import { n, rp, tgl } from '../../energi';

const props = propHalaman();
const d = computed(() => props.dasbor ?? {});
const k = computed(() => d.value.kartu ?? {});

const stat = computed(() => [
  { label: 'Kavling tersedia', nilai: n(k.value.tersedia, 0), satuan: `dari ${n(k.value.kavling, 0)}`, ikon: 'map-pin', catatan: `Nilai stok ${rp(k.value.nilaiTersedia)} · ${n(k.value.terjual, 0)} terjual` },
  { label: 'Penjualan', nilai: rp(k.value.nilaiPenjualan), ikon: 'hand-coins', catatan: `${n(k.value.penjualan, 0)} unit · ${n(k.value.penjualanBulanIni, 0)} bulan ini` },
  { label: 'Pembayaran diterima', nilai: rp(k.value.diterima), ikon: 'banknote',
    catatan: k.value.telat ? `${k.value.telat} tagihan lewat jatuh tempo (${rp(k.value.nilaiTelat)})` : `Piutang berjalan ${rp(k.value.piutang)}` },
  { label: 'Progres pembangunan', nilai: k.value.progres === null ? '—' : n(k.value.progres, 0), satuan: k.value.progres === null ? null : '%', ikon: 'hard-hat',
    catatan: `${n(k.value.dibangun, 0)} dibangun · ${n(k.value.siap, 0)} siap${k.value.terlambat ? ` · ${k.value.terlambat} terlambat` : ''}` },
]);
const lencana = computed(() => [
  `${n(k.value.leadAktif, 0)} lead aktif`,
  ...(k.value.konversi !== null ? [`Konversi ${n(k.value.konversi, 1)}%`] : []),
  ...(k.value.menungguVerifikasi ? [`${k.value.menungguVerifikasi} pembayaran menunggu verifikasi`] : []),
]);

const statusKavling = computed(() => (d.value.statusKavling ?? []).filter((s: any) => s.nilai > 0));
const funnel = computed(() => (d.value.funnel ?? []).filter((f: any) => f.tahap !== 'Batal').map((f: any) => ({ label: f.tahap, nilai: f.n, url: '/propertia/pipeline' })));
const batal = computed(() => (d.value.funnel ?? []).find((f: any) => f.tahap === 'Batal')?.n ?? 0);
const bulanan = computed(() => d.value.bulanan ?? { label: [], nilai: [], unit: [] });
const sumber = computed(() => (d.value.sumber ?? []).map((s: any) => ({ label: s.label, nilai: s.nilai })));
const kpr = computed(() => (d.value.kpr ?? []).map((s: any) => ({ label: s.label, nilai: s.nilai, url: '/propertia/kpr' })));
const pengingat = computed(() => d.value.pengingat ?? []);

const akses = [
  { slug: 'site-plan', label: 'Site Plan', ket: 'Status kavling per blok', ikon: 'map' },
  { slug: 'pipeline', label: 'Pipeline', ket: 'Lead per tahap', ikon: 'workflow' },
  { slug: 'booking', label: 'Booking', ket: 'Kunci kavling', ikon: 'lock' },
  { slug: 'kpr', label: 'KPR & SP3K', ket: 'Pengajuan ke bank', ikon: 'landmark' },
  { slug: 'pembayaran', label: 'Pembayaran', ket: 'Tagihan & verifikasi', ikon: 'banknote' },
  { slug: 'unit', label: 'Progres & Biaya per Unit', ket: 'Anggaran vs realisasi', ikon: 'hard-hat' },
];
const NADA: Record<string, string> = { merah: 'pr-merah', emas: 'pr-emas', biru: 'pr-biru', ungu: 'pr-ungu', toska: 'pr-toska' };
</script>

<template>
  <Head title="PROPERTIA — Dashboard" />
  <div class="space-y-5">
    <section class="flex flex-wrap items-center justify-end gap-3">
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <Panggung tema="propertia" judul="Satu sistem, semua terhubung" :sub="`PROPERTIA · ${props.namaPerusahaan}`" :stat="stat" :lencana="lencana" />

    <section class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]">
      <KartuGrafik judul="Status kavling" catatan="Warna yang sama dengan site plan" :angka="`${n(k.kavling, 0)} unit`">
        <Donat v-if="statusKavling.length" :bagian="statusKavling" :tengah="n(k.kavling, 0)" tengah-label="kavling" />
        <p v-else class="text-[12px] text-stone-400 py-6 text-center">Belum ada kavling. <Link href="/propertia/kavling" class="underline">Tambah kavling</Link></p>
      </KartuGrafik>
      <KartuGrafik judul="Penjualan per bulan" :catatan="`Nilai penjualan selain yang batal, dua belas bulan terakhir — ${n(bulanan.unit.reduce((a: number, b: number) => a + b, 0), 0)} unit`" :angka="rp(k.nilaiPenjualan)">
        <Kolom :label="bulanan.label" :deret="[{ nama: 'Nilai penjualan (Rp)', nilai: bulanan.nilai, warna: '#0466C8' }]" :tinggi="210" />
      </KartuGrafik>
    </section>

    <section class="grid gap-4 xl:grid-cols-3">
      <KartuGrafik judul="Funnel lead" :catatan="`Lead per tahap pipeline${batal ? ` · ${batal} batal` : ''} — klik untuk membuka pipeline`" :angka="k.konversi !== null ? `Konversi ${n(k.konversi, 1)}%` : null">
        <Batang v-if="funnel.some((f: any) => f.nilai > 0)" :baris="funnel" satuan="lead" apa-adanya />
        <p v-else class="text-[12px] text-stone-400 py-6 text-center">Belum ada lead.</p>
      </KartuGrafik>
      <KartuGrafik judul="Sumber lead" catatan="Asal calon pembeli" :angka="`${n(k.leadBulanIni, 0)} bulan ini`">
        <Donat v-if="sumber.length" :bagian="sumber" />
        <p v-else class="text-[12px] text-stone-400 py-6 text-center">Belum ada lead.</p>
      </KartuGrafik>
      <KartuGrafik judul="KPR per status" catatan="Dari draft sampai SP3K terbit dan akad">
        <Batang v-if="kpr.length" :baris="kpr" satuan="berkas" apa-adanya />
        <p v-else class="text-[12px] text-stone-400 py-6 text-center">Belum ada pengajuan KPR.</p>
      </KartuGrafik>
    </section>

    <section class="grid gap-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)] items-start">
      <Kartu judul="Pengingat" :ket="`${pengingat.length} butir — tagihan, booking, tindak lanjut, legal, kasbon`" ikon="bell-ring" warna="amber" rapat>
        <ul class="divide-y divide-stone-100 text-[12.5px] max-h-[420px] overflow-y-auto">
          <li v-for="(p, i) in pengingat" :key="i" class="px-5 py-2.5 flex items-start gap-3">
            <span class="pr-titik" :class="NADA[p.nada]" />
            <div class="min-w-0 grow">
              <Link :href="`/propertia/${p.slug}`" class="font-bold text-cam-ink hover:underline">{{ p.judul }}</Link>
              <p class="text-[11.5px] text-stone-500">{{ p.jenis }}<template v-if="p.ket"> · {{ p.ket }}</template></p>
            </div>
            <span class="text-[11px] text-stone-500 whitespace-nowrap num">{{ tgl(p.tanggal) }}</span>
          </li>
          <li v-if="!pengingat.length" class="px-5 py-6 text-center text-stone-400">Tidak ada yang perlu ditangani.</li>
        </ul>
      </Kartu>

      <Kartu judul="Kinerja campaign" ket="Biaya per lead dari lead yang menyebut nama campaign" ikon="target" warna="biru" rapat>
        <div class="overflow-x-auto">
          <table class="w-full text-[12.5px] pr-tabel">
            <thead><tr><th>Campaign</th><th class="text-right">Lead</th><th class="text-right">Booking+</th><th class="text-right">Biaya/lead</th></tr></thead>
            <tbody class="divide-y divide-stone-100">
              <tr v-for="c in d.campaign ?? []" :key="c.nama">
                <td><p class="font-bold text-cam-ink">{{ c.nama }}</p><p class="text-[11px] text-stone-500">{{ c.kanal || '—' }} · <Lencana :nilai="c.status" :nada="props.aplikasi.lencana" /></p></td>
                <td class="text-right num">{{ n(c.lead, 0) }}<span v-if="c.target" class="text-stone-400"> / {{ n(c.target, 0) }}</span></td>
                <td class="text-right num">{{ n(c.booking, 0) }}</td>
                <td class="text-right num">{{ c.cpl === null ? '—' : rp(c.cpl) }}</td>
              </tr>
              <tr v-if="!(d.campaign ?? []).length"><td colspan="4" class="px-5 py-6 text-center text-stone-400">Belum ada campaign.</td></tr>
            </tbody>
          </table>
        </div>
      </Kartu>
    </section>

    <section>
      <h2 class="text-[15px] font-black text-cam-ink mb-2">Akses cepat</h2>
      <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <Link v-for="a in akses" :key="a.slug" :href="`/propertia/${a.slug}`" class="pr-akses">
          <span class="pr-akses-ikon"><Ikon :nama="a.ikon" :ukuran="18" /></span>
          <span><b class="block text-[13px] text-cam-ink">{{ a.label }}</b><span class="text-[11.5px] text-stone-500">{{ a.ket }}</span></span>
        </Link>
      </div>
    </section>
  </div>
</template>

<style scoped>
.pr-tabel thead th { text-align: left; font-size: 11px; font-weight: 700; color: #78716C; padding: 8px 12px; background: #FAFAF9; white-space: nowrap; }
.pr-tabel thead th.text-right { text-align: right; }
.pr-tabel td { padding: 9px 12px; vertical-align: top; }
.pr-tabel th:first-child, .pr-tabel td:first-child { padding-left: 20px; }
.pr-titik { width: 9px; height: 9px; border-radius: 999px; margin-top: 5px; flex: none; background: #94A3B8; }
.pr-merah { background: #DC2626; } .pr-emas { background: #F59E0B; } .pr-biru { background: #2551EB; } .pr-ungu { background: #7C3AED; } .pr-toska { background: #0D9488; }
.pr-akses { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-radius: 16px; background: #fff; border: 1px solid #E7E5E4; transition: border-color .15s, transform .15s; }
.pr-akses:hover { border-color: #0484FC; transform: translateY(-1px); }
.pr-akses-ikon { width: 38px; height: 38px; border-radius: 12px; display: grid; place-items: center; background: #EAF3FE; color: #0466C8; flex: none; }
:root[data-tema="gelap"] .pr-tabel thead th { background: #20272B; color: #93A1A8; }
:root[data-tema="gelap"] .pr-akses { background: #1B2124; border-color: #2E373C; }
:root[data-tema="gelap"] .pr-akses-ikon { background: #132238; color: #BFD5FA; }
</style>
