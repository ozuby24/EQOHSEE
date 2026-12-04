<script setup lang="ts">
/*
  Kecelakaan & hari hilang.

  Insidennya milik modul Investigasi — lima kriteria, klasifikasi
  cedera, dan korbannya dibaca dari sana, tidak diinput ulang. Yang
  ditambahkan di sini hanyalah LAPISAN STATISTIK: kategori piramida,
  HiPo, biaya, dan untuk tiap korban hari pertama hilang, tanggal
  kembali bertugas, cacat tetap, serta kondisi medis berat.

  Hari hilang dibukukan ke bulan terjadinya (carry-over): korban yang
  absen 25 Maret sampai kembali 10 April tercatat 6 hari di Maret dan
  9 hari di April. Keparahan ditetapkan per korban: mati; berat bila
  ≥ 21 hari, cacat tetap, atau salah satu kondisi medis berat; ringan
  bila lebih dari 1 dan kurang dari 21 hari; ≤ 1 hari bukan kecelakaan
  tambang yang dihitung FR (P3K / MTI).
*/
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Kolom from '../../Grafik/Kolom.vue';
import { n, rp, tgl } from '../../energi';
import { alamat } from './bantu';
import './statistik.css';

const props = propHalaman();
const app = computed(() => props.aplikasi);
const izin = computed(() => props.izin ?? {});
const kini = computed(() => props.ringkas?.kini ?? {});
const ytd = computed(() => props.ringkas?.ytd ?? {});
const seri = computed<any[]>(() => props.seri ?? []);
const insiden = computed<any[]>(() => props.insiden ?? []);
const buku = computed<any[]>(() => props.buku ?? []);
const kategori = computed<Record<string, string>>(() => props.kategori ?? {});
const kondisiBerat = computed(() => Object.entries((props.kondisi ?? {}) as Record<string, string>).map(([kunci, label]) => ({ kunci, label })));

const namaBulan = (ym: string, panjang = false) => new Date(`${ym}-01T00:00:00`).toLocaleDateString('id-ID', { month: panjang ? 'long' : 'short', year: panjang ? 'numeric' : undefined });
function gantiBulan(e: Event) {
  const v = (e.target as HTMLInputElement).value;
  if (!/^\d{4}-\d{2}$/.test(v)) return;
  const q = Object.fromEntries(new URLSearchParams(window.location.search));
  router.get(window.location.pathname, { ...q, bulan: v }, { preserveScroll: true });
}

const KEPARAHAN: Record<string, string> = { mati: 'st-merah', berat: 'st-emas', ringan: 'st-biru', fa_mti: 'st-abu' };
const saring = ref<'semua' | 'kt' | 'bulan'>('semua');
const tampil = computed(() => insiden.value.filter(i => saring.value === 'semua' || (saring.value === 'kt' ? i.kt : i.tanggal?.slice(0, 7) === props.bulan)));
const terbuka = ref<number | null>(null);

const grafik = computed(() => ({
  label: seri.value.map(s => namaBulan(s.bulan)),
  hari: seri.value.map(s => s.hari - s.carry),
  carry: seri.value.map(s => s.carry),
  beban: seri.value.map(s => s.beban),
}));

/* ── lapisan statistik insiden ── */
const panelKejadian = ref<any | null>(null);
const kej = reactive<Record<string, any>>({});
const galat = ref<Record<string, string>>({});
function bukaKejadian(i: any) {
  panelKejadian.value = i;
  galat.value = {};
  Object.assign(kej, {
    kategori: i.kategori_tetap ?? '', hipo: i.hipo, perusahaan: i.s_perusahaan ?? '', area: i.area ?? '', lat: i.lat ?? '', lng: i.lng ?? '',
    biaya_langsung: i.biaya_langsung ?? '', biaya_tidak_langsung: i.biaya_tidak_langsung ?? '', catatan: '', verifikasi: false,
  });
}
function simpanKejadian() {
  const i = panelKejadian.value;
  router.put(alamat(`/statistik/kecelakaan/${i.id}`, props.perusahaan), { ...kej, kategori: kej.kategori || null }, {
    preserveScroll: true, onError: (e) => { galat.value = e as Record<string, string>; }, onSuccess: () => { panelKejadian.value = null; },
  });
}

