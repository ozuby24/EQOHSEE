<script setup lang="ts">
/*
  Kohort pekerja — daftar kerja tenaga kesehatan.

  Satu baris per pekerja: status MCU terhadap interval, kategori RAHMA
  pemeriksaan terakhir, prioritas, tugas tindak lanjut yang berjalan,
  dan keputusan kelayakan aktif. Ubin di atas tabel adalah PENYARING:
  klik "MCU lewat jatuh tempo" dan tabelnya menyisakan pekerja itu saja.

  Seluruh penyaringan terjadi di peramban — daftarnya sudah dibatasi
  server pada perusahaan aktif dan hak klinis.
*/
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import { n, tgl } from '../../energi';
import { alamat, KATEGORI_RAHMA, PITA_KELAYAKAN, PITA_PRIORITAS, PITA_RAHMA } from './bantu';
import './mohis.css';

type Pekerja = {
  id: number; kode: string; nama: string; jk: string | null; departemen: string | null; site: string | null; jabatan: string | null; seg: string | null;
  kritis: boolean; status: string; periksa_n: number; periksa_akhir: string | null; jatuh_tempo: string | null; mcu: 'belum' | 'lewat' | 'segera' | 'berlaku';
  rahma: string | null; rahma_status: string | null; prioritas: string | null; tugas: number; tugas_prioritas: string | null; tugas_lewat: number;
  kelayakan: string | null; kelayakan_kedaluwarsa: boolean;
};

const props = propHalaman();
const hak = computed<Record<string, boolean>>(() => props.hak ?? {});
const semua = computed<Pekerja[]>(() => props.pekerja ?? []);
const setelan = computed(() => props.setelan ?? { interval: 12, pengingat: 30 });
const labelPrioritas = computed<Record<string, string>>(() => props.labelPrioritas ?? {});
const labelKelayakan = computed<Record<string, string>>(() => props.labelKelayakan ?? {});
const u = (jalur: string) => alamat(jalur, props.perusahaan);

const MCU: Record<string, { label: string; pita: string }> = {
  belum: { label: 'Belum pernah MCU', pita: 'mh-abu' },
  lewat: { label: 'Lewat jatuh tempo', pita: 'mh-merah' },
  segera: { label: 'Segera jatuh tempo', pita: 'mh-emas' },
  berlaku: { label: 'Berlaku', pita: 'mh-hijau' },
};
const URUT_PRIORITAS = ['URGENT_CLINICAL_REVIEW', 'HIGH_PRIORITY', 'REVIEW_REQUIRED', 'LOWER_PRIORITY'];

/* ── penyaring, diawali dari kueri (tautan dari dasbor) ── */
const q0 = typeof window === 'undefined' ? new URLSearchParams() : new URLSearchParams(window.location.search);
const cari = ref('');
const departemen = ref('');
const statusKerja = ref('Aktif');
const rahma = ref(KATEGORI_RAHMA.includes(q0.get('rahma') as any) ? (q0.get('rahma') as string) : '');
const mcu = ref(MCU[q0.get('mcu') ?? ''] ? (q0.get('mcu') as string) : '');
type Ubin = '' | 'belum' | 'lewat' | 'segera' | 'tinggi' | 'tugas_lewat' | 'kedaluwarsa' | 'kritis';
const ubin = ref<Ubin>('');

const daftarDepartemen = computed(() => [...new Set(semua.value.map(p => p.departemen).filter(Boolean) as string[])].sort((a, b) => a.localeCompare(b, 'id')));

const dasar = computed(() => semua.value.filter(p => !statusKerja.value || p.status === statusKerja.value));
const hitung = computed(() => {
  const d = dasar.value;

  return {
    semua: d.length,
    belum: d.filter(p => p.mcu === 'belum').length,
    lewat: d.filter(p => p.mcu === 'lewat').length,
    segera: d.filter(p => p.mcu === 'segera').length,
    tinggi: d.filter(p => p.rahma === 'High' || p.rahma === 'Critical').length,
    tugas_lewat: d.filter(p => p.tugas_lewat > 0).length,
    kedaluwarsa: d.filter(p => p.kelayakan_kedaluwarsa).length,
    kritis: d.filter(p => p.kritis).length,
  };
});

