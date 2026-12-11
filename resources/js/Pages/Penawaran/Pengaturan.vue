<script setup lang="ts">
/**
 * Pengaturan surat penawaran: apa yang tertulis di setiap surat kecuali
 * penjual menggantinya untuk satu surat saja.
 *
 * Layar ini hanya menyunting teks dan pilihan. Nomor rekening sengaja tidak
 * ada di sini: ia dibaca dari konfigurasi server (lihat PenawaranController),
 * supaya satu sesi admin yang dibajak tidak dapat mengganti rekening tujuan
 * pembayaran pada surat yang akan dikirim ke pembeli.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref, shallowRef } from 'vue';
import { propHalaman } from '../../halaman';
import { useDialog } from '../../dialog';
import Dialog from '../../Components/Dialog.vue';
import Isian from '../../Components/Penawaran/Isian.vue';
import Sakelar from '../../Components/Penawaran/Sakelar.vue';
import { hariIni, tglPanjang } from '../../penawaran';

interface Isi {
  awalan_nomor: string;
  masa_berlaku_hari: string | number;
  ppn_persen: string | number;
  kota: string;
  alamat: string;
  penandatangan_nama: string;
  penandatangan_jabatan: string;
  perihal: string;
  pembuka: string;
  penutup: string;
  judul_sampul: string;
  jaminan_judul: string;
  jaminan: string;
  tentang: string;
  ruang_lingkup: string;
  tidak_termasuk: string;
  syarat: string;
  pembayaran: string;
  langkah: string;
  catatan_kaki: string;
  tampilkan_rekening: boolean;
  lembar_persetujuan: boolean;
  sertakan_pemeliharaan: boolean;
  ttd_otomatis: boolean;
}

type KunciTeks = {
  [K in keyof Isi]: Isi[K] extends string ? K : never;
}[keyof Isi];

const props = propHalaman();
const { dialog, tanya, batal, lanjut } = useDialog();

const tersimpan = (props.nilai ?? {}) as Record<string, string>;
const bawaan = (props.bawaan ?? {}) as Record<string, string>;

const f = reactive<Isi>({
  awalan_nomor: tersimpan.awalan_nomor ?? '',
  masa_berlaku_hari: tersimpan.masa_berlaku_hari ?? '',
  ppn_persen: tersimpan.ppn_persen ?? '',
  kota: tersimpan.kota ?? '',
  alamat: tersimpan.alamat ?? '',
  penandatangan_nama: tersimpan.penandatangan_nama ?? '',
  penandatangan_jabatan: tersimpan.penandatangan_jabatan ?? '',
  perihal: tersimpan.perihal ?? '',
  pembuka: tersimpan.pembuka ?? '',
  penutup: tersimpan.penutup ?? '',
  judul_sampul: tersimpan.judul_sampul ?? '',
  jaminan_judul: tersimpan.jaminan_judul ?? '',
  jaminan: tersimpan.jaminan ?? '',
  tentang: tersimpan.tentang ?? '',
  ruang_lingkup: tersimpan.ruang_lingkup ?? '',
  tidak_termasuk: tersimpan.tidak_termasuk ?? '',
  syarat: tersimpan.syarat ?? '',
  pembayaran: tersimpan.pembayaran ?? '',
  langkah: tersimpan.langkah ?? '',
  catatan_kaki: tersimpan.catatan_kaki ?? '',
  tampilkan_rekening: tersimpan.tampilkan_rekening === '1',
  lembar_persetujuan: tersimpan.lembar_persetujuan === '1',
  sertakan_pemeliharaan: tersimpan.sertakan_pemeliharaan === '1',
  ttd_otomatis: tersimpan.ttd_otomatis === '1',
});

/** Kolom kosong tetap kosong; angka kosong tidak diam-diam menjadi 0. */
const angka = (v: string | number): string | number => (v === '' || v === null || v === undefined ? '' : Number(v));

function muatan() {
  return {
    awalan_nomor: f.awalan_nomor.trim(),
    masa_berlaku_hari: angka(f.masa_berlaku_hari),
    ppn_persen: angka(f.ppn_persen),
    kota: f.kota,
    alamat: f.alamat,
    penandatangan_nama: f.penandatangan_nama,
    penandatangan_jabatan: f.penandatangan_jabatan,
    perihal: f.perihal,
    pembuka: f.pembuka,
    penutup: f.penutup,
    judul_sampul: f.judul_sampul,
    jaminan_judul: f.jaminan_judul,
    jaminan: f.jaminan,
    tentang: f.tentang,
    ruang_lingkup: f.ruang_lingkup,
    tidak_termasuk: f.tidak_termasuk,
    syarat: f.syarat,
    pembayaran: f.pembayaran,
    langkah: f.langkah,
    catatan_kaki: f.catatan_kaki,
    tampilkan_rekening: f.tampilkan_rekening,
    lembar_persetujuan: f.lembar_persetujuan,
    sertakan_pemeliharaan: f.sertakan_pemeliharaan,
    ttd_otomatis: f.ttd_otomatis,
  };
}

