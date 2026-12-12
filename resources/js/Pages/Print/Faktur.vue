<script setup lang="ts">
/**
 * Faktur (belum lunas) atau kwitansi (lunas) tagihan EQOHSEE.
 *
 * Angka dibaca apa adanya dari tagihan yang tersimpan: subtotal, diskon,
 * DPP, PPN, total, dan kalimat terbilangnya. Tidak ada yang dihitung ulang
 * di sini: dokumen yang angkanya berbeda dari yang ditagihkan lebih buruk
 * daripada tidak ada dokumen sama sekali.
 *
 * Desain: lembar A4 dengan kop berlogo resmi dan kontur EQOHSEE (lihat
 * Components/Cetak). Satu lembar untuk tagihan biasa; tagihan yang barisnya
 * banyak mengalir ke lembar berikutnya, dengan kepala tabel yang diulang
 * dan total hanya di lembar terakhir (halamanCetak.ts).
 */
import { Head } from '@inertiajs/vue3';
import QRCode from 'qrcode';
import { computed, onMounted, ref } from 'vue';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import Lembar from '../../Components/Cetak/Lembar.vue';
import KopEqohsee from '../../Components/Cetak/KopEqohsee.vue';
import TandaTangan from '../../Components/Cetak/TandaTangan.vue';
import { atas, bagiHalaman, jumlahBaris, type Blok } from '../../halamanCetak';
import { kakiKontak, tinggiKopPenuh, TINGGI_KOP_RINGKAS } from '../../kopCetak';
import { rupiah, telepon, tglPanjang, tglPendek } from '../../penawaran';
import { BARIS_TTD, GARIS_TTD, ruangPenandatangan } from '../../tandaTangan';

defineOptions({ layout: BlankLayout });

interface Faktur {
  judul: string; nomor: string; jenis: string; tanggal: string | null; jatuhTempo: string | null;
  periode: [string, string] | null; status: string; statusLabel: string; lunas: boolean;
  pembeli: { nama: string | null; perusahaan: string | null; email: string | null; telepon: string | null };
  penjual: { nama: string; situs: string; email: string | null; whatsapp: string | null; alamat: string | null };
  /** Penandatangan dokumen; `otomatis` mencetak stempel dan tanda tangan Eqohsee di dasar lembar terakhir. */
  penandatangan: { nama: string | null; jabatan: string | null; otomatis: boolean; gambar: string | null };
  items: { nama: string; jumlah: number; harga: number; subtotal: number }[];
  subtotal: number; diskon: number; kupon: string | null; dpp: number; ppn: number; total: number;
  /** Keterangan diskon admin pada tagihan pembelian, dan nomor surat penawaran asal tagihan ini. */
  diskonLabel?: string | null; penawaranNomor?: string | null;
  terbilang?: string | null; pkp: boolean; bayarUrl: string | null; catatanKaki?: string | null;
  pembayaran: { tanggal: string | null; cara: string | null; gerbang: string | null; ref: string | null; jumlah: number } | null;
}

const props = defineProps<{ f: Faktur; kembali?: string }>();

type Jenis = 'pihak' | 'baris' | 'total' | 'bayar' | 'catatan';
interface Isi { jenis: Jenis; i?: number }

/* ── ukuran lembar (mm). Harus sama dengan CSS di bawah dan cetak.css. ── */

const LEMBAR = 296.4;
const KAKI = 16;
const ATAS_LANJUTAN = 8;
const RUANG_AMAN = 5;
const KEPALA_TABEL = 8.4;
const BARIS = 5.4;

/* Tinggi kop datang dari kopCetak.ts, yang juga dipakai komponen kop itu sendiri. */
const kontak = computed(() => ({
  situs: props.f.penjual.situs, email: props.f.penjual.email, whatsapp: props.f.penjual.whatsapp,
  alamat: props.f.penjual.alamat,
}));

