<script setup lang="ts">
/**
 * Formulir surat penawaran: buat baru dan ubah draf.
 *
 * ── YANG DIKIRIM DAN YANG TIDAK ──
 *
 * Layar menghitung subtotal, diskon, PPN, dan total supaya penjual melihat
 * hasilnya sebelum menyimpan. Angka-angka itu TIDAK dikirim. Yang dikirim
 * hanya masukan (penerima, baris, persen diskon, persen PPN); server
 * menghitung ulang semuanya lewat Penawaran::hitungUlang(), dan itulah
 * yang tersimpan dan tercetak. Hitungan layar meniru aturan server di
 * penawaran.ts, dan ada uji yang membandingkan keduanya.
 *
 * ── HARGA KATALOG ──
 *
 * Baris katalog dikirim TANPA harga, kecuali penjual sengaja menimpanya.
 * Tanpa penimpa, server memakai Produk::subtotal(): satu-satunya tempat
 * aturan harga bertingkat dan server yang dapat diatur ditulis di server.
 *
 * ── TANGGAL SURAT ──
 *
 * Hanya diisi saat surat dibuat. Nomor surat memuat bulan dan tahunnya,
 * jadi pada surat yang sudah bernomor tanggalnya terkunci.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref } from 'vue';
import { propHalaman } from '../../halaman';
import { rincianBertingkat } from '../../hargaBertingkat';
import Isian from '../../Components/Penawaran/Isian.vue';
import {
  KELOMPOK, hariIni, hitungPratinjau, jumlahTerminBp, rincianTermin, rupiah, satuanBaris, tglPanjang,
  type Baris, type ProdukKatalog,
} from '../../penawaran';

const props = propHalaman();

const edit = computed(() => !!props.penawaran);
const awal = props.nilai ?? {};

const KATA_GANTI = ['{nama}', '{perusahaan}', '{nomor}', '{tanggal}', '{berlaku}', '{total}', '{jam}'];

/* ─────────────────────────── katalog ─────────────────────────── */

const katalog = computed(() => {
  const peta = new Map<number, ProdukKatalog>();

  for (const k of KELOMPOK) {
    for (const p of (props.katalog?.[k.kunci] ?? [])) peta.set(p.id, { ...p, kelompok: k.kunci });
  }

  return peta;
});

const cariProduk = ref('');

const kelompokTampil = computed(() => {
  const q = cariProduk.value.trim().toLowerCase();

  return KELOMPOK.map((k) => ({
    ...k,
    produk: ((props.katalog?.[k.kunci] ?? []) as any[])
      .map((p) => ({ ...p, kelompok: k.kunci }) as ProdukKatalog)
      .filter((p) => !q || `${p.nama} ${p.keterangan ?? ''}`.toLowerCase().includes(q)),
  })).filter((k) => k.produk.length > 0);
});

const adaKatalog = computed(() => katalog.value.size > 0);

/* ─────────────────────────── isian surat ─────────────────────────── */

let kunciTermin = 0;

const f = reactive({
  penerima_nama: awal.penerima_nama ?? '',
  penerima_jabatan: awal.penerima_jabatan ?? '',
  perusahaan: awal.perusahaan ?? '',
  alamat: awal.alamat ?? '',
  email: awal.email ?? '',
  telepon: awal.telepon ?? '',

  perihal: awal.perihal ?? '',
  pembuka: awal.pembuka ?? '',
  penutup: awal.penutup ?? '',
  catatan: awal.catatan ?? '',

  tanggal: awal.tanggal ?? hariIni(),
  berlaku_sampai: awal.berlaku_sampai ?? '',

  diskon_jenis: (awal.diskon_jenis ?? 'persen') as string,
  diskon_persen: (awal.diskon_persen ?? 0) as number | string,
  diskon_nominal: (awal.diskon_nominal ?? 0) as number | string,
  diskon_label: awal.diskon_label ?? '',
  ppn_persen: (awal.ppn_persen ?? 0) as number | string,
  sertakan_pemeliharaan: !!awal.sertakan_pemeliharaan,

  termin: ((awal.termin ?? []) as any[]).map((t) => ({
    kunci: ++kunciTermin, label: String(t.label ?? ''), persen: t.persen as number | string,
  })),
});

/* ─────────────────────────── baris ─────────────────────────── */

let kunciBaris = 0;

function bangunBaris(b: any): Baris {
  const p = b.produk_id != null ? katalog.value.get(b.produk_id) : undefined;

  return {
    kunci: ++kunciBaris,
    produk_id: b.produk_id ?? null,
    kelompok: p?.kelompok ?? null,
    nama: b.nama ?? '',
    keterangan: b.keterangan ?? '',
    jumlah: b.jumlah ?? 1,
    harga: b.harga ?? null,
    cpu: b.cpu ?? p?.aturan?.cpuDasar ?? 1,
    ram: b.ram ?? p?.aturan?.ramDasar ?? 1,
    masa_bulan: b.masa_bulan ?? 0,
    label: b.label,
    /* Produk yang sudah tidak dijual dilewati server saat menyimpan.
       Layar menandainya di barisnya, bukan membiarkannya hilang diam-diam. */
    tersedia: b.produk_id == null ? true : (b.tersedia !== false && !!p),
  };
}

const baris = reactive<Baris[]>(((awal.butir ?? []) as any[]).map(bangunBaris));

const pengumuman = ref('');

function umumkan(teks: string) {
  pengumuman.value = teks;
}

function produkDari(b: Baris): ProdukKatalog | undefined {
  return b.produk_id === null ? undefined : katalog.value.get(b.produk_id);
}

function namaBaris(b: Baris): string {
  if (b.nama.trim()) return b.nama.trim();

  const p = produkDari(b);
  if (p) return p.nama;

  return b.label || (b.produk_id === null ? 'Baris sendiri, belum diberi nama' : 'Produk tidak dikenal');
}

