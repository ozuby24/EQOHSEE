<script setup lang="ts">
/**
 * Jalan tambang (Update 77): register ruas, syarat geometri, dan status.
 *
 * Pratinjau syarat di formulir menghitung ulang rumus yang sama dengan
 * App\Support\JalanTambang supaya pengisi melihat kekurangannya sebelum
 * menyimpan. Penilaian yang dipakai tetap hitungan server.
 */
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

type Butir = { kode: string; butir: string; syarat: string; nilai: string | null; hasil: string };
type Ruas = {
  id: number; kode: string; nama: string; jenis: string; jenisLabel: string; arah: string; arahLabel: string;
  acuanId: number | null; acuan: string | null; acuanUkur: boolean;
  panjang: number | null; lebar: number | null; grade: number | null; kajianGrade: boolean; crossSlope: number | null;
  boxCut: boolean; tanggul: number | null; adaSimpang: boolean; separatorTinggi: number | null; separatorLebar: number | null;
  sudut: number | null; batasKecepatan: number | null;
  status: string; statusLabel: string; statusAlasan: string | null; statusSejak: string | null; aktif: boolean; catatan: string | null;
  geometri: Butir[]; ringkas: { terukur: number; memenuhi: number; kurang: number; persen: number | null };
  inspeksiTerakhir: string | null; inspeksiKritis: boolean; terlambat: boolean;
};
type Unit = { id: number; kode: string; nama: string | null; kelas: string; lebar: number | null; roda: number | null; lebarRoda: number | null };

const props = defineProps<{
  jalan: Ruas[];
  ringkas: { aktif: number; buka: number; terbatas: number; tutup: number; geometriKurang: number; terlambat: number };
  alerts: Array<{ kode: string; level: string; judul: string; ket: string; saran: string }>;
  riwayat: Array<{ id: number; jalan: string | null; status: string; statusLabel: string; alasan: string | null; oleh: string | null; waktu: string | null; dariInspeksi: boolean }>;
  alat: Unit[];
  opsi: {
    jenis: Record<string, string>; arah: Record<string, string>; status: Record<string, string>; artiStatus: Record<string, string>;
    faktorLebar: Record<string, number>; faktorTanggul: number; faktorSeparator: number; gradeMaks: number;
    crossSlopeMin: number; sudutMin: number; maksJam: number; dasar: string;
  };
  tautan: Record<string, string>;
}>();

const { dialog, tanya, batal, lanjut } = useDialog();
const admin = computed(() => Boolean((usePage().props as any).pengguna?.admin));
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));
const angka = (v: number, d = 2) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
const meter = (v: number) => `${angka(v)} m`;
const bulat2 = (v: number) => Math.round(v * 100) / 100;

const warnaStatus: Record<string, string> = {
  buka: 'bg-emerald-100 text-emerald-700', terbatas: 'bg-amber-100 text-amber-800', tutup: 'bg-red-600 text-white',
};
const warnaHasil: Record<string, string> = {
  memenuhi: 'bg-emerald-100 text-emerald-700', kurang: 'bg-red-600 text-white', kajian: 'bg-amber-100 text-amber-800',
  'belum-terukur': 'bg-stone-100 text-stone-500', 'tidak-berlaku': 'bg-stone-100 text-stone-400',
};
const labelHasil: Record<string, string> = {
  memenuhi: 'Memenuhi', kurang: 'Kurang', kajian: 'Dengan kajian teknis', 'belum-terukur': 'Belum terukur', 'tidak-berlaku': 'Tidak berlaku',
};

/* ═══════════ formulir ruas ═══════════ */

const kosong = () => ({
  kode: '', nama: '', jenis: 'angkut', arah: 'dua', angkut_alat_id: '' as number | '',
  panjang_m: '' as number | '', lebar_m: '' as number | '', grade_persen: '' as number | '', kajian_grade: false,
  cross_slope_persen: '' as number | '', box_cut: false, tinggi_tanggul_m: '' as number | '', ada_simpang: false,
  tinggi_separator_m: '' as number | '', lebar_separator_m: '' as number | '', sudut_simpang_derajat: '' as number | '',
  batas_kecepatan_kmh: '' as number | '', aktif: true, catatan: '',
});
const form = useForm<any>(kosong());
const sedangUbah = ref<number | null>(null);

