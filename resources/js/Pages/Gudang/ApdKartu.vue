<script setup lang="ts">
/**
 * Kartu APD seorang pekerja (Update 81): kebutuhan menurut matriks
 * jabatannya, APD yang sedang dipegang beserta masa pakainya, penyerahan
 * dari stok gudang, penggantian, pengembalian, dan riwayatnya.
 *
 * Setiap penyerahan mencatat mutasi keluar Gudang, jadi stoknya turun
 * dan kartu ini sejalan dengan buku gudang. APD lama yang diganti
 * tercatat kembali dan masuk antrean pemusnahan.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import ApdNav from '../../Components/ApdNav.vue';

type Baris = {
  jenis: string; nama: string; sifat: string; sifatLabel: string; keterangan: string | null; perlu: number; ada: number;
  kurangUnit: number; tempo: number; segera: number; jatuhTempo: string | null; sisa: number | null; status: string;
};
type Distribusi = {
  id: number; tanggal: string | null; tanggalIsi: string | null; jenis: string; jenisLabel: string; barang: string | null; kode: string | null;
  satuan: string | null; jumlah: number; ukuran: string | null; alasan: string; alasanLabel: string; jatuhTempo: string | null; sisa: number | null;
  status: string; statusLabel: string; kembali: string | null; kondisi: string | null; kondisiLabel: string | null;
  nomorMutasi: string | null; pemusnahan: string | null; catatan: string | null; bolehBatal?: boolean;
};
type Barang = { id: number; kode: string; nama: string; jenis: string; jenisLabel: string; satuan: string; ukuran: string | null; masaPakai: number | null; stok: number };
type Pilihan = { nilai: string; label: string };

const props = defineProps<{
  pekerja: { id: number; nama: string; induk: string | null; jabatan: string | null; departemen: string | null; mitra: string | null; aktif: boolean; statusLabel: string };
  keadaan: { keadaan: string; label: string; baris: Baris[]; kurang: number; tempo: number; segera: number; bermatriks: boolean };
  dipakai: Distribusi[];
  riwayat: Distribusi[];
  barang: Barang[];
  opsi: { alasan: Pilihan[]; alasanGanti: string[]; kondisi: Pilihan[]; hariIni: string; hariSegera: number };
  bolehSerah: boolean;
  bolehKembali: boolean;
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));
const angka = (v: number) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(v);

const warnaKeadaan: Record<string, string> = {
  kurang: 'bg-red-100 text-red-700', tempo: 'bg-orange-100 text-orange-700', segera: 'bg-amber-100 text-amber-800',
  lengkap: 'bg-emerald-100 text-emerald-700', tanpa_matriks: 'bg-stone-100 text-stone-600', tanpa_jabatan: 'bg-stone-100 text-stone-600',
};
const warnaBaris: Record<string, string> = {
  kurang: 'text-red-700', tempo: 'text-orange-700', segera: 'text-amber-700', lengkap: 'text-emerald-700', opsional: 'text-stone-400',
};
const labelBaris: Record<string, string> = {
  kurang: 'Kurang', tempo: 'Lewat masa pakai', segera: 'Segera habis', lengkap: 'Lengkap', opsional: 'Bila perlu',
};
const sisaTeks = (s: number | null) => s === null ? 'tanpa batas' : s < 0 ? `lewat ${Math.abs(s)} hari` : s === 0 ? 'habis hari ini' : `${s} hari lagi`;
const warnaSisa = (s: number | null) => s === null ? 'text-stone-400' : s < 0 ? 'font-bold text-orange-700' : s <= props.opsi.hariSegera ? 'font-bold text-amber-700' : 'text-stone-600';

/* ═══════════ penyerahan ═══════════ */

const formSerah = ref<HTMLElement | null>(null);
const form = useForm({
  barang_id: '' as string | number,
  tanggal: props.opsi.hariIni,
  jumlah: 1 as number | string,
  ukuran: '',
  alasan: 'baru',
  menggantikan_id: '' as string | number,
  kondisi: '',
  catatan: '',
  awal: false,
});