/* ── isi yang dihitung dari data ── */

const namaPembeli = computed(() => props.f.pembeli.perusahaan || props.f.pembeli.nama || '');
const upPembeli = computed(() => (props.f.pembeli.perusahaan && props.f.pembeli.nama ? `u.p. ${props.f.pembeli.nama}` : ''));

const meta = computed(() => {
  const f = props.f;
  const baris: { label: string; nilai: string }[] = [
    { label: 'Tanggal', nilai: tglPanjang(f.tanggal) },
    { label: 'Jenis', nilai: f.jenis },
  ];

  if (f.periode) baris.push({ label: 'Periode', nilai: `${tglPendek(f.periode[0])} sampai ${tglPendek(f.periode[1])}` });
  if (f.jatuhTempo) baris.push({ label: 'Bayar sebelum', nilai: tglPanjang(f.jatuhTempo) });

  return baris;
});

/** Cap status: kata dan warnanya mengikuti keadaan tagihan, bukan dekorasi. */
const cap = computed(() => {
  const f = props.f;
  const teks = ({
    lunas: 'Lunas', menunggu_bayar: 'Belum dibayar', menunggu_verifikasi: 'Menunggu verifikasi',
    ditolak: 'Bukti ditolak', batal: 'Dibatalkan', kedaluwarsa: 'Kedaluwarsa', draf: 'Draf',
  } as Record<string, string>)[f.status] ?? f.statusLabel;

  const nada = f.lunas ? 'hijau' : (f.status === 'menunggu_bayar' || f.status === 'menunggu_verifikasi') ? 'amber'
    : f.status === 'draf' ? 'netral' : 'merah';

  const ket = f.lunas
    ? tglPendek(f.pembayaran?.tanggal ?? null)
    : (f.status === 'menunggu_bayar' && f.jatuhTempo ? `Bayar sebelum ${tglPendek(f.jatuhTempo)}` : '');

  return { teks, nada, ket, panjang: teks.length > 13 };
});

const barisTotal = computed(() => {
  const f = props.f;
  const baris: { label: string; nilai: string; kurang?: boolean }[] = [{ label: 'Subtotal', nilai: rupiah(f.subtotal) }];

  if (f.diskon > 0) {
    baris.push({
      label: f.kupon ? `Diskon (kupon ${f.kupon})` : (f.diskonLabel || 'Diskon'),
      nilai: rupiah(f.diskon), kurang: true,
    });
  }
  if (f.ppn > 0) {
    baris.push({ label: 'Dasar pengenaan pajak', nilai: rupiah(f.dpp) });
    baris.push({ label: 'PPN', nilai: rupiah(f.ppn) });
  }

  return baris;
});

/** Keadaan pembayaran selain "sudah dibayar" dan "dapat dibayar", dalam kalimat yang benar untuk keadaannya. */
const catatanBayar = computed(() => {
  switch (props.f.status) {
    case 'menunggu_verifikasi': return 'Bukti pembayaran sudah diterima dan sedang diverifikasi.';
    case 'ditolak': return 'Bukti pembayaran ditolak. Hubungi kami untuk bantuan.';
    default: return 'Tagihan ini tidak dapat dibayar lagi. Hubungi kami untuk menerbitkan tagihan baru.';
  }
});

/** Tanda tangan dan stempel dibubuhkan sistem (penyetelan penawaran); bila dimatikan, faktur kembali tanpa tanda tangan. */
const ttdOtomatis = computed(() => props.f.penandatangan.otomatis);

/** Ruang stempel di atas garis. Faktur tidak mencetak baris nama penjual di atas tanda tangan, jadi ruangnya selapang kolom penjual pada surat penawaran. */
const ruangTtd = computed(() => ruangPenandatangan(true, false));

