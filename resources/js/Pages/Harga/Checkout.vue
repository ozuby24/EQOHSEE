<script setup lang="ts">
/**
 * Checkout membership. Layar hanya mengirim PILIHAN (paket, siklus, modul,
 * add-on); jenis tagihan dan jumlahnya diputuskan ulang di server dengan
 * aturan yang sama dengan pratinjau di sini (HargaController::rencana).
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import LencanaAnggota from '../../Components/LencanaAnggota.vue';
import { rupiah, tanggal, type PaketHarga, type TambahanHarga } from '../../anggota';

type Rencana = { jenis: 'baru' | 'upgrade' | 'turun' | 'sama'; siklus: string; jumlah: number | null; catatan: string | null };

const props = defineProps<{
  paket: PaketHarga;
  modulAudit: Array<{ kunci: string; nama: string }>;
  kuotaModul: number;
  modulAwal: string[];
  bolehTambahan: boolean;
  tambahan: TambahanHarga[];
  langganan: { paket: string; nama: string; siklus: string; status: string; statusLabel: string; berakhir: string; sisaHari: number } | null;
  rencana: { bulanan: Rencana; tahunan: Rencana };
  siklusAwal: 'bulanan' | 'tahunan';
  /** Kupon dari tautan atau penawaran lanjut personal (Update 33) — dipasang sendiri. */
  kuponAwal?: string;
  ppn: { aktif: boolean; persen: number };
  tautan: { bayar: string; harga: string; langganan: string; kupon: string };
}>();

const siklus = ref<'bulanan' | 'tahunan'>(props.siklusAwal);
const rencana = computed(() => props.rencana[siklus.value]);

const awal = props.modulAwal.filter((m) => props.modulAudit.some((a) => a.kunci === m)).slice(0, props.kuotaModul);
const form = useForm({
  paket: props.paket.slug,
  siklus: props.siklusAwal as string,
  modul: awal.length ? awal : props.modulAudit.slice(0, props.kuotaModul).map((m) => m.kunci),
  tambahan: [] as string[],
  kupon: '',
});

/* Kupon (Update 30). Server memeriksa kodenya — pratinjau di sini hanya
   menghitung potongan dari aturan kupon yang dikirim server, dan tagihan
   yang terbit memeriksanya sekali lagi. */
interface KuponSah { kode: string; jenis: 'persen' | 'nominal'; nilai: number; maksPotongan: number | null; label: string }
const kodeKupon = ref('');
const kupon = ref<KuponSah | null>(null);
const pesanKupon = ref<string | null>(null);
const memeriksaKupon = ref(false);

async function pakaiKupon() {
  const kode = kodeKupon.value.trim();
  if (!kode || memeriksaKupon.value) return;
  memeriksaKupon.value = true;
  pesanKupon.value = null;
  try {
    const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
    const res = await fetch(props.tautan.kupon, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ paket: props.paket.slug, siklus: siklus.value, kupon: kode }),
    });
    const isi = await res.json().catch(() => ({}));
    if (res.ok && isi.kupon) {
      kupon.value = isi.kupon as KuponSah;
      form.kupon = isi.kupon.kode;
    } else {
      kupon.value = null;
      form.kupon = '';
      pesanKupon.value = isi.errors?.kupon?.[0] ?? isi.message ?? 'Kupon tidak dapat dipakai.';
    }
  } catch {
    pesanKupon.value = 'Jaringan bermasalah — coba lagi.';
  } finally {
    memeriksaKupon.value = false;
  }
}

/* Kupon dari tautan surel/pop-up atau penawaran lanjut personal dipasang
   sendiri (Update 33): satu langkah lebih sedikit menuju pembayaran.
   Kupon yang tidak berlaku cukup ditolak dengan pesannya seperti biasa. */
onMounted(() => {
  if (!props.kuponAwal) return;
  kodeKupon.value = props.kuponAwal;
  pakaiKupon();
});

