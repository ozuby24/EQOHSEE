<script setup lang="ts">
/**
 * TARP lereng (Update 72). Tingkat waspada, siaga, dan awas menjadi
 * kejadian yang harus diakui dalam batas waktu, tindakan yang dicentang
 * satu per satu, dan penutupan oleh KTT atau admin dengan alasan.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { reactive } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Rencana { tindakan: string[]; respons: number; penanggungJawab: string | null; khusus: boolean }
const props = defineProps<{
  kejadian: Array<Record<string, any>>;
  rencana: Record<string, Rencana>;
  lereng: Array<{ id: number; kode: string; nama: string }>;
  ringkas: { terbuka: number; terlambat: number; selesai90: number; responsRata: number | null; tepatWaktu: number | null };
  bolehKelola: boolean;
  opsi: { label: Record<string, string>; pemicu: Record<string, string>; hujan: number };
  tautan: Record<string, string>;
}>();

const { dialog, minta, batal, lanjut } = useDialog();
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));
const opsiKirim = { preserveScroll: true };

const warna: Record<string, string> = {
  waspada: 'bg-amber-100 text-amber-800 border-amber-200',
  siaga: 'bg-orange-100 text-orange-800 border-orange-200',
  awas: 'bg-red-600 text-white border-red-700',
};

const manual = useForm({ geo_lereng_id: '', tingkat: 'waspada', nilai: '' });
function simpanManual() { manual.post(props.tautan.manual, { preserveScroll: true, onSuccess: () => manual.reset('nilai') }); }

function akui(k: any) { router.post(untuk(props.tautan.akui, k.id), {}, opsiKirim); }
function centang(k: any, i: number) { router.post(untuk(props.tautan.tindakan, k.id), { urutan: i }, opsiKirim); }
async function zona(k: any) {
  const u = await minta({ judul: 'Tutup zona', label: 'Batas zona yang ditutup', pesan: 'mis. Jenjang 3 sampai 5 sisi timur, radius 100 m dari kaki lereng', labelAksi: 'Catat' });
  if (!u) return;
  const o = await minta({ judul: 'Orang dievakuasi', label: 'Jumlah orang (boleh kosong)', labelAksi: 'Simpan' });
  router.post(untuk(props.tautan.zona, k.id), { zona_uraian: u, orang_dievakuasi: o && /^\d+$/.test(o) ? Number(o) : null }, opsiKirim);
}
async function selesai(k: any) {
  const a = await minta({ judul: `Tutup kejadian TARP ${k.lereng}?`, label: 'Dasar penutupan (penilaian geoteknik)', jenis: 'panjang', min: 10, labelAksi: 'Tutup kejadian' });
  if (a) router.post(untuk(props.tautan.selesai, k.id), { alasan_selesai: a }, opsiKirim);
}

const ubah = reactive<Record<string, any>>({});
function formRencana(t: string) {
  return ubah[t] ??= useForm({ tingkat: t, tindakan: [...props.rencana[t].tindakan], respons_menit: props.rencana[t].respons, penanggung_jawab: props.rencana[t].penanggungJawab ?? '' });
}
function simpanRencana(t: string) { formRencana(t).post(props.tautan.rencanaSimpan, opsiKirim); }
</script>

<template>
  <Head title="TARP Lereng" />

  <div class="space-y-5">
    <section>
      <p class="text-[10px] font-bold uppercase tracking-[.16em] text-cam-orange">Geoteknik · TARP</p>
      <h1 class="text-[20px] font-extrabold text-cam-ink">TARP lereng</h1>
      <p class="text-[12px] text-stone-500">Trigger Action Response Plan. Kejadian dibuka otomatis dari laju perpindahan yang disetujui, gejala lapangan, atau hujan ≥ {{ opsi.hujan }} mm/hari, dan dapat dinaikkan manual.</p>
      <nav class="mt-2 flex flex-wrap gap-4 text-[12px] font-bold">
        <Link :href="tautan.dashboard" class="text-cam-orange-dark hover:underline">← Dasbor lereng</Link>
        <Link :href="tautan.bacaan" class="text-cam-orange-dark hover:underline">Pembacaan</Link>
        <Link :href="tautan.lereng" class="text-cam-orange-dark hover:underline">Lereng & instrumen</Link>
      </nav>
    </section>

    <section class="grid gap-3 grid-cols-2 lg:grid-cols-5">
      <div v-for="c in [
        { l: 'Kejadian terbuka', v: ringkas.terbuka, w: ringkas.terbuka ? 'text-red-600' : 'text-cam-ink' },
        { l: 'Belum diakui lewat batas', v: ringkas.terlambat, w: ringkas.terlambat ? 'text-red-600' : 'text-cam-ink' },
        { l: 'Ditutup 90 hari', v: ringkas.selesai90, w: 'text-cam-ink' },
        { l: 'Respons rata-rata', v: ringkas.responsRata === null ? '—' : `${ringkas.responsRata} mnt`, w: 'text-cam-ink' },
        { l: 'Diakui tepat waktu', v: ringkas.tepatWaktu === null ? '—' : `${ringkas.tepatWaktu}%`, w: 'text-cam-ink' },
      ]" :key="c.l" :class="kartu" class="!p-4">
        <p class="text-[22px] font-extrabold" :class="c.w">{{ c.v }}</p>
        <p class="text-[11px] text-stone-500">{{ c.l }}</p>
      </div>
    </section>

    <section class="space-y-4">
      <article v-for="k in kejadian.filter((x) => x.status === 'terbuka')" :key="k.id" class="rounded-2xl border overflow-hidden shadow-card">
        <header class="px-5 py-3 flex flex-wrap items-center justify-between gap-2 border-b" :class="warna[k.tingkat]">
          <div>
            <p class="text-[16px] font-extrabold">{{ k.labelTingkat.toUpperCase() }} · {{ k.lereng }} {{ k.lerengNama }}</p>
            <p class="text-[12px] opacity-90">{{ k.labelPemicu }}<template v-if="k.nilai">: {{ k.nilai }}</template> · sejak {{ k.mulai }}</p>
          </div>
          <div class="text-right text-[12px]">
            <p v-if="k.diakuiPada">Diakui {{ k.diakuiOleh }} {{ k.diakuiPada }} ({{ k.menitRespons }} mnt)</p>
            <p v-else :class="k.terlambat ? 'font-extrabold' : ''">{{ k.terlambat ? 'TERLAMBAT: ' : '' }}Akui sebelum {{ k.batasRespons }}</p>
          </div>
        </header>
        <div class="bg-white p-5 grid gap-4 lg:grid-cols-[2fr_1fr]">
          <div>
            <button v-if="!k.diakuiPada" type="button" class="eq-btn-utama mb-3" @click="akui(k)">Akui kejadian</button>
            <ul class="space-y-1.5">
              <li v-for="(t, i) in k.tindakan" :key="i" class="flex items-start gap-2 text-[12.5px]">
                <button type="button" :disabled="!!t.selesai || !k.diakuiPada" class="mt-0.5 h-5 w-5 shrink-0 rounded border flex items-center justify-center text-[11px] font-bold"
                        :class="t.selesai ? 'bg-emerald-600 border-emerald-600 text-white' : 'border-stone-300 text-transparent hover:border-cam-orange'"
                        :aria-label="`Centang: ${t.teks}`" @click="centang(k, Number(i))">✓</button>
                <span :class="t.selesai ? 'text-stone-500' : 'text-stone-800'">
                  <span class="text-[10px] uppercase font-bold text-stone-400 mr-1">{{ opsi.label[t.tingkat] }}</span>{{ t.teks }}
                  <span v-if="t.selesai" class="block text-[11px] text-stone-400">{{ t.oleh }} · {{ t.selesai }}</span>
                </span>
              </li>
            </ul>
          </div>
          <div class="space-y-2 text-[12px]">
            <p v-if="k.zonaDitutup" class="rounded-lg bg-red-50 border border-red-100 px-3 py-2"><b>Zona ditutup:</b> {{ k.zonaUraian }}<template v-if="k.orangDievakuasi !== null"> · {{ k.orangDievakuasi }} orang dievakuasi</template></p>
            <button type="button" class="w-full rounded-lg border border-red-200 text-red-700 font-bold py-2" @click="zona(k)">{{ k.zonaDitutup ? 'Perbarui penutupan zona' : 'Catat penutupan zona' }}</button>
            <button v-if="bolehKelola" type="button" class="w-full rounded-lg bg-cam-ink text-white font-bold py-2 disabled:opacity-40" :disabled="!k.tindakanLengkap || !k.diakuiPada" @click="selesai(k)">Tutup kejadian</button>
            <p v-if="bolehKelola && (!k.tindakanLengkap || !k.diakuiPada)" class="text-[11px] text-stone-400">Dapat ditutup setelah diakui dan semua tindakan dicentang.</p>
            <ul class="mt-2 border-t border-stone-100 pt-2 space-y-0.5 text-[11px] text-stone-500">
              <li v-for="(r, i) in k.riwayat" :key="i">{{ r.waktu }} · {{ r.teks }}</li>
            </ul>
          </div>
        </div>
      </article>
      <p v-if="!kejadian.some((x) => x.status === 'terbuka')" :class="kartu" class="text-[12.5px] text-emerald-700 font-bold">Tidak ada kejadian TARP terbuka.</p>
    </section>

    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Naikkan tingkat secara manual</h2>
      <p class="text-[11px] text-stone-400">Untuk penilaian geoteknik di lapangan yang belum terbaca alat. Tingkat tidak pernah turun dengan cara ini.</p>
      <form class="mt-3 grid gap-3 sm:grid-cols-4" @submit.prevent="simpanManual">
        <label class="text-[11px] font-bold text-stone-500">Lereng
          <select v-model="manual.geo_lereng_id" required :class="masukan"><option value="">—</option><option v-for="l in lereng" :key="l.id" :value="l.id">{{ l.kode }} · {{ l.nama }}</option></select></label>
        <label class="text-[11px] font-bold text-stone-500">Tingkat
          <select v-model="manual.tingkat" :class="masukan"><option v-for="(l, k) in opsi.label" :key="k" :value="k">{{ l }}</option></select></label>
        <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Alasan
          <input v-model="manual.nilai" type="text" required placeholder="mis. retakan baru 15 cm di crest jenjang 4" :class="masukan"></label>
        <div class="sm:col-span-4"><button class="eq-btn-utama" :disabled="manual.processing">Naikkan</button></div>
      </form>
      <p v-for="(e, k) in manual.errors" :key="k" class="mt-1 text-[11px] text-red-600">{{ e }}</p>
    </section>

    <section :class="kartu" class="overflow-x-auto">
      <h2 class="text-[14px] font-bold text-cam-ink">Riwayat kejadian</h2>
      <table class="mt-3 w-full text-[12px]">
        <thead class="text-left text-[10.5px] uppercase tracking-wide text-stone-400"><tr><th class="py-2 pr-3">Lereng</th><th class="pr-3">Tingkat</th><th class="pr-3">Pemicu</th><th class="pr-3">Mulai</th><th class="pr-3">Respons</th><th class="pr-3">Ditutup</th></tr></thead>
        <tbody>
          <tr v-for="k in kejadian.filter((x) => x.status === 'selesai')" :key="k.id" class="border-t border-stone-100 align-top">
            <td class="py-2 pr-3 font-bold">{{ k.lereng }}</td>
            <td class="pr-3"><span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold border" :class="warna[k.tingkat]">{{ k.labelTingkat }}</span></td>
            <td class="pr-3">{{ k.labelPemicu }}<template v-if="k.nilai"> · {{ k.nilai }}</template></td>
            <td class="pr-3">{{ k.mulai }}</td>
            <td class="pr-3" :class="k.menitRespons !== null && k.menitRespons > k.responsMenit ? 'text-red-600 font-bold' : ''">{{ k.menitRespons === null ? '—' : `${k.menitRespons} / ${k.responsMenit} mnt` }}</td>
            <td class="pr-3">{{ k.selesaiPada }} · {{ k.selesaiOleh }}<p class="text-[11px] text-stone-500">{{ k.alasanSelesai }}</p></td>
          </tr>
          <tr v-if="!kejadian.some((x) => x.status === 'selesai')"><td colspan="6" class="py-4 text-stone-400">Belum ada kejadian yang ditutup.</td></tr>
        </tbody>
      </table>
    </section>

    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Rencana TARP</h2>
      <p class="text-[11px] text-stone-400">Bawaan disusun dari praktik umum pemantauan lereng. Ganti dengan TARP yang disahkan kajian geoteknik perusahaan.</p>
      <div class="mt-3 grid gap-4 lg:grid-cols-3">
        <div v-for="(r, t) in rencana" :key="t" class="rounded-xl border p-4" :class="warna[t as string]">
          <p class="text-[13px] font-extrabold">{{ opsi.label[t as string] }} <span class="text-[10.5px] font-bold opacity-80">{{ r.khusus ? '· milik perusahaan' : '· bawaan' }}</span></p>
          <template v-if="!bolehKelola">
            <p class="text-[11.5px] mt-1">Akui dalam {{ r.respons }} menit<template v-if="r.penanggungJawab"> · {{ r.penanggungJawab }}</template></p>
            <ul class="mt-2 list-disc pl-4 text-[11.5px] space-y-0.5"><li v-for="x in r.tindakan" :key="x">{{ x }}</li></ul>
          </template>
          <form v-else class="mt-2 space-y-2 text-stone-800" @submit.prevent="simpanRencana(t as string)">
            <label class="block text-[11px] font-bold">Batas respons (menit)<input v-model="formRencana(t as string).respons_menit" type="number" min="1" :class="masukan"></label>
            <label class="block text-[11px] font-bold">Penanggung jawab<input v-model="formRencana(t as string).penanggung_jawab" type="text" :class="masukan"></label>
            <div v-for="(_, i) in formRencana(t as string).tindakan" :key="i" class="flex gap-1">
              <input v-model="formRencana(t as string).tindakan[i]" type="text" :aria-label="`Tindakan ${Number(i) + 1}`" class="w-full rounded-lg border-stone-200 text-[11.5px]">
              <button type="button" class="px-2 text-stone-500" aria-label="Hapus tindakan" @click="formRencana(t as string).tindakan.splice(Number(i), 1)">×</button>
            </div>
            <button type="button" class="text-[11.5px] font-bold" @click="formRencana(t as string).tindakan.push('')">+ Tindakan</button>
            <div><button class="eq-btn-utama" :disabled="formRencana(t as string).processing">Simpan</button></div>
            <p v-for="(e, k) in formRencana(t as string).errors" :key="k" class="text-[11px] text-red-700">{{ e }}</p>
          </form>
        </div>
      </div>
    </section>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