const catatanHukum = computed(() => {
  const f = props.f;
  const dasar = ttdOtomatis.value
    ? `Dokumen ini dibuat otomatis oleh sistem ${f.penjual.nama}. Tanda tangan dan stempel dibubuhkan oleh sistem, sehingga dokumen ini sah tanpa tanda tangan basah.`
    : `Dokumen ini dibuat otomatis oleh sistem ${f.penjual.nama} dan sah tanpa tanda tangan.`;

  return dasar
    + (f.pkp || f.ppn > 0 ? '' : ' Penjual belum dikukuhkan sebagai Pengusaha Kena Pajak; tagihan ini tidak memuat PPN.');
});

/* ── perkiraan tinggi blok (mm); angkanya mengikuti CSS di bawah ── */

function tinggiPihak(): number {
  const kiri = 4 + 1.2
    + 6.6 * Math.max(1, jumlahBaris(namaPembeli.value || 'Nama pembeli tidak tercatat', 27))
    + (upPembeli.value ? BARIS * jumlahBaris(upPembeli.value, 40) : 0)
    + (props.f.pembeli.email ? BARIS * jumlahBaris(props.f.pembeli.email, 40) : 0)
    + (props.f.pembeli.telepon ? BARIS : 0);

  const baris = meta.value.map((m) => Math.max(1, jumlahBaris(m.nilai, 31)));
  const kanan = baris.reduce((j, n) => j + n * BARIS, 0) + (baris.length - 1) * 1.2;

  return atas(8 + Math.max(kiri, kanan) + 7);
}

const tinggiBaris = (nama: string): number => atas(4.4 + BARIS * Math.max(1, jumlahBaris(nama, 40)) + 0.3);

/** Cap status: bingkai ganda (3,5), ruang dalam (2,3), satu baris judul, dan keterangan bila ada. */
const tinggiCap = (): number => 3.5 + 2.3 + (cap.value.panjang ? 6 : 8) + (cap.value.ket ? 4.2 : 0);

function tinggiTotal(): number {
  const kanan = barisTotal.value.length * 6 + 15.4;
  const kiri = (props.f.terbilang ? 4 + BARIS * Math.max(1, jumlahBaris(props.f.terbilang, 44)) : 0)
    + 5 + tinggiCap();

  /* Sisa 1,6 mm: pada ukuran terukur, cap dua baris dan terbilang tiga baris melampaui perkiraan 0,2 mm. */
  return atas(6 + Math.max(kiri, kanan) + 1.6);
}

function tinggiBayar(): number {
  const f = props.f;

  if (f.pembayaran) {
    const kalimat = `${rupiah(f.pembayaran.jumlah)} pada ${tglPanjang(f.pembayaran.tanggal)} melalui ${f.pembayaran.cara ?? ''}`;

    return atas(6 + 4 + 4 + 1.2 + BARIS * Math.max(1, jumlahBaris(kalimat, 84)) + (f.pembayaran.ref ? 4.4 + 1 : 0) + 3);
  }

  if (f.bayarUrl) return atas(6 + 4 + 34.26 + 1);

  return atas(6 + 4 + 4 + 1.2 + BARIS * jumlahBaris(catatanBayar.value, 84) + 3);
}

/**
 * Penutup lembar terakhir: dasar hukum di kiri, tanda tangan di kanan (70 mm).
 * Kolom kiri tinggal 92 mm, kira-kira 54 karakter per baris kecil.
 */
function tinggiCatatan(): number {
  if (!ttdOtomatis.value) return atas(6 + 4.4 * jumlahBaris(catatanHukum.value, 104) + 1);

  const t = props.f.penandatangan;
  const teks = 4.4 * jumlahBaris(catatanHukum.value, 54);
  const ttd = BARIS_TTD + ruangTtd.value + GARIS_TTD + (t.nama ? BARIS_TTD : 0) + (t.jabatan ? BARIS_TTD : 0);

  return atas(6 + Math.max(teks, ttd) + 1);
}

