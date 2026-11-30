<script setup lang="ts">
/**
 * Anggota tim workspace EQOHSEE Cloud (PASANG Update 30, diperluas Update 31).
 *
 * Pemilik mengundang lewat surel; kursi dibatasi kuota pengguna paket
 * (anggota aktif di workspace dan IUJP terhubungnya + undangan yang belum
 * diterima). Tautan undangan juga ditampilkan sekali sesudah dibuat, untuk
 * dibagikan lewat WhatsApp — yang tersimpan di server hanya sidiknya.
 *
 * Update 31: pemilik menetapkan peran audit tiap anggota (auditor / auditi /
 * anggota) dan — bagi workspace IUP — menambah IUJP terhubung sesuai kuota
 * paket, lalu mengundang perwakilan kontraktornya langsung sebagai auditi.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { tanggal } from '../../anggota';
import { propHalaman } from '../../halaman';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

const { dialog, tanya, batal, lanjut } = useDialog();

type Pilihan = { nilai: string; label: string };

const props = propHalaman<{
  pemilik: boolean;
  kursi: { terpakai: number; batas: number };
  adaAudit: boolean;
  peran: Pilihan[];
  anggota: {
    id: number; nama: string; email: string; aktif: boolean; perusahaan: string | null; iujp: boolean;
    peran: string; pemilik: boolean; saya: boolean; keluarkan: string | null; ubahPeran: string | null;
  }[];
  undangan: { id: number; email: string; sampai: string; perusahaan: string; peran: string | null; batal: string }[];
  perusahaan: { id: number; nama: string; iujp: boolean }[];
  iujp: {
    tampil: boolean; batas: number; bolehTambah: boolean;
    daftar: { id: number; nama: string; lokasi: string | null; anggota: number; hapus: string | null }[];
  };
  tautanUndangan: string | null;
  tautan: { undang: string; iujp: string; harga: string; langganan: string };
}>();

const form = useForm({ email: '', perusahaan_id: props.perusahaan[0]?.id ?? null as number | null, peran: '' });
const formIujp = useForm({ nama: '', lokasi: '' });
const penuh = computed(() => props.kursi.batas !== -1 && props.kursi.terpakai >= props.kursi.batas);
const tersalin = ref(false);
const label = (nilai: string) => props.peran.find((p) => p.nilai === nilai)?.label.split(' — ')[0] ?? 'Anggota';

function undang() {
  form.transform((d) => ({ ...d, peran: d.peran || null }))
    .post(props.tautan.undang, { preserveScroll: true, onSuccess: () => form.reset('email') });
}

function tambahIujp() {
  formIujp.post(props.tautan.iujp, { preserveScroll: true, onSuccess: () => formIujp.reset() });
}

function ubahPeran(url: string, peran: string) {
  router.post(url, { peran }, { preserveScroll: true });
}

async function salin() {
  if (!props.tautanUndangan) return;
  try {
    await navigator.clipboard.writeText(props.tautanUndangan);
    tersalin.value = true;
    setTimeout(() => { tersalin.value = false; }, 2000);
  } catch { /* pengguna masih dapat menyalinnya manual */ }
}

async function kirim(url: string, judul: string) {
  if (!await tanya({ judul, nada: 'bahaya' })) return;
  router.post(url, {}, { preserveScroll: true });
}

const waUrl = computed(() => props.tautanUndangan
  ? `https://wa.me/?text=${encodeURIComponent(`Undangan bergabung ke workspace kami di EQOHSEE: ${props.tautanUndangan}`)}`
  : null);

const warnaPeran: Record<string, string> = {
  auditor: 'bg-sky-50 text-sky-800 border-sky-200',
  auditi: 'bg-amber-50 text-amber-900 border-amber-200',
  anggota: 'bg-stone-50 text-stone-600 border-stone-200',
};
</script>

