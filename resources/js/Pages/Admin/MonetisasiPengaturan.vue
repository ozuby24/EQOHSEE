<script setup lang="ts">
/**
 * Monetisasi → Pengaturan (PASANG Update 29).
 *
 * Tiga bagian, tiga formulir terpisah — menyimpan iklan tidak boleh
 * menyentuh kunci pembayaran, dan sebaliknya:
 *  1. Gateway pembayaran: manual, Midtrans Snap, atau Xendit Invoice.
 *     Kunci tidak pernah dikirim ke halaman ini; yang ada hanya penanda
 *     "terpasang" dan empat karakter terakhirnya. Kolom kunci selalu mulai
 *     kosong, dan kosong berarti "biarkan yang sudah ada".
 *  2. Google AdSense: kode penerbit, unit banner, domain, tulisan Panduan
 *     untuk pengunjung, iklan non-personalisasi, baris ads.txt tambahan.
 *  3. Monetag Direct Link: item bersponsor berlabel, per tempat.
 *  4. Monetag Multitag (Update 51): satu skrip untuk OnClick, In-Page Push, dan
 *     notifikasi. Mati secara bawaan; admin memilih letaknya.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputSandi from '../../Components/InputSandi.vue';
import { propHalaman } from '../../halaman';

interface KeadaanKunci { terpasang: boolean; ekor: string | null; dariEnv: boolean }

const props = propHalaman<{
  mode: { cloud: boolean; host: string };
  bayar: {
    gerbang: string; aktif: string; produksi: boolean;
    pilihan: { nilai: string; label: string }[];
    siap: Record<string, boolean>;
    kunci: Record<string, KeadaanKunci>;
    webhook: Record<string, string>;
    simulasi: { aktif: boolean; penguji: string };
  };
  adsense: {
    aktif: boolean; client: string; slot: string; domain: string; publik: boolean; npa: boolean; adsTxt: string;
    siap: boolean; hostCocok: boolean; clientSah: boolean; adsTxtUrl: string; isiAdsTxt: string | null;
    unit: { jenis: string; label: string; aktif: boolean; slot: string; bawaan: string }[];
    infeedLayout: string; infeedLayoutBawaan: string;
    keadaan: {
      hari: number; diminta: number; terisi: number; kosong: number; diblokir: number;
      perJenis: Record<string, { terisi: number; kosong: number; diblokir: number }>;
      nada: 'baik' | 'ingat' | 'gawat'; diagnosis: string;
    };
    pratinjau: boolean;
  };
  monetag: {
    aktif: boolean; tautan: string; tempat: string[]; judul: string; uraian: string; siap: boolean;
    pilihanTempat: { nilai: string; label: string }[];
    klik: { total: number; perTempat: Record<string, number>; harian: { tanggal: string; klik: number }[] };
    multitag: {
      tempat: string[]; skrip: string; zona: string; siap: boolean; hostCocok: boolean;
      bawaan: { skrip: string; zona: string };
      pilihanTempat: { nilai: string; label: string }[];
      swAda: boolean; swZona: string | null;
    };
  };
  tautan: { bayar: string; iklan: string; monetisasi: string; sponsor: string; pratinjau: string; dasbor: string };
}>();

/* ── 1. Pembayaran ── */
const bayar = useForm({
  gerbang: props.bayar.gerbang,
  produksi: props.bayar.produksi,
  midtrans_server_key: '',
  xendit_secret_key: '',
  xendit_callback_token: '',
  hapus: [] as string[],
  simulasi_penguji: props.bayar.simulasi.penguji,
});

const KUNCI: Record<string, { label: string; gerbang: string; dari: string }> = {
  midtrans_server_key: { label: 'Server Key Midtrans', gerbang: 'midtrans', dari: 'Midtrans Dashboard → Settings → Access Keys' },
  xendit_secret_key: { label: 'Secret API Key Xendit', gerbang: 'xendit', dari: 'Xendit Dashboard → Settings → API Keys (izin Money-in: Write)' },
  xendit_callback_token: { label: 'Callback Verification Token Xendit', gerbang: 'xendit', dari: 'Xendit Dashboard → Settings → Webhooks' },
};

function simpanBayar() {
  bayar.post(props.tautan.bayar, {
    preserveScroll: true,
    onSuccess: () => bayar.reset('midtrans_server_key', 'xendit_secret_key', 'xendit_callback_token', 'hapus'),
  });
}