const blok = computed<Blok<Isi>[]>(() => {
  const daftar: Blok<Isi>[] = [{ tinggi: tinggiPihak(), data: { jenis: 'pihak' } }];

  props.f.items.forEach((b, i) => daftar.push({ tinggi: tinggiBaris(b.nama), data: { jenis: 'baris', i } }));

  /* Total dan cara bayar tidak dipisahkan: total yang jatuh sendirian di
     lembar baru, jauh dari keterangan pembayarannya, mudah disangka cacat. */
  daftar.push({ tinggi: tinggiTotal(), tahan: true, data: { jenis: 'total' } });
  /* Tanda tangan tidak boleh sendirian di lembar baru, jauh dari total yang disahkannya. */
  daftar.push({ tinggi: tinggiBayar(), tahan: ttdOtomatis.value, data: { jenis: 'bayar' } });
  daftar.push({ tinggi: tinggiCatatan(), data: { jenis: 'catatan' } });

  return daftar;
});

const halaman = computed(() => bagiHalaman<Isi>(blok.value, {
  kapasitas: (n) => LEMBAR - KAKI - RUANG_AMAN
    - (n === 0 ? tinggiKopPenuh(kontak.value) : TINGGI_KOP_RINGKAS + ATAS_LANJUTAN),
  beban: (isi) => (isi.some((b) => b.data.jenis === 'baris') ? KEPALA_TABEL : 0),
}));

const ada = (isi: Blok<Isi>[], jenis: Jenis) => isi.some((b) => b.data.jenis === jenis);
const barisDi = (isi: Blok<Isi>[]) => isi.filter((b) => b.data.jenis === 'baris').map((b) => ({ i: b.data.i as number, taksir: b.tinggi }));
const taksir = (isi: Blok<Isi>[], jenis: Jenis) => isi.find((b) => b.data.jenis === jenis)?.tinggi;

/* ── kode QR tautan bayar ── */

const qr = ref<string | null>(null);

onMounted(async () => {
  if (!props.f.bayarUrl) return;

  qr.value = await QRCode.toDataURL(props.f.bayarUrl, {
    margin: 0, width: 420, errorCorrectionLevel: 'M', color: { dark: '#072420', light: '#FFFFFF' },
  });
});

/* ── lembar yang meluap ── */

const meluap = ref<number[]>([]);
const catatMeluap = (n: number) => { if (!meluap.value.includes(n)) meluap.value.push(n); };

/** Nama berkas PDF mengikuti judul halaman; garis miring pada nomor tidak boleh masuk ke nama berkas. */
const judulHalaman = computed(() => `${props.f.judul} ${props.f.nomor.replace(/\//g, '-')}`);
/** Catatan kaki pemilik bila ada; bila tidak, kontak, supaya lembar yang terlepas tetap dapat dihubungi. */
const kakiKiri = computed(() => props.f.catatanKaki || kakiKontak(kontak.value));
</script>

