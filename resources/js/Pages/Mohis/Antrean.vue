<script setup lang="ts">
/*
  Antrean tindak lanjut — temuan yang harus sampai ke meja dokter.

  Tugas dibuat otomatis oleh mesin skor: Review klinis segera, Prioritas
  tinggi, dan Perlu ditinjau, masing-masing dengan tenggat SLA dari
  Pengaturan Modul. Urutannya prioritas lalu tenggat terdekat.

  Batang di bawah tenggat menunjukkan BERAPA BANYAK jatah waktunya yang
  sudah terpakai — bukan sekadar tanggal. Tugas berprioritas tinggi dan
  segera hanya dapat DITUTUP pemegang hak tinjau (dokter perusahaan);
  yang lain tetap dapat menjadwalkannya.
*/
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import Dialog from '../../Components/Dialog.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import { useDialog } from '../../dialog';
import { n } from '../../energi';
import { alamat, PITA_PRIORITAS, sisaWaktu, tglJam } from './bantu';
import './mohis.css';

type Tugas = {
  id: number; prioritas: string; label: string; peringkat: number; jenis: string | null; pemicu: string | null; tenggat: string | null; sisa_jam: number | null;
  status: string; status_label: string; berjalan: boolean; catatan: string | null; dibuat: string | null; selesai_pada: string | null; penutup: string | null;
  tepat: boolean | null; pemeriksaan_id: number | null; boleh_tutup: boolean;
  pekerja: { id: number; kode: string; nama: string; departemen: string | null; jabatan: string | null; kritis: boolean } | null;
};

const props = propHalaman();
const hak = computed<Record<string, boolean>>(() => props.hak ?? {});
const tugas = computed<Tugas[]>(() => props.tugas ?? []);
const ringkas = computed<any[]>(() => props.ringkas ?? []);
const kepatuhan = computed(() => props.kepatuhan ?? { selesai: 0, tepat: 0 });
const sla = computed(() => props.sla ?? {});
const u = (jalur: string) => alamat(jalur, props.perusahaan);
const { dialog, minta, batal, lanjut } = useDialog();

const tab = ref<'berjalan' | 'selesai'>('berjalan');
const prioritas = ref('');
const cari = ref('');
const hanyaLewat = ref(false);

const berjalan = computed(() => tugas.value.filter(t => t.berjalan));
const ditutup = computed(() => tugas.value.filter(t => !t.berjalan));
const tampil = computed(() => {
  const c = cari.value.trim().toLowerCase();

  return (tab.value === 'berjalan' ? berjalan.value : ditutup.value).filter(t => (!prioritas.value || t.prioritas === prioritas.value)
    && (!hanyaLewat.value || (t.sisa_jam !== null && t.sisa_jam < 0))
    && (!c || `${t.pekerja?.kode ?? ''} ${t.pekerja?.nama ?? ''} ${t.pekerja?.departemen ?? ''} ${t.pemicu ?? ''} ${t.jenis ?? ''}`.toLowerCase().includes(c)));
});
const LANGKAH = 50;
const batas = ref(LANGKAH);
watch([tab, prioritas, cari, hanyaLewat], () => { batas.value = LANGKAH; });

function saringUbin(p: string) {
  tab.value = 'berjalan';
  prioritas.value = prioritas.value === p ? '' : p;
}

/** Bagian jatah waktu yang terpakai: dari dibuat sampai tenggat. */
function terpakai(t: Tugas): number | null {
  if (!t.dibuat || !t.tenggat) return null;
  const a = new Date(t.dibuat).getTime();
  const b = new Date(t.tenggat).getTime();
  if (!(b > a)) return null;

  return (Date.now() - a) / (b - a);
}
const nadaSisa = (t: Tugas) => {
  const r = terpakai(t);
  if (t.sisa_jam !== null && t.sisa_jam < 0) return 'lewat';
  if (r !== null && r >= 0.75) return 'mepet';

  return 'aman';
};

const persenTepat = computed(() => (kepatuhan.value.selesai ? (kepatuhan.value.tepat / kepatuhan.value.selesai) * 100 : null));

