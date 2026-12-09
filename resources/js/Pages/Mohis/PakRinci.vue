<script setup lang="ts">
/*
  Satu kasus PAK — tujuh langkah diagnosis dalam satu halaman.

  Langkah 1–6 disimpan bersama (hak klinis + periksa). Langkah 7 —
  keputusan PAK, bukan PAK, atau rujukan — terpisah dan hanya untuk
  dokter (hak tinjau). Keputusan akhir butuh langkah 1–6 lengkap DAN
  tersimpan: perubahan yang belum disimpan tidak boleh ikut menjadi
  dasar keputusan, jadi tombolnya terkunci sampai perubahan disimpan.

  Hasil ukur pajanan (langkah 2) diambil dari register Surveilans untuk
  SEG/departemen pekerja, 36 bulan terakhir. Kasus menyimpan SALINAN
  hasil ukur yang dipilih — bila baris register kemudian diubah atau
  dihapus, dasar diagnosisnya tetap sama.
*/
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';
import { n, tgl } from '../../energi';
import { alamat, hariIni, kelasRasio, LABEL_KELAS, PITA_KELAS, tglJam, WARNA_KELAS } from './bantu';
import './mohis.css';

type Ukur = { id: number; tanggal: string | null; seg: string | null; departemen: string | null; lokasi: string | null; agen: string | null;
  nilai: number | null; satuan: string | null; nab: number | null; rasio: number | null };

const props = propHalaman();
const u = (jalur: string) => alamat(jalur, props.perusahaan);
const k = computed<any>(() => props.kasus ?? {});
const w = computed<any>(() => props.pekerja ?? null);
const kandidat = computed<Ukur[]>(() => props.kandidat ?? []);
const langkahLabel = computed<Record<string, string>>(() => props.langkahLabel ?? {});
const labelKeputusan = computed<Record<string, string>>(() => props.labelKeputusan ?? {});
const labelStatus = computed<Record<string, string>>(() => props.labelStatus ?? {});
const cukupOpsi = computed<Record<string, string>>(() => props.cukupOpsi ?? {});
const bolehUbah = computed(() => !!props.hak?.periksa && !!k.value.bisa_ubah);
const bolehTetap = computed(() => !!props.hak?.tinjau);
const { dialog, tanya, minta, batal, lanjut } = useDialog();

const PITA_STATUS: Record<string, string> = { draf: 'mh-abu', dirujuk: 'mh-biru', ditetapkan: 'mh-toska' };
const PITA_KEPUTUSAN: Record<string, string> = { CONFIRMED_PAK: 'mh-merah', NON_PAK: 'mh-hijau', REFERRED: 'mh-biru' };
const SINKRON: Record<string, { l: string; p: string }> = {
  terkirim: { l: 'Terkirim', p: 'mh-hijau' }, tertahan: { l: 'Tertahan', p: 'mh-emas' }, nonaktif: { l: 'Tidak dikirim', p: 'mh-abu' },
};
const PANDU: Record<number, string> = {
  1: 'Diagnosis klinis ditegakkan dari anamnesis, pemeriksaan fisik, dan penunjang.',
  2: 'Pajanan apa yang dialami di tempat kerja — hasil ukur lingkungan kerja dan uraian tugasnya.',
  3: 'Apakah agen tersebut dikenal dapat menimbulkan penyakit ini? Sebutkan bukti ilmiahnya.',
  4: 'Apakah besar dan lamanya pajanan cukup untuk menimbulkan penyakit ini?',
  5: 'Faktor individu yang berperan: riwayat penyakit, kerentanan, alat pelindung yang dipakai.',
  6: 'Pajanan serupa di luar pekerjaan: hobi, pekerjaan sampingan, lingkungan rumah.',
  7: 'Keputusan dokter: PAK, bukan PAK, atau rujukan ke spesialis okupasi.',
};

/* ── isian langkah 1–6 ── */
const f = reactive({ tanggal: '', diagnosis: '', icd10: '', kelompok: '', ukur: [] as number[], uraian: '', l3: '', l4: '', l5: '', l6: '', cukup: '' });
const awal = ref('');
function isiDariKasus() {
  const x = k.value;
  Object.assign(f, {
    tanggal: x.tanggal ?? hariIni(), diagnosis: x.diagnosis ?? '', icd10: x.icd10 ?? '', kelompok: x.kelompok ?? '',
    ukur: (x.pajanan?.ukur ?? []).map((m: Ukur) => m.id), uraian: x.pajanan?.uraian ?? '',
    l3: x.langkah?.['3'] ?? '', l4: x.langkah?.['4'] ?? '', l5: x.langkah?.['5'] ?? '', l6: x.langkah?.['6'] ?? '', cukup: x.pajanan_cukup ?? '',
  });
  awal.value = JSON.stringify(f);
}
isiDariKasus();
const berubah = computed(() => JSON.stringify(f) !== awal.value);

