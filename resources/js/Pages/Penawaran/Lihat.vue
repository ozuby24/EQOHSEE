<script setup lang="ts">
/**
 * Satu surat penawaran: isi, angka, dan tindakan yang boleh dilakukan.
 *
 * Angka yang tampil di sini adalah yang TERSIMPAN dan tercetak
 * (Penawaran::hitungUlang), tidak pernah dihitung ulang oleh layar.
 *
 * Tombol hanya digambar bila server menyebut tindakannya sah (`giliran`,
 * `dapatDiubah`, `dapatDihapus`). Itu bukan penjagaan; penjagaannya di
 * controller. Ini supaya penjual tidak menekan tombol yang pasti ditolak.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { propHalaman } from '../../halaman';
import { useDialog } from '../../dialog';
import Dialog from '../../Components/Dialog.vue';
import KepingStatus from '../../Components/Penawaran/KepingStatus.vue';
import { rincianBertingkat } from '../../hargaBertingkat';
import { TINDAKAN_STATUS, rupiah, sisaBerlaku, tglJam, tglPanjang } from '../../penawaran';

const props = propHalaman();
const { dialog, tanya, batal, lanjut } = useDialog();

const p = computed<any>(() => props.p ?? {});
const penerima = computed<any>(() => p.value.penerima ?? {});
const basis = computed(() => `/pembelian/penawaran/${p.value.id}`);

const giliran = computed<{ status: string; label: string }[]>(() => props.giliran ?? []);

/** Apa artinya status ini bagi penjual, dan apa langkah berikutnya. */
const petunjuk = computed(() => {
  switch (p.value.status) {
    case 'draf':
      return 'Draf masih dapat diubah dan dihapus. Setelah ditandai terkirim, isinya dikunci supaya surat yang diterima pembeli tidak berubah diam-diam.';
    case 'terkirim':
      return 'Isi surat terkunci. Tandai jawaban pembeli, atau tarik kembali ke draf bila ada yang perlu diubah.';
    case 'disetujui':
      return 'Pembeli menyetujui penawaran ini. Surat ini belum menerbitkan tagihan: buat tagihan dari menu Pembelian.';
    case 'ditolak':
      return 'Pembeli menolak penawaran ini. Gandakan untuk menawarkan ulang dengan harga atau diskon lain.';
    case 'kedaluwarsa':
      return props.dapatDiubah
        ? 'Masa berlaku sudah lewat, jadi harga di surat tidak dijamin lagi. Ubah tanggal berlakunya, atau gandakan untuk memakai daftar harga hari ini.'
        : 'Masa berlaku sudah lewat, jadi harga di surat tidak dijamin lagi. Tarik ke draf lalu perpanjang tanggal berlakunya, atau gandakan untuk memakai daftar harga hari ini.';
    default:
      return '';
  }
});

function rincian(b: any): string | null {
  return b.hargaTambahan === null || b.hargaTambahan === undefined || b.disesuaikan
    ? null
    : rincianBertingkat(b.harga, b.hargaTambahan, b.jumlah, rupiah);
}

const tagihan = computed<any>(() => props.tagihan ?? null);

function tagih() {
  router.post(`/pembelian/penawaran/${p.value.id}/tagihan`, {}, { preserveScroll: true });
}

function pindah(status: string) {
  router.post(`${basis.value}/status`, { status }, { preserveScroll: true });
}

function gandakan() {
  router.post(`${basis.value}/gandakan`);
}

async function hapus() {
  const ya = await tanya({
    judul: `Hapus draf ${p.value.nomor}?`,
    pesan: 'Draf dan seluruh barisnya dihapus dan tidak dapat dikembalikan.',
    labelAksi: 'Hapus draf',
    nada: 'bahaya',
  });

  if (ya) router.delete(basis.value);
}

/** Kelas tombol menurut bobotnya: jawaban pembeli lebih tegas daripada pindah status biasa. */
function kelasTombol(status: string): string {
  if (status === 'disetujui') return 'eq-btn-setuju';
  if (status === 'ditolak') return 'eq-btn-tolak';

  return 'eq-btn-lain';
}
</script>

