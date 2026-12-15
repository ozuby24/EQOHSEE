<script setup lang="ts">
/**
 * Survei kecepatan (Update 78).
 *
 * Kecepatan nyata unit di tiap ruas dinilai dengan V85, kecepatan yang
 * tidak dilampaui 85% pengemudi. Rata-rata menyembunyikan segelintir
 * pengemudi yang jauh di atas batas; V85 dan jumlah pembacaan di atas
 * batas tidak. Pratinjau di formulir menghitung ulang rumus yang sama
 * dengan App\Support\LaluLintas; angka yang disimpan tetap hitungan server.
 */
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import NavAngkutan from '../../Components/Angkutan/NavAngkutan.vue';
import { useDialog } from '../../dialog';

type Ukur = { id: number; unit: string | null; muatan: string | null; kecepatan: number; nama: string | null; tingkat: string | null };
type Survei = {
  id: number; jalanId: number; jalan: string | null; jalanNama: string | null; waktu: string | null; petugas: string; alat: string;
  lokasi: string | null; cuaca: string | null; batas: number; jumlah: number; rata: number | null; v85: number | null; maks: number | null;
  lebih: number; persenLebih: number | null; catatan: string | null; ukur: Ukur[];
};
type Ruas = {
  id: number; kode: string; nama: string; status: string; batas: number | null;
  survei: { waktu: string | null; batas: number; v85: number | null; rata: number | null; maks: number | null; jumlah: number; persenLebih: number | null; usang: boolean } | null;
};
type Baris = { kecepatan_kmh: number | ''; angkut_alat_id: number | ''; unit: string; muatan: string; nama: string };

const props = defineProps<{
  ruas: Ruas[];
  survei: Survei[];
  ringkas: { survei: number; pembacaan: number; persenLebih: number | null; v85Lebih: number; belum: number };
  tren: Array<{ label: string; jumlah: number; lebih: number; persen: number | null }>;
  alerts: Array<{ kode: string; level: string; judul: string; ket: string; saran: string }>;
  alat: Array<{ id: number; kode: string; nama: string | null }>;
  namaPekerja: string[];
  opsi: {
    alat: Record<string, string>; muatan: Record<string, string>;
    ambang: { toleransi: number; lebihRingan: number; lebihSedang: number; jendela: number; berulang: number; surveiHari: number };
    zonaMenit: number; zona: string;
  };
  tautan: Record<string, string>;
}>();

const { dialog, tanya, batal, lanjut } = useDialog();
const admin = computed(() => Boolean((usePage().props as any).pengguna?.admin));
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));
const angka = (v: number | null | undefined, d = 1) => (v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v));
const sekarang = () => new Date(Date.now() + Number(props.opsi.zonaMenit) * 60000).toISOString().slice(0, 16);

const warnaTingkat: Record<string, string> = {
  ringan: 'bg-amber-100 text-amber-800', sedang: 'bg-orange-100 text-orange-700', berat: 'bg-red-600 text-white',
};
const warnaStatus: Record<string, string> = {
  buka: 'bg-emerald-100 text-emerald-700', terbatas: 'bg-amber-100 text-amber-800', tutup: 'bg-red-600 text-white',
};
const labelStatus: Record<string, string> = { buka: 'Buka', terbatas: 'Terbatas', tutup: 'Tutup' };

/* ═══════════ rumus, sama dengan App\Support\LaluLintas ═══════════ */

function tingkat(v: number, batas: number): string | null {
  const lebih = Math.round((v - batas) * 10) / 10;
  if (lebih <= props.opsi.ambang.toleransi) return null;
  return lebih <= props.opsi.ambang.lebihRingan ? 'ringan' : lebih <= props.opsi.ambang.lebihSedang ? 'sedang' : 'berat';
}
function v85(nilai: number[]): number | null {
  if (!nilai.length) return null;
  const s = [...nilai].sort((a, b) => a - b);
  const p = 0.85 * (s.length - 1);
  const bawah = Math.floor(p);
  const atas = Math.ceil(p);
  return Math.round((s[bawah] + (s[atas] - s[bawah]) * (p - bawah)) * 10) / 10;
}

/* ═══════════ formulir survei ═══════════ */