/** Status tiap langkah dari isian di layar (pratinjau); langkah 7 dari server. */
const selesai = computed<Record<number, boolean>>(() => ({
  1: !!f.diagnosis.trim(), 2: f.ukur.length > 0 || !!f.uraian.trim(),
  3: !!f.l3.trim(), 4: !!f.l4.trim(), 5: !!f.l5.trim(), 6: !!f.l6.trim(),
  7: k.value.status === 'ditetapkan' && !!k.value.keputusan,
}));
const jumlahSelesai = computed(() => [1, 2, 3, 4, 5, 6].filter(i => selesai.value[i]).length);

/* ── hasil ukur ── */
const ukurPeta = computed(() => new Map<number, Ukur>([...(k.value.pajanan?.ukur ?? []), ...kandidat.value].map((m: Ukur) => [m.id, m])));
const ukurTerpilih = computed(() => f.ukur.map(id => ukurPeta.value.get(id)).filter(Boolean) as Ukur[]);
const luarKandidat = computed(() => ukurTerpilih.value.filter(m => !kandidat.value.some(c => c.id === m.id)));
function alihUkur(id: number) {
  const i = f.ukur.indexOf(id);
  if (i >= 0) f.ukur.splice(i, 1);
  else if (f.ukur.length < 20) f.ukur.push(id);
}
/** Lebar batang rasio pada skala 0–200 % NAB. */
const lebarRasio = (r: number | null) => (r === null ? 0 : Math.min(r, 2) / 2 * 100);
const persenNab = (r: number | null) => (r === null ? '—' : `${n(r * 100, 0)} %`);
function teksUkur(m: Ukur): string {
  return `${m.agen ?? 'Agen ?'} · ${m.nilai === null ? '—' : n(m.nilai, m.nilai < 10 ? 2 : 1)} ${m.satuan ?? ''}`.trim();
}

/* ── simpan langkah 1–6 ── */
const galat = ref<Record<string, string>>({});
const sibuk = ref(false);
const ICD = /^[A-Z][0-9]{2}(\.[0-9A-Z]{1,4})?$/;
const icdSalah = computed(() => !!f.icd10.trim() && !ICD.test(f.icd10.trim().toUpperCase()));
const bolehSimpan = computed(() => bolehUbah.value && berubah.value && !sibuk.value && f.diagnosis.trim().length >= 3 && !!f.tanggal && !icdSalah.value);
const opsi = (selesaiFn?: () => void) => ({
  preserveScroll: true, preserveState: true,
  onStart: () => { sibuk.value = true; },
  onFinish: () => { sibuk.value = false; },
  onError: (e: Record<string, string>) => { galat.value = e; },
  onSuccess: () => { galat.value = {}; selesaiFn?.(); },
});
function simpan() {
  if (!bolehSimpan.value) return;
  router.put(u(`/mohis/pak/${k.value.id}`), {
    tanggal: f.tanggal, diagnosis: f.diagnosis.trim(), icd10: f.icd10.trim().toUpperCase() || null, kelompok: f.kelompok || null,
    pajanan_ukur: f.ukur, pajanan_uraian: f.uraian.trim() || null,
    langkah: { 3: f.l3.trim(), 4: f.l4.trim(), 5: f.l5.trim(), 6: f.l6.trim() },
    pajanan_cukup: f.cukup || null,
  }, opsi(isiDariKasus));
}
function urungkan() {
  isiDariKasus();
  galat.value = {};
}
const galatLangkah = (i: number) => galat.value[`langkah.${i}`];