<template>
  <Head :title="judulHalaman" />

  <PrintShell :title="judulHalaman" :kembali="props.kembali">
    <p v-if="meluap.length" class="cx-peringatan" role="alert">
      Isi halaman {{ meluap.join(' dan ') }} melebihi kertas dan akan terpotong di cetakan.
      Sampaikan ke pengembang bersama nomor dokumen {{ props.f.nomor }}.
    </p>

    <div class="cx-tumpukan">
      <Lembar v-for="(isi, n) in halaman" :key="n" :nomor="n + 1" :jumlah="halaman.length" :kiri="kakiKiri"
              @meluap="catatMeluap">
        <template #kop>
          <KopEqohsee v-if="n === 0" :judul="props.f.judul" :nomor="props.f.nomor" :kontak="kontak" />
          <KopEqohsee v-else ringkas :judul="props.f.judul" :nomor="props.f.nomor" anak="Lanjutan" />
        </template>

        <div class="fk-kolom" :class="{ 'fk-kolom-lanjutan': n > 0 }">

          <!-- ══ pihak: kepada siapa dan data tagihannya ══ -->
          <section v-if="ada(isi, 'pihak')" class="fk-pihak" :data-taksir="taksir(isi, 'pihak')">
            <div class="fk-pihak-kiri">
              <p class="cp-label">Ditagihkan kepada</p>
              <p v-if="namaPembeli" class="fk-pihak-nama cp-display">{{ namaPembeli }}</p>
              <p v-else class="fk-pihak-nama fk-pihak-kosong cp-display">Nama pembeli tidak tercatat</p>
              <p v-if="upPembeli">{{ upPembeli }}</p>
              <p v-if="props.f.pembeli.email" class="fk-pihak-teks">{{ props.f.pembeli.email }}</p>
              <p v-if="props.f.pembeli.telepon">{{ telepon(props.f.pembeli.telepon) }}</p>
            </div>

            <dl class="fk-meta">
              <template v-for="m in meta" :key="m.label">
                <dt>{{ m.label }}</dt>
                <dd>{{ m.nilai }}</dd>
              </template>
            </dl>
          </section>

          <!-- ══ rincian ══ -->
          <table v-if="barisDi(isi).length" class="fk-butir">
            <thead>
              <tr>
                <th class="fk-kiri">Uraian</th>
                <th class="fk-kanan">Jumlah</th>
                <th class="fk-kanan">Harga satuan</th>
                <th class="fk-kanan">Subtotal</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="b in barisDi(isi)" :key="b.i" :data-taksir="b.taksir">
                <td>{{ props.f.items[b.i].nama }}</td>
                <td class="fk-kanan cp-angka">{{ props.f.items[b.i].jumlah }}</td>
                <td class="fk-kanan cp-angka">{{ rupiah(props.f.items[b.i].harga) }}</td>
                <td class="fk-kanan cp-angka fk-butir-sub">{{ rupiah(props.f.items[b.i].subtotal) }}</td>
              </tr>
            </tbody>
          </table>

          <!-- ══ total, terbilang, dan cap status ══ -->
          <section v-if="ada(isi, 'total')" class="fk-total" :data-taksir="taksir(isi, 'total')">
            <div class="fk-total-kiri">
              <template v-if="props.f.terbilang">
                <p class="cp-label">Terbilang</p>
                <p class="fk-terbilang">{{ props.f.terbilang }}</p>
              </template>

              <div class="fk-cap" :class="[`fk-cap-${cap.nada}`, { 'fk-cap-panjang': cap.panjang }]" role="img"
                   :aria-label="`Status tagihan: ${cap.teks}`">
                <span class="fk-cap-dalam">
                  <span class="fk-cap-teks cp-display">{{ cap.teks }}</span>
                  <span v-if="cap.ket" class="fk-cap-ket">{{ cap.ket }}</span>
                </span>
              </div>
            </div>

            <dl class="fk-total-kanan">
              <div v-for="r in barisTotal" :key="r.label" class="fk-total-baris">
                <dt>{{ r.label }}</dt>
                <dd class="cp-angka">{{ r.kurang ? '− ' : '' }}{{ r.nilai }}</dd>
              </div>
              <div class="fk-total-akhir">
                <dt>Total</dt>
                <dd class="cp-display cp-angka">{{ rupiah(props.f.total) }}</dd>
              </div>
            </dl>
          </section>

          <!-- ══ pembayaran ══ -->
          <section v-if="ada(isi, 'bayar')" class="fk-bayar" :data-taksir="taksir(isi, 'bayar')">
            <template v-if="props.f.pembayaran">
              <p class="cp-label">Telah diterima</p>
              <p class="fk-bayar-isi">
                <strong class="cp-angka">{{ rupiah(props.f.pembayaran.jumlah) }}</strong>
                <template v-if="props.f.pembayaran.tanggal"> pada {{ tglPanjang(props.f.pembayaran.tanggal) }}</template>
                <template v-if="props.f.pembayaran.cara"> melalui {{ props.f.pembayaran.cara }}</template>
                <template v-if="props.f.pembayaran.gerbang"> ({{ props.f.pembayaran.gerbang }})</template>.
              </p>
              <p v-if="props.f.pembayaran.ref" class="cp-kecil">Referensi transaksi: <span class="cp-mono">{{ props.f.pembayaran.ref }}</span></p>
            </template>

            <div v-else-if="props.f.bayarUrl" class="fk-bayar-qr">
              <div class="fk-qr-kotak">
                <img v-if="qr" :src="qr" alt="Kode QR tautan pembayaran tagihan ini" width="420" height="420" class="fk-qr">
              </div>
              <div class="fk-bayar-qr-teks">
                <p class="cp-label">Cara membayar</p>
                <p class="fk-bayar-isi">Pindai kode QR, atau buka tautan ini di peramban:</p>
                <p class="fk-bayar-url cp-mono">{{ props.f.bayarUrl }}</p>
                <p class="cp-kecil">Pesanan diproses otomatis begitu pembayaran terkonfirmasi.</p>
              </div>
            </div>

            <template v-else>
              <p class="cp-label">Pembayaran</p>
              <p class="fk-bayar-isi">{{ catatanBayar }}</p>
            </template>
          </section>

          <!-- ══ penutup: dasar hukum dokumen, dan tanda tangan bila dibubuhkan sistem ══ -->
          <div v-if="ada(isi, 'catatan')" class="fk-penutup" :class="{ 'fk-penutup-ttd': ttdOtomatis }" :data-taksir="taksir(isi, 'catatan')">
            <p class="fk-hukum cp-kecil">{{ catatanHukum }}</p>

            <div v-if="ttdOtomatis" class="fk-ttd">
              <p>Hormat kami,</p>
              <TandaTangan :nama="props.f.penandatangan.nama" :jabatan="props.f.penandatangan.jabatan" otomatis
                           :gambar="props.f.penandatangan.gambar" :ruang="ruangTtd" />
            </div>
          </div>
        </div>
      </Lembar>
    </div>
  </PrintShell>
