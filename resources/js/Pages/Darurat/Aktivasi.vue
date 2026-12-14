<script setup lang="ts">
/**
 * Aktivasi darurat: membuka keadaan darurat dari laporan ETHANE, lalu
 * daftar aktivasi berjalan dan riwayatnya.
 *
 * Formulirnya mengikuti urutan pelapor berbicara di radio: lokasi,
 * kejadian, bahaya, akses, jumlah korban, kebutuhan. Yang wajib hanya
 * judul dan lokasi, sebab laporan pertama hampir selalu belum lengkap;
 * sisanya dilengkapi dari layar ECC.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

interface Opsi { nilai: string; label: string }
interface OpsiSkenario extends Opsi { jenis: string; tingkat: number }
interface Baris {
  id: number; nomor: string; judul: string; simulasi: boolean; jenis: string; tingkat: number; status: string; labelStatus: string;
  lokasi: string; km: number | null; waktu: string; korban: number; respon: string; url: string;
}
interface Ethane { kunci: string; medan: string; judul: string; uraian: string }

const props = defineProps<{
  judul: string;
  subjudul: string;
  f: { tahun: number; status: string; mode: string };
  aktivasi: Baris[];
  ringkas: {
    terbuka: Array<{ id: number; nomor: string; judul: string; tingkat: number; simulasi: boolean; labelStatus: string; status: string; lokasi: string; sejak: string; korban: number; url: string }>;
    tahun: number; jumlah: number; responRata: string | null; triase: Record<string, number>;
  };
  ethane: Ethane[];
  opsi: { jenis: Opsi[]; tingkat: Opsi[]; kanal: Opsi[]; skenario: OpsiSkenario[]; zona: Opsi[] };
  tautan: { daftar: string; simpan: string; dasbor: string; medis: string };
}>();

const buka = ref(props.ringkas.terbuka.length === 0 && props.aktivasi.length === 0);

const form = useForm({
  simulasi: false, judul: '', jenis: 'kecelakaan_unit', skenario_id: '' as number | '', tingkat: 1,
  lokasi: '', km: '' as number | '', zona_id: '' as number | '', kejadian: '', bahaya: '', akses: '',
  jumlah_korban: 0, kebutuhan: '', pelapor: '', kanal: 'radio', komandan: '',
});

function pilihSkenario() {
  const s = props.opsi.skenario.find((x) => Number(x.nilai) === form.skenario_id);
  if (!s) return;
  form.jenis = s.jenis;
  form.tingkat = s.tingkat;
  if (!form.judul) form.judul = s.label.split(' · ').slice(1).join(' · ');
}

function kirim() {
  form.transform((d) => ({
    ...d, skenario_id: d.skenario_id || null, zona_id: d.zona_id || null, km: d.km === '' ? null : d.km,
  })).post(props.tautan.simpan);
}

const saring = reactive({ tahun: String(props.f.tahun), status: props.f.status, mode: props.f.mode });
function terapkan() {
  router.get(props.tautan.daftar, {
    tahun: saring.tahun || undefined, status: saring.status || undefined, mode: saring.mode || undefined,
  }, { preserveScroll: true, preserveState: true, replace: true });
}
const tahunPilihan = computed(() => {
  const kini = new Date().getFullYear();
  return [kini, kini - 1, kini - 2, kini - 3].map(String);
});

const nadaStatus: Record<string, string> = {
  aktif: 'bg-red-100 text-red-700', terkendali: 'bg-amber-100 text-amber-700', ditutup: 'bg-stone-100 text-stone-500',
};
const nadaTriase: Record<string, string> = {
  P1: 'bg-red-600 text-white', P2: 'bg-orange-500 text-white', P3: 'bg-amber-400 text-amber-950', P4: 'bg-emerald-500 text-white',
};
const urutTriase = ['P1', 'P2', 'P3', 'P4'];

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100';
const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[12.5px] transition';
const chip = 'text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded';
const tombolUtama = 'rounded-xl bg-red-600 px-4 py-2.5 text-[12.5px] font-bold text-white hover:bg-red-700 disabled:opacity-60';
</script>

<template>
  <Head :title="judul" />

  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap gap-3">
        <Link :href="tautan.dasbor" class="text-[12px] font-bold text-stone-500 hover:underline">Kembali ke dasbor</Link>
        <Link :href="tautan.medis" class="text-[12px] font-bold text-stone-500 hover:underline">Panduan medis</Link>
      </div>
      <button type="button" :class="tombolUtama" @click="buka = !buka">{{ buka ? 'Tutup formulir' : 'Aktifkan keadaan darurat' }}</button>
    </div>

    <section v-if="ringkas.terbuka.length" class="rounded-2xl p-5 text-white shadow-card" style="background: linear-gradient(135deg, #7f1d1d, #b91c1c 55%, #ea580c)">
      <h2 class="text-[15px] font-bold">Keadaan darurat berjalan</h2>
      <div class="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
        <Link v-for="t in ringkas.terbuka" :key="t.id" :href="t.url" class="block rounded-xl bg-white/10 border border-white/15 px-3.5 py-2.5 hover:bg-white/20">
          <div class="flex flex-wrap items-center gap-1.5">
            <span :class="chip" class="bg-white/20 text-white">{{ t.nomor }}</span>
            <span :class="chip" class="bg-white/10 text-white/90">{{ t.labelStatus }}</span>
            <span :class="chip" class="bg-white/10 text-white/90">Tingkat {{ t.tingkat }}</span>
            <span v-if="t.simulasi" :class="chip" class="bg-sky-400/30 text-white">Simulasi</span>
          </div>
          <div class="text-[13px] font-bold mt-1">{{ t.judul }}</div>
          <div class="text-[11.5px] text-white/80">{{ t.lokasi }} · sejak {{ t.sejak }} · {{ t.korban }} korban</div>
        </Link>
      </div>
    </section>

    <form v-if="buka" :class="kartu" class="p-5 space-y-4" @submit.prevent="kirim">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="text-[13.5px] font-bold text-cam-ink">Laporan awal ETHANE</div>
        <label class="flex items-center gap-2 text-[12px] font-bold text-stone-600">
          <input v-model="form.simulasi" type="checkbox"> Simulasi atau latihan
        </label>
      </div>

      <div class="grid gap-3 md:grid-cols-3">
        <label class="md:col-span-2"><span :class="label">Judul singkat</span>
          <input v-model="form.judul" :class="isian" maxlength="200" required placeholder="Contoh: Dump truck terguling di jalan angkut">
          <span v-if="form.errors.judul" class="block text-[11px] text-red-600 mt-1">{{ form.errors.judul }}</span>
        </label>
        <label><span :class="label">Dari skenario</span>
          <select v-model="form.skenario_id" :class="isian" @change="pilihSkenario">
            <option value="">Tanpa skenario</option>
            <option v-for="o in opsi.skenario" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Jenis keadaan darurat</span>
          <select v-model="form.jenis" :class="isian">
            <option v-for="o in opsi.jenis" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Tingkat</span>
          <select v-model="form.tingkat" :class="isian">
            <option v-for="o in opsi.tingkat" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
          </select>
        </label>
        <label><span :class="label">Diterima lewat</span>
          <select v-model="form.kanal" :class="isian">
            <option v-for="o in opsi.kanal" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
        </label>
      </div>

      <div class="grid gap-3 md:grid-cols-2">
        <div class="rounded-xl border border-red-100 bg-red-50/40 p-3 space-y-3">
          <label class="block"><span :class="label">E · Lokasi persis</span>
            <input v-model="form.lokasi" :class="isian" maxlength="200" required placeholder="Area, patok, grid">
            <span v-if="form.errors.lokasi" class="block text-[11px] text-red-600 mt-1">{{ form.errors.lokasi }}</span>
          </label>
          <div class="grid grid-cols-2 gap-3">
            <label><span :class="label">Kilometer</span>
              <input v-model="form.km" type="number" step="0.1" min="0" :class="isian" placeholder="Opsional">
            </label>
            <label><span :class="label">Zona</span>
              <select v-model="form.zona_id" :class="isian">
                <option value="">Dari kilometer</option>
                <option v-for="o in opsi.zona" :key="o.nilai" :value="Number(o.nilai)">{{ o.label }}</option>
              </select>
            </label>
          </div>
          <label class="block"><span :class="label">T · Jenis kejadian</span>
            <input v-model="form.kejadian" :class="isian" maxlength="300">
          </label>
          <label class="block"><span :class="label">H · Bahaya yang masih aktif</span>
            <textarea v-model="form.bahaya" :class="isian" rows="2" maxlength="2000"></textarea>
          </label>
        </div>
        <div class="rounded-xl border border-red-100 bg-red-50/40 p-3 space-y-3">
          <label class="block"><span :class="label">A · Akses masuk</span>
            <input v-model="form.akses" :class="isian" maxlength="300">
          </label>
          <label class="block"><span :class="label">N · Jumlah korban</span>
            <input v-model.number="form.jumlah_korban" type="number" min="0" max="999" :class="isian">
          </label>
          <label class="block"><span :class="label">E · Kebutuhan darurat</span>
            <input v-model="form.kebutuhan" :class="isian" maxlength="300" placeholder="AED, oksigen, spinal board, APAR">
          </label>
          <div class="grid grid-cols-2 gap-3">
            <label><span :class="label">Pelapor</span>
              <input v-model="form.pelapor" :class="isian" maxlength="150">
            </label>
            <label><span :class="label">Komandan lapangan</span>
              <input v-model="form.komandan" :class="isian" maxlength="150">
            </label>
          </div>
        </div>
      </div>

      <details class="text-[12px] text-stone-500">
        <summary class="cursor-pointer font-bold">Arti tiap huruf ETHANE</summary>
        <ul class="mt-2 grid gap-1 md:grid-cols-2">
          <li v-for="(e, i) in ethane" :key="i"><b class="text-red-700">{{ e.kunci }}</b> · {{ e.judul }}: {{ e.uraian }}</li>
        </ul>
      </details>

      <div class="flex justify-end">
        <button type="submit" :class="tombolUtama" :disabled="form.processing">Buka aktivasi dan masuk layar ECC</button>
      </div>
    </form>

    <div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
      <div :class="kartu" class="p-4">
        <div class="text-[11px] font-bold text-stone-400">Aktivasi nyata {{ ringkas.tahun }}</div>
        <div class="text-[22px] font-extrabold text-cam-ink">{{ ringkas.jumlah }}</div>
      </div>
      <div :class="kartu" class="p-4">
        <div class="text-[11px] font-bold text-stone-400">Rata-rata waktu respon</div>
        <div class="text-[22px] font-extrabold text-cam-ink">{{ ringkas.responRata ?? '—' }}</div>
      </div>
      <div :class="kartu" class="p-4 col-span-2">
        <div class="text-[11px] font-bold text-stone-400 mb-2">Korban per triase {{ ringkas.tahun }}</div>
        <div class="flex flex-wrap gap-2">
          <span v-for="k in urutTriase" :key="k" :class="[chip, nadaTriase[k]]" class="text-[11px]">{{ k }} · {{ ringkas.triase[k] ?? 0 }}</span>
        </div>
      </div>
    </div>

    <div :class="kartu" class="p-4 flex flex-wrap items-end gap-3">
      <label class="min-w-[110px]"><span :class="label">Tahun</span>
        <select v-model="saring.tahun" :class="isian" @change="terapkan">
          <option v-for="t in tahunPilihan" :key="t" :value="t">{{ t }}</option>
        </select>
      </label>
      <label class="min-w-[150px]"><span :class="label">Status</span>
        <select v-model="saring.status" :class="isian" @change="terapkan">
          <option value="">Semua status</option>
          <option value="aktif">Aktif</option>
          <option value="terkendali">Terkendali</option>
          <option value="ditutup">Ditutup</option>
        </select>
      </label>
      <label class="min-w-[150px]"><span :class="label">Jenis</span>
        <select v-model="saring.mode" :class="isian" @change="terapkan">
          <option value="">Nyata dan simulasi</option>
          <option value="nyata">Hanya nyata</option>
          <option value="simulasi">Hanya simulasi</option>
        </select>
      </label>
      <div class="text-[12px] text-stone-400 ml-auto">{{ aktivasi.length }} aktivasi</div>
    </div>

    <div v-if="aktivasi.length" :class="kartu" class="overflow-hidden">
      <ul class="divide-y divide-stone-100">
        <li v-for="a in aktivasi" :key="a.id">
          <Link :href="a.url" class="flex flex-wrap items-center gap-3 px-4 py-3 hover:bg-stone-50">
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-1.5">
                <span class="text-[11.5px] font-bold text-stone-400">{{ a.nomor }}</span>
                <span :class="[chip, nadaStatus[a.status]]">{{ a.labelStatus }}</span>
                <span :class="chip" class="bg-stone-100 text-stone-600">Tingkat {{ a.tingkat }}</span>
                <span v-if="a.simulasi" :class="chip" class="bg-sky-100 text-sky-700">Simulasi</span>
              </div>
              <div class="text-[13px] font-bold text-cam-ink mt-0.5">{{ a.judul }}</div>
              <div class="text-[11.5px] text-stone-400">{{ a.jenis }} · {{ a.lokasi }}<template v-if="a.km !== null"> · KM {{ a.km }}</template></div>
            </div>
            <div class="text-right text-[11.5px] text-stone-500">
              <div>{{ a.waktu }}</div>
              <div>{{ a.korban }} korban · respon {{ a.respon }}</div>
            </div>
          </Link>
        </li>
      </ul>
    </div>
    <div v-else class="bg-white rounded-2xl border border-dashed border-stone-200 p-10 text-center text-[13px] text-stone-400">
      Tidak ada aktivasi pada saringan ini.
    </div>
  </div>
</template>
