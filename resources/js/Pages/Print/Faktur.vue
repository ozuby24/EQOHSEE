<script setup lang="ts">
/**
 * Faktur (belum lunas) / kwitansi (lunas) tagihan EQOHSEE — PASANG Update 29.
 *
 * Angka dibaca apa adanya dari tagihan yang tersimpan: subtotal, diskon,
 * DPP, PPN, total. Tidak ada yang dihitung ulang di sini — faktur yang
 * angkanya berbeda dari yang ditagihkan lebih buruk daripada tidak ada
 * faktur sama sekali.
 */
import { Head } from '@inertiajs/vue3';
import BlankLayout from '../../Layouts/BlankLayout.vue';
import PrintShell from '../../Components/PrintShell.vue';
import { rupiah, tanggal } from '../../anggota';

defineOptions({ layout: BlankLayout });

interface Faktur {
  judul: string; nomor: string; jenis: string; tanggal: string | null; jatuhTempo: string | null;
  periode: [string, string] | null; status: string; statusLabel: string; lunas: boolean;
  pembeli: { nama: string | null; perusahaan: string | null; email: string | null; telepon: string | null };
  penjual: { nama: string; situs: string; email: string | null; whatsapp: string | null };
  items: { nama: string; jumlah: number; harga: number; subtotal: number }[];
  subtotal: number; diskon: number; kupon: string | null; dpp: number; ppn: number; total: number; pkp: boolean; bayarUrl: string | null;
  pembayaran: { tanggal: string | null; cara: string | null; gerbang: string | null; ref: string | null; jumlah: number } | null;
}

const props = defineProps<{ f: Faktur; kembali?: string }>();
</script>

<template>
  <Head :title="`${props.f.judul} ${props.f.nomor}`" />

  <PrintShell :title="`${props.f.judul} ${props.f.nomor}`" :kembali="props.kembali">
    <article class="faktur">
      <header class="faktur-kepala">
        <div>
          <p class="faktur-merek">{{ props.f.penjual.nama }}</p>
          <p class="faktur-kecil">{{ props.f.penjual.situs }}</p>
          <p v-if="props.f.penjual.email" class="faktur-kecil">{{ props.f.penjual.email }}</p>
          <p v-if="props.f.penjual.whatsapp" class="faktur-kecil">WhatsApp +{{ props.f.penjual.whatsapp }}</p>
        </div>
        <div class="faktur-judul">
          <h1>{{ props.f.judul.toUpperCase() }}</h1>
          <p class="faktur-nomor">{{ props.f.nomor }}</p>
          <span class="faktur-cap" :class="props.f.lunas ? 'faktur-cap-lunas' : 'faktur-cap-buka'">{{ props.f.statusLabel }}</span>
        </div>
      </header>

      <section class="faktur-pihak">
        <div>
          <p class="faktur-lbl">Ditagihkan kepada</p>
          <p class="faktur-tebal">{{ props.f.pembeli.perusahaan || props.f.pembeli.nama || '—' }}</p>
          <p v-if="props.f.pembeli.perusahaan && props.f.pembeli.nama">u.p. {{ props.f.pembeli.nama }}</p>
          <p v-if="props.f.pembeli.email">{{ props.f.pembeli.email }}</p>
          <p v-if="props.f.pembeli.telepon">{{ props.f.pembeli.telepon }}</p>
        </div>
        <table class="faktur-info">
          <tbody>
            <tr><td>Jenis</td><td>{{ props.f.jenis }}</td></tr>
            <tr><td>Tanggal</td><td>{{ tanggal(props.f.tanggal) }}</td></tr>
            <tr v-if="props.f.periode"><td>Periode</td><td>{{ tanggal(props.f.periode[0]) }} – {{ tanggal(props.f.periode[1]) }}</td></tr>
            <tr v-if="props.f.jatuhTempo"><td>Bayar sebelum</td><td>{{ tanggal(props.f.jatuhTempo) }}</td></tr>
          </tbody>
        </table>
      </section>

      <table class="faktur-butir">
        <thead>
          <tr><th>Uraian</th><th class="kanan">Jumlah</th><th class="kanan">Harga</th><th class="kanan">Subtotal</th></tr>
        </thead>
        <tbody>
          <tr v-for="(b, i) in props.f.items" :key="i">
            <td>{{ b.nama }}</td>
            <td class="kanan num">{{ b.jumlah }}</td>
            <td class="kanan num">{{ rupiah(b.harga) }}</td>
            <td class="kanan num">{{ rupiah(b.subtotal) }}</td>
          </tr>
        </tbody>
      </table>

      <table class="faktur-jumlah">
        <tbody>
          <tr><td>Subtotal</td><td class="kanan num">{{ rupiah(props.f.subtotal) }}</td></tr>
          <tr v-if="props.f.diskon > 0"><td>Diskon<template v-if="props.f.kupon"> (kupon {{ props.f.kupon }})</template></td><td class="kanan num">− {{ rupiah(props.f.diskon) }}</td></tr>
          <template v-if="props.f.ppn > 0">
            <tr><td>Dasar pengenaan pajak</td><td class="kanan num">{{ rupiah(props.f.dpp) }}</td></tr>
            <tr><td>PPN</td><td class="kanan num">{{ rupiah(props.f.ppn) }}</td></tr>
          </template>
          <tr class="faktur-total"><td>Total</td><td class="kanan num">{{ rupiah(props.f.total) }}</td></tr>
        </tbody>
      </table>

      <section v-if="props.f.pembayaran" class="faktur-bayar">
        <p class="faktur-lbl">Telah diterima</p>
        <p>
          <strong class="num">{{ rupiah(props.f.pembayaran.jumlah) }}</strong>
          <template v-if="props.f.pembayaran.tanggal"> pada {{ tanggal(props.f.pembayaran.tanggal) }}</template>
          <template v-if="props.f.pembayaran.cara"> melalui {{ props.f.pembayaran.cara }}</template>
          <template v-if="props.f.pembayaran.gerbang"> ({{ props.f.pembayaran.gerbang }})</template>.
        </p>
        <p v-if="props.f.pembayaran.ref" class="faktur-kecil">Referensi transaksi: {{ props.f.pembayaran.ref }}</p>
      </section>
      <p v-else-if="!props.f.lunas" class="faktur-catatan">
        Bayar melalui <template v-if="props.f.bayarUrl"><strong class="faktur-tautan">{{ props.f.bayarUrl }}</strong></template><template v-else>tautan pembayaran tagihan ini</template>.
        Langganan aktif otomatis begitu pembayaran terkonfirmasi.
      </p>

      <footer class="faktur-kaki">
        Dokumen ini dibuat otomatis oleh sistem {{ props.f.penjual.nama }} dan sah tanpa tanda tangan.
        <template v-if="!props.f.pkp"> Penjual belum dikukuhkan sebagai Pengusaha Kena Pajak; tagihan ini tidak memuat PPN.</template>
      </footer>
    </article>
  </PrintShell>
