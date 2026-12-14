<script setup lang="ts">
/**
 * Pengamanan hari peledakan dan register misfire (Update 71).
 *
 * Urutannya dipaksakan oleh server: sirene awal, semua pos jaga siap,
 * area terkunci, tembak, tunggu, periksa, aman. Area tidak dapat
 * dinyatakan aman selama masih ada misfire yang belum ditangani.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { reactive } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

const props = defineProps<{
  rencana: Array<Record<string, any>>;
  misfire: Array<Record<string, any>>;
  grafik: Array<Record<string, any>>;
  peringatan: Array<{ kode: string; level: string; judul: string; ket: string; saran: string }>;
  juru: Array<{ id: number; nama: string; berlaku: boolean }>;
  opsi: { radiusAlatMin: number; tungguPasca: number; tungguMisfire: number; cara: Record<string, string> };
  tautan: Record<string, string>;
}>();

const { dialog, tanya, minta, batal, lanjut } = useDialog();
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));
const kini = () => { const d = new Date(); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 16); };
const opsiKirim = { preserveScroll: true };

const formAman = reactive<Record<number, any>>({});
const formPos = reactive<Record<number, any>>({});
const formMisfire = reactive<Record<number, any>>({});
const buka = reactive<Record<string, boolean>>({});

function aman(r: any) {
  return formAman[r.id] ??= useForm({
    radius_orang_m: r.pengamanan?.radiusOrang ?? r.radiusOrangMin,
    radius_alat_m: r.pengamanan?.radiusAlat ?? props.opsi.radiusAlatMin,
    rencana_tembak: '', pengawas: r.pengamanan?.pengawas ?? '', catatan: '',
  });
}
function pos(p: any) { return formPos[p.id] ??= useForm({ nama: '', lokasi: '', penjaga: '', radio: '' }); }
function mf(r: any) { return formMisfire[r.id] ??= useForm({ ditemukan_pada: kini(), jumlah_lubang: 1, lokasi_lubang: '', dugaan_penyebab: '', ditemukan_oleh: '', catatan: '' }); }

function simpanAman(r: any) { aman(r).post(untuk(props.tautan.pengamananSimpan, r.id), opsiKirim); }
function simpanPos(p: any) { pos(p).post(untuk(props.tautan.posSimpan, p.id), { preserveScroll: true, onSuccess: () => pos(p).reset() }); }
function siap(x: any) { router.post(untuk(props.tautan.posSiap, x.id), {}, opsiKirim); }
async function hapusPos(x: any) { if (await tanya({ judul: `Hapus pos ${x.nama}?`, labelAksi: 'Hapus', nada: 'bahaya' })) router.delete(untuk(props.tautan.posHapus, x.id), opsiKirim); }
function simpanMf(r: any) { mf(r).post(untuk(props.tautan.misfireSimpan, r.id), { preserveScroll: true, onSuccess: () => { mf(r).reset(); buka['m' + r.id] = false; } }); }

async function langkah(p: any, l: string) {
  const isi: Record<string, string> = { langkah: l };
  if (l === 'aman') {
    const t = await minta({ judul: 'Hasil pemeriksaan pasca-peledakan', label: 'Hasil pemeriksaan', jenis: 'panjang', pesan: 'Lubang, tumpukan material, dinding, dan jalan sudah diperiksa? Tuliskan hasilnya.', labelAksi: 'Nyatakan aman' });
    if (!t) return; isi.pemeriksaan_pasca = t;
  } else if (l === 'batal') {
    const t = await minta({ judul: 'Batalkan peledakan?', label: 'Alasan', pesan: 'Tuliskan alasannya.', labelAksi: 'Batalkan', nada: 'bahaya' });
    if (!t) return; isi.catatan = t;
  } else if (l === 'tembak') {
    if (!await tanya({ judul: 'Catat tembak sekarang?', pesan: 'Pastikan semua pos jaga masih di tempat dan area kosong.', labelAksi: 'Tembak' })) return;
  }
  router.post(untuk(props.tautan.langkah, p.id), isi, opsiKirim);
}

const tangani = useForm<any>({ id: 0, cara_penanganan: 'ledak-ulang', ledak_juru_id: '', catatan: '' });
function mulaiTangani(m: any) { tangani.id = m.id; tangani.catatan = ''; }
function simpanTangani() {
  tangani.transform(({ id: _id, ...x }: any) => x).post(untuk(props.tautan.misfireTangani, tangani.id), { preserveScroll: true, onSuccess: () => { tangani.id = 0; } });
}

const warnaStatus: Record<string, string> = {
  persiapan: 'bg-sky-100 text-sky-700', terkunci: 'bg-amber-100 text-amber-800', ditembak: 'bg-red-100 text-red-700',
  aman: 'bg-emerald-100 text-emerald-700', batal: 'bg-stone-100 text-stone-500',
};
const puncak = (k: string) => Math.max(1, ...props.grafik.map((b) => Number(b[k] || 0)));
</script>

<template>
  <Head title="Pengamanan Peledakan & Misfire" />

  <div class="space-y-5">
    <section>
      <p class="text-[10px] font-bold uppercase tracking-[.16em] text-cam-orange">Drill & Blast · Hari peledakan</p>
      <h1 class="text-[20px] font-extrabold text-cam-ink">Pengamanan peledakan dan misfire</h1>
      <p class="text-[12px] text-stone-500">Radius, pos jaga, sirene, tembak, dan pernyataan aman untuk peledakan yang disetujui dalam tujuh hari ke belakang dan ke depan.</p>
      <nav class="mt-2 flex flex-wrap gap-4 text-[12px] font-bold">
        <Link :href="tautan.dashboard" class="text-cam-orange-dark hover:underline">← Dasbor peledakan</Link>
        <Link :href="tautan.rencana" class="text-cam-orange-dark hover:underline">Rencana</Link>
        <Link :href="tautan.gudang" class="text-cam-orange-dark hover:underline">Gudang</Link>
        <Link :href="tautan.juru" class="text-cam-orange-dark hover:underline">Juru ledak</Link>
      </nav>
    </section>

    <section v-if="peringatan.length" class="grid gap-3 md:grid-cols-2">
      <div v-for="a in peringatan" :key="a.kode" class="rounded-2xl border p-4 bg-red-50 border-red-100">
        <p class="text-[12.5px] font-bold text-red-700">{{ a.judul }}</p>
        <p class="mt-1 text-[11.5px] text-stone-600">{{ a.ket }}</p>
        <p class="mt-1 text-[11.5px] text-stone-500">{{ a.saran }}</p>
      </div>
    </section>

    <section class="grid gap-4 xl:grid-cols-2">
      <article v-for="r in rencana" :key="r.id" :class="kartu">
        <div class="flex items-start justify-between gap-2">
          <div>
            <h2 class="text-[15px] font-extrabold text-cam-ink">{{ r.kode }}</h2>
            <p class="text-[11.5px] text-stone-500">{{ r.lokasi || '—' }} · {{ r.tanggal }} · {{ r.lubang }} lubang · juru ledak {{ r.juru || '—' }}</p>
            <p class="text-[11px] text-stone-400">Radius lemparan terburuk {{ r.radiusLemparan ?? '—' }} m; radius orang minimal {{ r.radiusOrangMin }} m.</p>
          </div>
          <span v-if="r.pengamanan" class="rounded-full px-2.5 py-1 text-[10.5px] font-bold" :class="warnaStatus[r.pengamanan.status]">{{ r.pengamanan.labelStatus }}</span>
          <span v-else class="rounded-full px-2.5 py-1 text-[10.5px] font-bold bg-stone-100 text-stone-500">Belum disusun</span>
        </div>

        <p v-if="r.misfireTerbuka" class="mt-2 rounded-xl bg-red-600 text-white px-3 py-2 text-[12px] font-bold">{{ r.misfireTerbuka }} misfire belum ditangani. Area tetap terkunci.</p>

        <form v-if="!r.pengamanan || r.pengamanan.status === 'persiapan'" class="mt-3 grid gap-2 sm:grid-cols-4" @submit.prevent="simpanAman(r)">
          <label class="text-[11px] font-bold text-stone-500">Radius orang (m)<input v-model="aman(r).radius_orang_m" type="number" :min="r.radiusOrangMin" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Radius alat (m)<input v-model="aman(r).radius_alat_m" type="number" :min="opsi.radiusAlatMin" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Rencana tembak<input v-model="aman(r).rencana_tembak" type="datetime-local" :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Pengawas<input v-model="aman(r).pengawas" type="text" required :class="masukan"></label>
          <div class="sm:col-span-4"><button class="eq-btn-utama" :disabled="aman(r).processing">{{ r.pengamanan ? 'Simpan perubahan' : 'Susun pengamanan' }}</button></div>
          <p v-for="(e, k) in aman(r).errors" :key="k" class="sm:col-span-4 text-[11px] text-red-600">{{ e }}</p>
        </form>

        <template v-if="r.pengamanan">
          <p class="mt-3 text-[11.5px] text-stone-600">Radius orang {{ r.pengamanan.radiusOrang }} m · alat {{ r.pengamanan.radiusAlat }} m · pengawas {{ r.pengamanan.pengawas || '—' }}<template v-if="r.pengamanan.rencanaTembak"> · rencana tembak {{ r.pengamanan.rencanaTembak }}</template></p>

          <h3 class="mt-3 text-[12px] font-bold text-cam-ink">Pos jaga</h3>
          <ul class="mt-1 space-y-1 text-[12px]">
            <li v-for="x in r.pengamanan.pos" :key="x.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-stone-50 px-3 py-1.5">
              <span><b>{{ x.nama }}</b><template v-if="x.lokasi"> · {{ x.lokasi }}</template> · {{ x.penjaga }}<template v-if="x.radio"> · radio {{ x.radio }}</template></span>
              <span class="flex items-center gap-2">
                <span v-if="x.siap" class="rounded-full bg-emerald-100 text-emerald-700 px-2 py-0.5 text-[10.5px] font-bold">Siap {{ x.siap }}</span>
                <template v-else-if="r.pengamanan.status === 'persiapan'">
                  <button type="button" class="font-bold text-cam-orange-dark py-1" @click="siap(x)">Lapor siap</button>
                  <button type="button" class="text-stone-400 py-1" @click="hapusPos(x)">Hapus</button>
                </template>
              </span>
            </li>
            <li v-if="!r.pengamanan.pos.length" class="text-stone-400">Belum ada pos jaga.</li>
          </ul>
          <form v-if="r.pengamanan.status === 'persiapan'" class="mt-2 grid gap-2 sm:grid-cols-5" @submit.prevent="simpanPos(r.pengamanan)">
            <input v-model="pos(r.pengamanan).nama" type="text" required placeholder="Nama pos" aria-label="Nama pos" class="rounded-lg border-stone-200 text-[12px]">
            <input v-model="pos(r.pengamanan).lokasi" type="text" placeholder="Lokasi" aria-label="Lokasi pos" class="rounded-lg border-stone-200 text-[12px]">
            <input v-model="pos(r.pengamanan).penjaga" type="text" required placeholder="Penjaga" aria-label="Penjaga" class="rounded-lg border-stone-200 text-[12px]">
            <input v-model="pos(r.pengamanan).radio" type="text" placeholder="Kanal radio" aria-label="Kanal radio" class="rounded-lg border-stone-200 text-[12px]">
            <button class="eq-btn-utama" :disabled="pos(r.pengamanan).processing">Tambah pos</button>
          </form>

          <ol class="mt-3 grid grid-cols-4 gap-1 text-center text-[10.5px]">
            <li class="rounded-lg py-1.5" :class="r.pengamanan.sirene ? 'bg-emerald-100 text-emerald-800 font-bold' : 'bg-stone-100 text-stone-500'">Sirene {{ r.pengamanan.sirene || '' }}</li>
            <li class="rounded-lg py-1.5" :class="r.pengamanan.terkunci ? 'bg-emerald-100 text-emerald-800 font-bold' : 'bg-stone-100 text-stone-500'">Terkunci {{ r.pengamanan.terkunci || '' }}</li>
            <li class="rounded-lg py-1.5" :class="r.pengamanan.ditembak ? 'bg-emerald-100 text-emerald-800 font-bold' : 'bg-stone-100 text-stone-500'">Tembak {{ r.pengamanan.ditembak || '' }}</li>
            <li class="rounded-lg py-1.5" :class="r.pengamanan.aman ? 'bg-emerald-100 text-emerald-800 font-bold' : 'bg-stone-100 text-stone-500'">Aman {{ r.pengamanan.aman || '' }}</li>
          </ol>
          <p v-if="r.pengamanan.pemeriksaanPasca" class="mt-2 text-[11.5px] text-stone-600">Pemeriksaan pasca ({{ r.pengamanan.amanOleh }}): {{ r.pengamanan.pemeriksaanPasca }}</p>

          <div class="mt-3 flex flex-wrap gap-2">
            <button v-if="r.pengamanan.status === 'persiapan' && !r.pengamanan.sirene" type="button" class="eq-btn-utama" @click="langkah(r.pengamanan, 'sirene')">Bunyikan sirene awal</button>
            <button v-if="r.pengamanan.status === 'persiapan' && r.pengamanan.sirene" type="button" class="eq-btn-utama" :disabled="!r.pengamanan.semuaPosSiap" @click="langkah(r.pengamanan, 'kunci')">Kunci area</button>
            <button v-if="r.pengamanan.status === 'terkunci'" type="button" class="rounded-xl bg-red-600 text-white px-4 py-2 text-[12px] font-bold" @click="langkah(r.pengamanan, 'tembak')">Catat tembak</button>
            <button v-if="r.pengamanan.status === 'ditembak'" type="button" class="eq-btn-utama" :disabled="r.misfireTerbuka > 0" @click="langkah(r.pengamanan, 'aman')">Nyatakan aman (all clear)</button>
            <button v-if="['persiapan', 'terkunci'].includes(r.pengamanan.status)" type="button" class="text-[12px] text-stone-500 px-2" @click="langkah(r.pengamanan, 'batal')">Batalkan</button>
          </div>
          <p v-if="r.pengamanan.status === 'ditembak'" class="mt-1 text-[11px] text-stone-500">Tunggu {{ opsi.tungguPasca }} menit sesudah tembak sebelum pemeriksaan. Bila ada lubang gagal meledak, catat misfire di bawah.</p>
        </template>

        <div class="mt-3 border-t border-stone-100 pt-2">
          <button type="button" class="text-[12px] font-bold text-red-700 py-1" @click="buka['m' + r.id] = !buka['m' + r.id]">{{ buka['m' + r.id] ? 'Tutup' : '+ Catat misfire' }}</button>
          <form v-if="buka['m' + r.id]" class="mt-2 grid gap-2 sm:grid-cols-3" @submit.prevent="simpanMf(r)">
            <label class="text-[11px] font-bold text-stone-500">Ditemukan<input v-model="mf(r).ditemukan_pada" type="datetime-local" required :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500">Jumlah lubang<input v-model="mf(r).jumlah_lubang" type="number" min="1" :max="r.lubang" required :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500">Ditemukan oleh<input v-model="mf(r).ditemukan_oleh" type="text" required :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500">Lokasi lubang<input v-model="mf(r).lokasi_lubang" type="text" :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500 sm:col-span-2">Dugaan penyebab<input v-model="mf(r).dugaan_penyebab" type="text" :class="masukan"></label>
            <div class="sm:col-span-3"><button class="rounded-xl bg-red-600 text-white px-4 py-2 text-[12px] font-bold" :disabled="mf(r).processing">Catat misfire</button></div>
            <p v-for="(e, k) in mf(r).errors" :key="k" class="sm:col-span-3 text-[11px] text-red-600">{{ e }}</p>
          </form>
        </div>
      </article>
      <p v-if="!rencana.length" class="text-[12px] text-stone-400">Tidak ada peledakan disetujui dalam tujuh hari ke belakang dan ke depan.</p>
    </section>

    <section :class="kartu" class="overflow-x-auto">
      <h2 class="text-[14px] font-bold text-cam-ink">Register misfire</h2>
      <p class="text-[11px] text-stone-400">Lubang misfire baru boleh didekati juru ledak {{ opsi.tungguMisfire }} menit setelah ditemukan.</p>
      <table class="mt-3 w-full text-[12px]">
        <thead class="text-left text-[10.5px] uppercase tracking-wide text-stone-400">
          <tr><th class="py-2 pr-3">Peledakan</th><th class="pr-3">Ditemukan</th><th class="pr-3">Lubang</th><th class="pr-3">Dugaan penyebab</th><th class="pr-3">Penanganan</th><th></th></tr>
        </thead>
        <tbody>
          <tr v-for="m in misfire" :key="m.id" class="border-t border-stone-100 align-top" :class="m.terbuka ? 'bg-red-50/60' : ''">
            <td class="py-2 pr-3 font-bold">{{ m.rencana }}</td>
            <td class="pr-3">{{ m.ditemukan }}<p class="text-[11px] text-stone-500">{{ m.ditemukanOleh }}</p></td>
            <td class="pr-3">{{ m.jumlahLubang }}<template v-if="m.lokasiLubang"> · {{ m.lokasiLubang }}</template></td>
            <td class="pr-3">{{ m.penyebab || '—' }}</td>
            <td class="pr-3">
              <template v-if="!m.terbuka">{{ m.labelCara }} · {{ m.ditangani }}<template v-if="m.juru"> · {{ m.juru }}</template><p v-if="m.catatan" class="text-[11px] text-stone-500 whitespace-pre-line">{{ m.catatan }}</p></template>
              <span v-else class="font-bold text-red-700">Belum ditangani · boleh didekati mulai {{ m.bolehDidekatiPada }}</span>
            </td>
            <td class="text-right"><button v-if="m.terbuka" type="button" class="font-bold text-cam-orange-dark py-1" @click="mulaiTangani(m)">Tangani</button></td>
          </tr>
          <tr v-if="!misfire.length"><td colspan="6" class="py-4 text-stone-400">Tidak ada misfire tercatat.</td></tr>
        </tbody>
      </table>
      <form v-if="tangani.id" class="mt-3 grid gap-2 sm:grid-cols-3 rounded-xl bg-stone-50 p-3" @submit.prevent="simpanTangani">
        <label class="text-[11px] font-bold text-stone-500">Cara penanganan
          <select v-model="tangani.cara_penanganan" :class="masukan"><option v-for="(l, k) in opsi.cara" :key="k" :value="k">{{ l }}</option></select></label>
        <label class="text-[11px] font-bold text-stone-500">Juru ledak
          <select v-model="tangani.ledak_juru_id" :class="masukan"><option value="">—</option><option v-for="j in juru" :key="j.id" :value="j.id">{{ j.nama }}{{ j.berlaku ? '' : ' (KIM tidak berlaku)' }}</option></select></label>
        <label class="text-[11px] font-bold text-stone-500">Catatan penanganan<input v-model="tangani.catatan" type="text" required :class="masukan"></label>
        <div class="sm:col-span-3 flex gap-3"><button class="eq-btn-utama" :disabled="tangani.processing">Simpan penanganan</button><button type="button" class="text-[12px] text-stone-500" @click="tangani.id = 0">Batal</button></div>
        <p v-for="(e, k) in tangani.errors" :key="k" class="sm:col-span-3 text-[11px] text-red-600">{{ e }}</p>
      </form>
    </section>

    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Tren 12 bulan</h2>
      <div class="mt-3 grid gap-5 md:grid-cols-2">
        <div v-for="g in [{ k: 'peledakan', l: 'Peledakan terlaksana', c: 'bg-cam-orange' }, { k: 'misfire', l: 'Lubang misfire', c: 'bg-red-500' }, { k: 'flyrock', l: 'Kejadian flyrock', c: 'bg-amber-500' }, { k: 'getaranLewat', l: 'Getaran di atas ambang', c: 'bg-violet-500' }]" :key="g.k">
          <p class="text-[11.5px] font-bold text-stone-600">{{ g.l }}</p>
          <div class="mt-2 flex items-end gap-1.5 h-24" role="img" :aria-label="g.l">
            <div v-for="b in grafik" :key="b.bulan" class="flex-1 flex flex-col items-center justify-end h-full">
              <span class="text-[9.5px] text-stone-500">{{ b[g.k] || '' }}</span>
              <div class="w-full rounded-t" :class="g.c" :style="{ height: `${(Number(b[g.k] || 0) / puncak(g.k)) * 100}%` }" :title="`${b.bulan}: ${b[g.k]}`" />
              <span class="mt-0.5 text-[9.5px] text-stone-400">{{ b.bulan }}</span>
            </div>
          </div>
        </div>
      </div>
    </section>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
