<script setup lang="ts">
/** Monetization Center dasar (FSD §14): MRR/ARR, langganan, tagihan, webhook, iklan pembuka, beri paket. */
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import LencanaAnggota from '../../Components/LencanaAnggota.vue';
import { rupiah, tanggal, WARNA_STATUS } from '../../anggota';
import { propHalaman } from '../../halaman';

const props = propHalaman<any>();

const kartu = computed(() => [
  { label: 'MRR', nilai: rupiah(props.ringkasan.mrr), ket: 'pendapatan berulang per bulan' },
  { label: 'ARR', nilai: rupiah(props.ringkasan.arr), ket: 'MRR × 12' },
  { label: 'Workspace berbayar', nilai: props.ringkasan.berbayar, ket: `ARPU ${rupiah(props.ringkasan.arpu)}` },
  { label: 'Uji coba berjalan', nilai: props.ringkasan.ujiCoba, ket: `${props.ringkasan.terbatas} masa terbatas` },
  { label: 'Tagihan terbuka', nilai: rupiah(props.ringkasan.tagihanTerbuka.nilai), ket: `${props.ringkasan.tagihanTerbuka.jumlah} tagihan` },
  { label: 'Masuk bulan ini', nilai: rupiah(props.ringkasan.masukBulanIni), ket: `${props.ringkasan.berhentiBulanIni} berhenti bulan ini` },
  { label: 'Sponsor 30 hari', nilai: rupiah(props.ringkasan.iklan30), ket: 'perkiraan, di luar MRR' },
]);

const STATUS = ['uji_coba', 'aktif', 'tenggang', 'terbatas'];
const LABEL: Record<string, string> = { uji_coba: 'Uji coba', aktif: 'Aktif', tenggang: 'Tenggang', terbatas: 'Terbatas' };

const besok = new Date(Date.now() + 365 * 864e5).toISOString().slice(0, 10);
const form = useForm({ company_id: '' as string | number, paket: 'GOLD', siklus: 'tahunan', sampai: besok, alasan: '' });

function berikan() {
  form.post(props.tautan.berikan, { preserveScroll: true, onSuccess: () => form.reset('alasan') });
}
</script>

