<script setup lang="ts">
/**
 * Pelanggaran lalu lintas tambang (Update 78).
 *
 * Saran tindakan naik satu anak tangga (teguran, SP 1, SP 2, SP 3) untuk
 * tiap pelanggaran orang yang sama dalam jendela berulang. Pratinjau saran
 * di formulir memakai riwayat yang dikirim server; saran yang disimpan
 * tetap hitungan server. Tindakan yang lebih ringan dari saran boleh,
 * asal alasannya ditulis.
 */
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import NavAngkutan from '../../Components/Angkutan/NavAngkutan.vue';
import { useDialog } from '../../dialog';

type Pelanggaran = {
  id: number; waktu: string | null; nama: string; kunci: string; terhubung: boolean; jenis: string; jenisLabel: string;
  jalan: string | null; unit: string | null; kecepatan: number | null; batas: number | null; tingkat: string;
  tindakan: string; saran: string; diBawahSaran: boolean; sebelumnya: number; sumber: string; lokasi: string | null;
  pencatat: string; catatan: string | null; miners: string | null; bolehAjukan: boolean;
};

const props = defineProps<{
  pelanggaran: Pelanggaran[];
  ringkas: { jumlah: number; berat: number; kecepatan: number; berulang: number; keMiners: number; belumMiners: number };
  grafik: {
    jenis: Array<{ teks: string; n: number }>;
    perJam: number[];
    tren: Array<{ label: string; ringan: number; sedang: number; berat: number }>;
    berulang: Array<{ nama: string; n: number; berat: number; terakhir: string | null }>;
  };
  riwayatNama: Record<string, string[]>;
  alerts: Array<{ kode: string; level: string; judul: string; ket: string; saran: string }>;
  jalan: Array<{ id: number; kode: string; nama: string; batas: number | null }>;
  alat: Array<{ id: number; kode: string; nama: string | null }>;
  namaPekerja: string[];
  opsi: {
    sumber: Record<string, string>; tingkat: Record<string, string>;
    jenis: Array<{ kode: string; teks: string; minimum: string }>;
    tindakan: Array<{ kode: string; teks: string; berat: number }>;
    tangga: string[];
    ambang: { toleransi: number; lebihRingan: number; lebihSedang: number; jendela: number; berulang: number; surveiHari: number };
    zonaMenit: number; zona: string;
  };
  tautan: Record<string, string>;
}>();

const { dialog, tanya, batal, lanjut } = useDialog();
const admin = computed(() => Boolean((usePage().props as any).pengguna?.admin));
const galatMiners = computed<string | undefined>(() => (usePage().props as any).errors?.miners);
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));
const angka = (v: number | null | undefined, d = 1) => (v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v));
const sekarang = () => new Date(Date.now() + Number(props.opsi.zonaMenit) * 60000).toISOString().slice(0, 16);

const URUTAN: Record<string, number> = { ringan: 0, sedang: 1, berat: 2 };
const warnaTingkat: Record<string, string> = {
  ringan: 'bg-amber-100 text-amber-800', sedang: 'bg-orange-100 text-orange-700', berat: 'bg-red-600 text-white',
};

/* ═══════════ formulir ═══════════ */

const form = useForm<any>({
  waktu: sekarang(), nama: '', angkut_alat_id: '', angkut_jalan_id: '', jenis: 'kecepatan', kecepatan_kmh: '', batas_kmh: '',
  tingkat: '', sumber: 'pengawas', tindakan: 'teguran', lokasi: '', pencatat: '', catatan: '',
});
const jenisPilih = computed(() => props.opsi.jenis.find((j) => j.kode === form.jenis) ?? props.opsi.jenis[0]);
const jalanPilih = computed(() => props.jalan.find((j) => j.id === Number(form.angkut_jalan_id)) || null);
const batas = computed(() => Number(form.batas_kmh) || jalanPilih.value?.batas || 0);