/* ── pemberitahuan KaIT: menutup tenggat 2 × 24 jam di Command Center SLA ── */
const bolehLapor = computed(() => !!(izin.value.verifikasi || izin.value.setujui));
const panelLapor = ref<any | null>(null);
const lapor = ref('');
function bukaLapor(i: any) {
  panelLapor.value = i;
  galat.value = {};
  lapor.value = i.dilaporkan ? String(i.dilaporkan).replace(' ', 'T') : '';
}
function simpanLapor(kosongkan = false) {
  const i = panelLapor.value;
  router.put(alamat(`/statistik/kecelakaan/${i.id}/lapor-kait`, props.perusahaan), { dilaporkan_kait_pada: kosongkan ? null : (lapor.value || null) }, {
    preserveScroll: true, onError: (e) => { galat.value = e as Record<string, string>; }, onSuccess: () => { panelLapor.value = null; },
  });
}

/* ── buku besar korban ── */
const panelKorban = ref<any | null>(null);
const kor = reactive<Record<string, any>>({ beban_cacat: [] });
const cariCacat = ref('');
function bukaKorban(k: any) {
  panelKorban.value = k;
  galat.value = {};
  Object.assign(kor, {
    mulai_hilang: k.mulai ?? '', kembali_bertugas: k.kembali ?? '', meninggal: k.meninggal, cacat_tetap: k.cacat, beban_cacat: [...(k.kode_cacat ?? [])],
    patah_tulang_kritis: (k.kondisi ?? []).includes('patah_tulang_kritis'), pendarahan_dalam: (k.kondisi ?? []).includes('pendarahan_dalam'),
    luka_berat: (k.kondisi ?? []).includes('luka_berat'), sendi_lepas: (k.kondisi ?? []).includes('sendi_lepas'), catatan: '',
  });
}
const cacatTampil = computed(() => (props.cacat ?? []).filter((c: any) => !cariCacat.value || c.label.toLowerCase().includes(cariCacat.value.toLowerCase())));
const bebanPratinjau = computed(() => {
  if (kor.meninggal) return 6000;
  if (!kor.cacat_tetap) return 0;
  const hari = (props.cacat ?? []).filter((c: any) => kor.beban_cacat.includes(c.kode)).reduce((a: number, c: any) => a + c.hari, 0);
  return Math.min(6000, hari);
});
function simpanKorban() {
  const k = panelKorban.value;
  router.put(alamat(`/statistik/korban/${k.orang_id}`, props.perusahaan), { ...kor, kembali_bertugas: kor.kembali_bertugas || null, mulai_hilang: kor.mulai_hilang || null }, {
    preserveScroll: true, onError: (e) => { galat.value = e as Record<string, string>; }, onSuccess: () => { panelKorban.value = null; },
  });
}
const totalBuku = (k: any) => Object.values(k.per_bulan ?? {}).reduce((a: number, b: any) => a + Number(b), 0);
</script>