/* ── aksi ── */
const kirim = (t: Tugas, status: string, catatan: string | null) => router.put(u(`/mohis/antrean/${t.id}`), { status, catatan }, { preserveScroll: true, preserveState: true });

async function jadwalkan(t: Tugas) {
  const c = await minta({ judul: 'Jadwalkan tindak lanjut', pesan: `${t.pekerja?.nama ?? ''} · ${t.label}`, label: 'Catatan jadwal (opsional)',
    jenis: 'panjang', wajib: false, labelAksi: 'Jadwalkan', nilai: t.catatan ?? '' });
  if (c !== null) kirim(t, 'dijadwalkan', c.trim() || null);
}
async function selesai(t: Tugas) {
  const c = await minta({ judul: 'Tandai selesai', pesan: `${t.pekerja?.nama ?? ''} · ${t.label}. Tugas yang ditutup tidak dapat dibuka kembali.`,
    label: 'Ringkasan tindak lanjut (opsional)', jenis: 'panjang', wajib: false, labelAksi: 'Tandai selesai' });
  if (c !== null) kirim(t, 'selesai', c.trim() || null);
}
async function batalkan(t: Tugas) {
  const c = await minta({ judul: 'Batalkan tugas', pesan: `${t.pekerja?.nama ?? ''} · ${t.label}. Alasan pembatalan tercatat di jejak audit.`,
    label: 'Alasan pembatalan', jenis: 'panjang', wajib: true, min: 5, labelAksi: 'Batalkan tugas', nada: 'bahaya' });
  if (c !== null) kirim(t, 'batal', c.trim());
}

const profil = (t: Tugas) => u(`/mohis/pekerja/${t.pekerja?.id}?tujuan=tindak_lanjut${t.pemeriksaan_id ? `&periksa=${t.pemeriksaan_id}` : ''}`);
const PITA_STATUS: Record<string, string> = { terbuka: 'mh-emas', dijadwalkan: 'mh-biru', selesai: 'mh-hijau', batal: 'mh-abu' };
</script>

