<script setup lang="ts">
/**
 * Daftar surat penawaran harga: layar penjual (admin).
 *
 * Keputusan yang diambil di sini: surat mana yang perlu ditindaklanjuti.
 * Karena itu angka yang tampil di atas adalah nilai surat yang masih
 * menunggu jawaban dan yang sudah disetujui, dan penyaring statusnya
 * sekaligus penghitung. Semua angka dihitung server dari SELURUH surat,
 * bukan dari baris yang sedang tampil: menyaring "Disetujui" tidak boleh
 * membuat hitungan "Terkirim" menjadi nol.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import { propHalaman } from '../../halaman';
import KepingStatus from '../../Components/Penawaran/KepingStatus.vue';
import { rupiah, sisaBerlaku, tglPendek } from '../../penawaran';

const props = propHalaman();

const status = ref<string>(props.saring?.status ?? '');
const cari = ref<string>(props.saring?.cari ?? '');
const memuat = ref(false);

let tunda: ReturnType<typeof setTimeout> | null = null;

const ringkas = computed(() => props.ringkas ?? {});
const baris = computed<any[]>(() => props.baris ?? []);
const semua = computed(() => ['draf', 'terkirim', 'disetujui', 'ditolak', 'kedaluwarsa']
  .reduce((j, k) => j + Number(ringkas.value[k] ?? 0), 0));
const tersaring = computed(() => status.value !== '' || cari.value.trim() !== '');

const SARING = [
  { kunci: '', nama: 'Semua' },
  { kunci: 'draf', nama: 'Draf' },
  { kunci: 'terkirim', nama: 'Terkirim' },
  { kunci: 'disetujui', nama: 'Disetujui' },
  { kunci: 'ditolak', nama: 'Ditolak' },
  { kunci: 'kedaluwarsa', nama: 'Kedaluwarsa' },
];

function jumlah(kunci: string): number {
  return kunci === '' ? semua.value : Number(ringkas.value[kunci] ?? 0);
}

function muat() {
  const q = cari.value.trim();

  router.get('/pembelian/penawaran', {
    ...(status.value ? { status: status.value } : {}),
    ...(q ? { cari: q } : {}),
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
    onStart: () => { memuat.value = true; },
    onFinish: () => { memuat.value = false; },
  });
}

function pilihStatus(kunci: string) {
  status.value = kunci;
  muat();
}

function ketik() {
  if (tunda) clearTimeout(tunda);
  tunda = setTimeout(muat, 300);
}

function hapusSaring() {
  status.value = '';
  cari.value = '';
  muat();
}

onBeforeUnmount(() => { if (tunda) clearTimeout(tunda); });

/** Sisa masa berlaku hanya berarti bagi surat yang masih menunggu atau sudah lewat. */
function sisa(b: any): string {
  return ['draf', 'terkirim', 'kedaluwarsa'].includes(b.status) ? sisaBerlaku(b.berlaku) : '';
}

const namaSaring = computed(() => SARING.find((s) => s.kunci === status.value)?.nama ?? '');
</script>

