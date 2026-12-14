<script setup lang="ts">
/**
 * Roster jaga ERT. Pertanyaan pertama saat radio berbunyi adalah "siapa
 * yang siaga sekarang", jadi kartu itu ada di paling atas, lengkap
 * dengan nomor yang dapat langsung ditekan. Di bawahnya jadwal sebulan
 * dikelompokkan per minggu, dengan saringan perusahaan dan shift.
 *
 * Satu baris roster = satu orang, satu shift, satu rentang tanggal
 * (biasanya satu minggu). "Salin ke minggu berikut" menggandakan pola
 * minggu itu tanpa mengetik ulang.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Baris {
  id: number; nama: string; posisi: string; labelPosisi: string; telepon: string | null; shift: string; labelShift: string;
  mulai: string; selesai: string; rentang: string; anggota_id: number | null; mitra_id: number | null; zona_id: number | null;
  mitra: string | null; zona: string | null; catatan: string | null; urlUbah: string; urlHapus: string;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  f: { bulan: string; mitra: number | string; shift: string };
  bulanLabel: string;
  sekarang: { shift: string; tanggal: string; jam: string };
  siaga: Baris[];
  roster: Baris[];
  opsi: {
    anggota: Array<Opsi & { telepon: string | null; mitra_id: number | null }>;
    mitra: Opsi[]; zona: Opsi[]; posisi: Opsi[]; shift: Opsi[];
  };
  tautan: { daftar: string; simpan: string; salin: string; dasbor: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();

const saring = reactive({ bulan: props.f.bulan, mitra: String(props.f.mitra ?? ''), shift: props.f.shift });
function terapkan() {
  router.get(props.tautan.daftar, {
    bulan: saring.bulan || undefined, mitra: saring.mitra || undefined, shift: saring.shift || undefined,
  }, { preserveScroll: true, preserveState: true, replace: true });
}
function geserBulan(n: number) {
  const [y, m] = saring.bulan.split('-').map(Number);
  const d = new Date(y, m - 1 + n, 1);
  saring.bulan = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
  terapkan();
}

/* Minggu dikelompokkan dari tanggal mulai, Senin sebagai awal minggu. */
function iso(d: Date): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}
function senin(tgl: string): string {
  const d = new Date(tgl + 'T00:00:00');
  d.setDate(d.getDate() - ((d.getDay() + 6) % 7));
  return iso(d);
}
const fmt = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short' });
const minggu = computed(() => {
  const g = new Map<string, Baris[]>();
  for (const r of props.roster) {
    const k = senin(r.mulai);
    if (!g.has(k)) g.set(k, []);
    g.get(k)!.push(r);
  }
  return [...g.entries()].sort(([a], [b]) => a.localeCompare(b)).map(([k, baris]) => {
    const awal = new Date(k + 'T00:00:00');
    const akhir = new Date(awal); akhir.setDate(akhir.getDate() + 6);
    return {
      kunci: k, label: `${fmt.format(awal)} sampai ${fmt.format(akhir)}`,
      shift: props.opsi.shift.map((s) => ({ ...s, baris: baris.filter((b) => b.shift === s.nilai) })).filter((s) => s.baris.length),
      jumlah: baris.length,
    };
  });
});

/* ── formulir ── */
const kosong = () => ({
  anggota_id: '' as string | number, nama: '', posisi: 'anggota', telepon: '', mitra_id: '' as string | number,
  zona_id: '' as string | number, shift: 'siang', mulai: '', selesai: '', catatan: '',
});
const form = useForm(kosong());
const sunting = ref<Baris | null>(null);
const buka = ref(false);