function cocokUbin(p: Pekerja): boolean {
  switch (ubin.value) {
    case 'belum': case 'lewat': case 'segera': return p.mcu === ubin.value;
    case 'tinggi': return p.rahma === 'High' || p.rahma === 'Critical';
    case 'tugas_lewat': return p.tugas_lewat > 0;
    case 'kedaluwarsa': return p.kelayakan_kedaluwarsa;
    case 'kritis': return p.kritis;
    default: return true;
  }
}

/* ── urutan ── */
type Kolom = 'nama' | 'departemen' | 'mcu' | 'rahma' | 'prioritas' | 'tugas' | 'kelayakan';
const urut = ref<Kolom>('prioritas');
const turun = ref(true);
function aturUrut(k: Kolom) {
  if (urut.value === k) turun.value = !turun.value;
  else { urut.value = k; turun.value = !['nama', 'departemen'].includes(k); }
}
const bobotMcu: Record<string, number> = { lewat: 3, belum: 2, segera: 1, berlaku: 0 };
const bobotPrioritas = (p: string | null) => (p ? 4 - URUT_PRIORITAS.indexOf(p) : 0);
const bobotKelayakan: Record<string, number> = { unfit: 4, temporarily_unfit: 3, fit_with_restrictions: 2, fit: 1 };

function nilaiUrut(p: Pekerja): number | string {
  switch (urut.value) {
    case 'nama': return p.nama.toLowerCase();
    case 'departemen': return `${p.departemen ?? ''} ${p.nama}`.toLowerCase();
    // Keadaan dulu (lewat → belum → segera → berlaku), lalu jatuh tempo terlama di depan.
    case 'mcu': return bobotMcu[p.mcu] * 1e9 - (p.jatuh_tempo ? Number(p.jatuh_tempo.replace(/-/g, '')) : 0);
    case 'rahma': return p.rahma ? KATEGORI_RAHMA.indexOf(p.rahma as any) + 1 : 0;
    case 'prioritas': return bobotPrioritas(p.prioritas) * 100 + bobotPrioritas(p.tugas_prioritas) * 10 + Math.min(9, p.tugas_lewat);
    case 'tugas': return p.tugas_lewat * 1000 + p.tugas;
    case 'kelayakan': return (p.kelayakan_kedaluwarsa ? 10 : 0) + (p.kelayakan ? bobotKelayakan[p.kelayakan] ?? 0 : 0);
  }
}

const tersaring = computed(() => {
  const c = cari.value.trim().toLowerCase();
  const arah = turun.value ? -1 : 1;

  return dasar.value
    .filter(p => cocokUbin(p)
      && (!departemen.value || p.departemen === departemen.value)
      && (!rahma.value || p.rahma === rahma.value)
      && (!mcu.value || p.mcu === mcu.value)
      && (!c || `${p.kode} ${p.nama} ${p.jabatan ?? ''} ${p.departemen ?? ''} ${p.seg ?? ''}`.toLowerCase().includes(c)))
    .slice()
    .sort((a, b) => {
      const va = nilaiUrut(a);
      const vb = nilaiUrut(b);
      const beda = typeof va === 'string' ? va.localeCompare(vb as string, 'id') : (va as number) - (vb as number);

      return arah * beda || a.nama.localeCompare(b.nama, 'id');
    });
});

const LANGKAH = 60;
const batas = ref(LANGKAH);
watch([cari, departemen, statusKerja, rahma, mcu, ubin, urut, turun], () => { batas.value = LANGKAH; });
const tampil = computed(() => tersaring.value.slice(0, batas.value));

const adaSaring = computed(() => !!(cari.value || departemen.value || rahma.value || mcu.value || ubin.value || statusKerja.value !== 'Aktif'));
function bersihkan() {
  cari.value = ''; departemen.value = ''; rahma.value = ''; mcu.value = ''; ubin.value = ''; statusKerja.value = 'Aktif';
}

function buka(p: Pekerja) {
  router.visit(u(`/mohis/pekerja/${p.id}`));
}

