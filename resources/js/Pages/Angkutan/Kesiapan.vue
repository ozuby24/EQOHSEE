<script setup lang="ts">
/**
 * Kesiapan kerja operator dan kelelahan (Update 76).
 *
 * Pratinjau skor di formulir menghitung ulang rumus yang sama dengan
 * App\Support\Kelelahan supaya pemeriksa melihat hasilnya sebelum
 * menyimpan. Yang menentukan tetap hitungan server.
 */
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

type Baris = Record<string, any>;
const props = defineProps<{
  tanggal: string;
  kini: string;
  ringkas: { diperiksa: number; layak: number; pantau: number; tidakLayak: number; bolehOperasi: number; unit: number | null; kejadian: number };
  alerts: Array<{ kode: string; level: string; judul: string; ket: string; saran: string }>;
  periksa: Baris[];
  kejadian: Baris[];
  grafik: {
    perJam: number[];
    tren: Array<{ tanggal: string; periksa: number; pantau: number; tidak: number; kejadian: number }>;
    hasil: { layak: number; pantau: number; tidak: number };
    jenis: Array<{ teks: string; n: number }>;
    berulang: Array<{ nama: string; n: number; berat: number; terakhir: string | null }>;
    tidurShift: Array<{ shift: string; n: number; rata: number; kurang: number }>;
  };
  riwayat: Array<{ tanggal: string; label: string; n: number; tidak: number; pantau: number }>;
  pekerja: Array<{ id: number; nama: string; induk: string | null; berlaku: boolean }>;
  namaLalu: string[];
  alat: Array<{ id: number; kode: string; nama: string | null; kelas: string }>;
  opsi: Baris;
  tautan: Record<string, string>;
}>();

const { dialog, tanya, batal, lanjut } = useDialog();
const admin = computed(() => Boolean((usePage().props as any).pengguna?.admin));
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));
const angka = (v: number, d = 1) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
const norm = (s: string) => String(s || '').trim().replace(/\s+/g, ' ').toLowerCase();
const a = props.opsi.ambang;

/* Jam dinding lokasi tambang, bukan jam peramban: pemeriksa bisa saja
   membuka halaman dari kota dengan zona waktu lain. */
const sekarang = () => new Date(Date.now() + Number(props.opsi.zonaMenit) * 60000).toISOString().slice(0, 16);
const shiftDugaan = (iso: string) => { const j = Number(iso.slice(11, 13)); return j >= 3 && j < 14 ? '1' : '2'; };
const kurangiHari = (tgl: string, n: number) => { const d = new Date(`${tgl}T00:00:00Z`); d.setUTCDate(d.getUTCDate() - n); return d.toISOString().slice(0, 10); };

/* ═══════════ pemeriksaan kesiapan ═══════════ */

const awal = sekarang();
const form = useForm<any>({
  mnr_pekerja_id: '', nama: '', angkut_alat_id: '', shift: shiftDugaan(awal), waktu: awal,
  tidur_24: '', tidur_48: '', lama_shift_jam: 12, kss: 3, obat: false, keluhan: '', alkohol: 'tidak-diuji',
  pengendalian: [] as string[], keputusan: '', pemeriksa: '', catatan: '',
});
const jamBangun = ref('');
const hariBangun = ref(0);
watch([jamBangun, () => form.waktu], () => {
  if (jamBangun.value && form.waktu) hariBangun.value = jamBangun.value > form.waktu.slice(11, 16) ? 1 : 0;
});
const bangunPada = computed(() => (jamBangun.value && form.waktu ? `${kurangiHari(form.waktu.slice(0, 10), hariBangun.value)}T${jamBangun.value}` : ''));

const pekerjaDipilih = computed(() => props.pekerja.find((p) => p.id === Number(form.mnr_pekerja_id)) || null);

const jam = (x: number) => `${angka(x)} jam`;
const pratinjau = computed(() => {
  if (form.tidur_24 === '' || form.tidur_48 === '' || !bangunPada.value || !form.waktu) return null;
  const t24 = Number(form.tidur_24), t48 = Number(form.tidur_48), kss = Number(form.kss);
  const selisih = (new Date(form.waktu).getTime() - new Date(bangunPada.value).getTime()) / 3600000;
  const terjaga = Math.round((Math.max(0, selisih) + Number(form.lama_shift_jam || 0)) * 10) / 10;
  let poin = 0;
  const alasan: string[] = [];
  if (t24 < a.tidur24) { poin += (a.tidur24 - t24) * a.poin24; alasan.push(`Tidur 24 jam terakhir ${jam(t24)}, di bawah ${jam(a.tidur24)}.`); }
  if (t48 < a.tidur48) { poin += (a.tidur48 - t48) * a.poin48; alasan.push(`Tidur 48 jam terakhir ${jam(t48)}, di bawah ${jam(a.tidur48)}.`); }
  if (terjaga > t48) { poin += (terjaga - t48) * a.poinTerjaga; alasan.push(`Pada akhir shift sudah terjaga ${jam(terjaga)}, lebih lama dari tidur 48 jam terakhir.`); }
  const skor = Math.ceil(Math.round(poin * 100) / 100);
  let tidak = skor > a.skorPantauMaks;
  let pantau = skor > 0;
  if (kss >= a.kssTidak) { tidak = true; alasan.push(`KSS ${kss}: ${String(props.opsi.kss[kss]).toLowerCase()}.`); }
  else if (kss >= a.kssPantau) { pantau = true; alasan.push(`KSS ${kss}: ${String(props.opsi.kss[kss]).toLowerCase()}.`); }
  if (form.obat) { pantau = true; alasan.push('Minum obat yang dapat menimbulkan kantuk.'); }
  if (String(form.keluhan).trim()) { pantau = true; alasan.push('Ada keluhan kesehatan.'); }
  if (form.alkohol === 'positif') { tidak = true; alasan.push('Uji alkohol positif.'); }
  const simperOk = props.opsi.ketat ? (pekerjaDipilih.value?.berlaku ?? false) : null;
  if (simperOk === false && form.mnr_pekerja_id) alasan.push('SIMPER tidak berlaku.');
  const hasil = tidak ? 'tidak-layak' : pantau ? 'pantau' : 'layak';
  return { skor, terjaga, hasil, alasan, boleh: hasil !== 'tidak-layak' && simperOk !== false };
});

