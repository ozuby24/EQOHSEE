<script setup lang="ts">
/*
  Jejak audit MOHIS — siapa membuka atau mengubah apa, kapan, dan untuk
  tujuan apa.

  Jejak ini hanya bertambah. Setiap catatan menyimpan hash catatan
  sebelumnya, jadi catatan yang disunting atau dihapus langsung di basis
  data memutus rantainya. Server memeriksa ulang rantai dari catatan
  pertama setiap kali halaman ini dibuka; hasilnya ada di kartu
  "Integritas rantai", dan catatan pertama yang tidak cocok ditandai
  merah di tabel bila sedang tampil di halaman ini.

  Penyaring aksi dan pencarian berjalan di server (kueri `aksi` dan
  `cari`), karena tabelnya berhalaman. Grafik aktivitas membaca 30 hari
  terakhir; mengeklik batangnya menyaring tabel ke aksi itu.
*/
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import { KATEGORI } from '../../Grafik/warna';
import { n } from '../../energi';
import { tglJam } from './bantu';
import './mohis.css';

type Catatan = {
  id: number; waktu: string | null; pengguna: string | null; peran: string | null; aksi: string; aksi_label: string;
  objek: string | null; objek_id: number | null; tujuan: string | null; ringkasan: string | null; ip: string | null;
  hash: string; hash_sebelum: string | null;
};
type Tautan = { url: string | null; label: string; active: boolean };
type Halaman = {
  data: Catatan[]; current_page: number; last_page: number; from: number | null; to: number | null; total: number;
  prev_page_url: string | null; next_page_url: string | null; links: Tautan[];
};
type Rantai = { perusahaan: number | null; nama: string; baris: number; utuh: boolean; putus_di: number | null };
type Ringkas = { aksi: string; label: string; n: number };

const props = propHalaman();
const halaman = computed<Halaman>(() => props.jejak ?? { data: [], current_page: 1, last_page: 1, from: null, to: null, total: 0, prev_page_url: null, next_page_url: null, links: [] });
const catatan = computed<Catatan[]>(() => halaman.value.data ?? []);
const rantai = computed<Rantai[]>(() => props.rantai ?? []);
const ringkas = computed<Ringkas[]>(() => props.ringkas ?? []);
const opsiAksi = computed<{ nilai: string; label: string }[]>(() => props.aksi ?? []);
const saringan = computed<{ aksi: string | null; cari: string | null }>(() => props.saring ?? { aksi: null, cari: null });

/* ── kelompok aksi: warna identitas, urutan tetap dari depan ── */
const KELOMPOK = [
  { kunci: 'klinis', label: 'Rekam klinis', aksi: ['lihat_rekam', 'periksa', 'koreksi', 'hitung', 'tindak_lanjut'] },
  { kunci: 'kelayakan', label: 'Kelayakan kerja', aksi: ['kelayakan', 'amandemen'] },
  { kunci: 'pak', label: 'Diagnosis PAK', aksi: ['pak', 'tetapkan_pak'] },
  { kunci: 'data', label: 'Pertukaran data', aksi: ['impor', 'ekspor', 'sinkron'] },
  { kunci: 'tata', label: 'Tata kelola & akses', aksi: ['setelan', 'peran', 'akses_ditolak'] },
] as const;
const LAINNYA = { kunci: 'lain', label: 'Lainnya' };
const WARNA_KELOMPOK: Record<string, string> = Object.fromEntries([...KELOMPOK.map((k, i) => [k.kunci, KATEGORI[i]]), ['lain', KATEGORI[KELOMPOK.length]]]);
const kelompokDari = (aksi: string): string => KELOMPOK.find(k => (k.aksi as readonly string[]).includes(aksi))?.kunci ?? 'lain';
const warnaAksi = (aksi: string) => WARNA_KELOMPOK[kelompokDari(aksi)];