function kelompokNama(b: Baris): string {
  return KELOMPOK.find((k) => k.kunci === b.kelompok)?.nama ?? 'Baris sendiri';
}

function spesifikasi(b: Baris): string {
  return produkDari(b)?.aturan ? `${b.cpu} vCPU, RAM ${b.ram} GB` : '';
}

function dalamSurat(id: number): number {
  return baris.filter((b) => b.produk_id === id).reduce((j, b) => j + b.jumlah, 0);
}

function hargaKatalog(p: ProdukKatalog): string {
  if (p.aturan) return `mulai ${rupiah(p.harga)}`;
  if (p.harga_tambahan !== null && p.harga_tambahan !== undefined) {
    return `${rupiah(p.harga)}, tambahan ${rupiah(p.harga_tambahan)}`;
  }

  return rupiah(p.harga);
}

function tambahProduk(p: ProdukKatalog) {
  const ada = baris.find((b) => b.produk_id === p.id && !p.aturan
    && b.harga === null && !b.nama.trim() && !b.keterangan.trim());

  if (ada) {
    ada.jumlah = Math.min(999, ada.jumlah + 1);
    umumkan(`${p.nama}: jumlah menjadi ${ada.jumlah}.`);

    return;
  }

  baris.push(bangunBaris({ produk_id: p.id, jumlah: 1 }));
  umumkan(`${p.nama} ditambahkan ke surat.`);
}

function tambahSendiri() {
  baris.push(bangunBaris({ produk_id: null, jumlah: 1, harga: null }));
  umumkan('Baris sendiri ditambahkan. Isi nama dan harganya.');

  nextTick(() => {
    const kunci = baris[baris.length - 1]?.kunci;
    (document.getElementById(`pnw-nama-${kunci}`) as HTMLInputElement | null)?.focus();
  });
}

function hapusBaris(i: number) {
  const nama = namaBaris(baris[i]);

  baris.splice(i, 1);
  umumkan(`${nama} dihapus dari surat.`);
}

function ubahJumlah(b: Baris, selisih: number) {
  b.jumlah = Math.max(1, Math.min(999, b.jumlah + selisih));
}

function aturJumlah(b: Baris, e: Event) {
  const n = Math.floor(Number((e.target as HTMLInputElement).value));

  if (Number.isFinite(n) && n >= 1) b.jumlah = Math.min(999, n);
}

function rapikanJumlah(b: Baris, e: Event) {
  (e.target as HTMLInputElement).value = String(b.jumlah);
}

function aturHarga(b: Baris, e: Event) {
  const mentah = (e.target as HTMLInputElement).value;

  if (mentah === '') {
    /* Baris sendiri tanpa harga belum lengkap. Baris katalog yang ditimpa
       dan dikosongkan dibaca nol, bukan "kembali ke katalog": kembali ke
       katalog adalah tombolnya sendiri. */
    b.harga = b.produk_id === null ? null : 0;

    return;
  }

  const n = Math.floor(Number(mentah));

  if (Number.isFinite(n)) b.harga = Math.max(0, Math.min(99_999_999_999, n));
}

function rapikanHarga(b: Baris, e: Event) {
  (e.target as HTMLInputElement).value = b.harga === null ? '' : String(b.harga);
}

function timpaHarga(b: Baris) {
  b.harga = satuanBaris(b, produkDari(b)) ?? 0;
}

function aturMasa(b: Baris, e: Event) {
  const n = Math.floor(Number((e.target as HTMLInputElement).value));

  b.masa_bulan = Number.isFinite(n) ? Math.max(0, Math.min(600, n)) : 0;
}

function rentang(dari: number, sampai: number): number[] {
  return Array.from({ length: sampai - dari + 1 }, (_, i) => dari + i);
}

function rincian(b: Baris): string | null {
  const p = produkDari(b);

  return p && !p.aturan && b.harga === null
    ? rincianBertingkat(p.harga, p.harga_tambahan, b.jumlah, rupiah)
    : null;
}

/* ─────────────────────────── termin ─────────────────────────── */

function tambahTermin() {
  f.termin.push({ kunci: ++kunciTermin, label: '', persen: '' });
}

function isiSetengah() {
  f.termin.splice(0, f.termin.length,
    { kunci: ++kunciTermin, label: 'Uang muka', persen: 50 },
    { kunci: ++kunciTermin, label: 'Pelunasan', persen: 50 });
}

function hapusTermin(i: number) {
  f.termin.splice(i, 1);
}

/* ─────────────────────────── hitung ─────────────────────────── */

const hitung = computed(() => hitungPratinjau({
  baris,
  katalog: katalog.value,
  pemeliharaan: props.pemeliharaan ?? null,
  modulPaket: Number(props.modulPaket ?? 0),
  sertakanPemeliharaan: f.sertakan_pemeliharaan,
  diskonJenis: f.diskon_jenis === 'nominal' ? 'nominal' : 'persen',
  diskonPersen: f.diskon_persen,
  diskonNominal: f.diskon_nominal,
  ppnPersen: f.ppn_persen,
}));

const terminBp = computed(() => jumlahTerminBp(f.termin));
const nominalTermin = computed(() => rincianTermin(hitung.value.total, f.termin));

const labelDiskon = computed(() => {
  const nama = f.diskon_label.trim() || 'Diskon';

  return f.diskon_jenis === 'persen' && Number(f.diskon_persen) > 0
    ? `${nama} ${Number(f.diskon_persen)}%`
    : nama;
});

function subtotalTeks(i: number): string {
  const s = hitung.value.subtotalBaris[i];

  return s === null ? 'Belum lengkap' : rupiah(s);
}