/* ── langkah 7 ── */
const putusan = reactive({ keputusan: '', dasar: '' });
const syaratFinal = computed(() => !!k.value.lengkap && !berubah.value);
function bolehPilih(kp: string): boolean {
  if (kp === 'REFERRED') return k.value.status !== 'dirujuk';
  if (!syaratFinal.value) return false;
  if (kp === 'CONFIRMED_PAK') return k.value.pajanan_cukup !== 'tidak';

  return true;
}
function alasanTerkunci(kp: string): string | null {
  if (kp === 'REFERRED') return k.value.status === 'dirujuk' ? 'Kasus ini sudah dirujuk.' : null;
  if (berubah.value) return 'Simpan perubahan langkah 1–6 lebih dulu.';
  if (!k.value.lengkap) return `Langkah 1–6 belum lengkap (${Math.min(k.value.langkah_selesai ?? 0, 6)}/6).`;
  if (kp === 'CONFIRMED_PAK' && k.value.pajanan_cukup === 'tidak') return 'Langkah 4 menyatakan besarnya pajanan tidak cukup.';

  return null;
}
const bolehTetapkan = computed(() => !sibuk.value && !!putusan.keputusan && bolehPilih(putusan.keputusan) && putusan.dasar.trim().length >= 5);
async function tetapkan() {
  if (!bolehTetapkan.value) return;
  const label = labelKeputusan.value[putusan.keputusan] ?? putusan.keputusan;
  const ok = await tanya({
    judul: putusan.keputusan === 'REFERRED' ? 'Rujuk ke spesialis okupasi' : `Tetapkan: ${label}`,
    pesan: `${k.value.nomor} · ${w.value?.nama ?? ''}. Nama Anda tercatat sebagai penetap dan register PAK OHSEC Statistik diperbarui.`
      + (putusan.keputusan === 'REFERRED' ? ' Keputusan akhir tetap dapat ditetapkan sesudah hasil rujukan keluar.' : ' Sesudah ditetapkan, kasus hanya dapat diubah dengan dibuka kembali.'),
    labelAksi: putusan.keputusan === 'REFERRED' ? 'Rujuk' : 'Tetapkan',
  });
  if (!ok) return;
  router.post(u(`/mohis/pak/${k.value.id}/tetapkan`), { keputusan: putusan.keputusan, dasar: putusan.dasar.trim() },
    opsi(() => { Object.assign(putusan, { keputusan: '', dasar: '' }); isiDariKasus(); }));
}
async function bukaKembali() {
  const alasan = await minta({
    judul: `Buka kembali ${k.value.nomor}`,
    pesan: 'Kasus kembali menjadi draf dan register OHSEC Statistik turun ke dugaan. Alasannya tercatat di jejak audit.',
    label: 'Alasan membuka kembali', jenis: 'panjang', min: 5, labelAksi: 'Buka kembali', nada: 'bahaya',
  });
  if (alasan === null) return;
  router.post(u(`/mohis/pak/${k.value.id}/buka`), { alasan: alasan.trim() }, opsi(isiDariKasus));
}
function kirimUlang() {
  router.post(u(`/mohis/pak/${k.value.id}/sinkron`), {}, opsi());
}
const bolehKirimUlang = computed(() => !!props.bolehKirim && k.value.sinkron !== 'terkirim' && !(k.value.status === 'draf' && !k.value.sinkron));