const LABEL_PERAN: Record<string, string> = {
  administrator: 'Administrator', dokter: 'Dokter perusahaan', paramedis: 'Paramedis', hse: 'HSE', hr: 'HR',
  eksekutif: 'Manajemen', pengelola: 'Pengelola modul', sistem: 'Sistem', 'tanpa peran': 'Tanpa peran',
};
const LABEL_OBJEK: Record<string, string> = {
  pekerja: 'Pekerja', pemeriksaan: 'Pemeriksaan', observasi: 'Observasi', keputusan: 'Keputusan kelayakan', pak: 'Kasus PAK',
  tindak_lanjut: 'Tugas tindak lanjut', impor: 'Berkas impor', setelan: 'Setelan modul', pengguna: 'Akun pengguna',
};
const LABEL_TUJUAN: Record<string, string> = {
  review_klinis: 'Review klinis', tindak_lanjut: 'Tindak lanjut antrean', kelayakan: 'Penilaian kelayakan kerja', pak: 'Diagnosis PAK', koreksi: 'Koreksi data',
};

/* ── ringkasan 30 hari ── */
const total30 = computed(() => ringkas.value.reduce((s, r) => s + r.n, 0));
const nAksi = (a: string) => ringkas.value.find(r => r.aksi === a)?.n ?? 0;
const aktif30 = computed(() => [...ringkas.value].filter(r => r.n > 0).sort((a, b) => b.n - a.n || a.label.localeCompare(b.label, 'id')));
const sepi30 = computed(() => ringkas.value.filter(r => r.n === 0));
const maks30 = computed(() => Math.max(1, ...aktif30.value.map(r => r.n)));
const komposisi = computed(() => [...KELOMPOK, LAINNYA].map(k => ({
  kunci: k.kunci, label: k.label, warna: WARNA_KELOMPOK[k.kunci],
  n: ringkas.value.filter(r => kelompokDari(r.aksi) === k.kunci).reduce((s, r) => s + r.n, 0),
})).filter(k => k.n > 0 || k.kunci !== 'lain'));
const sorot = ref<string | null>(null);
const persen = (x: number, dari: number) => (dari ? (x / dari) * 100 : 0);

/* ── integritas rantai ── */
const totalBaris = computed(() => rantai.value.reduce((s, r) => s + r.baris, 0));
const putus = computed(() => rantai.value.filter(r => !r.utuh));
const idPutus = computed(() => new Set(putus.value.map(r => r.putus_di).filter((v): v is number => v !== null)));

/* ── penyaring (server) ── */
const pilihAksi = ref(saringan.value.aksi ?? '');
const cari = ref(saringan.value.cari ?? '');
watch(saringan, s => { pilihAksi.value = s.aksi ?? ''; cari.value = s.cari ?? ''; });
const tersaring = computed(() => !!(saringan.value.aksi || saringan.value.cari));

function saring(ubah: { aksi?: string; cari?: string }) {
  const q = Object.fromEntries(new URLSearchParams(window.location.search));
  for (const [k, v] of Object.entries(ubah)) {
    const t = (v ?? '').trim();
    if (t) q[k] = t; else delete q[k];
  }
  delete q.page;
  router.get(window.location.pathname, q, { preserveScroll: true, preserveState: true, onSuccess: keTabel });
}
const terapkan = () => saring({ aksi: pilihAksi.value, cari: cari.value });
const reset = () => saring({ aksi: '', cari: '' });
const pilihBatang = (a: string) => saring({ aksi: saringan.value.aksi === a ? '' : a });