/* ─────────────────────────── yang belum lengkap ─────────────────────────── */

const kendala = computed(() => {
  const k: string[] = [];

  if (!f.penerima_nama.trim()) k.push('Isi nama penerima.');
  if (!f.perihal.trim()) k.push('Isi perihal surat.');

  if (!f.berlaku_sampai) k.push('Isi tanggal berlaku sampai.');
  else if (f.tanggal && f.berlaku_sampai < f.tanggal) k.push('Tanggal berlaku tidak boleh sebelum tanggal surat.');
  else if (edit.value && f.berlaku_sampai < hariIni()) k.push('Tanggal berlaku tidak boleh sudah lewat.');

  const dipakai = baris.filter((b) => b.tersedia !== false);

  if (!dipakai.length) k.push('Tambahkan minimal satu baris yang produknya masih dijual.');

  if (dipakai.some((b) => b.produk_id === null && (!b.nama.trim() || b.harga === null))) {
    k.push('Lengkapi nama dan harga pada baris sendiri.');
  }

  if (f.termin.some((t) => !t.label.trim())) k.push('Beri nama pada setiap termin.');

  if (f.termin.length && terminBp.value !== 10000) {
    const j = terminBp.value / 100;
    k.push(`Jumlah termin harus 100%, sekarang ${j.toLocaleString('id-ID')}%.`);
  }

  return k;
});

/* ─────────────────────────── kirim ─────────────────────────── */

const galat = ref<Record<string, string>>({});
const memproses = ref(false);
const ringkasanGalat = ref<HTMLElement | null>(null);

const pesanGalat = computed(() => [...new Set(Object.values(galat.value))]);

function galatBaris(i: number): string[] {
  return Object.entries(galat.value).filter(([k]) => k.startsWith(`butir.${i}.`)).map(([, v]) => v);
}

function muatan() {
  return {
    penerima_nama: f.penerima_nama.trim(),
    penerima_jabatan: f.penerima_jabatan.trim() || null,
    perusahaan: f.perusahaan.trim() || null,
    alamat: f.alamat.trim() || null,
    email: f.email.trim() || null,
    telepon: f.telepon.trim() || null,

    perihal: f.perihal.trim(),
    pembuka: f.pembuka.trim() || null,
    penutup: f.penutup.trim() || null,
    catatan: f.catatan.trim() || null,

    ...(edit.value ? {} : { tanggal: f.tanggal }),
    berlaku_sampai: f.berlaku_sampai,

    diskon_jenis: f.diskon_jenis,
    diskon_persen: Number(f.diskon_persen) || 0,
    diskon_nominal: Math.max(0, Math.floor(Number(f.diskon_nominal) || 0)),
    diskon_label: f.diskon_label.trim() || null,
    ppn_persen: Number(f.ppn_persen) || 0,
    sertakan_pemeliharaan: f.sertakan_pemeliharaan,

    termin: f.termin.map((t) => ({ label: t.label.trim(), persen: Number(t.persen) })),

    butir: baris.map((b) => {
      const p = produkDari(b);

      return {
        produk_id: b.produk_id,
        nama: b.nama.trim() || null,
        keterangan: b.keterangan.trim() || null,
        jumlah: b.jumlah,
        harga: b.harga,
        cpu: p?.aturan ? b.cpu : null,
        ram: p?.aturan ? b.ram : null,
        masa_bulan: b.produk_id === null ? b.masa_bulan : null,
      };
    }),
  };
}

function simpan() {
  if (memproses.value) return;

  if (kendala.value.length) {
    nextTick(() => ringkasanGalat.value?.focus());

    return;
  }

  const url = edit.value ? `/pembelian/penawaran/${props.penawaran.id}` : '/pembelian/penawaran';
  const opsi = {
    preserveScroll: true,
    onStart: () => { memproses.value = true; galat.value = {}; },
    onError: (e: Record<string, string>) => {
      galat.value = e;
      nextTick(() => ringkasanGalat.value?.focus());
    },
    onFinish: () => { memproses.value = false; },
  };

  if (edit.value) router.put(url, muatan(), opsi);
  else router.post(url, muatan(), opsi);
}

const batalUrl = computed(() => (edit.value ? `/pembelian/penawaran/${props.penawaran.id}` : '/pembelian/penawaran'));
const urlPengaturan = computed(() => props.tautan?.pengaturan ?? '/pembelian/penawaran/pengaturan');
</script>