<template>
  <Head title="Kecelakaan & Hari Hilang · OHSEC Statistik" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Keselamatan" aktif="_kecelakaan" :tambahan="props.halaman?.Keselamatan ?? []" />
      <div class="flex flex-wrap items-end gap-3">
        <label class="st-label">Bulan<input type="month" class="st-isian kecil" :value="props.bulan" @change="gantiBulan"></label>
        <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
      </div>
    </section>

    <section class="st-angka">
      <div><span>Kasus {{ namaBulan(props.bulan, true) }}</span><b class="num">{{ n(kini.jumlah_kasus, 0) }}</b><small>Ringan {{ kini.kasus?.ringan ?? 0 }} · Berat {{ kini.kasus?.berat ?? 0 }} · Mati {{ kini.kasus?.mati ?? 0 }}</small></div>
      <div><span>Hari hilang bulan ini</span><b class="num">{{ n(kini.hari_aktual, 0) }}</b><small>{{ n(kini.carry_over, 0) }} di antaranya carry-over bulan sebelumnya</small></div>
      <div><span>Pembebanan</span><b class="num">{{ n(kini.beban, 0) }}</b><small>Cacat tetap / meninggal (Lampiran III)</small></div>
      <div><span>FR · SR bulan ini</span><b class="num">{{ n(kini.fr, 2) }} · {{ n(kini.sr, 2) }}</b><small>{{ n(kini.jam, 0) }} jam kerja disetujui</small></div>
      <div><span>FR · SR kumulatif</span><b class="num">{{ n(ytd.fr, 2) }} · {{ n(ytd.sr, 2) }}</b><small>{{ n(ytd.jumlah_kasus, 0) }} kasus · {{ n(ytd.jam, 0) }} jam</small></div>
    </section>

    <section class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]">
      <KartuGrafik judul="Hari hilang per bulan" catatan="Hari aktual bulan berjalan, carry-over dari kejadian bulan sebelumnya, dan pembebanan">
        <Kolom :label="grafik.label" :deret="[{ nama: 'Hari bulan berjalan', nilai: grafik.hari, warna: '#0F8A9D' }, { nama: 'Carry-over', nilai: grafik.carry, warna: '#D97706' }, { nama: 'Pembebanan', nilai: grafik.beban, warna: '#D92D20' }]" :tinggi="210" />
      </KartuGrafik>
      <Kartu judul="FR & SR per bulan" ket="Bulan berkunci keras dibaca dari potret yang disahkan" ikon="chart-column" warna="toska" rapat>
        <div class="overflow-x-auto">
          <table class="st-tabel">
            <thead><tr><th>Bulan</th><th class="text-right">Jam kerja</th><th class="text-right">R/B/M</th><th class="text-right">Hari</th><th class="text-right">Carry</th><th class="text-right">Beban</th><th class="text-right">FR</th><th class="text-right">SR</th></tr></thead>
            <tbody>
              <tr v-for="s in seri" :key="s.bulan" :class="{ 'st-kunci': s.dikunci }">
                <td class="whitespace-nowrap">{{ namaBulan(s.bulan) }} <span v-if="s.dikunci" class="st-sel-kunci">🔒</span></td>
                <td class="text-right num">{{ n(s.jam, 0) }}</td>
                <td class="text-right num">{{ s.kasus.ringan }}/{{ s.kasus.berat }}/{{ s.kasus.mati }}</td>
                <td class="text-right num">{{ n(s.hari, 0) }}</td>
                <td class="text-right num">{{ n(s.carry, 0) }}</td>
                <td class="text-right num">{{ n(s.beban, 0) }}</td>
                <td class="text-right num font-bold">{{ n(s.fr, 2) }}</td>
                <td class="text-right num font-bold">{{ n(s.sr, 2) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </Kartu>
    </section>

    <Kartu judul="Insiden tahun berjalan" :ket="`${insiden.length} insiden dari modul Investigasi — kecelakaan tambang bila kelima kriteria terpenuhi`" ikon="siren" warna="merah" rapat>
      <template #aksi>
        <div class="st-tab" role="tablist" aria-label="Saring insiden">
          <button type="button" :class="{ aktif: saring === 'semua' }" @click="saring = 'semua'">Semua</button>
          <button type="button" :class="{ aktif: saring === 'kt' }" @click="saring = 'kt'">Kecelakaan tambang</button>
          <button type="button" :class="{ aktif: saring === 'bulan' }" @click="saring = 'bulan'">{{ namaBulan(props.bulan, true) }}</button>
        </div>
      </template>
      <div class="overflow-x-auto">
        <table class="st-tabel">
          <thead><tr><th>Insiden</th><th>Perusahaan · Lokasi</th><th>Kategori</th><th>5 kriteria</th><th>Lapor KaIT</th><th class="text-right">Korban</th><th /></tr></thead>
          <tbody>
            <template v-for="i in tampil" :key="i.id">
              <tr>
                <td class="min-w-[220px]">
                  <Link :href="`/investigasi/insiden/${i.id}`" class="font-bold text-cam-ink hover:underline">{{ i.no }}</Link>
                  <p class="text-[11.5px] text-stone-600">{{ i.judul }}</p>
                  <p class="text-[10.5px] text-stone-400">{{ tgl(i.tanggal) }} · {{ i.jenis || '—' }}<template v-if="i.cedera"> · {{ i.cedera }}</template></p>
                </td>
                <td>{{ i.perusahaan }}<p class="text-[11px] text-stone-500">{{ i.area || i.lokasi || '—' }}</p></td>
                <td>
                  <span class="st-pita" :class="{ 'st-merah': ['mati', 'berat'].includes(i.kategori), 'st-emas': i.kategori === 'ringan', 'st-abu': !['mati', 'berat', 'ringan'].includes(i.kategori) }">{{ kategori[i.kategori] ?? i.kategori }}</span>
                  <span v-if="i.hipo" class="st-pita st-ungu ml-1">HiPo</span>
                  <p v-if="i.kategori_tetap" class="text-[10px] text-stone-400 mt-1">ditetapkan HSE</p>
                </td>
                <td>
                  <span v-if="i.kt" class="st-pita st-merah">Kecelakaan tambang</span>
                  <span v-else-if="!i.korban.length" class="st-pita st-abu">Tanpa korban</span>
                  <template v-else><span class="st-pita st-hijau">Bukan KT</span><p class="text-[10.5px] text-stone-500 mt-1">Belum: {{ i.kurang.join('; ') }}</p></template>
                </td>
                <td class="whitespace-nowrap">
                  <span v-if="!i.wajib_lapor" class="text-stone-400">—</span>
                  <template v-else>
                    <span v-if="i.dilaporkan" class="st-pita st-hijau">{{ i.dilaporkan }}</span>
                    <span v-else class="st-pita st-merah">Belum</span>
                    <button v-if="bolehLapor" type="button" class="st-tautan text-[11px] ml-1.5" @click="bukaLapor(i)">{{ i.dilaporkan ? 'Ubah' : 'Catat' }}</button>
                  </template>
                </td>
                <td class="text-right">
                  <button v-if="i.korban.length" type="button" class="st-tautan num" @click="terbuka = terbuka === i.id ? null : i.id">{{ i.korban.length }} {{ terbuka === i.id ? '▲' : '▼' }}</button>
                  <span v-else class="text-stone-400">0</span>
                </td>
                <td class="text-right whitespace-nowrap">
                  <button v-if="izin.ubah" type="button" class="eq-btn-mini" @click="bukaKejadian(i)">Statistik</button>
                </td>
              </tr>
              <tr v-if="terbuka === i.id">
                <td colspan="7" class="!p-0">
                  <table class="st-tabel bg-stone-50/60">
                    <thead><tr><th>Korban</th><th>Keparahan</th><th class="text-right">Hari hilang</th><th>Per bulan</th><th class="text-right">Beban</th><th>Kembali bertugas</th><th /></tr></thead>
                    <tbody>
                      <tr v-for="k in i.korban" :key="k.orang_id">
                        <td><p class="font-bold text-cam-ink">{{ k.nama }}</p><p class="text-[11px] text-stone-500">{{ k.jabatan || '—' }} · {{ k.bagian_tubuh || '—' }}</p></td>
                        <td><span class="st-pita" :class="KEPARAHAN[k.keparahan] ?? 'st-abu'">{{ k.label }}</span><p v-if="!k.lapisan" class="text-[10px] text-amber-700 mt-1">Dari klasifikasi investigasi — lengkapi hari hilang</p></td>
                        <td class="text-right num">{{ n(k.hari, 0) }}<span v-if="k.berjalan" class="text-[10px] text-amber-700 block">masih berjalan</span></td>
                        <td class="text-[11px]"><template v-for="(h, b) in k.per_bulan" :key="b"><span class="whitespace-nowrap">{{ namaBulan(String(b)) }}: <b class="num">{{ h }}</b></span>&ensp;</template></td>
                        <td class="text-right num">{{ n(k.beban, 0) }}</td>
                        <td>{{ k.meninggal ? 'Meninggal' : (k.kembali ? tgl(k.kembali) : 'Belum') }}</td>
                        <td class="text-right"><button v-if="izin.ubah" type="button" class="eq-btn-mini" @click="bukaKorban(k)">Hari hilang</button></td>
                      </tr>
                    </tbody>
                  </table>
                </td>
              </tr>
            </template>
            <tr v-if="!tampil.length"><td colspan="7" class="st-kosong">Tidak ada insiden. Insiden dicatat di modul <Link href="/investigasi" class="st-tautan">Investigasi</Link>.</td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>

    <Kartu judul="Buku besar hari hilang" :ket="`Korban dengan hari hilang di ${props.bulan.slice(0, 4)} — termasuk carry-over dari kejadian sebelumnya`" ikon="history" warna="amber" rapat>
      <div class="overflow-x-auto">
        <table class="st-tabel">
          <thead>
            <tr><th>Korban</th><th>Kejadian</th><th>Keparahan</th><th v-for="b in props.bulanTahun" :key="b" class="text-right">{{ namaBulan(b) }}</th><th class="text-right">Σ</th><th class="text-right">Beban</th></tr>
          </thead>
          <tbody>
            <tr v-for="k in buku" :key="k.orang_id">
              <td><p class="font-bold text-cam-ink">{{ k.nama }}</p><p class="text-[11px] text-stone-500">{{ k.perusahaan }}</p></td>
              <td class="whitespace-nowrap">{{ k.no }}<p class="text-[11px] text-stone-500">{{ tgl(k.tanggal) }}</p></td>
              <td><span class="st-pita" :class="KEPARAHAN[k.keparahan] ?? 'st-abu'">{{ k.label }}</span><span v-if="!k.kt" class="block text-[10px] text-stone-400 mt-1">bukan KT</span></td>
              <td v-for="b in props.bulanTahun" :key="b" class="text-right num">{{ k.per_bulan?.[b] ?? '' }}</td>
              <td class="text-right num font-bold">{{ totalBuku(k) }}<span v-if="k.berjalan" class="block text-[10px] text-amber-700">berjalan</span></td>
              <td class="text-right num">{{ n(k.beban, 0) }}</td>
            </tr>
            <tr v-if="!buku.length"><td :colspan="(props.bulanTahun?.length ?? 0) + 5" class="st-kosong">Belum ada korban dengan hari hilang tahun ini.</td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>

    <!-- Panel lapisan statistik insiden -->
    <Teleport to="body">
      <div v-if="panelKejadian" class="st-latar" @click.self="panelKejadian = null">
        <form class="st-panel" role="dialog" aria-modal="true" aria-label="Lapisan statistik insiden" @submit.prevent="simpanKejadian">
          <header class="flex items-start justify-between gap-3">
            <div><p class="st-kepala-panel">{{ panelKejadian.no }}</p><p class="text-[17px] font-black text-cam-ink">{{ panelKejadian.judul }}</p></div>
            <button type="button" class="st-x" aria-label="Tutup" @click="panelKejadian = null">×</button>
          </header>
          <p class="st-catatan mt-3">Kategori dihitung otomatis dari korban dan klasifikasi investigasi ({{ kategori[panelKejadian.kategori] }}). Tetapkan manual hanya bila perlu — perlu hak verifikasi HSE.</p>
          <div class="grid gap-3 sm:grid-cols-2 mt-4">
            <label class="st-label">Kategori piramida
              <select v-model="kej.kategori" class="st-isian" :disabled="!izin.verifikasi">
                <option value="">Otomatis</option>
                <option v-for="(l, k) in kategori" :key="k" :value="k">{{ l }}</option>
              </select>
              <span v-if="galat.kategori" class="st-galat">{{ galat.kategori }}</span>
            </label>
            <label class="st-label">High potential (HiPo)
              <span class="flex items-center gap-2 font-normal pt-2"><input v-model="kej.hipo" type="checkbox"> Berpotensi fatal / cedera berat</span>
            </label>
            <label class="st-label">Perusahaan (bila berbeda dari pelapor)<input v-model="kej.perusahaan" type="text" class="st-isian" maxlength="150"></label>
            <label class="st-label">Area<input v-model="kej.area" type="text" class="st-isian" maxlength="120"></label>
            <label class="st-label">Lintang<input v-model="kej.lat" type="number" step="0.000001" min="-90" max="90" class="st-isian num"></label>
            <label class="st-label">Bujur<input v-model="kej.lng" type="number" step="0.000001" min="-180" max="180" class="st-isian num"></label>
            <label class="st-label">Biaya langsung (Rp)<input v-model="kej.biaya_langsung" type="number" min="0" step="1" class="st-isian num"><span class="st-petunjuk">Form IX-i — {{ rp(Number(kej.biaya_langsung) || 0) }}</span></label>
            <label class="st-label">Biaya tidak langsung (Rp)<input v-model="kej.biaya_tidak_langsung" type="number" min="0" step="1" class="st-isian num"></label>
            <label class="st-label sm:col-span-2">Catatan<textarea v-model="kej.catatan" class="st-isian" rows="3" maxlength="2000" /></label>
            <label v-if="izin.verifikasi" class="st-label sm:col-span-2">
              <span class="flex items-center gap-2"><input v-model="kej.verifikasi" type="checkbox"> Tandai sudah diverifikasi HSE<span v-if="panelKejadian.diverifikasi" class="st-pita st-hijau">sudah diverifikasi</span></span>
            </label>
          </div>
          <p v-for="(g, k) in galat" :key="k" class="st-galat mt-2">{{ g }}</p>
          <footer class="mt-5 flex justify-end gap-2">
            <button type="button" class="eq-btn-lain" @click="panelKejadian = null">Batal</button>
            <button type="submit" class="eq-btn-utama">Simpan</button>
          </footer>
        </form>
      </div>
    </Teleport>

    <!-- Panel pemberitahuan KaIT -->
    <Teleport to="body">
      <div v-if="panelLapor" class="st-latar" @click.self="panelLapor = null">
        <form class="st-panel" role="dialog" aria-modal="true" aria-label="Pemberitahuan ke KaIT" @submit.prevent="simpanLapor()">
          <header class="flex items-start justify-between gap-3">
            <div><p class="st-kepala-panel">{{ panelLapor.no }} · {{ tgl(panelLapor.tanggal) }}</p><p class="text-[17px] font-black text-cam-ink">Pemberitahuan ke KaIT</p></div>
            <button type="button" class="st-x" aria-label="Tutup" @click="panelLapor = null">×</button>
          </header>
          <p class="st-catatan mt-3">{{ panelLapor.kt ? 'Kecelakaan tambang — Form III-i' : 'Kejadian wajib lapor — Form X-i' }}. Batas 2 × 24 jam sejak kejadian; waktu yang dicatat menutup tenggat ini di Command Center SLA dan mengisi formulir MINERS.</p>
          <label class="st-label mt-4">Waktu dilaporkan (jam tambang)
            <input v-model="lapor" type="datetime-local" class="st-isian" :min="`${String(panelLapor.tanggal).slice(0, 10)}T00:00`" required>
            <span v-if="galat.dilaporkan_kait_pada" class="st-galat">{{ galat.dilaporkan_kait_pada }}</span>
          </label>
          <footer class="mt-5 flex flex-wrap justify-end gap-2">
            <button v-if="panelLapor.dilaporkan" type="button" class="eq-btn-lain mr-auto" @click="simpanLapor(true)">Kosongkan</button>
            <button type="button" class="eq-btn-lain" @click="panelLapor = null">Batal</button>
            <button type="submit" class="eq-btn-utama">Simpan</button>
          </footer>
        </form>
      </div>
    </Teleport>

    <!-- Panel hari hilang korban -->
    <Teleport to="body">
      <div v-if="panelKorban" class="st-latar" @click.self="panelKorban = null">
        <form class="st-panel" role="dialog" aria-modal="true" aria-label="Hari hilang korban" @submit.prevent="simpanKorban">
          <header class="flex items-start justify-between gap-3">
            <div><p class="st-kepala-panel">{{ panelKorban.no }} · {{ tgl(panelKorban.tanggal) }}</p><p class="text-[17px] font-black text-cam-ink">{{ panelKorban.nama }}</p></div>
            <button type="button" class="st-x" aria-label="Tutup" @click="panelKorban = null">×</button>
          </header>
          <p class="st-catatan mt-3">Hari hilang dihitung dari hari pertama tidak bekerja sampai sehari sebelum kembali bertugas, dibukukan ke bulan masing-masing. Kosongkan tanggal kembali selama korban belum bekerja — hitungannya berjalan sampai hari ini.</p>
          <div class="grid gap-3 sm:grid-cols-2 mt-4">
            <label class="st-label">Hari pertama hilang<input v-model="kor.mulai_hilang" type="date" class="st-isian" :min="panelKorban.tanggal"><span class="st-petunjuk">Bawaan: sehari setelah kejadian</span><span v-if="galat.mulai_hilang" class="st-galat">{{ galat.mulai_hilang }}</span></label>
            <label class="st-label">Kembali bertugas<input v-model="kor.kembali_bertugas" type="date" class="st-isian"><span v-if="galat.kembali_bertugas" class="st-galat">{{ galat.kembali_bertugas }}</span></label>
          </div>
          <div class="mt-4 space-y-2">
            <label class="st-label"><span class="flex items-center gap-2"><input v-model="kor.meninggal" type="checkbox"> Meninggal dunia — pembebanan 6.000 hari</span></label>
            <label class="st-label"><span class="flex items-center gap-2"><input v-model="kor.cacat_tetap" type="checkbox" :disabled="kor.meninggal"> Cacat tetap — pembebanan menurut Lampiran III</span></label>
          </div>
          <div v-if="kor.cacat_tetap && !kor.meninggal" class="mt-3">
            <label class="st-label">Cari jenis cacat<input v-model="cariCacat" type="search" class="st-isian kecil" placeholder="mis. telunjuk, mata, lengan"></label>
            <div class="mt-2 max-h-[220px] overflow-y-auto border border-stone-200 rounded-xl p-2 grid gap-1">
              <label v-for="c in cacatTampil" :key="c.kode" class="st-label"><span class="flex items-center gap-2 font-medium"><input v-model="kor.beban_cacat" type="checkbox" :value="c.kode"> {{ c.label }} <b class="num ml-auto">{{ n(c.hari, 0) }} hari</b></span></label>
            </div>
            <span v-if="galat.beban_cacat" class="st-galat">{{ galat.beban_cacat }}</span>
          </div>
          <p class="mt-3 text-[12px]">Pembebanan: <b class="num">{{ n(bebanPratinjau, 0) }} hari</b> <span class="text-stone-500">(paling banyak 6.000)</span></p>
          <div class="mt-4">
            <p class="text-[11.5px] font-bold text-stone-500 mb-1">Kondisi medis berat — menjadikan cedera berat walau hari hilang &lt; 21</p>
            <div class="grid gap-1 sm:grid-cols-2">
              <label v-for="c in kondisiBerat" :key="c.kunci" class="st-label"><span class="flex items-center gap-2 font-medium"><input v-model="kor[c.kunci]" type="checkbox"> {{ c.label }}</span></label>
            </div>
          </div>
          <label class="st-label mt-4">Catatan<textarea v-model="kor.catatan" class="st-isian" rows="2" maxlength="500" /></label>
          <footer class="mt-5 flex justify-end gap-2">
            <button type="button" class="eq-btn-lain" @click="panelKorban = null">Batal</button>
            <button type="submit" class="eq-btn-utama">Simpan</button>
          </footer>
        </form>
      </div>
    </Teleport>
  </div>
</template>