function lepasKupon() {
  kupon.value = null;
  form.kupon = '';
  kodeKupon.value = '';
  pesanKupon.value = null;
}

const baru = computed(() => rencana.value.jenis === 'baru');
const tambahanDipilih = computed(() => props.tambahan.filter((t) => form.tambahan.includes(t.kode)));
const kaliTambahan = computed(() => (siklus.value === 'tahunan' ? 10 : 1));

const subtotal = computed(() => {
  if (rencana.value.jumlah === null) return null;
  const add = baru.value ? tambahanDipilih.value.reduce((s, t) => s + t.harga * kaliTambahan.value, 0) : 0;

  return rencana.value.jumlah + add;
});
/* Cermin Kupon::potongan() di server. */
const potongan = computed(() => {
  const k = kupon.value;
  const s = subtotal.value ?? 0;
  if (!k || !s) return 0;
  let n = k.jenis === 'persen' ? Math.floor((s * Math.min(100, k.nilai)) / 100) : k.nilai;
  if (k.jenis === 'persen' && k.maksPotongan) n = Math.min(n, k.maksPotongan);

  return Math.max(0, Math.min(s, n));
});
const dpp = computed(() => (subtotal.value ?? 0) - potongan.value);
const ppn = computed(() => (props.ppn.aktif && dpp.value ? Math.round((dpp.value * props.ppn.persen) / 100) : 0));
const total = computed(() => dpp.value + ppn.value);

// Siklus berganti: kupon dapat terikat siklus, jadi diperiksa ulang.
watch(siklus, () => {
  if (!kupon.value) return;
  kodeKupon.value = kupon.value.kode;
  kupon.value = null;
  form.kupon = '';
  pakaiKupon();
});

function pilihModul(kunci: string) {
  if (props.kuotaModul === 1) { form.modul = [kunci]; return; }
  const i = form.modul.indexOf(kunci);
  if (i >= 0) form.modul.splice(i, 1);
  else if (form.modul.length < props.kuotaModul) form.modul.push(kunci);
}

function kirim() {
  form.siklus = siklus.value;
  form.post(props.tautan.bayar, { preserveScroll: true });
}

const TOMBOL: Record<string, string> = {
  baru: 'Terbitkan tagihan & bayar',
  upgrade: 'Upgrade & bayar selisih',
  turun: 'Jadwalkan perubahan paket',
  sama: 'Paket ini sudah aktif',
};
</script>

