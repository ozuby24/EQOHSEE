<script setup lang="ts">
/*
  Periode & laporan MINERS.

  Bulan yang berakhir melewati tiga keadaan: terbuka → kunci LUNAK
  (rekonsiliasi; hanya HSE yang masih boleh menyunting) → kunci KERAS
  (disahkan KTT/PJO; angka FR/SR dan indikator kesehatan dibekukan
  sebagai potret). Membuka kunci keras hanya lewat berita acara revisi
  yang disetujui KTT, dan setiap langkahnya masuk jejak audit di bawah.
*/
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';
import { n } from '../../energi';
import { alamat, namaBulan } from './bantu';
import './statistik.css';

const props = propHalaman();
const app = computed(() => props.aplikasi);
const izin = computed(() => props.izin ?? {});
const { dialog, tanya, minta, batal, lanjut } = useDialog();
const u = (jalur: string) => alamat(jalur, props.perusahaan);
const opsi = { preserveScroll: true, preserveState: true };

const KUNCI: Record<string, { label: string; kelas: string }> = {
  terbuka: { label: 'Terbuka', kelas: 'st-abu' }, lunak: { label: 'Kunci lunak', kelas: 'st-emas' }, keras: { label: 'Kunci keras', kelas: 'st-merah' },
};
const STATUS: Record<string, string> = { menunggu: 'st-biru', disetujui: 'st-hijau', ditolak: 'st-merah' };

function keTahun(t: number) {
  const q = Object.fromEntries(new URLSearchParams(window.location.search));
  router.get(window.location.pathname, { ...q, bulan: `${t}-12` }, { preserveScroll: true });
}
const tahunIni = new Date().getFullYear();

/* ── kunci ── */
async function kunci(b: any, tingkat: 'terbuka' | 'lunak' | 'keras') {
  const judul = { terbuka: `Buka kunci ${namaBulan(b.bulan)}`, lunak: `Kunci lunak ${namaBulan(b.bulan)}`, keras: `Kunci keras ${namaBulan(b.bulan)}` }[tingkat];
  const pesan = {
    terbuka: 'Semua pengguna dengan hak ubah dapat kembali menyunting data bertanggal bulan ini.',
    lunak: 'Rekonsiliasi: hanya HSE yang masih dapat menyunting data bertanggal bulan ini.',
    keras: 'Angka FR/SR dan indikator kesehatan dibekukan sebagai potret. Membukanya kembali hanya lewat berita acara revisi.',
  }[tingkat];
  if (!await tanya({ judul, pesan, labelAksi: tingkat === 'terbuka' ? 'Buka' : 'Kunci', nada: tingkat === 'keras' ? 'bahaya' : 'utama' })) return;
  router.post(u(`/statistik/periode/${b.bulan}/kunci`), { tingkat }, opsi);
}

/* ── laporan: pengesahan & nomor bukti ── */
async function sahkan(jenis: 'bulanan' | 'triwulan', periode: string, label: string) {
  const pesan = jenis === 'bulanan'
    ? 'Pengesahan KTT/PJO sekaligus mengunci keras bulan ini beserta potret angkanya. Perubahan setelahnya hanya lewat berita acara revisi.'
    : 'Pengesahan KTT/PJO atas laporan triwulan ini tercatat atas nama Anda.';
  const catatan = await minta({ judul: `Sahkan laporan ${label}`, pesan, label: 'Catatan pengesahan (boleh kosong)', jenis: 'panjang', wajib: false, labelAksi: 'Sahkan' });
  if (catatan === null) return;
  router.post(u('/statistik/laporan'), { jenis, periode, aksi: 'sahkan', catatan: catatan || null }, opsi);
}
async function bukti(jenis: 'bulanan' | 'triwulan', periode: string, label: string, lama: string | null) {
  const no = await minta({ judul: `Nomor bukti lapor ${label}`, pesan: 'Nomor tanda terima dari aplikasi MINERS setelah laporan dikirim.', label: 'Nomor bukti', jenis: 'teks', nilai: lama ?? '', wajib: true, labelAksi: 'Simpan' });
  if (no === null) return;
  router.post(u('/statistik/laporan'), { jenis, periode, aksi: 'bukti', no_bukti: no }, opsi);
}