const lompat = (i: number) => document.getElementById(`langkah-${i}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
</script>

<template>
  <Head :title="`MOHIS — ${k.nomor ?? 'Kasus PAK'}`" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-end justify-between gap-3">
      <div class="min-w-0">
        <Link :href="u('/mohis/pak')" class="mh-tautan text-[11.5px] inline-flex items-center gap-1"><Ikon nama="arrow-left" :ukuran="13" />Diagnosis PAK</Link>
        <h1 class="text-[22px] font-black text-cam-ink leading-tight mt-1 flex flex-wrap items-center gap-2">
          <span class="mh-kode">{{ k.nomor }}</span>
          <span class="mh-pita" :class="PITA_STATUS[k.status] ?? 'mh-abu'">{{ labelStatus[k.status] ?? k.status }}</span>
          <span v-if="k.keputusan" class="mh-pita" :class="PITA_KEPUTUSAN[k.keputusan] ?? 'mh-abu'">{{ labelKeputusan[k.keputusan] ?? k.keputusan }}</span>
        </h1>
        <p v-if="w" class="text-[12px] text-stone-600 mt-1 flex flex-wrap items-center gap-x-2">
          <Link :href="u(`/mohis/pekerja/${w.id}?tujuan=pak`)" class="mh-sasaran font-extrabold text-cam-ink hover:underline">{{ w.nama }}</Link>
          <span class="mh-kode">{{ w.kode }}</span>
          <span>· {{ w.departemen ?? '—' }}<template v-if="w.jabatan"> · {{ w.jabatan }}</template></span>
          <span v-if="w.seg">· SEG {{ w.seg }}</span>
          <span v-if="w.mulai_kerja" class="text-stone-500">· bekerja sejak {{ tgl(w.mulai_kerja) }}</span>
        </p>
      </div>
      <div class="pr-progres" role="img" :aria-label="`${jumlahSelesai} dari 6 langkah pemeriksaan terisi`">
        <span class="text-[11px] font-bold text-stone-500">Langkah 1–6</span>
        <b class="num">{{ jumlahSelesai }}<small>/6</small></b>
      </div>
    </section>

    <section class="grid gap-4 xl:grid-cols-[230px_minmax(0,1fr)] items-start">
      <!-- penunjuk langkah -->
      <nav class="pr-nav xl:sticky xl:top-4" aria-label="Tujuh langkah diagnosis PAK">
        <ol>
          <li v-for="i in 7" :key="i">
            <button type="button" :class="{ selesai: selesai[i] }" @click="lompat(i)">
              <span class="pr-no">
                <Ikon v-if="selesai[i]" nama="check" :ukuran="13" />
                <template v-else>{{ i }}</template>
              </span>
              <span class="min-w-0">
                <b>{{ langkahLabel[i] }}</b>
                <small>{{ selesai[i] ? 'Terisi' : (i === 7 ? (k.status === 'dirujuk' ? 'Dirujuk' : 'Menunggu dokter') : 'Belum diisi') }}</small>
              </span>
            </button>
          </li>
        </ol>
        <p v-if="berubah" class="mh-catatan peringatan mt-3 text-[11.5px]">Ada perubahan yang belum disimpan.</p>
      </nav>

      <div class="space-y-4 min-w-0">
        <p v-if="!k.bisa_ubah" class="mh-catatan kunci">
          Kasus sudah ditetapkan — langkah 1–6 terkunci.<template v-if="bolehTetap"> Buka kembali kasus di langkah 7 bila perlu diubah.</template>
        </p>
        <p v-else-if="!props.hak?.periksa" class="mh-catatan kunci">Anda dapat membaca kasus ini; pengisian langkah 1–6 butuh hak pemeriksaan.</p>

        <form class="space-y-4" novalidate @submit.prevent="simpan">
          <!-- 1 -->
          <Kartu :id="'langkah-1'" class="pr-langkah" :judul="`1 · ${langkahLabel[1]}`" :ket="PANDU[1]" ikon="stethoscope" warna="toska">
            <div class="grid gap-3 md:grid-cols-[160px_minmax(0,1fr)]">
              <label class="mh-label">Tanggal kasus
                <input v-model="f.tanggal" type="date" class="mh-isian" :class="{ salah: galat.tanggal }" :max="hariIni()" min="1990-01-01" :disabled="!bolehUbah">
                <span v-if="galat.tanggal" class="mh-galat">{{ galat.tanggal }}</span>
              </label>
              <label class="mh-label">Diagnosis klinis
                <textarea v-model="f.diagnosis" rows="2" maxlength="2000" class="mh-isian" :class="{ salah: galat.diagnosis }" :disabled="!bolehUbah" />
                <span v-if="galat.diagnosis" class="mh-galat">{{ galat.diagnosis }}</span>
              </label>
              <label class="mh-label">ICD-10
                <input v-model="f.icd10" type="text" maxlength="10" class="mh-isian mh-kode uppercase" :class="{ salah: galat.icd10 || icdSalah }" placeholder="H83.3" autocomplete="off" :disabled="!bolehUbah">
                <span v-if="galat.icd10" class="mh-galat">{{ galat.icd10 }}</span>
                <span v-else-if="icdSalah" class="mh-galat">Contoh bentuk benar: H83.3</span>
              </label>
              <label class="mh-label">Kelompok PAK
                <select v-model="f.kelompok" class="mh-isian" :class="{ salah: galat.kelompok }" :disabled="!bolehUbah">
                  <option value="">Belum dipilih</option>
                  <option v-for="x in props.kelompokOpsi ?? []" :key="x" :value="x">{{ x }}</option>
                </select>
                <span v-if="galat.kelompok" class="mh-galat">{{ galat.kelompok }}</span>
              </label>
            </div>
          </Kartu>

          <!-- 2 -->
          <Kartu :id="'langkah-2'" class="pr-langkah" :judul="`2 · ${langkahLabel[2]}`" :ket="PANDU[2]" ikon="waves" warna="biru">
            <p class="text-[11.5px] font-extrabold text-stone-600 mb-2">
              Hasil ukur SEG/departemen pekerja, 36 bulan terakhir
              <span class="font-bold text-stone-500">· {{ f.ukur.length }}/20 dipilih</span>
            </p>
            <div v-if="kandidat.length" class="overflow-x-auto">
              <table class="mh-tabel pr-ukur">
                <thead>
                  <tr>
                    <th scope="col"><span class="sr-only">Pilih</span></th>
                    <th scope="col">Tanggal</th>
                    <th scope="col">Agen &amp; hasil</th>
                    <th scope="col">SEG · lokasi</th>
                    <th scope="col">Terhadap NAB</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="m in kandidat" :key="m.id" :class="{ pilih: f.ukur.includes(m.id) }">
                    <td>
                      <input type="checkbox" class="pr-cek" :checked="f.ukur.includes(m.id)" :disabled="!bolehUbah || (!f.ukur.includes(m.id) && f.ukur.length >= 20)"
                             :aria-label="`Pilih ${teksUkur(m)} tanggal ${tgl(m.tanggal)}`" @change="alihUkur(m.id)">
                    </td>
                    <td class="num whitespace-nowrap">{{ tgl(m.tanggal) }}</td>
                    <td><b class="text-cam-ink">{{ m.agen ?? '—' }}</b><span class="block text-[11px] text-stone-500 num">{{ m.nilai === null ? '—' : n(m.nilai, m.nilai < 10 ? 2 : 1) }} {{ m.satuan ?? '' }}<template v-if="m.nab !== null"> · NAB {{ n(m.nab, m.nab < 10 ? 2 : 1) }}</template></span></td>
                    <td class="text-[12px]">{{ m.seg ?? '—' }}<span class="block text-[11px] text-stone-500">{{ m.lokasi ?? m.departemen ?? '—' }}</span></td>
                    <td class="min-w-[170px]">
                      <span class="pr-rasio" role="img" :aria-label="`${persenNab(m.rasio)} dari NAB`">
                        <i :style="{ width: lebarRasio(m.rasio) + '%', background: kelasRasio(m.rasio) ? WARNA_KELAS[kelasRasio(m.rasio)!] : '#A8A29E' }" />
                        <em class="pr-50" /><em class="pr-100" />
                      </span>
                      <span class="flex items-center gap-1.5 mt-1">
                        <b class="num text-[12px] text-cam-ink">{{ persenNab(m.rasio) }}</b>
                        <span v-if="kelasRasio(m.rasio)" class="mh-pita polos" :class="PITA_KELAS[kelasRasio(m.rasio)!]">{{ LABEL_KELAS[kelasRasio(m.rasio)!] }}</span>
                      </span>
                    </td>
                  </tr>
                </tbody>
              </table>
              <p class="mh-petunjuk mt-1">Skala batang 0–200 % NAB; garis tipis = action level 50 % dan NAB 100 %.</p>
            </div>
            <p v-else class="mh-kosong">Tidak ada hasil ukur untuk SEG atau departemen pekerja ini dalam 36 bulan terakhir.</p>

            <div v-if="luarKandidat.length" class="mt-3">
              <p class="text-[11.5px] font-extrabold text-stone-600 mb-1">Hasil ukur tersimpan di luar daftar di atas</p>
              <ul class="pr-luar">
                <li v-for="m in luarKandidat" :key="m.id">
                  <span>{{ tgl(m.tanggal) }} · {{ teksUkur(m) }}<template v-if="m.rasio !== null"> · {{ persenNab(m.rasio) }} NAB</template></span>
                  <button v-if="bolehUbah" type="button" class="eq-btn-mini bahaya" @click="alihUkur(m.id)">Lepas</button>
                </li>
              </ul>
            </div>
            <span v-if="galat.pajanan_ukur" class="mh-galat block mt-2">{{ galat.pajanan_ukur }}</span>

            <label class="mh-label mt-3">Uraian pajanan
              <textarea v-model="f.uraian" rows="2" maxlength="1000" class="mh-isian" :class="{ salah: galat.pajanan_uraian }" :disabled="!bolehUbah"
                        placeholder="Mis. operator crusher 9 tahun, 10 jam/hari, sumbat telinga dipakai tidak konsisten" />
              <span v-if="galat.pajanan_uraian" class="mh-galat">{{ galat.pajanan_uraian }}</span>
            </label>
          </Kartu>

          <!-- 3, 5, 6 dan 4 -->
          <Kartu :id="'langkah-3'" class="pr-langkah" :judul="`3 · ${langkahLabel[3]}`" :ket="PANDU[3]" ikon="book-check" warna="ungu">
            <textarea v-model="f.l3" rows="3" maxlength="2000" class="mh-isian" :class="{ salah: galatLangkah(3) }" :disabled="!bolehUbah" :aria-label="langkahLabel[3]" />
            <span v-if="galatLangkah(3)" class="mh-galat">{{ galatLangkah(3) }}</span>
          </Kartu>

          <Kartu :id="'langkah-4'" class="pr-langkah" :judul="`4 · ${langkahLabel[4]}`" :ket="PANDU[4]" ikon="scale" warna="amber">
            <fieldset class="mb-3">
              <legend class="mh-label mb-1.5">Penilaian besarnya pajanan</legend>
              <div class="flex flex-wrap gap-2">
                <label v-for="(l, kc) in cukupOpsi" :key="kc" class="pr-opsi" :class="{ aktif: f.cukup === kc, mati: !bolehUbah }">
                  <input v-model="f.cukup" type="radio" name="cukup" :value="kc" class="sr-only" :disabled="!bolehUbah">{{ l }}
                </label>
                <button v-if="f.cukup && bolehUbah" type="button" class="eq-btn-mini" @click="f.cukup = ''">Kosongkan</button>
              </div>
              <span v-if="galat.pajanan_cukup" class="mh-galat">{{ galat.pajanan_cukup }}</span>
              <p v-if="f.cukup === 'tidak'" class="mh-catatan peringatan mt-2">Dengan penilaian "tidak cukup", kasus tidak dapat ditetapkan sebagai PAK.</p>
            </fieldset>
            <textarea v-model="f.l4" rows="3" maxlength="2000" class="mh-isian" :class="{ salah: galatLangkah(4) }" :disabled="!bolehUbah" :aria-label="langkahLabel[4]"
                      placeholder="Mis. LAeq 8 jam 94 dBA selama 9 tahun; melampaui NAB 85 dBA" />
            <span v-if="galatLangkah(4)" class="mh-galat">{{ galatLangkah(4) }}</span>
          </Kartu>

          <Kartu :id="'langkah-5'" class="pr-langkah" :judul="`5 · ${langkahLabel[5]}`" :ket="PANDU[5]" ikon="user-check" warna="hijau">
            <textarea v-model="f.l5" rows="3" maxlength="2000" class="mh-isian" :class="{ salah: galatLangkah(5) }" :disabled="!bolehUbah" :aria-label="langkahLabel[5]" />
            <span v-if="galatLangkah(5)" class="mh-galat">{{ galatLangkah(5) }}</span>
          </Kartu>

          <Kartu :id="'langkah-6'" class="pr-langkah" :judul="`6 · ${langkahLabel[6]}`" :ket="PANDU[6]" ikon="activity" warna="langit">
            <textarea v-model="f.l6" rows="3" maxlength="2000" class="mh-isian" :class="{ salah: galatLangkah(6) }" :disabled="!bolehUbah" :aria-label="langkahLabel[6]" />
            <span v-if="galatLangkah(6)" class="mh-galat">{{ galatLangkah(6) }}</span>
          </Kartu>

          <div v-if="bolehUbah" class="pr-simpan" :class="{ aktif: berubah }">
            <p class="text-[12px] font-bold text-stone-600">
              <template v-if="berubah">Perubahan belum disimpan.</template>
              <template v-else>Semua perubahan tersimpan.</template>
            </p>
            <div class="flex flex-wrap gap-2">
              <button type="button" class="eq-btn-lain" :disabled="!berubah || sibuk" @click="urungkan">Urungkan</button>
              <button type="submit" class="eq-btn-utama" :disabled="!bolehSimpan">{{ sibuk ? 'Menyimpan…' : 'Simpan langkah 1–6' }}</button>
            </div>
          </div>
        </form>

        <!-- 7 -->
        <Kartu :id="'langkah-7'" class="pr-langkah" :judul="`7 · ${langkahLabel[7]}`" :ket="PANDU[7]" ikon="gavel" warna="merah">
          <div v-if="k.status === 'ditetapkan'" class="space-y-3">
            <div class="pr-putus">
              <span class="mh-pita" :class="PITA_KEPUTUSAN[k.keputusan] ?? 'mh-abu'">{{ labelKeputusan[k.keputusan] ?? k.keputusan }}</span>
              <p class="text-[12px] text-stone-600 mt-1.5">Ditetapkan {{ k.penetap ?? '—' }} · {{ tglJam(k.ditetapkan_pada) }}</p>
              <p class="mt-2 text-[12.5px] text-cam-ink whitespace-pre-line">{{ k.langkah?.['7'] || '—' }}</p>
            </div>
            <button v-if="bolehTetap" type="button" class="eq-btn-lain" :disabled="sibuk" @click="bukaKembali">Buka kembali kasus</button>
          </div>

          <template v-else>
            <div v-if="k.status === 'dirujuk'" class="pr-putus mb-3">
              <span class="mh-pita mh-biru">{{ labelKeputusan.REFERRED }}</span>
              <p class="text-[12px] text-stone-600 mt-1.5">{{ k.penetap ?? '—' }} · {{ tglJam(k.ditetapkan_pada) }}</p>
              <p class="mt-2 text-[12.5px] text-cam-ink whitespace-pre-line">{{ k.langkah?.['7'] || '—' }}</p>
              <p class="mh-petunjuk mt-2">Tetapkan keputusan akhir sesudah hasil rujukan keluar.</p>
            </div>

            <form v-if="bolehTetap" class="space-y-3" novalidate @submit.prevent="tetapkan">
              <fieldset>
                <legend class="mh-label mb-1.5">Keputusan</legend>
                <div class="grid gap-2 md:grid-cols-3">
                  <label v-for="(l, kp) in labelKeputusan" :key="kp" class="pr-kartu-putus" :class="{ aktif: putusan.keputusan === kp, mati: !bolehPilih(String(kp)) }">
                    <input v-model="putusan.keputusan" type="radio" name="keputusan" :value="kp" class="sr-only" :disabled="!bolehPilih(String(kp))">
                    <span class="mh-pita polos w-fit" :class="PITA_KEPUTUSAN[kp] ?? 'mh-abu'">{{ l }}</span>
                    <small v-if="alasanTerkunci(String(kp))">{{ alasanTerkunci(String(kp)) }}</small>
                    <small v-else-if="kp === 'REFERRED'">Boleh kapan saja sesudah diagnosis klinis.</small>
                    <small v-else>Langkah 1–6 lengkap.</small>
                  </label>
                </div>
                <span v-if="galat.keputusan" class="mh-galat">{{ galat.keputusan }}</span>
              </fieldset>
              <label class="mh-label">Dasar keputusan
                <textarea v-model="putusan.dasar" rows="3" minlength="5" maxlength="2000" class="mh-isian" :class="{ salah: galat.dasar }"
                          placeholder="Ringkas bukti dari langkah 1–6 yang menjadi dasar keputusan" />
                <span class="mh-petunjuk">{{ putusan.dasar.trim().length }}/2000 · minimal 5 karakter</span>
                <span v-if="galat.dasar" class="mh-galat">{{ galat.dasar }}</span>
              </label>
              <div class="flex justify-end">
                <button type="submit" class="eq-btn-utama" :disabled="!bolehTetapkan">{{ putusan.keputusan === 'REFERRED' ? 'Rujuk' : 'Tetapkan keputusan' }}</button>
              </div>
            </form>
            <p v-else class="mh-catatan kunci">Keputusan langkah 7 hanya oleh dokter (hak tinjau).</p>
          </template>
        </Kartu>

        <Kartu judul="OHSEC Statistik" ket="Register PAK perusahaan — dasar FR PAK." ikon="database" warna="biru">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
              <span v-if="k.sinkron" class="mh-pita polos" :class="SINKRON[k.sinkron]?.p ?? 'mh-abu'">{{ SINKRON[k.sinkron]?.l ?? k.sinkron }}</span>
              <span v-else class="mh-pita polos mh-abu">Belum dikirim</span>
              <p class="text-[12px] text-stone-600 mt-1.5">{{ k.sinkron_pesan || (k.status === 'draf' ? 'Kasus draf dikirim sesudah ditetapkan atau dirujuk.' : '—') }}</p>
            </div>
            <button v-if="bolehKirimUlang" type="button" class="eq-btn-mini" :disabled="sibuk" @click="kirimUlang">Kirim ulang</button>
          </div>
        </Kartu>
      </div>
    </section>

    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>

<style scoped>
.pr-progres { display: flex; flex-direction: column; align-items: flex-end; }
.pr-progres b { font-size: 28px; font-weight: 900; color: #10262E; line-height: 1; }
.pr-progres small { font-size: 14px; color: #78716C; font-weight: 800; }
.pr-nav { background: #fff; border: 1px solid #ECEBE9; border-radius: 16px; padding: 10px; }
.pr-nav ol { display: grid; gap: 2px; }
.pr-nav button { width: 100%; display: flex; align-items: center; gap: 10px; padding: 7px 8px; border-radius: 10px; text-align: left; min-height: 44px; }
.pr-nav button:hover, .pr-nav button:focus-visible { background: #F3FAF9; outline: none; }
.pr-nav b { display: block; font-size: 12px; font-weight: 800; color: #10262E; line-height: 1.25; }
.pr-nav small { display: block; font-size: 10.5px; color: #8A847F; }
.pr-no { width: 26px; height: 26px; border-radius: 99px; display: grid; place-items: center; flex: none; font-size: 12px; font-weight: 900; color: #57534E; background: #F1F0EE; border: 1.5px solid #D6D3D1; }
.selesai .pr-no { background: #13806B; border-color: #13806B; color: #fff; }
.pr-langkah { scroll-margin-top: 84px; }
.pr-ukur td { vertical-align: top; }
.pr-ukur tr.pilih td { background: #F3FAF9; }
.pr-cek { width: 18px; height: 18px; margin: 3px; accent-color: #0C6670; }
.pr-rasio { position: relative; display: block; height: 10px; border-radius: 99px; background: #F1F0EE; overflow: hidden; }
.pr-rasio i { position: absolute; left: 0; top: 0; bottom: 0; border-radius: 99px; }
.pr-rasio em { position: absolute; top: 0; bottom: 0; width: 1.5px; background: #44403C; opacity: .55; }
.pr-50 { left: 25%; }
.pr-100 { left: 50%; }
.pr-luar { display: grid; gap: 4px; font-size: 12px; }
.pr-luar li { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 6px 10px; border: 1px dashed #D6D3D1; border-radius: 10px; }
.pr-opsi { display: inline-flex; align-items: center; padding: 6px 12px; border-radius: 10px; border: 1px solid #E7E5E4; font-size: 12px; font-weight: 700; color: #44403C; cursor: pointer; min-height: 32px; }
.pr-opsi.aktif { border-color: #0C6670; background: #E3F3F1; color: #0C5F66; box-shadow: inset 0 0 0 1px #0C6670; }
.pr-opsi.mati { cursor: default; opacity: .7; }
.pr-opsi:focus-within { outline: 2px solid #0C6670; outline-offset: 2px; }
.pr-simpan { position: sticky; bottom: 12px; z-index: 20; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 16px; border-radius: 16px; background: #fff; border: 1px solid #E7E5E4; box-shadow: 0 10px 30px -18px rgba(16, 38, 46, .5); }
.pr-simpan.aktif { border-color: #D97706; }
.pr-putus { padding: 12px 14px; border-radius: 13px; background: #FAFAF9; border: 1px solid #ECEBE9; }
.pr-kartu-putus { display: flex; flex-direction: column; gap: 6px; padding: 10px 12px; border-radius: 12px; border: 1px solid #E7E5E4; cursor: pointer; min-height: 64px; }
.pr-kartu-putus small { font-size: 11px; color: #78716C; }
.pr-kartu-putus.aktif { border-color: #0C6670; box-shadow: inset 0 0 0 1px #0C6670; background: #F3FAF9; }
.pr-kartu-putus.mati { cursor: not-allowed; opacity: .6; }
.pr-kartu-putus:focus-within { outline: 2px solid #0C6670; outline-offset: 2px; }

:root[data-tema="gelap"] .pr-progres b { color: #E8EDEF; }
:root[data-tema="gelap"] .pr-progres small { color: #93A3AA; }
:root[data-tema="gelap"] .pr-nav { background: #141F23; border-color: #26363C; }
:root[data-tema="gelap"] .pr-nav button:hover, :root[data-tema="gelap"] .pr-nav button:focus-visible { background: #1A2A2E; }
:root[data-tema="gelap"] .pr-nav b { color: #E8EDEF; }
:root[data-tema="gelap"] .pr-nav small { color: #93A3AA; }
:root[data-tema="gelap"] .pr-no { background: #1F2B30; border-color: #3A4A50; color: #C8D3D7; }
:root[data-tema="gelap"] .selesai .pr-no { background: #1F9A82; border-color: #1F9A82; color: #fff; }
:root[data-tema="gelap"] .pr-ukur tr.pilih td { background: #132428; }
:root[data-tema="gelap"] .pr-rasio { background: #1F2B30; }
:root[data-tema="gelap"] .pr-rasio em { background: #C8D3D7; }
:root[data-tema="gelap"] .pr-luar li { border-color: #3A4A50; }
:root[data-tema="gelap"] .pr-opsi { border-color: #2E3F45; color: #C8D3D7; }
:root[data-tema="gelap"] .pr-opsi.aktif { background: #10282B; border-color: #5FC4B4; color: #8DE0D2; box-shadow: inset 0 0 0 1px #5FC4B4; }
:root[data-tema="gelap"] .pr-simpan { background: #141F23; border-color: #26363C; }
:root[data-tema="gelap"] .pr-simpan.aktif { border-color: #D97706; }
:root[data-tema="gelap"] .pr-putus { background: #172327; border-color: #26363C; }
:root[data-tema="gelap"] .pr-kartu-putus { border-color: #2E3F45; }
:root[data-tema="gelap"] .pr-kartu-putus small { color: #93A3AA; }
:root[data-tema="gelap"] .pr-kartu-putus.aktif { background: #10282B; border-color: #5FC4B4; box-shadow: inset 0 0 0 1px #5FC4B4; }
</style>