/* ── keadaan simpan ───────────────────────────────────────── */

const awal = ref(JSON.stringify(muatan()));
const berubah = computed(() => JSON.stringify(muatan()) !== awal.value);
const menyimpan = ref(false);
const ringkasan = ref<HTMLElement | null>(null);

const galat = computed<Record<string, string>>(() => props.errors ?? {});

/** Nama penandatangan terisi dengan nama selain Eqohsee: goresan yang dicetak bukan milik orang itu. */
const penandatanganLain = computed(() => {
  const nama = f.penandatangan_nama.trim().toLocaleLowerCase('id');

  return nama !== '' && nama !== 'eqohsee';
});

const LABEL: Record<string, string> = {
  awalan_nomor: 'Awalan nomor surat',
  masa_berlaku_hari: 'Masa berlaku',
  ppn_persen: 'PPN',
  kota: 'Kota surat',
  alamat: 'Alamat pada kop',
  penandatangan_nama: 'Nama penandatangan',
  penandatangan_jabatan: 'Jabatan penandatangan',
  perihal: 'Perihal bawaan',
  pembuka: 'Kalimat pembuka',
  penutup: 'Kalimat penutup',
  judul_sampul: 'Judul sampul',
  jaminan_judul: 'Judul panel jaminan',
  jaminan: 'Jaminan',
  tentang: 'Tentang EQOHSEE',
  ruang_lingkup: 'Ruang lingkup',
  tidak_termasuk: 'Tidak termasuk',
  syarat: 'Ketentuan',
  pembayaran: 'Cara pembayaran',
  langkah: 'Langkah sesudah disetujui',
  catatan_kaki: 'Catatan kaki',
  tampilkan_rekening: 'Rekening bank',
  lembar_persetujuan: 'Kolom persetujuan pembeli',
  sertakan_pemeliharaan: 'Pemeliharaan otomatis',
  ttd_otomatis: 'Tanda tangan dan stempel otomatis',
};

const kendala = computed(() =>
  Object.entries(galat.value).map(([kunci, pesan]) => ({ kunci, label: LABEL[kunci] ?? kunci, pesan: String(pesan) })),
);

function simpan() {
  if (menyimpan.value) return;

  router.put('/pembelian/penawaran/pengaturan', muatan(), {
    preserveScroll: true,
    onStart: () => { menyimpan.value = true; },
    onFinish: () => { menyimpan.value = false; },
    onSuccess: () => { awal.value = JSON.stringify(muatan()); },
    onError: () => { nextTick(() => ringkasan.value?.focus()); },
  });
}

/** Lompat ke kolom yang bermasalah dari daftar galat. */
function fokus(kunci: string) {
  document.getElementById(`pnw-set-${kunci}`)?.focus();
}

/* ── contoh yang mengikuti isian ──────────────────────────── */

const ROMAWI = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

/** Bentuk nomor surat, sama dengan Penawaran::bentukNomor: awalan dipangkas dari "/" dan spasi di ujungnya. */
const contohNomor = computed(() => {
  const [tahun, bulan] = hariIni().split('-');
  const awalan = f.awalan_nomor.replace(/^[/ ]+|[/ ]+$/g, '') || 'EQO/PNW';

  return `001/${awalan}/${ROMAWI[Number(bulan) - 1] ?? ''}/${tahun}`;
});

const contohTanggal = computed(() => {
  const kota = f.kota.trim();

  return kota ? `${kota}, ${tglPanjang(hariIni())}` : tglPanjang(hariIni());
});

/* ── teks bawaan ──────────────────────────────────────────── */

const bisaDikembalikan = (k: KunciTeks) => (bawaan[k] ?? '') !== '' && f[k] !== bawaan[k];

async function pakaiBawaan(k: KunciTeks) {
  /* Hanya bertanya bila ada ketikan yang belum disimpan dan akan hilang. */
  if (f[k] !== String(tersimpan[k] ?? '')) {
    const ya = await tanya({
      judul: `Ganti ${LABEL[k].toLowerCase()} dengan teks bawaan?`,
      pesan: 'Perubahan yang Anda ketik di kolom ini belum disimpan dan akan hilang.',
      labelAksi: 'Pakai teks bawaan',
      nada: 'utama',
    });

    if (!ya) return;
  }

  f[k] = bawaan[k];
}