function simpanPeriksa() {
  form.transform((d: any) => ({ ...d, bangun_pada: bangunPada.value })).post(props.tautan.simpanKesiapan, {
    preserveScroll: true,
    onSuccess: () => {
      form.reset('mnr_pekerja_id', 'nama', 'angkut_alat_id', 'tidur_24', 'tidur_48', 'kss', 'obat', 'keluhan', 'pengendalian', 'keputusan', 'catatan');
      jamBangun.value = '';
      form.waktu = sekarang();
    },
  });
}
async function hapusPeriksa(k: Baris) {
  if (await tanya(`Hapus pemeriksaan ${k.nama} pukul ${k.jam}?`)) router.delete(untuk(props.tautan.hapusKesiapan, k.id), { preserveScroll: true });
}

/* ═══════════ kejadian kelelahan ═══════════ */

const lelah = useForm<any>({ nama: '', angkut_alat_id: '', waktu: sekarang(), jenis: 'menguap', sumber: 'pengawas', tindakan: 'dihubungi', lokasi: '', pencatat: '', catatan: '' });
const minimum = computed(() => {
  const kunci = norm(lelah.nama);
  if (!kunci || !lelah.waktu) return { tingkat: 1, sebab: '' };
  const t = new Date(lelah.waktu).getTime();
  const jendela = Number(a.jendelaUlang) * 3600000;
  const sebelum = props.kejadian.filter((k) => k.kunci === kunci && k.iso && new Date(k.iso).getTime() <= t && new Date(k.iso).getTime() >= t - jendela).length;
  const p = props.periksa.find((k) => k.kunci === kunci && !k.diganti);
  if (p && !p.bolehOperasi) return { tingkat: 3, sebab: 'Pemeriksaan kesiapannya menyatakan ia tidak boleh mengoperasikan unit.' };
  const berat = (props.opsi.jenisBerat as string[]).includes(lelah.jenis) ? 1 : 0;
  const tingkat = Math.min(3, 1 + sebelum + berat);
  const sebab = [sebelum ? `${sebelum} kejadian lain dalam ${a.jendelaUlang} jam terakhir.` : '', berat ? 'Jenis kejadian ini berat.' : ''].filter(Boolean).join(' ');
  return { tingkat, sebab };
});
watch(() => minimum.value.tingkat, (t) => {
  const kini = (props.opsi.tindakan as Baris[]).find((x) => x.kode === lelah.tindakan);
  if (!kini || kini.tingkat < t) lelah.tindakan = (props.opsi.tindakan as Baris[]).find((x) => x.tingkat >= t)?.kode || 'berhenti';
});
function simpanLelah() {
  lelah.post(props.tautan.simpanLelah, { preserveScroll: true, onSuccess: () => { lelah.reset('nama', 'angkut_alat_id', 'lokasi', 'catatan'); lelah.waktu = sekarang(); } });
}
async function hapusLelah(k: Baris) {
  if (await tanya(`Hapus kejadian ${k.nama} (${k.waktu})?`)) router.delete(untuk(props.tautan.hapusLelah, k.id), { preserveScroll: true });
}
const namaPilihan = computed(() => Array.from(new Set([...props.periksa.map((k) => k.nama), ...props.namaLalu])));

/* ═══════════ tanggal & grafik ═══════════ */

const tanggalPilih = ref(props.tanggal);
const buka = (t: string) => router.get(props.tautan.kesiapan, { tanggal: t }, { preserveScroll: true });
const geser = (n: number) => buka(kurangiHari(props.tanggal, -n));

const warnaHasil: Record<string, string> = {
  layak: 'bg-emerald-100 text-emerald-700', pantau: 'bg-amber-100 text-amber-800', 'tidak-layak': 'bg-red-600 text-white',
};
const maksJam = computed(() => Math.max(1, ...props.grafik.perJam));
const maksTren = computed(() => Math.max(1, ...props.grafik.tren.map((t) => Math.max(t.periksa, t.kejadian))));
const totalHasil = computed(() => props.grafik.hasil.layak + props.grafik.hasil.pantau + props.grafik.hasil.tidak);
const persen = (n: number) => (totalHasil.value ? Math.round((n / totalHasil.value) * 100) : 0);
const jamRendah = (j: number) => (j >= 2 && j < 6) || (j >= 13 && j < 16);
</script>