const UBIN: { k: Ubin; label: string; ket: string; warna: string }[] = [
  { k: '', warna: 'toska', label: 'Semua pekerja', ket: 'sesuai status kerja terpilih' },
  { k: 'lewat', warna: 'merah', label: 'MCU lewat jatuh tempo', ket: '' },
  { k: 'belum', warna: 'amber', label: 'Belum pernah MCU', ket: 'tanpa pemeriksaan tercatat' },
  { k: 'segera', warna: 'langit', label: 'Segera jatuh tempo', ket: '' },
  { k: 'tinggi', warna: 'oranye', label: 'RAHMA High & Critical', ket: 'pemeriksaan terakhir' },
  { k: 'tugas_lewat', warna: 'mawar', label: 'Tugas lewat tenggat', ket: 'tindak lanjut berjalan' },
  { k: 'kedaluwarsa', warna: 'ungu', label: 'Kelayakan kedaluwarsa', ket: 'perlu keputusan baru' },
  { k: 'kritis', warna: 'biru', label: 'Safety-critical', ket: 'operator & pengemudi' },
];
const ketUbin = (k: Ubin, ket: string) => (k === 'lewat' ? `interval ${setelan.value.interval} bulan`
  : k === 'segera' ? `≤ ${setelan.value.pengingat} hari lagi` : ket);
</script>

