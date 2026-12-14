<script setup lang="ts">
/**
 * Zona operasi dan Pos FAR (First Aid & Rescue).
 *
 * Koridor tambang dibaca per kilometer: tiap zona punya Pos FAR,
 * ambulans yang mencakupnya, dan PIC. Penggeser kilometer menjawab
 * pertanyaan pertama ECC saat laporan masuk: pos mana yang berangkat,
 * siapa yang dihubungi, dan berapa menit ke faskes rujukan.
 *
 * Waktu tempuh tidak diketik. Yang disimpan jarak; menitnya dihitung
 * dari kecepatan rata-rata yang dipilih, sehingga mengganti asumsi
 * kecepatan tidak menuntut mengisi ulang seluruh tabel.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Opsi { nilai: string; label: string }
interface Zona {
  id: number; kode: string; nama: string; km_awal: number; km_akhir: number; pos_far: string | null; cakupan: string | null;
  ambulans: string | null; pic: string | null; telepon: string | null; warna: string; urutan: number; urlUbah: string; urlHapus: string;
}
interface Faskes { id: number; nama: string; jenis: string; telepon: string; rujukan: string | null; labelRujukan: string | null }

const props = defineProps<{
  judul: string;
  subjudul: string;
  zona: Zona[];
  faskes: Faskes[];
  jarak: Record<string, number>;
  kecepatan: number[];
  kriteria: { berat: string[]; ringan: string[] };
  opsi: { warna: Opsi[] };
  tautan: { simpan: string; jarak: string; kontak: string; dasbor: string };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();

const WARNA: Record<string, { pita: string; lembut: string; teks: string }> = {
  emerald: { pita: 'bg-emerald-500', lembut: 'bg-emerald-50 border-emerald-200', teks: 'text-emerald-700' },
  sky:     { pita: 'bg-sky-500',     lembut: 'bg-sky-50 border-sky-200',         teks: 'text-sky-700' },
  amber:   { pita: 'bg-amber-500',   lembut: 'bg-amber-50 border-amber-200',     teks: 'text-amber-700' },
  orange:  { pita: 'bg-orange-500',  lembut: 'bg-orange-50 border-orange-200',   teks: 'text-orange-700' },
  red:     { pita: 'bg-red-500',     lembut: 'bg-red-50 border-red-200',         teks: 'text-red-700' },
  violet:  { pita: 'bg-violet-500',  lembut: 'bg-violet-50 border-violet-200',   teks: 'text-violet-700' },
};
const w = (z: Zona) => WARNA[z.warna] ?? WARNA.emerald;

const kmMin = computed(() => (props.zona.length ? Math.min(...props.zona.map((z) => z.km_awal)) : 0));
const kmMax = computed(() => (props.zona.length ? Math.max(...props.zona.map((z) => z.km_akhir)) : 0));
const rentang = computed(() => Math.max(1, kmMax.value - kmMin.value));
const km = ref(props.zona.length ? Math.round((kmMin.value + kmMax.value) / 2) : 0);
const kec = ref(props.kecepatan.includes(80) ? 80 : props.kecepatan[0] ?? 60);

const zonaKm = computed(() => props.zona.find((z) => km.value >= z.km_awal && km.value <= z.km_akhir) ?? null);

const menit = (km: number) => Math.round((km / kec.value) * 60 * 10) / 10;
const jarakDari = (zid: number, fid: number): number | undefined => props.jarak[`${zid}-${fid}`];

const rujukanKm = computed(() => {
  const z = zonaKm.value;
  if (!z) return [];
  return props.faskes
    .map((f) => ({ f, j: jarakDari(z.id, f.id) }))
    .filter((x): x is { f: Faskes; j: number } => x.j !== undefined)
    .sort((a, b) => a.j - b.j)
    .map(({ f, j }) => ({ ...f, jarak: j, menit: menit(j) }));
});

const faskesBerat = computed(() => props.faskes.filter((f) => f.rujukan === 'berat' || f.rujukan === 'semua'));
const faskesRingan = computed(() => props.faskes.filter((f) => f.rujukan === 'ringan' || f.rujukan === 'semua'));

/* ── simpan jarak satu sel ── */
function simpanJarak(z: Zona, f: Faskes, e: Event) {
  const teks = (e.target as HTMLInputElement).value.trim().replace(',', '.');
  const lama = jarakDari(z.id, f.id);
  const baru = teks === '' ? null : Number(teks);
  if (baru !== null && !Number.isFinite(baru)) return;
  if ((baru ?? undefined) === lama) return;
  router.post(props.tautan.jarak, { zona_id: z.id, kontak_id: f.id, jarak_km: baru }, { preserveScroll: true, preserveState: true });
}