function tandaiHapus(isian: string, nyala: boolean) {
  bayar.hapus = nyala ? [...new Set([...bayar.hapus, isian])] : bayar.hapus.filter((h) => h !== isian);
}

/* ── 2 & 3. Iklan ── */
const iklan = useForm({
  adsense_aktif: props.adsense.aktif,
  adsense_client: props.adsense.client,
  // Update 32: empat jenis unit; isian kosong = unit bawaan.
  adsense_slot: props.adsense.unit.find((u) => u.jenis === 'tampilan')?.slot ?? '',
  adsense_slot_multipleks: props.adsense.unit.find((u) => u.jenis === 'multipleks')?.slot ?? '',
  adsense_slot_infeed: props.adsense.unit.find((u) => u.jenis === 'infeed')?.slot ?? '',
  adsense_slot_artikel: props.adsense.unit.find((u) => u.jenis === 'artikel')?.slot ?? '',
  adsense_infeed_layout: props.adsense.infeedLayout,
  adsense_unit: props.adsense.unit.filter((u) => u.aktif).map((u) => u.jenis),
  adsense_domain: props.adsense.domain,
  adsense_publik: props.adsense.publik,
  adsense_npa: props.adsense.npa,
  adsense_ads_txt: props.adsense.adsTxt,
  monetag_aktif: props.monetag.aktif,
  monetag_tautan: props.monetag.tautan,
  monetag_tempat: [...props.monetag.tempat],
  monetag_judul: props.monetag.judul,
  monetag_uraian: props.monetag.uraian,
  monetag_multitag_tempat: [...props.monetag.multitag.tempat],
  monetag_multitag_skrip: props.monetag.multitag.skrip,
  monetag_multitag_zona: props.monetag.multitag.zona,
});

function simpanIklan() {
  iklan.post(props.tautan.iklan, { preserveScroll: true });
}

const klikMaks = computed(() => Math.max(1, ...props.monetag.klik.harian.map((h) => h.klik)));

/** Isian nomor unit per jenis — kunci form sesuai controller. */
const ISIAN_SLOT: Record<string, 'adsense_slot' | 'adsense_slot_multipleks' | 'adsense_slot_infeed' | 'adsense_slot_artikel'> = {
  tampilan: 'adsense_slot', multipleks: 'adsense_slot_multipleks', infeed: 'adsense_slot_infeed', artikel: 'adsense_slot_artikel',
};

const kelasInput = 'mt-1 w-full rounded-xl border-stone-200 text-[12.5px]';
</script>