/* ── berita acara revisi ── */
async function mintaBuka(b: any) {
  const alasan = await minta({ judul: `Berita acara revisi ${namaBulan(b.bulan)}`, pesan: 'Bila disetujui KTT, periode kembali ke kunci lunak untuk diperbaiki, lalu dikunci keras dan disahkan lagi.', label: 'Alasan revisi', jenis: 'panjang', wajib: true, min: 20, labelAksi: 'Ajukan' });
  if (alasan === null) return;
  router.post(u(`/statistik/periode/${b.bulan}/buka`), { alasan }, opsi);
}
async function putus(r: any, aksi: 'setujui' | 'tolak') {
  if (aksi === 'tolak') {
    const catatan = await minta({ judul: `Tolak revisi ${namaBulan(r.bulan)}`, label: 'Alasan penolakan', jenis: 'panjang', wajib: true, labelAksi: 'Tolak', nada: 'bahaya' });
    if (catatan === null) return;
    router.post(u(`/statistik/periode/buka/${r.id}`), { aksi, catatan }, opsi);
    return;
  }
  const catatan = await minta({ judul: `Setujui revisi ${namaBulan(r.bulan)}`, pesan: `Alasan: ${r.alasan}`, label: 'Catatan (boleh kosong)', jenis: 'panjang', wajib: false, labelAksi: 'Setujui' });
  if (catatan === null) return;
  router.post(u(`/statistik/periode/buka/${r.id}`), { aksi, catatan: catatan || null }, opsi);
}

const minersUrl = (bulan: string) => alamat(`/statistik/miners/${bulan}`, props.perusahaan);
const ringkasJejak = (v: unknown) => (v && typeof v === 'object' ? Object.entries(v as Record<string, unknown>).map(([k, x]) => `${k}: ${x ?? '—'}`).join(', ') : '');
const OBJEK: Record<string, string> = { periode: 'Periode', buka_kunci: 'Revisi', laporan: 'Laporan', manpower: 'Jam kerja', kejadian: 'Kejadian', korban: 'Korban', spell: 'Spell', absen: 'Absensi', pak: 'PAK', kaptk: 'KAPTK' };
</script>

