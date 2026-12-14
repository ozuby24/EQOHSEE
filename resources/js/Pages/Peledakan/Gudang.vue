<script setup lang="ts">
/**
 * Gudang bahan peledak (Update 70): buku gudang, stok per gudang,
 * rekonsiliasi per peledakan, dan hitung fisik.
 *
 * Stok tidak pernah disunting. Ia dihitung dari mutasinya, supaya setiap
 * kilogram dapat ditelusuri ke dokumen, orang, dan peledakan yang
 * memakainya.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

const props = defineProps<{
  gudang: Array<Record<string, any>>;
  barang: Array<Record<string, any>>;
  stok: Record<string, number>;
  mutasi: Array<Record<string, any>>;
  opname: Array<Record<string, any>>;
  rekonsiliasi: Array<Record<string, any>>;
  rencana: Array<{ id: number; kode: string; tanggal: string | null; juru: number | null }>;
  juru: Array<{ id: number; nama: string; berlaku: boolean }>;
  peringatan: Array<{ kode: string; level: string; judul: string; ket: string; saran: string }>;
  bolehKelola: boolean;
  opsi: { jenisGudang: Record<string, string>; golongan: Record<string, string>; satuan: string[]; jenisMutasi: Record<string, string> };
  tautan: Record<string, string>;
}>();

const { dialog, tanya, batal, lanjut } = useDialog();
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));
const angka = (v: unknown, d = 0) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(Number(v || 0));
const kini = () => { const d = new Date(); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 16); };

const stokDi = (g: any): any[] => props.barang
  .map((b: any) => ({ ...b, n: props.stok[`${g.id}-${b.id}`] ?? 0 }))
  .filter((b) => Math.abs(b.n) > 0.0005);

const mutasi = useForm<any>({
  ledak_gudang_id: '', ledak_barang_id: '', jenis: 'keluar', jumlah: '', waktu: kini(),
  ledak_rencana_id: '', ledak_juru_id: '', nomor_dokumen: '', pihak: '', petugas: '', catatan: '',
});
const perluRencana = computed(() => ['keluar', 'kembali'].includes(mutasi.jenis));
const barangDipilih = computed(() => props.barang.find((b) => b.id === Number(mutasi.ledak_barang_id)));
const stokDipilih = computed(() => (mutasi.ledak_gudang_id && mutasi.ledak_barang_id) ? (props.stok[`${mutasi.ledak_gudang_id}-${mutasi.ledak_barang_id}`] ?? 0) : null);
function pilihRencana() {
  const r = props.rencana.find((x) => x.id === Number(mutasi.ledak_rencana_id));
  if (r?.juru && !mutasi.ledak_juru_id) mutasi.ledak_juru_id = r.juru;
}
function simpanMutasi() {
  mutasi.post(props.tautan.mutasiSimpan, { preserveScroll: true, onSuccess: () => { mutasi.reset('jumlah', 'nomor_dokumen', 'pihak', 'catatan'); mutasi.waktu = kini(); } });
}
async function hapusMutasi(m: any) {
  if (!await tanya({ judul: 'Hapus baris buku gudang ini?', pesan: 'Hanya untuk salah ketik hari ini. Selebihnya pakai mutasi koreksi beralasan.', labelAksi: 'Hapus', nada: 'bahaya' })) return;
  router.delete(untuk(props.tautan.mutasiHapus, m.id), { preserveScroll: true });
}

const opname = useForm<any>({ ledak_gudang_id: '', ledak_barang_id: '', tanggal: new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10), stok_fisik: '', petugas: '', saksi: '', catatan: '' });
function simpanOpname() { opname.post(props.tautan.opnameSimpan, { preserveScroll: true, onSuccess: () => opname.reset('stok_fisik', 'catatan') }); }

const gudangForm = useForm<any>({ kode: '', nama: '', jenis: 'utama', lokasi: '', nomor_izin: '', izin_berlaku_sampai: '', kapasitas_kg: '', kapasitas_detonator: '', catatan: '' });
function simpanGudang() { gudangForm.post(props.tautan.gudangSimpan, { preserveScroll: true, onSuccess: () => gudangForm.reset() }); }
function alihGudang(g: any) { router.put(untuk(props.tautan.gudangUbah, g.id), { aktif: !g.aktif }, { preserveScroll: true }); }

const barangForm = useForm<any>({ kode: '', nama: '', golongan: 'bahan-peledak', satuan: 'kg', isi_bersih_kg: '' });
function simpanBarang() { barangForm.post(props.tautan.barangSimpan, { preserveScroll: true, onSuccess: () => barangForm.reset() }); }

const warnaMutasi: Record<string, string> = {
  masuk: 'text-emerald-700', kembali: 'text-emerald-700', keluar: 'text-cam-orange-dark', musnah: 'text-red-600', koreksi: 'text-stone-600',
};
const lebar = (p: number | null) => `${Math.min(100, Math.max(0, Number(p || 0)))}%`;
</script>

<template>
  <Head title="Gudang Bahan Peledak" />

  <div class="space-y-5">
    <section>
      <p class="text-[10px] font-bold uppercase tracking-[.16em] text-cam-orange">Drill & Blast · Gudang</p>
      <h1 class="text-[20px] font-extrabold text-cam-ink">Gudang bahan peledak</h1>
      <p class="text-[12px] text-stone-500">Buku gudang, stok, rekonsiliasi per peledakan, dan hitung fisik. Stok dihitung dari mutasinya dan tidak pernah disunting langsung.</p>
      <nav class="mt-2 flex flex-wrap gap-4 text-[12px] font-bold">
        <Link :href="tautan.dashboard" class="text-cam-orange-dark hover:underline">← Dasbor peledakan</Link>
        <Link :href="tautan.rencana" class="text-cam-orange-dark hover:underline">Rencana</Link>
        <Link :href="tautan.juru" class="text-cam-orange-dark hover:underline">Juru ledak (KIM)</Link>
      </nav>
    </section>

    <section v-if="peringatan.length" class="grid gap-3 md:grid-cols-2">
      <div v-for="a in peringatan" :key="a.kode" class="rounded-2xl border p-4" :class="a.level === 'tinggi' ? 'bg-red-50 border-red-100' : 'bg-amber-50 border-amber-100'">
        <p class="text-[12.5px] font-bold" :class="a.level === 'tinggi' ? 'text-red-700' : 'text-amber-800'">{{ a.judul }}</p>
        <p class="mt-1 text-[11.5px] text-stone-600">{{ a.ket }}</p>
        <p class="mt-1 text-[11.5px] text-stone-500">{{ a.saran }}</p>
      </div>
    </section>

    <section class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <article v-for="g in gudang" :key="g.id" :class="[kartu, g.aktif ? '' : 'opacity-60']">
        <div class="flex items-start justify-between gap-2">
          <div>
            <h3 class="text-[14px] font-bold text-cam-ink">{{ g.kode }} · {{ g.nama }}</h3>
            <p class="text-[11px] text-stone-500">{{ g.labelJenis }}<template v-if="g.lokasi"> · {{ g.lokasi }}</template></p>
            <p class="text-[11px]" :class="!g.izinBerlaku ? 'text-red-600 font-bold' : g.izinSegeraHabis ? 'text-amber-700 font-bold' : 'text-stone-500'">
              Izin {{ g.nomorIzin || '—' }} · {{ g.izinBerlakuSampai ? `berlaku sampai ${g.izinBerlakuSampai}` : 'tanpa tanggal habis' }}
            </p>
          </div>
          <button v-if="bolehKelola" type="button" class="text-[11px] font-bold text-cam-orange-dark py-1" @click="alihGudang(g)">{{ g.aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button>
        </div>
        <div class="mt-3 space-y-2 text-[11.5px]">
          <div>
            <div class="flex justify-between"><span>Bahan peledak</span><b>{{ angka(g.isiKg, 1) }} kg<template v-if="g.kapasitasKg"> / {{ angka(g.kapasitasKg) }}</template></b></div>
            <div v-if="g.kapasitasKg" class="mt-0.5 h-2 rounded bg-stone-100"><div class="h-2 rounded" :class="g.persenKg > 100 ? 'bg-red-500' : g.persenKg > 85 ? 'bg-amber-500' : 'bg-emerald-500'" :style="{ width: lebar(g.persenKg) }" /></div>
          </div>
          <div>
            <div class="flex justify-between"><span>Detonator</span><b>{{ angka(g.isiDetonator) }}<template v-if="g.kapasitasDetonator"> / {{ angka(g.kapasitasDetonator) }}</template></b></div>
            <div v-if="g.kapasitasDetonator" class="mt-0.5 h-2 rounded bg-stone-100"><div class="h-2 rounded" :class="g.persenDetonator > 100 ? 'bg-red-500' : g.persenDetonator > 85 ? 'bg-amber-500' : 'bg-emerald-500'" :style="{ width: lebar(g.persenDetonator) }" /></div>
          </div>
        </div>
        <ul class="mt-3 border-t border-stone-100 pt-2 text-[11.5px] space-y-0.5">
          <li v-for="b in stokDi(g)" :key="b.id" class="flex justify-between"><span>{{ b.nama }}</span><b :class="b.n < 0 ? 'text-red-600' : ''">{{ angka(b.n, 3) }} {{ b.satuan }}</b></li>
          <li v-if="!stokDi(g).length" class="text-stone-400">Kosong.</li>
        </ul>
      </article>
      <p v-if="!gudang.length" class="text-[12px] text-stone-400">Belum ada gudang. {{ bolehKelola ? 'Tambahkan di bagian bawah halaman.' : 'KTT atau admin dapat menambahkannya.' }}</p>
    </section>

    <section v-if="gudang.length && barang.length" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Catat mutasi</h2>
      <form class="mt-3 grid gap-3 md:grid-cols-4" @submit.prevent="simpanMutasi">
        <label class="text-[11px] font-bold text-stone-500">Jenis
          <select v-model="mutasi.jenis" :class="masukan"><option v-for="(l, k) in opsi.jenisMutasi" :key="k" :value="k">{{ l }}</option></select></label>
        <label class="text-[11px] font-bold text-stone-500">Gudang
          <select v-model="mutasi.ledak_gudang_id" required :class="masukan"><option value="">—</option><option v-for="g in gudang.filter((x) => x.aktif)" :key="g.id" :value="g.id">{{ g.kode }} · {{ g.nama }}</option></select></label>
        <label class="text-[11px] font-bold text-stone-500">Barang
          <select v-model="mutasi.ledak_barang_id" required :class="masukan"><option value="">—</option><option v-for="b in barang.filter((x) => x.aktif)" :key="b.id" :value="b.id">{{ b.nama }} ({{ b.satuan }})</option></select></label>
        <label class="text-[11px] font-bold text-stone-500">Jumlah{{ barangDipilih ? ` (${barangDipilih.satuan})` : '' }}
          <input v-model="mutasi.jumlah" type="number" step="0.001" required :class="masukan">
          <span v-if="stokDipilih !== null" class="text-[10.5px] font-normal text-stone-400">Stok buku: {{ angka(stokDipilih, 3) }}</span></label>
        <label class="text-[11px] font-bold text-stone-500">Waktu
          <input v-model="mutasi.waktu" type="datetime-local" required :class="masukan"></label>
        <label v-if="perluRencana" class="text-[11px] font-bold text-stone-500">Rencana peledakan
          <select v-model="mutasi.ledak_rencana_id" required :class="masukan" @change="pilihRencana"><option value="">—</option><option v-for="r in rencana" :key="r.id" :value="r.id">{{ r.kode }} · {{ r.tanggal }}</option></select></label>
        <label v-if="mutasi.jenis === 'keluar'" class="text-[11px] font-bold text-stone-500">Juru ledak penerima
          <select v-model="mutasi.ledak_juru_id" :class="masukan"><option value="">—</option><option v-for="j in juru" :key="j.id" :value="j.id">{{ j.nama }}{{ j.berlaku ? '' : ' (KIM tidak berlaku)' }}</option></select></label>
        <label class="text-[11px] font-bold text-stone-500">Nomor dokumen
          <input v-model="mutasi.nomor_dokumen" type="text" placeholder="Surat jalan, bon keluar" :class="masukan"></label>
        <label class="text-[11px] font-bold text-stone-500">{{ mutasi.jenis === 'masuk' ? 'Pemasok' : 'Pihak' }}
          <input v-model="mutasi.pihak" type="text" :class="masukan"></label>
        <label class="text-[11px] font-bold text-stone-500">Petugas gudang
          <input v-model="mutasi.petugas" type="text" :class="masukan"></label>
        <label class="text-[11px] font-bold text-stone-500 md:col-span-2">Catatan{{ ['koreksi', 'musnah'].includes(mutasi.jenis) ? ' (wajib)' : '' }}
          <input v-model="mutasi.catatan" type="text" :required="['koreksi', 'musnah'].includes(mutasi.jenis)" :class="masukan"></label>
        <div class="md:col-span-4"><button class="eq-btn-utama" :disabled="mutasi.processing">Catat</button>
          <span v-if="mutasi.jenis === 'koreksi'" class="ml-3 text-[11px] text-stone-500">Koreksi: isi negatif untuk mengurangi stok buku.</span></div>
      </form>
      <p v-for="(e, k) in mutasi.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
    </section>

    <section :class="kartu" class="overflow-x-auto">
      <h2 class="text-[14px] font-bold text-cam-ink">Rekonsiliasi per peledakan</h2>
      <p class="text-[11px] text-stone-400">Keluar dikurangi kembali, dibandingkan dengan isi rencana. Selisih lebih dari 10% atau detonator kurang dari jumlah lubang perlu ditelusuri.</p>
      <table class="mt-3 w-full text-[12px]">
        <thead class="text-left text-[10.5px] uppercase tracking-wide text-stone-400">
          <tr><th class="py-2 pr-3">Rencana</th><th class="pr-3">Tanggal</th><th class="pr-3 text-right">Terpakai (kg)</th><th class="pr-3 text-right">Rencana (kg)</th><th class="pr-3 text-right">Selisih</th><th class="pr-3 text-right">Detonator / lubang</th></tr>
        </thead>
        <tbody>
          <tr v-for="r in rekonsiliasi" :key="r.rencana" class="border-t border-stone-100">
            <td class="py-2 pr-3 font-bold">{{ r.rencana }}</td><td class="pr-3">{{ r.tanggal }}</td>
            <td class="pr-3 text-right">{{ angka(r.terpakaiKg, 1) }}</td><td class="pr-3 text-right">{{ angka(r.rencanaKg, 1) }}</td>
            <td class="pr-3 text-right font-bold" :class="r.lewatAmbang ? 'text-red-600' : 'text-emerald-700'">{{ r.selisihPersen === null ? '—' : `${r.selisihPersen > 0 ? '+' : ''}${r.selisihPersen}%` }}</td>
            <td class="pr-3 text-right" :class="r.detonatorKurang ? 'text-red-600 font-bold' : ''">{{ r.detonator }} / {{ r.lubang }}</td>
          </tr>
          <tr v-if="!rekonsiliasi.length"><td colspan="6" class="py-4 text-stone-400">Belum ada pengeluaran untuk peledakan.</td></tr>
        </tbody>
      </table>
    </section>

    <section :class="kartu" class="overflow-x-auto">
      <h2 class="text-[14px] font-bold text-cam-ink">Buku gudang</h2>
      <table class="mt-3 w-full text-[12px]">
        <thead class="text-left text-[10.5px] uppercase tracking-wide text-stone-400">
          <tr><th class="py-2 pr-3">Waktu</th><th class="pr-3">Jenis</th><th class="pr-3">Gudang</th><th class="pr-3">Barang</th><th class="pr-3 text-right">Jumlah</th><th class="pr-3">Peledakan · juru</th><th class="pr-3">Dokumen · pihak</th><th v-if="bolehKelola"></th></tr>
        </thead>
        <tbody>
          <tr v-for="m in mutasi" :key="m.id" class="border-t border-stone-100 align-top">
            <td class="py-2 pr-3 whitespace-nowrap">{{ m.waktu }}</td>
            <td class="pr-3 font-bold" :class="warnaMutasi[m.jenis]">{{ m.labelJenis }}</td>
            <td class="pr-3">{{ m.gudang }}</td><td class="pr-3">{{ m.barang }}</td>
            <td class="pr-3 text-right font-bold whitespace-nowrap">{{ m.arah > 0 ? '+' : '' }}{{ angka(m.arah, 3) }} {{ m.satuan }}</td>
            <td class="pr-3">{{ m.rencana || '—' }}<template v-if="m.juru"> · {{ m.juru }}</template></td>
            <td class="pr-3">{{ m.nomorDokumen || '—' }}<template v-if="m.pihak"> · {{ m.pihak }}</template><p v-if="m.catatan" class="text-[11px] text-stone-500">{{ m.catatan }}</p></td>
            <td v-if="bolehKelola" class="text-right"><button type="button" class="px-1 py-1 text-stone-400" @click="hapusMutasi(m)">Hapus</button></td>
          </tr>
          <tr v-if="!mutasi.length"><td colspan="8" class="py-4 text-stone-400">Buku gudang masih kosong.</td></tr>
        </tbody>
      </table>
    </section>

    <section class="grid gap-5 lg:grid-cols-2">
      <article v-if="gudang.length && barang.length" :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Hitung fisik (stock opname)</h2>
        <p class="text-[11px] text-stone-400">Tidak mengubah buku. Selisih langsung menjadi tindak lanjut prioritas tinggi.</p>
        <form class="mt-3 grid gap-3 sm:grid-cols-2" @submit.prevent="simpanOpname">
          <label class="text-[11px] font-bold text-stone-500">Gudang
            <select v-model="opname.ledak_gudang_id" required :class="masukan"><option value="">—</option><option v-for="g in gudang" :key="g.id" :value="g.id">{{ g.kode }}</option></select></label>
          <label class="text-[11px] font-bold text-stone-500">Barang
            <select v-model="opname.ledak_barang_id" required :class="masukan"><option value="">—</option><option v-for="b in barang" :key="b.id" :value="b.id">{{ b.nama }}</option></select></label>
          <label class="text-[11px] font-bold text-stone-500">Tanggal
            <input v-model="opname.tanggal" type="date" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Stok fisik
            <input v-model="opname.stok_fisik" type="number" step="0.001" min="0" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Petugas
            <input v-model="opname.petugas" type="text" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Saksi
            <input v-model="opname.saksi" type="text" :class="masukan"></label>
          <div class="sm:col-span-2"><button class="eq-btn-utama" :disabled="opname.processing">Catat hitung fisik</button></div>
        </form>
        <p v-for="(e, k) in opname.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
      </article>

      <article :class="kartu" class="overflow-x-auto">
        <h2 class="text-[14px] font-bold text-cam-ink">Riwayat hitung fisik</h2>
        <table class="mt-3 w-full text-[12px]">
          <thead class="text-left text-[10.5px] uppercase tracking-wide text-stone-400"><tr><th class="py-2 pr-3">Tanggal</th><th class="pr-3">Gudang · barang</th><th class="pr-3 text-right">Buku</th><th class="pr-3 text-right">Fisik</th><th class="pr-3 text-right">Selisih</th></tr></thead>
          <tbody>
            <tr v-for="o in opname" :key="o.id" class="border-t border-stone-100">
              <td class="py-2 pr-3">{{ o.tanggal }}</td><td class="pr-3">{{ o.gudang }} · {{ o.barang }}</td>
              <td class="pr-3 text-right">{{ angka(o.stokBuku, 3) }}</td><td class="pr-3 text-right">{{ angka(o.stokFisik, 3) }}</td>
              <td class="pr-3 text-right font-bold" :class="Math.abs(o.selisih) > 0.0005 ? 'text-red-600' : 'text-emerald-700'">{{ Math.abs(o.selisih) > 0.0005 ? angka(o.selisih, 3) : 'Cocok' }}</td>
            </tr>
            <tr v-if="!opname.length"><td colspan="5" class="py-4 text-stone-400">Belum ada hitung fisik.</td></tr>
          </tbody>
        </table>
      </article>
    </section>

    <section v-if="bolehKelola" class="grid gap-5 lg:grid-cols-2">
      <article :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Tambah gudang</h2>
        <form class="mt-3 grid gap-3 sm:grid-cols-2" @submit.prevent="simpanGudang">
          <label class="text-[11px] font-bold text-stone-500">Kode<input v-model="gudangForm.kode" type="text" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Nama<input v-model="gudangForm.nama" type="text" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Jenis
            <select v-model="gudangForm.jenis" :class="masukan"><option v-for="(l, k) in opsi.jenisGudang" :key="k" :value="k">{{ l }}</option></select></label>
          <label class="text-[11px] font-bold text-stone-500">Lokasi<input v-model="gudangForm.lokasi" type="text" :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Nomor izin<input v-model="gudangForm.nomor_izin" type="text" :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Izin berlaku sampai<input v-model="gudangForm.izin_berlaku_sampai" type="date" :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Kapasitas bahan peledak (kg)<input v-model="gudangForm.kapasitas_kg" type="number" min="0" step="0.01" :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Kapasitas detonator (buah)<input v-model="gudangForm.kapasitas_detonator" type="number" min="0" :class="masukan"></label>
          <div class="sm:col-span-2"><button class="eq-btn-utama" :disabled="gudangForm.processing">Tambah gudang</button></div>
        </form>
        <p v-for="(e, k) in gudangForm.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
      </article>

      <article :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Jenis barang</h2>
        <form class="mt-3 grid gap-3 sm:grid-cols-2" @submit.prevent="simpanBarang">
          <label class="text-[11px] font-bold text-stone-500">Kode<input v-model="barangForm.kode" type="text" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Nama<input v-model="barangForm.nama" type="text" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Golongan
            <select v-model="barangForm.golongan" :class="masukan"><option v-for="(l, k) in opsi.golongan" :key="k" :value="k">{{ l }}</option></select></label>
          <label class="text-[11px] font-bold text-stone-500">Satuan
            <select v-model="barangForm.satuan" :class="masukan"><option v-for="s in opsi.satuan" :key="s" :value="s">{{ s }}</option></select></label>
          <label v-if="barangForm.satuan !== 'kg' && ['bahan-peledak', 'penguat'].includes(barangForm.golongan)" class="text-[11px] font-bold text-stone-500 sm:col-span-2">Isi bahan peledak bersih per satuan (kg)
            <input v-model="barangForm.isi_bersih_kg" type="number" min="0" step="0.001" :class="masukan"></label>
          <div class="sm:col-span-2"><button class="eq-btn-utama" :disabled="barangForm.processing">Tambah barang</button></div>
        </form>
        <p v-for="(e, k) in barangForm.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
        <ul class="mt-3 border-t border-stone-100 pt-2 text-[11.5px] space-y-0.5">
          <li v-for="b in barang" :key="b.id" class="flex justify-between gap-2"><span>{{ b.kode }} · {{ b.nama }}</span><span class="text-stone-500">{{ b.labelGolongan }} · {{ b.satuan }}</span></li>
        </ul>
      </article>
    </section>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