const tabelEl = ref<HTMLElement | null>(null);
function keTabel() {
  const el = tabelEl.value;
  if (!el) return;
  if (el.getBoundingClientRect().top < 0) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

/* Nomor halaman saja — tombol sebelum/berikut ditulis sendiri supaya
   labelnya tidak bergantung pada berkas bahasa paginator. */
const nomorHalaman = computed(() => (halaman.value.links ?? []).slice(1, -1));
</script>

<template>
  <Head title="MOHIS — Jejak Audit" />
  <div class="mh-hal space-y-4">
    <section class="flex flex-wrap items-end justify-between gap-3">
      <div class="max-w-[760px]">
        <p class="mh-kepala-panel">MOHIS · Pengaturan</p>
        <h1 class="text-[20px] font-black text-cam-ink leading-tight">Jejak Audit</h1>
        <p class="text-[12px] text-stone-500">
          Siapa membuka rekam klinis atau mengubah data, kapan, dan untuk tujuan apa. Catatan hanya bisa bertambah:
          tiap catatan mengunci catatan sebelumnya dengan hash SHA-256, jadi perubahan di luar aplikasi langsung kelihatan.
        </p>
      </div>
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" kosong="Semua perusahaan" />
    </section>

    <section class="mh-angka">
      <div>
        <span>Catatan tersimpan</span>
        <b class="num">{{ n(totalBaris, 0) }}</b>
        <small>{{ rantai.length > 1 ? `${rantai.length} rantai perusahaan` : 'sejak catatan pertama' }}</small>
      </div>
      <div>
        <span>Aktivitas · 30 hari</span>
        <b class="num">{{ n(total30, 0) }}</b>
        <small>{{ aktif30.length }} jenis aksi tercatat</small>
      </div>
      <button type="button" :class="{ aktif: saringan.aksi === 'lihat_rekam' }" :aria-pressed="saringan.aksi === 'lihat_rekam'" @click="pilihBatang('lihat_rekam')">
        <span>Rekam klinis dibuka · 30 hari</span>
        <b class="num">{{ n(nAksi('lihat_rekam'), 0) }}</b>
        <small>tiap pembukaan menyebut tujuannya</small>
      </button>
      <button type="button" :class="['mh-u-merah', { aktif: saringan.aksi === 'akses_ditolak' }]" :aria-pressed="saringan.aksi === 'akses_ditolak'" @click="pilihBatang('akses_ditolak')">
        <span>Akses ditolak · 30 hari</span>
        <b class="num" :class="{ 'jj-merah': nAksi('akses_ditolak') > 0 }">{{ n(nAksi('akses_ditolak'), 0) }}</b>
        <small>{{ nAksi('akses_ditolak') > 0 ? 'klik untuk menelusuri' : 'tidak ada percobaan' }}</small>
      </button>
      <div>
        <span>Integritas rantai</span>
        <b :class="putus.length ? 'jj-merah' : 'jj-hijau'">{{ !rantai.length ? '—' : (putus.length ? 'Putus' : 'Utuh') }}</b>
        <small>{{ putus.length ? `${putus.length} rantai perlu ditelusuri` : 'diperiksa ulang tiap halaman dibuka' }}</small>
      </div>
    </section>

    <div v-if="putus.length" class="mh-catatan bahaya flex items-start gap-2.5" role="alert">
      <Ikon nama="shield-alert" :ukuran="18" class="flex-none mt-0.5" />
      <p>
        <b>Rantai jejak tidak cocok.</b> Ada catatan yang berubah atau hilang di luar aplikasi —
        <template v-for="(r, i) in putus" :key="r.perusahaan ?? 'x'">{{ i ? '; ' : '' }}{{ r.nama }} mulai catatan #{{ r.putus_di }}</template>.
        Laporkan ke administrator sistem dan jangan menghapus apa pun sebelum ditelusuri.
      </p>
    </div>

    <div class="grid gap-4 xl:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
      <Kartu judul="Aktivitas 30 hari terakhir" :ket="`${n(total30, 0)} catatan · klik batang untuk menyaring tabel`" ikon="activity" warna="toska">
        <p v-if="!total30" class="mh-kosong">Belum ada aktivitas dalam 30 hari terakhir.</p>
        <template v-else>
          <div class="jj-komposisi" role="img" :aria-label="`Komposisi aktivitas: ${komposisi.filter(k => k.n).map(k => `${k.label} ${k.n}`).join(', ')}`">
            <i v-for="k in komposisi.filter(k => k.n)" :key="k.kunci" :style="{ flexGrow: k.n, background: k.warna }" :class="{ redup: sorot && sorot !== k.kunci }"
               :title="`${k.label}: ${k.n} (${n(persen(k.n, total30), 0)}%)`" />
          </div>
          <div class="mh-legenda mt-2" role="group" aria-label="Sorot kelompok aksi">
            <button v-for="k in komposisi" :key="k.kunci" type="button" :class="{ redup: sorot && sorot !== k.kunci }" :aria-pressed="sorot === k.kunci"
                    :disabled="!k.n" @click="sorot = sorot === k.kunci ? null : k.kunci">
              <i :style="{ background: k.warna }" />{{ k.label }} <b class="num">{{ n(k.n, 0) }}</b>
            </button>
          </div>

          <ul class="jj-batang mt-3">
            <li v-for="r in aktif30" :key="r.aksi" :class="{ redup: sorot && sorot !== kelompokDari(r.aksi) }">
              <button type="button" :class="{ aktif: saringan.aksi === r.aksi }" :aria-pressed="saringan.aksi === r.aksi"
                      :aria-label="`${r.label}: ${r.n} catatan. ${saringan.aksi === r.aksi ? 'Hapus saringan' : 'Saring tabel ke aksi ini'}`" @click="pilihBatang(r.aksi)">
                <span class="jj-batang-label"><i :style="{ background: warnaAksi(r.aksi) }" />{{ r.label }}</span>
                <span class="jj-batang-jalur"><i :style="{ width: Math.max(2, persen(r.n, maks30)) + '%', background: warnaAksi(r.aksi) }" /></span>
                <span class="jj-batang-n num">{{ n(r.n, 0) }}</span>
              </button>
            </li>
          </ul>
          <p v-if="sepi30.length" class="mt-3 text-[11px] text-stone-500">
            Tanpa aktivitas 30 hari: {{ sepi30.map(r => r.label).join(' · ') }}
          </p>
        </template>
      </Kartu>

      <Kartu judul="Integritas rantai" ket="Diperiksa dari catatan pertama" ikon="link-2" warna="biru">
        <p v-if="!rantai.length" class="mh-kosong">Belum ada catatan. Rantai dimulai dari aktivitas pertama di modul ini.</p>
        <ul v-else class="jj-rantai">
          <li v-for="r in rantai" :key="r.perusahaan ?? 'x'" :class="r.utuh ? 'utuh' : 'putus'">
            <span class="jj-rantai-ikon"><Ikon :nama="r.utuh ? 'shield-check' : 'shield-alert'" :ukuran="18" /></span>
            <div class="min-w-0">
              <p class="font-extrabold text-cam-ink truncate">{{ r.nama }}</p>
              <p class="text-[11.5px] text-stone-500 num">{{ n(r.baris, 0) }} catatan diperiksa</p>
            </div>
            <span v-if="r.utuh" class="mh-pita mh-hijau">Rantai utuh</span>
            <span v-else class="mh-pita mh-merah">Putus di #{{ r.putus_di }}</span>
          </li>
        </ul>
        <p class="mt-3 text-[11px] leading-relaxed text-stone-500">
          Hash tiap catatan dihitung dari isi catatan itu dan hash catatan sebelumnya. Menyunting satu kata atau menghapus satu baris
          membuat hash berikutnya tidak cocok lagi — itulah yang diperiksa di sini.
        </p>
      </Kartu>
    </div>

    <div ref="tabelEl" class="jj-jangkar">
      <Kartu judul="Catatan" :ket="halaman.total ? `${n(halaman.total, 0)} catatan${tersaring ? ' cocok' : ''} · halaman ${halaman.current_page} dari ${halaman.last_page}` : null"
             ikon="history" warna="ungu" rapat>
        <form class="flex flex-wrap items-end gap-3 px-5 pb-3" @submit.prevent="terapkan">
          <label class="mh-label min-w-[200px]">Aksi
            <select v-model="pilihAksi" class="mh-isian kecil" @change="terapkan">
              <option value="">Semua aksi</option>
              <option v-for="a in opsiAksi" :key="a.nilai" :value="a.nilai">{{ a.label }}</option>
            </select>
          </label>
          <label class="mh-label grow min-w-[200px] max-w-[340px]">Cari ringkasan atau nama pengguna
            <input v-model="cari" type="search" maxlength="100" class="mh-isian kecil" placeholder="mis. PAK-2026, pemeriksaan #12">
          </label>
          <button type="submit" class="eq-btn-utama"><Ikon nama="list-filter" :ukuran="14" />Terapkan</button>
          <button v-if="tersaring" type="button" class="eq-btn-lain" @click="reset"><Ikon nama="rotate-ccw" :ukuran="14" />Hapus saringan</button>
        </form>

        <div class="overflow-x-auto">
          <table class="mh-tabel jj-tabel">
            <thead>
              <tr>
                <th scope="col">Waktu</th>
                <th scope="col">Pengguna</th>
                <th scope="col">Tindakan</th>
                <th scope="col">Hash</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="c in catatan" :key="c.id" :class="{ putus: idPutus.has(c.id) }">
                <td class="whitespace-nowrap">
                  <p class="num text-stone-700">{{ tglJam(c.waktu) }}</p>
                  <p class="mh-kode">#{{ c.id }}</p>
                </td>
                <td>
                  <p class="font-bold text-cam-ink">{{ c.pengguna ?? 'Sistem' }}</p>
                  <p class="text-[11px] text-stone-500">{{ LABEL_PERAN[c.peran ?? ''] ?? c.peran ?? '—' }}</p>
                </td>
                <td class="min-w-[280px]">
                  <p class="flex flex-wrap items-center gap-1.5">
                    <span class="jj-aksi" :class="{ tolak: c.aksi === 'akses_ditolak' }"><i :style="{ background: warnaAksi(c.aksi) }" />{{ c.aksi_label }}</span>
                    <span v-if="idPutus.has(c.id)" class="mh-pita mh-merah">rantai putus di sini</span>
                  </p>
                  <p v-if="c.ringkasan" class="mt-1 text-stone-700 break-words">{{ c.ringkasan }}</p>
                  <p v-if="c.objek || c.tujuan" class="mt-0.5 text-[11px] text-stone-500">
                    <template v-if="c.objek">{{ LABEL_OBJEK[c.objek] ?? c.objek }}<template v-if="c.objek_id"> #{{ c.objek_id }}</template></template>
                    <template v-if="c.tujuan">{{ c.objek ? ' · ' : '' }}tujuan: {{ LABEL_TUJUAN[c.tujuan] ?? c.tujuan }}</template>
                  </p>
                </td>
                <td class="whitespace-nowrap">
                  <p class="jj-hash" :title="`Hash catatan sebelumnya: ${c.hash_sebelum ?? 'awal rantai'}`">
                    <span class="redup">←</span> {{ c.hash_sebelum ?? 'awal rantai' }}
                  </p>
                  <p class="jj-hash kuat" title="Hash catatan ini (12 karakter pertama)">{{ c.hash }}</p>
                  <p v-if="c.ip" class="text-[10.5px] text-stone-400 num">IP {{ c.ip }}</p>
                </td>
              </tr>
              <tr v-if="!catatan.length">
                <td colspan="4" class="mh-kosong">
                  {{ tersaring ? 'Tidak ada catatan yang cocok dengan penyaring.' : 'Belum ada catatan. Setiap kali rekam klinis dibuka atau data diubah, catatannya muncul di sini.' }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="halaman.last_page > 1" class="jj-kaki">
          <span class="text-[11.5px] text-stone-500 num">Menampilkan {{ halaman.from }}–{{ halaman.to }} dari {{ n(halaman.total, 0) }}</span>
          <nav class="jj-halaman" aria-label="Halaman catatan">
            <Link v-if="halaman.prev_page_url" :href="halaman.prev_page_url" preserve-scroll @success="keTabel">‹ Sebelumnya</Link>
            <span v-else class="mati">‹ Sebelumnya</span>
            <template v-for="(t, i) in nomorHalaman" :key="i">
              <Link v-if="t.url && !t.active" :href="t.url" preserve-scroll class="no" @success="keTabel">{{ t.label }}</Link>
              <span v-else class="no" :class="t.active ? 'kini' : 'mati'" :aria-current="t.active ? 'page' : undefined">{{ t.label }}</span>
            </template>
            <Link v-if="halaman.next_page_url" :href="halaman.next_page_url" preserve-scroll @success="keTabel">Berikutnya ›</Link>
            <span v-else class="mati">Berikutnya ›</span>
          </nav>
        </div>
      </Kartu>
    </div>
  </div>
</template>

<style scoped>
.jj-merah { color: #B42318 !important; }
.jj-hijau { color: #15803D !important; }

/* Komposisi kelompok — satu batang bertumpuk 100 %. */
.jj-komposisi { display: flex; gap: 2px; height: 14px; border-radius: 999px; overflow: hidden; background: #F5F5F4; }
.jj-komposisi i { display: block; min-width: 4px; height: 100%; transition: opacity .15s; }
.jj-komposisi i.redup { opacity: .22; }

/* Batang per aksi — tiap baris satu tombol penyaring. */
.jj-batang { display: flex; flex-direction: column; gap: 2px; }
.jj-batang li { transition: opacity .15s; }
.jj-batang li.redup { opacity: .32; }
.jj-batang button { width: 100%; display: grid; grid-template-columns: minmax(130px, 210px) minmax(0, 1fr) 44px; gap: 10px; align-items: center;
  min-height: 30px; padding: 3px 8px; border-radius: 9px; text-align: left; border: 1px solid transparent; }
.jj-batang button:hover { background: #F6FAF9; border-color: #E3EFEC; }
.jj-batang button.aktif { background: #EAF5F2; border-color: #9CC9C1; }
.jj-batang-label { display: inline-flex; align-items: center; gap: 7px; font-size: 12px; font-weight: 700; color: #44403C; min-width: 0; }
.jj-batang-label i { width: 8px; height: 8px; border-radius: 3px; flex: none; }
.jj-batang-jalur { height: 10px; border-radius: 999px; background: #F1F0EE; overflow: hidden; }
.jj-batang-jalur i { display: block; height: 100%; border-radius: 999px; }
.jj-batang-n { text-align: right; font-size: 12px; font-weight: 800; color: #1C1917; }

/* Rantai per perusahaan. */
.jj-rantai { display: flex; flex-direction: column; gap: 8px; }
.jj-rantai li { display: grid; grid-template-columns: 34px minmax(0, 1fr) auto; gap: 10px; align-items: center; padding: 9px 11px; border-radius: 12px; border: 1px solid #E7E5E4; }
.jj-rantai li.putus { border-color: #FECACA; background: #FFFBFA; }
.jj-rantai-ikon { width: 34px; height: 34px; border-radius: 10px; display: grid; place-items: center; background: #DCFCE7; color: #15803D; }
.putus .jj-rantai-ikon { background: #FEE2E2; color: #B42318; }

/* Tabel catatan. */
.jj-jangkar { scroll-margin-top: 76px; }
.jj-tabel tbody tr.putus { background: #FFF5F4; box-shadow: inset 3px 0 0 #D92D20; }
.jj-aksi { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 800; padding: 2px 9px 2px 7px; border-radius: 999px;
  background: #F5F5F4; color: #292524; white-space: nowrap; }
.jj-aksi i { width: 7px; height: 7px; border-radius: 999px; flex: none; }
.jj-aksi.tolak { background: #FEE2E2; color: #991B1B; }
.jj-hash { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 10.5px; color: #78716C; }
.jj-hash.kuat { color: #0F4C55; font-weight: 700; }
.jj-hash .redup { color: #A8A29E; }

.jj-kaki { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 20px; border-top: 1px solid #F1F0EE; }
.jj-halaman { display: flex; flex-wrap: wrap; align-items: center; gap: 4px; }
.jj-halaman a, .jj-halaman span { display: inline-flex; align-items: center; justify-content: center; min-height: 30px; padding: 0 10px; border-radius: 9px;
  font-size: 12px; font-weight: 700; border: 1px solid #E7E5E4; background: #fff; color: #44403C; }
.jj-halaman .no { min-width: 32px; padding: 0 6px; font-variant-numeric: tabular-nums; }
.jj-halaman a:hover { border-color: #0C6670; color: #0C6670; }
.jj-halaman .kini { background: #0C6670; border-color: #0C6670; color: #fff; }
.jj-halaman .mati { color: #A8A29E; background: #FAFAF9; }

@media (max-width: 640px) {
  .jj-batang button { grid-template-columns: minmax(0, 1fr) 40px; }
  .jj-batang-jalur { grid-column: 1 / -1; grid-row: 2; }
}

:root[data-tema="gelap"] .jj-merah { color: #FCA5A5 !important; }
:root[data-tema="gelap"] .jj-hijau { color: #86EFAC !important; }
:root[data-tema="gelap"] .jj-komposisi { background: #1A2428; }
:root[data-tema="gelap"] .jj-batang button:hover { background: #18252A; border-color: #26363C; }
:root[data-tema="gelap"] .jj-batang button.aktif { background: #12302F; border-color: #2F6B63; }
:root[data-tema="gelap"] .jj-batang-label { color: #C8D2D6; }
:root[data-tema="gelap"] .jj-batang-jalur { background: #1F2D32; }
:root[data-tema="gelap"] .jj-batang-n { color: #E8EDEF; }
:root[data-tema="gelap"] .jj-rantai li { border-color: #26363C; }
:root[data-tema="gelap"] .jj-rantai li.putus { border-color: #4B2424; background: #221A1A; }
:root[data-tema="gelap"] .jj-rantai-ikon { background: #12301F; color: #86EFAC; }
:root[data-tema="gelap"] .putus .jj-rantai-ikon { background: #3B1A1A; color: #FCA5A5; }
:root[data-tema="gelap"] .jj-tabel tbody tr.putus { background: #221A1A; }
:root[data-tema="gelap"] .jj-aksi { background: #26343A; color: #E2E8EA; }
:root[data-tema="gelap"] .jj-aksi.tolak { background: #3B1A1A; color: #FCA5A5; }
:root[data-tema="gelap"] .jj-hash { color: #93A3AA; }
:root[data-tema="gelap"] .jj-hash.kuat { color: #8DE0D2; }
:root[data-tema="gelap"] .jj-hash .redup { color: #6B7B82; }
:root[data-tema="gelap"] .jj-kaki { border-top-color: #243035; }
:root[data-tema="gelap"] .jj-halaman a, :root[data-tema="gelap"] .jj-halaman span { background: #141F23; border-color: #26363C; color: #C8D2D6; }
:root[data-tema="gelap"] .jj-halaman a:hover { border-color: #5CC8B8; color: #8DE0D2; }
:root[data-tema="gelap"] .jj-halaman .kini { background: #12807A; border-color: #12807A; color: #fff; }
:root[data-tema="gelap"] .jj-halaman .mati { background: #101A1E; color: #5E6E75; }
</style>