<template>
  <Head title="Pengaturan Monetisasi" />

  <div class="space-y-5">
    <section class="rounded-2xl border px-5 py-3.5 text-[12.5px] flex flex-wrap items-center gap-x-6 gap-y-1.5"
             :class="props.mode.cloud ? 'bg-cam-lime-soft/50 border-cam-lime/30 text-cam-lime-deep' : 'bg-amber-50 border-amber-200 text-amber-900'">
      <span><strong>Mode:</strong> {{ props.mode.cloud ? 'Cloud' : 'Dedicated' }}</span>
      <span><strong>Yang melihat iklan:</strong>
        {{ props.mode.cloud ? 'workspace paket Bronze (gratis)' : 'akun di perusahaan demo (pendaftar mandiri)' }} — tidak pernah admin dan paket berbayar</span>
      <a :href="props.tautan.monetisasi" class="ml-auto font-bold underline underline-offset-2">← Monetization Center</a>
    </section>

    <!-- ══════════ 1. Gateway pembayaran ══════════ -->
    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink">Gateway pembayaran</h3>
      <p class="text-[11.5px] text-stone-500 leading-relaxed mt-1 mb-4">
        Tagihan langganan dibayar lewat gateway ini; begitu gateway mengabari lunas, paket langsung aktif.
        Gateway otomatis yang dipilih tetapi kuncinya belum lengkap tidak dipakai — checkout jatuh ke pembayaran manual.
        Sekarang dipakai: <strong class="text-cam-ink">{{ props.bayar.pilihan.find((p) => p.nilai === props.bayar.aktif)?.label }}</strong>.
      </p>

      <form class="space-y-4" @submit.prevent="simpanBayar">
        <div class="grid gap-2.5 sm:grid-cols-3">
          <button v-for="p in props.bayar.pilihan" :key="p.nilai" type="button"
                  class="text-left rounded-xl border px-4 py-3 transition"
                  :class="bayar.gerbang === p.nilai ? 'border-cam-lime-deep bg-cam-lime-soft/50 ring-1 ring-cam-lime-deep' : 'border-stone-200 hover:border-cam-lime'"
                  :aria-pressed="bayar.gerbang === p.nilai" @click="bayar.gerbang = p.nilai">
            <span class="block text-[12.5px] font-bold text-cam-ink">{{ p.label }}</span>
            <span class="block text-[11px] mt-1"
                  :class="p.nilai === 'manual' || props.bayar.siap[p.nilai] ? 'text-emerald-700 font-semibold' : 'text-stone-500'">
              {{ p.nilai === 'manual' ? 'Selalu tersedia' : (props.bayar.siap[p.nilai] ? 'Kunci lengkap' : 'Kunci belum lengkap') }}
            </span>
          </button>
        </div>

        <div v-for="(info, isian) in KUNCI" v-show="info.gerbang === bayar.gerbang" :key="isian" class="block">
          <label :for="`kunci-${isian}`" class="block text-[12px] font-semibold text-cam-ink">{{ info.label }}</label>
          <InputSandi :id="`kunci-${isian}`" v-model="(bayar as any)[isian]" autocomplete="off" :sebutan="info.label"
                      :placeholder="props.bayar.kunci[isian]?.terpasang
                        ? `Terpasang …${props.bayar.kunci[isian]?.ekor}${props.bayar.kunci[isian]?.dariEnv ? ' (dari .env)' : ''} — kosongkan untuk mempertahankannya`
                        : 'Tempelkan di sini'"
                      :kelas="kelasInput + ' font-mono'" />
          <span class="block text-[11px] text-stone-500 mt-1.5">Ambil di {{ info.dari }}. Disimpan terenkripsi; tidak pernah ditampilkan lagi.</span>
          <label v-if="props.bayar.kunci[isian]?.terpasang && !props.bayar.kunci[isian]?.dariEnv"
                 class="mt-1.5 inline-flex items-center gap-2 text-[11px] text-red-700">
            <input type="checkbox" class="rounded border-stone-300" :checked="bayar.hapus.includes(isian)"
                   @change="tandaiHapus(isian, ($event.target as HTMLInputElement).checked)">
            Hapus kunci yang tersimpan
          </label>
          <span v-if="(bayar.errors as any)[isian]" class="block text-[11px] text-red-600 mt-1">{{ (bayar.errors as any)[isian] }}</span>
        </div>

        <label v-if="bayar.gerbang === 'midtrans'" class="inline-flex items-center gap-2 text-[12px] font-semibold text-cam-ink">
          <input v-model="bayar.produksi" type="checkbox" class="rounded border-stone-300 text-cam-lime-deep">
          Mode produksi (matikan untuk Sandbox — kunci Sandbox berawalan SB-)
        </label>

        <div v-if="bayar.gerbang !== 'manual'" class="rounded-xl bg-stone-50 border border-stone-200 px-4 py-3 text-[11.5px] text-stone-600 leading-relaxed">
          <p class="font-semibold text-cam-ink">Alamat webhook — tempelkan di dasbor {{ bayar.gerbang === 'midtrans' ? 'Midtrans (Settings → Configuration → Payment Notification URL)' : 'Xendit (Settings → Webhooks → Invoices paid)' }}:</p>
          <code class="mt-1 block break-all rounded-lg bg-white border border-stone-200 px-3 py-2 font-mono text-[11.5px] text-cam-ink select-all">{{ props.bayar.webhook[bayar.gerbang] }}</code>
          <p class="mt-1.5">Tanpa webhook, pembayaran tetap tercatat lewat pemeriksaan berkala <code>php artisan bayar:rekonsiliasi</code>, tetapi paket baru aktif setelah pemeriksaan itu berjalan.</p>
        </div>

        <!-- Uji pembayaran (Update 35) -->
        <div class="rounded-xl border border-amber-200 bg-amber-50/70 px-4 py-3 text-[11.5px] text-amber-950">
          <p class="font-bold text-[12.5px]">Uji pembayaran QRIS otomatis (gerbang simulasi)</p>
          <p class="mt-1 leading-relaxed">
            QRIS yang dikonfirmasi <strong>otomatis</strong> butuh gateway (Midtrans atau Xendit) — QRIS statis biasa tidak
            mengabari siapa pun saat dibayar. Untuk memeriksa alurnya tanpa uang: admin menekan <em>Simulasikan QRIS dibayar</em>
            di Penjualan → Tagihan masuk, atau akun penguji di bawah membayar tagihannya sendiri lewat <em>Bayar (simulasi QRIS)</em>.
            Notifikasinya melewati jalur yang sama dengan webhook sungguhan; pembayaran simulasi tidak dihitung sebagai pendapatan.
          </p>
          <label for="simulasi-penguji" class="block mt-2 font-semibold">Surel akun penguji</label>
          <input id="simulasi-penguji" v-model="bayar.simulasi_penguji" type="text" autocomplete="off"
                 placeholder="uji@perusahaan-anda.co.id, kasir-uji@…"
                 class="mt-1 w-full rounded-xl border-amber-200 bg-white text-[12.5px]">
          <p v-if="bayar.errors.simulasi_penguji" class="mt-1 text-rose-700">{{ bayar.errors.simulasi_penguji }}</p>
        </div>

        <button type="submit" :disabled="bayar.processing"
                class="rounded-xl bg-cam-lime-deep px-4 py-2 text-[11.5px] font-bold text-white hover:brightness-95 transition disabled:opacity-40">
          Simpan pengaturan pembayaran
        </button>
      </form>
    </section>

    <form class="space-y-5" @submit.prevent="simpanIklan">
      <!-- ══════════ 2. Google AdSense ══════════ -->
      <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h3 class="text-[14px] font-bold text-cam-ink">Google AdSense</h3>
            <p class="text-[11.5px] text-stone-500 leading-relaxed mt-1 max-w-3xl">
              Skrip AdSense dipasang di setiap halaman modul untuk akun yang melihat iklan, dan di tulisan Panduan untuk pengunjung.
              Tidak pernah di halaman depan, harga, Tentang, Hubungi kami, halaman hukum, masuk, pembayaran, admin, cetak, formulir, atau layar Terkunci.
              Iklan Otomatis yang dinyalakan di dasbor AdSense langsung tayang; empat unit iklan di bawah dipasang di tempatnya masing-masing.
            </p>
          </div>
          <span class="rounded-full px-3 py-1 text-[11px] font-bold"
                :class="props.adsense.siap ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-stone-100 text-stone-600 border border-stone-200'">
            {{ props.adsense.siap ? 'Menyala di ' + props.mode.host : 'Tidak dimuat di ' + props.mode.host }}
          </span>
        </div>

        <!-- Update 34: keadaan unit dari peramban pengguna — menjawab "kenapa iklan tidak muncul". -->
        <div class="mt-4 rounded-xl border px-4 py-3"
             :class="{ baik: 'bg-emerald-50/60 border-emerald-200', ingat: 'bg-amber-50 border-amber-200', gawat: 'bg-rose-50 border-rose-200' }[props.adsense.keadaan.nada]">
          <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-stone-500">Keadaan unit {{ props.adsense.keadaan.hari }} hari terakhir</p>
          <dl class="mt-2 grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div><dt class="text-[11px] text-stone-500">Diminta</dt><dd class="num text-[18px] font-extrabold text-cam-ink">{{ props.adsense.keadaan.diminta }}</dd></div>
            <div><dt class="text-[11px] text-stone-500">Terisi iklan</dt><dd class="num text-[18px] font-extrabold text-emerald-700">{{ props.adsense.keadaan.terisi }}</dd></div>
            <div><dt class="text-[11px] text-stone-500">Kosong (tidak diisi Google)</dt><dd class="num text-[18px] font-extrabold text-amber-700">{{ props.adsense.keadaan.kosong }}</dd></div>
            <div><dt class="text-[11px] text-stone-500">Diblokir peramban</dt><dd class="num text-[18px] font-extrabold text-stone-600">{{ props.adsense.keadaan.diblokir }}</dd></div>
          </dl>
          <p class="mt-2 text-[12px] leading-relaxed text-cam-ink">{{ props.adsense.keadaan.diagnosis }}</p>
          <!-- Update 35: admin tidak pernah melihat iklan — pratinjau uji untuk memeriksanya sendiri. -->
          <div class="mt-3 flex flex-wrap items-center gap-2">
            <button type="button" @click="router.post(props.tautan.pratinjau, {}, { preserveScroll: true })"
                    class="rounded-xl px-3.5 py-2 text-[11.5px] font-bold transition"
                    :class="props.adsense.pratinjau ? 'bg-amber-600 text-white hover:bg-amber-700' : 'bg-cam-lime-deep text-white hover:brightness-95'">
              {{ props.adsense.pratinjau ? 'Matikan pratinjau iklan' : 'Pratinjau iklan sebagai akun gratis' }}
            </button>
            <a v-if="props.adsense.pratinjau" :href="props.tautan.dasbor" class="text-[11.5px] font-semibold text-cam-lime-deep hover:underline">Buka Dashboard untuk melihatnya →</a>
            <span class="text-[10.5px] text-stone-500">Admin tidak pernah diperlihatkan iklan; pratinjau memakai iklan uji (data-adtest) yang tidak dihitung dan tidak dibayar.</span>
          </div>
          <p class="mt-1 text-[10.5px] text-stone-500">Diagnosis dari peramban pengguna, bukan angka tayangan — tayangan dan pendapatan resmi ada di dasbor AdSense.</p>
        </div>

        <p v-if="props.adsense.aktif && !props.adsense.hostCocok" class="mt-3 rounded-xl bg-amber-50 border border-amber-200 px-4 py-2.5 text-[11.5px] text-amber-900">
          Domain <strong>{{ props.mode.host }}</strong> tidak ada di daftar domain di bawah, jadi skrip AdSense tidak dimuat di server ini.
          AdSense hanya melayani situs yang terdaftar di akun Anda (AdSense → Situs).
        </p>

        <div class="mt-4 grid gap-4 sm:grid-cols-2">
          <label class="inline-flex items-center gap-2 text-[12px] font-semibold text-cam-ink sm:col-span-2">
            <input v-model="iklan.adsense_aktif" type="checkbox" class="rounded border-stone-300 text-cam-lime-deep">
            Nyalakan Google AdSense
          </label>

          <label class="block">
            <span class="block text-[12px] font-semibold text-cam-ink">Kode penerbit</span>
            <input v-model="iklan.adsense_client" type="text" :class="kelasInput + ' font-mono'" placeholder="ca-pub-0000000000000000" autocomplete="off">
            <span class="block text-[11px] text-stone-500 mt-1.5">Nilai <code>client=</code> pada kode AdSense Anda.</span>
            <span v-if="iklan.errors.adsense_client" class="block text-[11px] text-red-600 mt-1">{{ iklan.errors.adsense_client }}</span>
          </label>

          <label class="block">
            <span class="block text-[12px] font-semibold text-cam-ink">Domain</span>
            <input v-model="iklan.adsense_domain" type="text" :class="kelasInput" placeholder="eqohsee.id" autocomplete="off">
            <span class="block text-[11px] text-stone-500 mt-1.5">Pisahkan dengan koma; subdomain ikut. Kosong = tidak dimuat di mana pun.</span>
          </label>

          <div class="space-y-2 pt-1">
            <label class="flex items-start gap-2 text-[12px] text-cam-ink">
              <input v-model="iklan.adsense_publik" type="checkbox" class="mt-0.5 rounded border-stone-300 text-cam-lime-deep">
              <span><strong class="font-semibold">Tulisan Panduan untuk pengunjung</strong><br>
                <span class="text-[11px] text-stone-500">Iklan hanya tampil di tulisan Panduan yang dibaca tanpa akun. Bukti kepemilikan situs (meta AdSense dan ads.txt) tetap ada di halaman terbuka walau ini dimatikan.</span></span>
            </label>
            <label class="flex items-start gap-2 text-[12px] text-cam-ink">
              <input v-model="iklan.adsense_npa" type="checkbox" class="mt-0.5 rounded border-stone-300 text-cam-lime-deep">
              <span><strong class="font-semibold">Hanya iklan non-personalisasi</strong><br>
                <span class="text-[11px] text-stone-500">Tanpa kuki iklan berbasis minat; pendapatan per tayangan biasanya lebih rendah.</span></span>
            </label>
          </div>

          <!-- Update 32: empat jenis unit iklan dari akun AdSense. Isian
               kosong memakai unit bawaannya; sakelar mematikan satu jenis
               tanpa mematikan yang lain. -->
          <fieldset class="sm:col-span-2 rounded-xl border border-stone-200 overflow-hidden">
            <legend class="sr-only">Unit iklan</legend>
            <div class="px-4 py-2.5 bg-stone-50 border-b border-stone-200 text-[12px] font-semibold text-cam-ink">
              Unit iklan <span class="font-normal text-stone-500">— AdSense → Iklan → Menurut unit iklan → salin angka <code>data-ad-slot</code></span>
            </div>
            <div v-for="u in props.adsense.unit" :key="u.jenis"
                 class="px-4 py-3 border-b last:border-b-0 border-stone-100 grid gap-2 md:grid-cols-[minmax(0,1fr)_200px] md:items-center">
              <label class="flex items-start gap-2 text-[12px] text-cam-ink">
                <input v-model="iklan.adsense_unit" type="checkbox" :value="u.jenis" class="mt-0.5 rounded border-stone-300 text-cam-lime-deep">
                <span>{{ u.label }}</span>
              </label>
              <div>
                <input v-model="iklan[ISIAN_SLOT[u.jenis]]" type="text" inputmode="numeric" :aria-label="`Nomor unit ${u.label}`"
                       class="w-full rounded-xl border-stone-200 text-[12.5px] font-mono" :placeholder="u.bawaan" autocomplete="off">
                <span v-if="iklan.errors[ISIAN_SLOT[u.jenis]]" class="block text-[11px] text-red-600 mt-1">{{ iklan.errors[ISIAN_SLOT[u.jenis]] }}</span>
                <template v-if="u.jenis === 'infeed'">
                  <input v-model="iklan.adsense_infeed_layout" type="text" aria-label="data-ad-layout-key unit in-feed"
                         class="mt-1.5 w-full rounded-xl border-stone-200 text-[12.5px] font-mono" :placeholder="props.adsense.infeedLayoutBawaan" autocomplete="off">
                  <span class="block text-[10.5px] text-stone-500 mt-1">data-ad-layout-key</span>
                  <span v-if="iklan.errors.adsense_infeed_layout" class="block text-[11px] text-red-600 mt-1">{{ iklan.errors.adsense_infeed_layout }}</span>
                </template>
              </div>
            </div>
          </fieldset>

          <label class="block sm:col-span-2">
            <span class="block text-[12px] font-semibold text-cam-ink">Baris ads.txt tambahan <span class="font-normal text-stone-400">(opsional)</span></span>
            <textarea v-model="iklan.adsense_ads_txt" rows="3" :class="kelasInput + ' font-mono'"
                      placeholder="contoh.com, 12345, DIRECT, abcdef0123456789"></textarea>
            <span class="block text-[11px] text-stone-500 mt-1.5">
              Baris Google dibuat sendiri dari kode penerbit. Isi di sini hanya bila jaringan iklan lain memintanya.
              <a :href="props.adsense.adsTxtUrl" target="_blank" rel="noopener" class="text-cam-lime-deep font-semibold hover:underline">Lihat /ads.txt</a>
            </span>
            <span v-if="iklan.errors.adsense_ads_txt" class="block text-[11px] text-red-600 mt-1">{{ iklan.errors.adsense_ads_txt }}</span>
          </label>
        </div>
      </section>

      <!-- ══════════ 3. Monetag ══════════ -->
      <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h3 class="text-[14px] font-bold text-cam-ink">Monetag — item bersponsor</h3>
            <p class="text-[11.5px] text-stone-500 leading-relaxed mt-1 max-w-3xl">
              Kartu berlabel "Sponsor" yang membuka Direct Link Monetag di tab baru — hanya bila pengguna mengkliknya sendiri.
              Kartu ini tidak memakai pop-under atau klik yang dibelokkan. Format itu hanya ada di Multitag di bawah, yang mati secara bawaan.
            </p>
          </div>
          <span class="rounded-full px-3 py-1 text-[11px] font-bold"
                :class="props.monetag.siap ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-stone-100 text-stone-600 border border-stone-200'">
            {{ props.monetag.siap ? 'Menyala' : 'Mati' }}
          </span>
        </div>

        <div class="mt-4 grid gap-4 sm:grid-cols-2">
          <label class="inline-flex items-center gap-2 text-[12px] font-semibold text-cam-ink sm:col-span-2">
            <input v-model="iklan.monetag_aktif" type="checkbox" class="rounded border-stone-300 text-cam-lime-deep">
            Nyalakan Monetag
          </label>

          <label class="block sm:col-span-2">
            <span class="block text-[12px] font-semibold text-cam-ink">Direct Link</span>
            <input v-model="iklan.monetag_tautan" type="url" :class="kelasInput + ' font-mono'" placeholder="https://…" autocomplete="off">
            <span class="block text-[11px] text-stone-500 mt-1.5">Monetag → Sites &amp; Zones → Direct Link → salin alamatnya.</span>
            <span v-if="iklan.errors.monetag_tautan" class="block text-[11px] text-red-600 mt-1">{{ iklan.errors.monetag_tautan }}</span>
          </label>

          <fieldset class="sm:col-span-2">
            <legend class="block text-[12px] font-semibold text-cam-ink">Tempat</legend>
            <div class="mt-1.5 flex flex-wrap gap-x-5 gap-y-2">
              <label v-for="t in props.monetag.pilihanTempat" :key="t.nilai" class="inline-flex items-center gap-2 text-[12px] text-cam-ink">
                <input v-model="iklan.monetag_tempat" type="checkbox" :value="t.nilai" class="rounded border-stone-300 text-cam-lime-deep">
                {{ t.label }}
                <span class="num text-[11px] text-stone-500">· {{ props.monetag.klik.perTempat[t.nilai] ?? 0 }} klik/30 hr</span>
              </label>
            </div>
          </fieldset>

          <label class="block">
            <span class="block text-[12px] font-semibold text-cam-ink">Judul kartu</span>
            <input v-model="iklan.monetag_judul" type="text" maxlength="80" :class="kelasInput">
          </label>
          <label class="block">
            <span class="block text-[12px] font-semibold text-cam-ink">Keterangan kartu</span>
            <input v-model="iklan.monetag_uraian" type="text" maxlength="200" :class="kelasInput">
          </label>
        </div>

        <div class="mt-5">
          <p class="text-[12px] font-semibold text-cam-ink">Klik 30 hari terakhir: <span class="num">{{ props.monetag.klik.total }}</span></p>
          <div v-if="props.monetag.klik.harian.length" class="mt-2 flex h-16 items-end gap-[3px]" role="img"
               :aria-label="`Klik per hari, ${props.monetag.klik.total} klik dalam 30 hari`">
            <span v-for="h in props.monetag.klik.harian" :key="h.tanggal" class="flex-1 rounded-t bg-cam-lime-deep/70"
                  :style="{ height: `${Math.max(4, (h.klik / klikMaks) * 100)}%` }" :title="`${h.tanggal}: ${h.klik} klik`"></span>
          </div>
          <p v-else class="mt-1 text-[11.5px] text-stone-500">Belum ada klik. Pendapatannya dibaca di dasbor Monetag.</p>
        </div>
      </section>

      <!-- ══════════ 4. Monetag Multitag (Update 51) ══════════ -->
      <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5" aria-labelledby="judul-multitag">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h3 id="judul-multitag" class="text-[14px] font-bold text-cam-ink">Monetag Multitag</h3>
            <p class="text-[11.5px] text-stone-500 leading-relaxed mt-1 max-w-3xl">
              Satu tag untuk beberapa format Monetag: OnClick (pop-under), In-Page Push, dan notifikasi lewat berkas
              <code class="font-mono">/sw.js</code> di akar situs. Berbeda dari kartu sponsor, skripnya berjalan sendiri di halaman
              dan memunculkan iklannya tanpa menunggu klik pada kartu. Mati secara bawaan.
            </p>
          </div>
          <span class="rounded-md border px-2.5 py-1 text-[11px] font-bold"
                :class="props.monetag.multitag.siap ? 'border-emerald-300 text-emerald-800' : 'border-stone-300 text-stone-600'">
            {{ props.monetag.multitag.siap ? 'Menyala' : 'Mati' }}
          </span>
        </div>

        <p class="mt-4 rounded-xl border border-amber-300 px-4 py-3 text-[11.5px] leading-relaxed text-stone-700">
          <strong class="text-amber-800">Peringatan AdSense.</strong>
          Pop-under dan notifikasi paksa di halaman yang juga memuat AdSense dapat dinilai mengganggu pengunjung dan
          membahayakan persetujuan atau akun AdSense. Selama situs menunggu tinjauan ulang AdSense, biarkan
          "Halaman terbuka" tidak dicentang. Tulisan Panduan yang memuat unit AdSense tidak pernah dipasangi Multitag;
          untuk memasangnya di tulisan, matikan "Tulisan Panduan untuk pengunjung" di bagian AdSense.
        </p>

        <fieldset class="mt-4">
          <legend class="block text-[12px] font-semibold text-cam-ink">Pasang di</legend>
          <div class="mt-1.5 space-y-2">
            <label v-for="t in props.monetag.multitag.pilihanTempat" :key="t.nilai" class="flex items-start gap-2 text-[12px] text-cam-ink">
              <input v-model="iklan.monetag_multitag_tempat" type="checkbox" :value="t.nilai" class="mt-0.5 rounded border-stone-300 text-cam-lime-deep">
              <span>{{ t.label }}</span>
            </label>
          </div>
          <p class="mt-1.5 text-[11px] text-stone-500">Tanpa centang, Multitag tidak dipasang di mana pun.</p>
          <p v-if="iklan.errors.monetag_multitag_tempat" class="text-[11px] text-red-600 mt-1">{{ iklan.errors.monetag_multitag_tempat }}</p>
        </fieldset>

        <div class="mt-4 grid gap-4 sm:grid-cols-2">
          <label class="block">
            <span class="block text-[12px] font-semibold text-cam-ink">Alamat skrip</span>
            <input v-model="iklan.monetag_multitag_skrip" type="url" :class="kelasInput + ' font-mono'"
                   :placeholder="props.monetag.multitag.bawaan.skrip" autocomplete="off">
            <span class="block text-[11px] text-stone-500 mt-1.5">Nilai <code class="font-mono">src</code> pada tag dari Monetag. Kosong berarti memakai tag eqohsee.id bawaan.</span>
            <span v-if="iklan.errors.monetag_multitag_skrip" class="block text-[11px] text-red-600 mt-1">{{ iklan.errors.monetag_multitag_skrip }}</span>
          </label>
          <label class="block">
            <span class="block text-[12px] font-semibold text-cam-ink">Zona</span>
            <input v-model="iklan.monetag_multitag_zona" type="text" inputmode="numeric" :class="kelasInput + ' font-mono'"
                   :placeholder="props.monetag.multitag.bawaan.zona" autocomplete="off">
            <span class="block text-[11px] text-stone-500 mt-1.5">Nilai <code class="font-mono">data-zone</code> pada tag dari Monetag.</span>
            <span v-if="iklan.errors.monetag_multitag_zona" class="block text-[11px] text-red-600 mt-1">{{ iklan.errors.monetag_multitag_zona }}</span>
          </label>
        </div>

        <dl class="mt-4 grid gap-x-6 gap-y-1 text-[11.5px] sm:grid-cols-2">
          <div class="flex flex-wrap gap-x-2">
            <dt class="font-semibold text-cam-ink">Berkas /sw.js:</dt>
            <dd class="text-stone-600">
              {{ props.monetag.multitag.swAda ? `ada${props.monetag.multitag.swZona ? `, zona ${props.monetag.multitag.swZona}` : ''}` : 'tidak ada di akar situs' }}
            </dd>
          </div>
          <div class="flex flex-wrap gap-x-2">
            <dt class="font-semibold text-cam-ink">Domain {{ props.mode.host }}:</dt>
            <dd class="text-stone-600">
              {{ props.monetag.multitag.hostCocok ? 'ada di daftar domain, Multitag boleh dipasang' : 'tidak ada di daftar domain, Multitag tidak dipasang' }}
            </dd>
          </div>
        </dl>

        <p class="mt-3 text-[11px] leading-relaxed text-stone-500">
          Tidak pernah dipasang di halaman masuk, daftar, harga, pembayaran, formulir, cetak, admin, halaman hukum, halaman
          Tentang, Hubungi kami, Kebijakan redaksi dan Syarat layanan, atau hasil pencarian, dan tidak pernah bagi admin
          dan paket berbayar. Domain mengikuti daftar domain di bagian AdSense. Untuk memeriksanya, buka situs tanpa masuk
          (halaman terbuka) atau dengan akun paket gratis. Jangan mengklik iklan sendiri: Monetag menghitungnya sebagai klik palsu.
        </p>
      </section>

      <div class="flex flex-wrap items-center gap-3">
        <button type="submit" :disabled="iklan.processing"
                class="rounded-xl bg-cam-lime-deep px-4 py-2 text-[11.5px] font-bold text-white hover:brightness-95 transition disabled:opacity-40">
          Simpan pengaturan iklan
        </button>
        <a :href="props.tautan.sponsor" class="text-[11.5px] font-semibold text-cam-lime-deep hover:underline">Sponsor langsung &amp; iklan pembuka modul →</a>
      </div>
    </form>
  </div>
</template>