<template>
  <Head title="Monetisasi" />

  <div class="space-y-5">
    <section class="rounded-2xl border px-5 py-3.5 text-[12.5px] flex flex-wrap gap-x-6 gap-y-1.5"
             :class="props.mode.cloud ? 'bg-cam-lime-soft/50 border-cam-lime/30 text-cam-lime-deep' : 'bg-amber-50 border-amber-200 text-amber-900'">
      <span><strong>Mode:</strong> {{ props.mode.cloud ? 'Cloud (paket membatasi modul)' : 'Dedicated — paket belum membatasi apa pun (ANGGOTA_MODE=cloud untuk menyalakan)' }}</span>
      <span><strong>Gateway:</strong> {{ props.mode.gerbangLabel }}<template v-if="props.mode.gerbangAktif === 'midtrans'"> {{ props.mode.produksi ? '(produksi)' : '(sandbox)' }}</template></span>
      <span v-if="props.mode.gerbang !== props.mode.gerbangAktif" class="font-bold">Gateway {{ props.mode.gerbang }} dipilih tetapi kuncinya belum lengkap — checkout memakai manual</span>
      <span><strong>Iklan pembuka Bronze:</strong> {{ props.mode.iklan ? 'menyala' : 'mati' }}</span>
      <span><strong>AdSense:</strong> {{ props.mode.adsense ? 'menyala' : 'mati' }} · <strong>Monetag:</strong> {{ props.mode.monetag ? 'menyala' : 'mati' }}</span>
      <span v-if="!props.mode.paketTerbit" class="font-bold">Paket belum diterbitkan — jalankan php artisan anggota:paket</span>
      <a :href="props.tautan.kupon" class="ml-auto font-bold underline underline-offset-2">Kupon promo</a>
      <a :href="props.tautan.pengaturan" class="font-bold underline underline-offset-2">Pengaturan pembayaran &amp; iklan →</a>
    </section>

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div v-for="k in kartu" :key="k.label" class="rounded-2xl bg-white border border-stone-100 shadow-card px-4 py-3.5">
        <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-500">{{ k.label }}</p>
        <p class="num text-[19px] font-extrabold text-cam-ink mt-1 whitespace-nowrap">{{ k.nilai }}</p>
        <p class="text-[11px] text-stone-500 mt-0.5">{{ k.ket }}</p>
      </div>
    </section>

    <div class="grid gap-5 xl:grid-cols-[2fr_3fr]">
      <section class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
        <header class="px-5 py-3.5 border-b border-stone-100">
          <h3 class="text-[13.5px] font-bold text-cam-ink">Sebaran paket</h3>
          <p class="text-[11.5px] text-stone-500 mt-0.5">{{ props.ringkasan.tanpaLangganan }} perusahaan non-demo belum berlangganan (Bronze).</p>
        </header>
        <table class="w-full text-[12.5px]">
          <thead><tr class="text-left text-stone-500"><th class="px-5 py-2 font-semibold">Paket</th><th v-for="s in STATUS" :key="s" class="px-2 py-2 font-semibold text-right">{{ LABEL[s] }}</th></tr></thead>
          <tbody class="divide-y divide-stone-100">
            <tr v-for="p in props.sebaran" :key="p.kode">
              <td class="px-5 py-2.5"><span class="inline-flex items-center gap-2 font-semibold text-cam-ink"><LencanaAnggota :lencana="p.lencana" :ukuran="16" />{{ p.nama.split(' — ')[0] }}</span></td>
              <td v-for="s in STATUS" :key="s" class="px-2 py-2.5 text-right num">{{ p.status[s] || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </section>

      <section class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
        <header class="px-5 py-3.5 border-b border-stone-100">
          <div class="flex items-center gap-3">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Iklan pembuka modul — 30 hari</h3>
            <a :href="props.tautan.iklan" class="ml-auto text-[12px] font-semibold text-cam-orange hover:underline">Kelola iklan & sponsor</a>
          </div>
          <p class="text-[11.5px] text-stone-500 mt-0.5">Agregat harian tanpa data pribadi.</p>
        </header>
        <div class="overflow-x-auto">
          <table class="w-full min-w-[680px] text-[12.5px]">
            <thead><tr class="text-left text-stone-500"><th class="px-5 py-2 font-semibold">Kampanye</th><th class="px-2 py-2 font-semibold text-right">Tayang</th><th class="px-2 py-2 font-semibold text-right">Selesai</th><th class="px-2 py-2 font-semibold text-right">Lewati</th><th class="px-2 py-2 font-semibold text-right">Klik upgrade</th><th class="px-2 py-2 font-semibold text-right">Prospek</th><th class="px-2 py-2 font-semibold text-right">CTR</th><th class="px-5 py-2 font-semibold text-right">Nilai</th></tr></thead>
            <tbody class="divide-y divide-stone-100">
              <tr v-for="k in props.iklan" :key="k.id">
                <td class="px-5 py-2.5 font-semibold text-cam-ink">{{ k.judul }}<span v-if="k.cadangan" class="ml-1.5 text-[10px] font-bold text-stone-400">EQOHSEE</span></td>
                <td class="px-2 py-2.5 text-right num">{{ k.tayang }}</td>
                <td class="px-2 py-2.5 text-right num">{{ k.selesai }}</td>
                <td class="px-2 py-2.5 text-right num">{{ k.lewati }}</td>
                <td class="px-2 py-2.5 text-right num">{{ k.klikUpgrade }}</td>
                <td class="px-2 py-2.5 text-right num">{{ k.prospek }}</td>
                <td class="px-2 py-2.5 text-right num">{{ k.ctr }}%</td>
                <td class="px-5 py-2.5 text-right num font-semibold">{{ rupiah(k.nilai) }}</td>
              </tr>
              <tr v-if="!props.iklan.length"><td colspan="8" class="px-5 py-4 text-stone-500">Belum ada tayangan.</td></tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <section class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
      <header class="px-5 py-3.5 border-b border-stone-100"><h3 class="text-[13.5px] font-bold text-cam-ink">Langganan hidup (berakhir paling dekat)</h3></header>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[640px] text-[12.5px]">
          <tbody class="divide-y divide-stone-100">
            <tr v-for="(l, i) in props.langganan" :key="i">
              <td class="px-5 py-2.5 font-semibold text-cam-ink">{{ l.perusahaan }}</td>
              <td class="px-3 py-2.5">{{ l.paket }} · {{ l.siklus }}</td>
              <td class="px-3 py-2.5"><span class="rounded-full border px-2 py-0.5 text-[10.5px] font-bold" :class="WARNA_STATUS[l.status]">{{ l.statusLabel }}</span></td>
              <td class="px-3 py-2.5 whitespace-nowrap">berakhir {{ tanggal(l.berakhir) }}</td>
              <td class="px-5 py-2.5 text-stone-500">{{ l.otomatis ? 'otomatis' : 'manual' }}</td>
            </tr>
            <tr v-if="!props.langganan.length"><td class="px-5 py-4 text-stone-500">Belum ada langganan.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <div class="grid gap-5 xl:grid-cols-2">
      <section class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
        <header class="px-5 py-3.5 border-b border-stone-100 flex items-center">
          <h3 class="text-[13.5px] font-bold text-cam-ink">Tagihan membership terbaru</h3>
          <a :href="props.tautan.tagihan" class="ml-auto text-[12px] font-semibold text-cam-orange hover:underline">Semua tagihan</a>
        </header>
        <ul class="divide-y divide-stone-100">
          <li v-for="t in props.tagihan" :key="t.nomor" class="px-5 py-2.5 flex items-center gap-3 text-[12.5px]">
            <a :href="t.url" class="min-w-0 flex-1"><span class="num font-semibold text-cam-ink">{{ t.nomor }}</span><span class="block text-[11px] text-stone-500 truncate">{{ t.perusahaan }} · {{ t.jenis }} · {{ t.gerbang ?? 'manual' }}</span></a>
            <span class="num font-semibold whitespace-nowrap">{{ rupiah(t.total) }}</span>
            <span class="rounded-full border px-2 py-0.5 text-[10.5px] font-bold whitespace-nowrap" :class="WARNA_STATUS[t.status]">{{ t.statusLabel }}</span>
          </li>
          <li v-if="!props.tagihan.length" class="px-5 py-4 text-[12.5px] text-stone-500">Belum ada tagihan.</li>
        </ul>
      </section>

      <section class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
        <header class="px-5 py-3.5 border-b border-stone-100"><h3 class="text-[13.5px] font-bold text-cam-ink">Webhook gateway</h3></header>
        <ul class="divide-y divide-stone-100">
          <li v-for="(w, i) in props.webhook" :key="i" class="px-5 py-2.5 text-[12.5px]">
            <span class="font-semibold" :class="w.status === 'galat' ? 'text-rose-700' : 'text-cam-ink'">{{ w.status }}</span>
            <span class="text-stone-500"> · {{ w.gerbang }} · {{ w.ref ?? '—' }}</span>
            <span class="block text-[11px] text-stone-500">{{ w.hasil }} · {{ w.waktu }}</span>
          </li>
          <li v-if="!props.webhook.length" class="px-5 py-4 text-[12.5px] text-stone-500">Belum ada webhook.</li>
        </ul>
      </section>
    </div>

    <section class="rounded-2xl bg-white border border-stone-100 shadow-card p-5">
      <h3 class="text-[13.5px] font-bold text-cam-ink">Berikan paket tanpa tagihan</h3>
      <p class="text-[11.5px] text-stone-500 mt-0.5">Kontrak VVIP, pelanggan lama yang dipindah ke Cloud, atau kompensasi. Dicatat di riwayat beserta alasannya.</p>
      <form class="grid gap-3 md:grid-cols-6 mt-4 items-end" @submit.prevent="berikan">
        <label class="md:col-span-2 text-[12px] font-semibold text-stone-600">Perusahaan
          <select v-model="form.company_id" required class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px]">
            <option value="" disabled>Pilih perusahaan</option>
            <option v-for="c in props.pilihan.perusahaan" :key="c.nilai" :value="c.nilai">{{ c.label }}</option>
          </select>
        </label>
        <label class="text-[12px] font-semibold text-stone-600">Paket
          <select v-model="form.paket" class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px]">
            <option v-for="p in props.pilihan.paket" :key="p.nilai" :value="p.nilai">{{ p.label }}</option>
          </select>
        </label>
        <label class="text-[12px] font-semibold text-stone-600">Siklus
          <select v-model="form.siklus" class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px]">
            <option value="bulanan">Bulanan</option><option value="tahunan">Tahunan</option><option value="kontrak">Kontrak</option>
          </select>
        </label>
        <label class="text-[12px] font-semibold text-stone-600">Berlaku sampai
          <input v-model="form.sampai" type="date" required class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px]">
        </label>
        <label class="md:col-span-5 text-[12px] font-semibold text-stone-600">Alasan
          <input v-model="form.alasan" type="text" required minlength="5" maxlength="255" class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px]"
                 placeholder="mis. Kontrak VVIP no. 12/2026, atau pelanggan lama dipindah ke Cloud">
        </label>
        <button type="submit" class="rounded-xl bg-cam-lime px-4 py-2.5 text-[13px] font-bold text-white hover:bg-cam-lime-dark disabled:opacity-50"
                :disabled="form.processing">Berikan</button>
        <p v-for="(g, k) in form.errors" :key="k" class="md:col-span-6 text-[11.5px] text-red-600">{{ g }}</p>
      </form>
    </section>

    <section class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
      <header class="px-5 py-3.5 border-b border-stone-100"><h3 class="text-[13.5px] font-bold text-cam-ink">Riwayat langganan terbaru</h3></header>
      <ul class="divide-y divide-stone-100">
        <li v-for="(r, i) in props.riwayat" :key="i" class="px-5 py-2.5 text-[12.5px]">
          <span class="font-semibold text-cam-ink">{{ r.perusahaan ?? '—' }}</span> · {{ r.peristiwa }}<template v-if="r.paket"> · {{ r.paket }}</template>
          <span class="block text-[11px] text-stone-500">{{ r.waktu }} · {{ r.oleh }}</span>
        </li>
        <li v-if="!props.riwayat.length" class="px-5 py-4 text-[12.5px] text-stone-500">Belum ada riwayat.</li>
      </ul>
    </section>
  </div>
</template>