function baru() {
  sunting.value = null;
  const s = senin(iso(new Date()));
  const akhir = new Date(s + 'T00:00:00'); akhir.setDate(akhir.getDate() + 6);
  Object.assign(form, kosong(), { mulai: s, selesai: iso(akhir) });
  form.clearErrors();
  buka.value = true;
}
function ubah(r: Baris) {
  sunting.value = r;
  Object.assign(form, {
    anggota_id: r.anggota_id ?? '', nama: r.nama, posisi: r.posisi, telepon: r.telepon ?? '', mitra_id: r.mitra_id ?? '',
    zona_id: r.zona_id ?? '', shift: r.shift, mulai: r.mulai, selesai: r.selesai, catatan: r.catatan ?? '',
  });
  form.clearErrors();
  buka.value = true;
}
function pilihAnggota() {
  const a = props.opsi.anggota.find((x) => Number(x.nilai) === Number(form.anggota_id));
  if (!a) return;
  form.nama = a.label;
  form.telepon = a.telepon ?? form.telepon;
  if (a.mitra_id) form.mitra_id = a.mitra_id;
}
function simpan() {
  const kirim = form.transform((d) => ({
    ...d, anggota_id: d.anggota_id || null, mitra_id: d.mitra_id || null, zona_id: d.zona_id || null,
  }));
  const selesai = { preserveScroll: true, onSuccess: () => { buka.value = false; } };
  if (sunting.value) kirim.put(sunting.value.urlUbah, selesai);
  else kirim.post(props.tautan.simpan, selesai);
}
async function hapus(r: Baris) {
  if (!(await tanya({ judul: 'Hapus baris roster?', pesan: `${r.nama} (${r.labelShift}, ${r.rentang}) akan dihapus dari roster.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(r.urlHapus, { preserveScroll: true });
}
function salin(kunci: string) {
  router.post(props.tautan.salin, { dari: kunci }, { preserveScroll: true });
}

const nadaShift: Record<string, string> = { siang: 'bg-amber-50 text-amber-700', malam: 'bg-indigo-50 text-indigo-700', off: 'bg-stone-100 text-stone-500' };

const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] transition';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
const tombolKecil = 'rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50';
const tombolHapus = 'rounded-lg border border-red-200 px-3 py-1.5 text-[11.5px] font-bold text-red-600 hover:bg-red-50';
const tombolUtama = 'lime-gradient shadow-glow rounded-xl text-white px-4 py-2.5 text-[12.5px] font-bold hover:brightness-105 transition disabled:opacity-60';
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100';
</script>

<template>
  <Head :title="judul" />
  <Dialog v-bind="dialog" @batal="tutupDialog" @lanjut="lanjut" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <Link :href="tautan.dasbor" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke dasbor</Link>
      <button type="button" :class="tombolUtama" @click="baru">+ Jadwal jaga</button>
    </div>

    <section class="rounded-2xl p-5 text-white shadow-card" style="background: linear-gradient(135deg, #7f1d1d, #b91c1c 55%, #ea580c)">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-[15px] font-bold">Siaga sekarang · shift {{ sekarang.shift }}</h2>
        <span class="text-[11.5px] text-white/80">{{ sekarang.tanggal }} · {{ sekarang.jam }}</span>
      </div>
      <div v-if="siaga.length" class="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
        <div v-for="s in siaga" :key="s.id" class="rounded-xl bg-white/10 border border-white/15 px-3.5 py-2.5">
          <div class="flex flex-wrap items-center gap-1.5">
            <span :class="chip" class="bg-white/20 text-white">{{ s.labelPosisi }}</span>
            <span v-if="s.mitra" :class="chip" class="bg-white/10 text-white/90">{{ s.mitra }}</span>
            <span v-if="s.zona" class="text-[10.5px] text-white/70">{{ s.zona }}</span>
          </div>
          <div class="text-[13px] font-bold mt-1">{{ s.nama }}</div>
          <a v-if="s.telepon" :href="'tel:' + s.telepon" class="inline-block py-0.5 text-[12.5px] font-bold text-amber-200 hover:underline">{{ s.telepon }}</a>
        </div>
      </div>
      <p v-else class="mt-2 text-[12.5px] text-white/85">Tidak ada yang tercatat siaga pada shift ini. Isi roster supaya ECC tahu siapa yang dihubungi.</p>
    </section>

    <div :class="kartu" class="p-4 flex flex-wrap items-end gap-3">
      <div class="flex items-end gap-1">
        <button type="button" :class="tombolKecil" aria-label="Bulan sebelumnya" @click="geserBulan(-1)">‹</button>
        <label><span :class="label">Bulan</span>
          <input v-model="saring.bulan" type="month" :class="isian" @change="terapkan">
        </label>
        <button type="button" :class="tombolKecil" aria-label="Bulan berikutnya" @click="geserBulan(1)">›</button>
      </div>
      <label class="min-w-[180px]"><span :class="label">Perusahaan</span>
        <select v-model="saring.mitra" :class="isian" @change="terapkan">
          <option value="">Semua perusahaan</option>
          <option v-for="o in opsi.mitra" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
        </select>
      </label>
      <label class="min-w-[140px]"><span :class="label">Shift</span>
        <select v-model="saring.shift" :class="isian" @change="terapkan">
          <option value="">Semua shift</option>
          <option v-for="o in opsi.shift" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
        </select>
      </label>
      <div class="text-[12px] text-stone-400 ml-auto">{{ bulanLabel }} · {{ roster.length }} baris</div>
    </div>

    <form v-if="buka" :class="kartu" class="p-5 space-y-3" @submit.prevent="simpan">
      <div class="text-[13.5px] font-bold text-cam-ink">{{ sunting ? 'Ubah jadwal jaga' : 'Jadwal jaga baru' }}</div>
      <div class="grid gap-3 md:grid-cols-3">
        <label><span :class="label">Anggota ERT</span>
          <select v-model="form.anggota_id" :class="isian" @change="pilihAnggota">
            <option value="">Isi nama manual</option>
            <option v-for="a in opsi.anggota" :key="a.nilai" :value="Number(a.nilai)">{{ a.label }}</option>
          </select>
        </label>
        <label><span :class="label">Nama</span>
          <input v-model="form.nama" :class="isian" maxlength="150">
          <span v-if="form.errors.nama" class="block text-[11px] text-red-600 mt-1">{{ form.errors.nama }}</span>
        </label>
        <label><span :class="label">Telepon</span>
          <input v-model="form.telepon" :class="isian" maxlength="30" inputmode="tel">
        </label>
        <label><span :class="label">Posisi</span>
          <select v-model="form.posisi" :class="isian">
            <option v-for="o in opsi.posisi" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Shift</span>
          <select v-model="form.shift" :class="isian">
            <option v-for="o in opsi.shift" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Perusahaan</span>
          <select v-model="form.mitra_id" :class="isian">
            <option value="">Perusahaan sendiri</option>
            <option v-for="o in opsi.mitra" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Mulai</span>
          <input v-model="form.mulai" type="date" :class="isian" required>
        </label>
        <label><span :class="label">Selesai</span>
          <input v-model="form.selesai" type="date" :class="isian" required>
          <span v-if="form.errors.selesai" class="block text-[11px] text-red-600 mt-1">{{ form.errors.selesai }}</span>
        </label>
        <label><span :class="label">Zona jaga</span>
          <select v-model="form.zona_id" :class="isian">
            <option value="">Semua zona</option>
            <option v-for="o in opsi.zona" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
          </select>
        </label>
        <label class="md:col-span-3"><span :class="label">Catatan</span>
          <input v-model="form.catatan" :class="isian" maxlength="300">
        </label>
      </div>
      <div class="flex flex-wrap gap-2">
        <button type="submit" :disabled="form.processing" :class="tombolUtama">Simpan</button>
        <button type="button" :class="tombolKecil" @click="buka = false">Batal</button>
      </div>
    </form>

    <section v-for="m in minggu" :key="m.kunci" :class="kartu" class="p-5 space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-[13.5px] font-bold text-cam-ink">Minggu {{ m.label }} <span class="font-normal text-stone-400 text-[12px]">· {{ m.jumlah }} orang</span></h2>
        <button type="button" :class="tombolKecil" @click="salin(m.kunci)">Salin ke minggu berikut</button>
      </div>
      <div class="grid gap-3 lg:grid-cols-3">
        <div v-for="s in m.shift" :key="s.nilai" class="rounded-xl border border-stone-100 p-3">
          <div class="mb-2"><span :class="[chip, nadaShift[s.nilai]]">Shift {{ s.label }}</span></div>
          <ul class="divide-y divide-stone-100">
            <li v-for="r in s.baris" :key="r.id" class="py-2 flex items-start justify-between gap-2">
              <div class="min-w-0">
                <div class="text-[12.5px] font-bold text-cam-ink">{{ r.nama }}</div>
                <div class="text-[11px] text-stone-400">
                  {{ r.labelPosisi }}<template v-if="r.mitra"> · {{ r.mitra }}</template><template v-if="r.zona"> · {{ r.zona }}</template>
                </div>
                <a v-if="r.telepon" :href="'tel:' + r.telepon" class="inline-block py-0.5 text-[11.5px] font-bold text-cam-lime-deep hover:underline">{{ r.telepon }}</a>
                <div v-if="r.mulai !== m.kunci || r.catatan" class="text-[10.5px] text-stone-400">{{ r.rentang }}<template v-if="r.catatan"> · {{ r.catatan }}</template></div>
              </div>
              <div class="flex flex-col gap-1 shrink-0">
                <button type="button" :class="tombolKecil" @click="ubah(r)">Ubah</button>
                <button type="button" :class="tombolHapus" @click="hapus(r)">Hapus</button>
              </div>
            </li>
          </ul>
        </div>
      </div>
    </section>

    <div v-if="!roster.length" class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center text-[13px] text-stone-400">
      Belum ada roster pada {{ bulanLabel }}.
    </div>
  </div>
</template>