/* ── isi contoh ───────────────────────────────────────────── */

/**
 * Contoh untuk kolom janji dan cakupan. Surat bernomor dapat ditagih
 * penerimanya, jadi contoh ini tidak pernah terisi sendiri: ia hanya
 * mengisi kolom yang kosong, atas perintah pengguna, dan tidak tersimpan
 * sebelum pengguna menekan Simpan. Angka di dalamnya (masa garansi, lama
 * pengerjaan, dana kembali) adalah contoh, bukan fakta tentang usaha siapa pun.
 */
const CONTOH: Partial<Record<KunciTeks, string>> = {
  jaminan: [
    'Waktu pengerjaan | Pemasangan dan konfigurasi selesai dalam 7 sampai 14 hari kerja sejak data dan akses lengkap.',
    'Garansi aplikasi | Cacat pada aplikasi diperbaiki tanpa biaya selama 3 bulan sejak serah terima.',
    'Dukungan | Pembaruan dan bantuan teknis selama 12 bulan sejak serah terima.',
    'Dana kembali | Dana dikembalikan penuh bila pemasangan gagal karena kesalahan pihak kami.',
  ].join('\n'),
  ruang_lingkup: [
    'Penyediaan akses platform EQOHSEE untuk modul yang tercantum pada rincian harga.',
    'Pengaturan awal perusahaan, pengguna, dan hak akses.',
    'Migrasi data awal dari berkas yang kami terima.',
    'Pelatihan untuk administrator.',
  ].join('\n'),
  tidak_termasuk: [
    'Perangkat keras di lokasi kerja.',
    'Jaringan dan sambungan internet di lokasi kerja.',
    'Biaya perjalanan dan akomodasi di luar wilayah kerja kami.',
    'Sertifikasi pihak ketiga dan jasa audit eksternal.',
  ].join('\n'),
};

/** Ketentuan tambahan: ditempelkan sesudah ketentuan bawaan, tidak menggantikannya. */
const CONTOH_SYARAT = 'Batasan tanggung jawab | Aplikasi ini alat bantu pemenuhan kewajiban keselamatan, '
  + 'bukan pengganti kewajiban hukum dan bukan jaminan lulus audit. '
  + 'Tanggung jawab penerapan dan pelaporan tetap pada perusahaan.';

/** Kolom yang boleh diisi contoh: yang kosong, dan ketentuan yang masih sama dengan teks bawaan. */
const kolomContoh = computed<KunciTeks[]>(() => [
  ...(Object.keys(CONTOH) as KunciTeks[]).filter((k) => f[k].trim() === ''),
  ...(f.syarat.trim() === '' || f.syarat === bawaan.syarat ? (['syarat'] as KunciTeks[]) : []),
]);

const terisiContoh = ref<string[]>([]);

function isiContoh() {
  const diisi = [...kolomContoh.value];

  for (const k of diisi) {
    f[k] = k === 'syarat' ? [bawaan.syarat ?? '', CONTOH_SYARAT].filter((t) => t !== '').join('\n') : (CONTOH[k] ?? '');
  }

  terisiContoh.value = diisi.map((k) => LABEL[k].toLowerCase());
}

/* ── kata ganti ───────────────────────────────────────────── */

/** Hanya kolom yang melewati penggantian kata di peladen (susunCetak) yang menerima kata ganti. */
const KOLOM_KATA = [
  'pembuka', 'penutup', 'judul_sampul', 'jaminan', 'tentang', 'ruang_lingkup', 'tidak_termasuk', 'syarat', 'pembayaran', 'langkah',
] as const;
type KolomKata = (typeof KOLOM_KATA)[number];
type ElemenTeks = HTMLTextAreaElement | HTMLInputElement;

const terakhir = shallowRef<{ kunci: KolomKata; el: ElemenTeks } | null>(null);

function catat(kunci: KolomKata, e: FocusEvent) {
  terakhir.value = { kunci, el: e.target as ElemenTeks };
}

const daftarKata = computed(() => Object.entries((props.kataGanti ?? {}) as Record<string, string>));

async function sisipkan(kata: string) {
  const t = terakhir.value;
  if (!t) return;

  const teks = f[t.kunci];
  const dari = t.el.selectionStart ?? teks.length;
  const sampai = t.el.selectionEnd ?? dari;

  f[t.kunci] = teks.slice(0, dari) + kata + teks.slice(sampai);

  await nextTick();
  t.el.focus();
  t.el.setSelectionRange(dari + kata.length, dari + kata.length);
}