/* Unit terbesar yang melintas paling sering truk angkut; itulah yang
   ditawarkan lebih dulu. */
const unitTawar = computed(() => [...props.alat].sort((a, b) => Number(b.kelas === 'truk') - Number(a.kelas === 'truk') || (b.lebar ?? 0) - (a.lebar ?? 0)));
const acuan = computed(() => props.alat.find((u) => u.id === Number(form.angkut_alat_id)) || null);

const isi = (v: any): number | null => (v === '' || v === null || v === undefined ? null : Number(v));
const pratinjau = computed(() => {
  const u = acuan.value;
  const f = props.opsi.faktorLebar[form.arah] ?? props.opsi.faktorLebar.dua;
  const hasil: Array<{ t: string; syarat: string; ok: boolean | null }> = [];
  const nilai = (v: number | null, perlu: number | null, cukup: (a: number, b: number) => boolean) => (v === null || perlu === null ? null : cukup(v, perlu));

  const perluLebar = u?.lebar ? bulat2(f * u.lebar) : null;
  hasil.push({ t: 'Lebar jalan', syarat: perluLebar ? `≥ ${meter(perluLebar)}` : 'isi lebar unit acuan', ok: nilai(isi(form.lebar_m), perluLebar, (a, b) => a >= b) });

  const perluTanggul = u?.roda ? bulat2(props.opsi.faktorTanggul * u.roda) : null;
  hasil.push({
    t: 'Tanggul', syarat: form.box_cut ? 'box cut, tidak wajib' : perluTanggul ? `≥ ${meter(perluTanggul)}` : 'isi diameter roda unit acuan',
    ok: form.box_cut ? true : nilai(isi(form.tinggi_tanggul_m), perluTanggul, (a, b) => a >= b),
  });

  const g = isi(form.grade_persen);
  hasil.push({ t: 'Grade', syarat: `≤ ${angka(props.opsi.gradeMaks)}% atau dengan kajian`, ok: g === null ? null : g <= props.opsi.gradeMaks || Boolean(form.kajian_grade) });
  hasil.push({ t: 'Cross slope', syarat: `≥ ${angka(props.opsi.crossSlopeMin)}%`, ok: nilai(isi(form.cross_slope_persen), props.opsi.crossSlopeMin, (a, b) => a >= b) });

  if (form.ada_simpang) {
    const perluSep = u?.roda ? bulat2(props.opsi.faktorSeparator * u.roda) : null;
    const tinggiOk = nilai(isi(form.tinggi_separator_m), perluSep, (a, b) => a >= b);
    const lebarOk = nilai(isi(form.lebar_separator_m), u?.lebarRoda ?? null, (a, b) => a >= b);
    hasil.push({
      t: 'Separator', syarat: `${perluSep ? `tinggi ≥ ${meter(perluSep)}` : 'tinggi 1/2 roda'}${u?.lebarRoda ? `, lebar ≥ ${meter(u.lebarRoda)}` : ''}`,
      ok: tinggiOk === false || lebarOk === false ? false : tinggiOk,
    });
    hasil.push({ t: 'Sudut simpang', syarat: `≥ ${angka(props.opsi.sudutMin)}°`, ok: nilai(isi(form.sudut_simpang_derajat), props.opsi.sudutMin, (a, b) => a >= b) });
  }
  return hasil;
});

function ubah(j: Ruas) {
  sedangUbah.value = j.id;
  Object.assign(form, {
    kode: j.kode, nama: j.nama, jenis: j.jenis, arah: j.arah, angkut_alat_id: j.acuanId ?? '',
    panjang_m: j.panjang ?? '', lebar_m: j.lebar ?? '', grade_persen: j.grade ?? '', kajian_grade: j.kajianGrade,
    cross_slope_persen: j.crossSlope ?? '', box_cut: j.boxCut, tinggi_tanggul_m: j.tanggul ?? '', ada_simpang: j.adaSimpang,
    tinggi_separator_m: j.separatorTinggi ?? '', lebar_separator_m: j.separatorLebar ?? '', sudut_simpang_derajat: j.sudut ?? '',
    batas_kecepatan_kmh: j.batasKecepatan ?? '', aktif: j.aktif, catatan: j.catatan ?? '',
  });
  form.clearErrors();
  document.getElementById('formulir-ruas')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}
