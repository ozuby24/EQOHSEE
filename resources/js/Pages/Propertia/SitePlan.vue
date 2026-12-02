<script setup lang="ts">
/*
  Site plan PROPERTIA — kavling per blok, berwarna status terkini.

  PROPERTIA lama menggambar poligon SVG dari koordinat tiap kavling.
  Di sini kavling disusun per blok menurut nomor urutnya, sehingga site
  plan tetap terbaca walau koordinat belum pernah digambar — yang
  dibutuhkan marketing di lapangan adalah "unit mana yang masih
  tersedia", dan itu terjawab dari status, bukan dari bentuknya.
*/
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import Lencana from '../../Components/Aplikasi/Lencana.vue';
import { n, rp } from '../../energi';

const props = propHalaman();
const app = computed(() => props.aplikasi);
const warna = computed<Record<string, string>>(() => Object.fromEntries((props.ringkas ?? []).map((r: any) => [r.status, r.warna])));
const pilih = ref<any | null>(null);
const saring = ref('');

function gantiProyek(p: string) {
  router.get('/propertia/site-plan', { ...(props.perusahaan ? { perusahaan: props.perusahaan } : {}), proyek: p }, { preserveScroll: true });
}
const redup = (k: any) => saring.value !== '' && k.status !== saring.value;
const total = computed(() => (props.ringkas ?? []).reduce((a: number, r: any) => a + r.n, 0));
</script>