const tingkatKecepatan = (v: number, b: number): string | null => {
  const lebih = Math.round((v - b) * 10) / 10;
  if (lebih <= props.opsi.ambang.toleransi) return null;
  return lebih <= props.opsi.ambang.lebihRingan ? 'ringan' : lebih <= props.opsi.ambang.lebihSedang ? 'sedang' : 'berat';
};
const tingkat = computed<string | null>(() => {
  if (form.jenis === 'kecepatan') return Number(form.kecepatan_kmh) > 0 && batas.value ? tingkatKecepatan(Number(form.kecepatan_kmh), batas.value) : null;
  return form.tingkat || jenisPilih.value.minimum;
});
watch(() => form.jenis, () => { form.tingkat = form.jenis === 'kecepatan' ? '' : jenisPilih.value.minimum; });

const kunci = (n: string) => n.trim().replace(/\s+/g, ' ').toLowerCase();
const mundurHari = (iso: string, hari: number) => new Date(new Date(`${iso}:00Z`).getTime() - hari * 86400000).toISOString().slice(0, 16);
const sebelumnya = computed(() => {
  const k = kunci(form.nama);
  if (!k || !form.waktu) return 0;
  const awal = mundurHari(form.waktu, props.opsi.ambang.jendela);
  return (props.riwayatNama[k] ?? []).filter((t) => t <= form.waktu && t >= awal).length;
});
const saran = computed(() => (tingkat.value ? props.opsi.tangga[Math.min(props.opsi.tangga.length - 1, (URUTAN[tingkat.value] ?? 0) + sebelumnya.value)] : null));
watch(saran, (s) => { if (s) form.tindakan = s; }, { immediate: true });

const beratTindakan = (k: string) => props.opsi.tindakan.find((t) => t.kode === k)?.berat ?? 0;
const labelTindakan = (k: string | null) => props.opsi.tindakan.find((t) => t.kode === k)?.teks ?? k ?? '';
const diBawahSaran = computed(() => Boolean(saran.value) && beratTindakan(form.tindakan) < beratTindakan(saran.value as string));
const terhubung = computed(() => {
  const k = kunci(form.nama);
  return k ? props.namaPekerja.filter((n) => kunci(n) === k).length === 1 : false;
});

function simpan() {
  form.post(props.tautan.simpanPelanggaran, {
    preserveScroll: true,
    onSuccess: () => { form.reset('nama', 'angkut_alat_id', 'kecepatan_kmh', 'lokasi', 'catatan'); form.waktu = sekarang(); },
  });
}

/* ═══════════ register ═══════════ */

const cari = ref('');
const hanyaBerat = ref(false);
const tampil = computed(() => {
  const k = kunci(cari.value);
  return props.pelanggaran.filter((x) => (!hanyaBerat.value || x.tingkat === 'berat')
    && (!k || x.kunci.includes(k) || x.jenisLabel.toLowerCase().includes(k) || (x.jalan ?? '').toLowerCase().includes(k)));
});

const sibuk = ref<number | null>(null);
function ajukan(x: Pelanggaran) {
  sibuk.value = x.id;
  router.post(untuk(props.tautan.ajukanMiners, x.id), {}, { preserveScroll: true, onFinish: () => { sibuk.value = null; } });
}
async function hapus(x: Pelanggaran) {
  if (await tanya(`Hapus pelanggaran ${x.nama} (${x.waktu})? Catatan yang sudah diajukan ke Riwayat Karyawan tidak ikut terhapus.`)) {
    router.delete(untuk(props.tautan.hapusPelanggaran, x.id), { preserveScroll: true });
  }
}

/* ═══════════ grafik ═══════════ */

const maksJenis = computed(() => Math.max(1, ...props.grafik.jenis.map((j) => j.n)));
const maksJam = computed(() => Math.max(1, ...props.grafik.perJam));
const maksTren = computed(() => Math.max(1, ...props.grafik.tren.map((t) => t.ringan + t.sedang + t.berat)));
</script>