<template>
  <Head :title="props.judul" />

  <div class="space-y-5">

    <section class="flex flex-wrap items-center justify-end gap-2">
      <Link href="/pembelian/penawaran/pengaturan" class="eq-btn-lain">Pengaturan surat</Link>
      <Link href="/pembelian/penawaran/baru" class="eq-btn-utama">Penawaran baru</Link>
    </section>

    <!-- Galat dari tindakan sebelumnya, mis. surat yang sudah dikirim tidak dapat dihapus. -->
    <p v-if="props.errors?.status"
       class="rounded-xl border border-red-100 bg-red-50 px-4 py-3 text-[12.5px] font-semibold text-red-700"
       role="alert">{{ props.errors.status }}</p>

    <!-- Dua angka yang menentukan tindak lanjut. Bukan empat kartu sama besar:
         jumlah surat per status sudah ada pada penyaring di bawahnya. -->
    <section class="rounded-2xl bg-white border border-stone-100 shadow-card grid sm:grid-cols-2
                    divide-y divide-stone-100 sm:divide-y-0 sm:divide-x"
             aria-label="Nilai surat">
      <div class="px-5 py-4">
        <p class="text-[11.5px] font-semibold text-stone-500">Menunggu jawaban pembeli</p>
        <p class="num text-[28px] leading-tight font-bold text-cam-ink mt-1">{{ rupiah(ringkas.nilaiTerkirim) }}</p>
        <p class="text-[12px] text-stone-500 mt-0.5">
          {{ ringkas.terkirim ?? 0 }} surat terkirim yang masih berlaku
        </p>
      </div>
      <div class="px-5 py-4">
        <p class="text-[11.5px] font-semibold text-stone-500">Disetujui pembeli</p>
        <p class="num text-[28px] leading-tight font-bold text-cam-ink mt-1">{{ rupiah(ringkas.nilaiDisetujui) }}</p>
        <p class="text-[12px] text-stone-500 mt-0.5">
          {{ ringkas.disetujui ?? 0 }} surat disetujui
        </p>
      </div>
    </section>

    <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
      <header class="px-5 py-3.5 border-b border-stone-100 flex flex-wrap items-end justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Saring menurut status">
          <button v-for="s in SARING" :key="s.kunci || 'semua'" type="button"
                  class="eq-saring" :class="{ aktif: status === s.kunci }"
                  :aria-pressed="status === s.kunci" @click="pilihStatus(s.kunci)">
            {{ s.nama }} <b class="num">{{ jumlah(s.kunci) }}</b>
          </button>
        </div>

        <div class="w-full sm:w-64">
          <label for="pnw-cari" class="block text-[11.5px] font-semibold text-stone-600 mb-1">Cari surat</label>
          <input id="pnw-cari" v-model="cari" type="search" class="beli-isian" maxlength="100"
                 placeholder="Nomor, penerima, perusahaan, perihal" autocomplete="off" @input="ketik" />
        </div>
      </header>

      <p v-if="memuat" class="px-5 py-2 text-[12px] text-stone-500 border-b border-stone-100" role="status">
        Memuat daftar...
      </p>

      <!-- Belum ada surat sama sekali -->
      <div v-if="!baris.length && !tersaring" class="eq-kosong">
        <strong>Belum ada surat penawaran</strong>
        <p>Isi nama penerima, pilih modul dari katalog, atur diskon, lalu cetak suratnya sebagai PDF.</p>
        <Link href="/pembelian/penawaran/baru" class="eq-btn-utama">Buat penawaran pertama</Link>
      </div>

      <!-- Penyaring tidak menemukan apa pun -->
      <div v-else-if="!baris.length" class="eq-kosong">
        <strong>Tidak ada surat yang cocok</strong>
        <p>
          <span v-if="status">Status: {{ namaSaring }}. </span>
          <span v-if="cari.trim()">Kata kunci: {{ cari.trim() }}. </span>
          Hapus penyaring untuk melihat semua surat.
        </p>
        <button type="button" class="eq-btn-lain mt-3" @click="hapusSaring">Hapus penyaring</button>
      </div>

      <template v-else>
        <!-- Layar lebar: tabel. Kolom diurutkan menurut keputusan: surat apa, untuk siapa,
             sampai kapan berlaku, berapa nilainya, dan sudah sampai mana. -->
        <div class="hidden md:block overflow-x-auto" :aria-busy="memuat">
          <table class="w-full text-[12.5px]">
            <thead class="text-left text-[11.5px] font-semibold text-stone-500">
              <tr>
                <th scope="col" class="px-5 py-2.5 font-semibold">Surat</th>
                <th scope="col" class="px-3 py-2.5 font-semibold">Penerima</th>
                <th scope="col" class="px-3 py-2.5 font-semibold">Berlaku sampai</th>
                <th scope="col" class="px-3 py-2.5 font-semibold text-right">Nilai</th>
                <th scope="col" class="px-3 py-2.5 font-semibold">Status</th>
                <th scope="col" class="px-5 py-2.5 font-semibold text-right"><span class="sr-only">Tindakan</span></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-stone-100 border-t border-stone-100">
              <tr v-for="b in baris" :key="b.id" class="align-top">
                <td class="px-5 py-3 max-w-[280px]">
                  <Link :href="`/pembelian/penawaran/${b.id}`" class="pnw-tautan pnw-sentuh num">{{ b.nomor }}</Link>
                  <p class="text-stone-500 mt-0.5 truncate" :title="b.perihal">{{ b.perihal }}</p>
                </td>
                <td class="px-3 py-3">
                  <p class="font-semibold text-cam-ink">{{ b.penerima }}</p>
                  <p v-if="b.perusahaan" class="text-stone-500 mt-0.5">{{ b.perusahaan }}</p>
                </td>
                <td class="px-3 py-3 whitespace-nowrap">
                  <p class="num">{{ tglPendek(b.berlaku) }}</p>
                  <p v-if="sisa(b)" class="text-stone-500 mt-0.5">{{ sisa(b) }}</p>
                </td>
                <td class="px-3 py-3 text-right whitespace-nowrap">
                  <p class="num font-semibold text-cam-ink">{{ rupiah(b.total) }}</p>
                  <p class="text-stone-500 mt-0.5">{{ b.butir }} baris</p>
                </td>
                <td class="px-3 py-3"><KepingStatus :status="b.status" :label="b.statusLabel" /></td>
                <td class="px-5 py-3 text-right whitespace-nowrap">
                  <Link :href="`/pembelian/penawaran/${b.id}/cetak`" class="pnw-tautan pnw-sentuh"
                        :aria-label="`Cetak surat ${b.nomor}`">Cetak</Link>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Layar sempit: satu blok per surat, tanpa gulir mendatar. -->
        <ul class="md:hidden divide-y divide-stone-100" :aria-busy="memuat">
          <li v-for="b in baris" :key="b.id" class="px-5 py-3.5">
            <div class="flex items-start justify-between gap-3">
              <Link :href="`/pembelian/penawaran/${b.id}`" class="pnw-tautan pnw-sentuh num break-all">{{ b.nomor }}</Link>
              <KepingStatus :status="b.status" :label="b.statusLabel" />
            </div>
            <p class="font-semibold text-cam-ink text-[12.5px] mt-1.5">{{ b.penerima }}</p>
            <p v-if="b.perusahaan" class="text-[12px] text-stone-500">{{ b.perusahaan }}</p>
            <p class="text-[12px] text-stone-500 mt-0.5">{{ b.perihal }}</p>
            <div class="flex items-end justify-between gap-3 mt-2">
              <p class="text-[12px] text-stone-500">
                Berlaku sampai <span class="num">{{ tglPendek(b.berlaku) }}</span>
                <span v-if="sisa(b)">, {{ sisa(b) }}</span>
              </p>
              <p class="num font-semibold text-cam-ink text-[13px] whitespace-nowrap">{{ rupiah(b.total) }}</p>
            </div>
            <div class="mt-2">
              <Link :href="`/pembelian/penawaran/${b.id}/cetak`" class="pnw-tautan pnw-sentuh text-[12px]"
                    :aria-label="`Cetak surat ${b.nomor}`">Cetak</Link>
            </div>
          </li>
        </ul>

        <p v-if="baris.length >= 300" class="px-5 py-3 text-[12px] text-stone-500 border-t border-stone-100">
          Menampilkan 300 surat terbaru. Persempit dengan penyaring atau pencarian untuk melihat yang lebih lama.
        </p>
      </template>
    </section>
  </div>
</template>
