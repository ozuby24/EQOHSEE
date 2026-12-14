<script setup lang="ts">
/**
 * Paket ujian ERT dan riwayat pengerjaannya.
 *
 * Ambang lulus dan masa berlaku diisi perusahaan sendiri; aplikasi tidak
 * menebak angka regulasi. Paket yang punya kompetensi menerbitkan
 * catatan kompetensi untuk anggota ERT yang lulus.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Paket {
  id: number; kode: string; judul: string; jumlah_soal: number; durasi_menit: number | null; ambang_lulus: number; buka: boolean;
  bab: number[]; labelBab: string; kompetensi: string | null; kompetensiKode: string | null; masa_berlaku_bulan: number | null; selesai: number; lulus: number; rata: number | null;
  urlMulai: string; urlUbah: string; urlHapus: string;
}
interface Sesi { id: number; nama: string; ujian: string | null; mulai: string; selesai: boolean; skor: number | null; lulus: boolean | null; url: string }

const props = defineProps<{
  judul: string;
  subjudul: string;
  ujian: Paket[];
  sesi: Sesi[];
  opsi: { bab: Opsi[]; kompetensi: Opsi[]; anggota: Opsi[] };
  totalSoal: number;
  tautan: { simpan: string; bank: string; dasbor: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();
const daftarUjian = computed(() => props.ujian);
const daftarSesi = computed(() => props.sesi);

const kosong = () => ({
  judul: '', bab: [] as number[], jumlah_soal: 20 as number | '', durasi_menit: 30 as number | '', ambang_lulus: '' as number | '',
  kompetensi: '', masa_berlaku_bulan: '' as number | '', buka: true,
});
const form = useForm(kosong());
const sunting = ref<Paket | null>(null);
const buka = ref(false);

function baru() {
  sunting.value = null; form.defaults(kosong()); form.reset(); form.clearErrors(); buka.value = true;
}
function ubah(u: Paket) {
  sunting.value = u;
  form.defaults({
    judul: u.judul, bab: [...u.bab], jumlah_soal: u.jumlah_soal, durasi_menit: u.durasi_menit ?? '', ambang_lulus: u.ambang_lulus,
    kompetensi: u.kompetensiKode ?? '', masa_berlaku_bulan: u.masa_berlaku_bulan ?? '', buka: u.buka,
  });
  form.reset(); form.clearErrors(); buka.value = true;
}
function simpan() {
  const f = form.transform((d) => ({
    ...d,
    durasi_menit: d.durasi_menit === '' ? null : d.durasi_menit,
    masa_berlaku_bulan: d.masa_berlaku_bulan === '' ? null : d.masa_berlaku_bulan,
    kompetensi: d.kompetensi || null,
  }));
  const o = { preserveScroll: true, onSuccess: () => { buka.value = false; } };
  if (sunting.value) f.put(sunting.value.urlUbah, o); else f.post(props.tautan.simpan, o);
}
function bukaTutup(u: Paket) {
  router.put(u.urlUbah, { buka: !u.buka }, { preserveScroll: true });
}
async function hapus(u: Paket) {
  if (!(await tanya({ judul: 'Hapus paket ujian?', pesan: `${u.kode} · ${u.judul} dihapus. Paket yang sudah dikerjakan tidak dapat dihapus, cukup ditutup.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(u.urlHapus, { preserveScroll: true });
}

/* ── mulai ujian ── */
const mulaiUntuk = ref<Paket | null>(null);
const peserta = useForm({ anggota_id: '', nama: '' });
function siapkan(u: Paket) {
  mulaiUntuk.value = u; peserta.reset(); peserta.clearErrors();
}
function mulai() {
  if (!mulaiUntuk.value) return;
  peserta.transform((d) => ({ anggota_id: d.anggota_id || null, nama: d.nama || null })).post(mulaiUntuk.value.urlMulai);
}

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100';
const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] transition';
const tombolUtama = 'rounded-xl bg-cam-ink px-4 py-2.5 text-[12.5px] font-bold text-white hover:opacity-90 disabled:opacity-60';
const tombolKecil = 'rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50';
const tombolHapus = 'rounded-lg border border-red-100 px-3 py-1.5 text-[11.5px] font-bold text-red-700 hover:bg-red-50';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
</script>