</template>

<style scoped>
.fk-kolom {
  display: flex;
  flex-direction: column;
  height: 100%;
}

.fk-kolom-lanjutan {
  padding-top: 8mm;
}

/* ── pihak ── */
.fk-pihak {
  display: grid;
  grid-template-columns: 1fr 86mm;
  gap: 10mm;
  padding: 8mm 0 7mm;
}

.fk-pihak-nama {
  margin-top: 1.2mm;
  font-size: 14pt;
  line-height: 6.6mm;
  font-weight: 700;
  color: var(--ink);
}

.fk-pihak-kosong {
  color: var(--redam);
  font-weight: 500;
}

.fk-meta {
  display: grid;
  grid-template-columns: 22mm 1fr;
  align-content: start;
  column-gap: 3mm;
  row-gap: 1.2mm;
}

.fk-meta dt {
  font-size: 8.5pt;
  line-height: 5.4mm;
  color: var(--redam);
}

.fk-meta dd {
  font-weight: 600;
}

/* ── tabel rincian ── */
.fk-butir {
  width: 100%;
}

.fk-butir th {
  height: 8.4mm;
  padding: 0 2mm 1.6mm;
  vertical-align: bottom;
  font-size: 8pt;
  line-height: 4mm;
  font-weight: 600;
  color: var(--redam);
  border-bottom: 0.5mm solid var(--teal);
}

.fk-butir th.fk-kiri { text-align: left; padding-left: 0; }
.fk-butir th.fk-kanan:last-child { padding-right: 0; }

.fk-butir td {
  padding: 2.2mm 2mm;
  vertical-align: top;
  border-bottom: 0.26mm solid var(--garis-halus);
}

