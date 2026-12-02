<script setup lang="ts">
/*
  Pipeline penjualan PROPERTIA — papan Kanban sembilan tahap.

  Kartu dipindah dengan tombol panah, bukan seret-lepas: tombol bekerja
  sama baiknya di ponsel marketing di lokasi pameran dan dapat dipakai
  dengan papan ketik. Tombol WhatsApp membuka wa.me dengan pesan dari
  Template WhatsApp yang penandanya sudah diganti.
*/
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';
import { rp, tgl } from '../../energi';

const props = propHalaman();
const app = computed(() => props.aplikasi);
const izin = computed(() => props.izin ?? {});
const tahap = computed<string[]>(() => props.tahap ?? []);
const cari = ref('');
const marketing = ref('');
const sibuk = ref<number | null>(null);
const { dialog, minta, batal, lanjut } = useDialog();

const daftarMarketing = computed(() => [...new Set((props.lead ?? []).map((l: any) => l.marketing).filter(Boolean))].sort() as string[]);
const tersaring = computed(() => (props.lead ?? []).filter((l: any) =>
  (!marketing.value || l.marketing === marketing.value)
  && (!cari.value || `${l.nama} ${l.telepon ?? ''} ${l.proyek ?? ''} ${l.tipe_minat ?? ''}`.toLowerCase().includes(cari.value.toLowerCase()))));
const kolom = computed(() => tahap.value.map(t => ({ tahap: t, lead: tersaring.value.filter((l: any) => l.tahap === t) })));
const hari = new Date().toISOString().slice(0, 10);

async function pindah(l: any, arah: 1 | -1) {
  const i = tahap.value.indexOf(l.tahap) + arah;
  const ke = tahap.value[i];
  if (!ke) return;
  let alasan: string | null = null;
  if (ke === 'Batal') {
    alasan = await minta({ judul: `${l.nama} batal?`, label: 'Alasan batal', nilai: '', wajib: true });
    if (alasan === null) return;
  }
  sibuk.value = l.id;
  router.put(`/propertia/pipeline/${l.id}`, { tahap: ke, alasan_batal: alasan }, { preserveScroll: true, onFinish: () => { sibuk.value = null; } });
}

/** Template sesuai tahap: Lead Baru → "Lead Baru", lainnya → "Follow Up", lalu template aktif pertama. */
function pesan(l: any): string | null {
  const t = props.template ?? [];
  const cocok = t.find((x: any) => x.pemicu === (l.tahap === 'Lead Baru' ? 'Lead Baru' : 'Follow Up')) ?? t[0];
  if (!cocok) return null;
  return String(cocok.isi)
    .replaceAll('{nama}', l.nama ?? '')
    .replaceAll('{proyek}', l.proyek ?? '')
    .replaceAll('{unit}', l.tipe_minat ?? '')
    .replaceAll('{marketing}', l.marketing ?? '');
}
function wa(l: any): string | null {
  if (!l.wa) return null;
  const p = pesan(l);
  return `https://wa.me/${l.wa}${p ? '?text=' + encodeURIComponent(p) : ''}`;
}
</script>