<template>
  <Head :title="judul" />
  <Dialog v-bind="dialog" @batal="tutupDialog" @lanjut="lanjut" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap gap-3">
        <Link :href="tautan.dasbor" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke dasbor</Link>
        <Link :href="tautan.bank" class="text-[12px] font-bold text-stone-500 hover:underline">Bank soal ({{ totalSoal }} aktif)</Link>
      </div>
      <button v-if="opsi.bab.length" type="button" :class="tombolUtama" @click="baru">+ Paket ujian</button>
    </div>

    <div v-if="!opsi.bab.length" class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center text-[13px] text-stone-400">
      Bank soal masih kosong. <Link :href="tautan.bank" class="font-bold text-cam-lime-deep hover:underline">Impor soal</Link> dulu sebelum membuat paket ujian.
    </div>

    <form v-if="buka" :class="kartu" class="p-5 space-y-3" @submit.prevent="simpan">
      <div class="text-[13.5px] font-bold text-cam-ink">{{ sunting ? 'Ubah paket ' + sunting.kode : 'Paket ujian baru' }}</div>
      <label class="block"><span :class="label">Judul</span>
        <input v-model="form.judul" :class="isian" required placeholder="Contoh: Uji tulis regu rescue semester 1">
      </label>
      <fieldset>
        <span :class="label">Bab yang diujikan (kosongkan untuk semua bab)</span>
        <div class="flex flex-wrap gap-2">
          <label v-for="b in opsi.bab" :key="b.nilai" class="flex items-center gap-1.5 rounded-lg border border-stone-200 px-2.5 py-1.5 text-[11.5px] text-stone-600">
            <input v-model="form.bab" type="checkbox" :value="Number(b.nilai)"> {{ b.label }}
          </label>
        </div>
      </fieldset>
      <div class="grid gap-3 md:grid-cols-3">
        <label><span :class="label">Jumlah soal</span>
          <input v-model="form.jumlah_soal" type="number" min="1" max="200" :class="isian" required>
        </label>
        <label><span :class="label">Durasi (menit, kosong berarti tanpa batas)</span>
          <input v-model="form.durasi_menit" type="number" min="1" :class="isian">
        </label>
        <label><span :class="label">Ambang lulus (%)</span>
          <input v-model="form.ambang_lulus" type="number" min="1" max="100" :class="isian" required placeholder="Ditetapkan perusahaan">
          <span v-if="form.errors.ambang_lulus" class="block text-[11px] text-red-600 mt-1">{{ form.errors.ambang_lulus }}</span>
        </label>
      </div>
      <div class="grid gap-3 md:grid-cols-3">
        <label><span :class="label">Terbitkan kompetensi bila lulus</span>
          <select v-model="form.kompetensi" :class="isian">
            <option value="">Tidak</option>
            <option v-for="k in opsi.kompetensi" :key="k.nilai" :value="k.nilai">{{ k.label }}</option>
          </select>
        </label>
        <label><span :class="label">Masa berlaku kompetensi (bulan)</span>
          <input v-model="form.masa_berlaku_bulan" type="number" min="1" :class="isian" :disabled="!form.kompetensi">
        </label>
        <label class="flex items-center gap-2 text-[12.5px] font-bold text-stone-600 pt-5"><input v-model="form.buka" type="checkbox"> Terbuka untuk dikerjakan</label>
      </div>
      <div class="flex justify-end gap-2">
        <button type="button" :class="tombolKecil" @click="buka = false">Batal</button>
        <button type="submit" :class="tombolUtama" :disabled="form.processing">Simpan</button>
      </div>
    </form>

    <form v-if="mulaiUntuk" :class="kartu" class="p-5 space-y-3" @submit.prevent="mulai">
      <div class="text-[13.5px] font-bold text-cam-ink">Mulai {{ mulaiUntuk.kode }} · {{ mulaiUntuk.judul }}</div>
      <p class="text-[12px] text-stone-500">
        {{ mulaiUntuk.jumlah_soal }} soal{{ mulaiUntuk.durasi_menit ? `, ${mulaiUntuk.durasi_menit} menit` : '' }}, lulus bila nilai minimal {{ mulaiUntuk.ambang_lulus }}.
        Pilih anggota ERT supaya hasilnya masuk catatan kompetensinya.
      </p>
      <div class="grid gap-3 md:grid-cols-2">
        <label><span :class="label">Anggota ERT</span>
          <select v-model="peserta.anggota_id" :class="isian">
            <option value="">Bukan anggota terdaftar</option>
            <option v-for="a in opsi.anggota" :key="a.nilai" :value="a.nilai">{{ a.label }}</option>
          </select>
        </label>
        <label><span :class="label">Nama peserta</span>
          <input v-model="peserta.nama" :class="isian" :disabled="!!peserta.anggota_id" placeholder="Isi bila bukan anggota terdaftar">
        </label>
      </div>
      <p v-if="peserta.errors.nama || peserta.errors.anggota_id" class="text-[11.5px] text-red-600">{{ peserta.errors.nama || peserta.errors.anggota_id }}</p>
      <div class="flex justify-end gap-2">
        <button type="button" :class="tombolKecil" @click="mulaiUntuk = null">Batal</button>
        <button type="submit" :class="tombolUtama" :disabled="peserta.processing">Mulai ujian</button>
      </div>
    </form>

    <div class="grid gap-3 md:grid-cols-2">
      <article v-for="u in daftarUjian" :key="u.id" :class="kartu" class="p-4 space-y-3">
        <div class="flex items-start justify-between gap-2">
          <div class="min-w-0">
            <div class="text-[11px] font-bold text-stone-400">{{ u.kode }}</div>
            <div class="text-[13.5px] font-bold text-cam-ink">{{ u.judul }}</div>
            <div class="text-[11.5px] text-stone-500">{{ u.labelBab }}</div>
          </div>
          <span :class="[chip, u.buka ? 'bg-emerald-50 text-emerald-700' : 'bg-stone-100 text-stone-500']">{{ u.buka ? 'Terbuka' : 'Ditutup' }}</span>
        </div>
        <dl class="grid grid-cols-4 gap-2 text-center">
          <div><dt class="text-[10px] text-stone-400">Soal</dt><dd class="text-[14px] font-bold text-cam-ink">{{ u.jumlah_soal }}</dd></div>
          <div><dt class="text-[10px] text-stone-400">Ambang</dt><dd class="text-[14px] font-bold text-cam-ink">{{ u.ambang_lulus }}</dd></div>
          <div><dt class="text-[10px] text-stone-400">Lulus</dt><dd class="text-[14px] font-bold text-cam-ink">{{ u.lulus }}/{{ u.selesai }}</dd></div>
          <div><dt class="text-[10px] text-stone-400">Rata-rata</dt><dd class="text-[14px] font-bold text-cam-ink">{{ u.rata ?? '—' }}</dd></div>
        </dl>
        <div v-if="u.kompetensi" class="text-[11.5px] text-stone-500">Lulus menerbitkan kompetensi: <b>{{ u.kompetensi }}</b></div>
        <div class="flex flex-wrap gap-2">
          <button v-if="u.buka" type="button" :class="tombolUtama" class="!py-1.5" @click="siapkan(u)">Kerjakan</button>
          <button type="button" :class="tombolKecil" @click="ubah(u)">Ubah</button>
          <button type="button" :class="tombolKecil" @click="bukaTutup(u)">{{ u.buka ? 'Tutup' : 'Buka' }}</button>
          <button type="button" :class="tombolHapus" @click="hapus(u)">Hapus</button>
        </div>
      </article>
    </div>

    <section v-if="daftarSesi.length" :class="kartu" class="p-5">
      <h3 class="text-[13.5px] font-bold text-cam-ink mb-3">Pengerjaan terakhir</h3>
      <div class="overflow-x-auto">
        <table class="w-full text-[12px]">
          <thead>
            <tr class="text-left text-[10.5px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Peserta</th><th class="py-2 pr-3">Paket</th><th class="py-2 pr-3">Mulai</th><th class="py-2 pr-3">Nilai</th><th class="py-2">Hasil</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="s in daftarSesi" :key="s.id" class="border-t border-stone-100">
              <td class="py-2 pr-3"><Link :href="s.url" class="font-bold text-cam-ink hover:underline">{{ s.nama }}</Link></td>
              <td class="py-2 pr-3 text-stone-500">{{ s.ujian }}</td>
              <td class="py-2 pr-3 text-stone-500">{{ s.mulai }}</td>
              <td class="py-2 pr-3 font-bold">{{ s.skor ?? '—' }}</td>
              <td class="py-2">
                <span v-if="!s.selesai" :class="[chip, 'bg-sky-50 text-sky-700']">Berjalan</span>
                <span v-else-if="s.lulus" :class="[chip, 'bg-emerald-50 text-emerald-700']">Lulus</span>
                <span v-else :class="[chip, 'bg-red-50 text-red-700']">Belum lulus</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
