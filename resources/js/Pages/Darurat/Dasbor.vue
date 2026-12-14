<script setup lang="ts">
/**
 * Tanggap Darurat — dasbor kesiapan.
 *
 * Empat angka menjawab empat pertanyaan yang ditanyakan inspektur dan
 * auditor: berapa sarana yang benar-benar siap hari ini, berapa latihan
 * program tahun ini yang sudah terlaksana, berapa evakuasi yang selesai
 * dalam target, dan berapa anggota tim yang sertifikatnya masih berlaku.
 * Di bawahnya daftar yang perlu dikerjakan, bukan daftar semua data.
 *
 * Update 64: panel organisasi ERT. Siapa yang siaga pada shift ini
 * beserta nomornya, jabatan struktur yang sudah terisi, dan anggota yang
 * siap penuh terhadap kompetensi wajib regunya.
 *
 * Update 65: keadaan darurat yang sedang berjalan tampil paling atas,
 * di atas angka kesiapan, beserta ringkasan aktivasi tahun berjalan.
 */
import { Head, Link } from '@inertiajs/vue3';
import Donat from '../../Grafik/Donat.vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Kolom from '../../Grafik/Kolom.vue';

interface Ringkas {
  sarana: { siap: number; total: number };
  latihan: { terlaksana: number; program: number; tahun: number };
  evakuasi: { dalamTarget: number; terukur: number };
  anggota: { siap: number; total: number };
  tindakLanjut: number;
}
interface SaranaMasalah { kode: string; nama: string; lokasi: string | null; status: string; labelStatus: string; alasan: string; urlCek: string }
interface Latihan { id: number; kode: string; jenis: string; skenario: string; rencana: string | null; labelStatus: string; url: string }
interface Tl { id: number; judul: string; prioritas: string; target: string | null; terlambat: boolean }

const props = defineProps<{
  judul: string;
  subjudul: string;
  ringkas: Ringkas;
  sarana: SaranaMasalah[];
  belumDilatih: Array<{ kode: string; nama: string; tingkat: number; rentang: string }>;
  latihan: Latihan[];
  tindakLanjut: Tl[];
  organisasi: {
    shift: string; jumlahSiaga: number; leaderSiaga: boolean;
    siaga: Array<{ id: number; nama: string; posisi: string; telepon: string | null; mitra: string | null; zona: string | null }>;
    posisi: { terisi: number; total: number };
    kompetensi: { siap: number; segera: number; belum: number };
    zona: number; mitra: number;
  };
  aktivasi: {
    terbuka: Array<{ id: number; nomor: string; judul: string; tingkat: number; simulasi: boolean; labelStatus: string; lokasi: string; sejak: string; korban: number; url: string }>;
    tahun: number; jumlah: number; responRata: string | null; triase: Record<string, number>;
  };
  tren: {
    label: string[]; nyata: number[]; simulasi: number[]; latihan: number[]; sesi: number[]; lulus: number[]; persenLulus: (number | null)[];
    ujian: { sesi: number; lulus: number; rata: number | null; soal: number; paket: number; papan: number };
  };
  tautan: {
    skenario: string; tim: string; sarana: string; latihan: string; kontak: string; ert: string;
    struktur: string; roster: string; zona: string; kompetensi: string; peralatan: string;
    aktivasi: string; medis: string; bank: string; ujian: string; papan: string;
  };
}>();

const persen = (a: number, b: number) => (b > 0 ? Math.round((a / b) * 100) : 0);

const kpi = [
  { label: 'Sarana siap', nilai: `${props.ringkas.sarana.siap}/${props.ringkas.sarana.total}`, p: persen(props.ringkas.sarana.siap, props.ringkas.sarana.total) },
  { label: `Latihan ${props.ringkas.latihan.tahun} terlaksana`, nilai: `${props.ringkas.latihan.terlaksana}/${props.ringkas.latihan.program}`, p: persen(props.ringkas.latihan.terlaksana, props.ringkas.latihan.program) },
  { label: 'Evakuasi dalam target', nilai: `${props.ringkas.evakuasi.dalamTarget}/${props.ringkas.evakuasi.terukur}`, p: persen(props.ringkas.evakuasi.dalamTarget, props.ringkas.evakuasi.terukur) },
  { label: 'Anggota tim bersertifikat berlaku', nilai: `${props.ringkas.anggota.siap}/${props.ringkas.anggota.total}`, p: persen(props.ringkas.anggota.siap, props.ringkas.anggota.total) },
];