const barisKosong = (): Baris => ({ kecepatan_kmh: '', angkut_alat_id: '', unit: '', muatan: '', nama: '' });
const ruasAwal = props.ruas.find((r) => r.status !== 'tutup' && r.batas && (!r.survei || r.survei.usang)) ?? props.ruas.find((r) => r.status !== 'tutup');
const form = useForm<any>({
  angkut_jalan_id: ruasAwal?.id ?? '', waktu: sekarang(), petugas: '', alat: 'speed-gun', lokasi: '', cuaca: '',
  batas_kmh: '' as number | '', catat_pelanggaran: true, catatan: '', ukur: [barisKosong(), barisKosong(), barisKosong()] as Baris[],
});
const ruasPilih = computed(() => props.ruas.find((r) => r.id === Number(form.angkut_jalan_id)) || null);
const batasBerlaku = computed(() => Number(form.batas_kmh) || ruasPilih.value?.batas || 0);

const cepat = ref('');
/** "42 45,5 38" atau "42,45,38": koma dengan satu angka di belakangnya dibaca desimal. */
function isiCepat() {
  const potong = cepat.value.split(/[\s;]+/).flatMap((t) => (/^\d+,\d$/.test(t) ? [t.replace(',', '.')] : t.split(',')));
  const nilai = potong.map((t) => Number(t)).filter((v) => Number.isFinite(v) && v > 0 && v <= 150);
  if (!nilai.length) return;
  const terisi = form.ukur.filter((b: Baris) => b.kecepatan_kmh !== '' || b.nama.trim() || b.unit.trim() || b.angkut_alat_id !== '');
  form.ukur = [...terisi, ...nilai.map((v) => ({ ...barisKosong(), kecepatan_kmh: v }))];
  cepat.value = '';
}
const tambahBaris = () => form.ukur.push(barisKosong());
const buangBaris = (i: number) => { form.ukur.splice(i, 1); if (!form.ukur.length) form.ukur.push(barisKosong()); };

const nilaiUkur = computed<number[]>(() => form.ukur.map((b: Baris) => Number(b.kecepatan_kmh)).filter((v: number) => v > 0));
const pratinjau = computed(() => {
  const n = nilaiUkur.value;
  const b = batasBerlaku.value;
  if (!n.length) return null;
  const lebih = b ? n.filter((v) => tingkat(v, b) !== null).length : 0;
  return {
    jumlah: n.length, rata: Math.round((n.reduce((a, c) => a + c, 0) / n.length) * 10) / 10, v85: v85(n), maks: Math.max(...n),
    lebih, persen: Math.round((lebih / n.length) * 100),
  };
});
const akanDicatat = computed(() => (batasBerlaku.value && form.catat_pelanggaran
  ? form.ukur.filter((b: Baris) => b.nama.trim() && Number(b.kecepatan_kmh) > 0 && tingkat(Number(b.kecepatan_kmh), batasBerlaku.value) !== null).length
  : 0));

function simpan() {
  form.transform((d: any) => ({ ...d, ukur: d.ukur.filter((b: Baris) => Number(b.kecepatan_kmh) > 0) })).post(props.tautan.simpanSurvei, {
    preserveScroll: true,
    onSuccess: () => {
      form.reset('ukur', 'catatan', 'lokasi', 'cuaca', 'batas_kmh');
      form.ukur = [barisKosong(), barisKosong(), barisKosong()];
      form.waktu = sekarang();
    },
  });
}

/* ═══════════ riwayat ═══════════ */

const rinci = ref<number | null>(null);
async function hapus(s: Survei) {
  if (await tanya(`Hapus survei ${s.jalan ?? ''} ${s.waktu ?? ''}? Pelanggaran yang dicatat darinya tetap tersimpan.`)) {
    router.delete(untuk(props.tautan.hapusSurvei, s.id), { preserveScroll: true });
  }
}

const maksTren = computed(() => Math.max(10, ...props.tren.map((t) => t.persen ?? 0)));
const skalaV85 = (r: Ruas) => Math.max(r.survei?.maks ?? 0, r.survei?.v85 ?? 0, (r.survei?.batas ?? r.batas ?? 0) * 1.4, 10);
</script>

