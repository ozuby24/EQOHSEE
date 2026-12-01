<script setup lang="ts">
/**
 * Harga EQOHSEE Cloud — halaman publik (FSD §13). Seluruh angka datang
 * dari server (butir jual beli_produk yang sama dengan yang menagih);
 * halaman ini hanya memilih siklus tampilan.
 */
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import Wordmark from '../../Components/Wordmark.vue';
import LencanaAnggota from '../../Components/LencanaAnggota.vue';
import KartuPenawaran from '../../Components/KartuPenawaran.vue';
import { rupiah, rupiahRingkas, type PaketHarga, type RingkasHak, type TambahanHarga } from '../../anggota';

defineOptions({ layout: BlankLayout });

const props = defineProps<{
  paket: PaketHarga[];
  tambahan: TambahanHarga[];
  perbandingan: Array<{ label: string; nilai: string[] }>;
  masuk: boolean;
  ringkas: RingkasHak | null;
  ppn: { aktif: boolean; persen: number };
  kontak: string | null;
  tautan: { daftar: string; masuk: string; dedicated: string; workspace: string; langganan: string; beranda: string };
}>();

const siklus = ref<'bulanan' | 'tahunan'>('bulanan');
const paketKini = computed(() => props.ringkas?.paket ?? null);

function harga(p: PaketHarga): number | null {
  return siklus.value === 'tahunan' ? p.tahunan : p.bulanan;
}

function ajakan(p: PaketHarga): { teks: string; url: string; utama: boolean } {
  if (p.kode === 'VVIP') {
    return { teks: 'Hubungi kami', url: props.kontak ? `mailto:${props.kontak}?subject=EQOHSEE%20VVIP` : props.tautan.dedicated, utama: false };
  }
  if (p.kode === 'BRONZE') {
    return props.masuk
      ? { teks: paketKini.value === 'BRONZE' ? 'Paket Anda sekarang' : 'Termasuk gratis', url: '/dashboard', utama: false }
      : { teks: 'Daftar gratis', url: props.tautan.daftar, utama: false };
  }
  if (!props.masuk) return { teks: 'Daftar & pilih paket', url: props.tautan.daftar, utama: p.unggulan };
  if (paketKini.value === p.kode && props.ringkas?.status !== 'uji_coba') {
    return { teks: 'Kelola langganan', url: props.tautan.langganan, utama: false };
  }

  return { teks: `Pilih ${p.nama.split(' — ')[0]}`, url: `/harga/checkout/${p.slug}?siklus=${siklus.value}`, utama: p.unggulan };
}

const tanya = [
  ['Apakah ada biaya pemasangan?', 'Tidak untuk EQOHSEE Cloud. Workspace aktif seketika sesudah dibuat; uji coba Silver 7 hari tanpa kartu dan tanpa tagihan — satu audit SMKP sampai Berita Acara Tahap I.'],
  ['Kapan akses penuh terbuka?', 'Begitu tagihan lunas. Pembayaran QRIS lewat gateway dikonfirmasi otomatis dalam hitungan detik — tanpa unggah bukti — dan data yang sudah diisi selama uji coba langsung terbuka penuh.'],
  ['Bagaimana cara membayar?', 'Tagihan terbit atas nama workspace. Bayar lewat QRIS atau transfer bank; bila gateway aktif, juga VA, e-wallet, dan kartu. Langganan aktif saat pembayaran terkonfirmasi.'],
  ['Apa yang terjadi bila lupa memperpanjang?', 'Ada masa tenggang 7 hari dengan akses penuh, lalu 30 hari masa terbatas — data tetap dapat dibaca dan diekspor. Sesudah itu workspace kembali ke Bronze; data tidak dihapus.'],
  ['Bisakah naik atau turun paket?', 'Upgrade berlaku saat lunas dengan biaya prorata sisa periode. Turun paket berlaku di periode berikutnya, tanpa pengembalian dana.'],
  ['Data saya milik siapa?', 'Milik perusahaan Anda. Iklan untuk Bronze tidak memakai profil pribadi; statistiknya hanya agregat harian.'],
];
</script>