const menu = [
  { label: 'Aktivasi & ECC', ket: 'Laporan ETHANE, korban, log', href: props.tautan.aktivasi },
  { label: 'Panduan Medis', ket: 'Triase P1–P4, golden time', href: props.tautan.medis },
  { label: 'Skenario', ket: 'Potensi darurat dan prosedurnya', href: props.tautan.skenario },
  { label: 'Tim Tanggap Darurat', ket: 'Regu, anggota, sertifikat', href: props.tautan.tim },
  { label: 'Sarana', ket: 'APAR, hydrant, P3K, titik kumpul', href: props.tautan.sarana },
  { label: 'Program Latihan', ket: 'Rencana dan laporan latihan', href: props.tautan.latihan },
  { label: 'Kontak Darurat', ket: 'Rumah sakit, pemadam, instansi', href: props.tautan.kontak },
  { label: 'Struktur Komando', ket: 'ERMC, ERC, ECC, fungsi, mitra', href: props.tautan.struktur },
  { label: 'Roster Jaga', ket: 'Siapa siaga per shift', href: props.tautan.roster },
  { label: 'Zona & Pos FAR', ket: 'Cakupan ambulans, waktu tempuh', href: props.tautan.zona },
  { label: 'Kompetensi ERT', ket: 'Sertifikat, pelatihan, MCU', href: props.tautan.kompetensi },
  { label: 'Peralatan Rescue', ket: 'SCBA, gas detector, AED', href: props.tautan.peralatan },
  { label: 'Bank Soal', ket: 'Impor soal per bab', href: props.tautan.bank },
  { label: 'Ujian ERT', ket: 'Paket ujian dan nilai', href: props.tautan.ujian },
  { label: 'Papan Siaga (QR)', ket: 'Halaman publik pos dan layar', href: props.tautan.papan },
];

const t = props.tren;
const deretRespon = [
  { nama: 'Darurat nyata', nilai: t.nyata, warna: '#DC2626' },
  { nama: 'Simulasi', nilai: t.simulasi, warna: '#F59E0B' },
  { nama: 'Latihan terlaksana', nilai: t.latihan, warna: '#0F8A9D' },
];
const deretUjian = [
  { nama: 'Lulus', nilai: t.lulus, warna: '#16A34A' },
  { nama: 'Belum lulus', nilai: t.sesi.map((n, i) => n - (t.lulus[i] ?? 0)), warna: '#DC2626' },
];
const bagianTriase = ['P1', 'P2', 'P3', 'P4'].map((k, i) => ({
  label: k, nilai: props.aktivasi.triase[k] ?? 0, warna: ['#DC2626', '#EA580C', '#F59E0B', '#16A34A'][i],
}));
const totalTriase = bagianTriase.reduce((j, b) => j + b.nilai, 0);
const persenLulusTotal = t.ujian.sesi ? Math.round((t.ujian.lulus / t.ujian.sesi) * 100) : null;

const urutTriase = ['P1', 'P2', 'P3', 'P4'];
const nadaTriase: Record<string, string> = {
  P1: 'bg-red-600 text-white', P2: 'bg-orange-500 text-white', P3: 'bg-amber-400 text-amber-950', P4: 'bg-emerald-500 text-white',
};

const o = props.organisasi;
const totalKomp = o.kompetensi.siap + o.kompetensi.segera + o.kompetensi.belum;
const lebar = (n: number) => (totalKomp > 0 ? `${(n / totalKomp) * 100}%` : '0%');

const warna = (p: number) => (p >= 90 ? '#16A34A' : p >= 70 ? '#D97706' : '#DC2626');
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
</script>