<template>
  <Head title="Site Plan · PROPERTIA" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Properti" aktif="_siteplan" :tambahan="props.halaman?.Properti ?? []" />
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <div v-if="(props.proyek ?? []).length > 1" class="flex flex-wrap gap-2" role="group" aria-label="Pilih proyek">
      <button v-for="p in props.proyek" :key="p" type="button" class="sp-chip" :class="{ aktif: p === props.pilihan }" @click="gantiProyek(p)">{{ p }}</button>
    </div>

    <Kartu :judul="props.pilihan ? `Site plan · ${props.pilihan}` : 'Site plan'" :ket="`${n(total, 0)} kavling · klik status untuk menyorot`" ikon="map" warna="biru" rapat>
      <div class="px-5 pb-3 flex flex-wrap gap-2" role="group" aria-label="Sorot status">
        <button v-for="r in props.ringkas ?? []" :key="r.status" type="button" class="sp-legenda" :class="{ aktif: saring === r.status }" @click="saring = saring === r.status ? '' : r.status">
          <i :style="{ background: r.warna }" />{{ r.status }} <b class="num">{{ r.n }}</b>
        </button>
      </div>

      <div v-if="(props.blok ?? []).length" class="px-5 pb-5 space-y-4">
        <div v-for="b in props.blok" :key="b.blok" class="sp-blok">
          <p class="sp-nama">{{ b.blok }} <span class="text-stone-400 font-semibold">· {{ b.kavling.length }} kavling</span></p>
          <div class="sp-petak">
            <button v-for="k in b.kavling" :key="k.id" type="button" class="sp-kav" :class="{ redup: redup(k), pilih: pilih?.id === k.id }"
                    :style="{ '--w': warna[k.status] ?? '#9CA3AF' }" :aria-label="`${k.kode} ${k.status}`" @click="pilih = k">
              <b>{{ k.kode }}</b>
              <span>{{ k.tipe || '—' }}</span>
              <i v-if="k.progres > 0" class="sp-bar"><em :style="{ width: k.progres + '%' }" /></i>
            </button>
          </div>
        </div>
      </div>
      <p v-else class="px-5 py-10 text-center text-stone-400 text-[13px]">
        Belum ada kavling{{ props.pilihan ? ' di proyek ini' : '' }}. <Link href="/propertia/kavling" class="underline">Tambah kavling</Link> dengan proyek dan bloknya.
      </p>
    </Kartu>

    <Teleport to="body">
      <div v-if="pilih" class="sp-latar" @click.self="pilih = null">
        <aside class="sp-panel" role="dialog" aria-modal="true" :aria-label="`Kavling ${pilih.kode}`">
          <header class="flex items-start justify-between gap-3">
            <div>
              <p class="text-[11px] font-bold uppercase tracking-wide text-sky-800">{{ props.pilihan }} · {{ pilih.kode }}</p>
              <p class="text-[20px] font-black text-cam-ink">{{ pilih.tipe || 'Kavling' }}</p>
            </div>
            <button type="button" class="sp-x" aria-label="Tutup" @click="pilih = null">×</button>
          </header>
          <dl class="sp-rinci">
            <dt>Status</dt><dd><Lencana :nilai="pilih.status" :nada="app.lencana" /></dd>
            <dt>Harga</dt><dd class="num">{{ pilih.harga ? rp(pilih.harga) : '—' }}</dd>
            <dt>Luas</dt><dd class="num">LT {{ pilih.luas_tanah ?? '—' }} m² · LB {{ pilih.luas_bangunan ?? '—' }} m²</dd>
            <dt>Hadap</dt><dd>{{ pilih.hadap || '—' }}{{ pilih.hook === 'Ya' ? ' · hook' : '' }}</dd>
            <dt>Customer</dt><dd>{{ pilih.customer || '—' }}</dd>
            <dt>Pembangunan</dt><dd>{{ pilih.tahap_bangun || 'Persiapan' }} · <b class="num">{{ pilih.progres ?? 0 }}%</b></dd>
          </dl>
          <div class="sp-bar besar"><em :style="{ width: (pilih.progres ?? 0) + '%' }" /></div>
          <footer class="mt-5 flex flex-wrap gap-2">
            <Link href="/propertia/kavling" class="eq-btn-lain">Daftar kavling</Link>
            <Link v-if="pilih.status === 'Tersedia'" href="/propertia/booking" class="eq-btn-utama">Catat booking</Link>
            <Link v-else href="/propertia/progres" class="eq-btn-utama">Progres tahapan</Link>
          </footer>
        </aside>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.sp-chip { padding: 6px 13px; border-radius: 999px; border: 1px solid #E7E5E4; background: #fff; font-size: 12px; font-weight: 700; color: #44403C; }
.sp-chip.aktif { border-color: #0466C8; background: #EAF3FE; color: #031D40; }
.sp-legenda { display: inline-flex; align-items: center; gap: 6px; padding: 5px 11px; border-radius: 999px; border: 1px solid #E7E5E4; font-size: 12px; font-weight: 600; color: #44403C; background: #fff; }
.sp-legenda i { width: 10px; height: 10px; border-radius: 3px; }
.sp-legenda.aktif { border-color: #031D40; box-shadow: 0 0 0 2px rgba(4, 102, 200, .18); }
.sp-blok { border: 1px dashed #D6DEE8; border-radius: 16px; padding: 12px 14px 14px; background: linear-gradient(#F8FAFC, #F8FAFC) padding-box; }
.sp-nama { font-size: 12px; font-weight: 800; color: #031D40; margin-bottom: 8px; }
.sp-petak { display: grid; grid-template-columns: repeat(auto-fill, minmax(78px, 1fr)); gap: 6px; }
.sp-kav { position: relative; display: flex; flex-direction: column; align-items: flex-start; gap: 1px; padding: 7px 8px 9px; border-radius: 9px; text-align: left;
  background: color-mix(in srgb, var(--w) 16%, #fff); border: 1.5px solid var(--w); color: #0F172A; transition: transform .12s, opacity .12s; min-height: 54px; }
.sp-kav b { font-size: 12.5px; font-weight: 900; }
.sp-kav span { font-size: 10px; color: #475569; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sp-kav:hover { transform: translateY(-1px); }
.sp-kav.pilih { box-shadow: 0 0 0 3px rgba(4, 102, 200, .35); }
.sp-kav.redup { opacity: .22; }
.sp-bar { position: absolute; left: 6px; right: 6px; bottom: 4px; height: 3px; border-radius: 9px; background: rgba(15, 23, 42, .12); overflow: hidden; }
.sp-bar em, .sp-bar.besar em { display: block; height: 100%; background: #12BD76; }
.sp-bar.besar { position: static; height: 8px; margin-top: 14px; }
.sp-latar { position: fixed; inset: 0; z-index: 80; background: rgba(3, 29, 64, .42); display: flex; justify-content: flex-end; }
.sp-panel { width: min(420px, 100%); height: 100%; overflow-y: auto; background: #fff; padding: 22px; box-shadow: -12px 0 32px -12px rgba(0, 0, 0, .35); }
.sp-x { width: 34px; height: 34px; border-radius: 10px; font-size: 22px; line-height: 1; color: #57534E; background: #F5F5F4; }
.sp-rinci { display: grid; grid-template-columns: 110px 1fr; gap: 8px 12px; margin-top: 18px; font-size: 13px; }
.sp-rinci dt { color: #78716C; font-weight: 700; font-size: 12px; }
.sp-rinci dd { color: #1C1917; }
:root[data-tema="gelap"] .sp-chip, :root[data-tema="gelap"] .sp-legenda { background: #20272B; border-color: #2E373C; color: #D5DDE1; }
:root[data-tema="gelap"] .sp-blok { background: #1B2124; border-color: #2E373C; }
:root[data-tema="gelap"] .sp-nama { color: #BFD5FA; }
:root[data-tema="gelap"] .sp-kav { background: color-mix(in srgb, var(--w) 22%, #1B2124); color: #E8EDEF; }
:root[data-tema="gelap"] .sp-kav span { color: #B4BEC3; }
:root[data-tema="gelap"] .sp-panel { background: #1B2124; }
:root[data-tema="gelap"] .sp-rinci dd { color: #E8EDEF; }
:root[data-tema="gelap"] .sp-x { background: #2A3034; color: #D5DDE1; }
</style>