<template>
  <Head title="Harga EQOHSEE Cloud" />

  <div class="min-h-screen bg-[#F3F5F2] text-cam-ink">
    <header class="sticky top-0 z-30 bg-cam-black/95 backdrop-blur border-b border-white/10">
      <div class="max-w-6xl mx-auto px-4 sm:px-5 h-16 flex items-center gap-3">
        <a :href="tautan.beranda" class="shrink-0"><Wordmark :tinggi="26" /></a>
        <nav class="ml-auto flex items-center gap-2 text-[12.5px]">
          <a :href="tautan.dedicated" class="hidden sm:inline text-white/60 hover:text-white px-2">Lisensi dedicated</a>
          <template v-if="masuk">
            <a href="/dashboard" class="rounded-lg bg-white/10 px-3 py-2 font-semibold text-white hover:bg-white/15">Ke aplikasi</a>
          </template>
          <template v-else>
            <a :href="tautan.masuk" class="text-white/75 hover:text-white px-2">Masuk</a>
            <a :href="tautan.daftar" class="rounded-lg bg-cam-lime px-3 py-2 font-semibold text-white hover:bg-cam-lime-dark">Daftar gratis</a>
          </template>
        </nav>
      </div>
    </header>

    <main>
      <section class="bg-cam-black text-white">
        <div class="max-w-6xl mx-auto px-4 sm:px-5 pt-12 pb-24 text-center">
          <p class="text-[10.5px] font-bold uppercase tracking-[0.28em] text-cam-lime-light">EQOHSEE Cloud</p>
          <!-- Penawaran lanjut personal sesudah uji coba (Update 33). -->
          <KartuPenawaran v-if="ringkas?.penawaran" :penawaran="ringkas.penawaran" gelap class="mt-6 text-left max-w-3xl mx-auto" />

          <h1 class="text-[30px] sm:text-[44px] font-black mt-4 leading-tight">Paket untuk setiap perusahaan tambang</h1>
          <p class="text-[14px] text-white/60 mt-4 max-w-2xl mx-auto leading-relaxed">
            Mulai gratis, naik saat siap. Audit SMKP, PJP, TPKKP, Keselamatan Operasi, ISO, dan Lingkungan —
            untuk IUJP, IUP, hingga grup perusahaan.
          </p>

          <div class="inline-flex mt-8 rounded-full bg-white/10 p-1 text-[13px] font-semibold" role="group" aria-label="Siklus tagihan">
            <button type="button" class="rounded-full px-4 py-2 transition"
                    :class="siklus === 'bulanan' ? 'bg-white text-cam-ink' : 'text-white/70'"
                    :aria-pressed="siklus === 'bulanan'" @click="siklus = 'bulanan'">Bulanan</button>
            <button type="button" class="rounded-full px-4 py-2 transition"
                    :class="siklus === 'tahunan' ? 'bg-white text-cam-ink' : 'text-white/70'"
                    :aria-pressed="siklus === 'tahunan'" @click="siklus = 'tahunan'">
              Tahunan <span class="text-cam-lime-light" :class="siklus === 'tahunan' ? '!text-cam-lime' : ''">· 2 bulan gratis</span>
            </button>
          </div>
        </div>
      </section>

      <section class="max-w-6xl mx-auto px-4 sm:px-5 -mt-16">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
          <article v-for="p in paket" :key="p.kode"
                   class="relative flex flex-col rounded-2xl bg-white border shadow-card p-5"
                   :class="p.unggulan ? 'border-cam-lime ring-2 ring-cam-lime/30' : 'border-stone-100'">
            <span v-if="p.unggulan" class="absolute -top-3 left-5 rounded-full bg-cam-lime px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-white">
              Paling dipilih
            </span>
            <div class="flex items-center gap-2.5">
              <LencanaAnggota :lencana="p.lencana" :ukuran="28" />
              <h2 class="text-[15px] font-extrabold leading-tight">{{ p.nama.split(' — ')[0] }}</h2>
            </div>
            <p class="text-[11.5px] text-stone-500 mt-2 min-h-[32px] leading-snug">{{ p.sebutan }}</p>

            <div class="mt-4 min-h-[58px]">
              <template v-if="p.kode === 'VVIP'">
                <p class="text-[22px] font-black">Custom</p>
                <p class="text-[11px] text-stone-500">kontrak & SLA</p>
              </template>
              <template v-else-if="p.kode === 'BRONZE'">
                <p class="text-[22px] font-black">Gratis</p>
                <p class="text-[11px] text-stone-500">selamanya</p>
              </template>
              <template v-else>
                <p class="text-[22px] font-black num">{{ rupiahRingkas(harga(p)) }}</p>
                <p class="text-[11px] text-stone-500">
                  per {{ siklus === 'tahunan' ? 'tahun' : 'bulan' }}<template v-if="ppn.aktif">, belum PPN</template>
                  <template v-if="siklus === 'tahunan' && p.hemat"> · hemat {{ rupiahRingkas(p.hemat) }}</template>
                </p>
              </template>
            </div>

            <ul class="mt-4 space-y-2 text-[12px] text-stone-600 flex-1">
              <li v-for="s in p.sorotan" :key="s" class="flex gap-2">
                <svg class="mt-0.5 shrink-0 text-cam-lime" width="14" height="14" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" /></svg>
                <span>{{ s }}</span>
              </li>
            </ul>

            <div class="mt-5 grid gap-2">
              <a :href="ajakan(p).url"
                 class="block text-center rounded-xl px-3 py-2.5 text-[12.5px] font-bold transition"
                 :class="ajakan(p).utama ? 'bg-cam-lime text-white hover:bg-cam-lime-dark' : 'border border-stone-200 text-cam-ink hover:bg-stone-50'">
                {{ ajakan(p).teks }}
              </a>
              <a v-if="p.ujiCoba && !(ringkas?.pernahUjiCoba) && !(ringkas?.workspace)"
                 :href="masuk ? tautan.workspace : tautan.daftar"
                 class="block text-center text-[11.5px] font-semibold text-cam-orange hover:underline">
                Coba gratis {{ p.ujiCoba }} hari
              </a>
            </div>
          </article>
        </div>
      </section>

      <section id="tambahan" class="max-w-6xl mx-auto px-4 sm:px-5 mt-16">
        <h2 class="text-[22px] font-black">Add-on untuk Gold & Diamond</h2>
        <p class="text-[13px] text-stone-500 mt-1">Satu harga tetap per bulan, aktif saat lunas, prorata bila dibeli di tengah periode.</p>
        <div class="grid gap-4 md:grid-cols-2 mt-5">
          <article v-for="t in tambahan" :key="t.kode" class="rounded-2xl bg-white border border-stone-100 shadow-card p-5">
            <div class="flex items-baseline justify-between gap-3">
              <h3 class="text-[15px] font-extrabold">{{ t.nama }}</h3>
              <p class="num text-[15px] font-bold text-cam-lime-deep whitespace-nowrap">{{ rupiah(t.harga) }}<span class="text-[11px] text-stone-500 font-semibold">/bln</span></p>
            </div>
            <div class="flex flex-wrap gap-1.5 mt-3">
              <span v-for="m in t.modul" :key="m" class="rounded-full bg-cam-lime-soft px-2.5 py-1 text-[11px] font-semibold text-cam-lime-deep">{{ m }}</span>
            </div>
          </article>
        </div>
      </section>

      <section class="max-w-6xl mx-auto px-4 sm:px-5 mt-16">
        <h2 class="text-[22px] font-black">Bandingkan paket</h2>
        <div class="mt-5 rounded-2xl bg-white border border-stone-100 shadow-card overflow-x-auto">
          <table class="w-full min-w-[720px] text-[12.5px]">
            <thead>
              <tr class="border-b border-stone-100 text-left">
                <th class="px-4 py-3 font-semibold text-stone-500 w-[26%]">Hak akses</th>
                <th v-for="p in paket" :key="p.kode" class="px-3 py-3 font-extrabold">
                  <span class="inline-flex items-center gap-1.5"><LencanaAnggota :lencana="p.lencana" :ukuran="16" />{{ p.nama.split(' — ')[0] }}</span>
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
              <tr v-for="b in perbandingan" :key="b.label">
                <th scope="row" class="px-4 py-2.5 text-left font-semibold text-stone-600">{{ b.label }}</th>
                <td v-for="(n, i) in b.nilai" :key="i" class="px-3 py-2.5 text-stone-700">{{ n }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="max-w-3xl mx-auto px-4 sm:px-5 mt-16">
        <h2 class="text-[22px] font-black text-center">Pertanyaan umum</h2>
        <div class="mt-5 space-y-3">
          <details v-for="[q, a] in tanya" :key="q" class="rounded-2xl bg-white border border-stone-100 shadow-card px-5 py-4 group">
            <summary class="cursor-pointer text-[13.5px] font-bold list-none flex justify-between gap-3">
              {{ q }}<span class="text-cam-lime transition group-open:rotate-45" aria-hidden="true">+</span>
            </summary>
            <p class="text-[12.5px] text-stone-600 mt-2 leading-relaxed">{{ a }}</p>
          </details>
        </div>
      </section>

      <section class="max-w-6xl mx-auto px-4 sm:px-5 mt-16 mb-16">
        <div class="rounded-2xl bg-cam-dark text-white p-6 sm:p-8 flex flex-col md:flex-row md:items-center gap-4">
          <div class="flex-1">
            <h2 class="text-[18px] font-extrabold">Butuh server sendiri?</h2>
            <p class="text-[13px] text-white/65 mt-1">Lisensi dedicated: website EQOHSEE di peladen khusus perusahaan Anda, sekali bayar.</p>
          </div>
          <a :href="tautan.dedicated" class="rounded-xl bg-white px-4 py-2.5 text-[13px] font-bold text-cam-ink text-center hover:bg-stone-100">Lihat katalog dedicated</a>
        </div>
      </section>
    </main>

    <footer class="border-t border-stone-200 text-center text-[11px] text-stone-500 py-7 px-4">
      Harga dalam Rupiah<template v-if="ppn.aktif">, belum termasuk PPN {{ ppn.persen }}%</template>. Platform Terpadu Keselamatan Pertambangan.
    </footer>
  </div>
</template>