<template>
  <Head title="Anggota tim" />

  <div class="space-y-5">
    <section class="rounded-2xl border px-5 py-3.5 text-[12.5px] flex flex-wrap items-center gap-x-6 gap-y-1.5 bg-cam-lime-soft/50 border-cam-lime/30 text-cam-lime-deep">
      <span><strong>Kursi:</strong> {{ props.kursi.terpakai }} dari {{ props.kursi.batas === -1 ? 'tak terbatas' : props.kursi.batas }} terpakai</span>
      <span class="text-[11.5px]">termasuk anggota IUJP terhubung dan undangan yang belum diterima</span>
      <a :href="props.tautan.langganan" class="ml-auto font-bold underline underline-offset-2">Langganan →</a>
    </section>

    <section v-if="props.pemilik" class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink">Undang anggota</h3>
      <p class="text-[11.5px] text-stone-500 mt-1 leading-relaxed">
        Undangan berlaku 7 hari dan hanya dapat diterima akun beralamat surel yang sama. Anggota baru melihat seluruh modul paket workspace ini.
        <template v-if="props.adaAudit"> Peran audit dapat ditetapkan sekarang atau diubah kapan saja di daftar anggota.</template>
      </p>

      <p v-if="penuh" class="mt-3 rounded-xl bg-amber-50 border border-amber-200 px-4 py-2.5 text-[12px] text-amber-900">
        Kuota pengguna paket ini sudah terpakai.
        <a :href="props.tautan.harga" class="font-bold underline">Upgrade paket</a> untuk menambah anggota, atau batalkan undangan yang belum diterima.
      </p>

      <form v-else class="mt-3 grid gap-2 sm:grid-cols-[minmax(0,1fr)_auto]" @submit.prevent="undang">
        <div class="flex flex-wrap gap-2">
          <label for="email-undangan" class="sr-only">Alamat surel</label>
          <input id="email-undangan" v-model="form.email" type="email" required maxlength="150" autocomplete="off"
                 placeholder="nama@perusahaan.co.id" class="min-w-[220px] flex-1 rounded-xl border-stone-200 text-[12.5px]">
          <template v-if="props.perusahaan.length > 1">
            <label for="tujuan-undangan" class="sr-only">Perusahaan tujuan</label>
            <select id="tujuan-undangan" v-model="form.perusahaan_id" class="rounded-xl border-stone-200 text-[12.5px] max-w-full">
              <option v-for="c in props.perusahaan" :key="c.id" :value="c.id">{{ c.nama }}{{ c.iujp ? ' (IUJP)' : '' }}</option>
            </select>
          </template>
          <template v-if="props.adaAudit">
            <label for="peran-undangan" class="sr-only">Peran audit</label>
            <select id="peran-undangan" v-model="form.peran" class="rounded-xl border-stone-200 text-[12.5px] max-w-full">
              <option value="">Peran: anggota</option>
              <option v-for="p in props.peran.filter((x) => x.nilai !== 'anggota')" :key="p.nilai" :value="p.nilai">Peran: {{ p.label }}</option>
            </select>
          </template>
        </div>
        <button type="submit" :disabled="form.processing"
                class="rounded-xl bg-cam-lime-deep px-4 py-2 text-[11.5px] font-bold text-white hover:brightness-95 transition disabled:opacity-40 self-start">
          Kirim undangan
        </button>
      </form>
      <p v-for="k in ['email', 'perusahaan_id', 'peran'] as const" v-show="form.errors[k]" :key="k" class="mt-1.5 text-[11.5px] text-red-600">{{ form.errors[k] }}</p>

      <div v-if="props.tautanUndangan" class="mt-4 rounded-xl bg-stone-50 border border-stone-200 px-4 py-3 text-[11.5px] text-stone-600">
        <p class="font-semibold text-cam-ink">Tautan undangan — ditampilkan sekali ini saja:</p>
        <code class="mt-1 block break-all rounded-lg bg-white border border-stone-200 px-3 py-2 font-mono text-[11.5px] text-cam-ink select-all">{{ props.tautanUndangan }}</code>
        <div class="mt-2 flex flex-wrap gap-3">
          <button type="button" class="font-semibold text-cam-lime-deep hover:underline" @click="salin">{{ tersalin ? 'Tersalin ✓' : 'Salin tautan' }}</button>
          <a v-if="waUrl" :href="waUrl" target="_blank" rel="noopener" class="font-semibold text-cam-lime-deep hover:underline">Bagikan lewat WhatsApp ↗</a>
        </div>
      </div>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 overflow-hidden">
      <header class="px-5 py-3.5 border-b border-stone-100 flex flex-wrap items-baseline justify-between gap-2">
        <h3 class="text-[13.5px] font-bold text-cam-ink">Anggota</h3>
        <p v-if="props.adaAudit" class="text-[11px] text-stone-500">
          Auditor mengisi audit; auditi mengunggah bukti dan tindak lanjut untuk perusahaannya.
        </p>
      </header>
      <ul class="divide-y divide-stone-100">
        <li v-for="a in props.anggota" :key="a.id" class="px-5 py-3 flex flex-wrap items-center justify-between gap-3 text-[12.5px]">
          <span class="min-w-0">
            <strong class="text-cam-ink">{{ a.nama }}</strong>
            <span v-if="a.pemilik" class="ml-2 rounded-full bg-cam-lime-soft px-2 py-0.5 text-[10.5px] font-bold text-cam-lime-deep">Pemilik</span>
            <span v-if="props.adaAudit" :class="['ml-2 rounded-full border px-2 py-0.5 text-[10.5px] font-semibold', warnaPeran[a.peran]]">{{ label(a.peran) }}</span>
            <span v-if="a.saya" class="ml-2 text-[11px] text-stone-400">(Anda)</span>
            <span v-if="!a.aktif" class="ml-2 text-[11px] text-red-600">nonaktif</span>
            <span class="block text-[11.5px] text-stone-500 break-all">
              {{ a.email }}<template v-if="a.iujp && a.perusahaan"> · <span class="font-semibold text-stone-600">{{ a.perusahaan }}</span> (IUJP)</template>
            </span>
          </span>
          <span class="flex flex-wrap items-center gap-3">
            <template v-if="a.ubahPeran">
              <label :for="`peran-${a.id}`" class="sr-only">Peran {{ a.nama }}</label>
              <select :id="`peran-${a.id}`" :value="a.peran" class="rounded-lg border-stone-200 py-1 text-[11.5px]"
                      @change="ubahPeran(a.ubahPeran!, ($event.target as HTMLSelectElement).value)">
                <option v-for="p in props.peran" :key="p.nilai" :value="p.nilai">{{ p.label.split(' — ')[0] }}</option>
              </select>
            </template>
            <button v-if="a.keluarkan" type="button" class="text-[11.5px] font-semibold text-red-700 hover:underline"
                    @click="kirim(a.keluarkan!, `Keluarkan ${a.nama} dari workspace ini?`)">Keluarkan</button>
          </span>
        </li>
      </ul>
    </section>

    <section v-if="props.iujp.tampil" class="bg-white rounded-2xl shadow-card border border-stone-100 overflow-hidden">
      <header class="px-5 py-3.5 border-b border-stone-100">
        <h3 class="text-[13.5px] font-bold text-cam-ink">IUJP terhubung</h3>
        <p class="text-[11.5px] text-stone-500 mt-0.5 leading-relaxed">
          Kontraktor (pemegang IUJP) yang bekerja di wilayah IUP Anda. Mereka masuk jangkauan audit workspace ini dan memakai paketnya —
          {{ props.iujp.batas === -1 ? 'tanpa batas jumlah' : props.iujp.batas === 0 ? 'paket ini belum memuatnya' : `hingga ${props.iujp.batas} perusahaan` }}.
        </p>
      </header>
      <ul v-if="props.iujp.daftar.length" class="divide-y divide-stone-100">
        <li v-for="c in props.iujp.daftar" :key="c.id" class="px-5 py-3 flex flex-wrap items-center justify-between gap-3 text-[12.5px]">
          <span>
            <strong class="text-cam-ink">{{ c.nama }}</strong>
            <span class="block text-[11.5px] text-stone-500">{{ c.lokasi || 'lokasi belum diisi' }} · {{ c.anggota }} anggota</span>
          </span>
          <button v-if="c.hapus" type="button" class="text-[11.5px] font-semibold text-red-700 hover:underline"
                  @click="kirim(c.hapus!, `Lepas ${c.nama} dari workspace ini?`)">Lepas</button>
        </li>
      </ul>
      <p v-else class="px-5 py-3 text-[12px] text-stone-500">Belum ada IUJP terhubung.</p>

      <div v-if="props.pemilik" class="px-5 py-4 border-t border-stone-100">
        <form v-if="props.iujp.bolehTambah" class="flex flex-wrap gap-2" @submit.prevent="tambahIujp">
          <label for="nama-iujp" class="sr-only">Nama perusahaan IUJP</label>
          <input id="nama-iujp" v-model="formIujp.nama" required minlength="3" maxlength="150" placeholder="PT Kontraktor Jaya"
                 class="min-w-[220px] flex-1 rounded-xl border-stone-200 text-[12.5px]">
          <label for="lokasi-iujp" class="sr-only">Lokasi</label>
          <input id="lokasi-iujp" v-model="formIujp.lokasi" maxlength="150" placeholder="Lokasi kerja (opsional)"
                 class="min-w-[180px] flex-1 rounded-xl border-stone-200 text-[12.5px]">
          <button type="submit" :disabled="formIujp.processing"
                  class="rounded-xl border border-cam-lime-deep px-4 py-2 text-[11.5px] font-bold text-cam-lime-deep hover:bg-cam-lime-soft/40 transition disabled:opacity-40">
            Tambah IUJP
          </button>
        </form>
        <p v-else class="text-[12px] text-stone-600">
          {{ props.iujp.batas === 0 ? 'Paket ini belum memuat IUJP terhubung.' : 'Kuota IUJP terhubung paket ini sudah terpakai.' }}
          <a :href="props.tautan.harga" class="font-bold text-cam-lime-deep underline">Lihat paket</a>
        </p>
        <p v-if="formIujp.errors.nama" class="mt-1.5 text-[11.5px] text-red-600">{{ formIujp.errors.nama }}</p>
      </div>
    </section>

    <section v-if="props.pemilik && props.undangan.length" class="bg-white rounded-2xl shadow-card border border-stone-100 overflow-hidden">
      <header class="px-5 py-3.5 border-b border-stone-100">
        <h3 class="text-[13.5px] font-bold text-cam-ink">Undangan belum diterima</h3>
      </header>
      <ul class="divide-y divide-stone-100">
        <li v-for="u in props.undangan" :key="u.id" class="px-5 py-3 flex flex-wrap items-center justify-between gap-3 text-[12.5px]">
          <span>
            <strong class="text-cam-ink break-all">{{ u.email }}</strong>
            <span class="block text-[11.5px] text-stone-500">
              {{ u.perusahaan }}<template v-if="u.peran"> · {{ u.peran.split(' — ')[0] }}</template> · berlaku sampai {{ tanggal(u.sampai) }}
            </span>
          </span>
          <button type="button" class="text-[11.5px] font-semibold text-stone-600 hover:underline"
                  @click="kirim(u.batal, `Batalkan undangan untuk ${u.email}?`)">Batalkan</button>
        </li>
      </ul>
    </section>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