<template>
  <Head :title="judul" />

  <div class="space-y-5">
    <section v-if="aktivasi.terbuka.length" class="rounded-2xl border border-red-100 bg-red-50 p-4">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
        <h3 class="text-[13.5px] font-bold text-red-700">Keadaan darurat berjalan</h3>
        <Link :href="tautan.aktivasi" class="text-[12px] font-bold text-red-700 hover:underline py-1">Semua aktivasi</Link>
      </div>
      <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
        <Link v-for="t in aktivasi.terbuka" :key="t.id" :href="t.url" class="block rounded-xl bg-white border border-red-100 px-3.5 py-2.5 hover:shadow-card">
          <div class="text-[11px] font-bold text-red-700">{{ t.nomor }} · {{ t.labelStatus }} · tingkat {{ t.tingkat }}<template v-if="t.simulasi"> · simulasi</template></div>
          <div class="text-[13px] font-bold text-cam-ink">{{ t.judul }}</div>
          <div class="text-[11.5px] text-stone-500">{{ t.lokasi }} · sejak {{ t.sejak }} · {{ t.korban }} korban</div>
        </Link>
      </div>
    </section>

    <div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
      <div v-for="k in kpi" :key="k.label" class="bg-white rounded-2xl shadow-card border border-stone-100 p-4">
        <div class="stat stat-sm leading-none" :style="{ color: warna(k.p) }">{{ k.nilai }}</div>
        <div class="text-[11px] text-stone-400 mt-1.5 leading-snug">{{ k.label }}</div>
      </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-[1.3fr_1fr]">
      <section class="rounded-2xl p-5 text-white shadow-card" style="background: linear-gradient(135deg, #7f1d1d, #b91c1c 55%, #ea580c)">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h2 class="text-[14px] font-bold">Siaga sekarang · shift {{ o.shift }}</h2>
          <Link :href="tautan.roster" class="text-[12px] font-bold text-amber-200 hover:underline py-1">Roster lengkap</Link>
        </div>
        <p v-if="o.jumlahSiaga && !o.leaderSiaga" class="mt-1 text-[11.5px] font-bold text-amber-200">Tidak ada leader dalam roster shift ini.</p>
        <ul v-if="o.siaga.length" class="mt-3 grid gap-2 sm:grid-cols-2">
          <li v-for="s in o.siaga" :key="s.id" class="rounded-xl bg-white/10 border border-white/15 px-3 py-2">
            <div class="text-[10.5px] uppercase tracking-wide text-white/70 font-bold">{{ s.posisi }}<template v-if="s.mitra"> · {{ s.mitra }}</template><template v-if="s.zona"> · {{ s.zona }}</template></div>
            <div class="text-[13px] font-bold">{{ s.nama }}</div>
            <a v-if="s.telepon" :href="'tel:' + s.telepon" class="inline-block py-0.5 text-[12px] font-bold text-amber-200 hover:underline">{{ s.telepon }}</a>
          </li>
        </ul>
        <p v-else class="mt-2 text-[12.5px] text-white/85">Belum ada roster untuk shift ini.</p>
        <p v-if="o.jumlahSiaga > o.siaga.length" class="mt-2 text-[11.5px] text-white/75">dan {{ o.jumlahSiaga - o.siaga.length }} orang lainnya.</p>
      </section>

      <section :class="kartu" class="space-y-4">
        <h2 class="text-[13.5px] font-bold text-cam-ink">Organisasi ERT</h2>
        <div>
          <div class="flex items-baseline justify-between text-[12px]">
            <span class="text-stone-500">Anggota siap penuh</span>
            <Link :href="tautan.kompetensi" class="font-bold text-cam-lime-deep hover:underline">{{ o.kompetensi.siap }}/{{ totalKomp }}</Link>
          </div>
          <div class="mt-1.5 flex h-2.5 rounded-full overflow-hidden bg-stone-100" role="img"
               :aria-label="`${o.kompetensi.siap} siap penuh, ${o.kompetensi.segera} segera habis, ${o.kompetensi.belum} belum siap`">
            <div class="bg-emerald-500" :style="{ width: lebar(o.kompetensi.siap) }" />
            <div class="bg-amber-400" :style="{ width: lebar(o.kompetensi.segera) }" />
            <div class="bg-red-500" :style="{ width: lebar(o.kompetensi.belum) }" />
          </div>
          <div class="mt-1 text-[11px] text-stone-400">{{ o.kompetensi.segera }} segera habis · {{ o.kompetensi.belum }} belum siap</div>
        </div>
        <dl class="grid grid-cols-3 gap-3 text-center">
          <div class="rounded-xl bg-stone-50 p-3">
            <dt class="text-[10.5px] text-stone-400">Jabatan terisi</dt>
            <dd class="stat stat-sm leading-none mt-1" :class="o.posisi.total && o.posisi.terisi === o.posisi.total ? 'text-emerald-600' : 'text-amber-600'">{{ o.posisi.terisi }}/{{ o.posisi.total }}</dd>
          </div>
          <div class="rounded-xl bg-stone-50 p-3">
            <dt class="text-[10.5px] text-stone-400">Zona Pos FAR</dt>
            <dd class="stat stat-sm leading-none mt-1 text-cam-ink">{{ o.zona }}</dd>
          </div>
          <div class="rounded-xl bg-stone-50 p-3">
            <dt class="text-[10.5px] text-stone-400">Mitra aktif</dt>
            <dd class="stat stat-sm leading-none mt-1 text-cam-ink">{{ o.mitra }}</dd>
          </div>
        </dl>
      </section>
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
      <KartuGrafik class="lg:col-span-2" judul="Respon dan latihan 12 bulan" catatan="Aktivasi darurat nyata, simulasi, dan latihan yang terlaksana per bulan" :angka="aktivasi.responRata ? `respon rata-rata ${aktivasi.responRata}` : null">
        <Kolom :label="t.label" :deret="deretRespon" :tinggi="210" />
      </KartuGrafik>
      <KartuGrafik :judul="`Triase korban ${aktivasi.tahun}`" catatan="Korban kejadian nyata menurut kategori triase" :angka="`${aktivasi.jumlah} kejadian`">
        <Donat v-if="totalTriase" :bagian="bagianTriase" tengah-label="korban" />
        <p v-else class="text-[12px] text-stone-400">Belum ada korban tercatat tahun ini.</p>
      </KartuGrafik>
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
      <KartuGrafik class="lg:col-span-2" judul="Uji kompetensi ERT 12 bulan" catatan="Peserta lulus dan belum lulus, garis menunjukkan persentase kelulusan" :angka="persenLulusTotal !== null ? `${persenLulusTotal}% lulus` : null">
        <Kolom :label="t.label" :deret="deretUjian" :garis="{ nama: 'Kelulusan', nilai: t.persenLulus, warna: '#0F172A' }" satuan="peserta" :tinggi="210" />
      </KartuGrafik>
      <section :class="kartu" class="space-y-3">
        <div class="flex items-center justify-between gap-3">
          <h2 class="text-[13.5px] font-bold text-cam-ink">Uji kompetensi dan papan</h2>
          <Link :href="tautan.ujian" class="text-[12px] font-bold text-cam-lime-deep hover:underline">Ujian</Link>
        </div>
        <dl class="grid grid-cols-2 gap-3 text-center">
          <div class="rounded-xl bg-stone-50 p-3"><dt class="text-[10.5px] text-stone-400">Peserta 12 bulan</dt><dd class="stat stat-sm leading-none mt-1 text-cam-ink">{{ t.ujian.sesi }}</dd></div>
          <div class="rounded-xl bg-stone-50 p-3"><dt class="text-[10.5px] text-stone-400">Nilai rata-rata</dt><dd class="stat stat-sm leading-none mt-1 text-cam-ink">{{ t.ujian.rata ?? '—' }}</dd></div>
          <div class="rounded-xl bg-stone-50 p-3"><dt class="text-[10.5px] text-stone-400">Soal aktif</dt><dd class="stat stat-sm leading-none mt-1 text-cam-ink">{{ t.ujian.soal }}</dd></div>
          <div class="rounded-xl bg-stone-50 p-3"><dt class="text-[10.5px] text-stone-400">Paket terbuka</dt><dd class="stat stat-sm leading-none mt-1 text-cam-ink">{{ t.ujian.paket }}</dd></div>
        </dl>
        <Link :href="tautan.papan" class="flex items-center justify-between rounded-xl border border-stone-200 px-3.5 py-2.5 hover:bg-stone-50">
          <span class="text-[12.5px] font-bold text-cam-ink">Papan siaga QR aktif</span>
          <span class="stat stat-sm leading-none text-cam-ink">{{ t.ujian.papan }}</span>
        </Link>
      </section>
    </div>

    <div class="grid gap-3 grid-cols-2 sm:grid-cols-3 lg:grid-cols-5">
      <Link v-for="m in menu" :key="m.label" :href="m.href"
            class="block bg-white rounded-2xl shadow-card border border-stone-100 p-4 hover:border-cam-lime/40 transition">
        <div class="text-[13px] font-bold text-cam-ink">{{ m.label }}</div>
        <div class="text-[11px] text-stone-400 mt-0.5 leading-snug">{{ m.ket }}</div>
      </Link>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
      <section :class="kartu">
        <div class="flex items-center justify-between gap-3 mb-3">
          <h2 class="text-[13.5px] font-bold text-cam-ink">Sarana yang tidak siap</h2>
          <Link :href="tautan.sarana" class="text-[12px] font-bold text-cam-lime-deep hover:underline">Semua sarana</Link>
        </div>
        <ul v-if="sarana.length" class="divide-y divide-stone-100">
          <li v-for="s in sarana" :key="s.kode" class="py-2.5 flex items-start justify-between gap-3">
            <div class="min-w-0">
              <div class="text-[12.5px] font-bold text-cam-ink">{{ s.kode }} · {{ s.nama }}</div>
              <div class="text-[11px] text-stone-400">{{ s.alasan }}<template v-if="s.lokasi"> · {{ s.lokasi }}</template></div>
            </div>
            <Link :href="s.urlCek" class="shrink-0 rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50">Cek</Link>
          </li>
        </ul>
        <p v-else class="text-[12px] text-stone-400">Semua sarana siap.</p>
      </section>

      <section :class="kartu">
        <div class="flex items-center justify-between gap-3 mb-3">
          <h2 class="text-[13.5px] font-bold text-cam-ink">Latihan berikutnya</h2>
          <Link :href="tautan.latihan" class="text-[12px] font-bold text-cam-lime-deep hover:underline">Program latihan</Link>
        </div>
        <ul v-if="latihan.length" class="divide-y divide-stone-100">
          <li v-for="l in latihan" :key="l.id" class="py-2.5">
            <Link :href="l.url" class="block hover:underline">
              <div class="text-[12.5px] font-bold text-cam-ink">{{ l.rencana }} · {{ l.skenario }}</div>
              <div class="text-[11px] text-stone-400">{{ l.kode }} · {{ l.jenis }} · {{ l.labelStatus }}</div>
            </Link>
          </li>
        </ul>
        <p v-else class="text-[12px] text-stone-400">Belum ada latihan yang direncanakan.</p>

        <div v-if="belumDilatih.length" class="mt-4 rounded-xl bg-amber-50 border border-amber-200 p-3">
          <div class="text-[11.5px] font-bold text-amber-800 mb-1">Skenario tingkat 2 ke atas yang belum dilatih</div>
          <ul class="text-[11.5px] text-amber-900 space-y-0.5">
            <li v-for="b in belumDilatih" :key="b.kode">{{ b.kode }} · {{ b.nama }} (belum dilatih {{ b.rentang }})</li>
          </ul>
        </div>
      </section>
    </div>

    <section :class="kartu">
      <div class="flex items-center justify-between gap-3 mb-3">
        <h2 class="text-[13.5px] font-bold text-cam-ink">Respon darurat {{ aktivasi.tahun }}</h2>
        <Link :href="tautan.aktivasi" class="text-[12px] font-bold text-cam-lime-deep hover:underline">Aktivasi dan ECC</Link>
      </div>
      <div class="grid gap-3 grid-cols-2 lg:grid-cols-3">
        <div>
          <div class="text-[22px] font-extrabold text-cam-ink leading-none">{{ aktivasi.jumlah }}</div>
          <div class="text-[11px] text-stone-400 mt-1">Aktivasi nyata</div>
        </div>
        <div>
          <div class="text-[22px] font-extrabold text-cam-ink leading-none">{{ aktivasi.responRata ?? '—' }}</div>
          <div class="text-[11px] text-stone-400 mt-1">Rata-rata waktu respon</div>
        </div>
        <div class="col-span-2 lg:col-span-1">
          <div class="flex flex-wrap gap-1.5">
            <span v-for="t in urutTriase" :key="t" :class="[chip, nadaTriase[t]]">{{ t }} · {{ aktivasi.triase[t] ?? 0 }}</span>
          </div>
          <div class="text-[11px] text-stone-400 mt-1">Korban per triase</div>
        </div>
      </div>
    </section>

    <section :class="kartu">
      <h2 class="text-[13.5px] font-bold text-cam-ink mb-3">Tindak lanjut terbuka ({{ ringkas.tindakLanjut }})</h2>
      <ul v-if="tindakLanjut.length" class="divide-y divide-stone-100">
        <li v-for="t in tindakLanjut" :key="t.id" class="py-2.5 flex items-start justify-between gap-3">
          <div class="text-[12.5px] text-cam-ink min-w-0">{{ t.judul }}</div>
          <div class="shrink-0 flex items-center gap-2">
            <span :class="chip" class="bg-stone-100 text-stone-500">{{ t.prioritas }}</span>
            <span class="text-[11px]" :class="t.terlambat ? 'text-red-600 font-bold' : 'text-stone-400'">{{ t.target ?? 'Tanpa target' }}</span>
          </div>
        </li>
      </ul>
      <p v-else class="text-[12px] text-stone-400">Tidak ada tindak lanjut terbuka dari modul ini.</p>
    </section>
  </div>
</template>