<template>
  <Head title="MOHIS — Antrean Tindak Lanjut" />
  <div class="mh-hal space-y-4">
    <section class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <p class="mh-kepala-panel">MOHIS · Klinis</p>
        <h1 class="text-[20px] font-black text-cam-ink leading-tight">Antrean Tindak Lanjut</h1>
        <p class="text-[12px] text-stone-500">
          SLA: review segera ≤ {{ sla.urgent }} jam · prioritas tinggi ≤ {{ sla.tinggi }} hari · perlu ditinjau ≤ {{ sla.tinjau }} hari
          <Link v-if="hak.atur" :href="u('/mohis/pengaturan')" class="mh-tautan ml-1">ubah</Link>
        </p>
      </div>
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" kosong="Semua perusahaan" />
    </section>

    <section class="mh-angka">
      <button v-for="r in ringkas" :key="r.prioritas" type="button" :class="{ aktif: prioritas === r.prioritas }" :aria-pressed="prioritas === r.prioritas" @click="saringUbin(r.prioritas)">
        <span class="inline-flex items-center gap-1.5"><i class="mh-titik" :class="PITA_PRIORITAS[r.prioritas]" />{{ r.label }}</span>
        <b class="num">{{ n(r.terbuka, 0) }}</b>
        <small :class="{ 'text-red-700 font-bold': r.lewat > 0 }">{{ r.lewat ? `${r.lewat} lewat tenggat` : 'semua dalam tenggat' }}</small>
      </button>
      <div class="mh-u-hijau">
        <span>Selesai tepat waktu · 30 hari</span>
        <b class="num">{{ persenTepat === null ? '—' : n(persenTepat, 0) + '%' }}</b>
        <small>{{ n(kepatuhan.tepat, 0) }} dari {{ n(kepatuhan.selesai, 0) }} tugas selesai</small>
      </div>
    </section>

    <Kartu :judul="tab === 'berjalan' ? 'Tugas berjalan' : 'Ditutup 30 hari terakhir'" :ket="`${n(tampil.length, 0)} tugas`" ikon="list-checks" warna="amber" rapat>
      <template #aksi>
        <div class="mh-tab" role="tablist" aria-label="Status tugas">
          <button type="button" role="tab" :aria-selected="tab === 'berjalan'" :class="{ aktif: tab === 'berjalan' }" @click="tab = 'berjalan'">Berjalan<span class="jml">{{ berjalan.length }}</span></button>
          <button type="button" role="tab" :aria-selected="tab === 'selesai'" :class="{ aktif: tab === 'selesai' }" @click="tab = 'selesai'">Ditutup<span class="jml">{{ ditutup.length }}</span></button>
        </div>
      </template>

      <div class="flex flex-wrap items-end gap-3 px-5 pb-3">
        <label class="mh-label grow min-w-[200px] max-w-[320px]">Cari
          <input v-model="cari" type="search" class="mh-isian kecil" placeholder="Nama, NRP, departemen, pemicu">
        </label>
        <label class="mh-label">Prioritas
          <select v-model="prioritas" class="mh-isian kecil">
            <option value="">Semua</option>
            <option v-for="r in ringkas" :key="r.prioritas" :value="r.prioritas">{{ r.label }}</option>
            <option value="LOWER_PRIORITY">Prioritas rendah</option>
          </select>
        </label>
        <label v-if="tab === 'berjalan'" class="inline-flex items-center gap-2 text-[12px] font-bold text-stone-600 min-h-[32px]">
          <input v-model="hanyaLewat" type="checkbox" class="rounded">Hanya yang lewat tenggat
        </label>
      </div>

      <ul class="mh-antrean">
        <li v-for="t in tampil.slice(0, batas)" :key="t.id" :class="t.berjalan ? `nada-${nadaSisa(t)}` : ''">
          <div class="mh-antrean-kiri">
            <span class="mh-pita" :class="PITA_PRIORITAS[t.prioritas]">{{ t.label }}</span>
            <span v-if="!t.berjalan" class="mh-pita polos" :class="PITA_STATUS[t.status]">{{ t.status_label }}</span>
            <span v-else-if="t.status === 'dijadwalkan'" class="mh-pita polos mh-biru">Dijadwalkan</span>
          </div>

          <div class="min-w-0">
            <p class="flex flex-wrap items-center gap-x-2">
              <Link v-if="t.pekerja" :href="profil(t)" class="mh-sasaran font-extrabold text-cam-ink hover:underline">{{ t.pekerja.nama }}</Link>
              <span v-if="t.pekerja" class="mh-kode">{{ t.pekerja.kode }}</span>
              <span v-if="t.pekerja?.kritis" class="mh-pita polos mh-ungu">safety-critical</span>
            </p>
            <p class="text-[11.5px] text-stone-500">{{ t.pekerja?.departemen ?? '—' }}<template v-if="t.pekerja?.jabatan"> · {{ t.pekerja.jabatan }}</template></p>
            <p class="text-[12px] text-stone-700 mt-1">{{ t.pemicu ?? t.jenis ?? '—' }}</p>
            <p v-if="t.catatan" class="text-[11.5px] text-stone-500 mt-0.5"><Ikon nama="message-circle" :ukuran="12" class="inline -mt-0.5 mr-1" />{{ t.catatan }}</p>
          </div>

          <div class="mh-antrean-waktu">
            <template v-if="t.berjalan">
              <p class="num font-extrabold" :class="{ 'text-red-700': nadaSisa(t) === 'lewat', 'text-amber-700': nadaSisa(t) === 'mepet' }">{{ sisaWaktu(t.sisa_jam) }}</p>
              <div v-if="terpakai(t) !== null" class="mh-jatah" role="meter" :aria-valuenow="Math.round(Math.min(1.5, terpakai(t)!) * 100)" aria-valuemin="0" aria-valuemax="100"
                   :aria-label="`Jatah waktu terpakai ${Math.round(terpakai(t)! * 100)} persen`">
                <i :style="{ width: Math.min(100, Math.max(2, terpakai(t)! * 100)) + '%' }" />
              </div>
              <p class="text-[10.5px] text-stone-500 num">tenggat {{ tglJam(t.tenggat) }}</p>
            </template>
            <template v-else>
              <p class="text-[11.5px] text-stone-600 num">{{ tglJam(t.selesai_pada) }}</p>
              <p class="text-[10.5px] text-stone-500">{{ t.penutup ?? '—' }}</p>
              <span v-if="t.tepat === true" class="mh-pita polos mh-hijau mt-1">tepat waktu</span>
              <span v-else-if="t.tepat === false" class="mh-pita polos mh-merah mt-1">terlambat</span>
            </template>
          </div>

          <div v-if="t.berjalan" class="mh-antrean-aksi">
            <button v-if="t.status !== 'dijadwalkan'" type="button" class="eq-btn-mini" @click="jadwalkan(t)">Jadwalkan</button>
            <template v-if="t.boleh_tutup">
              <button type="button" class="eq-btn-setuju" @click="selesai(t)">Selesai</button>
              <button type="button" class="eq-btn-mini bahaya" @click="batalkan(t)">Batalkan</button>
            </template>
            <span v-else class="mh-pita polos mh-abu" title="Review prioritas tinggi dan segera hanya ditutup dokter perusahaan (hak tinjau)">
              <Ikon nama="lock" :ukuran="11" />ditutup dokter
            </span>
          </div>
        </li>
        <li v-if="!tampil.length" class="mh-kosong">
          {{ tab === 'berjalan' ? (berjalan.length ? 'Tidak ada tugas yang cocok dengan penyaring.' : 'Tidak ada tugas berjalan. Semua temuan sudah ditindaklanjuti.') : 'Belum ada tugas yang ditutup dalam 30 hari terakhir.' }}
        </li>
      </ul>
      <div v-if="tampil.length > batas" class="px-5 py-3 border-t border-stone-100 flex items-center justify-between gap-3">
        <span class="text-[11.5px] text-stone-500">Menampilkan {{ batas }} dari {{ tampil.length }}</span>
        <button type="button" class="eq-btn-lain" @click="batas += LANGKAH">Tampilkan lebih banyak</button>
      </div>
    </Kartu>

    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>