<template>
  <Head title="Pipeline · PROPERTIA" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Penjualan" aktif="_pipeline" :tambahan="props.halaman?.Penjualan ?? []" />
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <Kartu judul="Pipeline penjualan" :ket="`${tersaring.length} lead · ${props.subjudul}`" ikon="workflow" warna="biru">
      <template #aksi>
        <div class="flex flex-wrap items-end gap-2">
          <input v-model="cari" type="search" class="pl-i" placeholder="Cari nama, nomor, proyek" aria-label="Cari lead">
          <select v-if="daftarMarketing.length" v-model="marketing" class="pl-i" aria-label="Marketing">
            <option value="">Semua marketing</option>
            <option v-for="m in daftarMarketing" :key="m" :value="m">{{ m }}</option>
          </select>
          <Link href="/propertia/leads" class="eq-btn-lain">Daftar lead</Link>
        </div>
      </template>

      <div class="pl-papan">
        <section v-for="(k, ki) in kolom" :key="k.tahap" class="pl-kolom" :class="{ batal: k.tahap === 'Batal', akad: k.tahap === 'Akad' }">
          <header class="pl-kepala"><b>{{ k.tahap }}</b><span class="num">{{ k.lead.length }}</span></header>
          <article v-for="l in k.lead" :key="l.id" class="pl-kartu" :class="{ sibuk: sibuk === l.id }">
            <p class="font-bold text-cam-ink text-[13px] leading-snug">{{ l.nama }}</p>
            <p class="text-[11px] text-stone-500">{{ [l.tipe_minat, l.proyek].filter(Boolean).join(' · ') || l.sumber || '—' }}</p>
            <p v-if="l.anggaran" class="text-[11px] text-stone-600 num">Anggaran {{ rp(l.anggaran) }}</p>
            <p class="text-[10.5px] mt-1" :class="l.tindak_lanjut && l.tindak_lanjut <= hari && !['Akad', 'Batal'].includes(l.tahap) ? 'text-red-700 font-bold' : 'text-stone-400'">
              {{ l.tindak_lanjut ? `Tindak lanjut ${tgl(l.tindak_lanjut)}` : `Masuk ${tgl(l.tanggal)}` }}<template v-if="l.marketing"> · {{ l.marketing }}</template>
            </p>
            <footer class="pl-aksi">
              <a v-if="wa(l)" :href="wa(l)!" target="_blank" rel="noopener noreferrer" class="pl-wa" :aria-label="`WhatsApp ${l.nama}`">WA</a>
              <span class="grow" />
              <template v-if="izin.ubah">
                <button type="button" class="pl-geser" :disabled="ki === 0 || sibuk === l.id" :aria-label="`Mundurkan ${l.nama}`" @click="pindah(l, -1)">‹</button>
                <button type="button" class="pl-geser" :disabled="ki === kolom.length - 1 || sibuk === l.id" :aria-label="`Majukan ${l.nama}`" @click="pindah(l, 1)">›</button>
              </template>
            </footer>
          </article>
          <p v-if="!k.lead.length" class="text-[11px] text-stone-400 text-center py-3">—</p>
        </section>
      </div>
    </Kartu>

    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>

<style scoped>
.pl-i { border-radius: 10px; border: 1px solid #E7E5E4; font-size: 12.5px; padding: 6px 10px; background: #fff; min-width: 180px; }
.pl-papan { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(210px, 1fr); gap: 10px; overflow-x: auto; padding-bottom: 6px; align-items: start; }
.pl-kolom { background: #F6F8FB; border: 1px solid #E6ECF5; border-radius: 14px; padding: 8px; min-height: 180px; max-height: 72vh; overflow-y: auto; }
.pl-kolom.akad { background: #F0FAF4; border-color: #CDEBD8; }
.pl-kolom.batal { background: #FCF3F3; border-color: #F3D5D5; }
.pl-kepala { display: flex; align-items: center; justify-content: space-between; padding: 4px 6px 8px; font-size: 12px; color: #031D40; }
.pl-kepala span { font-size: 11px; font-weight: 800; padding: 1px 8px; border-radius: 999px; background: #fff; border: 1px solid #E6ECF5; }
.pl-kartu { background: #fff; border: 1px solid #E7E5E4; border-radius: 11px; padding: 9px 10px 7px; margin-bottom: 7px; box-shadow: 0 1px 0 rgba(15, 23, 42, .04); }
.pl-kartu.sibuk { opacity: .5; }
.pl-aksi { display: flex; align-items: center; gap: 4px; margin-top: 7px; }
.pl-wa { font-size: 10.5px; font-weight: 800; padding: 3px 8px; border-radius: 999px; background: #E8F8EF; color: #13734A; }
.pl-geser { width: 26px; height: 26px; border-radius: 8px; border: 1px solid #E7E5E4; font-size: 15px; font-weight: 900; color: #031D40; background: #fff; }
.pl-geser:disabled { opacity: .3; }
:root[data-tema="gelap"] .pl-i, :root[data-tema="gelap"] .pl-geser { background: #20272B; border-color: #2E373C; color: #D5DDE1; }
:root[data-tema="gelap"] .pl-kolom { background: #1B2124; border-color: #2E373C; }
:root[data-tema="gelap"] .pl-kepala { color: #BFD5FA; }
:root[data-tema="gelap"] .pl-kepala span { background: #20272B; border-color: #2E373C; }
:root[data-tema="gelap"] .pl-kartu { background: #20272B; border-color: #2E373C; }
</style>