function batalUbah() {
  sedangUbah.value = null;
  Object.assign(form, kosong());
  form.clearErrors();
}
function simpan() {
  const kirim = { preserveScroll: true, onSuccess: () => batalUbah() };
  if (sedangUbah.value) form.put(untuk(props.tautan.ubah, sedangUbah.value), kirim);
  else form.post(props.tautan.simpan, kirim);
}
async function hapus(j: Ruas) {
  if (await tanya(`Hapus ruas ${j.kode} beserta riwayat inspeksi dan statusnya?`)) router.delete(untuk(props.tautan.hapus, j.id), { preserveScroll: true });
}

/* ═══════════ status ═══════════ */

const statusUntuk = ref<number | null>(null);
const formStatus = useForm<any>({ status: 'terbatas', alasan: '' });
function bukaStatus(j: Ruas) {
  statusUntuk.value = statusUntuk.value === j.id ? null : j.id;
  formStatus.status = j.status === 'buka' ? 'terbatas' : 'buka';
  formStatus.alasan = '';
  formStatus.clearErrors();
}
function simpanStatus(j: Ruas) {
  formStatus.post(untuk(props.tautan.status, j.id), { preserveScroll: true, onSuccess: () => { statusUntuk.value = null; } });
}

const rinci = ref<number | null>(null);
const aktif = computed(() => props.jalan.filter((j) => j.aktif));
const nonaktif = computed(() => props.jalan.filter((j) => !j.aktif));
</script>