<template>
  <Head title="Pelanggaran Lalu Lintas" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <NavAngkutan :tautan="tautan" aktif="pelanggaran" />

    <section v-if="alerts.length" class="grid gap-3 md:grid-cols-2">
      <div v-for="p in alerts" :key="p.kode" class="rounded-2xl border p-4" :class="p.level === 'tinggi' ? 'border-red-100 bg-red-50' : 'border-amber-100 bg-amber-50'">
        <b class="text-[12px]" :class="p.level === 'tinggi' ? 'text-red-700' : 'text-amber-700'">{{ p.judul }}</b>
        <p class="text-[11px] text-stone-600 mt-1">{{ p.ket }}</p>
        <p class="text-[11px] text-stone-700 mt-2 pt-2 border-t border-black/5"><span class="font-bold">Tindakan: </span>{{ p.saran }}</p>
      </div>
    </section>

    <section class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
      <article v-for="c in [
        { l: 'Pelanggaran 30 hari', v: ringkas.jumlah, k: 'semua jenis', w: 'text-cam-ink' },
        { l: 'Berat', v: ringkas.berat, k: '30 hari', w: ringkas.berat ? 'text-red-600' : 'text-emerald-700' },
        { l: 'Kecepatan', v: ringkas.kecepatan, k: '30 hari', w: ringkas.kecepatan ? 'text-amber-700' : 'text-emerald-700' },
        { l: 'Pelanggar berulang', v: ringkas.berulang, k: `${opsi.ambang.berulang}+ kali dalam ${opsi.ambang.jendela} hari`, w: ringkas.berulang ? 'text-red-600' : 'text-emerald-700' },
        { l: 'Ke Riwayat Karyawan', v: ringkas.keMiners, k: 'sudah diajukan', w: 'text-cam-ink' },
        { l: 'Berat belum diajukan', v: ringkas.belumMiners, k: 'pelanggar terhubung ke Miners', w: ringkas.belumMiners ? 'text-amber-700' : 'text-emerald-700' },
      ]" :key="c.l" :class="kartu" class="!p-4">
        <p class="text-[10px] uppercase tracking-wide font-bold text-stone-400">{{ c.l }}</p>
        <p class="mt-2 text-lg font-extrabold" :class="c.w">{{ c.v }}</p>
        <p class="text-[10.5px] text-stone-400">{{ c.k }}</p>
      </article>
    </section>

    <!-- ═══════════ formulir ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Catat pelanggaran</h2>
      <p class="text-[11.5px] text-stone-500">
        Pelanggaran dari survei kecepatan tercatat sendiri saat survei disimpan. Di sini untuk temuan pengawas, rekaman GPS atau kamera, dan laporan rekan kerja.
      </p>
      <form class="mt-3 grid gap-5 lg:grid-cols-[3fr_2fr]" @submit.prevent="simpan">
        <div class="grid gap-3 sm:grid-cols-4 content-start">
          <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Waktu ({{ opsi.zona }})<input v-model="form.waktu" type="datetime-local" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Nama pengemudi atau operator
            <input v-model="form.nama" type="text" required maxlength="150" list="nama-pekerja-pelanggaran" :class="masukan">
          </label>
          <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Jenis pelanggaran
            <select v-model="form.jenis" :class="masukan"><option v-for="j in opsi.jenis" :key="j.kode" :value="j.kode">{{ j.teks }}</option></select>
          </label>
          <label class="text-[11px] font-bold text-stone-500">Ruas
            <select v-model="form.angkut_jalan_id" :class="masukan">
              <option value="">—</option>
              <option v-for="j in jalan" :key="j.id" :value="j.id">{{ j.kode }}</option>
            </select>
          </label>
          <label class="text-[11px] font-bold text-stone-500">Unit
            <select v-model="form.angkut_alat_id" :class="masukan">
              <option value="">—</option>
              <option v-for="a in alat" :key="a.id" :value="a.id">{{ a.kode }}</option>
            </select>
          </label>
          <template v-if="form.jenis === 'kecepatan'">
            <label class="text-[11px] font-bold text-stone-500">Kecepatan terukur (km/jam)<input v-model="form.kecepatan_kmh" type="number" step="0.1" min="1" max="150" required :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500">Batas (km/jam)
              <input v-model="form.batas_kmh" type="number" step="5" min="5" max="80" :class="masukan" :placeholder="jalanPilih?.batas ? String(jalanPilih.batas) : 'wajib'">
            </label>
          </template>
          <label v-else class="text-[11px] font-bold text-stone-500 sm:col-span-2">Tingkat
            <select v-model="form.tingkat" :class="masukan">
              <option v-for="(t, k) in opsi.tingkat" :key="k" :value="k" :disabled="(URUTAN[k] ?? 0) < (URUTAN[jenisPilih.minimum] ?? 0)">{{ t }}</option>
            </select>
          </label>
          <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Sumber
            <select v-model="form.sumber" :class="masukan"><option v-for="(t, k) in opsi.sumber" :key="k" :value="k">{{ t }}</option></select>
          </label>
          <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Lokasi<input v-model="form.lokasi" type="text" maxlength="150" :class="masukan" placeholder="mis. simpang KM 3"></label>
          <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Pencatat<input v-model="form.pencatat" type="text" required maxlength="120" :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500 sm:col-span-4">Catatan{{ diBawahSaran ? ' (wajib: alasan tindakan lebih ringan dari saran)' : '' }}
            <input v-model="form.catatan" type="text" maxlength="2000" :required="diBawahSaran" :class="masukan">
          </label>
          <datalist id="nama-pekerja-pelanggaran"><option v-for="n in namaPekerja" :key="n" :value="n" /></datalist>
        </div>

        <aside class="space-y-3">
          <div class="rounded-xl border border-stone-100 bg-stone-50 p-4 text-[11.5px]">
            <h3 class="text-[12px] font-bold text-cam-ink">Penilaian</h3>
            <p class="mt-2">
              Tingkat:
              <span v-if="tingkat" class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaTingkat[tingkat]">{{ opsi.tingkat[tingkat] }}</span>
              <span v-else-if="form.jenis === 'kecepatan' && Number(form.kecepatan_kmh) > 0 && batas" class="text-emerald-700 font-bold">dalam toleransi alat, bukan pelanggaran</span>
              <span v-else class="text-stone-400">isi kecepatan dan batas</span>
            </p>
            <p v-if="form.jenis === 'kecepatan'" class="mt-1 text-[10.5px] text-stone-400">
              Lebih dari batas: sampai {{ opsi.ambang.toleransi }} km/jam toleransi, sampai {{ opsi.ambang.lebihRingan }} ringan, sampai {{ opsi.ambang.lebihSedang }} sedang, di atasnya berat.
            </p>
            <p class="mt-2">
              Pelanggaran sebelumnya dalam {{ opsi.ambang.jendela }} hari: <b>{{ sebelumnya }}</b>
              <span v-if="form.nama.trim()" class="ml-1 text-[10.5px]" :class="terhubung ? 'text-emerald-700' : 'text-amber-700'">{{ terhubung ? '· terhubung ke Miners' : '· belum cocok dengan satu pekerja Miners' }}</span>
            </p>
            <p class="mt-2">Saran tindakan: <b class="text-cam-ink">{{ saran ? labelTindakan(saran) : '—' }}</b></p>
          </div>
          <label class="block text-[11px] font-bold text-stone-500">Tindakan yang diambil
            <select v-model="form.tindakan" :class="masukan"><option v-for="t in opsi.tindakan" :key="t.kode" :value="t.kode">{{ t.teks }}</option></select>
          </label>
          <p v-if="diBawahSaran" class="text-[11px] text-amber-700">Lebih ringan dari saran ({{ labelTindakan(saran) }}). Tuliskan alasannya di catatan.</p>
          <button class="eq-btn-utama w-full" :disabled="form.processing || !tingkat">Simpan pelanggaran</button>
          <p v-for="(e, k) in form.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</p>
        </aside>
      </form>
    </section>

    <!-- ═══════════ register ═══════════ -->
    <section :class="kartu">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 class="text-[14px] font-bold text-cam-ink">Register {{ opsi.ambang.jendela }} hari</h2>
          <p class="text-[11px] text-stone-500">Pelanggar yang terhubung ke data pekerja Miners dapat diajukan ke Riwayat Karyawan untuk diverifikasi OHSE.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
          <input v-model="cari" type="search" class="rounded-lg border-stone-200 text-[12px]" placeholder="cari nama, jenis, ruas" aria-label="Cari pelanggaran">
          <label class="flex items-center gap-2 text-[12px] text-stone-600"><input v-model="hanyaBerat" type="checkbox" class="rounded border-stone-300"> Hanya berat</label>
        </div>
      </div>
      <p v-if="galatMiners" class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-[11.5px] text-red-700">{{ galatMiners }}</p>
      <div class="mt-3 overflow-x-auto">
        <table class="w-full text-[12px]">
          <thead>
            <tr class="text-left text-[10px] uppercase tracking-wide text-stone-400 border-b border-stone-100">
              <th class="py-2 pr-3">Waktu</th><th class="py-2 pr-3">Pelanggar</th><th class="py-2 pr-3">Pelanggaran</th><th class="py-2 pr-3">Tingkat</th>
              <th class="py-2 pr-3">Tindakan</th><th class="py-2 pr-3">Sumber</th><th class="py-2 pr-3">Riwayat Karyawan</th><th class="py-2"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="x in tampil" :key="x.id" class="border-b border-stone-50 align-top">
              <td class="py-2 pr-3 whitespace-nowrap text-stone-600">{{ x.waktu }}</td>
              <td class="py-2 pr-3">
                <b class="text-cam-ink">{{ x.nama }}</b>
                <p class="text-[10.5px]" :class="x.sebelumnya + 1 >= opsi.ambang.berulang ? 'text-red-600 font-bold' : 'text-stone-400'">pelanggaran ke-{{ x.sebelumnya + 1 }} dalam {{ opsi.ambang.jendela }} hari</p>
              </td>
              <td class="py-2 pr-3">
                <span class="text-stone-700">{{ x.jenisLabel }}</span>
                <p v-if="x.kecepatan !== null" class="text-[10.5px] text-stone-500">{{ angka(x.kecepatan) }} km/jam, batas {{ x.batas }}</p>
                <p class="text-[10.5px] text-stone-400">{{ [x.jalan, x.unit, x.lokasi].filter(Boolean).join(' · ') }}</p>
              </td>
              <td class="py-2 pr-3"><span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaTingkat[x.tingkat]">{{ opsi.tingkat[x.tingkat] ?? x.tingkat }}</span></td>
              <td class="py-2 pr-3">
                <span class="text-stone-700">{{ x.tindakan }}</span>
                <p v-if="x.diBawahSaran" class="text-[10.5px] text-amber-700">saran {{ x.saran }}</p>
                <p v-if="x.catatan" class="text-[10.5px] text-stone-500 max-w-[240px]">{{ x.catatan }}</p>
              </td>
              <td class="py-2 pr-3 text-stone-600">{{ x.sumber }}<p class="text-[10.5px] text-stone-400">{{ x.pencatat }}</p></td>
              <td class="py-2 pr-3">
                <span v-if="x.miners" class="text-[11px] font-bold" :class="x.miners.startsWith('Terverifikasi') ? 'text-emerald-700' : x.miners.startsWith('Ditolak') ? 'text-red-600' : 'text-amber-700'">{{ x.miners }}</span>
                <button v-else-if="x.bolehAjukan" type="button" class="eq-btn-lain !py-1 !text-[11px]" :disabled="sibuk === x.id" @click="ajukan(x)">Ajukan</button>
                <span v-else-if="!x.terhubung" class="text-[10.5px] text-stone-400">nama belum cocok dengan Miners</span>
                <span v-else class="text-[10.5px] text-stone-400">diajukan oleh OHSE</span>
              </td>
              <td class="py-2 text-right"><button v-if="admin" type="button" class="text-[11px] font-bold text-red-600" @click="hapus(x)">Hapus</button></td>
            </tr>
            <tr v-if="!tampil.length"><td colspan="8" class="py-6 text-center text-stone-400">{{ pelanggaran.length ? 'Tidak ada yang cocok dengan saringan.' : `Belum ada pelanggaran dalam ${opsi.ambang.jendela} hari.` }}</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- ═══════════ grafik ═══════════ -->
    <section class="grid gap-5 lg:grid-cols-2">
      <article :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Jenis pelanggaran ({{ opsi.ambang.jendela }} hari)</h2>
        <ul class="mt-3 space-y-2">
          <li v-for="j in grafik.jenis" :key="j.teks" class="text-[11.5px]">
            <div class="flex justify-between gap-2"><span class="text-stone-600">{{ j.teks }}</span><b class="text-cam-ink">{{ j.n }}</b></div>
            <div class="mt-1 h-2 rounded-full bg-stone-100"><div class="h-2 rounded-full bg-cam-orange" :style="{ width: `${(j.n / maksJenis) * 100}%` }" /></div>
          </li>
          <li v-if="!grafik.jenis.length" class="text-[12px] text-stone-400">Belum ada data.</li>
        </ul>
      </article>

      <article :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Pelanggar berulang</h2>
        <p class="text-[11px] text-stone-500">{{ opsi.ambang.berulang }} pelanggaran atau lebih dalam {{ opsi.ambang.jendela }} hari: pembinaan khusus dan tinjau SIMPER-nya.</p>
        <ul class="mt-3 divide-y divide-stone-100">
          <li v-for="b in grafik.berulang" :key="b.nama" class="flex items-baseline justify-between gap-3 py-2 text-[12px]">
            <span><b class="text-cam-ink">{{ b.nama }}</b><span class="text-[10.5px] text-stone-400"> · terakhir {{ b.terakhir }}</span></span>
            <span><b :class="b.berat ? 'text-red-600' : 'text-amber-700'">{{ b.n }} kali</b><span v-if="b.berat" class="text-[10.5px] text-red-600"> · {{ b.berat }} berat</span></span>
          </li>
          <li v-if="!grafik.berulang.length" class="py-2 text-[12px] text-stone-400">Tidak ada pelanggar berulang.</li>
        </ul>
      </article>

      <article :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Per jam ({{ opsi.ambang.jendela }} hari)</h2>
        <p class="text-[11px] text-stone-500">Jam setempat. Puncak di jam tertentu menunjukkan kapan pengawasan lalu lintas perlu dirapatkan.</p>
        <div class="mt-3 flex h-32 items-end gap-[3px]" role="img" :aria-label="`Pelanggaran per jam, puncak ${maksJam}`">
          <div v-for="(n, j) in grafik.perJam" :key="j" class="flex-1 flex flex-col justify-end" :title="`${String(j).padStart(2, '0')}.00: ${n} pelanggaran`">
            <div class="rounded-t bg-red-500" :style="{ height: `${(n / maksJam) * 100}%`, minHeight: n ? '3px' : '0' }" />
          </div>
        </div>
        <div class="mt-1 flex justify-between text-[10px] text-stone-400"><span>00</span><span>06</span><span>12</span><span>18</span><span>23</span></div>
      </article>

      <article :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Tren 12 minggu</h2>
        <p class="text-[11px] text-stone-500">Per minggu dari Senin: kuning ringan, jingga sedang, merah berat.</p>
        <div class="mt-3 flex h-32 items-end gap-1.5">
          <div v-for="t in grafik.tren" :key="t.label" class="flex-1 flex flex-col justify-end h-full"
               :title="`Minggu ${t.label}: ${t.ringan} ringan, ${t.sedang} sedang, ${t.berat} berat`">
            <div class="bg-red-500" :style="{ height: `${(t.berat / maksTren) * 100}%` }" />
            <div class="bg-orange-400" :style="{ height: `${(t.sedang / maksTren) * 100}%` }" />
            <div class="rounded-t bg-amber-300" :style="{ height: `${(t.ringan / maksTren) * 100}%` }" />
          </div>
        </div>
        <div class="mt-1 flex justify-between text-[10px] text-stone-400"><span>{{ grafik.tren[0]?.label }}</span><span>{{ grafik.tren[grafik.tren.length - 1]?.label }}</span></div>
      </article>
    </section>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
