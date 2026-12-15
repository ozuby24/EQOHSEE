<script setup lang="ts">
/**
 * Pemusnahan APD dengan berita acara (Update 81), Permenakertrans
 * PER.08/MEN/VII/2010 Pasal 8: APD yang rusak, retak, atau tidak
 * berfungsi dimusnahkan, dan pemusnahan APD yang mengandung bahan
 * berbahaya dilengkapi berita acara.
 *
 * Isinya APD kembalian pekerja dan, bila perlu, barang APD rusak dari
 * stok gudang (dicatat sebagai mutasi rusak). APD terkontaminasi B3
 * hanya diserahkan ke pengangkut atau pengolah limbah B3 berizin, dengan
 * dua saksi; nomor manifesnya dapat dilengkapi kemudian.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import ApdNav from '../../Components/ApdNav.vue';

type Antre = {
  id: number; pekerja: string | null; induk: string | null; jenisLabel: string; barang: string | null; kode: string | null; satuan: string | null;
  jumlah: number; kembali: string | null; kembaliIsi: string | null; tunggu: number | null; kondisi: string | null; kondisiLabel: string | null; b3: boolean;
};
type Ba = {
  id: number; nomor: string; tanggal: string | null; lokasi: string | null; metode: string; metodeLabel: string; b3: boolean; penerima: string | null;
  manifes: string | null; pelaksana: string; saksi: string[]; jumlah: number; catatan: string | null;
};

const props = defineProps<{
  antre: Antre[];
  stok: Array<{ id: number; kode: string; nama: string; satuan: string; stok: number }>;
  ba: Ba[];
  halaman: { kini: number; akhir: number; total: number };
  awal: { tanggal: string; pelaksana: string };
  opsi: { metode: Array<{ nilai: string; label: string }>; hariTunggu: number };
  bolehKelola: boolean;
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));
const angka = (v: number) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(v);

const form = useForm({
  tanggal: props.awal.tanggal,
  lokasi: '',
  metode: 'dirusak',
  b3: false,
  penerima: '',
  manifes: '',
  pelaksana: props.awal.pelaksana,
  saksi_1: '',
  saksi_2: '',
  distribusi: [] as number[],
  stok: [] as Array<{ barang_id: number | string; jumlah: number | string }>,
  catatan: '',
});

const dipilih = computed(() => props.antre.filter((a) => form.distribusi.includes(a.id)));
const adaB3 = computed(() => form.b3 || dipilih.value.some((a) => a.b3));
const minTanggal = computed(() => dipilih.value.reduce<string | undefined>((m, a) => (a.kembaliIsi && (!m || a.kembaliIsi > m) ? a.kembaliIsi : m), undefined));
const jumlahSatuan = computed(() => dipilih.value.reduce((n, a) => n + a.jumlah, 0) + form.stok.reduce((n, s) => n + (Number(s.jumlah) || 0), 0));

watch(adaB3, (b3) => { if (b3) form.metode = 'limbah_b3'; });

function pilihMenunggu() {
  form.distribusi = props.antre.filter((a) => a.kondisi !== 'baik').map((a) => a.id);
}
function tambahStok() {
  form.stok.push({ barang_id: '', jumlah: 1 });
}
function hapusStok(i: number) {
  form.stok.splice(i, 1);
}

function simpan() {
  form.post(props.tautan.simpan, { preserveScroll: true, onSuccess: () => form.reset() });
}

const galat = (kunci: string) => (form.errors as Record<string, string>)[kunci];
const galatStok = computed(() => Object.entries(form.errors as Record<string, string>).filter(([k]) => k === 'stok' || k.startsWith('stok.')).map(([, v]) => v));

/* ═══════════ manifes susulan ═══════════ */
const manifesId = ref<number | null>(null);
const formManifes = useForm({ manifes: '' });
function simpanManifes(b: Ba) {
  formManifes.post(untuk(props.tautan.manifes, b.id), { preserveScroll: true, onSuccess: () => { manifesId.value = null; formManifes.reset(); } });
}