<template>
  <Head title="Jalan Tambang" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <nav class="flex flex-wrap gap-2">
      <Link v-for="i in [['Ringkasan', tautan.dashboard], ['Regu Angkut', tautan.regu], ['Penimbangan', tautan.muatan], ['Armada', tautan.armada], ['Kesiapan & Kelelahan', tautan.kesiapan]]" :key="i[0]"
            :href="i[1]" class="rounded-full px-4 py-2 text-[11px] font-bold bg-white text-stone-500 border border-stone-200">{{ i[0] }}</Link>
      <span class="rounded-full px-4 py-2 text-[11px] font-bold bg-cam-ink text-white">Jalan Tambang</span>
      <Link :href="tautan.inspeksi" class="rounded-full px-4 py-2 text-[11px] font-bold bg-white text-stone-500 border border-stone-200">Inspeksi Jalan</Link>
    </nav>

    <section v-if="alerts.length" class="grid gap-3 md:grid-cols-2">
      <div v-for="p in alerts" :key="p.kode" class="rounded-2xl border p-4" :class="p.level === 'tinggi' ? 'border-red-100 bg-red-50' : 'border-amber-100 bg-amber-50'">
        <b class="text-[12px]" :class="p.level === 'tinggi' ? 'text-red-700' : 'text-amber-700'">{{ p.judul }}</b>
        <p class="text-[11px] text-stone-600 mt-1">{{ p.ket }}</p>
        <p class="text-[11px] text-stone-700 mt-2 pt-2 border-t border-black/5"><span class="font-bold">Tindakan: </span>{{ p.saran }}</p>
      </div>
    </section>

    <section class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
      <article v-for="c in [
        { l: 'Ruas aktif', v: ringkas.aktif, k: 'terdaftar dan dipakai', w: 'text-cam-ink' },
        { l: 'Buka', v: ringkas.buka, k: 'boleh dilalui', w: 'text-emerald-700' },
        { l: 'Terbatas', v: ringkas.terbatas, k: 'dilalui dengan pembatasan', w: ringkas.terbatas ? 'text-amber-700' : 'text-cam-ink' },
        { l: 'Tutup', v: ringkas.tutup, k: 'tidak boleh dilalui', w: ringkas.tutup ? 'text-red-600' : 'text-cam-ink' },
        { l: 'Geometri kurang', v: ringkas.geometriKurang, k: 'ruas dengan syarat tak terpenuhi', w: ringkas.geometriKurang ? 'text-red-600' : 'text-emerald-700' },
        { l: 'Inspeksi terlambat', v: ringkas.terlambat, k: `lebih dari ${opsi.maksJam} jam`, w: ringkas.terlambat ? 'text-amber-700' : 'text-emerald-700' },
      ]" :key="c.l" :class="kartu" class="!p-4">
        <p class="text-[10px] uppercase tracking-wide font-bold text-stone-400">{{ c.l }}</p>
        <p class="mt-2 text-lg font-extrabold" :class="c.w">{{ c.v }}</p>
        <p class="text-[10.5px] text-stone-400">{{ c.k }}</p>
      </article>
    </section>

    <!-- ═══════════ register ruas ═══════════ -->
    <section :class="kartu">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-[14px] font-bold text-cam-ink">Register ruas jalan</h2>
        <p class="text-[11px] text-stone-400">Klik kode ruas untuk melihat pemeriksaan syaratnya.</p>
      </div>
      <div class="mt-3 overflow-x-auto">
        <table class="w-full text-[12px]">
          <thead>
            <tr class="text-left text-[10px] uppercase tracking-wide text-stone-400 border-b border-stone-100">
              <th class="py-2 pr-3">Ruas</th><th class="py-2 pr-3">Jenis</th><th class="py-2 pr-3">Unit acuan</th>
              <th class="py-2 pr-3">Syarat geometri</th><th class="py-2 pr-3">Status</th><th class="py-2 pr-3">Inspeksi terakhir</th><th class="py-2"></th>
            </tr>
          </thead>
          <tbody>
            <template v-for="j in [...aktif, ...nonaktif]" :key="j.id">
              <tr class="border-b border-stone-50 align-top" :class="j.aktif ? '' : 'opacity-60'">
                <td class="py-2 pr-3">
                  <button type="button" class="font-bold text-cam-ink underline decoration-dotted" :aria-expanded="rinci === j.id" @click="rinci = rinci === j.id ? null : j.id">{{ j.kode }}</button>
                  <p class="text-[11px] text-stone-500">{{ j.nama }}</p>
                  <p class="text-[10.5px] text-stone-400">{{ j.panjang ? meter(j.panjang) : '' }}{{ j.batasKecepatan ? ` · batas ${j.batasKecepatan} km/jam` : '' }}{{ j.aktif ? '' : ' · nonaktif' }}</p>
                </td>
                <td class="py-2 pr-3 text-stone-600">{{ j.jenisLabel }}<br><span class="text-[10.5px] text-stone-400">{{ j.arahLabel }}</span></td>
                <td class="py-2 pr-3">
                  <span v-if="j.acuan" class="text-stone-700">{{ j.acuan }}</span><span v-else class="text-amber-700">belum dipilih</span>
                  <p v-if="j.acuan && !j.acuanUkur" class="text-[10.5px] text-amber-700">ukuran unit belum diisi</p>
                </td>
                <td class="py-2 pr-3">
                  <span v-if="j.ringkas.persen === null" class="text-stone-400">belum terukur</span>
                  <template v-else>
                    <b :class="j.ringkas.kurang ? 'text-red-600' : 'text-emerald-700'">{{ j.ringkas.memenuhi }} / {{ j.ringkas.terukur }}</b>
                    <span class="text-[10.5px] text-stone-400"> memenuhi</span>
                    <p v-if="j.ringkas.kurang" class="text-[10.5px] text-red-600">{{ j.geometri.filter((b) => b.hasil === 'kurang').map((b) => b.butir.toLowerCase()).join(', ') }}</p>
                  </template>
                </td>
                <td class="py-2 pr-3">
                  <span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaStatus[j.status]">{{ j.statusLabel }}</span>
                  <p class="mt-1 text-[10.5px] text-stone-400">{{ j.statusSejak ? `sejak ${j.statusSejak}` : '' }}</p>
                  <p v-if="j.statusAlasan" class="text-[10.5px] text-stone-500 max-w-[220px]">{{ j.statusAlasan }}</p>
                </td>
                <td class="py-2 pr-3">
                  <span :class="j.terlambat ? 'text-amber-700 font-bold' : 'text-stone-600'">{{ j.inspeksiTerakhir ?? 'belum pernah' }}</span>
                  <p v-if="j.inspeksiKritis" class="text-[10.5px] text-red-600">ada temuan kritis</p>
                </td>
                <td class="py-2 text-right whitespace-nowrap">
                  <button type="button" class="text-[11px] font-bold text-cam-ink" @click="bukaStatus(j)">Ubah status</button>
                  <button type="button" class="ml-3 text-[11px] font-bold text-stone-500" @click="ubah(j)">Ubah data</button>
                  <button v-if="admin" type="button" class="ml-3 text-[11px] font-bold text-red-600" @click="hapus(j)">Hapus</button>
                </td>
              </tr>

              <tr v-if="statusUntuk === j.id" class="bg-stone-50">
                <td colspan="7" class="p-3">
                  <form class="grid gap-3 sm:grid-cols-[180px_1fr_auto] items-end" @submit.prevent="simpanStatus(j)">
                    <label class="text-[11px] font-bold text-stone-500">Status baru {{ j.kode }}
                      <select v-model="formStatus.status" :class="masukan">
                        <option v-for="(t, k) in opsi.status" :key="k" :value="k" :disabled="k === j.status">{{ t }}</option>
                      </select>
                    </label>
                    <label class="text-[11px] font-bold text-stone-500">Alasan (dibaca operator dan shift berikutnya)
                      <input v-model="formStatus.alasan" type="text" required maxlength="300" :class="masukan" placeholder="mis. hujan lebat, tanggul KM 1 tergerus, satu arah bergantian">
                    </label>
                    <button class="eq-btn-utama" :disabled="formStatus.processing">Simpan status</button>
                  </form>
                  <p class="mt-2 text-[11px] text-stone-500">{{ opsi.artiStatus[formStatus.status] }}</p>
                  <p v-for="(e, k) in formStatus.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</p>
                </td>
              </tr>

              <tr v-if="rinci === j.id" class="bg-stone-50">
                <td colspan="7" class="p-3">
                  <table class="w-full text-[11.5px]">
                    <thead><tr class="text-left text-[10px] uppercase tracking-wide text-stone-400"><th class="py-1 pr-3">Butir</th><th class="py-1 pr-3">Syarat</th><th class="py-1 pr-3">Terukur</th><th class="py-1">Hasil</th></tr></thead>
                    <tbody>
                      <tr v-for="b in j.geometri" :key="b.kode" class="border-t border-stone-100">
                        <td class="py-1.5 pr-3 font-bold text-stone-700">{{ b.butir }}</td>
                        <td class="py-1.5 pr-3 text-stone-500">{{ b.syarat }}</td>
                        <td class="py-1.5 pr-3 text-stone-700">{{ b.nilai ?? '—' }}</td>
                        <td class="py-1.5"><span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaHasil[b.hasil]">{{ labelHasil[b.hasil] }}</span></td>
                      </tr>
                    </tbody>
                  </table>
                  <p v-if="j.catatan" class="mt-2 text-[11px] text-stone-500">Catatan: {{ j.catatan }}</p>
                </td>
              </tr>
            </template>
            <tr v-if="!jalan.length"><td colspan="7" class="py-6 text-center text-stone-400">Belum ada ruas terdaftar. Mulai dari jalan angkut utama dan ramp keluar pit.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- ═══════════ formulir ruas ═══════════ -->
    <section id="formulir-ruas" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">{{ sedangUbah ? `Ubah ruas ${form.kode}` : 'Daftarkan ruas jalan' }}</h2>
      <p class="text-[11.5px] text-stone-500">Ukuran diambil dari pengukuran lapangan terakhir. Kolom yang belum diukur boleh dikosongkan; butirnya tampil "belum terukur", bukan lulus.</p>
      <form class="mt-3 grid gap-5 lg:grid-cols-[3fr_2fr]" @submit.prevent="simpan">
        <div class="space-y-4">
          <div class="grid gap-3 sm:grid-cols-4">
            <label class="text-[11px] font-bold text-stone-500">Kode<input v-model="form.kode" type="text" required maxlength="30" :class="masukan" placeholder="HR-02"></label>
            <label class="text-[11px] font-bold text-stone-500 sm:col-span-3">Nama ruas<input v-model="form.nama" type="text" required maxlength="150" :class="masukan" placeholder="Jalan angkut Pit Selatan ke ROM"></label>
            <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Jenis
              <select v-model="form.jenis" :class="masukan"><option v-for="(t, k) in opsi.jenis" :key="k" :value="k">{{ t }}</option></select>
            </label>
            <label class="text-[11px] font-bold text-stone-500">Arah
              <select v-model="form.arah" :class="masukan"><option v-for="(t, k) in opsi.arah" :key="k" :value="k">{{ t }}</option></select>
            </label>
            <label class="text-[11px] font-bold text-stone-500">Panjang (m)<input v-model="form.panjang_m" type="number" step="1" min="1" :class="masukan"></label>
          </div>

          <label class="block text-[11px] font-bold text-stone-500">Unit terbesar yang melintas (acuan lebar, tanggul, separator)
            <select v-model="form.angkut_alat_id" :class="masukan">
              <option value="">—</option>
              <option v-for="u in unitTawar" :key="u.id" :value="u.id">{{ u.kode }}{{ u.nama ? ` · ${u.nama}` : '' }}{{ u.lebar ? ` · lebar ${meter(u.lebar)}` : ' · lebar belum diisi' }}{{ u.roda ? `, roda ${meter(u.roda)}` : '' }}</option>
            </select>
          </label>
          <p v-if="acuan && (!acuan.lebar || !acuan.roda)" class="-mt-2 text-[11px] text-amber-700">Lebar unit dan diameter roda {{ acuan.kode }} belum diisi. Lengkapi di menu Armada supaya syaratnya dapat dihitung.</p>

          <fieldset class="rounded-xl border border-stone-100 p-3">
            <legend class="px-1 text-[11px] font-bold text-stone-500">Geometri terukur</legend>
            <div class="grid gap-3 sm:grid-cols-4">
              <label class="text-[11px] font-bold text-stone-500">Lebar jalan lurus (m)<input v-model="form.lebar_m" type="number" step="0.1" min="1" :class="masukan"></label>
              <label class="text-[11px] font-bold text-stone-500">Grade terbesar (%)<input v-model="form.grade_persen" type="number" step="0.1" min="0" max="40" :class="masukan"></label>
              <label class="text-[11px] font-bold text-stone-500">Cross slope (%)<input v-model="form.cross_slope_persen" type="number" step="0.1" min="0" max="15" :class="masukan"></label>
              <label class="text-[11px] font-bold text-stone-500">Tinggi tanggul (m)<input v-model="form.tinggi_tanggul_m" type="number" step="0.05" min="0" :disabled="form.box_cut" :class="masukan"></label>
            </div>
            <div class="mt-3 flex flex-wrap gap-x-6 gap-y-2">
              <label class="flex items-center gap-2 text-[12px] text-stone-600"><input v-model="form.box_cut" type="checkbox" class="rounded border-stone-300"> Jalan box cut (diapit dinding galian)</label>
              <label v-if="isi(form.grade_persen) !== null && Number(form.grade_persen) > opsi.gradeMaks" class="flex items-center gap-2 text-[12px] text-stone-600">
                <input v-model="form.kajian_grade" type="checkbox" class="rounded border-stone-300"> Ada kajian teknis untuk grade di atas {{ angka(opsi.gradeMaks) }}%
              </label>
              <label class="flex items-center gap-2 text-[12px] text-stone-600"><input v-model="form.ada_simpang" type="checkbox" class="rounded border-stone-300"> Ada tikungan tajam atau persimpangan</label>
            </div>
            <div v-if="form.ada_simpang" class="mt-3 grid gap-3 sm:grid-cols-3">
              <label class="text-[11px] font-bold text-stone-500">Tinggi separator (m)<input v-model="form.tinggi_separator_m" type="number" step="0.05" min="0" :class="masukan"></label>
              <label class="text-[11px] font-bold text-stone-500">Lebar atas separator (m)<input v-model="form.lebar_separator_m" type="number" step="0.05" min="0" :class="masukan"></label>
              <label class="text-[11px] font-bold text-stone-500">Sudut belokan pertigaan (°)<input v-model="form.sudut_simpang_derajat" type="number" step="1" min="0" max="180" :class="masukan"></label>
            </div>
          </fieldset>

          <div class="grid gap-3 sm:grid-cols-4">
            <label class="text-[11px] font-bold text-stone-500">Batas kecepatan (km/jam)<input v-model="form.batas_kecepatan_kmh" type="number" step="5" min="5" max="80" :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500 sm:col-span-3">Catatan<input v-model="form.catatan" type="text" maxlength="2000" :class="masukan"></label>
          </div>
          <label v-if="sedangUbah" class="flex items-center gap-2 text-[12px] text-stone-600"><input v-model="form.aktif" type="checkbox" class="rounded border-stone-300"> Ruas masih dipakai (hapus centang bila ruas ditinggalkan)</label>
        </div>

        <aside class="rounded-xl border border-stone-100 bg-stone-50 p-4 space-y-2">
          <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Pratinjau syarat</p>
          <div v-for="h in pratinjau" :key="h.t" class="flex items-start justify-between gap-3 text-[12px]">
            <div><b class="text-stone-700">{{ h.t }}</b><p class="text-[10.5px] text-stone-500">{{ h.syarat }}</p></div>
            <span class="shrink-0 rounded-full px-2 py-0.5 text-[10.5px] font-bold"
                  :class="h.ok === null ? 'bg-stone-100 text-stone-500' : h.ok ? 'bg-emerald-100 text-emerald-700' : 'bg-red-600 text-white'">
              {{ h.ok === null ? 'belum terukur' : h.ok ? 'memenuhi' : 'kurang' }}</span>
          </div>
          <p class="pt-2 text-[10.5px] text-stone-400">Penilaian akhir dihitung ulang saat disimpan.</p>
          <div class="pt-2 flex flex-wrap gap-2">
            <button class="eq-btn-utama" :disabled="form.processing">{{ sedangUbah ? 'Simpan perubahan' : 'Daftarkan ruas' }}</button>
            <button v-if="sedangUbah" type="button" class="eq-btn-lain" @click="batalUbah">Batal</button>
          </div>
          <p v-for="(e, k) in form.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</p>
        </aside>
      </form>
    </section>

    <!-- ═══════════ riwayat status ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Riwayat status jalan</h2>
      <p class="text-[11.5px] text-stone-500">Setiap buka, batasi, dan tutup tercatat dengan alasannya. Yang berasal dari inspeksi ditandai.</p>
      <div class="mt-3 overflow-x-auto">
        <table class="w-full text-[12px]">
          <thead><tr class="text-left text-[10px] uppercase tracking-wide text-stone-400 border-b border-stone-100"><th class="py-2 pr-3">Waktu</th><th class="py-2 pr-3">Ruas</th><th class="py-2 pr-3">Status</th><th class="py-2 pr-3">Alasan</th><th class="py-2">Oleh</th></tr></thead>
          <tbody>
            <tr v-for="r in riwayat" :key="r.id" class="border-b border-stone-50 align-top">
              <td class="py-2 pr-3 whitespace-nowrap text-stone-600">{{ r.waktu }}</td>
              <td class="py-2 pr-3 font-bold text-stone-700">{{ r.jalan }}</td>
              <td class="py-2 pr-3"><span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaStatus[r.status]">{{ r.statusLabel }}</span></td>
              <td class="py-2 pr-3 text-stone-600">{{ r.alasan }}<span v-if="r.dariInspeksi" class="ml-1 text-[10.5px] text-stone-400">(inspeksi)</span></td>
              <td class="py-2 text-stone-500">{{ r.oleh }}</td>
            </tr>
            <tr v-if="!riwayat.length"><td colspan="5" class="py-6 text-center text-stone-400">Belum ada perubahan status.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <details :class="kartu">
      <summary class="cursor-pointer text-[13px] font-bold text-cam-ink">Dasar syarat geometri</summary>
      <ul class="mt-3 list-disc pl-5 space-y-1 text-[11.5px] text-stone-600">
        <li>Lebar jalan lurus paling kurang {{ angka(opsi.faktorLebar.dua) }} kali lebar unit terbesar untuk jalan dua arah, dan {{ angka(opsi.faktorLebar.satu) }} kali untuk satu arah.</li>
        <li>Tanggul pengaman di sisi luar jalan setinggi paling kurang 3/4 diameter roda unit terbesar. Jalan box cut boleh tanpa tanggul.</li>
        <li>Kemiringan jalan (grade) tidak lebih dari {{ angka(opsi.gradeMaks) }}%. Di atas itu harus didukung kajian teknis.</li>
        <li>Kemiringan melintang (cross slope) paling kurang {{ angka(opsi.crossSlopeMin) }}% supaya air hujan mengalir ke paritan.</li>
        <li>Separator di tikungan dan persimpangan setinggi paling kurang 1/2 diameter roda unit terbesar, dengan lebar atas paling kurang selebar roda itu.</li>
        <li>Sudut belokan pada pertigaan tidak kurang dari {{ angka(opsi.sudutMin) }} derajat.</li>
      </ul>
      <p class="mt-3 text-[10.5px] text-stone-400">Dasar: {{ opsi.dasar }}. Ruas tanpa ukuran unit acuan tidak dinilai lebar, tanggul, dan separatornya.</p>
    </details>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
