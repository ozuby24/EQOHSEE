<script setup lang="ts">
/**
 * Register kontrak kerja PJP (CSMS, Update 79).
 *
 * Tingkat risiko di formulir adalah pratinjau dari faktor bahaya yang
 * dipilih, memakai bobot yang dikirim server; yang disimpan tetap hitungan
 * server. Pratinjau kelayakan PJP memakai tingkat tertinggi yang layak
 * untuk skor prakualifikasinya, juga dari server.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PjpNav from '../../Components/PjpNav.vue';

type Baris = {
  id: number; nomor: string; judul: string; pjp: string | null; pjpId: number; subkontraktor: string | null;
  lokasi: string | null; mulai: string | null; selesai: string | null; sisaMulai: number | null; sisaSelesai: number | null;
  status: string; statusLabel: string; tingkat: string; tingkatLabel: string;
  skorPjp: number; kategoriPjp: string; layak: boolean; wajib: number; terpenuhi: number; bolehMulai: boolean;
  pekerja: { jumlah: number; siap: number } | null;
};
type OpsiPjp = { id: number; nama: string; status: string; skor: number; kategori: string; maks: string | null };

const props = defineProps<{
  kontrak: Baris[];
  ringkas: {
    jumlah: number; aktif: number; perStatus: Record<string, number>; perTingkat: Record<string, number>;
    siapMulai: number; tertahan: number; belumLayak: number;
  };
  alerts: Array<{ kode: string; level: string; judul: string; ket: string; saran: string }>;
  saring: { status: string };
  opsi: {
    status: Record<string, string>; tingkat: Record<string, string>; statusSyarat: Record<string, string>;
    faktor: Array<{ kunci: string; label: string; bobot: number }>;
    pjp: OpsiPjp[];
    subkontraktor: Array<{ id: number; nama: string }>;
  };
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));
const persen = (v: number) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 }).format(v) + '%';

const warnaTingkat: Record<string, string> = {
  rendah: 'bg-emerald-100 text-emerald-700', sedang: 'bg-amber-100 text-amber-800',
  tinggi: 'bg-orange-100 text-orange-700', kritis: 'bg-red-600 text-white',
};
const warnaStatus: Record<string, string> = {
  rencana: 'bg-stone-100 text-stone-600', mobilisasi: 'bg-sky-100 text-sky-700', berjalan: 'bg-emerald-100 text-emerald-700',
  dihentikan: 'bg-red-100 text-red-700', selesai: 'bg-violet-100 text-violet-700',
};
const warnaBatang: Record<string, string> = { rendah: 'bg-emerald-400', sedang: 'bg-amber-400', tinggi: 'bg-orange-500', kritis: 'bg-red-600' };

const PERINGKAT: Record<string, number> = { rendah: 1, sedang: 2, tinggi: 3, kritis: 4 };

/* ═══════════ penilaian risiko (pratinjau) ═══════════ */

function tingkatDari(faktor: string[]): string {
  const bobot = faktor.map((k) => props.opsi.faktor.find((f) => f.kunci === k)?.bobot ?? 0);
  const maks = bobot.length ? Math.max(...bobot) : 0;
  const tiga = bobot.filter((b) => b >= 3).length;
  const dua = bobot.filter((b) => b >= 2).length;
  if (maks >= 4 || tiga >= 3) return 'kritis';
  if (maks === 3 || dua >= 3) return 'tinggi';
  if (maks === 2) return 'sedang';
  return 'rendah';
}

const form = useForm<any>({
  pjp_id: '', nomor: '', judul: '', lokasi: '', mulai: '', selesai: '', jumlah_pekerja: '',
  pengawas: '', pj_kontraktor: '', mnr_subkontraktor_id: '', lingkup: '', faktor: [] as string[],
  tingkat_pilihan: '', catatan: '',
});
const buka = ref(props.kontrak.length === 0);

const tingkatHitung = computed(() => tingkatDari(form.faktor));
const tingkatAkhir = computed(() => {
  const p = form.tingkat_pilihan;
  return p && PERINGKAT[p] > PERINGKAT[tingkatHitung.value] ? p : tingkatHitung.value;
});
const pjpPilih = computed(() => props.opsi.pjp.find((p) => p.id === Number(form.pjp_id)) ?? null);
const pjpLayak = computed(() => {
  const p = pjpPilih.value;
  if (!p) return null;
  return p.maks !== null && PERINGKAT[p.maks] >= PERINGKAT[tingkatAkhir.value];
});