<template>
  <Head :title="props.judul" />

  <div class="space-y-5">

    <section class="flex flex-wrap items-start justify-between gap-4">
      <div class="min-w-0">
        <p class="text-[11.5px] text-stone-400">
          <Link href="/pembelian/penawaran" class="hover:underline">Semua penawaran</Link>
        </p>
        <p class="text-[12.5px] text-stone-500 mt-0.5">
          {{ penerima.nama }}<span v-if="penerima.perusahaan">, {{ penerima.perusahaan }}</span>
        </p>
      </div>
      <KepingStatus :status="p.status" :label="p.statusLabel" />
    </section>

    <!-- Galat dari tindakan sebelumnya (mis. surat terkirim tidak dapat diubah). -->
    <p v-if="props.errors?.status"
       class="rounded-xl border border-red-100 bg-red-50 px-4 py-3 text-[12.5px] font-semibold text-red-700"
       role="alert">{{ props.errors.status }}</p>

    <p v-if="props.errors?.penawaran"
       class="rounded-xl border border-red-100 bg-red-50 px-4 py-3 text-[12.5px] font-semibold text-red-700"
       role="alert">{{ props.errors.penawaran }}</p>

    <div class="grid gap-4 lg:grid-cols-[1.3fr_.7fr] items-start">
      <div class="grid gap-4 min-w-0">

        <!-- ══════════ rincian harga ══════════ -->
        <section class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
          <header class="px-5 py-3.5 border-b border-stone-100 flex items-baseline justify-between gap-3">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Rincian harga</h3>
            <p class="text-[12px] text-stone-500">{{ (p.butir ?? []).length }} baris</p>
          </header>

          <ul class="divide-y divide-stone-100">
            <li v-for="b in (p.butir ?? [])" :key="b.no"
                class="px-5 py-3 grid gap-1 sm:grid-cols-[minmax(0,1fr)_auto] sm:gap-x-6">
              <div class="min-w-0">
                <p class="text-[12.5px] font-semibold text-cam-ink break-words">{{ b.nama }}</p>
                <p v-if="b.keterangan" class="text-[11.5px] text-stone-500 mt-0.5">{{ b.keterangan }}</p>
                <p class="text-[11.5px] text-stone-500 mt-0.5">
                  {{ b.kelompok }}<span v-if="b.masa">, {{ b.masa }}</span><span v-if="b.spesifikasi">, {{ b.spesifikasi }}</span>
                  <span v-if="b.otomatis">, ditambahkan otomatis</span>
                </p>
                <p v-if="b.disesuaikan" class="text-[11.5px] text-amber-700 mt-0.5">Harga disesuaikan dari daftar harga</p>
                <p v-else-if="rincian(b)" class="text-[11.5px] text-stone-500 mt-0.5">{{ rincian(b) }}</p>
              </div>
              <div class="sm:text-right">
                <p class="num text-[12px] text-stone-500">{{ b.jumlah }} x {{ rupiah(b.harga) }}</p>
                <p class="num text-[13px] font-semibold text-cam-ink">{{ rupiah(b.subtotal) }}</p>
              </div>
            </li>
          </ul>

          <dl class="px-5 py-4 grid gap-2 text-[12.5px] border-t border-stone-100">
            <div class="flex items-baseline justify-between gap-3">
              <dt class="text-stone-500">Subtotal</dt>
              <dd class="num font-semibold text-cam-ink">{{ rupiah(p.subtotal) }}</dd>
            </div>
            <div v-if="p.diskon > 0" class="flex items-baseline justify-between gap-3">
              <dt class="text-stone-500 min-w-0 break-words">
                {{ p.diskonLabel }}<span v-if="p.diskonJenis === 'persen' && p.diskonPersen > 0"> {{ p.diskonPersen }}%</span>
              </dt>
              <dd class="num font-semibold text-cam-ink whitespace-nowrap">&minus; {{ rupiah(p.diskon) }}</dd>
            </div>
            <div v-if="p.diskon > 0 && p.ppn > 0" class="flex items-baseline justify-between gap-3">
              <dt class="text-stone-500">Setelah diskon</dt>
              <dd class="num font-semibold text-cam-ink">{{ rupiah(p.dpp) }}</dd>
            </div>
            <div v-if="p.ppn > 0" class="flex items-baseline justify-between gap-3">
              <dt class="text-stone-500">PPN {{ p.ppnPersen }}%</dt>
              <dd class="num font-semibold text-cam-ink">{{ rupiah(p.ppn) }}</dd>
            </div>
          </dl>

          <div class="px-5 py-4 border-t border-stone-100 bg-stone-50 flex items-baseline justify-between gap-3">
            <span class="text-[12.5px] font-semibold text-stone-600">Total penawaran</span>
            <span class="num text-[22px] font-bold text-cam-ink">{{ rupiah(p.total) }}</span>
          </div>
        </section>

        <!-- ══════════ termin ══════════ -->
        <section v-if="(p.termin ?? []).length" class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
          <header class="px-5 py-3.5 border-b border-stone-100">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Termin pembayaran</h3>
          </header>
          <ul class="divide-y divide-stone-100">
            <li v-for="(t, i) in p.termin" :key="i" class="px-5 py-2.5 flex items-baseline gap-3 text-[12.5px]">
              <span class="min-w-0 flex-1">{{ t.label }}</span>
              <span class="num text-stone-500">{{ t.persen }}%</span>
              <span class="num font-semibold text-cam-ink w-32 text-right">{{ rupiah(t.nominal) }}</span>
            </li>
          </ul>
        </section>

        <!-- ══════════ catatan ══════════ -->
        <section v-if="p.catatan" class="rounded-2xl bg-white border border-stone-100 shadow-card">
          <header class="px-5 py-3.5 border-b border-stone-100">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Catatan pada surat</h3>
          </header>
          <p class="px-5 py-4 text-[12.5px] whitespace-pre-line">{{ p.catatan }}</p>
        </section>

        <!-- ══════════ penerima dan surat ══════════ -->
        <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
          <header class="px-5 py-3.5 border-b border-stone-100">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Penerima dan surat</h3>
          </header>
          <dl class="px-5 py-4 grid gap-x-6 gap-y-3 sm:grid-cols-2 text-[12.5px]">
            <div>
              <dt class="text-[11.5px] font-semibold text-stone-500">Penerima</dt>
              <dd class="mt-0.5 text-cam-ink font-semibold">{{ penerima.nama }}</dd>
              <dd v-if="penerima.jabatan" class="text-stone-500">{{ penerima.jabatan }}</dd>
            </div>
            <div v-if="penerima.perusahaan">
              <dt class="text-[11.5px] font-semibold text-stone-500">Perusahaan</dt>
              <dd class="mt-0.5">{{ penerima.perusahaan }}</dd>
            </div>
            <div v-if="penerima.alamat" class="sm:col-span-2">
              <dt class="text-[11.5px] font-semibold text-stone-500">Alamat</dt>
              <dd class="mt-0.5 whitespace-pre-line">{{ penerima.alamat }}</dd>
            </div>
            <div v-if="penerima.email">
              <dt class="text-[11.5px] font-semibold text-stone-500">Surel</dt>
              <dd class="mt-0.5 break-all"><a :href="`mailto:${penerima.email}`" class="pnw-tautan">{{ penerima.email }}</a></dd>
            </div>
            <div v-if="penerima.telepon">
              <dt class="text-[11.5px] font-semibold text-stone-500">Telepon</dt>
              <dd class="mt-0.5">{{ penerima.telepon }}</dd>
            </div>
            <div>
              <dt class="text-[11.5px] font-semibold text-stone-500">Tanggal surat</dt>
              <dd class="mt-0.5">{{ tglPanjang(p.tanggal) }}</dd>
            </div>
            <div>
              <dt class="text-[11.5px] font-semibold text-stone-500">Berlaku sampai</dt>
              <dd class="mt-0.5">
                {{ tglPanjang(p.berlaku) }}
                <span v-if="sisaBerlaku(p.berlaku)" class="text-stone-500">({{ sisaBerlaku(p.berlaku) }})</span>
              </dd>
            </div>
            <div>
              <dt class="text-[11.5px] font-semibold text-stone-500">Dibuat</dt>
              <dd class="mt-0.5">
                {{ tglJam(p.dibuatPada) }}<span v-if="p.dibuatOleh"> oleh {{ p.dibuatOleh }}</span>
              </dd>
            </div>
            <div v-if="p.dikirimPada">
              <dt class="text-[11.5px] font-semibold text-stone-500">Ditandai terkirim</dt>
              <dd class="mt-0.5">{{ tglJam(p.dikirimPada) }}</dd>
            </div>
          </dl>
        </section>
      </div>

      <!-- ══════════ tindakan ══════════ -->
      <aside class="grid gap-4 lg:sticky lg:top-4 min-w-0" aria-label="Tindakan">
        <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
          <header class="px-5 py-3.5 border-b border-stone-100">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Tindakan</h3>
          </header>
          <div class="px-5 py-4 grid gap-3">
            <p class="text-[12px] text-stone-500">{{ petunjuk }}</p>

            <Link :href="`${basis}/cetak`" class="eq-btn-utama w-full">Cetak surat</Link>

            <Link v-if="props.dapatDiubah" :href="`${basis}/ubah`" class="eq-btn-lain w-full">Ubah draf</Link>

            <div v-if="tagihan" class="rounded-xl border border-stone-100 bg-stone-50 px-3.5 py-3 text-[12.5px]">
              <p class="font-bold text-cam-ink">Sudah ditagih</p>
              <Link :href="tagihan.url" class="text-teal-700 font-semibold underline">{{ tagihan.nomor }}</Link>
              <p class="text-stone-500">{{ tagihan.statusLabel }}, {{ rupiah(tagihan.total) }}</p>
              <p class="text-stone-500 mt-1">Status surat terkunci selama tagihan ini masih berlaku.</p>
            </div>
            <button v-else-if="props.dapatDitagih" type="button" class="eq-btn-utama w-full" @click="tagih">
              Buat tagihan dari surat ini
            </button>

            <button v-for="g in giliran" :key="g.status" type="button" class="w-full" :class="kelasTombol(g.status)"
                    @click="pindah(g.status)">
              {{ TINDAKAN_STATUS[g.status] ?? g.label }}
            </button>

            <button type="button" class="eq-btn-lain w-full" @click="gandakan">Gandakan sebagai draf baru</button>
          </div>

          <div v-if="props.dapatDihapus" class="px-5 py-3 border-t border-stone-100">
            <button type="button" class="eq-btn-mini bahaya" @click="hapus">Hapus draf ini</button>
          </div>
        </section>
      </aside>
    </div>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