const namaKolom = computed(() => (terakhir.value ? LABEL[terakhir.value.kunci] : null));
</script>

<template>
  <Head :title="props.judul" />

  <form id="pnw-pengaturan" novalidate class="grid gap-4 lg:grid-cols-[1.3fr_.7fr] items-start"
        @submit.prevent="simpan">

    <div class="grid gap-4 min-w-0">

      <!-- ══════════ penomoran dan harga awal ══════════ -->
      <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
        <header class="px-5 py-3.5 border-b border-stone-100">
          <h3 class="text-[13.5px] font-bold text-cam-ink">Penomoran dan harga awal</h3>
          <p class="text-[12px] text-stone-500 mt-0.5">Nilai awal untuk surat baru. Masing-masing dapat diubah per surat.</p>
        </header>
        <div class="px-5 py-4 grid gap-4 sm:grid-cols-3">
          <Isian id="pnw-set-awalan_nomor" label="Awalan nomor surat" wajib :galat="galat.awalan_nomor"
                 :bantuan="`Contoh bentuk nomor: ${contohNomor}. Berlaku untuk surat baru; nomor yang sudah terbit tidak berubah.`"
                 class="sm:col-span-3" v-slot="{ id, desk, salah }">
            <input :id="id" v-model="f.awalan_nomor" class="beli-isian sm:max-w-xs" maxlength="30" autocomplete="off"
                   required :aria-invalid="salah" :aria-describedby="desk" />
          </Isian>
          <Isian id="pnw-set-masa_berlaku_hari" label="Masa berlaku (hari)" wajib :galat="galat.masa_berlaku_hari"
                 bantuan="Tanggal berlaku surat baru dihitung dari tanggal surat." v-slot="{ id, desk, salah }">
            <input :id="id" v-model="f.masa_berlaku_hari" type="number" min="1" max="365" step="1" inputmode="numeric"
                   class="beli-isian pnw-angka" required :aria-invalid="salah" :aria-describedby="desk" />
          </Isian>
          <Isian id="pnw-set-ppn_persen" label="PPN (%)" wajib :galat="galat.ppn_persen"
                 bantuan="Isi 0 bila harga tidak dikenai PPN." v-slot="{ id, desk, salah }">
            <input :id="id" v-model="f.ppn_persen" type="number" min="0" max="100" step="0.01" inputmode="decimal"
                   class="beli-isian pnw-angka" required :aria-invalid="salah" :aria-describedby="desk" />
          </Isian>
        </div>
      </section>

      <!-- ══════════ kop dan penandatangan ══════════ -->
      <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
        <header class="px-5 py-3.5 border-b border-stone-100">
          <h3 class="text-[13.5px] font-bold text-cam-ink">Kop surat dan penandatangan</h3>
        </header>
        <div class="px-5 py-4 grid gap-4 sm:grid-cols-2">
          <Isian id="pnw-set-kota" label="Kota surat" :galat="galat.kota"
                 :bantuan="`Tercetak di depan tanggal: ${contohTanggal}. Kosong berarti hanya tanggal yang tercetak.`"
                 v-slot="{ id, desk, salah }">
            <input :id="id" v-model="f.kota" class="beli-isian" maxlength="80" autocomplete="off"
                   :aria-invalid="salah" :aria-describedby="desk" />
          </Isian>
          <Isian id="pnw-set-alamat" label="Alamat pada kop" :galat="galat.alamat"
                 bantuan="Tercetak sebagai satu baris Kantor di kop surat penawaran, faktur, dan kwitansi; baris baru digabung dengan koma. Kosong berarti baris itu tidak ada. Surel dan WhatsApp diambil dari konfigurasi kontak di server, bukan dari layar ini."
                 v-slot="{ id, desk, salah }">
            <textarea :id="id" v-model="f.alamat" rows="3" class="beli-isian" maxlength="500" lang="id"
                      :aria-invalid="salah" :aria-describedby="desk"></textarea>
          </Isian>
          <Isian id="pnw-set-penandatangan_nama" label="Nama penandatangan" :galat="galat.penandatangan_nama"
                 bantuan="Bawaannya Eqohsee, pemilik tanda tangan dan stempel otomatis. Kosong berarti nama tidak dicetak di bawah tanda tangan."
                 v-slot="{ id, desk, salah }">
            <input :id="id" v-model="f.penandatangan_nama" class="beli-isian" maxlength="120" autocomplete="off"
                   :aria-invalid="salah" :aria-describedby="desk" />
          </Isian>
          <Isian id="pnw-set-penandatangan_jabatan" label="Jabatan penandatangan" :galat="galat.penandatangan_jabatan"
                 v-slot="{ id, desk, salah }">
            <input :id="id" v-model="f.penandatangan_jabatan" class="beli-isian" maxlength="120" autocomplete="off"
                   :aria-invalid="salah" :aria-describedby="desk" />
          </Isian>
        </div>
      </section>

      <!-- ══════════ kalimat surat ══════════ -->
      <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
        <header class="px-5 py-3.5 border-b border-stone-100">
          <h3 class="text-[13.5px] font-bold text-cam-ink">Kalimat surat</h3>
          <p class="text-[12px] text-stone-500 mt-0.5">
            Dipakai bila sebuah surat tidak menulis kalimatnya sendiri. Pisahkan paragraf dengan satu baris kosong.
          </p>
        </header>
        <div class="px-5 py-4 grid gap-5">
          <Isian id="pnw-set-perihal" label="Perihal bawaan" wajib :galat="galat.perihal" v-slot="{ id, desk, salah }">
            <input :id="id" v-model="f.perihal" class="beli-isian" maxlength="200" autocomplete="off" required
                   :aria-invalid="salah" :aria-describedby="desk" />
          </Isian>
          <div v-if="bisaDikembalikan('perihal')" class="-mt-3">
            <button type="button" class="eq-btn-mini" @click="pakaiBawaan('perihal')">Pakai teks bawaan</button>
          </div>

          <div>
            <Isian id="pnw-set-pembuka" label="Kalimat pembuka" :galat="galat.pembuka" v-slot="{ id, desk, salah }">
              <textarea :id="id" v-model="f.pembuka" rows="6" class="beli-isian" maxlength="3000" lang="id"
                        :aria-invalid="salah" :aria-describedby="desk" @focus="catat('pembuka', $event)"></textarea>
            </Isian>
            <div v-if="bisaDikembalikan('pembuka')" class="mt-1.5">
              <button type="button" class="eq-btn-mini" @click="pakaiBawaan('pembuka')">Pakai teks bawaan</button>
            </div>
          </div>

          <div>
            <Isian id="pnw-set-tentang" label="Tentang EQOHSEE" :galat="galat.tentang"
                   bantuan="Satu paragraf pendek di halaman pengantar yang memperkenalkan EQOHSEE kepada penerima. Kosong berarti bagian ini tidak dicetak. Paling banyak 600 karakter."
                   v-slot="{ id, desk, salah }">
              <textarea :id="id" v-model="f.tentang" rows="4" class="beli-isian" maxlength="600" lang="id"
                        :aria-invalid="salah" :aria-describedby="desk" @focus="catat('tentang', $event)"></textarea>
            </Isian>
            <div v-if="bisaDikembalikan('tentang')" class="mt-1.5">
              <button type="button" class="eq-btn-mini" @click="pakaiBawaan('tentang')">Pakai teks bawaan</button>
            </div>
          </div>

          <div>
            <Isian id="pnw-set-penutup" label="Kalimat penutup" :galat="galat.penutup" v-slot="{ id, desk, salah }">
              <textarea :id="id" v-model="f.penutup" rows="6" class="beli-isian" maxlength="3000" lang="id"
                        :aria-invalid="salah" :aria-describedby="desk" @focus="catat('penutup', $event)"></textarea>
            </Isian>
            <div v-if="bisaDikembalikan('penutup')" class="mt-1.5">
              <button type="button" class="eq-btn-mini" @click="pakaiBawaan('penutup')">Pakai teks bawaan</button>
            </div>
          </div>
        </div>
      </section>

      <!-- ══════════ sampul dan jaminan ══════════ -->
      <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
        <header class="px-5 py-3.5 border-b border-stone-100">
          <h3 class="text-[13.5px] font-bold text-cam-ink">Sampul dan jaminan</h3>
          <p class="text-[12px] text-stone-500 mt-0.5">
            Judul besar di halaman pertama dan panel jaminan di halaman ketentuan. Jaminan adalah janji dagang Anda:
            isi hanya yang memang Anda sanggupi, karena surat bernomor dapat ditagih oleh penerimanya.
          </p>
        </header>
        <div class="px-5 py-4 grid gap-5">
          <Isian id="pnw-set-judul_sampul" label="Judul sampul" :galat="galat.judul_sampul"
                 bantuan="Kosong berarti disusun otomatis dari data surat, misalnya &quot;5 modul EQOHSEE untuk PT Contoh&quot;. Kata ganti boleh dipakai."
                 v-slot="{ id, desk, salah }">
            <input :id="id" v-model="f.judul_sampul" class="beli-isian" maxlength="160" autocomplete="off"
                   :aria-invalid="salah" :aria-describedby="desk" @focus="catat('judul_sampul', $event)" />
          </Isian>

          <Isian id="pnw-set-jaminan_judul" label="Judul panel jaminan" :galat="galat.jaminan_judul"
                 bantuan="Judul kecil di atas panel jaminan. Kosong berarti memakai kata Jaminan."
                 v-slot="{ id, desk, salah }">
            <input :id="id" v-model="f.jaminan_judul" class="beli-isian sm:max-w-xs" maxlength="60" autocomplete="off"
                   :aria-invalid="salah" :aria-describedby="desk" />
          </Isian>

          <Isian id="pnw-set-jaminan" label="Jaminan" :galat="galat.jaminan"
                 bantuan="Paling banyak empat butir, satu butir per baris, berbentuk Judul | keterangan. Judul paling panjang 40 karakter dan keterangan 130 karakter. Kosong berarti panel jaminan tidak dicetak."
                 v-slot="{ id, desk, salah }">
            <textarea :id="id" v-model="f.jaminan" rows="5" class="beli-isian" maxlength="700" lang="id"
                      placeholder="Judul singkat | Keterangan satu kalimat"
                      :aria-invalid="salah" :aria-describedby="desk" @focus="catat('jaminan', $event)"></textarea>
          </Isian>
        </div>
      </section>

      <!-- ══════════ pembayaran dan ketentuan ══════════ -->
      <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
        <header class="px-5 py-3.5 border-b border-stone-100">
          <h3 class="text-[13.5px] font-bold text-cam-ink">Pembayaran dan ketentuan</h3>
          <p class="text-[12px] text-stone-500 mt-0.5">Kolom yang dikosongkan tidak dicetak sebagai bagian di surat.</p>
        </header>
        <div class="px-5 py-4 grid gap-5">
          <div>
            <Isian id="pnw-set-ruang_lingkup" label="Ruang lingkup" :galat="galat.ruang_lingkup"
                   bantuan="Satu butir per baris. Tercetak sebagai daftar poin di bagian cakupan dan ketentuan. Kosong berarti daftar ini tidak dicetak."
                   v-slot="{ id, desk, salah }">
              <textarea :id="id" v-model="f.ruang_lingkup" rows="5" class="beli-isian" maxlength="4000" lang="id"
                        :aria-invalid="salah" :aria-describedby="desk" @focus="catat('ruang_lingkup', $event)"></textarea>
            </Isian>
          </div>

          <div>
            <Isian id="pnw-set-tidak_termasuk" label="Tidak termasuk" :galat="galat.tidak_termasuk"
                   bantuan="Satu butir per baris. Bila Ruang lingkup juga terisi, keduanya tercetak berdampingan: yang termasuk di kiri, yang tidak termasuk di kanan. Paling banyak 2.000 karakter."
                   v-slot="{ id, desk, salah }">
              <textarea :id="id" v-model="f.tidak_termasuk" rows="4" class="beli-isian" maxlength="2000" lang="id"
                        :aria-invalid="salah" :aria-describedby="desk" @focus="catat('tidak_termasuk', $event)"></textarea>
            </Isian>
          </div>

          <div>
            <Isian id="pnw-set-syarat" label="Ketentuan" :galat="galat.syarat"
                   bantuan="Satu butir per baris. Bentuk Istilah | isi tercetak sebagai daftar dua kolom dengan istilah di kiri. Baris tanpa tanda | tercetak sebagai butir bernomor."
                   v-slot="{ id, desk, salah }">
              <textarea :id="id" v-model="f.syarat" rows="6" class="beli-isian" maxlength="4000" lang="id"
                        :aria-invalid="salah" :aria-describedby="desk" @focus="catat('syarat', $event)"></textarea>
            </Isian>
            <div v-if="bisaDikembalikan('syarat')" class="mt-1.5">
              <button type="button" class="eq-btn-mini" @click="pakaiBawaan('syarat')">Pakai teks bawaan</button>
            </div>
          </div>

          <div>
            <Isian id="pnw-set-pembayaran" label="Cara pembayaran" :galat="galat.pembayaran"
                   bantuan="Paragraf biasa. Nomor rekening, bila dinyalakan di bawah, dicetak setelah paragraf ini."
                   v-slot="{ id, desk, salah }">
              <textarea :id="id" v-model="f.pembayaran" rows="4" class="beli-isian" maxlength="2000" lang="id"
                        :aria-invalid="salah" :aria-describedby="desk" @focus="catat('pembayaran', $event)"></textarea>
            </Isian>
            <div v-if="bisaDikembalikan('pembayaran')" class="mt-1.5">
              <button type="button" class="eq-btn-mini" @click="pakaiBawaan('pembayaran')">Pakai teks bawaan</button>
            </div>
          </div>

          <div>
            <Isian id="pnw-set-langkah" label="Langkah sesudah disetujui" :galat="galat.langkah"
                   bantuan="Paling banyak lima langkah, satu langkah per baris, berbentuk Judul | keterangan. Tercetak sebagai urutan bernomor di bagian pembayaran. Judul paling panjang 30 karakter dan keterangan 120 karakter. Kosong berarti urutan ini tidak dicetak."
                   v-slot="{ id, desk, salah }">
              <textarea :id="id" v-model="f.langkah" rows="5" class="beli-isian" maxlength="900" lang="id"
                        placeholder="Judul singkat | Keterangan satu kalimat"
                        :aria-invalid="salah" :aria-describedby="desk" @focus="catat('langkah', $event)"></textarea>
            </Isian>
            <div v-if="bisaDikembalikan('langkah')" class="mt-1.5">
              <button type="button" class="eq-btn-mini" @click="pakaiBawaan('langkah')">Pakai teks bawaan</button>
            </div>
          </div>

          <Isian id="pnw-set-catatan_kaki" label="Catatan kaki" :galat="galat.catatan_kaki"
                 bantuan="Satu baris kecil di kaki setiap halaman surat dan faktur, misalnya identitas badan usaha. Kosong berarti kaki memuat surel, WhatsApp, dan situs. Paling banyak 160 karakter."
                 v-slot="{ id, desk, salah }">
            <input :id="id" v-model="f.catatan_kaki" class="beli-isian" maxlength="160" autocomplete="off"
                   :aria-invalid="salah" :aria-describedby="desk" />
          </Isian>
        </div>
      </section>

      <!-- ══════════ yang ikut tercetak ══════════ -->
      <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
        <header class="px-5 py-3.5 border-b border-stone-100">
          <h3 class="text-[13.5px] font-bold text-cam-ink">Yang ikut tercetak</h3>
        </header>
        <div class="px-5 py-4 grid gap-4 divide-y divide-stone-100">
          <Sakelar id="pnw-set-tampilkan_rekening" v-model="f.tampilkan_rekening" judul="Nomor rekening bank"
                   keterangan="Dicetak di bagian pembayaran. Nomornya dibaca dari konfigurasi server, tidak diketik di layar ini."
                   :peringatan="f.tampilkan_rekening && !props.rekeningTerisi
                     ? 'Nomor rekening belum diisi di server (BANK_REKENING di berkas .env), jadi bagian rekening belum tercetak.'
                     : null" />
          <div class="pt-4">
            <Sakelar id="pnw-set-lembar_persetujuan" v-model="f.lembar_persetujuan" judul="Kolom persetujuan pembeli"
                     keterangan="Di akhir surat, di samping tanda tangan penjual, ada kolom tanda tangan pembeli untuk menyetujui penawaran." />
          </div>
          <div class="pt-4">
            <Sakelar id="pnw-set-ttd_otomatis" v-model="f.ttd_otomatis" judul="Tanda tangan dan stempel otomatis"
                     keterangan="Surat penawaran dan faktur mencetak stempel EQOHSEE dan tanda tangan Eqohsee di atas nama penandatangan. Dimatikan, surat mencetak ruang kosong untuk tanda tangan basah dan faktur tidak memuat tanda tangan."
                     :peringatan="f.ttd_otomatis && penandatanganLain
                       ? 'Tanda tangan yang dicetak adalah milik Eqohsee, sedangkan nama penandatangan di atas orang lain. Matikan sakelar ini atau ganti namanya menjadi Eqohsee.'
                       : null" />
          </div>
          <div class="pt-4">
            <Sakelar id="pnw-set-sertakan_pemeliharaan" v-model="f.sertakan_pemeliharaan" judul="Pemeliharaan otomatis"
                     keterangan="Nilai awal pada surat baru: biaya pemeliharaan tahunan ditambahkan otomatis dari jumlah modul. Dapat dimatikan per surat." />
          </div>
        </div>
      </section>
    </div>

    <!-- ══════════ samping: simpan dan kata ganti ══════════ -->
    <aside class="grid gap-4 lg:sticky lg:top-4 min-w-0" aria-label="Simpan dan kata ganti">

      <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
        <div class="px-5 py-4 grid gap-3">
          <div v-if="kendala.length" ref="ringkasan" tabindex="-1" role="alert"
               class="rounded-xl border border-red-100 bg-red-50 px-3.5 py-3 text-[12.5px] text-red-700">
            <p class="font-semibold">Pengaturan belum tersimpan. Periksa {{ kendala.length }} kolom ini:</p>
            <ul class="mt-1.5 grid gap-1">
              <li v-for="k in kendala" :key="k.kunci">
                <a :href="`#pnw-set-${k.kunci}`" class="underline font-semibold" @click.prevent="fokus(k.kunci)">{{ k.label }}</a>:
                {{ k.pesan }}
              </li>
            </ul>
          </div>

          <p class="text-[12px] text-stone-500" aria-live="polite">
            {{ berubah ? 'Ada perubahan yang belum disimpan.' : 'Tidak ada perubahan yang belum disimpan.' }}
          </p>

          <button type="submit" class="eq-btn-utama w-full" :disabled="!berubah || menyimpan">
            {{ menyimpan ? 'Menyimpan...' : 'Simpan pengaturan' }}
          </button>
          <Link :href="props.tautan?.daftar ?? '/pembelian/penawaran'" class="eq-btn-lain w-full">Kembali ke daftar penawaran</Link>

          <p class="text-[12px] text-stone-500">
            Hasilnya terlihat pada cetakan: buka surat mana pun, lalu pilih Cetak surat. Surat yang sudah bernomor
            memakai pengaturan terbaru setiap kali dicetak, kecuali kalimat yang ditulis khusus di surat itu.
          </p>
        </div>
      </section>

      <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
        <header class="px-5 py-3.5 border-b border-stone-100">
          <h3 class="text-[13.5px] font-bold text-cam-ink">Mulai dari contoh</h3>
        </header>
        <div class="px-5 py-4 grid gap-3">
          <p class="text-[12px] text-stone-500">
            Contoh isi untuk jaminan, ruang lingkup, yang tidak termasuk, dan satu ketentuan tambahan. Hanya kolom
            yang kosong terisi, dan tidak ada yang tersimpan sampai Anda menekan Simpan.
          </p>
          <p class="text-[12px] text-stone-700">
            Angka dalam contoh, seperti masa garansi dan lama pengerjaan, bukan janji Anda. Ganti dengan yang sanggup
            Anda penuhi: surat bernomor dapat ditagih penerimanya.
          </p>
          <button type="button" class="eq-btn-lain w-full" :disabled="!kolomContoh.length" @click="isiContoh">
            Isi kolom kosong dengan contoh
          </button>
          <p class="text-[12px] text-stone-500" aria-live="polite">
            {{ terisiContoh.length
              ? `Terisi: ${terisiContoh.join(', ')}. Periksa isinya, lalu simpan.`
              : kolomContoh.length ? 'Kolom yang sudah Anda isi tidak diubah.' : 'Semua kolom contoh sudah terisi.' }}
          </p>
        </div>
      </section>

      <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
        <header class="px-5 py-3.5 border-b border-stone-100">
          <h3 class="text-[13.5px] font-bold text-cam-ink">Kata ganti</h3>
          <p class="text-[12px] text-stone-500 mt-0.5">
            Diisi otomatis saat surat dicetak. Berlaku di kalimat pembuka, kalimat penutup, judul sampul, tentang,
            jaminan, ruang lingkup, yang tidak termasuk, ketentuan, cara pembayaran, dan langkah. Kata yang salah ketik
            dibiarkan apa adanya di surat.
          </p>
        </header>
        <ul class="px-5 py-3 grid gap-2.5">
          <li v-for="[kata, arti] in daftarKata" :key="kata" class="grid gap-1">
            <div class="flex items-center justify-between gap-3">
              <code class="font-mono text-[12px] font-semibold text-cam-ink">{{ kata }}</code>
              <button type="button" class="eq-btn-mini" :disabled="!terakhir" @click="sisipkan(kata)">Sisipkan</button>
            </div>
            <p class="text-[11.5px] text-stone-500">{{ arti }}</p>
          </li>
        </ul>
        <p class="px-5 pb-4 text-[12px] text-stone-500" aria-live="polite">
          {{ terakhir
            ? `Kata ganti disisipkan di kolom ${namaKolom?.toLowerCase()}, pada posisi kursor terakhir.`
            : 'Klik di dalam salah satu kolom teks di sebelah kiri dahulu, lalu pilih Sisipkan.' }}
        </p>
      </section>
    </aside>
  </form>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