<template>
  <Head title="MOHIS — Kohort Pekerja" />
  <div class="mh-hal space-y-4">
    <section class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <p class="mh-kepala-panel">MOHIS · Pantau</p>
        <h1 class="text-[20px] font-black text-cam-ink leading-tight">Kohort Pekerja</h1>
        <p class="text-[12px] text-stone-500">Status MCU, kategori risiko, tugas tindak lanjut, dan kelayakan kerja setiap pekerja.</p>
      </div>
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" kosong="Semua perusahaan" />
    </section>

    <section class="mh-angka" aria-label="Saring cepat">
      <button v-for="b in UBIN" :key="b.k" type="button" :class="['mh-u-' + b.warna, { aktif: ubin === b.k }]" :aria-pressed="ubin === b.k" @click="ubin = ubin === b.k && b.k !== '' ? '' : b.k">
        <span>{{ b.label }}</span>
        <b class="num" :class="{ 'text-red-700': ['lewat', 'tugas_lewat', 'kedaluwarsa'].includes(b.k) && hitung[b.k || 'semua'] > 0 }">{{ n(hitung[b.k || 'semua'], 0) }}</b>
        <small>{{ ketUbin(b.k, b.ket) }}</small>
      </button>
    </section>

    <Kartu judul="Daftar pekerja" :ket="`${n(tersaring.length, 0)} dari ${n(dasar.length, 0)} pekerja`" ikon="users" warna="toska" rapat>
      <template #aksi>
        <div class="flex flex-wrap gap-2">
          <Link v-if="hak.periksa" :href="u('/mohis/pemeriksaan/baru')" class="eq-btn-utama inline-flex items-center gap-2"><Ikon nama="stethoscope" :ukuran="15" />Input pemeriksaan</Link>
          <Link v-if="hak.tambah" :href="u('/mohis/pekerja')" class="eq-btn-lain">Data pekerja</Link>
        </div>
      </template>

      <div class="flex flex-wrap items-end gap-3 px-5 pb-3">
        <label class="mh-label grow min-w-[200px] max-w-[320px]">Cari
          <input v-model="cari" type="search" class="mh-isian kecil" placeholder="Nama, NRP, jabatan, SEG">
        </label>
        <label class="mh-label">Departemen
          <select v-model="departemen" class="mh-isian kecil min-w-[150px]">
            <option value="">Semua</option>
            <option v-for="x in daftarDepartemen" :key="x" :value="x">{{ x }}</option>
          </select>
        </label>
        <label class="mh-label">RAHMA
          <select v-model="rahma" class="mh-isian kecil">
            <option value="">Semua</option>
            <option v-for="k in KATEGORI_RAHMA" :key="k" :value="k">{{ k }}</option>
          </select>
        </label>
        <label class="mh-label">Status MCU
          <select v-model="mcu" class="mh-isian kecil">
            <option value="">Semua</option>
            <option v-for="(m, k) in MCU" :key="k" :value="k">{{ m.label }}</option>
          </select>
        </label>
        <label class="mh-label">Status kerja
          <select v-model="statusKerja" class="mh-isian kecil">
            <option value="Aktif">Aktif</option>
            <option value="Nonaktif">Nonaktif</option>
            <option value="Purna Kerja">Purna Kerja</option>
            <option value="">Semua</option>
          </select>
        </label>
        <button v-if="adaSaring" type="button" class="eq-btn-mini" @click="bersihkan">Hapus penyaring</button>
      </div>

      <div class="overflow-x-auto">
        <table class="mh-tabel">
          <thead>
            <tr>
              <th v-for="k in ([['nama', 'Pekerja'], ['departemen', 'Departemen'], ['mcu', 'MCU'], ['rahma', 'RAHMA'], ['prioritas', 'Prioritas'], ['tugas', 'Tugas'], ['kelayakan', 'Kelayakan']] as [Kolom, string][])"
                  :key="k[0]" :aria-sort="urut === k[0] ? (turun ? 'descending' : 'ascending') : 'none'">
                <button type="button" @click="aturUrut(k[0])">{{ k[1] }}<span class="text-[8px]" :class="urut === k[0] ? 'opacity-100' : 'opacity-30'">{{ urut === k[0] && !turun ? '▲' : '▼' }}</span></button>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in tampil" :key="p.id" class="cursor-pointer" tabindex="0" @click="buka(p)" @keydown.enter="buka(p)">
              <td>
                <Link :href="u(`/mohis/pekerja/${p.id}`)" class="mh-sasaran font-extrabold text-cam-ink hover:underline" @click.stop>{{ p.nama }}</Link>
                <p class="text-[11px] text-stone-500"><span class="mh-kode">{{ p.kode }}</span> · {{ p.jk ?? '—' }}<template v-if="p.kritis"> · <span class="mh-pita polos mh-ungu">safety-critical</span></template></p>
              </td>
              <td>
                <p class="font-semibold">{{ p.departemen ?? '—' }}</p>
                <p class="text-[11px] text-stone-500">{{ p.jabatan ?? '—' }}<template v-if="p.seg"> · SEG {{ p.seg }}</template></p>
              </td>
              <td>
                <span class="mh-pita" :class="MCU[p.mcu].pita">{{ MCU[p.mcu].label }}</span>
                <!-- Dua baris: sebaris (nowrap, .num) membuat kolom ini 200 px dan tabelnya ditumpuk di desktop. -->
                <template v-if="p.periksa_akhir">
                  <p class="text-[11px] text-stone-500 mt-0.5 num">{{ tgl(p.periksa_akhir) }}</p>
                  <p class="text-[11px] text-stone-500 num">tempo {{ tgl(p.jatuh_tempo) }}</p>
                </template>
                <p v-else class="text-[11px] text-stone-500 mt-0.5">—</p>
              </td>
              <td>
                <span v-if="p.rahma" class="mh-pita" :class="PITA_RAHMA[p.rahma]">{{ p.rahma }}</span>
                <span v-else-if="p.rahma_status" class="mh-pita mh-abu" title="Data belum lengkap atau di luar rentang">Belum terskor</span>
                <span v-else class="text-stone-400">—</span>
              </td>
              <td>
                <span v-if="p.prioritas" class="mh-pita" :class="PITA_PRIORITAS[p.prioritas]">{{ labelPrioritas[p.prioritas] ?? p.prioritas }}</span>
                <span v-else class="text-stone-400">—</span>
              </td>
              <td class="num">
                <template v-if="p.tugas">
                  <b>{{ p.tugas }}</b> berjalan
                  <p v-if="p.tugas_lewat" class="text-[11px] font-bold text-red-700">{{ p.tugas_lewat }} lewat tenggat</p>
                  <p v-else-if="p.tugas_prioritas" class="text-[11px] text-stone-500">{{ labelPrioritas[p.tugas_prioritas] ?? '' }}</p>
                </template>
                <span v-else class="text-stone-400">—</span>
              </td>
              <td>
                <template v-if="p.kelayakan">
                  <span class="mh-pita" :class="PITA_KELAYAKAN[p.kelayakan]">{{ labelKelayakan[p.kelayakan] ?? p.kelayakan }}</span>
                  <p v-if="p.kelayakan_kedaluwarsa" class="text-[11px] font-bold text-red-700 mt-0.5">kedaluwarsa</p>
                </template>
                <span v-else class="text-stone-400">Belum ada</span>
              </td>
            </tr>
            <tr v-if="!tersaring.length">
              <td colspan="7" class="mh-kosong">
                {{ semua.length ? 'Tidak ada pekerja yang cocok dengan penyaring ini.' : 'Belum ada pekerja terdaftar.' }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="tersaring.length > tampil.length" class="px-5 py-3 border-t border-stone-100 flex items-center justify-between gap-3">
        <span class="text-[11.5px] text-stone-500">Menampilkan {{ n(tampil.length, 0) }} dari {{ n(tersaring.length, 0) }}</span>
        <button type="button" class="eq-btn-lain" @click="batas += LANGKAH">Tampilkan {{ Math.min(LANGKAH, tersaring.length - tampil.length) }} lagi</button>
      </div>
    </Kartu>
  </div>
</template>