<template>
  <Head :title="`Checkout ${paket.nama}`" />

  <div class="grid gap-5 lg:grid-cols-[1fr_360px] items-start">
    <div class="space-y-5">
      <section class="rounded-2xl bg-white border border-stone-100 shadow-card p-5">
        <div class="flex items-center gap-3">
          <LencanaAnggota :lencana="paket.lencana" :ukuran="40" />
          <div class="min-w-0">
            <h2 class="text-[17px] font-extrabold text-cam-ink">{{ paket.nama }}</h2>
            <p class="text-[12px] text-stone-500">{{ paket.sebutan }}</p>
          </div>
          <Link :href="tautan.harga" class="ml-auto text-[12px] font-semibold text-cam-orange hover:underline shrink-0">Ganti paket</Link>
        </div>

        <div v-if="langganan" class="mt-4 rounded-xl bg-stone-50 border border-stone-100 px-4 py-3 text-[12.5px] text-stone-600">
          Sekarang: <strong class="text-cam-ink">{{ langganan.nama }}</strong> ({{ langganan.siklus }}, {{ langganan.statusLabel.toLowerCase() }})
          sampai {{ tanggal(langganan.berakhir) }}.
        </div>

        <fieldset class="mt-5">
          <legend class="text-[12.5px] font-bold text-cam-ink">Siklus tagihan</legend>
          <div class="grid gap-3 sm:grid-cols-2 mt-2">
            <label v-for="s in (['bulanan', 'tahunan'] as const)" :key="s"
                   class="cursor-pointer rounded-xl border px-4 py-3 transition"
                   :class="siklus === s ? 'border-cam-lime ring-2 ring-cam-lime/25 bg-cam-lime-soft/40' : 'border-stone-200 hover:bg-stone-50'">
              <input v-model="siklus" type="radio" class="sr-only" :value="s">
              <span class="block text-[13px] font-bold text-cam-ink capitalize">{{ s }}</span>
              <span class="block num text-[12px] text-stone-600 mt-0.5">
                {{ rupiah(s === 'tahunan' ? paket.tahunan : paket.bulanan) }} / {{ s === 'tahunan' ? 'tahun' : 'bulan' }}
              </span>
              <span v-if="s === 'tahunan' && paket.hemat" class="block text-[11px] text-emerald-700 mt-0.5">Hemat {{ rupiah(paket.hemat) }} — 2 bulan gratis</span>
            </label>
          </div>
        </fieldset>
      </section>

      <section v-if="kuotaModul > 0 && baru" class="rounded-2xl bg-white border border-stone-100 shadow-card p-5">
        <h3 class="text-[13.5px] font-bold text-cam-ink">Modul audit pilihan</h3>
        <p class="text-[12px] text-stone-500 mt-0.5">
          Pilih {{ kuotaModul }} modul. Dapat diganti dari halaman Langganan setelah 30 hari.
        </p>
        <div class="grid gap-2 sm:grid-cols-2 mt-3">
          <button v-for="m in modulAudit" :key="m.kunci" type="button"
                  class="text-left rounded-xl border px-4 py-3 text-[12.5px] font-semibold transition"
                  :class="form.modul.includes(m.kunci) ? 'border-cam-lime bg-cam-lime-soft/50 text-cam-lime-deep' : 'border-stone-200 text-stone-700 hover:bg-stone-50'"
                  :aria-pressed="form.modul.includes(m.kunci)" @click="pilihModul(m.kunci)">
            {{ m.nama }}
          </button>
        </div>
        <p v-if="form.errors.modul" class="text-[11.5px] text-red-600 mt-2">{{ form.errors.modul }}</p>
      </section>

      <section v-if="bolehTambahan && baru" class="rounded-2xl bg-white border border-stone-100 shadow-card p-5">
        <h3 class="text-[13.5px] font-bold text-cam-ink">Add-on (opsional)</h3>
        <div class="grid gap-3 mt-3">
          <label v-for="t in tambahan" :key="t.kode"
                 class="flex items-start gap-3 rounded-xl border px-4 py-3 cursor-pointer"
                 :class="[form.tambahan.includes(t.kode) ? 'border-cam-lime bg-cam-lime-soft/40' : 'border-stone-200', !t.tersedia ? 'opacity-50 pointer-events-none' : '']">
            <input v-model="form.tambahan" type="checkbox" class="mt-1 accent-[#13806B]" :value="t.kode" :disabled="!t.tersedia">
            <span class="min-w-0 flex-1">
              <span class="flex items-baseline justify-between gap-3">
                <span class="text-[13px] font-bold text-cam-ink">{{ t.nama }}</span>
                <span class="num text-[12.5px] font-semibold text-cam-ink whitespace-nowrap">{{ rupiah(t.harga * kaliTambahan) }}</span>
              </span>
              <span class="block text-[11.5px] text-stone-500 mt-1">{{ t.modul.join(' · ') }}</span>
            </span>
          </label>
        </div>
      </section>

      <p v-if="!baru && bolehTambahan" class="text-[12px] text-stone-500 px-1">
        Add-on Paket Safety & ESG dapat ditambahkan dari halaman Langganan setelah upgrade aktif.
      </p>
    </div>

    <aside class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden lg:sticky lg:top-24">
      <div class="px-5 py-4 border-b border-stone-100">
        <h3 class="text-[13.5px] font-bold text-cam-ink">Ringkasan</h3>
      </div>
      <dl class="px-5 py-4 space-y-2 text-[12.5px]">
        <div class="flex justify-between gap-3">
          <dt class="text-stone-600">{{ paket.nama.split(' — ')[0] }} · {{ siklus }}</dt>
          <dd class="num font-semibold text-cam-ink">{{ rencana.jumlah === null ? '—' : rupiah(rencana.jumlah) }}</dd>
        </div>
        <div v-for="t in (baru ? tambahanDipilih : [])" :key="t.kode" class="flex justify-between gap-3">
          <dt class="text-stone-600">{{ t.nama }}</dt>
          <dd class="num font-semibold text-cam-ink">{{ rupiah(t.harga * kaliTambahan) }}</dd>
        </div>
        <div v-if="potongan" class="flex justify-between gap-3">
          <dt class="text-emerald-700">Kupon {{ kupon?.kode }}</dt>
          <dd class="num font-semibold text-emerald-700">− {{ rupiah(potongan) }}</dd>
        </div>
        <div v-if="ppn" class="flex justify-between gap-3">
          <dt class="text-stone-600">PPN {{ props.ppn.persen }}%</dt>
          <dd class="num font-semibold text-cam-ink">{{ rupiah(ppn) }}</dd>
        </div>
      </dl>
      <div class="px-5 py-3.5 flex items-baseline justify-between border-t border-stone-100 bg-[#FBF5EA]">
        <span class="text-[12.5px] font-semibold text-stone-600">Total</span>
        <span class="num text-[19px] font-bold text-cam-ink">{{ subtotal === null ? '—' : rupiah(total) }}</span>
      </div>
      <p v-if="rencana.catatan" class="px-5 pt-3 text-[11.5px] text-stone-500 leading-relaxed">{{ rencana.catatan }}</p>
      <div v-if="rencana.jenis === 'baru' || rencana.jenis === 'upgrade'" class="px-5 pt-4">
        <label for="kupon" class="block text-[11.5px] font-semibold text-stone-600">Kode kupon</label>
        <div v-if="!kupon" class="mt-1 flex gap-2">
          <input id="kupon" v-model="kodeKupon" type="text" maxlength="30" autocomplete="off" placeholder="mis. HSE2026"
                 class="min-w-0 flex-1 rounded-xl border-stone-200 text-[12.5px] uppercase" @keydown.enter.prevent="pakaiKupon">
          <button type="button" class="rounded-xl border border-stone-200 px-3 text-[12px] font-bold text-stone-600 hover:border-cam-lime disabled:opacity-50"
                  :disabled="memeriksaKupon || !kodeKupon.trim()" @click="pakaiKupon">{{ memeriksaKupon ? '…' : 'Pakai' }}</button>
        </div>
        <p v-else class="mt-1 flex items-center justify-between gap-2 rounded-xl bg-emerald-50 border border-emerald-200 px-3 py-2 text-[12px] text-emerald-800">
          <span><strong>{{ kupon.kode }}</strong> · {{ kupon.label }}</span>
          <button type="button" class="text-[11.5px] font-semibold underline" @click="lepasKupon">Lepas</button>
        </p>
        <p v-if="pesanKupon" class="mt-1.5 text-[11.5px] text-red-600" role="status">{{ pesanKupon }}</p>
        <p v-if="form.errors.kupon" class="mt-1.5 text-[11.5px] text-red-600">{{ form.errors.kupon }}</p>
      </div>
      <div class="p-5">
        <button type="button" class="w-full rounded-xl bg-cam-lime px-4 py-3 text-[13px] font-bold text-white hover:bg-cam-lime-dark disabled:opacity-50"
                :disabled="form.processing || rencana.jenis === 'sama' || (baru && kuotaModul > 0 && form.modul.length !== kuotaModul)"
                @click="kirim">
          {{ form.processing ? 'Memproses…' : TOMBOL[rencana.jenis] }}
        </button>
        <p class="text-[11px] text-stone-400 mt-3 leading-relaxed">
          Langganan aktif saat pembayaran terkonfirmasi. Harga diambil dari daftar harga resmi saat tagihan terbit.
        </p>
      </div>
    </aside>
  </div>
</template>