function simpan() {
  form.post(props.tautan.simpan, { preserveScroll: true });
}

function saringStatus(status: string) {
  router.get(props.tautan.kontrak, status ? { status } : {}, { preserveScroll: true, preserveState: true });
}

const jadwal = (b: Baris) => {
  if (b.status === 'selesai') return 'Selesai';
  if (['rencana', 'mobilisasi'].includes(b.status) && b.sisaMulai !== null) {
    if (b.sisaMulai < 0) return `Jadwal mulai lewat ${Math.abs(b.sisaMulai)} hari`;
    return b.sisaMulai === 0 ? 'Mulai hari ini' : `Mulai ${b.sisaMulai} hari lagi`;
  }
  if (b.sisaSelesai !== null) return b.sisaSelesai < 0 ? `Lewat ${Math.abs(b.sisaSelesai)} hari dari tanggal selesai` : `${b.sisaSelesai} hari lagi selesai`;
  return 'Tanpa tanggal selesai';
};

const totalAktif = computed(() => Object.values(props.ringkas.perTingkat).reduce((a, b) => a + b, 0));
</script>

<template>
  <Head title="Kontrak & Mobilisasi Kontraktor" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <PjpNav :tautan="tautan" aktif="kontrak" />

    <section v-if="alerts.length" class="grid gap-3 md:grid-cols-2">
      <div v-for="p in alerts" :key="p.kode" class="rounded-2xl border p-4" :class="p.level === 'tinggi' ? 'border-red-100 bg-red-50' : 'border-amber-100 bg-amber-50'">
        <p class="text-[12.5px] font-bold" :class="p.level === 'tinggi' ? 'text-red-700' : 'text-amber-800'">{{ p.judul }}</p>
        <p class="mt-1 text-[11.5px] text-stone-600">{{ p.ket }}</p>
        <p class="mt-1 text-[11.5px] text-stone-500"><span class="font-bold">Saran:</span> {{ p.saran }}</p>
      </div>
    </section>

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Kontrak aktif</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ ringkas.aktif }}</p>
        <p class="text-[11px] text-stone-500">dari {{ ringkas.jumlah }} kontrak terdaftar</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Siap izin mulai</p>
        <p class="mt-1 text-[26px] font-extrabold text-emerald-600">{{ ringkas.siapMulai }}</p>
        <p class="text-[11px] text-stone-500">PJP layak dan syarat wajib lengkap</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Tertahan syarat</p>
        <p class="mt-1 text-[26px] font-extrabold text-amber-600">{{ ringkas.tertahan }}</p>
        <p class="text-[11px] text-stone-500">belum dapat diberi izin mulai kerja</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">PJP belum layak</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.belumLayak ? 'text-red-600' : 'text-stone-400'">{{ ringkas.belumLayak }}</p>
        <p class="text-[11px] text-stone-500">skor prakualifikasi di bawah tingkat risiko pekerjaan</p>
      </div>
    </section>

    <section v-if="totalAktif" :class="kartu">
      <h2 class="text-[13px] font-bold text-cam-ink">Sebaran risiko kontrak aktif</h2>
      <div class="mt-3 flex h-4 w-full overflow-hidden rounded-full bg-stone-100">
        <div v-for="(n, t) in ringkas.perTingkat" :key="t" :class="warnaBatang[t]" :style="{ width: (n / totalAktif * 100) + '%' }" :title="`${opsi.tingkat[t]}: ${n}`" />
      </div>
      <div class="mt-2 flex flex-wrap gap-4 text-[11.5px] text-stone-600">
        <span v-for="(n, t) in ringkas.perTingkat" :key="t" class="flex items-center gap-1.5">
          <i class="inline-block h-2.5 w-2.5 rounded-full" :class="warnaBatang[t]" />{{ opsi.tingkat[t] }} {{ n }}
        </span>
      </div>
    </section>

    <section :class="kartu">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2">
          <button type="button" class="rounded-full px-3 py-1.5 text-[11px] font-bold" :class="!saring.status ? 'bg-cam-ink text-white' : 'border border-stone-200 bg-white text-stone-500'" @click="saringStatus('')">Semua {{ ringkas.jumlah }}</button>
          <button v-for="(label, s) in opsi.status" :key="s" type="button" class="rounded-full px-3 py-1.5 text-[11px] font-bold"
            :class="saring.status === s ? 'bg-cam-ink text-white' : 'border border-stone-200 bg-white text-stone-500'" @click="saringStatus(String(s))">{{ label }} {{ ringkas.perStatus[s] ?? 0 }}</button>
        </div>
        <button type="button" class="eq-btn-utama px-5 !flex-none" @click="buka = !buka">{{ buka ? 'Tutup formulir' : '+ Daftarkan kontrak' }}</button>
      </div>

      <div class="mt-4 overflow-x-auto">
        <table class="w-full min-w-[860px] text-left text-[12px]">
          <thead class="text-[10.5px] uppercase tracking-wide text-stone-400">
            <tr class="border-b border-stone-100">
              <th class="py-2 pr-3">Kontrak</th>
              <th class="py-2 pr-3">PJP</th>
              <th class="py-2 pr-3">Jadwal</th>
              <th class="py-2 pr-3">Risiko</th>
              <th class="py-2 pr-3">Syarat wajib</th>
              <th class="py-2 pr-3">Pekerja</th>
              <th class="py-2">Status</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="b in kontrak" :key="b.id" class="border-b border-stone-50 align-top">
              <td class="py-2.5 pr-3">
                <Link :href="untuk(tautan.detail, b.id)" class="font-bold text-cam-ink hover:underline">{{ b.nomor }}</Link>
                <p class="text-stone-600">{{ b.judul }}</p>
                <p v-if="b.lokasi" class="text-[11px] text-stone-400">{{ b.lokasi }}</p>
              </td>
              <td class="py-2.5 pr-3">
                <p class="font-semibold text-stone-700">{{ b.pjp ?? '—' }}</p>
                <p class="text-[11px]" :class="b.layak ? 'text-emerald-700' : 'text-red-700'">
                  {{ persen(b.skorPjp) }} · {{ b.kategoriPjp }}{{ b.layak ? '' : ' · belum layak' }}
                </p>
              </td>
              <td class="py-2.5 pr-3">
                <p class="text-stone-700">{{ b.mulai }}<span v-if="b.selesai"> s.d. {{ b.selesai }}</span></p>
                <p class="text-[11px] text-stone-400">{{ jadwal(b) }}</p>
              </td>
              <td class="py-2.5 pr-3"><span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaTingkat[b.tingkat]">{{ b.tingkatLabel }}</span></td>
              <td class="py-2.5 pr-3">
                <div class="flex items-center gap-2">
                  <div class="h-1.5 w-20 overflow-hidden rounded-full bg-stone-100">
                    <div class="h-full rounded-full" :class="b.terpenuhi === b.wajib ? 'bg-emerald-500' : 'bg-amber-400'" :style="{ width: (b.wajib ? b.terpenuhi / b.wajib * 100 : 0) + '%' }" />
                  </div>
                  <span class="text-[11px] text-stone-600">{{ b.terpenuhi }}/{{ b.wajib }}</span>
                </div>
                <p v-if="['rencana', 'mobilisasi'].includes(b.status)" class="mt-0.5 text-[11px]" :class="b.bolehMulai ? 'text-emerald-700' : 'text-stone-400'">{{ b.bolehMulai ? 'Siap izin mulai' : 'Belum siap' }}</p>
              </td>
              <td class="py-2.5 pr-3 text-[11.5px]">
                <template v-if="b.pekerja">
                  <span :class="b.pekerja.siap === b.pekerja.jumlah && b.pekerja.jumlah ? 'text-emerald-700' : 'text-amber-700'">{{ b.pekerja.siap }}/{{ b.pekerja.jumlah }} siap</span>
                  <p class="text-[11px] text-stone-400">{{ b.subkontraktor }}</p>
                </template>
                <span v-else class="text-stone-400">Tidak ditautkan</span>
              </td>
              <td class="py-2.5"><span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaStatus[b.status]">{{ b.statusLabel }}</span></td>
            </tr>
            <tr v-if="!kontrak.length">
              <td colspan="7" class="py-6 text-center text-stone-400">Belum ada kontrak{{ saring.status ? ' dengan status ini' : '' }}.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-if="buka" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Daftarkan kontrak kerja</h2>
      <p class="text-[11.5px] text-stone-500">Satu kontrak untuk satu paket pekerjaan. Faktor bahaya menentukan tingkat risiko, dan tingkat risiko menentukan syarat pra-kerja yang wajib dipenuhi sebelum izin mulai kerja.</p>

      <form class="mt-4 grid gap-4 lg:grid-cols-2" @submit.prevent="simpan">
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="text-[11.5px] font-semibold text-stone-600 sm:col-span-2">Perusahaan jasa (PJP)
            <select v-model="form.pjp_id" required :class="masukan">
              <option value="">Pilih PJP</option>
              <option v-for="p in opsi.pjp" :key="p.id" :value="p.id">{{ p.nama }} · {{ persen(p.skor) }} ({{ p.kategori }}){{ p.status === 'tidak_aktif' ? ' · tidak aktif' : '' }}</option>
            </select>
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Nomor kontrak / PO
            <input v-model="form.nomor" type="text" required maxlength="60" :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Nama pekerjaan
            <input v-model="form.judul" type="text" required maxlength="200" :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Mulai
            <input v-model="form.mulai" type="date" required :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Selesai
            <input v-model="form.selesai" type="date" :min="form.mulai || undefined" :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Lokasi
            <input v-model="form.lokasi" type="text" maxlength="150" :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Rencana jumlah pekerja
            <input v-model="form.jumlah_pekerja" type="number" min="1" max="5000" :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Pengawas pemberi kerja
            <input v-model="form.pengawas" type="text" maxlength="120" :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Pengawas K3 kontraktor
            <input v-model="form.pj_kontraktor" type="text" maxlength="120" :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600 sm:col-span-2">Pekerja dari Miners (subkontraktor)
            <select v-model="form.mnr_subkontraktor_id" :class="masukan">
              <option value="">Tidak ditautkan, syarat induksi dan MCU diisi tangan</option>
              <option v-for="s in opsi.subkontraktor" :key="s.id" :value="s.id">{{ s.nama }}</option>
            </select>
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600 sm:col-span-2">Lingkup pekerjaan
            <textarea v-model="form.lingkup" rows="3" maxlength="3000" :class="masukan" />
          </label>
        </div>

        <div class="space-y-3">
          <fieldset>
            <legend class="text-[11.5px] font-semibold text-stone-600">Faktor bahaya pekerjaan</legend>
            <div class="mt-1 grid gap-1.5 sm:grid-cols-2">
              <label v-for="f in opsi.faktor" :key="f.kunci" class="flex items-start gap-2 rounded-lg border border-stone-100 px-2.5 py-1.5 text-[11.5px] text-stone-700">
                <input v-model="form.faktor" type="checkbox" :value="f.kunci" class="mt-0.5 rounded border-stone-300">
                <span class="flex-1">{{ f.label }}</span>
                <span class="rounded bg-stone-100 px-1.5 text-[10px] font-bold text-stone-500" :title="`Bobot ${f.bobot}`">{{ f.bobot }}</span>
              </label>
            </div>
          </fieldset>

          <div class="rounded-xl border border-stone-100 bg-stone-50 p-3 text-[12px]">
            <p class="text-stone-600">Tingkat risiko hasil penilaian:
              <span class="ml-1 rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaTingkat[tingkatHitung]">{{ opsi.tingkat[tingkatHitung] }}</span>
            </p>
            <label class="mt-2 block text-[11.5px] font-semibold text-stone-600">Naikkan tingkat (opsional)
              <select v-model="form.tingkat_pilihan" :class="masukan">
                <option value="">Ikuti hasil penilaian</option>
                <option v-for="(label, t) in opsi.tingkat" :key="t" :value="t" :disabled="PERINGKAT[t] <= PERINGKAT[tingkatHitung]">{{ label }}</option>
              </select>
            </label>
            <p v-if="pjpPilih" class="mt-2" :class="pjpLayak ? 'text-emerald-700' : 'text-red-700'">
              {{ pjpPilih.nama }} {{ pjpLayak ? 'layak' : 'belum layak' }} untuk pekerjaan berisiko {{ opsi.tingkat[tingkatAkhir] }}
              (skor {{ persen(pjpPilih.skor) }}, kategori {{ pjpPilih.kategori }}).
            </p>
          </div>

          <label class="block text-[11.5px] font-semibold text-stone-600">Catatan
            <textarea v-model="form.catatan" rows="2" maxlength="3000" :class="masukan" />
          </label>

          <p v-for="(e, k) in form.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</p>
          <button class="eq-btn-utama w-full" :disabled="form.processing">Simpan kontrak</button>
        </div>
      </form>
    </section>
  </div>
</template>