.fk-butir td:first-child { padding-left: 0; }
.fk-butir td:last-child { padding-right: 0; }

.fk-butir th:nth-child(2), .fk-butir td:nth-child(2) { width: 18mm; }
.fk-butir th:nth-child(3), .fk-butir td:nth-child(3) { width: 34mm; }
.fk-butir th:nth-child(4), .fk-butir td:nth-child(4) { width: 34mm; }

.fk-butir-sub {
  font-weight: 600;
}

.fk-kanan { text-align: right; }

/* ── total ── */
.fk-total {
  display: grid;
  grid-template-columns: 1fr 78mm;
  gap: 10mm;
  padding-top: 6mm;
}

.fk-terbilang {
  margin-top: 0;
  font-style: italic;
}

.fk-total-baris {
  display: flex;
  justify-content: space-between;
  gap: 4mm;
  padding: 0.3mm 0;
  line-height: 5.4mm;
}

.fk-total-baris dt { color: var(--redam); }

.fk-total-akhir {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: 4mm;
  margin-top: 2.4mm;
  padding-top: 2.4mm;
  border-top: 0.6mm solid var(--teal);
}

.fk-total-akhir dt {
  font-weight: 600;
  line-height: 10mm;
}

.fk-total-akhir dd {
  font-size: 21pt;
  line-height: 10mm;
  font-weight: 800;
  color: var(--ink);
}

/* ── cap status: persegi panjang berbingkai ganda, miring sedikit ── */
.fk-cap {
  display: block;
  width: fit-content;
  max-width: 82mm;
  margin-top: 5mm;
  padding: 0.9mm;
  border: 0.6mm solid currentColor;
  border-radius: 1mm;
  transform: rotate(-4deg);
  transform-origin: left center;
  text-align: center;
}

.fk-cap-dalam {
  display: block;
  padding: 1.1mm 5mm 1.2mm;
  border: 0.25mm solid currentColor;
  border-radius: 0.5mm;
}

.fk-cap-teks {
  display: block;
  font-size: 17pt;
  line-height: 8mm;
  font-weight: 800;
  letter-spacing: .08em;
  text-transform: uppercase;
}

.fk-cap-panjang .fk-cap-teks {
  font-size: 12pt;
  line-height: 6mm;
  letter-spacing: .05em;
}

.fk-cap-ket {
  display: block;
  font-size: 8.5pt;
  line-height: 4.2mm;
  font-weight: 600;
}

.fk-cap-hijau { color: #166534; }
.fk-cap-amber { color: #8A4A06; }
.fk-cap-merah { color: #9B1C1C; }
.fk-cap-netral { color: #44403C; }

/* ── pembayaran ── */
.fk-bayar {
  margin-top: 6mm;
  padding-top: 4mm;
  border-top: 0.26mm solid var(--garis);
}

.fk-bayar-isi {
  margin-top: 1.2mm;
}

.fk-bayar-qr {
  display: grid;
  grid-template-columns: 34mm 1fr;
  gap: 6mm;
  align-items: start;
}

.fk-qr-kotak {
  width: 34mm;
  height: 34mm;
  padding: 2mm;
  border: 0.26mm solid var(--garis);
  background: #fff;
}

.fk-qr {
  display: block;
  width: 100%;
  height: 100%;
}

.fk-bayar-url {
  margin-top: 1mm;
  font-size: 8.5pt;
  line-height: 4.4mm;
  font-weight: 500;
  word-break: break-all;
  color: var(--teal);
}

/* ── penutup, menempel di dasar lembar terakhir ── */
.fk-penutup {
  margin-top: auto;
  padding-top: 6mm;
}

/* Dasar hukum di kiri, tanda tangan 70 mm di kanan; sisi bawahnya sejajar. */
.fk-penutup-ttd {
  display: grid;
  grid-template-columns: 1fr 70mm;
  gap: 8mm;
  align-items: end;
}
</style>