/* ── formulir zona ── */
const kosong = () => ({
  kode: '', nama: '', km_awal: '' as number | '', km_akhir: '' as number | '', pos_far: '', cakupan: '', ambulans: '',
  pic: '', telepon: '', warna: 'emerald', urutan: 0 as number,
});
const form = useForm(kosong());
const sunting = ref<Zona | null>(null);
const buka = ref(false);

function baru() {
  sunting.value = null;
  Object.assign(form, kosong(), { km_awal: props.zona.length ? kmMax.value + 1 : 0, urutan: props.zona.length });
  form.clearErrors();
  buka.value = true;
}
function ubah(z: Zona) {
  sunting.value = z;
  Object.assign(form, {
    kode: z.kode, nama: z.nama, km_awal: z.km_awal, km_akhir: z.km_akhir, pos_far: z.pos_far ?? '', cakupan: z.cakupan ?? '',
    ambulans: z.ambulans ?? '', pic: z.pic ?? '', telepon: z.telepon ?? '', warna: z.warna, urutan: z.urutan,
  });
  form.clearErrors();
  buka.value = true;
}
function simpan() {
  const selesai = { preserveScroll: true, onSuccess: () => { buka.value = false; } };
  if (sunting.value) form.put(sunting.value.urlUbah, selesai);
  else form.post(props.tautan.simpan, selesai);
}
async function hapus(z: Zona) {
  if (!(await tanya({ judul: 'Hapus zona?', pesan: `${z.kode} · ${z.nama} beserta data jaraknya akan dihapus.`, labelAksi: 'Hapus', nada: 'bahaya' }))) return;
  router.delete(z.urlHapus, { preserveScroll: true });
}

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
      <div class="flex flex-wrap gap-2">
        <Link :href="tautan.kontak" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50">Kelola faskes di Kontak</Link>
        <button type="button" :class="tombolUtama" @click="baru">+ Zona</button>
      </div>
    </div>

    <form v-if="buka" :class="kartu" class="p-5 space-y-3" @submit.prevent="simpan">
      <div class="text-[13.5px] font-bold text-cam-ink">{{ sunting ? 'Ubah zona' : 'Zona baru' }}</div>
      <div class="grid gap-3 md:grid-cols-4">
        <label><span :class="label">Kode</span>
          <input v-model="form.kode" :class="isian" required maxlength="20" placeholder="Z1">
          <span v-if="form.errors.kode" class="block text-[11px] text-red-600 mt-1">{{ form.errors.kode }}</span>
        </label>
        <label class="md:col-span-3"><span :class="label">Nama zona</span>
          <input v-model="form.nama" :class="isian" required maxlength="120" placeholder="Zona hilir / pelabuhan">
        </label>
        <label><span :class="label">KM awal</span>
          <input v-model="form.km_awal" type="number" step="0.1" min="0" :class="isian" required>
          <span v-if="form.errors.km_awal" class="block text-[11px] text-red-600 mt-1">{{ form.errors.km_awal }}</span>
        </label>
        <label><span :class="label">KM akhir</span>
          <input v-model="form.km_akhir" type="number" step="0.1" min="0" :class="isian" required>
          <span v-if="form.errors.km_akhir" class="block text-[11px] text-red-600 mt-1">{{ form.errors.km_akhir }}</span>
        </label>
        <label><span :class="label">Warna</span>
          <select v-model="form.warna" :class="isian">
            <option v-for="o in opsi.warna" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Urutan</span>
          <input v-model.number="form.urutan" type="number" min="0" max="999" :class="isian">
        </label>
        <label class="md:col-span-2"><span :class="label">Pos FAR</span>
          <input v-model="form.pos_far" :class="isian" maxlength="160" placeholder="Pos FAR KM 5">
        </label>
        <label class="md:col-span-2"><span :class="label">Cakupan area</span>
          <input v-model="form.cakupan" :class="isian" maxlength="300" placeholder="Pelabuhan dan jalan angkut KM 0 sampai 14">
        </label>
        <label class="md:col-span-2"><span :class="label">Ambulans yang mencakup</span>
          <input v-model="form.ambulans" :class="isian" maxlength="300">
        </label>
        <label><span :class="label">PIC zona</span>
          <input v-model="form.pic" :class="isian" maxlength="300">
        </label>
        <label><span :class="label">Telepon PIC</span>
          <input v-model="form.telepon" :class="isian" maxlength="60" inputmode="tel">
        </label>
      </div>
      <div class="flex flex-wrap gap-2">
        <button type="submit" :disabled="form.processing" :class="tombolUtama">Simpan</button>
        <button type="button" :class="tombolKecil" @click="buka = false">Batal</button>
      </div>
    </form>

    <template v-if="zona.length">
      <section :class="kartu" class="p-5 space-y-4">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h2 class="text-[13.5px] font-bold text-cam-ink">Penentu Pos FAR terdekat</h2>
          <span class="text-[11.5px] text-stone-400">Geser ke kilometer lokasi kejadian</span>
        </div>

        <div class="relative">
          <div class="flex h-9 rounded-xl overflow-hidden">
            <div v-for="z in zona" :key="z.id" :class="w(z).pita" class="relative flex items-center justify-center text-white text-[10.5px] font-bold min-w-0"
                 :style="{ width: ((z.km_akhir - z.km_awal) / rentang * 100) + '%' }">
              <span class="truncate px-1">{{ z.kode }}</span>
            </div>
          </div>
          <div class="flex justify-between text-[10.5px] text-stone-400 mt-1"><span>KM {{ kmMin }}</span><span>KM {{ kmMax }}</span></div>
        </div>

        <label class="block"><span :class="label">Lokasi kejadian: KM {{ km }}</span>
          <input v-model.number="km" type="range" :min="kmMin" :max="kmMax" step="1" class="w-full accent-red-600 h-8">
        </label>

        <div v-if="zonaKm" class="grid gap-3 lg:grid-cols-2">
          <div class="rounded-xl border p-4 space-y-1.5" :class="w(zonaKm).lembut">
            <div class="flex items-center gap-2">
              <span :class="chip" class="bg-white/70">{{ zonaKm.kode }}</span>
              <span class="text-[12px] font-bold" :class="w(zonaKm).teks">KM {{ zonaKm.km_awal }} sampai {{ zonaKm.km_akhir }}</span>
            </div>
            <div class="text-[14px] font-bold text-cam-ink">{{ zonaKm.pos_far || zonaKm.nama }}</div>
            <div v-if="zonaKm.cakupan" class="text-[12px] text-stone-600">{{ zonaKm.cakupan }}</div>
            <div v-if="zonaKm.ambulans" class="text-[12px] text-stone-600"><b>Ambulans:</b> {{ zonaKm.ambulans }}</div>
            <div v-if="zonaKm.pic" class="text-[12px] text-stone-600"><b>PIC:</b> {{ zonaKm.pic }}</div>
            <a v-if="zonaKm.telepon" :href="'tel:' + zonaKm.telepon" class="inline-block py-1 text-[13px] font-bold text-cam-lime-deep hover:underline">{{ zonaKm.telepon }}</a>
          </div>
          <div class="rounded-xl border border-stone-100 p-4">
            <div class="text-[12px] font-bold text-stone-500 mb-2">Faskes rujukan dari zona ini · {{ kec }} km/jam</div>
            <ul v-if="rujukanKm.length" class="divide-y divide-stone-100">
              <li v-for="r in rujukanKm" :key="r.id" class="py-2 flex items-center justify-between gap-3">
                <div class="min-w-0">
                  <div class="text-[12.5px] font-bold text-cam-ink">{{ r.nama }}</div>
                  <div class="text-[11px] text-stone-400">{{ r.jenis }}<template v-if="r.labelRujukan"> · {{ r.labelRujukan }}</template> · {{ r.jarak }} km</div>
                </div>
                <div class="text-right shrink-0">
                  <div class="stat stat-sm leading-none text-cam-ink">{{ r.menit }}</div>
                  <div class="text-[10.5px] text-stone-400">menit</div>
                </div>
              </li>
            </ul>
            <p v-else class="text-[12px] text-stone-400">Jarak dari zona ini ke faskes belum diisi di matriks di bawah.</p>
          </div>
        </div>
        <p v-else class="text-[12px] text-amber-700">KM {{ km }} tidak masuk zona mana pun. Periksa rentang kilometer zona.</p>
      </section>

      <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
        <article v-for="z in zona" :key="z.id" :class="kartu" class="p-4 space-y-1.5">
          <div class="flex items-center gap-2">
            <span class="h-3 w-3 rounded-full" :class="w(z).pita" />
            <span class="text-[12px] font-bold text-stone-500">{{ z.kode }} · KM {{ z.km_awal }} sampai {{ z.km_akhir }}</span>
          </div>
          <div class="text-[13px] font-bold text-cam-ink">{{ z.nama }}</div>
          <div v-if="z.pos_far" class="text-[12px] text-stone-600">{{ z.pos_far }}</div>
          <div v-if="z.ambulans" class="text-[11.5px] text-stone-500">{{ z.ambulans }}</div>
          <div v-if="z.pic" class="text-[11.5px] text-stone-500">PIC {{ z.pic }}</div>
          <div class="flex gap-2 pt-1">
            <button type="button" :class="tombolKecil" @click="ubah(z)">Ubah</button>
            <button type="button" :class="tombolHapus" @click="hapus(z)">Hapus</button>
          </div>
        </article>
      </div>

      <section :class="kartu" class="p-5 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 class="text-[13.5px] font-bold text-cam-ink">Matriks waktu tempuh ke faskes</h2>
            <p class="text-[11.5px] text-stone-400">Isi jarak (km) dari Pos FAR tiap zona. Menit dihitung dari kecepatan rata-rata yang dipilih.</p>
          </div>
          <div class="flex flex-wrap gap-1.5" role="group" aria-label="Kecepatan rata-rata">
            <button v-for="k in kecepatan" :key="k" type="button" class="rounded-lg px-3 py-1.5 text-[11.5px] font-bold border"
                    :class="kec === k ? 'bg-cam-ink text-white border-cam-ink' : 'border-stone-200 text-stone-600 hover:bg-stone-50'" @click="kec = k">{{ k }} km/jam</button>
          </div>
        </div>
        <div v-if="faskes.length" class="overflow-x-auto">
          <table class="w-full text-[12px] min-w-[560px]">
            <thead>
              <tr class="text-left text-stone-400">
                <th class="py-2 pr-3 font-bold">Zona / Pos FAR</th>
                <th v-for="f in faskes" :key="f.id" class="py-2 px-2 font-bold">{{ f.nama }}<div v-if="f.labelRujukan" class="font-normal text-[10.5px]">{{ f.labelRujukan }}</div></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
              <tr v-for="z in zona" :key="z.id">
                <td class="py-2 pr-3">
                  <div class="font-bold text-cam-ink">{{ z.kode }}</div>
                  <div class="text-[11px] text-stone-400">{{ z.pos_far || z.nama }}</div>
                </td>
                <td v-for="f in faskes" :key="f.id" class="py-2 px-2 align-top">
                  <div class="flex items-center gap-1.5">
                    <input :value="jarakDari(z.id, f.id) ?? ''" type="text" inputmode="decimal" class="ring-focus w-20 rounded-lg border border-stone-200 px-2 py-1.5 text-[12px]"
                           :aria-label="`Jarak ${z.kode} ke ${f.nama} dalam km`" @change="simpanJarak(z, f, $event)">
                    <span class="text-[10.5px] text-stone-400">km</span>
                  </div>
                  <div v-if="jarakDari(z.id, f.id) !== undefined" class="mt-1 text-[11.5px] font-bold text-cam-ink">{{ menit(jarakDari(z.id, f.id)!) }} menit</div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-else class="text-[12px] text-stone-400">Belum ada rumah sakit atau klinik di Kontak Darurat.</p>
      </section>
    </template>

    <div v-else class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center text-[13px] text-stone-400">
      Belum ada zona. Bagi koridor operasi per kilometer, lalu tetapkan Pos FAR dan ambulans tiap zona.
    </div>

    <section class="grid gap-3 md:grid-cols-2">
      <div class="rounded-2xl border border-red-200 bg-red-50 p-5">
        <h2 class="text-[13px] font-bold text-red-800">Cedera berat: rumah sakit</h2>
        <ul class="mt-2 list-disc pl-4 space-y-1 text-[12px] text-red-900">
          <li v-for="(k, i) in kriteria.berat" :key="i">{{ k }}</li>
        </ul>
        <p class="mt-2 text-[11.5px] text-red-800">Evakuasi atas persetujuan ERMC atau KTT.<template v-if="faskesBerat.length"> Tujuan: {{ faskesBerat.map((f) => f.nama).join(', ') }}.</template></p>
      </div>
      <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5">
        <h2 class="text-[13px] font-bold text-emerald-800">Cedera ringan: klinik atau Pos FAR</h2>
        <ul class="mt-2 list-disc pl-4 space-y-1 text-[12px] text-emerald-900">
          <li v-for="(k, i) in kriteria.ringan" :key="i">{{ k }}</li>
        </ul>
        <p v-if="faskesRingan.length" class="mt-2 text-[11.5px] text-emerald-800">Tujuan: {{ faskesRingan.map((f) => f.nama).join(', ') }}.</p>
      </div>
    </section>
  </div>
</template>
