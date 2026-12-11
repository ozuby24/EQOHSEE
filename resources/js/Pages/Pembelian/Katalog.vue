<script setup lang="ts">
/**
 * Katalog: website sebagai satu kesatuan, dan aplikasi satuan.
 *
 * ── TOTALNYA DIHITUNG DI LAYAR HANYA UNTUK DIBACA ──
 *
 * Angka di bawah ini pengingat bagi yang memilih, BUKAN nilai yang
 * dikirim. Yang dikirim hanya daftar id beserta banyaknya; harganya
 * dibaca ulang server dari basis data. Kalau totalnya ikut dikirim,
 * menyunting satu medan tersembunyi cukup untuk memesan seluruh
 * katalog seharga nol rupiah — dan tagihannya akan terlihat wajar
 * sepenuhnya di layar admin, sebab nol itu memang yang tersimpan.
 */
import { Head, useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import { propHalaman } from '../../halaman';
import {
  blokPemeliharaan, hargaServer, rincianBertingkat, subtotalBertingkat, subtotalPemeliharaan, subtotalServer,
} from '../../hargaBertingkat';
import { bagiBp, persenKeBp } from '../../penawaran';

const props = propHalaman();

/** id produk => banyaknya. Nol berarti tidak dipilih. */
const pilih = reactive<Record<number, number>>({});

/** id produk => spesifikasi server yang dipilih (hanya butir yang dapat diatur). */
const spek = reactive<Record<number, { cpu: number; ram: number }>>(
  Object.fromEntries((props.layanan ?? []).filter((p: any) => p.aturan)
    .map((p: any) => [p.id, { cpu: p.aturan.cpuDasar, ram: p.aturan.ramDasar }])),
);

function aturSpek(p: any, kunci: 'cpu' | 'ram', n: number) {
  const a = p.aturan;
  const s = spek[p.id];
  if (!a || !s) return;
  const [min, maks] = kunci === 'cpu' ? [a.cpuDasar, a.cpuMaks] : [a.ramDasar, a.ramMaks];
  s[kunci] = Math.max(min, Math.min(maks, s[kunci] + n));
}

/** Harga satu tahun menurut spesifikasi yang sedang dipilih. */
function hargaSatuan(p: any): number {
  const s = spek[p.id];
  return p.aturan && s ? hargaServer(p.harga, p.aturan.hargaCpu, p.aturan.hargaRam, s.cpu, s.ram) : p.harga;
}

const semua = computed<any[]>(() => [
  ...(props.website ?? []),
  ...(props.layanan ?? []),
  ...(props.aplikasi ?? []),
]);

const terpilih = computed(() =>
  semua.value.filter((p) => (pilih[p.id] ?? 0) > 0));

/* Lewat subtotalBertingkat, BUKAN p.harga × banyaknya.
   Perkalian yang ditulis di sini akan melewatkan harga website kedua
   dan seterusnya, lalu layar menjanjikan angka yang berbeda dari
   tagihan yang benar-benar terbit. */
function subtotal(p: any): number {
  const s = spek[p.id];
  if (p.aturan && s) {
    return subtotalServer(p.harga, p.aturan.hargaCpu, p.aturan.hargaRam, s.cpu, s.ram, pilih[p.id] ?? 0);
  }
  return subtotalBertingkat(p.harga, p.harga_tambahan, pilih[p.id] ?? 0);
}

function rincian(p: any): string | null {
  const s = spek[p.id];
  if (p.aturan && s) return `${s.cpu} vCPU · RAM ${s.ram} GB`;
  return rincianBertingkat(p.harga, p.harga_tambahan, pilih[p.id] ?? 0, rupiah);
}

/* Modul yang dipelihara — aturan Pembelian::modulPesanan(): paket membawa
   seluruh modulnya per website, aplikasi satuan satu modul per butir
   kecuali bila paketnya ikut dipilih. */
const modulDipilih = computed(() => {
  const website = (props.website ?? []).reduce((n: number, p: any) => n + (pilih[p.id] ?? 0), 0);
  if (website > 0) return website * (props.modulPaket ?? 0);

  return (props.aplikasi ?? []).reduce((n: number, p: any) => n + (pilih[p.id] ?? 0), 0);
});

const blokPelihara = computed(() => (props.pemeliharaan
  ? blokPemeliharaan(modulDipilih.value, props.pemeliharaan.modulPerBlok) : 0));

const biayaPelihara = computed(() => (props.pemeliharaan
  ? subtotalPemeliharaan(props.pemeliharaan.harga, props.pemeliharaan.modulPerBlok, modulDipilih.value) : 0));

/** Jumlah baris sebelum diskon dan PPN. */
const subtotalSemua = computed(() =>
  terpilih.value.reduce((n, p) => n + subtotal(p), 0) + biayaPelihara.value);

/* Pratinjau diskon dan PPN, memakai pembulatan yang SAMA dengan server
   (PenawaranHarga::angka: bagiBp = intdiv(x * bp + 5000, 10000)). Hanya
   untuk dibaca: yang dikirim jenis dan besar diskonnya, bukan angka ini. */
const hitung = computed(() => {
  const subtotal = subtotalSemua.value;
  const mentah = f.diskon_jenis === 'nominal'
    ? Math.max(0, Math.floor(Number(f.diskon_nominal) || 0))
    : bagiBp(subtotal, persenKeBp(f.diskon_persen));
  const diskon = props.bisaDiskon ? Math.min(subtotal, mentah) : 0;
  const dpp = subtotal - diskon;
  const ppn = props.bisaDiskon ? bagiBp(dpp, persenKeBp(props.ppnPersen)) : 0;

  return { subtotal, diskon, dpp, ppn, total: dpp + ppn };
});

const total = computed(() => hitung.value.total);

const labelDiskon = computed(() => {
  const nama = String(f.diskon_label ?? '').trim() || 'Diskon';

  return f.diskon_jenis === 'persen' && Number(f.diskon_persen) > 0 ? `${nama} ${Number(f.diskon_persen)}%` : nama;
});

function rupiah(n: number) {
  return 'Rp\u00A0' + Number(n || 0).toLocaleString('id-ID');
}

function ubah(id: number, n: number) {
  pilih[id] = Math.max(0, Math.min(99, (pilih[id] ?? 0) + n));
}

const f = useForm<Record<string, any>>({
  pembeli_nama: '', pembeli_perusahaan: '', pembeli_email: '',
  pembeli_telepon: '', catatan: '', produk: {} as Record<number, number>,
  spesifikasi: {} as Record<number, { cpu: number; ram: number }>,
  /* Diskon admin. Server mengabaikannya bagi yang bukan admin. */
  diskon_jenis: 'persen', diskon_persen: '' as number | string, diskon_nominal: '' as number | string, diskon_label: '',
});

/* Tagihan dari surat penawaran: baris, harga, diskon, dan PPN disalin server dari surat. */
const g = useForm({ penawaran: '' as number | string });

function tagihDariSurat() {
  if (!g.penawaran) return;
  g.post(`/pembelian/penawaran/${g.penawaran}/tagihan`, { preserveScroll: true });
}

const suratDipilih = computed(() =>
  (props.penawaran ?? []).find((s: any) => String(s.id) === String(g.penawaran)) ?? null);

function kirim() {
  f.produk = Object.fromEntries(
    terpilih.value.map((p) => [p.id, pilih[p.id]]));

  /* Hanya banyaknya vCPU dan GB RAM yang dikirim — harganya dihitung
     ulang peladen dari tarif produknya, sama seperti harga butir. */
  f.spesifikasi = Object.fromEntries(
    terpilih.value.filter((p) => p.aturan && spek[p.id]).map((p) => [p.id, { ...spek[p.id] }]));

  f.post('/pembelian/pesan', { preserveScroll: true });
}
</script>

<template>
  <Head :title="props.judul" />

  <div class="space-y-5">


    <!-- Katalog kosong menyebut SEBABNYA. Halaman putih tanpa
         keterangan terbaca sebagai aplikasi yang rusak. -->
    <section v-if="props.kosong"
             class="rounded-2xl bg-white border border-amber-300 shadow-card px-5 py-4">
      <p class="text-[13px] font-bold text-amber-700">Katalog masih kosong</p>
      <p class="text-[12.5px] text-stone-600 mt-1">
        Jalankan <span class="num font-semibold">php artisan pembelian:katalog</span> untuk memasang
        daftar produknya, lalu isi harga tiap butir dan aktifkan. Butir berharga nol
        sengaja tidak aktif supaya tidak dapat terjual tanpa disengaja.
      </p>
    </section>

    <template v-else>
      <!-- Tagihan dari surat penawaran (admin). Baris, harga, diskon, dan PPN
           disalin server dari surat, jadi totalnya pasti sama dengan yang
           dibaca calon pembeli. Pilihan di sini hanya surat yang sah ditagih:
           sudah dikirim atau disetujui, masih berlaku, belum punya tagihan hidup. -->
      <section v-if="props.bisaDiskon && (props.penawaran ?? []).length"
               class="rounded-2xl bg-white border border-stone-100 shadow-card px-5 py-4">
        <h3 class="text-[13.5px] font-bold text-cam-ink">Tagih dari surat penawaran</h3>
        <p class="text-[11.5px] text-stone-500 mt-0.5">
          Baris, harga, diskon, dan PPN disalin apa adanya dari surat, jadi tagihannya sama dengan penawaran.
        </p>
        <div class="mt-3 flex flex-wrap items-center gap-2">
          <select v-model="g.penawaran" class="beli-isian min-w-[16rem] flex-1" aria-label="Pilih surat penawaran">
            <option value="">Pilih surat penawaran…</option>
            <option v-for="s in props.penawaran" :key="s.id" :value="s.id">
              {{ s.nomor }} · {{ s.penerima }} · {{ rupiah(s.total) }} ({{ s.statusLabel }})
            </option>
          </select>
          <button type="button" class="eq-btn-utama justify-center" :disabled="!g.penawaran || g.processing"
                  @click="tagihDariSurat">
            Buat tagihan dari surat{{ suratDipilih ? ' ' + suratDipilih.nomor : '' }}
          </button>
        </div>
        <p v-if="g.errors.penawaran" class="mt-2 text-[11.5px] text-red-600" role="alert">{{ g.errors.penawaran }}</p>
      </section>

      <div class="grid gap-4 lg:grid-cols-[1.35fr_.65fr] items-start">

        <div class="grid gap-4">
          <!-- paket menyeluruh -->
          <section v-if="(props.website ?? []).length"
                   class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
            <header class="px-5 py-3.5 border-b border-stone-100">
              <h3 class="text-[13.5px] font-bold text-cam-ink">Website</h3>
              <p class="text-[11.5px] text-stone-500 mt-0.5">Seluruh aplikasi dalam satu paket</p>
            </header>

            <ul class="divide-y divide-stone-100">
              <li v-for="p in props.website" :key="p.id" class="px-5 py-4 flex items-start gap-4">
                <span class="min-w-0 flex-1">
                  <span class="block text-[13px] font-bold text-cam-ink">{{ p.nama }}</span>
                  <span v-if="p.keterangan" class="block text-[11.5px] text-stone-500 mt-0.5">
                    {{ p.keterangan }}
                  </span>
                  <span class="block text-[11px] text-stone-400 mt-1">{{ p.masa }}</span>

                  <!-- Harga tambahan disebut di baris barangnya, bukan hanya
                       di ringkasan. Yang membaca daftar harga memutuskan
                       berapa banyak yang diambil DI SINI. -->
                  <span v-if="p.harga_tambahan !== null && p.harga_tambahan !== undefined"
                        class="mt-2 inline-block rounded-lg bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700">
                    Website ke-2 dan seterusnya {{ rupiah(p.harga_tambahan) }} masing-masing
                  </span>
                </span>

                <span class="shrink-0 text-right">
                  <span class="block text-[14px] font-bold num text-cam-ink">{{ rupiah(p.harga) }}</span>
                  <span class="inline-flex items-center gap-2 mt-1.5">
                    <button type="button" class="beli-plusmin" aria-label="Kurangi"
                            @click="ubah(p.id, -1)">−</button>
                    <span class="num w-6 text-center text-[13px] font-semibold">{{ pilih[p.id] ?? 0 }}</span>
                    <button type="button" class="beli-plusmin" aria-label="Tambah"
                            @click="ubah(p.id, 1)">+</button>
                  </span>
                </span>
              </li>
            </ul>
          </section>

          <!-- layanan tahunan: server, hosting, perpanjangan -->
          <section v-if="(props.layanan ?? []).length"
                   class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
            <header class="px-5 py-3.5 border-b border-stone-100">
              <h3 class="text-[13.5px] font-bold text-cam-ink">Layanan tahunan</h3>
              <p class="text-[11.5px] text-stone-500 mt-0.5">
                Server dan hosting, diperpanjang setiap tahun
              </p>
            </header>

            <ul class="divide-y divide-stone-100">
              <li v-for="p in props.layanan" :key="p.id" class="px-5 py-4 flex items-start gap-4">
                <span class="min-w-0 flex-1">
                  <span class="block text-[13px] font-bold text-cam-ink">{{ p.nama }}</span>
                  <span v-if="p.keterangan" class="block text-[11.5px] text-stone-500 mt-0.5 leading-relaxed">
                    {{ p.keterangan }}
                  </span>
                  <span class="block text-[11px] text-stone-400 mt-1">{{ p.masa }}</span>

                  <!-- Spesifikasi server: dasar sudah termasuk; tiap vCPU dan
                       GB RAM tambahan bertarif sendiri. -->
                  <span v-if="p.aturan && spek[p.id]" class="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-2">
                    <span v-for="k in (['cpu', 'ram'] as const)" :key="k" class="inline-flex items-center gap-2">
                      <span class="text-[11.5px] font-semibold text-stone-600 w-16">{{ k === 'cpu' ? 'vCPU' : 'RAM (GB)' }}</span>
                      <button type="button" class="beli-plusmin" :aria-label="`Kurangi ${k === 'cpu' ? 'vCPU' : 'RAM'}`"
                              :disabled="spek[p.id][k] <= (k === 'cpu' ? p.aturan.cpuDasar : p.aturan.ramDasar)"
                              @click="aturSpek(p, k, -1)">−</button>
                      <span class="num w-6 text-center text-[13px] font-semibold">{{ spek[p.id][k] }}</span>
                      <button type="button" class="beli-plusmin" :aria-label="`Tambah ${k === 'cpu' ? 'vCPU' : 'RAM'}`"
                              :disabled="spek[p.id][k] >= (k === 'cpu' ? p.aturan.cpuMaks : p.aturan.ramMaks)"
                              @click="aturSpek(p, k, 1)">+</button>
                      <span class="text-[10.5px] text-stone-400">
                        +{{ rupiah(k === 'cpu' ? p.aturan.hargaCpu : p.aturan.hargaRam) }} / {{ k === 'cpu' ? 'vCPU' : 'GB' }}
                      </span>
                    </span>
                  </span>
                </span>

                <span class="shrink-0 text-right">
                  <span class="block text-[14px] font-bold num text-cam-ink">{{ rupiah(hargaSatuan(p)) }}</span>
                  <span class="block text-[10.5px] text-stone-400">per tahun</span>
                  <span class="inline-flex items-center gap-2 mt-1.5">
                    <button type="button" class="beli-plusmin" aria-label="Kurangi"
                            @click="ubah(p.id, -1)">−</button>
                    <span class="num w-6 text-center text-[13px] font-semibold">{{ pilih[p.id] ?? 0 }}</span>
                    <button type="button" class="beli-plusmin" aria-label="Tambah"
                            @click="ubah(p.id, 1)">+</button>
                  </span>
                </span>
              </li>
            </ul>
          </section>

          <!-- aplikasi satuan -->
          <section v-if="(props.aplikasi ?? []).length"
                   class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
            <header class="px-5 py-3.5 border-b border-stone-100">
              <h3 class="text-[13.5px] font-bold text-cam-ink">
                Aplikasi satuan
                <span class="font-normal text-stone-400">| {{ props.aplikasi.length }} aplikasi</span>
              </h3>
            </header>

            <ul class="divide-y divide-stone-100">
              <li v-for="p in props.aplikasi" :key="p.id" class="px-5 py-3 flex items-center gap-4">
                <span class="min-w-0 flex-1">
                  <span class="block text-[12.5px] font-semibold text-cam-ink">{{ p.nama }}</span>
                  <span class="block text-[11px] text-stone-400">{{ p.masa }}</span>
                </span>
                <span class="num text-[12.5px] font-bold text-cam-ink shrink-0">{{ rupiah(p.harga) }}</span>
                <span class="inline-flex items-center gap-2 shrink-0">
                  <button type="button" class="beli-plusmin" aria-label="Kurangi"
                          @click="ubah(p.id, -1)">−</button>
                  <span class="num w-6 text-center text-[13px] font-semibold">{{ pilih[p.id] ?? 0 }}</span>
                  <button type="button" class="beli-plusmin" aria-label="Tambah"
                          @click="ubah(p.id, 1)">+</button>
                </span>
              </li>
            </ul>
          </section>
        </div>

        <!-- ringkasan dan data pembeli -->
        <form class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden
                     lg:sticky lg:top-4"
              @submit.prevent="kirim">
          <header class="px-5 py-3.5 border-b border-stone-100">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Ringkasan</h3>
          </header>

          <ul v-if="terpilih.length" class="px-5 py-3 space-y-1.5 border-b border-stone-100">
            <li v-for="p in terpilih" :key="p.id" class="text-[12px]">
              <span class="flex items-baseline gap-2">
                <span class="min-w-0 flex-1 text-stone-600 truncate">{{ p.nama }}</span>
                <span class="num text-stone-400">×{{ pilih[p.id] }}</span>
                <span class="num font-semibold text-cam-ink">{{ rupiah(subtotal(p)) }}</span>
              </span>

              <!-- Total yang tidak sama dengan harga × banyaknya akan
                   dibaca sebagai salah hitung kalau tidak diterangkan
                   tepat di tempat angkanya muncul. -->
              <span v-if="rincian(p)" class="block text-[10.5px] text-emerald-700 mt-0.5">
                {{ rincian(p) }}
              </span>
            </li>
          </ul>
          <p v-else class="px-5 py-4 text-[12px] text-stone-400">Belum ada yang dipilih.</p>

          <!-- Pemeliharaan tahun pertama — baris tetap, banyaknya mengikuti
               modul yang dipilih; peladen menghitungnya dengan aturan sama. -->
          <div v-if="props.pemeliharaan && blokPelihara > 0" class="px-5 py-3 border-b border-stone-100 text-[12px]">
            <span class="flex items-baseline gap-2">
              <span class="min-w-0 flex-1 text-stone-600 truncate">{{ props.pemeliharaan.nama }} — {{ modulDipilih }} modul</span>
              <span class="num font-semibold text-cam-ink">{{ rupiah(biayaPelihara) }}</span>
            </span>
            <span class="block text-[10.5px] text-emerald-700 mt-0.5">
              {{ blokPelihara }} × {{ rupiah(props.pemeliharaan.harga) }} per {{ props.pemeliharaan.modulPerBlok }} modul · per tahun
            </span>
          </div>

          <!-- Diskon: hanya admin. Layar menghitung pratinjau; yang tersimpan
               dihitung ulang server dari jenis dan besar diskonnya. -->
          <div v-if="props.bisaDiskon && subtotalSemua > 0" class="px-5 py-3 border-b border-stone-100 grid gap-2">
            <div class="flex items-center justify-between gap-2">
              <span class="text-[12px] font-semibold text-stone-500">Diskon</span>
              <span class="inline-flex gap-1" role="group" aria-label="Jenis diskon">
                <button type="button" class="eq-saring" :class="{ aktif: f.diskon_jenis === 'persen' }"
                        :aria-pressed="f.diskon_jenis === 'persen'" @click="f.diskon_jenis = 'persen'">Persen</button>
                <button type="button" class="eq-saring" :class="{ aktif: f.diskon_jenis === 'nominal' }"
                        :aria-pressed="f.diskon_jenis === 'nominal'" @click="f.diskon_jenis = 'nominal'">Rupiah</button>
              </span>
            </div>
            <input v-if="f.diskon_jenis === 'persen'" v-model="f.diskon_persen" type="number" min="0" max="100"
                   step="0.01" inputmode="decimal" placeholder="Diskon (%), boleh pecahan" class="beli-isian"
                   aria-label="Diskon dalam persen" />
            <input v-else v-model="f.diskon_nominal" type="number" min="0" step="1" inputmode="numeric"
                   placeholder="Diskon (Rp)" class="beli-isian" aria-label="Diskon dalam rupiah" />
            <input v-model="f.diskon_label" maxlength="100" autocomplete="off"
                   placeholder="Keterangan diskon (opsional)" class="beli-isian" aria-label="Keterangan diskon" />
            <p v-if="f.errors.diskon_persen || f.errors.diskon_nominal || f.errors.diskon_label"
               class="text-[11.5px] text-red-600" role="alert">
              {{ f.errors.diskon_persen || f.errors.diskon_nominal || f.errors.diskon_label }}
            </p>
          </div>

          <!-- Selisih antara jumlah baris dan total diterangkan di tempatnya. -->
          <dl v-if="hitung.diskon > 0 || hitung.ppn > 0"
              class="px-5 py-3 border-b border-stone-100 text-[12px] text-stone-600 space-y-1">
            <div class="flex items-baseline justify-between gap-3">
              <dt>Subtotal</dt><dd class="num">{{ rupiah(hitung.subtotal) }}</dd>
            </div>
            <div v-if="hitung.diskon > 0" class="flex items-baseline justify-between gap-3">
              <dt class="min-w-0 truncate">{{ labelDiskon }}</dt>
              <dd class="num font-semibold text-emerald-700 whitespace-nowrap">&minus; {{ rupiah(hitung.diskon) }}</dd>
            </div>
            <div v-if="hitung.ppn > 0" class="flex items-baseline justify-between gap-3">
              <dt>PPN {{ props.ppnPersen }}%</dt><dd class="num">{{ rupiah(hitung.ppn) }}</dd>
            </div>
          </dl>

          <div class="px-5 py-3 flex items-baseline justify-between border-b border-stone-100">
            <span class="text-[12px] font-semibold text-stone-500">Total</span>
            <span class="num text-[17px] font-bold text-cam-ink">{{ rupiah(total) }}</span>
          </div>

          <div class="px-5 py-4 grid gap-2.5">
            <input v-model="f.pembeli_nama" required placeholder="Nama pembeli"
                   class="beli-isian" />
            <input v-model="f.pembeli_perusahaan" placeholder="Perusahaan (opsional)"
                   class="beli-isian" />
            <input v-model="f.pembeli_email" type="email" placeholder="Email (opsional)"
                   class="beli-isian" />
            <input v-model="f.pembeli_telepon" placeholder="Telepon / WhatsApp (opsional)"
                   class="beli-isian" />
            <textarea v-model="f.catatan" rows="2" placeholder="Catatan (opsional)"
                      class="beli-isian"></textarea>

            <p v-if="f.errors.produk" class="text-[11.5px] text-red-600">{{ f.errors.produk }}</p>

            <button type="submit" class="eq-btn-utama justify-center"
                    :disabled="!terpilih.length || f.processing">
              Buat tagihan
            </button>

            <p class="text-[10.5px] text-stone-400 leading-snug">
              Tagihan dibuat lebih dulu. Pembayaran dilakukan lewat tautan yang muncul
              sesudahnya, dan lisensinya terbit setelah bukti bayar diperiksa.
            </p>
          </div>
        </form>
      </div>
    </template>
  </div>
</template>
