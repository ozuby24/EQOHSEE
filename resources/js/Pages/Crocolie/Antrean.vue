<script setup lang="ts">
/*
  Antrean pesanan Crocolie — antrean kemas di panel admin aslinya.

  Lima kolom berurutan: menunggu bayar → dibayar (kemas) → dikemas
  (kirim, wajib resi) → dikirim → diterima (tuntaskan). Satu tombol per
  kartu memajukan pesanan satu langkah; server menolak lompatan.
*/
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import Lencana from '../../Components/Aplikasi/Lencana.vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';
import { rp } from '../../energi';

const props = propHalaman();
const app = computed(() => props.aplikasi);
const langkah = computed<Record<string, string>>(() => props.langkah ?? {});
const kolom = computed(() => Object.keys(langkah.value).map(s => ({ status: s, ke: langkah.value[s], pesanan: (props.pesanan ?? []).filter((o: any) => o.status === s) })));
const sibuk = ref<number | null>(null);
const { dialog, minta, batal, lanjut } = useDialog();

const TOMBOL: Record<string, string> = { Dibayar: 'Konfirmasi bayar', Dikemas: 'Tandai dikemas', Dikirim: 'Kirim + resi', Diterima: 'Tandai diterima', Selesai: 'Selesaikan' };

async function majukan(o: any, ke: string) {
  const data: Record<string, string | null> = { status: ke };
  if (ke === 'Dikirim' && o.kurir !== 'Ambil Sendiri') {
    const resi = await minta({ judul: `Kirim ${o.kode}`, label: `Nomor resi ${o.kurir ?? ''}`.trim(), nilai: o.resi ?? '', wajib: true });
    if (resi === null) return;
    data.resi = resi;
  }
  sibuk.value = o.id;
  router.put(`/crocolie/antrean/${o.id}`, data, { preserveScroll: true, onFinish: () => { sibuk.value = null; } });
}
const tgl = (v: string) => new Date(v.replace(' ', 'T')).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
</script>

<template>
  <Head title="Antrean Pesanan · Crocolie Garage" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Penjualan" aktif="_antrean" :tambahan="props.halaman?.Penjualan ?? []" />
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <Kartu judul="Antrean pesanan" :ket="props.subjudul" ikon="package" warna="mawar">
      <div class="an-papan">
        <section v-for="k in kolom" :key="k.status" class="an-kolom">
          <header class="an-kepala"><Lencana :nilai="k.status" :nada="app.lencana" /><span class="num">{{ k.pesanan.length }}</span></header>
          <article v-for="o in k.pesanan" :key="o.id" class="an-kartu" :class="{ sibuk: sibuk === o.id }">
            <div class="flex items-start justify-between gap-2">
              <p class="font-black text-cam-ink text-[13px]">{{ o.kode }}</p>
              <span class="text-[10.5px] text-stone-400 whitespace-nowrap">{{ tgl(o.tanggal) }}</span>
            </div>
            <p class="text-[11.5px] text-stone-600">{{ o.pelanggan }} · <b class="num">{{ rp(o.total) }}</b></p>
            <ul class="an-barang">
              <li v-for="b in o.barang" :key="b.sku"><b>{{ b.sku }}</b> {{ b.nama ?? '—' }}<template v-if="b.grade"> · {{ b.grade }}</template><template v-if="b.ukuran"> · {{ b.ukuran }}</template></li>
            </ul>
            <p v-if="o.kurir" class="text-[10.5px] text-stone-500">{{ o.kurir }} {{ o.layanan ?? '' }}<template v-if="o.resi"> · resi {{ o.resi }}</template></p>
            <footer class="flex flex-wrap items-center gap-2 mt-2">
              <Link v-if="['Dibayar', 'Dikemas'].includes(o.status)" :href="`/crocolie/pesanan/${o.id}/label`" class="eq-btn-mini">Label</Link>
              <span class="grow" />
              <button v-if="props.izin?.kemas" type="button" class="an-maju" :disabled="sibuk === o.id" @click="majukan(o, k.ke)">{{ TOMBOL[k.ke] ?? k.ke }} ›</button>
            </footer>
          </article>
          <p v-if="!k.pesanan.length" class="text-[11px] text-stone-400 text-center py-3">Kosong</p>
        </section>
      </div>
    </Kartu>

    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>

<style scoped>
.an-papan { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(200px, 1fr); gap: 10px; overflow-x: auto; padding-bottom: 6px; align-items: start; }
.an-kolom { background: #FBF6F8; border: 1px solid #F1E1E8; border-radius: 14px; padding: 8px; min-height: 200px; }
.an-kepala { display: flex; align-items: center; justify-content: space-between; padding: 4px 6px 8px; }
.an-kepala span.num { font-size: 11px; font-weight: 800; padding: 1px 8px; border-radius: 999px; background: #fff; border: 1px solid #F1E1E8; }
.an-kartu { background: #fff; border: 1px solid #E7E5E4; border-radius: 11px; padding: 9px 10px 8px; margin-bottom: 7px; }
.an-kartu.sibuk { opacity: .5; }
.an-barang { margin: 6px 0 4px; font-size: 11px; color: #44403C; }
.an-barang li { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.an-maju { font-size: 11.5px; font-weight: 800; padding: 4px 10px; border-radius: 9px; background: #5E3447; color: #fff; }
.an-maju:disabled { opacity: .4; }
:root[data-tema="gelap"] .an-kolom { background: #1B2124; border-color: #2E373C; }
:root[data-tema="gelap"] .an-kepala span.num { background: #20272B; border-color: #2E373C; }
:root[data-tema="gelap"] .an-kartu { background: #20272B; border-color: #2E373C; }
:root[data-tema="gelap"] .an-barang { color: #D5DDE1; }
</style>