<template>
  <Head title="Kesiapan Kerja & Kelelahan" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <section class="flex flex-wrap items-center justify-between gap-4">
      <nav class="flex flex-wrap gap-2">
        <Link v-for="i in [['Ringkasan', tautan.dashboard], ['Regu Angkut', tautan.regu], ['Penimbangan', tautan.muatan], ['Armada', tautan.armada]]" :key="i[0]"
              :href="i[1]" class="rounded-full px-4 py-2 text-[11px] font-bold bg-white text-stone-500 border border-stone-200">{{ i[0] }}</Link>
        <span class="rounded-full px-4 py-2 text-[11px] font-bold bg-cam-ink text-white">Kesiapan &amp; Kelelahan</span>
        <Link :href="tautan.jalan" class="rounded-full px-4 py-2 text-[11px] font-bold bg-white text-stone-500 border border-stone-200">Jalan Tambang</Link>
      </nav>
      <div class="flex flex-wrap items-center gap-2">
        <button type="button" class="eq-btn-lain" aria-label="Tanggal sebelumnya" @click="geser(-1)">‹</button>
        <input v-model="tanggalPilih" type="date" class="rounded-lg border-stone-200 text-[11px]" aria-label="Tanggal shift">
        <button type="button" class="eq-btn-lain" @click="buka(tanggalPilih)">Tampilkan</button>
        <button type="button" class="eq-btn-lain" aria-label="Tanggal berikutnya" @click="geser(1)">›</button>
      </div>
    </section>

    <section v-if="opsi.ketat" class="rounded-2xl border border-sky-100 bg-sky-50 px-4 py-3 text-[11.5px] text-stone-700">
      <b>Mode ketat SIMPER aktif.</b> Perusahaan ini sudah menerbitkan SIMPER, jadi operator dipilih dari daftar pemegang SIMPER dan yang SIMPER-nya tidak berlaku tidak boleh mengoperasikan unit.
    </section>

    <section v-if="alerts.length" class="grid gap-3 md:grid-cols-2">
      <div v-for="p in alerts" :key="p.kode" class="rounded-2xl border p-4" :class="p.level === 'tinggi' ? 'border-red-100 bg-red-50' : 'border-amber-100 bg-amber-50'">
        <b class="text-[12px]" :class="p.level === 'tinggi' ? 'text-red-700' : 'text-amber-700'">{{ p.judul }}</b>
        <p class="text-[11px] text-stone-600 mt-1">{{ p.ket }}</p>
        <p class="text-[11px] text-stone-700 mt-2 pt-2 border-t border-black/5"><span class="font-bold">Tindakan: </span>{{ p.saran }}</p>
      </div>
    </section>

    <section class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
      <article v-for="c in [
        { l: 'Operator diperiksa', v: ringkas.unit ? `${ringkas.diperiksa} / ${ringkas.unit}` : String(ringkas.diperiksa), k: ringkas.unit ? 'dari unit yang dijadwalkan regu' : 'regu tanggal ini belum dicatat', w: ringkas.unit && ringkas.diperiksa < ringkas.unit ? 'text-amber-700' : 'text-cam-ink' },
        { l: 'Layak', v: String(ringkas.layak), k: 'tanpa catatan', w: 'text-emerald-700' },
        { l: 'Dengan pengendalian', v: String(ringkas.pantau), k: 'boleh bekerja, diawasi', w: ringkas.pantau ? 'text-amber-700' : 'text-cam-ink' },
        { l: 'Tidak layak', v: String(ringkas.tidakLayak), k: 'tidak memegang unit', w: ringkas.tidakLayak ? 'text-red-600' : 'text-cam-ink' },
        { l: 'Boleh operasi', v: String(ringkas.bolehOperasi), k: 'termasuk syarat SIMPER', w: 'text-cam-ink' },
        { l: 'Kejadian lelah', v: String(ringkas.kejadian), k: 'pada shift tanggal ini', w: ringkas.kejadian ? 'text-red-600' : 'text-emerald-700' },
      ]" :key="c.l" :class="kartu" class="!p-4">
        <p class="text-[10px] uppercase tracking-wide font-bold text-stone-400">{{ c.l }}</p>
        <p class="mt-2 text-lg font-extrabold" :class="c.w">{{ c.v }}</p>
        <p class="text-[10.5px] text-stone-400">{{ c.k }}</p>
      </article>
    </section>

    <!-- ═══════════ formulir pemeriksaan ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Periksa kesiapan operator</h2>
      <p class="text-[11.5px] text-stone-500">Isi sebelum operator menerima kunci unit. Tanyakan jam tidurnya satu per satu: semalam, dan malam sebelumnya.</p>
      <form class="mt-3 grid gap-5 lg:grid-cols-[3fr_2fr]" @submit.prevent="simpanPeriksa">
        <div class="space-y-4">
          <div class="grid gap-3 sm:grid-cols-2">
            <label v-if="opsi.ketat" class="text-[11px] font-bold text-stone-500">Operator (pemegang SIMPER)
              <select v-model="form.mnr_pekerja_id" required :class="masukan">
                <option value="">—</option>
                <option v-for="p in pekerja" :key="p.id" :value="p.id">{{ p.nama }}{{ p.induk ? ` · ${p.induk}` : '' }}{{ p.berlaku ? '' : ' (SIMPER tidak berlaku)' }}</option>
              </select>
            </label>
            <label v-else class="text-[11px] font-bold text-stone-500">Nama operator
              <input v-model="form.nama" type="text" list="nama-operator" required maxlength="150" :class="masukan">
            </label>
            <label class="text-[11px] font-bold text-stone-500">Unit yang akan dioperasikan
              <select v-model="form.angkut_alat_id" :class="masukan"><option value="">—</option><option v-for="u in alat" :key="u.id" :value="u.id">{{ u.kode }}{{ u.nama ? ` · ${u.nama}` : '' }}</option></select>
            </label>
            <label class="text-[11px] font-bold text-stone-500">Waktu pemeriksaan ({{ opsi.zona }})<input v-model="form.waktu" type="datetime-local" required :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500">Shift
              <select v-model="form.shift" :class="masukan"><option v-for="s in opsi.shift" :key="s" :value="s">Shift {{ s }}</option></select>
            </label>
          </div>

          <fieldset class="rounded-xl border border-stone-100 p-3">
            <legend class="px-1 text-[11px] font-bold text-stone-500">Tidur dan terjaga</legend>
            <div class="grid gap-3 sm:grid-cols-4">
              <label class="text-[11px] font-bold text-stone-500">Tidur 24 jam terakhir (jam)<input v-model="form.tidur_24" type="number" step="0.5" min="0" max="24" required :class="masukan"></label>
              <label class="text-[11px] font-bold text-stone-500">Tidur 48 jam terakhir (jam)<input v-model="form.tidur_48" type="number" step="0.5" min="0" max="48" required :class="masukan"></label>
              <label class="text-[11px] font-bold text-stone-500">Bangun tidur pukul<input v-model="jamBangun" type="time" required :class="masukan"></label>
              <label class="text-[11px] font-bold text-stone-500">Hari bangun
                <select v-model.number="hariBangun" :class="masukan"><option :value="0">Hari pemeriksaan</option><option :value="1">Sehari sebelumnya</option><option :value="2">Dua hari sebelumnya</option></select>
              </label>
              <label class="text-[11px] font-bold text-stone-500">Lama shift (jam)<input v-model="form.lama_shift_jam" type="number" step="0.5" min="1" max="16" required :class="masukan"></label>
            </div>
            <p class="mt-2 text-[10.5px] text-stone-400">Tidur 48 jam sudah termasuk tidur 24 jam terakhir. Tidur siang singkat ikut dihitung.</p>
          </fieldset>

          <div>
            <p class="text-[11px] font-bold text-stone-500">Skala kantuk Karolinska (KSS), dijawab operator sendiri</p>
            <div class="mt-1 flex flex-wrap gap-1" role="radiogroup" aria-label="Skala kantuk">
              <button v-for="n in 9" :key="n" type="button" role="radio" :aria-checked="Number(form.kss) === n" :title="opsi.kss[n]"
                      class="h-9 w-9 rounded-lg border text-[12px] font-bold"
                      :class="Number(form.kss) === n ? (n >= opsi.ambang.kssTidak ? 'bg-red-600 text-white border-transparent' : n >= opsi.ambang.kssPantau ? 'bg-amber-500 text-white border-transparent' : 'bg-cam-ink text-white border-transparent') : 'bg-white text-stone-500 border-stone-200'"
                      @click="form.kss = n">{{ n }}</button>
            </div>
            <p class="mt-1 text-[11px] text-stone-600">{{ opsi.kss[form.kss] }}</p>
          </div>

          <div class="grid gap-3 sm:grid-cols-3">
            <label class="flex items-center gap-2 text-[12px] text-stone-600 sm:mt-5"><input v-model="form.obat" type="checkbox" class="rounded border-stone-300"> Minum obat yang menimbulkan kantuk</label>
            <label class="text-[11px] font-bold text-stone-500">Keluhan kesehatan<input v-model="form.keluhan" type="text" maxlength="300" placeholder="Kosongkan bila tidak ada" :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500">Uji alkohol
              <select v-model="form.alkohol" :class="masukan"><option v-for="(t, k) in opsi.alkohol" :key="k" :value="k">{{ t }}</option></select>
            </label>
          </div>

          <div class="grid gap-3 sm:grid-cols-2">
            <label class="text-[11px] font-bold text-stone-500">Pemeriksa<input v-model="form.pemeriksa" type="text" required maxlength="120" :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500">Catatan<input v-model="form.catatan" type="text" :class="masukan"></label>
          </div>
        </div>

        <!-- pratinjau hasil -->
        <div class="space-y-3">
          <div class="rounded-2xl border p-4" :class="!pratinjau ? 'border-stone-100 bg-stone-50' : !pratinjau.boleh ? 'border-red-200 bg-red-50' : pratinjau.hasil === 'pantau' ? 'border-amber-200 bg-amber-50' : 'border-emerald-200 bg-emerald-50'">
            <p class="text-[10px] uppercase tracking-wide font-bold text-stone-400">Hasil sementara</p>
            <template v-if="pratinjau">
              <p class="mt-1 text-[16px] font-extrabold" :class="!pratinjau.boleh ? 'text-red-700' : pratinjau.hasil === 'pantau' ? 'text-amber-800' : 'text-emerald-700'">
                {{ !pratinjau.boleh && pratinjau.hasil !== 'tidak-layak' ? 'Tidak boleh mengoperasikan unit' : opsi.hasil[pratinjau.hasil] }}
              </p>
              <p class="text-[11.5px] text-stone-600">Skor kemungkinan lelah <b>{{ pratinjau.skor }}</b> · terjaga pada akhir shift <b>{{ angka(pratinjau.terjaga) }} jam</b></p>
              <ul class="mt-2 list-disc pl-4 text-[11.5px] text-stone-700 space-y-0.5">
                <li v-for="x in pratinjau.alasan" :key="x">{{ x }}</li>
                <li v-if="!pratinjau.alasan.length">Tidur cukup dan tidak ada tanda kantuk.</li>
              </ul>
            </template>
            <p v-else class="mt-1 text-[12px] text-stone-500">Isi jam tidur dan jam bangun untuk melihat hasilnya.</p>
          </div>

          <fieldset v-if="pratinjau && pratinjau.boleh && pratinjau.hasil === 'pantau'" class="rounded-xl border border-amber-200 p-3">
            <legend class="px-1 text-[11px] font-bold text-amber-800">Pengendalian (pilih paling sedikit satu)</legend>
            <label v-for="(t, k) in opsi.pengendalian" :key="k" class="flex items-start gap-2 py-0.5 text-[12px] text-stone-700">
              <input v-model="form.pengendalian" type="checkbox" :value="k" class="mt-0.5 rounded border-stone-300"> {{ t }}
            </label>
          </fieldset>
          <fieldset v-if="pratinjau && !pratinjau.boleh" class="rounded-xl border border-red-200 p-3">
            <legend class="px-1 text-[11px] font-bold text-red-700">Keputusan</legend>
            <label v-for="(t, k) in opsi.keputusan" :key="k" class="flex items-start gap-2 py-0.5 text-[12px] text-stone-700">
              <input v-model="form.keputusan" type="radio" :value="k" class="mt-0.5 border-stone-300"> {{ t }}
            </label>
          </fieldset>

          <button class="eq-btn-utama w-full" :disabled="form.processing">Simpan pemeriksaan</button>
          <p v-for="(e, k) in form.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</p>
        </div>
      </form>
      <datalist id="nama-operator"><option v-for="n in namaPilihan" :key="n" :value="n" /></datalist>
    </section>

    <!-- ═══════════ daftar pemeriksaan ═══════════ -->
    <section :class="kartu" class="overflow-x-auto">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-[14px] font-bold text-cam-ink">Pemeriksaan shift tanggal {{ tanggal }}</h2>
        <p class="text-[11px] text-stone-400">Pemeriksaan ulang sesudah istirahat menggantikan pemeriksaan sebelumnya.</p>
      </div>
      <table class="mt-3 w-full text-[12px]">
        <thead class="text-left text-[10.5px] uppercase tracking-wide text-stone-400">
          <tr><th class="py-2 pr-3">Jam</th><th class="pr-3">Operator</th><th class="pr-3">Unit</th><th class="pr-3">Shift</th><th class="pr-3 text-right">Tidur 24/48</th><th class="pr-3 text-right">Terjaga</th><th class="pr-3 text-right">KSS</th><th class="pr-3 text-right">Skor</th><th class="pr-3">Hasil</th><th class="pr-3">Pemeriksa</th><th v-if="admin" /></tr>
        </thead>
        <tbody>
          <tr v-for="k in periksa" :key="k.id" class="border-t border-stone-100 align-top" :class="k.diganti ? 'opacity-50' : ''">
            <td class="py-2 pr-3 whitespace-nowrap">{{ k.jam }}</td>
            <td class="pr-3 font-bold">{{ k.nama }}<p v-if="k.diganti" class="text-[10.5px] font-normal text-stone-400">diganti pemeriksaan ulang</p></td>
            <td class="pr-3">{{ k.unit || '—' }}</td>
            <td class="pr-3">{{ k.shift }}</td>
            <td class="pr-3 text-right whitespace-nowrap">{{ angka(k.tidur24) }} / {{ angka(k.tidur48) }}</td>
            <td class="pr-3 text-right">{{ angka(k.terjaga) }}</td>
            <td class="pr-3 text-right">{{ k.kss }}</td>
            <td class="pr-3 text-right font-bold">{{ k.skor }}</td>
            <td class="pr-3">
              <span class="inline-block rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaHasil[k.hasil]">{{ k.hasilLabel }}</span>
              <span v-if="k.hasil !== 'tidak-layak' && !k.bolehOperasi" class="ml-1 inline-block rounded-full bg-red-600 text-white px-2 py-0.5 text-[10.5px] font-bold">SIMPER</span>
              <ul v-if="k.alasan.length" class="mt-1 text-[11px] text-stone-500 list-disc pl-4"><li v-for="x in k.alasan" :key="x">{{ x }}</li></ul>
              <p v-if="k.pengendalian.length" class="mt-1 text-[11px] text-amber-800">Pengendalian: {{ k.pengendalian.join('; ') }}</p>
              <p v-if="k.keputusan" class="mt-1 text-[11px] text-red-700 font-bold">{{ k.keputusan }}</p>
            </td>
            <td class="pr-3">{{ k.pemeriksa }}</td>
            <td v-if="admin"><button type="button" class="text-[11px] font-bold text-red-600" @click="hapusPeriksa(k)">Hapus</button></td>
          </tr>
          <tr v-if="!periksa.length"><td :colspan="admin ? 11 : 10" class="py-4 text-stone-400">Belum ada pemeriksaan pada shift tanggal ini.</td></tr>
        </tbody>
      </table>
      <div v-if="riwayat.length" class="mt-4 flex flex-wrap gap-2 text-[11px]">
        <span class="text-stone-400 font-bold">Tujuh hari terakhir:</span>
        <button v-for="r in riwayat" :key="r.tanggal" type="button" class="rounded-full border px-3 py-1"
                :class="r.tanggal === tanggal ? 'bg-cam-ink text-white border-transparent' : 'bg-white text-stone-600 border-stone-200'" @click="buka(r.tanggal)">
          {{ r.label }} · {{ r.n }}<template v-if="r.tidak"> · <b class="text-red-500">{{ r.tidak }} tidak layak</b></template>
        </button>
      </div>
    </section>

    <!-- ═══════════ kejadian kelelahan ═══════════ -->
    <section class="grid gap-5 lg:grid-cols-[2fr_3fr]">
      <article :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Catat kejadian kelelahan</h2>
        <p class="text-[11.5px] text-stone-500">Microsleep dari kamera kabin, unit keluar jalur, atau operator yang melapor mengantuk. Tindakan naik bila kejadiannya berulang.</p>
        <form class="mt-3 space-y-3" @submit.prevent="simpanLelah">
          <div class="grid gap-3 sm:grid-cols-2">
            <label class="text-[11px] font-bold text-stone-500">Operator<input v-model="lelah.nama" type="text" list="nama-operator" required maxlength="150" :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500">Unit
              <select v-model="lelah.angkut_alat_id" :class="masukan"><option value="">—</option><option v-for="u in alat" :key="u.id" :value="u.id">{{ u.kode }}</option></select>
            </label>
            <label class="text-[11px] font-bold text-stone-500">Waktu ({{ opsi.zona }})<input v-model="lelah.waktu" type="datetime-local" required :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500">Lokasi<input v-model="lelah.lokasi" type="text" maxlength="150" placeholder="Jalan angkut, km, atau front" :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500">Jenis
              <select v-model="lelah.jenis" :class="masukan"><option v-for="(t, k) in opsi.jenis" :key="k" :value="k">{{ t }}</option></select>
            </label>
            <label class="text-[11px] font-bold text-stone-500">Sumber laporan
              <select v-model="lelah.sumber" :class="masukan"><option v-for="(t, k) in opsi.sumber" :key="k" :value="k">{{ t }}</option></select>
            </label>
          </div>
          <fieldset class="rounded-xl border border-stone-100 p-3">
            <legend class="px-1 text-[11px] font-bold text-stone-500">Tindakan</legend>
            <label v-for="t in opsi.tindakan" :key="t.kode" class="flex items-start gap-2 py-0.5 text-[12px]" :class="t.tingkat < minimum.tingkat ? 'text-stone-300' : 'text-stone-700'">
              <input v-model="lelah.tindakan" type="radio" :value="t.kode" :disabled="t.tingkat < minimum.tingkat" class="mt-0.5 border-stone-300"> {{ t.teks }}
            </label>
            <p v-if="minimum.sebab" class="mt-1 text-[11px] text-amber-800">{{ minimum.sebab }}</p>
          </fieldset>
          <div class="grid gap-3 sm:grid-cols-2">
            <label class="text-[11px] font-bold text-stone-500">Pencatat<input v-model="lelah.pencatat" type="text" required maxlength="120" :class="masukan"></label>
            <label class="text-[11px] font-bold text-stone-500">Catatan<input v-model="lelah.catatan" type="text" :class="masukan"></label>
          </div>
          <button class="eq-btn-utama" :disabled="lelah.processing">Simpan kejadian</button>
          <p v-for="(e, k) in lelah.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</p>
        </form>
      </article>

      <article :class="kartu" class="overflow-x-auto">
        <h2 class="text-[14px] font-bold text-cam-ink">Kejadian 30 hari terakhir</h2>
        <table class="mt-3 w-full text-[12px]">
          <thead class="text-left text-[10.5px] uppercase tracking-wide text-stone-400"><tr><th class="py-2 pr-3">Waktu</th><th class="pr-3">Operator</th><th class="pr-3">Kejadian</th><th class="pr-3">Tindakan</th><th v-if="admin" /></tr></thead>
          <tbody>
            <tr v-for="k in kejadian" :key="k.id" class="border-t border-stone-100 align-top">
              <td class="py-2 pr-3 whitespace-nowrap">{{ k.waktu }}</td>
              <td class="pr-3"><b>{{ k.nama }}</b><p class="text-[11px] text-stone-500">{{ k.unit || '' }}{{ k.lokasi ? ` · ${k.lokasi}` : '' }}</p>
                <p v-if="k.periksa" class="text-[10.5px]" :class="k.periksa.hasil === 'layak' ? 'text-stone-400' : 'text-red-600 font-bold'">Pemeriksaan: {{ k.periksa.label }} (skor {{ k.periksa.skor }})</p></td>
              <td class="pr-3">{{ k.jenisLabel }}<p class="text-[10.5px] text-stone-400">{{ k.sumber }}</p></td>
              <td class="pr-3"><span class="inline-block rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="k.tingkat >= 3 ? 'bg-red-600 text-white' : k.tingkat === 2 ? 'bg-amber-100 text-amber-800' : 'bg-stone-100 text-stone-600'">{{ k.tindakanLabel }}</span></td>
              <td v-if="admin"><button type="button" class="text-[11px] font-bold text-red-600" @click="hapusLelah(k)">Hapus</button></td>
            </tr>
            <tr v-if="!kejadian.length"><td :colspan="admin ? 5 : 4" class="py-4 text-stone-400">Tidak ada kejadian kelelahan dalam 30 hari.</td></tr>
          </tbody>
        </table>
      </article>
    </section>

    <!-- ═══════════ grafik ═══════════ -->
    <section class="grid gap-5 lg:grid-cols-2">
      <article :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Kejadian per jam (30 hari)</h2>
        <p class="text-[11px] text-stone-500">Jam berlatar jingga adalah titik terendah irama tubuh: dini hari dan selepas makan siang.</p>
        <div class="mt-3 flex h-32 items-end gap-[3px]" role="img" :aria-label="`Kejadian kelelahan per jam, puncak ${maksJam}`">
          <div v-for="(n, j) in grafik.perJam" :key="j" class="flex-1 flex flex-col justify-end rounded-t" :class="jamRendah(j) ? 'bg-orange-50' : ''" :title="`${String(j).padStart(2, '0')}.00: ${n} kejadian`">
            <div class="rounded-t bg-red-500" :style="{ height: `${(n / maksJam) * 100}%`, minHeight: n ? '3px' : '0' }" />
          </div>
        </div>
        <div class="mt-1 flex justify-between text-[10px] text-stone-400"><span>00</span><span>06</span><span>12</span><span>18</span><span>23</span></div>
      </article>

      <article :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Tren 30 hari</h2>
        <p class="text-[11px] text-stone-500">Batang: pemeriksaan per hari (hijau layak, kuning dengan pengendalian, merah tidak layak). Titik: kejadian lelah.</p>
        <div class="mt-3 flex h-32 items-end gap-[3px]">
          <div v-for="t in grafik.tren" :key="t.tanggal" class="relative flex-1 flex flex-col justify-end" :title="`${t.tanggal}: ${t.periksa} diperiksa, ${t.pantau} pengendalian, ${t.tidak} tidak layak, ${t.kejadian} kejadian`">
            <div class="bg-red-500" :style="{ height: `${(t.tidak / maksTren) * 100}%` }" />
            <div class="bg-amber-400" :style="{ height: `${(t.pantau / maksTren) * 100}%` }" />
            <div class="rounded-t bg-emerald-400" :style="{ height: `${((t.periksa - t.pantau - t.tidak) / maksTren) * 100}%` }" />
            <span v-if="t.kejadian" class="absolute left-1/2 h-2 w-2 -translate-x-1/2 rounded-full bg-cam-ink" :style="{ bottom: `${(t.kejadian / maksTren) * 100}%` }" />
          </div>
        </div>
        <div class="mt-1 flex justify-between text-[10px] text-stone-400"><span>{{ grafik.tren[0]?.tanggal }}</span><span>{{ grafik.tren[grafik.tren.length - 1]?.tanggal }}</span></div>
      </article>

      <article :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Hasil pemeriksaan 30 hari</h2>
        <template v-if="totalHasil">
          <div class="mt-3 flex h-4 overflow-hidden rounded-full">
            <div class="bg-emerald-500" :style="{ width: `${persen(grafik.hasil.layak)}%` }" />
            <div class="bg-amber-400" :style="{ width: `${persen(grafik.hasil.pantau)}%` }" />
            <div class="bg-red-500" :style="{ width: `${persen(grafik.hasil.tidak)}%` }" />
          </div>
          <p class="mt-2 text-[11.5px] text-stone-600">Layak {{ grafik.hasil.layak }} ({{ persen(grafik.hasil.layak) }}%) · dengan pengendalian {{ grafik.hasil.pantau }} ({{ persen(grafik.hasil.pantau) }}%) · tidak layak {{ grafik.hasil.tidak }} ({{ persen(grafik.hasil.tidak) }}%)</p>
        </template>
        <p v-else class="mt-2 text-[12px] text-stone-400">Belum ada pemeriksaan dalam 30 hari.</p>
        <h3 class="mt-4 text-[12px] font-bold text-cam-ink">Tidur 24 jam rata-rata per shift</h3>
        <ul class="mt-2 space-y-1 text-[11.5px]">
          <li v-for="s in grafik.tidurShift" :key="s.shift" class="flex justify-between gap-2">
            <span>Shift {{ s.shift }} · {{ s.n }} pemeriksaan</span>
            <span><b :class="s.rata < opsi.ambang.tidur24 + 1 ? 'text-amber-700' : 'text-cam-ink'">{{ angka(s.rata) }} jam</b><template v-if="s.kurang"> · {{ s.kurang }} di bawah {{ opsi.ambang.tidur24 }} jam</template></span>
          </li>
          <li v-if="!grafik.tidurShift.length" class="text-stone-400">Belum ada data.</li>
        </ul>
      </article>

      <article :class="kartu">
        <h2 class="text-[14px] font-bold text-cam-ink">Operator dengan kejadian berulang</h2>
        <p class="text-[11px] text-stone-500">{{ opsi.ambang.berulang }} kejadian atau lebih dalam 30 hari.</p>
        <ul class="mt-3 divide-y divide-stone-100">
          <li v-for="b in grafik.berulang" :key="b.nama" class="py-2 flex justify-between gap-2 text-[12px]">
            <span><b>{{ b.nama }}</b><span class="block text-[11px] text-stone-400">Terakhir {{ b.terakhir }}</span></span>
            <span class="text-right"><b class="text-red-600">{{ b.n }} kejadian</b><span v-if="b.berat" class="block text-[11px] text-stone-500">{{ b.berat }} microsleep atau keluar jalur</span></span>
          </li>
          <li v-if="!grafik.berulang.length" class="py-2 text-[12px] text-stone-400">Tidak ada.</li>
        </ul>
        <h3 class="mt-4 text-[12px] font-bold text-cam-ink">Jenis kejadian</h3>
        <ul class="mt-2 space-y-1 text-[11.5px]">
          <li v-for="j in grafik.jenis" :key="j.teks" class="flex justify-between gap-2"><span>{{ j.teks }}</span><b>{{ j.n }}</b></li>
          <li v-if="!grafik.jenis.length" class="text-stone-400">Belum ada kejadian.</li>
        </ul>
      </article>
    </section>

    <details :class="kartu">
      <summary class="cursor-pointer text-[14px] font-bold text-cam-ink">Cara penilaian</summary>
      <div class="mt-3 grid gap-4 md:grid-cols-3 text-[12px] text-stone-600">
        <div>
          <h3 class="font-bold text-cam-ink">Skor kemungkinan lelah</h3>
          <p class="mt-1">Model tidur dan terjaga sebelumnya. Poin dihitung dari kekurangan tidur:</p>
          <ul class="mt-1 list-disc pl-4 space-y-0.5">
            <li>{{ opsi.ambang.poin24 }} poin per jam tidur di bawah {{ opsi.ambang.tidur24 }} jam dalam 24 jam terakhir;</li>
            <li>{{ opsi.ambang.poin48 }} poin per jam tidur di bawah {{ opsi.ambang.tidur48 }} jam dalam 48 jam terakhir;</li>
            <li>{{ opsi.ambang.poinTerjaga }} poin per jam terjaga pada akhir shift yang melebihi jam tidur 48 jam terakhir.</li>
          </ul>
          <p class="mt-1">Skor 0 layak, 1 sampai {{ opsi.ambang.skorPantauMaks }} dengan pengendalian, di atasnya tidak layak.</p>
        </div>
        <div>
          <h3 class="font-bold text-cam-ink">Skala kantuk Karolinska</h3>
          <ol class="mt-1 space-y-0.5"><li v-for="(t, n) in opsi.kss" :key="n"><b>{{ n }}</b> {{ t }}</li></ol>
          <p class="mt-1">KSS {{ opsi.ambang.kssPantau }} perlu pengendalian; {{ opsi.ambang.kssTidak }} ke atas tidak layak.</p>
        </div>
        <div>
          <h3 class="font-bold text-cam-ink">Tangga tindakan kejadian</h3>
          <ol class="mt-1 list-decimal pl-4 space-y-0.5"><li v-for="t in opsi.tindakan" :key="t.kode">{{ t.teks }}</li></ol>
          <p class="mt-1">Tiap kejadian lain dalam {{ opsi.ambang.jendelaUlang }} jam menaikkan satu tingkat; microsleep atau keluar jalur langsung naik satu tingkat. Operator yang dinyatakan tidak boleh mengoperasikan unit langsung dihentikan.</p>
          <p class="mt-2 text-[11px] text-stone-400">Ambang ini kebijakan bawaan aplikasi. Sesuaikan dengan prosedur manajemen kelelahan perusahaan Anda.</p>
        </div>
      </div>
    </details>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
