<script setup lang="ts">
/**
 * Titik dan jadwal pemantauan (Update 83).
 *
 * Setiap jadwal menempel pada satu titik dan satu parameter. Slotnya
 * mengikuti kalender (bulan, triwulan, semester, tahun) dan statusnya
 * dihitung server dari hasil uji: hanya yang sudah disetujui yang
 * membuat slot terpenuhi. Hasil uji dicatat lewat rute pemantauan mutu
 * yang sama, sehingga tetap melewati alur ajukan dan setujui.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import RklNav from '../../Components/RklNav.vue';

type Opsi = { value: string; label: string };
type Slot = { awal: string; akhir: string; label: string; pendek: string; status: string; uji: number };
type Cakupan = { slot: Slot[]; jumlah: number; wajib: number; terpenuhi: number; menunggu: number; terlewat: number; berjalan: number; belum: number; persen: number | null; lengkap: boolean };
type Jadwal = {
  id: number; titikId: number; parameterId: number; parameter: string | null; parameterKode: string | null; satuan: string | null; rentang: string | null;
  komitmenId: number | null; komitmen: string | null; frekuensi: string; frekuensiLabel: string; mulai: string | null; mulaiLabel: string | null; aktif: boolean;
  cakupan: Cakupan | null;
  terakhir: { tanggal: string | null; nilai: number; satuan: string | null; melanggar: boolean; status: string; statusLabel: string } | null;
  berikut: { label: string; akhir: string; sisa: number } | null;
};
type Titik = {
  id: number; kode: string; nama: string; label: string; media: string; jenis: string; jenisLabel: string; lokasi: string | null;
  lintang: number | null; bujur: number | null; koordinat: string | null; dokumenId: number | null; dokumen: string | null;
  aktif: boolean; catatan: string | null; jadwal: Jadwal[];
};

const props = defineProps<{
  titik: Titik[];
  periode: { tahun: number; semester: number; nama: string; awal: string; akhir: string };
  semesterOpsi: Array<{ tahun: number; semester: number; label: string }>;
  ringkas: { jadwal: number; jumlah: number; wajib: number; terpenuhi: number; menunggu: number; terlewat: number; berjalan: number; persen: number | null; titikAktif: number; tanpaJadwal: string[] };
  parameter: Array<{ id: number; kode: string; nama: string; media: string; satuan: string | null; rentang: string }>;
  dokumen: Array<{ id: number; label: string }>;
  komitmenRpl: Array<{ id: number; label: string }>;
  opsi: { media: string[]; jenisTitik: Opsi[]; frekuensi: Opsi[]; slotLabel: Record<string, string>; kini: string; awalBulan: string };
  bolehKelola: boolean;
  tautan: Record<string, string | null>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const judulIsian = 'text-[11px] font-bold text-stone-500';
const angka = (v: number | null | undefined, d = 3) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
const url = (k: string) => props.tautan[k] ?? '';
const warnaPersen = (p: number | null | undefined) => p === null || p === undefined ? 'text-stone-500' : p >= 90 ? 'text-emerald-700' : p >= 70 ? 'text-amber-700' : 'text-red-700';

const warnaSlot: Record<string, string> = {
  terpenuhi: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  menunggu: 'bg-amber-50 text-amber-800 border-amber-200',
  terlewat: 'bg-red-50 text-red-700 border-red-200',
  berjalan: 'bg-sky-50 text-sky-700 border-sky-200',
  belum: 'bg-stone-50 text-stone-500 border-stone-200',
  luar: 'bg-stone-50 text-stone-500 border-stone-200',
};
const tandaSlot: Record<string, string> = { terpenuhi: '✓', menunggu: '…', terlewat: '✕', berjalan: '○', belum: '·', luar: '·' };
const teksSisa = (s: number) => s < 0 ? `lewat ${Math.abs(s)} hari` : s === 0 ? 'berakhir hari ini' : `${s} hari lagi`;

const pilihSemester = ref(`${props.periode.tahun}-${props.periode.semester}`);
function muat() {
  const [tahun, semester] = pilihSemester.value.split('-');
  router.get(url('titik'), { tahun, semester }, { preserveScroll: true });
}

const titikAktif = computed(() => props.titik.filter((t) => t.aktif));
const parameterUntuk = (titikId: number | string) => {
  const t = props.titik.find((x) => String(x.id) === String(titikId));
  return t ? props.parameter.filter((p) => p.media === t.media) : [];
};

/* ══════════ catat hasil uji ══════════ */
const uji = useForm({ titik_id: (titikAktif.value[0]?.id ?? '') as number | string, lingkungan_parameter_id: '' as number | string, tanggal: props.opsi.kini, nilai: '' as number | string, laboratorium: '', catatan: '' });
const parameterUji = computed(() => {
  const t = props.titik.find((x) => String(x.id) === String(uji.titik_id));
  const berjadwal = new Set((t?.jadwal ?? []).filter((j) => j.aktif).map((j) => j.parameterId));
  // Parameter berjadwal di titik itu lebih dulu, sisanya yang semedia.
  return parameterUntuk(uji.titik_id).slice().sort((a, b) => Number(berjadwal.has(b.id)) - Number(berjadwal.has(a.id)));
});
function catatUntuk(t: Titik, j: Jadwal) {
  uji.titik_id = t.id;
  uji.lingkungan_parameter_id = j.parameterId;
  uji.clearErrors();
  document.getElementById('form-uji')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
function simpanUji() {
  uji.post(url('simpanPantau'), { preserveScroll: true, onSuccess: () => uji.reset('nilai', 'catatan') });
}

/* ══════════ titik ══════════ */
const ubahTitikId = ref<number | null>(null);
const tt = useForm({
  kode: '', nama: '', media: 'air', jenis: 'ambien', dokumen_id: '' as number | string, lokasi: '',
  lintang: '' as number | string, bujur: '' as number | string, aktif: true, catatan: '',
});
function ubahTitik(t: Titik) {
  ubahTitikId.value = t.id;
  tt.clearErrors();
  Object.assign(tt, {
    kode: t.kode, nama: t.nama, media: t.media, jenis: t.jenis, dokumen_id: t.dokumenId ?? '', lokasi: t.lokasi ?? '',
    lintang: t.lintang ?? '', bujur: t.bujur ?? '', aktif: t.aktif, catatan: t.catatan ?? '',
  });
  document.getElementById('form-titik')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
function batalTitik() {
  ubahTitikId.value = null;
  tt.reset();
  tt.clearErrors();
}
function simpanTitik() {
  if (ubahTitikId.value) {
    tt.put(url('ubahTitik').replace('__ID__', String(ubahTitikId.value)), { preserveScroll: true, onSuccess: batalTitik });
  } else {
    tt.post(url('simpanTitik'), { preserveScroll: true, onSuccess: batalTitik });
  }
}

/* ══════════ jadwal ══════════ */
const jd = useForm({
  titik: (titikAktif.value[0]?.id ?? '') as number | string, parameter_id: '' as number | string, frekuensi: 'bulanan',
  komitmen_id: '' as number | string, mulai: props.opsi.awalBulan, aktif: true,
});
function ubahJadwal(t: Titik, j: Jadwal) {
  jd.clearErrors();
  Object.assign(jd, { titik: t.id, parameter_id: j.parameterId, frekuensi: j.frekuensi, komitmen_id: j.komitmenId ?? '', mulai: j.mulai ?? props.opsi.awalBulan, aktif: j.aktif });
  document.getElementById('form-jadwal')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
function simpanJadwal() {
  jd.transform((d) => ({ parameter_id: d.parameter_id, frekuensi: d.frekuensi, komitmen_id: d.komitmen_id || null, mulai: d.mulai, aktif: d.aktif }))
    .post(url('simpanJadwal').replace('__ID__', String(jd.titik)), { preserveScroll: true, onSuccess: () => jd.reset('parameter_id', 'komitmen_id') });
}
</script>

<template>
  <Head title="Titik & Jadwal Pemantauan" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <RklNav :tautan="props.tautan" aktif="titik" />

    <section :class="kartu" class="flex flex-wrap items-end justify-between gap-3">
      <label :class="judulIsian" class="min-w-[220px]">Semester
        <select v-model="pilihSemester" :class="masukan" @change="muat">
          <option v-for="s in semesterOpsi" :key="`${s.tahun}-${s.semester}`" :value="`${s.tahun}-${s.semester}`">{{ s.label }}</option>
        </select>
      </label>
      <p class="max-w-[640px] text-[11.5px] text-stone-500">
        Slot terpenuhi bila ada hasil uji yang sudah disetujui di dalamnya. Hasil uji yang masih draf atau diajukan tampil sebagai menunggu tinjauan.
        Dua contoh dalam satu bulan tidak menggantikan bulan yang terlewat.
      </p>
    </section>

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Titik aktif</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ ringkas.titikAktif }}</p>
        <p class="text-[11px]" :class="ringkas.tanpaJadwal.length ? 'text-amber-700' : 'text-stone-500'">
          {{ ringkas.tanpaJadwal.length ? 'Tanpa jadwal: ' + ringkas.tanpaJadwal.join(', ') : 'Semua titik aktif berjadwal' }}
        </p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Cakupan {{ periode.nama }}</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="warnaPersen(ringkas.persen)">{{ ringkas.persen === null ? '—' : angka(ringkas.persen, 1) + '%' }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.terpenuhi }} dari {{ ringkas.wajib }} slot jatuh tempo · {{ ringkas.jadwal }} jadwal aktif</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Slot terlewat</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.terlewat ? 'text-red-700' : 'text-emerald-700'">{{ ringkas.terlewat }}</p>
        <p class="text-[11px] text-stone-500">sudah berakhir tanpa hasil uji</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Menunggu tinjauan</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.menunggu ? 'text-amber-700' : 'text-cam-ink'">{{ ringkas.menunggu }}</p>
        <p class="text-[11px] text-stone-500">slot · <Link :href="url('pemantauan')" class="font-bold hover:underline">ajukan dan setujui hasil ujinya</Link></p>
      </div>
    </section>

    <!-- ═══════════ titik dan jadwalnya ═══════════ -->
    <p v-if="!titik.length" :class="kartu" class="text-[12px] text-stone-500">
      Belum ada titik pemantauan terdaftar. Hasil uji lama yang dicatat dengan nama titik yang sama ikut ditautkan saat titiknya didaftarkan.
    </p>
    <section v-for="t in titik" :key="t.id" :class="kartu" class="space-y-3" :style="t.aktif ? '' : 'opacity: .65'">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <div>
          <h2 class="text-[14px] font-bold text-cam-ink">{{ t.kode }} <span class="font-normal text-stone-500">{{ t.nama }}</span></h2>
          <p class="text-[11px] text-stone-500">
            Media {{ t.media }} · {{ t.jenisLabel }}<span v-if="t.lokasi"> · {{ t.lokasi }}</span><span v-if="t.koordinat"> · {{ t.koordinat }}</span>
            <span v-if="t.dokumen"> · {{ t.dokumen }}</span><span v-if="!t.aktif"> · nonaktif</span>
          </p>
        </div>
        <button v-if="bolehKelola" type="button" class="text-[11px] font-bold text-stone-500" @click="ubahTitik(t)">Ubah titik</button>
      </div>
      <p v-if="!t.jadwal.length" class="text-[12px] text-stone-400">Belum ada jadwal parameter di titik ini.</p>
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[900px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Parameter</th><th class="py-2 pr-3">Jadwal</th><th class="py-2 pr-3">Slot {{ periode.nama }}</th>
              <th class="py-2 pr-3">Hasil uji terakhir</th><th class="py-2 pr-3">Berikutnya</th><th class="py-2"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="j in t.jadwal" :key="j.id" class="border-t border-stone-100 align-top" :class="j.aktif ? '' : 'opacity-60'">
              <td class="py-2 pr-3"><span class="font-bold text-cam-ink">{{ j.parameterKode }}</span> {{ j.parameter }}<span class="block text-[10.5px] text-stone-500">{{ j.rentang }}</span></td>
              <td class="py-2 pr-3">{{ j.frekuensiLabel }}<span class="block text-[10.5px] text-stone-500">sejak {{ j.mulaiLabel }}<span v-if="j.komitmen"> · {{ j.komitmen }}</span><span v-if="!j.aktif"> · dihentikan</span></span></td>
              <td class="py-2 pr-3">
                <div v-if="j.cakupan" class="flex flex-wrap gap-1">
                  <span v-for="s in j.cakupan.slot" :key="s.awal" class="rounded border px-1.5 py-0.5 text-[10.5px] font-bold"
                        :class="warnaSlot[s.status]" :title="`${s.label}: ${opsi.slotLabel[s.status] ?? s.status}${s.uji ? ', ' + s.uji + ' hasil uji' : ''}`">
                    {{ s.pendek }} {{ tandaSlot[s.status] }}
                  </span>
                  <span v-if="!j.cakupan.slot.length" class="text-[11px] text-stone-400">Tidak ada slot pada semester ini</span>
                </div>
                <span v-else class="text-[11px] text-stone-400">Tidak dihitung</span>
              </td>
              <td class="py-2 pr-3">
                <template v-if="j.terakhir">
                  <span :class="j.terakhir.melanggar ? 'font-bold text-red-700' : ''">{{ angka(j.terakhir.nilai) }} {{ j.terakhir.satuan }}</span>
                  <span class="block text-[10.5px] text-stone-500">{{ j.terakhir.tanggal }} · {{ j.terakhir.statusLabel }}</span>
                </template>
                <span v-else class="text-[11px] text-stone-400">Belum ada</span>
              </td>
              <td class="py-2 pr-3">
                <template v-if="j.berikut">{{ j.berikut.label }}<span class="block text-[10.5px]" :class="j.berikut.sisa <= 7 ? 'font-bold text-amber-700' : 'text-stone-500'">sampai {{ j.berikut.akhir }} · {{ teksSisa(j.berikut.sisa) }}</span></template>
                <span v-else class="text-[11px] text-stone-400">—</span>
              </td>
              <td class="whitespace-nowrap py-2 text-right">
                <button v-if="t.aktif && j.aktif" type="button" class="text-[11px] font-bold text-emerald-700" @click="catatUntuk(t, j)">Catat hasil</button>
                <button v-if="bolehKelola" type="button" class="ml-3 text-[11px] font-bold text-stone-500" @click="ubahJadwal(t, j)">Ubah jadwal</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- ═══════════ catat hasil uji ═══════════ -->
    <section v-if="titikAktif.length" id="form-uji" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Catat hasil uji</h2>
      <p class="text-[11.5px] text-stone-500">Tersimpan sebagai draf di pemantauan mutu. Slotnya terpenuhi setelah hasil uji diajukan dan disetujui KTT atau administrator.</p>
      <form class="mt-3 grid gap-3 md:grid-cols-6" @submit.prevent="simpanUji">
        <label :class="judulIsian">Titik
          <select v-model="uji.titik_id" :class="masukan" required @change="uji.lingkungan_parameter_id = ''">
            <option v-for="t in titikAktif" :key="t.id" :value="t.id">{{ t.kode }} {{ t.nama }}</option>
          </select>
        </label>
        <label :class="judulIsian" class="md:col-span-2">Parameter
          <select v-model="uji.lingkungan_parameter_id" :class="masukan" required>
            <option value="">Pilih parameter</option>
            <option v-for="p in parameterUji" :key="p.id" :value="p.id">{{ p.kode }} {{ p.nama }} ({{ p.rentang }})</option>
          </select>
        </label>
        <label :class="judulIsian">Tanggal contoh
          <input v-model="uji.tanggal" type="date" :class="masukan" :max="opsi.kini" required />
        </label>
        <label :class="judulIsian">Nilai
          <input v-model="uji.nilai" type="number" step="0.0001" :class="masukan" required />
        </label>
        <label :class="judulIsian">Laboratorium
          <input v-model="uji.laboratorium" type="text" :class="masukan" maxlength="150" />
        </label>
        <label :class="judulIsian" class="md:col-span-5">Catatan
          <input v-model="uji.catatan" type="text" :class="masukan" maxlength="2000" />
        </label>
        <div class="flex items-end">
          <button class="eq-btn-utama" :disabled="uji.processing">Simpan draf</button>
        </div>
      </form>
      <p v-for="(e, kunci) in uji.errors" :key="kunci" class="mt-2 text-[11px] text-red-600">{{ e }}</p>
    </section>

    <section v-if="bolehKelola" class="grid gap-4 lg:grid-cols-2">
      <!-- ═══════════ jadwal ═══════════ -->
      <div id="form-jadwal" :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Tambah atau ubah jadwal</h2>
        <p class="text-[11.5px] text-stone-500">Satu parameter di satu titik punya satu jadwal; menyimpan pasangan yang sama memperbarui jadwalnya. Slot yang berakhir sebelum tanggal mulai tidak dihitung.</p>
        <p v-if="!titikAktif.length" class="mt-2 text-[12px] text-stone-400">Daftarkan titik lebih dulu.</p>
        <form v-else class="mt-3 grid gap-3 sm:grid-cols-2" @submit.prevent="simpanJadwal">
          <label :class="judulIsian">Titik
            <select v-model="jd.titik" :class="masukan" required @change="jd.parameter_id = ''">
              <option v-for="t in titikAktif" :key="t.id" :value="t.id">{{ t.kode }} {{ t.nama }} ({{ t.media }})</option>
            </select>
          </label>
          <label :class="judulIsian">Parameter
            <select v-model="jd.parameter_id" :class="masukan" required>
              <option value="">Pilih parameter</option>
              <option v-for="p in parameterUntuk(jd.titik)" :key="p.id" :value="p.id">{{ p.kode }} {{ p.nama }}</option>
            </select>
          </label>
          <label :class="judulIsian">Frekuensi
            <select v-model="jd.frekuensi" :class="masukan" required>
              <option v-for="f in opsi.frekuensi" :key="f.value" :value="f.value">{{ f.label }}</option>
            </select>
          </label>
          <label :class="judulIsian">Mulai berlaku
            <input v-model="jd.mulai" type="date" :class="masukan" required />
          </label>
          <label :class="judulIsian" class="sm:col-span-2">Melaksanakan baris RPL
            <select v-model="jd.komitmen_id" :class="masukan">
              <option value="">Tanpa tautan</option>
              <option v-for="k in komitmenRpl" :key="k.id" :value="k.id">{{ k.label }}</option>
            </select>
          </label>
          <label class="flex items-center gap-2 text-[12px] text-stone-600">
            <input v-model="jd.aktif" type="checkbox" class="rounded border-stone-300" /> Jadwal berjalan
          </label>
          <div class="flex items-end">
            <button class="eq-btn-utama" :disabled="jd.processing">Simpan jadwal</button>
          </div>
        </form>
        <p v-for="(e, kunci) in jd.errors" :key="kunci" class="mt-2 text-[11px] text-red-600">{{ e }}</p>
      </div>

      <!-- ═══════════ titik ═══════════ -->
      <div id="form-titik" :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">{{ ubahTitikId ? `Ubah titik ${tt.kode}` : 'Daftarkan titik' }}</h2>
        <p class="text-[11.5px] text-stone-500">Kode dan koordinat mengikuti peta titik pemantauan pada dokumen lingkungan. Media titik tidak dapat diubah setelah berjadwal.</p>
        <form class="mt-3 grid gap-3 sm:grid-cols-2" @submit.prevent="simpanTitik">
          <label :class="judulIsian">Kode
            <input v-model="tt.kode" type="text" :class="masukan" maxlength="40" required placeholder="AP-01" />
          </label>
          <label :class="judulIsian">Nama
            <input v-model="tt.nama" type="text" :class="masukan" maxlength="150" required />
          </label>
          <label :class="judulIsian">Media
            <select v-model="tt.media" :class="masukan" required>
              <option v-for="m in opsi.media" :key="m" :value="m">{{ m }}</option>
            </select>
          </label>
          <label :class="judulIsian">Jenis titik
            <select v-model="tt.jenis" :class="masukan" required>
              <option v-for="j in opsi.jenisTitik" :key="j.value" :value="j.value">{{ j.label }}</option>
            </select>
          </label>
          <label :class="judulIsian" class="sm:col-span-2">Ditetapkan dalam dokumen
            <select v-model="tt.dokumen_id" :class="masukan">
              <option value="">Tidak ditautkan</option>
              <option v-for="d in dokumen" :key="d.id" :value="d.id">{{ d.label }}</option>
            </select>
          </label>
          <label :class="judulIsian" class="sm:col-span-2">Lokasi
            <input v-model="tt.lokasi" type="text" :class="masukan" maxlength="200" />
          </label>
          <label :class="judulIsian">Lintang (desimal)
            <input v-model="tt.lintang" type="number" step="0.0000001" min="-90" max="90" :class="masukan" />
          </label>
          <label :class="judulIsian">Bujur (desimal)
            <input v-model="tt.bujur" type="number" step="0.0000001" min="-180" max="180" :class="masukan" />
          </label>
          <label class="flex items-center gap-2 text-[12px] text-stone-600">
            <input v-model="tt.aktif" type="checkbox" class="rounded border-stone-300" /> Titik aktif
          </label>
          <div class="flex items-end gap-2">
            <button class="eq-btn-utama" :disabled="tt.processing">{{ ubahTitikId ? 'Simpan perubahan' : 'Daftarkan titik' }}</button>
            <button v-if="ubahTitikId" type="button" class="text-[11px] font-bold text-stone-500" @click="batalTitik">Batal</button>
          </div>
        </form>
        <p v-for="(e, kunci) in tt.errors" :key="kunci" class="mt-2 text-[11px] text-red-600">{{ e }}</p>
      </div>
    </section>
  </div>
</template>