<template>
  <Head title="Periode & Laporan · OHSEC Statistik" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Compliance" aktif="_periode" :tambahan="props.halaman?.Compliance ?? []" />
      <div class="flex flex-wrap items-center gap-3">
        <div class="st-tab" role="group" aria-label="Tahun">
          <button type="button" aria-label="Tahun sebelumnya" @click="keTahun(props.tahun - 1)">‹</button>
          <button type="button" class="aktif num">{{ props.tahun }}</button>
          <button type="button" aria-label="Tahun berikutnya" :disabled="props.tahun >= tahunIni" @click="keTahun(props.tahun + 1)">›</button>
        </div>
        <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
      </div>
    </section>

    <p v-if="!props.bolehUnduh" class="st-catatan peringatan">Pilih satu perusahaan untuk mengunduh bundel MINERS — laporan selalu milik satu pemegang izin.</p>

    <Kartu judul="Periode bulanan" :ket="`Tahun ${props.tahun} — laporan bulanan paling lambat tanggal 5 bulan berikutnya`" ikon="lock" warna="toska" rapat>
      <div class="overflow-x-auto">
        <table class="st-tabel">
          <thead><tr><th>Bulan</th><th class="text-right">Jam kerja</th><th class="text-right">Kasus</th><th class="text-right">FR · SR</th><th>Kunci</th><th>Pengesahan & bukti</th><th /></tr></thead>
          <tbody>
            <tr v-for="b in props.bulanan ?? []" :key="b.bulan" :class="{ 'st-kunci': b.kunci === 'keras' }">
              <td class="whitespace-nowrap font-bold text-cam-ink">{{ namaBulan(b.bulan) }}<p v-if="!b.lewat" class="text-[10.5px] font-medium text-stone-400">berjalan / belum tiba</p></td>
              <td class="text-right num">{{ n(b.jam, 0) }}</td>
              <td class="text-right num">{{ b.kasus }}</td>
              <td class="text-right num whitespace-nowrap">{{ n(b.fr, 2) }} · {{ n(b.sr, 2) }}</td>
              <td class="whitespace-nowrap">
                <span class="st-pita" :class="KUNCI[b.kunci]?.kelas ?? 'st-abu'">{{ KUNCI[b.kunci]?.label ?? b.kunci }}</span>
                <p v-if="b.dikunci_pada" class="text-[10.5px] text-stone-400 num">{{ b.dikunci_pada }}</p>
                <span v-if="b.menunggu_buka" class="st-pita st-biru mt-1">Revisi menunggu KTT</span>
              </td>
              <td class="min-w-[180px]">
                <template v-if="b.disahkan">
                  <span class="st-pita st-hijau">Disahkan {{ b.pengesah || '' }}</span>
                  <p class="text-[10.5px] text-stone-400 num">{{ b.disahkan }}</p>
                  <p v-if="b.no_bukti" class="text-[11px] text-stone-600">Bukti: <b>{{ b.no_bukti }}</b><span v-if="b.dikirim" class="text-stone-400"> · {{ b.dikirim }}</span></p>
                  <p v-else class="text-[11px] text-amber-700">Nomor bukti MINERS belum diisi</p>
                </template>
                <span v-else-if="b.lewat" class="text-[11px] text-stone-500">Belum disahkan · tenggat {{ b.tenggat }}</span>
              </td>
              <td class="text-right">
                <div v-if="b.lewat" class="inline-flex flex-wrap justify-end gap-1">
                  <button v-if="izin.verifikasi && b.kunci === 'terbuka'" type="button" class="eq-btn-mini" @click="kunci(b, 'lunak')">Kunci lunak</button>
                  <button v-if="izin.verifikasi && b.kunci === 'lunak'" type="button" class="eq-btn-mini" @click="kunci(b, 'terbuka')">Buka</button>
                  <button v-if="izin.kunci && b.kunci !== 'keras'" type="button" class="eq-btn-mini" @click="kunci(b, 'keras')">Kunci keras</button>
                  <button v-if="izin.kunci && !b.disahkan" type="button" class="eq-btn-mini" @click="sahkan('bulanan', b.bulan, namaBulan(b.bulan))">Sahkan</button>
                  <button v-if="(izin.verifikasi || izin.kunci) && b.disahkan" type="button" class="eq-btn-mini" @click="bukti('bulanan', b.bulan, namaBulan(b.bulan), b.no_bukti)">{{ b.no_bukti ? 'Ubah bukti' : 'No. bukti' }}</button>
                  <button v-if="izin.verifikasi && b.kunci === 'keras' && !b.menunggu_buka" type="button" class="eq-btn-mini" @click="mintaBuka(b)">Revisi</button>
                  <a v-if="props.bolehUnduh" :href="minersUrl(b.bulan)" class="eq-btn-mini inline-flex items-center gap-1"><Ikon nama="file-spreadsheet" :ukuran="13" />MINERS</a>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </Kartu>

    <section class="grid gap-4 xl:grid-cols-2">
      <Kartu judul="Laporan triwulan" ket="Paling lambat 30 hari setelah triwulan berakhir" ikon="calendar-clock" warna="biru" rapat>
        <table class="st-tabel">
          <thead><tr><th>Triwulan</th><th>Tenggat</th><th>Pengesahan & bukti</th><th /></tr></thead>
          <tbody>
            <tr v-for="t in props.triwulan ?? []" :key="t.kode">
              <td class="font-bold text-cam-ink num">{{ t.kode.replace('-', ' ') }}</td>
              <td class="num whitespace-nowrap">{{ t.tenggat }}</td>
              <td>
                <template v-if="t.disahkan"><span class="st-pita st-hijau">Disahkan {{ t.pengesah || '' }}</span><p v-if="t.no_bukti" class="text-[11px]">Bukti: <b>{{ t.no_bukti }}</b></p><p v-else class="text-[11px] text-amber-700">Nomor bukti belum diisi</p></template>
                <span v-else-if="t.lewat" class="text-[11px] text-stone-500">Belum disahkan</span>
                <span v-else class="text-[11px] text-stone-400">Belum berakhir</span>
              </td>
              <td class="text-right">
                <div v-if="t.lewat" class="inline-flex gap-1">
                  <button v-if="izin.kunci && !t.disahkan" type="button" class="eq-btn-mini" @click="sahkan('triwulan', t.kode, t.kode)">Sahkan</button>
                  <button v-if="(izin.verifikasi || izin.kunci) && t.disahkan" type="button" class="eq-btn-mini" @click="bukti('triwulan', t.kode, t.kode, t.no_bukti)">{{ t.no_bukti ? 'Ubah bukti' : 'No. bukti' }}</button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </Kartu>

      <Kartu judul="Berita acara revisi" ket="Permintaan membuka kunci keras — diputus KTT/PJO" ikon="file-spreadsheet" warna="amber" rapat>
        <ul class="divide-y divide-stone-100">
          <li v-for="r in props.permintaan ?? []" :key="r.id" class="px-5 py-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <p class="font-bold text-cam-ink">{{ namaBulan(r.bulan) }} <span class="st-pita ml-1" :class="STATUS[r.status] ?? 'st-abu'">{{ r.status }}</span></p>
              <div v-if="r.status === 'menunggu' && izin.kunci" class="inline-flex gap-1">
                <button type="button" class="eq-btn-mini" @click="putus(r, 'setujui')">Setujui</button>
                <button type="button" class="eq-btn-mini bahaya" @click="putus(r, 'tolak')">Tolak</button>
              </div>
            </div>
            <p class="text-[12px] text-stone-600 mt-1">{{ r.alasan }}</p>
            <p class="text-[10.5px] text-stone-400 mt-0.5">Diajukan {{ r.peminta || '—' }} · {{ r.pada }}<template v-if="r.diputus_pada"> · diputus {{ r.pemutus || '—' }} {{ r.diputus_pada }}</template></p>
            <p v-if="r.catatan" class="text-[11px] text-stone-500 italic">“{{ r.catatan }}”</p>
          </li>
          <li v-if="!(props.permintaan ?? []).length" class="st-kosong">Belum ada berita acara revisi.</li>
        </ul>
      </Kartu>
    </section>

    <Kartu judul="Jejak audit" ket="Setiap kunci, pengesahan, revisi, dan perubahan data statistik — 60 terakhir" ikon="history" warna="ungu" rapat>
      <div class="overflow-x-auto max-h-[520px]">
        <table class="st-tabel">
          <thead><tr><th>Waktu</th><th>Oleh</th><th>Objek</th><th>Aksi</th><th>Perubahan</th></tr></thead>
          <tbody>
            <tr v-for="j in props.jejak ?? []" :key="j.id">
              <td class="num whitespace-nowrap">{{ j.pada }}</td>
              <td>{{ j.oleh || 'Sistem' }}</td>
              <td class="whitespace-nowrap">{{ OBJEK[j.objek] ?? j.objek }} <span class="text-stone-400 num">#{{ j.objek_id }}</span></td>
              <td><span class="st-pita st-abu">{{ j.aksi }}</span></td>
              <td class="text-[11.5px] min-w-[240px]">
                <p v-if="j.sebelum" class="text-stone-400 line-through">{{ ringkasJejak(j.sebelum) }}</p>
                <p v-if="j.sesudah" class="text-stone-700">{{ ringkasJejak(j.sesudah) }}</p>
                <p v-if="j.alasan" class="text-stone-500 italic">“{{ j.alasan }}”</p>
              </td>
            </tr>
            <tr v-if="!(props.jejak ?? []).length"><td colspan="5" class="st-kosong">Belum ada jejak.</td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>

    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>