const ganti = computed(() => props.opsi.alasanGanti.includes(form.alasan));
const lama = computed(() => props.dipakai.find((d) => String(d.id) === String(form.menggantikan_id)) ?? null);
const barangDipilih = computed(() => props.barang.find((b) => String(b.id) === String(form.barang_id)) ?? null);
const barangTampak = computed(() => lama.value ? props.barang.filter((b) => b.jenis === lama.value!.jenis) : props.barang);
const calonLama = computed(() => props.dipakai.filter((d) => !barangDipilih.value || d.jenis === barangDipilih.value.jenis));

watch(() => form.barang_id, () => {
  const b = barangDipilih.value;
  if (b && !form.ukuran && b.ukuran) form.ukuran = b.ukuran;
});
watch(() => form.alasan, (a) => {
  if (!props.opsi.alasanGanti.includes(a)) { form.menggantikan_id = ''; form.kondisi = ''; }
  else form.awal = false;
  if (a === 'ganti_hilang') form.kondisi = '';
});

/** Perkiraan masa pakai di layar; yang tersimpan dihitung server. */
const sampai = computed(() => {
  const b = barangDipilih.value;
  if (!b?.masaPakai || !form.tanggal) return null;
  const [y, m, d] = form.tanggal.split('-').map(Number);
  const akhir = new Date(Date.UTC(y, m - 1 + b.masaPakai, 1));
  const hariAkhirBulan = new Date(Date.UTC(akhir.getUTCFullYear(), akhir.getUTCMonth() + 1, 0)).getUTCDate();
  akhir.setUTCDate(Math.min(d, hariAkhirBulan));
  return akhir.toISOString().slice(0, 10).split('-').reverse().join('-');
});