</template>

<style>
@media print { @page { size: A4 portrait; margin: 14mm; } }
</style>

<style scoped>
.faktur { background: #fff; color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 12px; line-height: 1.5; padding: 28px; border: 1px solid #e7e5e4; }
.faktur-kepala { display: flex; justify-content: space-between; gap: 24px; padding-bottom: 16px; border-bottom: 2px solid #0B2E29; }
.faktur-merek { font-size: 20px; font-weight: 800; letter-spacing: .04em; color: #0B2E29; }
.faktur-kecil { font-size: 11px; color: #555; }
.faktur-judul { text-align: right; }
.faktur-judul h1 { font-size: 22px; font-weight: 800; letter-spacing: .12em; color: #0B2E29; }
.faktur-nomor { font-family: ui-monospace, Menlo, monospace; font-size: 12px; margin-top: 2px; }
.faktur-cap { display: inline-block; margin-top: 8px; padding: 3px 10px; border-radius: 999px; font-size: 10.5px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; border: 1.5px solid; }
.faktur-cap-lunas { color: #166534; border-color: #166534; }
.faktur-cap-buka { color: #92400E; border-color: #92400E; }
.faktur-pihak { display: flex; justify-content: space-between; gap: 24px; margin-top: 18px; }
.faktur-lbl { font-size: 10px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: #666; margin-bottom: 2px; }
.faktur-tebal { font-weight: 700; font-size: 13px; }
.faktur-info td { padding: 1px 0 1px 14px; vertical-align: top; }
.faktur-info td:first-child { color: #666; padding-left: 0; }
.faktur-butir { width: 100%; margin-top: 22px; border-collapse: collapse; }
.faktur-butir th { text-align: left; font-size: 10.5px; letter-spacing: .06em; text-transform: uppercase; color: #444; border-bottom: 1.5px solid #0B2E29; padding: 6px 4px; }
.faktur-butir td { border-bottom: 1px solid #e5e5e5; padding: 7px 4px; vertical-align: top; }
.faktur-jumlah { margin: 14px 0 0 auto; min-width: 280px; border-collapse: collapse; }
.faktur-jumlah td { padding: 3px 4px; }
.faktur-jumlah td:first-child { color: #555; padding-right: 24px; }
.faktur-total td { border-top: 1.5px solid #0B2E29; padding-top: 7px; font-size: 14px; font-weight: 800; color: #0B2E29 !important; }
.faktur-bayar { margin-top: 22px; padding: 12px 14px; border: 1px solid #bbf7d0; background: #f0fdf4; border-radius: 8px; }
.faktur-catatan { margin-top: 22px; font-size: 11.5px; color: #444; }
.faktur-tautan { font-family: ui-monospace, Menlo, monospace; font-weight: 600; word-break: break-all; color: #0B2E29; }
.faktur-kaki { margin-top: 28px; padding-top: 10px; border-top: 1px solid #e5e5e5; font-size: 10.5px; color: #666; }
.kanan { text-align: right; }
.num { font-variant-numeric: tabular-nums; white-space: nowrap; }
@media print { .faktur { border: 0; padding: 0; } }
</style>