<style scoped>
.mh-titik { width: 8px; height: 8px; border-radius: 999px; display: inline-block; background: currentColor; }
/* Kolom dibagi bersama (subgrid): baris yang sudah "Dijadwalkan" punya satu
   tombol lebih sedikit, dan dengan kolom `auto` per baris kolom tenggatnya
   bergeser ke kanan — tenggat tidak lagi sejajar dari baris ke baris. */
.mh-antrean { display: grid; grid-template-columns: 150px minmax(0, 1fr) 170px auto; column-gap: 14px; }
.mh-antrean > li { grid-column: 1 / -1; display: grid; grid-template-columns: subgrid; align-items: start; padding: 13px 20px; border-top: 1px solid #F1F0EE; border-left: 3px solid transparent; }
.mh-antrean > li.nada-lewat { border-left-color: #D92D20; background: #FFFBFA; }
.mh-antrean > li.nada-mepet { border-left-color: #D97706; }
.mh-antrean-kiri { display: flex; flex-direction: column; align-items: flex-start; gap: 5px; }
.mh-antrean-waktu { display: flex; flex-direction: column; gap: 3px; align-items: flex-start; }
.mh-antrean-aksi { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 6px; align-items: center; }
.mh-jatah { width: 100%; height: 6px; border-radius: 999px; background: #EEECEA; overflow: hidden; }
.mh-jatah i { display: block; height: 100%; border-radius: 999px; background: #13806B; }
.nada-mepet .mh-jatah i { background: #D97706; }
.nada-lewat .mh-jatah i { background: #D92D20; }
@media (max-width: 900px) {
  .mh-antrean { display: block; }
  .mh-antrean > li { grid-template-columns: minmax(0, 1fr); gap: 8px; }
  .mh-antrean-kiri { flex-direction: row; flex-wrap: wrap; }
  .mh-antrean-aksi { justify-content: flex-start; }
}
:root[data-tema="gelap"] .mh-antrean > li { border-top-color: #243035; }
:root[data-tema="gelap"] .mh-antrean > li.nada-lewat { background: #221A1A; }
:root[data-tema="gelap"] .mh-jatah { background: #26343A; }
</style>