function mulaiGanti(d: Distribusi) {
  form.clearErrors();
  form.alasan = d.sisa !== null && d.sisa <= props.opsi.hariSegera ? 'ganti_masa' : 'ganti_rusak';
  form.menggantikan_id = d.id;
  form.awal = false;
  form.kondisi = d.sisa !== null && d.sisa <= props.opsi.hariSegera ? 'aus' : 'rusak';
  const sejenis = props.barang.filter((b) => b.jenis === d.jenis);
  form.barang_id = (sejenis.find((b) => b.stok > 0) ?? sejenis[0])?.id ?? '';
  form.ukuran = d.ukuran ?? '';
  nextTick(() => formSerah.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
}

function serahkan() {
  form.post(props.tautan.simpan, {
    preserveScroll: true,
    onSuccess: () => form.reset('barang_id', 'jumlah', 'ukuran', 'menggantikan_id', 'kondisi', 'catatan', 'alasan', 'awal'),
  });
}

/* ═══════════ pengembalian dan pembatalan ═══════════ */

const kembaliId = ref<number | null>(null);
const formKembali = useForm({ status: 'kembali', tanggal: props.opsi.hariIni, kondisi: '' });
function bukaKembali(d: Distribusi) {
  kembaliId.value = d.id;
  formKembali.reset();
  formKembali.clearErrors();
}
function simpanKembali() {
  if (kembaliId.value === null) return;
  formKembali.post(untuk(props.tautan.kembali, kembaliId.value), { preserveScroll: true, onSuccess: () => { kembaliId.value = null; } });
}

const batalId = ref<number | null>(null);
function batalkan(d: Distribusi) {
  router.post(untuk(props.tautan.batal, d.id), {}, { preserveScroll: true, onFinish: () => { batalId.value = null; } });
}
</script>

<template>
  <Head :title="`APD · ${pekerja.nama}`" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <ApdNav :tautan="tautan" aktif="pekerja" />

    <section :class="kartu">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Pekerja</p>
          <p class="text-[15px] font-bold text-cam-ink">{{ pekerja.nama }}</p>
          <p class="text-[11.5px] text-stone-500">{{ [pekerja.induk, pekerja.jabatan, pekerja.departemen, pekerja.mitra].filter(Boolean).join(' · ') }}</p>
          <p v-if="!pekerja.aktif" class="mt-1 text-[11.5px] font-bold text-red-700">Status {{ pekerja.statusLabel.toLowerCase() }}: APD yang masih dipegang perlu ditarik kembali.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <span class="rounded-full px-3 py-1 text-[11px] font-bold" :class="warnaKeadaan[keadaan.keadaan]">{{ keadaan.label }}</span>
          <a :href="tautan.cetak" target="_blank" rel="noopener" class="rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50">Cetak kartu APD</a>
        </div>
      </div>

      <p v-if="!keadaan.bermatriks" class="mt-3 rounded-xl bg-amber-50 p-3 text-[11.5px] text-amber-800">
        {{ pekerja.jabatan ? `Jabatan ${pekerja.jabatan} belum punya matriks APD,` : 'Pekerja ini belum diberi jabatan di Miners,' }}
        jadi kelengkapannya belum dapat dinilai. Masa pakai APD yang dipegang tetap dipantau.
        <Link v-if="pekerja.jabatan" :href="tautan.matriks" class="font-bold underline">Isi matriks</Link>
      </p>

      <div v-if="keadaan.baris.length" class="mt-3 overflow-x-auto">
        <table class="w-full min-w-[720px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Jenis APD</th><th class="py-2 pr-3">Sifat</th><th class="py-2 pr-3 text-right">Perlu</th><th class="py-2 pr-3 text-right">Dipegang</th>
              <th class="py-2 pr-3">Keadaan</th><th class="py-2">Masa pakai terdekat</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="b in keadaan.baris" :key="b.jenis" class="border-t border-stone-100 align-top">
              <td class="py-2 pr-3 font-bold text-cam-ink">{{ b.nama }}<span v-if="b.keterangan" class="block text-[10.5px] font-normal text-stone-500">{{ b.keterangan }}</span></td>
              <td class="py-2 pr-3 text-stone-600">{{ b.sifatLabel }}</td>
              <td class="py-2 pr-3 text-right">{{ b.sifat === 'wajib' ? b.perlu : '—' }}</td>
              <td class="py-2 pr-3 text-right">{{ b.ada }}</td>
              <td class="py-2 pr-3 font-bold" :class="warnaBaris[b.status]">{{ labelBaris[b.status] ?? b.status }}</td>
              <td class="py-2" :class="warnaSisa(b.sisa)">{{ b.jatuhTempo ? `${b.jatuhTempo} · ${sisaTeks(b.sisa)}` : '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- ═══════════ yang sedang dipegang ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">APD yang sedang dipegang</h2>
      <p v-if="!dipakai.length" class="mt-2 text-[12px] text-stone-400">Belum ada APD yang tercatat diserahkan kepada pekerja ini.</p>
      <ul v-else class="mt-2 divide-y divide-stone-100">
        <li v-for="d in dipakai" :key="d.id" class="py-2.5">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
              <p class="text-[12.5px] font-bold text-cam-ink">{{ d.jenisLabel }} · {{ d.barang }} <span class="font-normal text-stone-500">× {{ d.jumlah }} {{ d.satuan }}{{ d.ukuran ? `, ukuran ${d.ukuran}` : '' }}</span></p>
              <p class="text-[11px] text-stone-500">Diserahkan {{ d.tanggal }} ({{ d.alasanLabel.toLowerCase() }}) · {{ d.nomorMutasi ?? 'pencatatan awal' }}</p>
              <p class="text-[11px]" :class="warnaSisa(d.sisa)">Masa pakai {{ d.jatuhTempo ? `sampai ${d.jatuhTempo}, ${sisaTeks(d.sisa)}` : 'tidak ditetapkan pada barangnya' }}</p>
            </div>
            <div class="flex flex-wrap gap-3 text-[11.5px] font-bold">
              <button v-if="bolehSerah" type="button" class="text-cam-orange-dark hover:underline" @click="mulaiGanti(d)">Ganti</button>
              <button v-if="bolehKembali" type="button" class="text-stone-600 hover:underline" @click="bukaKembali(d)">Tarik kembali</button>
              <template v-if="d.bolehBatal">
                <button v-if="batalId !== d.id" type="button" class="text-red-700 hover:underline" @click="batalId = d.id">Batalkan serah</button>
                <span v-else class="flex items-center gap-2">
                  <span class="font-normal text-stone-500">Stok dikembalikan ke gudang.</span>
                  <button type="button" class="text-red-700 hover:underline" @click="batalkan(d)">Ya, batalkan</button>
                  <button type="button" class="text-stone-500 hover:underline" @click="batalId = null">Tidak</button>
                </span>
              </template>
            </div>
          </div>

          <form v-if="kembaliId === d.id" class="mt-2 grid gap-2 rounded-xl border border-stone-100 bg-stone-50 p-3 sm:grid-cols-4" @submit.prevent="simpanKembali">
            <label class="text-[11px] font-bold text-stone-600">Keadaan
              <select v-model="formKembali.status" :class="masukan">
                <option value="kembali">Dikembalikan ke gudang</option>
                <option value="hilang">Hilang</option>
              </select>
            </label>
            <label class="text-[11px] font-bold text-stone-600">Tanggal
              <input v-model="formKembali.tanggal" type="date" :min="d.tanggalIsi ?? undefined" :max="opsi.hariIni" :class="masukan" />
            </label>
            <label v-if="formKembali.status === 'kembali'" class="text-[11px] font-bold text-stone-600">Kondisi APD
              <select v-model="formKembali.kondisi" :class="masukan">
                <option value="">Pilih</option>
                <option v-for="k in opsi.kondisi" :key="k.nilai" :value="k.nilai">{{ k.label }}</option>
              </select>
            </label>
            <div class="flex items-end gap-2">
              <button type="submit" class="rounded-lg bg-cam-ink px-3 py-2 text-[11.5px] font-bold text-white disabled:opacity-50" :disabled="formKembali.processing">Simpan</button>
              <button type="button" class="text-[11.5px] font-bold text-stone-500 hover:underline" @click="kembaliId = null">Batal</button>
            </div>
            <p v-for="(g, k) in formKembali.errors" :key="k" class="text-[11px] text-red-700 sm:col-span-4">{{ g }}</p>
          </form>
        </li>
      </ul>
    </section>

    <!-- ═══════════ serahkan APD ═══════════ -->
    <section v-if="bolehSerah" ref="formSerah" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Serahkan APD dari gudang</h2>
      <p class="text-[11.5px] text-stone-500">Dicatat sebagai mutasi keluar Gudang atas nama pekerja ini. APD diberikan cuma-cuma kepada pekerja (Permenakertrans PER.08/MEN/VII/2010 Pasal 2).</p>
      <p v-if="!barang.length" class="mt-2 text-[12px] text-amber-700">Belum ada barang APD aktif yang diberi jenis. Lengkapi jenis APD pada barang di <Link :href="tautan.barang" class="font-bold underline">Daftar Barang</Link>.</p>

      <form v-else class="mt-3 grid gap-3 md:grid-cols-3" @submit.prevent="serahkan">
        <label class="text-[11px] font-bold text-stone-600">Alasan
          <select v-model="form.alasan" :class="masukan">
            <option v-for="a in opsi.alasan" :key="a.nilai" :value="a.nilai">{{ a.label }}</option>
          </select>
          <span v-if="form.errors.alasan" class="mt-1 block font-normal text-red-700">{{ form.errors.alasan }}</span>
        </label>
        <label v-if="ganti" class="text-[11px] font-bold text-stone-600">APD lama yang diganti
          <select v-model="form.menggantikan_id" :class="masukan">
            <option value="">Pilih</option>
            <option v-for="d in calonLama" :key="d.id" :value="d.id">{{ d.jenisLabel }} · {{ d.barang }} ({{ d.tanggal }})</option>
          </select>
          <span v-if="form.errors.menggantikan_id" class="mt-1 block font-normal text-red-700">{{ form.errors.menggantikan_id }}</span>
        </label>
        <label v-if="ganti && form.alasan !== 'ganti_hilang'" class="text-[11px] font-bold text-stone-600">Kondisi APD lama
          <select v-model="form.kondisi" :class="masukan">
            <option value="">Pilih</option>
            <option v-for="k in opsi.kondisi.filter((x) => x.nilai !== 'baik')" :key="k.nilai" :value="k.nilai">{{ k.label }}</option>
          </select>
          <span v-if="form.errors.kondisi" class="mt-1 block font-normal text-red-700">{{ form.errors.kondisi }}</span>
        </label>

        <label class="text-[11px] font-bold text-stone-600 md:col-span-2">Barang APD
          <select v-model="form.barang_id" required :class="masukan">
            <option value="">Pilih barang</option>
            <option v-for="b in barangTampak" :key="b.id" :value="b.id" :disabled="!form.awal && b.stok <= 0">{{ b.jenisLabel }} · {{ b.kode }} {{ b.nama }} (stok {{ angka(b.stok) }} {{ b.satuan }})</option>
          </select>
          <span v-if="form.errors.barang_id" class="mt-1 block font-normal text-red-700">{{ form.errors.barang_id }}</span>
          <span v-else-if="barangDipilih" class="mt-1 block font-normal text-stone-500">
            {{ barangDipilih.masaPakai ? `Masa pakai ${barangDipilih.masaPakai} bulan${sampai ? `, sampai sekitar ${sampai}` : ''}.` : 'Masa pakai belum ditetapkan pada barang ini; isi di Gudang agar penggantiannya terpantau.' }}
          </span>
        </label>
        <label class="text-[11px] font-bold text-stone-600">Tanggal serah
          <input v-model="form.tanggal" type="date" required :max="opsi.hariIni" :class="masukan" />
          <span v-if="form.errors.tanggal" class="mt-1 block font-normal text-red-700">{{ form.errors.tanggal }}</span>
        </label>
        <label class="text-[11px] font-bold text-stone-600">Jumlah
          <input v-model="form.jumlah" type="number" min="1" max="50" required :class="masukan" />
          <span v-if="form.errors.jumlah" class="mt-1 block font-normal text-red-700">{{ form.errors.jumlah }}</span>
        </label>
        <label class="text-[11px] font-bold text-stone-600">Ukuran
          <input v-model="form.ukuran" type="text" maxlength="20" placeholder="mis. 42, L" :class="masukan" />
        </label>
        <label class="text-[11px] font-bold text-stone-600">Catatan
          <input v-model="form.catatan" type="text" maxlength="300" :class="masukan" />
        </label>
        <label v-if="!ganti" class="flex items-start gap-2 text-[11.5px] text-stone-600 md:col-span-3">
          <input v-model="form.awal" type="checkbox" class="mt-0.5" />
          <span><b>Pencatatan awal:</b> APD ini sudah dipegang pekerja sebelum modul APD dipakai, dan keluarnya sudah tercatat di Gudang. Tidak membuat mutasi keluar lagi dan tidak memotong stok.</span>
        </label>
        <p v-if="form.errors.awal" class="text-[11px] text-red-700 md:col-span-3">{{ form.errors.awal }}</p>
        <div class="md:col-span-3">
          <button type="submit" class="rounded-lg bg-cam-ink px-4 py-2 text-[12px] font-bold text-white disabled:opacity-50" :disabled="form.processing">{{ form.awal ? 'Catat APD yang sudah dipegang' : 'Serahkan dan catat mutasi keluar' }}</button>
        </div>
      </form>
    </section>

    <!-- ═══════════ riwayat ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Riwayat APD</h2>
      <p v-if="!riwayat.length" class="mt-2 text-[12px] text-stone-400">Belum ada riwayat.</p>
      <div v-else class="mt-2 overflow-x-auto">
        <table class="w-full min-w-[820px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Serah</th><th class="py-2 pr-3">APD</th><th class="py-2 pr-3">Alasan</th><th class="py-2 pr-3">Masa pakai</th>
              <th class="py-2 pr-3">Status</th><th class="py-2">Dokumen</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="d in riwayat" :key="d.id" class="border-t border-stone-100 align-top">
              <td class="py-2 pr-3">{{ d.tanggal }}</td>
              <td class="py-2 pr-3"><span class="font-bold text-cam-ink">{{ d.jenisLabel }}</span><span class="block text-[11px] text-stone-500">{{ d.kode }} {{ d.barang }} × {{ d.jumlah }}{{ d.ukuran ? `, ${d.ukuran}` : '' }}</span></td>
              <td class="py-2 pr-3 text-stone-600">{{ d.alasanLabel }}</td>
              <td class="py-2 pr-3 text-stone-600">{{ d.jatuhTempo ?? '—' }}</td>
              <td class="py-2 pr-3">
                <span class="font-bold" :class="d.status === 'dipakai' ? 'text-emerald-700' : d.status === 'hilang' ? 'text-red-700' : 'text-stone-600'">{{ d.statusLabel }}</span>
                <span v-if="d.kembali" class="block text-[11px] text-stone-500">{{ d.kembali }}{{ d.kondisiLabel ? `, ${d.kondisiLabel.toLowerCase()}` : '' }}</span>
              </td>
              <td class="py-2 text-[11px] text-stone-500">{{ d.nomorMutasi ?? 'Pencatatan awal' }}<span v-if="d.pemusnahan" class="block">{{ d.pemusnahan }}</span></td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