<template>
  <Head :title="props.judul" />

  <form class="space-y-5" novalidate @submit.prevent="simpan">
    <p class="sr-only" role="status" aria-live="polite">{{ pengumuman }}</p>

    <section class="flex flex-wrap items-center justify-between gap-3">
      <p class="text-[11.5px] text-stone-400">
        <Link :href="batalUrl" class="hover:underline">
          {{ edit ? `Kembali ke ${props.penawaran.nomor}` : 'Semua penawaran' }}
        </Link>
      </p>
      <Link :href="urlPengaturan" class="eq-btn-lain">Pengaturan surat</Link>
    </section>

    <div class="grid gap-4 lg:grid-cols-[1.35fr_.65fr] items-start">
      <div class="grid gap-4 min-w-0">

        <!-- ══════════ penerima ══════════ -->
        <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
          <header class="px-5 py-3.5 border-b border-stone-100">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Penerima</h3>
            <p class="text-[12px] text-stone-500 mt-0.5">Tercetak pada alamat surat dan pembukanya.</p>
          </header>
          <div class="px-5 py-4 grid gap-3 sm:grid-cols-2">
            <Isian id="pnw-penerima" label="Nama penerima" wajib :galat="galat.penerima_nama" v-slot="{ id, desk, salah }">
              <input :id="id" v-model="f.penerima_nama" class="beli-isian" maxlength="150" autocomplete="off"
                     required :aria-invalid="salah" :aria-describedby="desk" />
            </Isian>
            <Isian id="pnw-jabatan" label="Jabatan" :galat="galat.penerima_jabatan" v-slot="{ id, desk, salah }">
              <input :id="id" v-model="f.penerima_jabatan" class="beli-isian" maxlength="150" autocomplete="off"
                     :aria-invalid="salah" :aria-describedby="desk" />
            </Isian>
            <Isian id="pnw-perusahaan" label="Perusahaan" :galat="galat.perusahaan"
                   bantuan="Kosong berarti surat ditujukan kepada nama penerima saja." v-slot="{ id, desk, salah }">
              <input :id="id" v-model="f.perusahaan" class="beli-isian" maxlength="150" autocomplete="off"
                     :aria-invalid="salah" :aria-describedby="desk" />
            </Isian>
            <Isian id="pnw-telepon" label="Telepon" :galat="galat.telepon" v-slot="{ id, desk, salah }">
              <input :id="id" v-model="f.telepon" class="beli-isian" maxlength="40" inputmode="tel" autocomplete="off"
                     :aria-invalid="salah" :aria-describedby="desk" />
            </Isian>
            <Isian id="pnw-email" label="Surel" :galat="galat.email" v-slot="{ id, desk, salah }">
              <input :id="id" v-model="f.email" type="email" class="beli-isian" maxlength="150" autocomplete="off"
                     :aria-invalid="salah" :aria-describedby="desk" />
            </Isian>
            <Isian id="pnw-alamat" label="Alamat" :galat="galat.alamat" class="sm:col-span-2" v-slot="{ id, desk, salah }">
              <textarea :id="id" v-model="f.alamat" rows="2" class="beli-isian" maxlength="500"
                        :aria-invalid="salah" :aria-describedby="desk"></textarea>
            </Isian>
          </div>
        </section>

        <!-- ══════════ surat ══════════ -->
        <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
          <header class="px-5 py-3.5 border-b border-stone-100">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Surat</h3>
          </header>
          <div class="px-5 py-4 grid gap-3 sm:grid-cols-2">
            <Isian id="pnw-perihal" label="Perihal" wajib :galat="galat.perihal" class="sm:col-span-2"
                   v-slot="{ id, desk, salah }">
              <input :id="id" v-model="f.perihal" class="beli-isian" maxlength="200" autocomplete="off"
                     required :aria-invalid="salah" :aria-describedby="desk" />
            </Isian>
            <Isian id="pnw-tanggal" label="Tanggal surat" :galat="galat.tanggal"
                   :bantuan="edit ? 'Terkunci setelah nomor surat terbit.' : 'Nomor surat memuat bulan dan tahun tanggal ini.'"
                   v-slot="{ id, desk, salah }">
              <input :id="id" v-model="f.tanggal" type="date" class="beli-isian" :disabled="edit"
                     :aria-invalid="salah" :aria-describedby="desk" />
            </Isian>
            <Isian id="pnw-berlaku" label="Berlaku sampai" wajib :galat="galat.berlaku_sampai"
                   :bantuan="f.berlaku_sampai ? `Harga dijamin sampai ${tglPanjang(f.berlaku_sampai)}.` : null"
                   v-slot="{ id, desk, salah }">
              <input :id="id" v-model="f.berlaku_sampai" type="date" class="beli-isian"
                     :aria-invalid="salah" :aria-describedby="desk" />
            </Isian>
          </div>
        </section>

        <!-- ══════════ isi penawaran ══════════ -->
        <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
          <header class="px-5 py-3.5 border-b border-stone-100">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Isi penawaran</h3>
            <p class="text-[12px] text-stone-500 mt-0.5">
              Pilih modul dan layanan dari katalog. Harga mengikuti daftar harga hari ini dan boleh disesuaikan per baris.
            </p>
          </header>

          <p v-if="galat.butir" class="mx-5 mt-4 rounded-xl border border-red-100 bg-red-50 px-4 py-3 text-[12.5px] font-semibold text-red-700"
             role="alert">{{ galat.butir }}</p>

          <ul v-if="baris.length" class="divide-y divide-stone-100">
            <li v-for="(b, i) in baris" :key="b.kunci" class="px-5 py-4">
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="text-[13px] font-semibold text-cam-ink break-words">{{ namaBaris(b) }}</p>
                  <p class="text-[11.5px] text-stone-500 mt-0.5">
                    {{ kelompokNama(b) }}<span v-if="spesifikasi(b)">, {{ spesifikasi(b) }}</span>
                    <span v-if="produkDari(b)?.masa">, {{ produkDari(b)?.masa }}</span>
                  </p>
                </div>
                <button type="button" class="eq-btn-mini bahaya shrink-0"
                        :aria-label="`Hapus baris ${namaBaris(b)}`" @click="hapusBaris(i)">Hapus</button>
              </div>

              <p v-if="b.tersedia === false" class="mt-2 text-[12px] font-semibold text-amber-700">
                Produk ini sudah tidak dijual. Baris ini dilewati saat surat disimpan.
              </p>

              <template v-else>
                <div class="mt-3 grid gap-3 sm:grid-cols-[auto_minmax(0,1fr)_auto] sm:items-end">
                  <div>
                    <label :for="`pnw-jml-${b.kunci}`" class="block text-[11.5px] font-semibold text-stone-600 mb-1">Jumlah</label>
                    <div class="inline-flex items-center gap-1.5">
                      <button type="button" class="beli-plusmin disabled:opacity-40 disabled:cursor-not-allowed"
                              :aria-label="`Kurangi jumlah ${namaBaris(b)}`" :disabled="b.jumlah <= 1"
                              @click="ubahJumlah(b, -1)">&minus;</button>
                      <input :id="`pnw-jml-${b.kunci}`" type="number" min="1" max="999" inputmode="numeric"
                             class="beli-isian pnw-angka" style="width:4.5rem" :value="b.jumlah"
                             @input="aturJumlah(b, $event)" @blur="rapikanJumlah(b, $event)" />
                      <button type="button" class="beli-plusmin disabled:opacity-40 disabled:cursor-not-allowed"
                              :aria-label="`Tambah jumlah ${namaBaris(b)}`" :disabled="b.jumlah >= 999"
                              @click="ubahJumlah(b, 1)">+</button>
                    </div>
                  </div>

                  <!-- harga satuan -->
                  <div class="min-w-0">
                    <template v-if="b.produk_id === null">
                      <label :for="`pnw-hrg-${b.kunci}`" class="block text-[11.5px] font-semibold text-stone-600 mb-1">
                        Harga satuan (Rp)<span class="text-red-500" aria-hidden="true"> *</span>
                      </label>
                      <input :id="`pnw-hrg-${b.kunci}`" type="number" min="0" inputmode="numeric" class="beli-isian pnw-angka"
                             :value="b.harga ?? ''" @input="aturHarga(b, $event)" @blur="rapikanHarga(b, $event)" />
                    </template>
                    <template v-else-if="b.harga === null">
                      <p class="text-[11.5px] font-semibold text-stone-600 mb-1">Harga satuan</p>
                      <p class="text-[12.5px]">
                        <span class="num font-semibold text-cam-ink">{{ rupiah(satuanBaris(b, produkDari(b))) }}</span>
                        <span class="text-stone-500">, harga katalog</span>
                      </p>
                      <div class="mt-1">
                        <button type="button" class="pnw-tautan pnw-sentuh text-[12px]" @click="timpaHarga(b)">Ubah harga</button>
                      </div>
                    </template>
                    <template v-else>
                      <label :for="`pnw-hrg-${b.kunci}`" class="block text-[11.5px] font-semibold text-stone-600 mb-1">
                        Harga satuan (Rp), disesuaikan
                      </label>
                      <input :id="`pnw-hrg-${b.kunci}`" type="number" min="0" inputmode="numeric" class="beli-isian pnw-angka"
                             :value="b.harga" @input="aturHarga(b, $event)" @blur="rapikanHarga(b, $event)" />
                      <div class="mt-1">
                        <button type="button" class="pnw-tautan pnw-sentuh text-[12px]" @click="b.harga = null">
                          Kembali ke harga katalog
                        </button>
                      </div>
                    </template>
                  </div>

                  <div class="sm:text-right">
                    <p class="text-[11.5px] font-semibold text-stone-600 mb-1">Subtotal</p>
                    <p class="num text-[14px] font-bold text-cam-ink">{{ subtotalTeks(i) }}</p>
                  </div>
                </div>

                <p v-if="rincian(b)" class="mt-2 text-[11.5px] text-stone-500">{{ rincian(b) }}</p>
                <p v-if="b.harga !== null && b.produk_id !== null" class="mt-2 text-[11.5px] text-amber-700">
                  Harga disesuaikan berlaku untuk setiap satuan. Aturan harga bertingkat katalog tidak dipakai pada baris ini.
                </p>

                <!-- server yang spesifikasinya dapat diatur -->
                <div v-if="produkDari(b)?.aturan" class="mt-3 grid grid-cols-2 gap-3 max-w-sm">
                  <Isian :id="`pnw-cpu-${b.kunci}`" label="vCPU" v-slot="{ id }">
                    <select :id="id" v-model.number="b.cpu" class="beli-isian">
                      <option v-for="n in rentang(produkDari(b)!.aturan!.cpuDasar, produkDari(b)!.aturan!.cpuMaks)"
                              :key="n" :value="n">{{ n }} vCPU</option>
                    </select>
                  </Isian>
                  <Isian :id="`pnw-ram-${b.kunci}`" label="RAM" v-slot="{ id }">
                    <select :id="id" v-model.number="b.ram" class="beli-isian">
                      <option v-for="n in rentang(produkDari(b)!.aturan!.ramDasar, produkDari(b)!.aturan!.ramMaks)"
                              :key="n" :value="n">{{ n }} GB</option>
                    </select>
                  </Isian>
                </div>

                <!-- baris sendiri: nama, keterangan, masa berlaku selalu tampak -->
                <div v-if="b.produk_id === null" class="mt-3 grid gap-3 sm:grid-cols-2">
                  <Isian :id="`pnw-nama-${b.kunci}`" label="Nama baris" wajib v-slot="{ id }">
                    <input :id="id" v-model="b.nama" class="beli-isian" maxlength="200" autocomplete="off" />
                  </Isian>
                  <Isian :id="`pnw-masa-${b.kunci}`" label="Masa berlaku (bulan)"
                         bantuan="Isi 0 bila sekali bayar tanpa masa berlaku." v-slot="{ id }">
                    <input :id="id" type="number" min="0" max="600" inputmode="numeric" class="beli-isian pnw-angka"
                           :value="b.masa_bulan" @input="aturMasa(b, $event)" />
                  </Isian>
                  <Isian :id="`pnw-ket-${b.kunci}`" label="Keterangan" class="sm:col-span-2" v-slot="{ id }">
                    <textarea :id="id" v-model="b.keterangan" rows="2" class="beli-isian" maxlength="1000"></textarea>
                  </Isian>
                </div>

                <!-- baris katalog: nama dan keterangan boleh ditimpa, tersembunyi sampai dibutuhkan -->
                <details v-else class="mt-3">
                  <summary class="pnw-tautan text-[12px] inline-block">Ubah nama dan keterangan di surat</summary>
                  <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    <Isian :id="`pnw-nama-${b.kunci}`" label="Nama di surat"
                           bantuan="Kosong berarti memakai nama katalog." v-slot="{ id }">
                      <input :id="id" v-model="b.nama" class="beli-isian" maxlength="200" autocomplete="off"
                             :placeholder="produkDari(b)?.nama" />
                    </Isian>
                    <Isian :id="`pnw-ket-${b.kunci}`" label="Keterangan di surat"
                           bantuan="Kosong berarti memakai keterangan katalog." v-slot="{ id }">
                      <textarea :id="id" v-model="b.keterangan" rows="2" class="beli-isian" maxlength="1000"
                                :placeholder="produkDari(b)?.keterangan ?? ''"></textarea>
                    </Isian>
                  </div>
                </details>
              </template>

              <p v-for="g in galatBaris(i)" :key="g" class="mt-2 text-[12px] font-semibold text-red-600" role="alert">{{ g }}</p>
            </li>

            <!-- pemeliharaan otomatis, hanya baca -->
            <li v-if="hitung.otomatis" class="px-5 py-4 bg-stone-50">
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="text-[13px] font-semibold text-cam-ink break-words">{{ hitung.otomatis.nama }}</p>
                  <p class="text-[11.5px] text-stone-500 mt-0.5">
                    Ditambahkan otomatis: {{ hitung.otomatis.jumlah }} kelipatan x {{ rupiah(hitung.otomatis.harga) }}.
                    Matikan di bagian pemeliharaan di bawah.
                  </p>
                </div>
                <p class="num text-[14px] font-bold text-cam-ink shrink-0">{{ rupiah(hitung.otomatis.subtotal) }}</p>
              </div>
            </li>
          </ul>

          <div v-else class="eq-kosong">
            <strong>Surat ini belum berisi apa pun</strong>
            <p>
              Tambahkan modul atau layanan dari katalog di bawah, atau buat baris sendiri untuk pekerjaan
              yang tidak ada di katalog.
            </p>
          </div>

          <!-- katalog -->
          <div class="border-t border-stone-100 px-5 py-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
              <h4 class="text-[12.5px] font-bold text-cam-ink">Tambah dari katalog</h4>
              <div class="w-full sm:w-60">
                <label for="pnw-cari-produk" class="block text-[11.5px] font-semibold text-stone-600 mb-1">Cari produk</label>
                <input id="pnw-cari-produk" v-model="cariProduk" type="search" class="beli-isian" autocomplete="off"
                       placeholder="Nama modul atau layanan" />
              </div>
            </div>

            <div v-if="adaKatalog" class="pnw-katalog mt-3 rounded-xl border border-stone-100" tabindex="0"
                 role="region" aria-label="Daftar produk katalog">
              <template v-for="k in kelompokTampil" :key="k.kunci">
                <p class="px-4 py-2 text-[11.5px] font-semibold text-stone-500 bg-stone-50 border-b border-stone-100">{{ k.nama }}</p>
                <div v-for="p in k.produk" :key="p.id"
                     class="px-4 py-3 flex items-start justify-between gap-3 border-b border-stone-100 last:border-b-0">
                  <div class="min-w-0">
                    <p class="text-[12.5px] font-semibold text-cam-ink">{{ p.nama }}</p>
                    <p v-if="p.keterangan" class="text-[11.5px] text-stone-500 mt-0.5 line-clamp-2">{{ p.keterangan }}</p>
                    <p class="text-[12px] mt-1">
                      <span class="num font-semibold text-cam-ink">{{ hargaKatalog(p) }}</span>
                      <span class="text-stone-500">, {{ p.masa }}</span>
                    </p>
                  </div>
                  <div class="shrink-0 text-right">
                    <button type="button" class="eq-btn-lain" :aria-label="`Tambahkan ${p.nama} ke surat`"
                            @click="tambahProduk(p)">Tambah</button>
                    <p v-if="dalamSurat(p.id)" class="text-[11.5px] text-emerald-700 mt-1">
                      {{ dalamSurat(p.id) }} di surat
                    </p>
                  </div>
                </div>
              </template>
              <p v-if="!kelompokTampil.length" class="px-4 py-4 text-[12.5px] text-stone-500">
                Tidak ada produk yang cocok dengan "{{ cariProduk.trim() }}". Hapus kata kunci untuk melihat semuanya.
              </p>
            </div>
            <p v-else class="mt-3 text-[12.5px] text-stone-500">
              Katalog belum memuat produk yang dijual. Isi katalog di menu Katalog produk, atau buat baris sendiri.
            </p>

            <button type="button" class="eq-btn-lain mt-3" @click="tambahSendiri">Tambah baris sendiri</button>
          </div>
        </section>

        <!-- ══════════ diskon, pajak, pemeliharaan ══════════ -->
        <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
          <header class="px-5 py-3.5 border-b border-stone-100">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Diskon, pajak, dan pemeliharaan</h3>
          </header>
          <div class="px-5 py-4 grid gap-4">
            <div>
              <p id="pnw-jenis-diskon" class="text-[11.5px] font-semibold text-stone-600 mb-1">Jenis diskon</p>
              <div class="flex flex-wrap gap-1.5" role="group" aria-labelledby="pnw-jenis-diskon">
                <button type="button" class="eq-saring" :class="{ aktif: f.diskon_jenis === 'persen' }"
                        :aria-pressed="f.diskon_jenis === 'persen'" @click="f.diskon_jenis = 'persen'">Persen</button>
                <button type="button" class="eq-saring" :class="{ aktif: f.diskon_jenis === 'nominal' }"
                        :aria-pressed="f.diskon_jenis === 'nominal'" @click="f.diskon_jenis = 'nominal'">Nominal rupiah</button>
              </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
              <Isian v-if="f.diskon_jenis === 'persen'" id="pnw-diskon-persen" label="Diskon (%)"
                     :galat="galat.diskon_persen" bantuan="Boleh pecahan, mis. 7,5." v-slot="{ id, desk, salah }">
                <input :id="id" v-model="f.diskon_persen" type="number" min="0" max="100" step="0.01" inputmode="decimal"
                       class="beli-isian pnw-angka" :aria-invalid="salah" :aria-describedby="desk" />
              </Isian>
              <Isian v-else id="pnw-diskon-nominal" label="Diskon (Rp)" :galat="galat.diskon_nominal"
                     bantuan="Tidak pernah melebihi subtotal." v-slot="{ id, desk, salah }">
                <input :id="id" v-model="f.diskon_nominal" type="number" min="0" step="1" inputmode="numeric"
                       class="beli-isian pnw-angka" :aria-invalid="salah" :aria-describedby="desk" />
              </Isian>
              <Isian id="pnw-diskon-label" label="Keterangan diskon" :galat="galat.diskon_label"
                     bantuan="Tercetak di baris diskon. Kosong berarti tertulis Diskon." v-slot="{ id, desk, salah }">
                <input :id="id" v-model="f.diskon_label" class="beli-isian" maxlength="100" autocomplete="off"
                       placeholder="Diskon" :aria-invalid="salah" :aria-describedby="desk" />
              </Isian>
              <Isian id="pnw-ppn" label="PPN (%)" :galat="galat.ppn_persen"
                     bantuan="Isi 0 bila harga tidak dikenai PPN. Nilai awal dari pengaturan surat." v-slot="{ id, desk, salah }">
                <input :id="id" v-model="f.ppn_persen" type="number" min="0" max="100" step="0.01" inputmode="decimal"
                       class="beli-isian pnw-angka" :aria-invalid="salah" :aria-describedby="desk" />
              </Isian>
            </div>

            <div v-if="props.pemeliharaan" class="flex items-start justify-between gap-4 border-t border-stone-100 pt-4">
              <div class="min-w-0">
                <p id="pnw-pelihara" class="text-[12.5px] font-semibold text-cam-ink">Biaya pemeliharaan tahunan</p>
                <p class="text-[12px] text-stone-500 mt-0.5">
                  Dihitung otomatis dari jumlah modul dalam surat: {{ rupiah(props.pemeliharaan.harga) }}
                  untuk setiap kelipatan {{ props.pemeliharaan.modulPerBlok }} modul.
                </p>
              </div>
              <button type="button" role="switch" aria-labelledby="pnw-pelihara" :aria-checked="f.sertakan_pemeliharaan"
                      class="harga-sakelar shrink-0"
                      :class="f.sertakan_pemeliharaan ? 'harga-sakelar-hidup' : 'harga-sakelar-mati'"
                      @click="f.sertakan_pemeliharaan = !f.sertakan_pemeliharaan">
                {{ f.sertakan_pemeliharaan ? 'Ya' : 'Tidak' }}
              </button>
            </div>
          </div>
        </section>

        <!-- ══════════ termin ══════════ -->
        <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
          <header class="px-5 py-3.5 border-b border-stone-100">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Termin pembayaran</h3>
            <p class="text-[12px] text-stone-500 mt-0.5">
              Kosongkan bila dibayar sekali. Jumlah persennya harus tepat 100.
            </p>
          </header>

          <p v-if="galat.termin" class="mx-5 mt-4 rounded-xl border border-red-100 bg-red-50 px-4 py-3 text-[12.5px] font-semibold text-red-700"
             role="alert">{{ galat.termin }}</p>

          <ul v-if="f.termin.length" class="divide-y divide-stone-100">
            <li v-for="(t, i) in f.termin" :key="t.kunci" class="px-5 py-3 grid gap-3 sm:grid-cols-[minmax(0,1fr)_7rem_auto_auto] sm:items-end">
              <Isian :id="`pnw-tl-${t.kunci}`" label="Nama termin" v-slot="{ id }">
                <input :id="id" v-model="t.label" class="beli-isian" maxlength="100" autocomplete="off"
                       placeholder="Uang muka" />
              </Isian>
              <Isian :id="`pnw-tp-${t.kunci}`" label="Persen" v-slot="{ id }">
                <input :id="id" v-model="t.persen" type="number" min="0.01" max="100" step="0.01" inputmode="decimal"
                       class="beli-isian pnw-angka" />
              </Isian>
              <p class="num text-[12.5px] font-semibold text-cam-ink sm:pb-2 sm:text-right whitespace-nowrap">
                {{ rupiah(nominalTermin[i]?.nominal ?? 0) }}
              </p>
              <button type="button" class="eq-btn-mini bahaya sm:mb-0.5" :aria-label="`Hapus termin ${t.label || i + 1}`"
                      @click="hapusTermin(i)">Hapus</button>
            </li>
          </ul>

          <div class="px-5 py-3 flex flex-wrap items-center gap-2" :class="f.termin.length ? 'border-t border-stone-100' : ''">
            <button type="button" class="eq-btn-lain" @click="tambahTermin">Tambah termin</button>
            <button type="button" class="eq-btn-lain" @click="isiSetengah">Isi 50% dan 50%</button>
            <p v-if="f.termin.length" class="text-[12px] ml-auto"
               :class="terminBp === 10000 ? 'text-emerald-700' : 'text-red-600 font-semibold'">
              Jumlah {{ (terminBp / 100).toLocaleString('id-ID') }}%
              <span v-if="terminBp !== 10000">, harus 100%</span>
            </p>
          </div>
        </section>

        <!-- ══════════ kalimat surat ══════════ -->
        <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
          <header class="px-5 py-3.5 border-b border-stone-100">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Kalimat surat</h3>
            <p class="text-[12px] text-stone-500 mt-0.5">
              Pembuka dan penutup yang dikosongkan memakai teks dari
              <Link :href="urlPengaturan" class="pnw-tautan">pengaturan surat</Link>.
            </p>
          </header>
          <div class="px-5 py-4 grid gap-3">
            <Isian id="pnw-pembuka" label="Pembuka" :galat="galat.pembuka" v-slot="{ id, desk, salah }">
              <textarea :id="id" v-model="f.pembuka" rows="4" class="beli-isian" maxlength="3000"
                        :placeholder="props.teksBawaan?.pembuka" :aria-invalid="salah" :aria-describedby="desk"></textarea>
            </Isian>
            <Isian id="pnw-penutup" label="Penutup" :galat="galat.penutup" v-slot="{ id, desk, salah }">
              <textarea :id="id" v-model="f.penutup" rows="3" class="beli-isian" maxlength="3000"
                        :placeholder="props.teksBawaan?.penutup" :aria-invalid="salah" :aria-describedby="desk"></textarea>
            </Isian>
            <Isian id="pnw-catatan" label="Catatan khusus surat ini" :galat="galat.catatan" v-slot="{ id, desk, salah }">
              <textarea :id="id" v-model="f.catatan" rows="3" class="beli-isian" maxlength="3000"
                        placeholder="Tercetak di bawah rincian harga. Kosong berarti tidak ada catatan."
                        :aria-invalid="salah" :aria-describedby="desk"></textarea>
            </Isian>
            <p class="text-[11.5px] text-stone-500">
              Kata ganti yang diisi otomatis:
              <code v-for="(k, i) in KATA_GANTI" :key="k" class="num">{{ k }}<span v-if="i < KATA_GANTI.length - 1">, </span></code>.
            </p>
          </div>
        </section>
      </div>

      <!-- ══════════ ringkasan ══════════ -->
      <aside class="grid gap-4 lg:sticky lg:top-4 min-w-0" aria-label="Ringkasan surat">
        <section class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
          <header class="px-5 py-3.5 border-b border-stone-100">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Ringkasan</h3>
          </header>
          <dl class="px-5 py-4 grid gap-2 text-[12.5px]">
            <div class="flex items-baseline justify-between gap-3">
              <dt class="text-stone-500">Subtotal</dt>
              <dd class="num font-semibold text-cam-ink">{{ rupiah(hitung.subtotal) }}</dd>
            </div>
            <div v-if="hitung.diskon > 0" class="flex items-baseline justify-between gap-3">
              <dt class="text-stone-500 min-w-0 break-words">{{ labelDiskon }}</dt>
              <dd class="num font-semibold text-cam-ink whitespace-nowrap">&minus; {{ rupiah(hitung.diskon) }}</dd>
            </div>
            <div v-if="hitung.diskon > 0 && hitung.ppn > 0" class="flex items-baseline justify-between gap-3">
              <dt class="text-stone-500">Setelah diskon</dt>
              <dd class="num font-semibold text-cam-ink">{{ rupiah(hitung.dpp) }}</dd>
            </div>
            <div v-if="hitung.ppn > 0" class="flex items-baseline justify-between gap-3">
              <dt class="text-stone-500">PPN {{ Number(f.ppn_persen) }}%</dt>
              <dd class="num font-semibold text-cam-ink">{{ rupiah(hitung.ppn) }}</dd>
            </div>
          </dl>
          <div class="px-5 py-4 border-t border-stone-100 bg-stone-50">
            <p class="text-[11.5px] font-semibold text-stone-500">Total penawaran</p>
            <p class="num text-[28px] leading-tight font-bold text-cam-ink mt-0.5 break-words">{{ rupiah(hitung.total) }}</p>
            <p class="text-[11.5px] text-stone-500 mt-1">
              {{ baris.filter((b) => b.tersedia !== false).length + (hitung.otomatis ? 1 : 0) }} baris<span
                v-if="hitung.modul > 0">, {{ hitung.modul }} modul</span>
            </p>
          </div>
        </section>

        <p class="text-[11.5px] text-stone-500">
          Angka di sini pratinjau. Saat disimpan, server menghitung ulang semuanya dari daftar harga, dan
          nomor surat terbit pada saat itu.
        </p>

        <!-- Yang menghalangi penyimpanan, dan galat dari server -->
        <div ref="ringkasanGalat" tabindex="-1" class="outline-none">
          <div v-if="pesanGalat.length" class="rounded-xl border border-red-100 bg-red-50 px-4 py-3" role="alert">
            <p class="text-[12.5px] font-semibold text-red-700">Surat belum dapat disimpan</p>
            <ul class="mt-1 list-disc pl-4 text-[12px] text-red-700 space-y-0.5">
              <li v-for="g in pesanGalat" :key="g">{{ g }}</li>
            </ul>
          </div>
          <div v-else-if="kendala.length" class="rounded-xl border border-amber-100 bg-amber-50 px-4 py-3">
            <p class="text-[12.5px] font-semibold text-amber-800">Masih perlu dilengkapi</p>
            <ul class="mt-1 list-disc pl-4 text-[12px] text-amber-800 space-y-0.5">
              <li v-for="k in kendala" :key="k">{{ k }}</li>
            </ul>
          </div>
        </div>

        <div class="eq-btn-baris">
          <Link :href="batalUrl" class="eq-btn-lain">Batal</Link>
          <button type="submit" class="eq-btn-utama" :disabled="kendala.length > 0 || memproses">
            {{ memproses ? 'Menyimpan...' : (edit ? 'Simpan perubahan' : 'Simpan sebagai draf') }}
          </button>
        </div>
      </aside>
    </div>
  </form>
</template>