function ke(halaman: number) {
  router.get(props.tautan.pemusnahan, { page: halaman > 1 ? halaman : undefined }, { preserveScroll: true, preserveState: true });
}
</script>

<template>
  <Head title="Pemusnahan APD" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <ApdNav :tautan="tautan" aktif="pemusnahan" />

    <!-- ═══════════ antrean ═══════════ -->
    <section :class="kartu">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-[14px] font-bold text-cam-ink">APD kembalian yang belum dimusnahkan</h2>
        <button v-if="bolehKelola && antre.length" type="button" class="text-[11.5px] font-bold text-cam-orange-dark hover:underline" @click="pilihMenunggu">Pilih semua yang menunggu</button>
      </div>
      <p class="text-[11.5px] text-stone-500">Yang menunggu lebih dari {{ opsi.hariTunggu }} hari diingatkan di dasbor. APD yang kembali masih layak tidak wajib dimusnahkan.</p>
      <p v-if="!antre.length" class="mt-2 text-[12px] text-stone-400">Tidak ada APD kembalian yang menunggu.</p>
      <div v-else class="mt-2 overflow-x-auto">
        <table class="w-full min-w-[760px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th v-if="bolehKelola" class="py-2 pr-2"></th><th class="py-2 pr-3">APD</th><th class="py-2 pr-3">Dari pekerja</th>
              <th class="py-2 pr-3">Kembali</th><th class="py-2">Kondisi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="a in antre" :key="a.id" class="border-t border-stone-100 align-top">
              <td v-if="bolehKelola" class="py-2 pr-2"><input v-model="form.distribusi" type="checkbox" :value="a.id" :aria-label="`Pilih ${a.jenisLabel} dari ${a.pekerja}`" class="rounded border-stone-300" /></td>
              <td class="py-2 pr-3"><span class="font-bold text-cam-ink">{{ a.jenisLabel }}</span><span class="block text-[11px] text-stone-500">{{ a.kode }} {{ a.barang }} × {{ a.jumlah }} {{ a.satuan }}</span></td>
              <td class="py-2 pr-3">{{ a.pekerja }}<span v-if="a.induk" class="block text-[11px] text-stone-500">{{ a.induk }}</span></td>
              <td class="py-2 pr-3">{{ a.kembali }}<span v-if="a.tunggu !== null" class="block text-[11px]" :class="a.tunggu > opsi.hariTunggu && a.kondisi !== 'baik' ? 'font-bold text-amber-700' : 'text-stone-500'">{{ a.tunggu }} hari menunggu</span></td>
              <td class="py-2" :class="a.b3 ? 'font-bold text-red-700' : a.kondisi === 'baik' ? 'text-emerald-700' : 'text-stone-600'">{{ a.kondisiLabel ?? '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-if="galat('distribusi')" class="mt-2 text-[11px] text-red-700">{{ galat('distribusi') }}</p>
    </section>

    <!-- ═══════════ berita acara baru ═══════════ -->
    <section v-if="bolehKelola" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Berita acara pemusnahan</h2>
      <p class="text-[11.5px] text-stone-500">{{ dipilih.length }} APD kembalian dipilih · {{ jumlahSatuan }} satuan seluruhnya.</p>
      <p v-if="adaB3" class="mt-2 rounded-xl bg-red-50 p-3 text-[11.5px] text-red-700">Mengandung APD terkontaminasi bahan berbahaya: diserahkan ke pengangkut atau pengolah limbah B3 berizin, dengan dua saksi (Pasal 8 ayat (2) dan (3)).</p>

      <form class="mt-3 space-y-3" @submit.prevent="simpan">
        <div>
          <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-[11px] font-bold text-stone-600">Barang APD rusak dari stok gudang (pilihan)</p>
            <button type="button" class="text-[11.5px] font-bold text-cam-orange-dark hover:underline" @click="tambahStok">Tambah barang</button>
          </div>
          <div v-for="(s, i) in form.stok" :key="i" class="mt-2 grid items-start gap-2 sm:grid-cols-[1fr_120px_auto]">
            <select v-model="s.barang_id" required aria-label="Barang dari stok" class="w-full rounded-lg border-stone-200 text-[12px]">
              <option value="">Pilih barang</option>
              <option v-for="b in stok" :key="b.id" :value="b.id">{{ b.kode }} {{ b.nama }} (stok {{ angka(b.stok) }} {{ b.satuan }})</option>
            </select>
            <input v-model="s.jumlah" type="number" min="0.01" step="any" required aria-label="Jumlah dari stok" class="w-full rounded-lg border-stone-200 text-[12px]" />
            <button type="button" class="pt-2 text-[11.5px] font-bold text-stone-500 hover:underline" @click="hapusStok(i)">Hapus</button>
          </div>
          <p v-for="(g, i) in galatStok" :key="i" class="mt-1 text-[11px] text-red-700">{{ g }}</p>
        </div>

        <div class="grid gap-3 md:grid-cols-3">
          <label class="text-[11px] font-bold text-stone-600">Tanggal pemusnahan
            <input v-model="form.tanggal" type="date" required :min="minTanggal" :max="awal.tanggal" :class="masukan" />
            <span v-if="galat('tanggal')" class="mt-1 block font-normal text-red-700">{{ galat('tanggal') }}</span>
          </label>
          <label class="text-[11px] font-bold text-stone-600">Lokasi
            <input v-model="form.lokasi" type="text" required maxlength="150" placeholder="mis. TPS limbah B3 site" :class="masukan" />
            <span v-if="galat('lokasi')" class="mt-1 block font-normal text-red-700">{{ galat('lokasi') }}</span>
          </label>
          <label class="text-[11px] font-bold text-stone-600">Cara pemusnahan
            <select v-model="form.metode" :class="masukan">
              <option v-for="m in opsi.metode" :key="m.nilai" :value="m.nilai" :disabled="adaB3 && m.nilai !== 'limbah_b3'">{{ m.label }}</option>
            </select>
            <span v-if="galat('metode')" class="mt-1 block font-normal text-red-700">{{ galat('metode') }}</span>
          </label>
          <label class="flex items-center gap-2 text-[11.5px] font-bold text-stone-600 md:col-span-3">
            <input v-model="form.b3" type="checkbox" class="rounded border-stone-300" />
            APD yang dimusnahkan mengandung bahan berbahaya (B3)
          </label>
          <label v-if="adaB3 || form.metode === 'limbah_b3'" class="text-[11px] font-bold text-stone-600">Penerima limbah B3
            <input v-model="form.penerima" type="text" maxlength="150" placeholder="Badan usaha pengangkut atau pengolah berizin" :class="masukan" />
            <span v-if="galat('penerima')" class="mt-1 block font-normal text-red-700">{{ galat('penerima') }}</span>
          </label>
          <label v-if="adaB3 || form.metode === 'limbah_b3'" class="text-[11px] font-bold text-stone-600">Nomor manifes
            <input v-model="form.manifes" type="text" maxlength="60" placeholder="Boleh dilengkapi kemudian" :class="masukan" />
          </label>
          <label class="text-[11px] font-bold text-stone-600">Pelaksana
            <input v-model="form.pelaksana" type="text" required maxlength="120" :class="masukan" />
            <span v-if="galat('pelaksana')" class="mt-1 block font-normal text-red-700">{{ galat('pelaksana') }}</span>
          </label>
          <label class="text-[11px] font-bold text-stone-600">Saksi pertama
            <input v-model="form.saksi_1" type="text" required maxlength="120" :class="masukan" />
            <span v-if="galat('saksi_1')" class="mt-1 block font-normal text-red-700">{{ galat('saksi_1') }}</span>
          </label>
          <label class="text-[11px] font-bold text-stone-600">Saksi kedua<span v-if="adaB3" class="text-red-700"> (wajib untuk B3)</span>
            <input v-model="form.saksi_2" type="text" maxlength="120" :required="adaB3" :class="masukan" />
            <span v-if="galat('saksi_2')" class="mt-1 block font-normal text-red-700">{{ galat('saksi_2') }}</span>
          </label>
          <label class="text-[11px] font-bold text-stone-600 md:col-span-3">Catatan
            <textarea v-model="form.catatan" rows="2" maxlength="1000" :class="masukan"></textarea>
          </label>
        </div>
        <button type="submit" class="rounded-lg bg-cam-ink px-4 py-2 text-[12px] font-bold text-white disabled:opacity-50" :disabled="form.processing || jumlahSatuan <= 0">Simpan berita acara</button>
      </form>
    </section>

    <!-- ═══════════ daftar berita acara ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Berita acara tersimpan</h2>
      <p v-if="!ba.length" class="mt-2 text-[12px] text-stone-400">Belum ada pemusnahan APD.</p>
      <ul v-else class="mt-2 divide-y divide-stone-100">
        <li v-for="b in ba" :key="b.id" class="py-2.5">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
              <p class="text-[12.5px] font-bold text-cam-ink">{{ b.nomor }} <span v-if="b.b3" class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-bold text-red-700">B3</span></p>
              <p class="text-[11px] text-stone-500">{{ b.tanggal }} · {{ b.lokasi }} · {{ b.jumlah }} satuan · {{ b.metodeLabel }}</p>
              <p class="text-[11px] text-stone-500">Pelaksana {{ b.pelaksana }}{{ b.saksi.length ? ` · saksi ${b.saksi.join(', ')}` : '' }}{{ b.penerima ? ` · penerima ${b.penerima}` : '' }}</p>
              <p v-if="b.b3" class="text-[11px]" :class="b.manifes ? 'text-stone-500' : 'font-bold text-amber-700'">{{ b.manifes ? `Manifes ${b.manifes}` : 'Nomor manifes belum dilengkapi' }}</p>
            </div>
            <div class="flex flex-wrap gap-3 text-[11.5px] font-bold">
              <button v-if="bolehKelola && b.b3 && !b.manifes && manifesId !== b.id" type="button" class="text-cam-orange-dark hover:underline" @click="manifesId = b.id">Isi manifes</button>
              <a :href="untuk(tautan.cetak, b.id)" target="_blank" rel="noopener" class="text-stone-600 hover:underline">Cetak berita acara</a>
            </div>
          </div>
          <form v-if="manifesId === b.id" class="mt-2 flex flex-wrap items-start gap-2" @submit.prevent="simpanManifes(b)">
            <input v-model="formManifes.manifes" type="text" required maxlength="60" aria-label="Nomor manifes" placeholder="Nomor manifes limbah B3" class="min-w-[220px] rounded-lg border-stone-200 text-[12px]" />
            <button type="submit" class="rounded-lg bg-cam-ink px-3 py-2 text-[11.5px] font-bold text-white disabled:opacity-50" :disabled="formManifes.processing">Simpan</button>
            <button type="button" class="pt-2 text-[11.5px] font-bold text-stone-500 hover:underline" @click="manifesId = null">Batal</button>
            <span v-if="formManifes.errors.manifes" class="w-full text-[11px] text-red-700">{{ formManifes.errors.manifes }}</span>
          </form>
        </li>
      </ul>
      <div v-if="halaman.akhir > 1" class="mt-3 flex items-center justify-between text-[11.5px]">
        <button type="button" class="rounded-lg border border-stone-200 px-3 py-1.5 font-bold text-stone-600 disabled:opacity-40" :disabled="halaman.kini <= 1" @click="ke(halaman.kini - 1)">Sebelumnya</button>
        <span class="text-stone-500">Halaman {{ halaman.kini }} dari {{ halaman.akhir }}</span>
        <button type="button" class="rounded-lg border border-stone-200 px-3 py-1.5 font-bold text-stone-600 disabled:opacity-40" :disabled="halaman.kini >= halaman.akhir" @click="ke(halaman.kini + 1)">Berikutnya</button>
      </div>
    </section>
  </div>
</template>