<template>
  <Head title="Survei Kecepatan" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <NavAngkutan :tautan="tautan" aktif="kecepatan" />

    <section v-if="alerts.length" class="grid gap-3 md:grid-cols-2">
      <div v-for="p in alerts" :key="p.kode" class="rounded-2xl border p-4" :class="p.level === 'tinggi' ? 'border-red-100 bg-red-50' : 'border-amber-100 bg-amber-50'">
        <b class="text-[12px]" :class="p.level === 'tinggi' ? 'text-red-700' : 'text-amber-700'">{{ p.judul }}</b>
        <p class="text-[11px] text-stone-600 mt-1">{{ p.ket }}</p>
        <p class="text-[11px] text-stone-700 mt-2 pt-2 border-t border-black/5"><span class="font-bold">Tindakan: </span>{{ p.saran }}</p>
      </div>
    </section>

    <section class="grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
      <article v-for="c in [
        { l: 'Survei 30 hari', v: String(ringkas.survei), k: 'pada semua ruas', w: 'text-cam-ink' },
        { l: 'Pembacaan', v: String(ringkas.pembacaan), k: 'unit terukur', w: 'text-cam-ink' },
        { l: 'Di atas batas', v: ringkas.persenLebih === null ? '—' : `${ringkas.persenLebih}%`, k: `lebih dari batas + ${opsi.ambang.toleransi} km/jam`, w: (ringkas.persenLebih ?? 0) >= 15 ? 'text-red-600' : 'text-emerald-700' },
        { l: 'Ruas V85 > batas', v: String(ringkas.v85Lebih), k: 'survei terakhir', w: ringkas.v85Lebih ? 'text-red-600' : 'text-emerald-700' },
        { l: 'Belum disurvei', v: String(ringkas.belum), k: `ruas berbatas, ${opsi.ambang.surveiHari} hari`, w: ringkas.belum ? 'text-amber-700' : 'text-emerald-700' },
      ]" :key="c.l" :class="kartu" class="!p-4">
        <p class="text-[10px] uppercase tracking-wide font-bold text-stone-400">{{ c.l }}</p>
        <p class="mt-2 text-lg font-extrabold" :class="c.w">{{ c.v }}</p>
        <p class="text-[10.5px] text-stone-400">{{ c.k }}</p>
      </article>
    </section>

    <!-- ═══════════ per ruas ═══════════ -->
    <section :class="kartu">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-[14px] font-bold text-cam-ink">Kecepatan per ruas</h2>
        <p class="text-[11px] text-stone-400">Garis hitam batas, batang V85 survei terakhir, titik tertinggi terukur.</p>
      </div>
      <div class="mt-3 overflow-x-auto">
        <table class="w-full text-[12px]">
          <thead>
            <tr class="text-left text-[10px] uppercase tracking-wide text-stone-400 border-b border-stone-100">
              <th class="py-2 pr-3">Ruas</th><th class="py-2 pr-3">Batas</th><th class="py-2 pr-3 w-[38%]">V85 terhadap batas</th>
              <th class="py-2 pr-3">Rata / maks</th><th class="py-2 pr-3">Di atas batas</th><th class="py-2">Survei terakhir</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in ruas" :key="r.id" class="border-b border-stone-50 align-top">
              <td class="py-2 pr-3">
                <b class="text-cam-ink">{{ r.kode }}</b>
                <span class="ml-1 rounded-full px-2 py-0.5 text-[10px] font-bold" :class="warnaStatus[r.status]">{{ labelStatus[r.status] ?? r.status }}</span>
                <p class="text-[11px] text-stone-500">{{ r.nama }}</p>
              </td>
              <td class="py-2 pr-3">
                <span v-if="r.batas" class="font-bold text-stone-700">{{ r.batas }} km/jam</span>
                <span v-else class="text-amber-700">belum ditetapkan</span>
              </td>
              <td class="py-2 pr-3">
                <div v-if="r.survei && r.survei.v85 !== null" class="relative mt-1 h-3 rounded-full bg-stone-100" role="img"
                     :aria-label="`${r.kode}: V85 ${angka(r.survei.v85)} km/jam, batas ${r.survei.batas} km/jam`">
                  <div class="absolute inset-y-0 left-0 rounded-full" :class="r.survei.v85 > r.survei.batas ? 'bg-red-500' : 'bg-emerald-500'"
                       :style="{ width: `${Math.min(100, (r.survei.v85 / skalaV85(r)) * 100)}%` }" />
                  <div class="absolute -inset-y-1 w-0.5 bg-cam-ink" :style="{ left: `${(r.survei.batas / skalaV85(r)) * 100}%` }" />
                  <div v-if="r.survei.maks" class="absolute top-1/2 h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-red-700"
                       :style="{ left: `${Math.min(100, (r.survei.maks / skalaV85(r)) * 100)}%` }" />
                </div>
                <p v-if="r.survei" class="mt-1 text-[11px]" :class="(r.survei.v85 ?? 0) > r.survei.batas ? 'text-red-600 font-bold' : 'text-stone-600'">
                  V85 {{ angka(r.survei.v85) }} km/jam{{ r.survei.batas !== r.batas ? ` (batas saat survei ${r.survei.batas})` : '' }}
                </p>
                <p v-else class="text-[11px] text-stone-400">belum ada survei</p>
              </td>
              <td class="py-2 pr-3 text-stone-600">{{ r.survei ? `${angka(r.survei.rata)} / ${angka(r.survei.maks)}` : '—' }}</td>
              <td class="py-2 pr-3">
                <span v-if="r.survei && r.survei.persenLebih !== null" :class="r.survei.persenLebih >= 15 ? 'text-red-600 font-bold' : 'text-stone-600'">{{ r.survei.persenLebih }}%</span>
                <span v-else class="text-stone-400">—</span>
                <p v-if="r.survei" class="text-[10.5px] text-stone-400">dari {{ r.survei.jumlah }} pembacaan</p>
              </td>
              <td class="py-2">
                <span v-if="r.survei" :class="r.survei.usang ? 'text-amber-700 font-bold' : 'text-stone-600'">{{ r.survei.waktu }}</span>
                <span v-else class="text-stone-400">—</span>
                <p v-if="r.survei?.usang" class="text-[10.5px] text-amber-700">lebih dari {{ opsi.ambang.surveiHari }} hari</p>
              </td>
            </tr>
            <tr v-if="!ruas.length"><td colspan="6" class="py-6 text-center text-stone-400">Belum ada ruas aktif. Daftarkan ruas di halaman Jalan Tambang beserta batas kecepatannya.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- ═══════════ formulir survei ═══════════ -->
    <section id="formulir-survei" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Catat survei kecepatan</h2>
      <p class="text-[11.5px] text-stone-500">
        Ukur di bagian ruas yang lurus atau menurun, tempat pengemudi biasanya memacu unit. Ambil sedikitnya 30 pembacaan, termasuk shift malam.
        Pembacaan yang lebih dari {{ opsi.ambang.toleransi }} km/jam di atas batas dihitung melanggar; selisih sampai {{ opsi.ambang.toleransi }} km/jam dianggap ketelitian alat.
      </p>
      <form class="mt-3 grid gap-5 lg:grid-cols-[3fr_2fr]" @submit.prevent="simpan">
        <div class="space-y-4">
          <div class="grid gap-3 sm:grid-cols-4">
            <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Ruas
              <select v-model="form.angkut_jalan_id" required :class="masukan">
                <option value="" disabled>pilih ruas</option>
                <option v-for="r in ruas" :key="r.id" :value="r.id">{{ r.kode }} · {{ r.nama }}{{ r.batas ? ` · batas ${r.batas} km/jam` : ' · batas belum ditetapkan' }}</option>
              </select>
            </label>
            <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Waktu ({{ opsi.zona }})<input v-model="form.waktu" type="datetime-local" required :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Petugas<input v-model="form.petugas" type="text" required maxlength="120" :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Alat ukur
              <select v-model="form.alat" :class="masukan"><option v-for="(t, k) in opsi.alat" :key="k" :value="k">{{ t }}</option></select>
            </label>
            <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Titik ukur<input v-model="form.lokasi" type="text" maxlength="150" :class="masukan" placeholder="mis. KM 2,4 turunan ramp"></label>
            <label class="text-[11px] font-bold text-stone-500">Cuaca<input v-model="form.cuaca" type="text" maxlength="60" :class="masukan" placeholder="cerah, gerimis"></label>
            <label class="text-[11px] font-bold text-stone-500">Batas (km/jam)
              <input v-model="form.batas_kmh" type="number" min="5" max="80" step="5" :class="masukan" :placeholder="ruasPilih?.batas ? String(ruasPilih.batas) : 'wajib'">
            </label>
          </div>
          <p v-if="ruasPilih && !ruasPilih.batas" class="-mt-2 text-[11px] text-amber-700">Ruas {{ ruasPilih.kode }} belum punya batas kecepatan. Isi batas yang berlaku saat survei, lalu tetapkan di halaman Jalan Tambang.</p>

          <fieldset class="rounded-xl border border-stone-100 p-3">
            <legend class="px-1 text-[11px] font-bold text-stone-500">Pembacaan</legend>
            <div class="flex flex-wrap items-end gap-2">
              <label class="flex-1 min-w-[220px] text-[11px] font-bold text-stone-500">Isi cepat, banyak angka sekaligus
                <input v-model="cepat" type="text" :class="masukan" placeholder="mis. 38 41 44,5 39 47" @keydown.enter.prevent="isiCepat">
              </label>
              <button type="button" class="eq-btn-lain" @click="isiCepat">Tambahkan</button>
            </div>
            <p class="mt-1 text-[10.5px] text-stone-400">Isi nama pengemudi bila dikenali; pembacaan bernama yang melanggar langsung tercatat sebagai pelanggaran.</p>
            <div class="mt-3 overflow-x-auto">
              <table class="w-full text-[12px]">
                <thead>
                  <tr class="text-left text-[10px] uppercase tracking-wide text-stone-400">
                    <th class="pb-1 pr-2 w-6">#</th><th class="pb-1 pr-2 w-24">km/jam</th><th class="pb-1 pr-2">Unit</th>
                    <th class="pb-1 pr-2 w-28">Muatan</th><th class="pb-1 pr-2">Pengemudi</th><th class="pb-1 w-20"></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(b, i) in (form.ukur as Baris[])" :key="i" class="align-top">
                    <td class="py-1 pr-2 text-stone-400">{{ i + 1 }}</td>
                    <td class="py-1 pr-2"><input v-model="b.kecepatan_kmh" type="number" step="0.1" min="1" max="150" class="w-full rounded-lg border-stone-200 text-[12px]" :aria-label="`Kecepatan baris ${i + 1}`"></td>
                    <td class="py-1 pr-2">
                      <select v-if="alat.length" v-model="b.angkut_alat_id" class="w-full rounded-lg border-stone-200 text-[12px]" :aria-label="`Unit baris ${i + 1}`">
                        <option value="">{{ b.unit ? 'lainnya' : '—' }}</option>
                        <option v-for="a in alat" :key="a.id" :value="a.id">{{ a.kode }}</option>
                      </select>
                      <input v-if="!alat.length || b.angkut_alat_id === ''" v-model="b.unit" type="text" maxlength="40" class="mt-1 w-full rounded-lg border-stone-200 text-[11px]" placeholder="unit lain, mis. LV-07" :aria-label="`Unit lain baris ${i + 1}`">
                    </td>
                    <td class="py-1 pr-2">
                      <select v-model="b.muatan" class="w-full rounded-lg border-stone-200 text-[12px]" :aria-label="`Muatan baris ${i + 1}`">
                        <option value="">—</option>
                        <option v-for="(t, k) in opsi.muatan" :key="k" :value="k">{{ t }}</option>
                      </select>
                    </td>
                    <td class="py-1 pr-2"><input v-model="b.nama" type="text" maxlength="150" list="nama-pekerja-kecepatan" class="w-full rounded-lg border-stone-200 text-[12px]" :aria-label="`Pengemudi baris ${i + 1}`"></td>
                    <td class="py-1 text-right whitespace-nowrap">
                      <span v-if="batasBerlaku && Number(b.kecepatan_kmh) > 0 && tingkat(Number(b.kecepatan_kmh), batasBerlaku)"
                            class="rounded-full px-2 py-0.5 text-[10px] font-bold" :class="warnaTingkat[tingkat(Number(b.kecepatan_kmh), batasBerlaku) ?? '']">{{ tingkat(Number(b.kecepatan_kmh), batasBerlaku) }}</span>
                      <button type="button" class="ml-2 text-[11px] font-bold text-stone-400" :aria-label="`Buang baris ${i + 1}`" @click="buangBaris(i)">×</button>
                    </td>
                  </tr>
                </tbody>
              </table>
              <datalist id="nama-pekerja-kecepatan"><option v-for="n in namaPekerja" :key="n" :value="n" /></datalist>
            </div>
            <button type="button" class="mt-2 text-[11px] font-bold text-cam-ink" @click="tambahBaris">+ Tambah baris</button>
          </fieldset>

          <label class="block text-[11px] font-bold text-stone-500">Catatan<input v-model="form.catatan" type="text" maxlength="2000" :class="masukan" placeholder="mis. jalan basah sisa hujan, dua unit LV tanpa nama"></label>
        </div>

        <aside class="space-y-3">
          <div class="rounded-xl border border-stone-100 bg-stone-50 p-4">
            <h3 class="text-[12px] font-bold text-cam-ink">Pratinjau</h3>
            <template v-if="pratinjau">
              <dl class="mt-2 grid grid-cols-2 gap-2 text-[11.5px]">
                <div><dt class="text-stone-400">Pembacaan</dt><dd class="font-bold text-stone-700">{{ pratinjau.jumlah }}</dd></div>
                <div><dt class="text-stone-400">Rata-rata</dt><dd class="font-bold text-stone-700">{{ angka(pratinjau.rata) }} km/jam</dd></div>
                <div>
                  <dt class="text-stone-400">V85</dt>
                  <dd class="font-bold" :class="batasBerlaku && (pratinjau.v85 ?? 0) > batasBerlaku ? 'text-red-600' : 'text-emerald-700'">{{ angka(pratinjau.v85) }} km/jam</dd>
                </div>
                <div><dt class="text-stone-400">Tertinggi</dt><dd class="font-bold text-stone-700">{{ angka(pratinjau.maks) }} km/jam</dd></div>
                <div class="col-span-2">
                  <dt class="text-stone-400">Di atas batas {{ batasBerlaku ? `${batasBerlaku} km/jam` : '' }}</dt>
                  <dd class="font-bold" :class="pratinjau.persen >= 15 ? 'text-red-600' : 'text-stone-700'">{{ batasBerlaku ? `${pratinjau.lebih} (${pratinjau.persen}%)` : 'isi batas dulu' }}</dd>
                </div>
              </dl>
              <p v-if="pratinjau.jumlah < 30" class="mt-2 text-[10.5px] text-amber-700">Kurang dari 30 pembacaan; V85 dari sampel kecil mudah meleset.</p>
            </template>
            <p v-else class="mt-2 text-[11.5px] text-stone-400">Isi pembacaan untuk melihat V85.</p>
          </div>
          <label class="flex items-start gap-2 text-[12px] text-stone-600">
            <input v-model="form.catat_pelanggaran" type="checkbox" class="mt-0.5 rounded border-stone-300">
            <span>Catat pelanggaran untuk pembacaan bernama yang melanggar<template v-if="akanDicatat"> ({{ akanDicatat }} akan dicatat)</template>.</span>
          </label>
          <button class="eq-btn-utama w-full" :disabled="form.processing || !nilaiUkur.length">Simpan survei</button>
          <p v-for="(e, k) in form.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</p>
        </aside>
      </form>
    </section>

    <!-- ═══════════ tren ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Tren 12 minggu: pembacaan di atas batas</h2>
      <p class="text-[11px] text-stone-500">Persen pembacaan yang melanggar per minggu, dari Senin. Minggu tanpa survei tidak berbatang.</p>
      <div class="mt-3 flex h-32 items-end gap-1.5" role="img" :aria-label="`Persen pembacaan di atas batas per minggu, tertinggi ${maksTren}%`">
        <div v-for="t in tren" :key="t.label" class="flex-1 flex flex-col items-center justify-end h-full"
             :title="t.jumlah ? `Minggu ${t.label}: ${t.lebih} dari ${t.jumlah} pembacaan (${t.persen}%)` : `Minggu ${t.label}: tidak ada survei`">
          <span v-if="t.jumlah" class="text-[9.5px] text-stone-500">{{ t.persen }}%</span>
          <div class="w-full rounded-t" :class="(t.persen ?? 0) >= 15 ? 'bg-red-500' : 'bg-emerald-500'"
               :style="{ height: t.jumlah ? `${Math.max(3, ((t.persen ?? 0) / maksTren) * 100)}%` : '0' }" />
        </div>
      </div>
      <div class="mt-1 flex justify-between text-[10px] text-stone-400"><span>{{ tren[0]?.label }}</span><span>{{ tren[tren.length - 1]?.label }}</span></div>
    </section>

    <!-- ═══════════ riwayat survei ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Riwayat survei</h2>
      <div class="mt-3 overflow-x-auto">
        <table class="w-full text-[12px]">
          <thead>
            <tr class="text-left text-[10px] uppercase tracking-wide text-stone-400 border-b border-stone-100">
              <th class="py-2 pr-3">Waktu</th><th class="py-2 pr-3">Ruas</th><th class="py-2 pr-3">Batas</th><th class="py-2 pr-3">V85</th>
              <th class="py-2 pr-3">Rata / maks</th><th class="py-2 pr-3">Di atas batas</th><th class="py-2 pr-3">Petugas</th><th class="py-2"></th>
            </tr>
          </thead>
          <tbody>
            <template v-for="s in survei" :key="s.id">
              <tr class="border-b border-stone-50 align-top">
                <td class="py-2 pr-3 whitespace-nowrap">
                  <button type="button" class="font-bold text-cam-ink underline decoration-dotted" :aria-expanded="rinci === s.id" @click="rinci = rinci === s.id ? null : s.id">{{ s.waktu }}</button>
                </td>
                <td class="py-2 pr-3"><b class="text-stone-700">{{ s.jalan }}</b><p class="text-[10.5px] text-stone-400">{{ s.lokasi }}</p></td>
                <td class="py-2 pr-3 text-stone-600">{{ s.batas }}</td>
                <td class="py-2 pr-3 font-bold" :class="(s.v85 ?? 0) > s.batas ? 'text-red-600' : 'text-emerald-700'">{{ angka(s.v85) }}</td>
                <td class="py-2 pr-3 text-stone-600">{{ angka(s.rata) }} / {{ angka(s.maks) }}</td>
                <td class="py-2 pr-3" :class="(s.persenLebih ?? 0) >= 15 ? 'text-red-600 font-bold' : 'text-stone-600'">{{ s.lebih }} dari {{ s.jumlah }}</td>
                <td class="py-2 pr-3 text-stone-600">{{ s.petugas }}<p class="text-[10.5px] text-stone-400">{{ s.alat }}</p></td>
                <td class="py-2 text-right"><button v-if="admin" type="button" class="text-[11px] font-bold text-red-600" @click="hapus(s)">Hapus</button></td>
              </tr>
              <tr v-if="rinci === s.id" class="bg-stone-50">
                <td colspan="8" class="p-3">
                  <p v-if="s.cuaca || s.catatan" class="mb-2 text-[11px] text-stone-500">{{ [s.cuaca, s.catatan].filter(Boolean).join(' · ') }}</p>
                  <ul class="flex flex-wrap gap-1.5">
                    <li v-for="u in s.ukur" :key="u.id" class="rounded-lg border px-2 py-1 text-[11px]" :class="u.tingkat ? 'border-red-100 bg-red-50 text-red-700' : 'border-stone-200 bg-white text-stone-600'">
                      <b>{{ angka(u.kecepatan) }}</b>{{ u.unit ? ` · ${u.unit}` : '' }}{{ u.muatan === 'isi' ? ' · isi' : u.muatan === 'kosong' ? ' · kosong' : '' }}{{ u.nama ? ` · ${u.nama}` : '' }}
                    </li>
                  </ul>
                </td>
              </tr>
            </template>
            <tr v-if="!survei.length"><td colspan="8" class="py-6 text-center text-stone-400">Belum ada survei dalam {{ opsi.ambang.jendela }} hari terakhir.</td></tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
