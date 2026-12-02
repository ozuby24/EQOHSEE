<script setup lang="ts">
/*
  Studio Iklan — kerangka bersama PROPERTIA dan Crocolie.

  Kiri: templat, format, dan kendali khas aplikasinya (slot `kendali`).
  Tengah: kartu iklan di dalam bingkai feed, supaya terlihat bagaimana
  caption terpotong "…selengkapnya" di atas gambarnya. Kanan: caption.

  LinkedIn tidak menerima gambar lewat tautan berbagi. Karena itu alurnya
  dua langkah yang dinyatakan terang: unduh (atau salin) PNG-nya, lalu
  buka LinkedIn dengan caption yang sudah terisi dan lampirkan gambarnya.
*/
import { computed, ref } from 'vue';
import Ikon from '../Energi/Ikon.vue';
import { FORMAT, type KunciFormat } from '../../iklan/kanvas';

const props = withDefaults(defineProps<{
  templat: { kunci: string; nama: string; ket: string }[];
  templatAktif: string; formatAktif: KunciFormat; caption: string; nada: string;
  daftarNada: { kunci: string; nama: string }[];
  sibuk?: boolean; peringatan?: string | null; pengirim: string; namaBerkas: string;
  bisaSimpan?: boolean; menyimpan?: boolean; warna?: string;
}>(), { sibuk: false, peringatan: null, bisaSimpan: false, menyimpan: false, warna: '#0A1F3C' });
const emit = defineEmits<{
  (e: 'update:templatAktif', v: string): void; (e: 'update:formatAktif', v: KunciFormat): void;
  (e: 'update:caption', v: string): void; (e: 'update:nada', v: string): void; (e: 'buatUlang'): void; (e: 'simpan'): void;
}>();

const kanvas = ref<HTMLCanvasElement | null>(null);
defineExpose({ kanvas });

const BATAS_KAIT = 210;
const BATAS = 3000;
const panjang = computed(() => props.caption.length);
const kait = computed(() => props.caption.slice(0, BATAS_KAIT).replace(/\s+\S*$/, ''));
const terpotong = computed(() => props.caption.length > BATAS_KAIT);
const inisial = computed(() => props.pengirim.split(/\s+/).filter(Boolean).slice(0, 2).map(s => s[0]).join('').toUpperCase() || 'EQ');

const kabar = ref<{ teks: string; galat?: boolean } | null>(null);
let waktuKabar: ReturnType<typeof setTimeout> | null = null;
function beri(teks: string, galat = false) {
  kabar.value = { teks, galat };
  if (waktuKabar) clearTimeout(waktuKabar);
  waktuKabar = setTimeout(() => { kabar.value = null; }, 3200);
}

function blob(): Promise<Blob | null> {
  return new Promise((selesai) => {
    try { kanvas.value?.toBlob(b => selesai(b), 'image/png'); } catch { selesai(null); }
  });
}

async function unduh() {
  const b = await blob();
  if (!b) { beri('Gambar tidak dapat diekspor — citra dari luar menolak dipakai ulang. Pakai latar denah.', true); return; }
  const url = URL.createObjectURL(b);
  const a = document.createElement('a');
  a.href = url;
  a.download = props.namaBerkas;
  document.body.append(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 2000);
  beri(`PNG ${FORMAT.find(f => f.kunci === props.formatAktif)?.w}×${FORMAT.find(f => f.kunci === props.formatAktif)?.h} terunduh.`);
}

const bisaSalinGambar = typeof window !== 'undefined' && 'ClipboardItem' in window && !!navigator.clipboard?.write;
async function salinGambar() {
  try {
    const b = await blob();
    if (!b) throw new Error('kosong');
    await navigator.clipboard.write([new ClipboardItem({ 'image/png': b })]);
    beri('Gambar tersalin — tempel langsung di kotak posting.');
  } catch { beri('Peramban menolak menyalin gambar. Pakai Unduh PNG.', true); }
}

async function salinCaption() {
  try { await navigator.clipboard.writeText(props.caption); beri('Caption tersalin.'); } catch { beri('Peramban menolak akses papan klip.', true); }
}

function bukaLinkedIn() {
  const url = `https://www.linkedin.com/feed/?shareActive=true&text=${encodeURIComponent(props.caption)}`;
  window.open(url, '_blank', 'noopener');
}
</script>

<template>
  <div class="si">
    <!-- kiri: templat, format, kendali -->
    <aside class="si-kiri">
      <section class="si-kartu">
        <p class="si-judul">Templat</p>
        <div class="si-templat" role="radiogroup" aria-label="Templat iklan">
          <button v-for="t in templat" :key="t.kunci" type="button" role="radio" :aria-checked="t.kunci === templatAktif"
                  :class="{ aktif: t.kunci === templatAktif }" @click="emit('update:templatAktif', t.kunci)">
            <b>{{ t.nama }}</b><span>{{ t.ket }}</span>
          </button>
        </div>
      </section>
      <section class="si-kartu">
        <p class="si-judul">Format</p>
        <div class="si-format" role="radiogroup" aria-label="Format gambar">
          <button v-for="f in FORMAT" :key="f.kunci" type="button" role="radio" :aria-checked="f.kunci === formatAktif" :class="{ aktif: f.kunci === formatAktif }"
                  :title="f.ket" @click="emit('update:formatAktif', f.kunci)">
            <i :style="{ aspectRatio: `${f.w} / ${f.h}` }" />
            <b>{{ f.label }}</b><span>{{ f.w }}×{{ f.h }}</span>
          </button>
        </div>
      </section>
      <section class="si-kartu space-y-3">
        <slot name="kendali" />
      </section>
    </aside>

    <!-- tengah: pratinjau di bingkai feed -->
    <section class="si-tengah" aria-label="Pratinjau kartu iklan">
      <div class="si-feed">
        <header>
          <span class="si-avatar" :style="{ background: warna }">{{ inisial }}</span>
          <div><b>{{ pengirim }}</b><small>Promosi · baru saja</small></div>
        </header>
        <p class="si-kait">{{ terpotong ? kait : caption }}<span v-if="terpotong" class="si-lagi">…selengkapnya</span></p>
        <div class="si-kanvas" :class="{ sibuk }">
          <canvas ref="kanvas" />
          <span v-if="sibuk" class="si-muat"><i />Menggambar…</span>
        </div>
        <footer><span>Suka</span><span>Komentar</span><span>Bagikan</span><span>Kirim</span></footer>
      </div>
      <p v-if="peringatan" class="si-peringatan" role="status">{{ peringatan }}</p>
    </section>

    <!-- kanan: caption & aksi -->
    <section class="si-kanan">
      <div class="si-kartu space-y-3">
        <div class="flex items-center justify-between gap-2">
          <p class="si-judul">Caption</p>
          <div class="si-nada" role="radiogroup" aria-label="Nada caption">
            <button v-for="n in daftarNada" :key="n.kunci" type="button" role="radio" :aria-checked="n.kunci === nada" :class="{ aktif: n.kunci === nada }" @click="emit('update:nada', n.kunci)">{{ n.nama }}</button>
          </div>
        </div>
        <textarea class="si-caption" :value="caption" rows="15" :maxlength="BATAS" aria-label="Caption posting" @input="emit('update:caption', ($event.target as HTMLTextAreaElement).value)" />
        <div class="si-hitung">
          <span :class="{ awas: panjang > 1300 }">{{ panjang.toLocaleString('id-ID') }} / {{ BATAS.toLocaleString('id-ID') }} karakter</span>
          <span>{{ terpotong ? `${BATAS_KAIT} karakter pertama tampil sebelum "…selengkapnya"` : 'Caption tampil utuh di feed' }}</span>
        </div>
        <button type="button" class="si-tautan" @click="emit('buatUlang')">Tulis ulang dari data terbaru</button>
      </div>

      <div class="si-kartu si-aksi">
        <button type="button" class="eq-btn-utama inline-flex items-center justify-center gap-2" :disabled="sibuk" @click="unduh"><Ikon nama="download" :ukuran="16" />Unduh PNG</button>
        <button v-if="bisaSalinGambar" type="button" class="eq-btn-lain inline-flex items-center justify-center gap-2" :disabled="sibuk" @click="salinGambar"><Ikon nama="image" :ukuran="16" />Salin gambar</button>
        <button type="button" class="eq-btn-lain inline-flex items-center justify-center gap-2" @click="salinCaption"><Ikon nama="copy" :ukuran="16" />Salin caption</button>
        <button type="button" class="si-linkedin" @click="bukaLinkedIn">Buka LinkedIn dengan caption ini ↗</button>
        <p class="si-catatan">LinkedIn tidak menerima gambar lewat tautan: lampirkan PNG yang diunduh, atau tempel gambar yang disalin.</p>
        <button v-if="bisaSimpan" type="button" class="eq-btn-lain inline-flex items-center justify-center gap-2" :disabled="menyimpan" @click="emit('simpan')">
          <Ikon nama="megaphone" :ukuran="16" />{{ menyimpan ? 'Menyimpan…' : 'Simpan draf ke Konten Iklan' }}
        </button>
      </div>
      <p v-if="kabar" class="si-kabar" :class="{ galat: kabar.galat }" role="status">{{ kabar.teks }}</p>
    </section>
  </div>
</template>

<style scoped>
.si { display: grid; gap: 16px; grid-template-columns: 300px minmax(0, 1fr) 360px; align-items: start; }
@media (max-width: 1340px) { .si { grid-template-columns: 290px minmax(0, 1fr); } .si-kanan { grid-column: 1 / -1; display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 16px; align-items: start; } }
@media (max-width: 860px) { .si, .si-kanan { grid-template-columns: minmax(0, 1fr); } .si-tengah { order: -1; } }
.si-kiri, .si-kanan { display: flex; flex-direction: column; gap: 12px; }
.si-kartu { background: #fff; border: 1px solid #E7E5E4; border-radius: 18px; padding: 14px; }
.si-judul { font-size: 11.5px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #78716C; margin-bottom: 8px; }
.si-templat { display: flex; flex-direction: column; gap: 6px; }
.si-templat button { display: flex; flex-direction: column; align-items: flex-start; gap: 1px; padding: 9px 11px; border-radius: 12px; border: 1px solid #E7E5E4; text-align: left; }
.si-templat button b { font-size: 13px; font-weight: 800; color: #1C1917; }
.si-templat button span { font-size: 11.5px; color: #78716C; line-height: 1.35; }
.si-templat button.aktif { border-color: #0466C8; background: #EAF3FE; box-shadow: inset 0 0 0 1px #0466C8; }
.si-format { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px; }
.si-format button { display: flex; flex-direction: column; align-items: center; gap: 4px; padding: 9px 4px; border-radius: 12px; border: 1px solid #E7E5E4; }
.si-format i { display: block; height: 30px; max-width: 54px; border-radius: 4px; border: 2px solid #A8A29E; }
.si-format b { font-size: 11.5px; font-weight: 800; color: #1C1917; }
.si-format span { font-size: 10.5px; color: #78716C; }
.si-format button.aktif { border-color: #0466C8; background: #EAF3FE; }
.si-format button.aktif i { border-color: #0466C8; background: rgba(4, 102, 200, .15); }
.si-tengah { display: flex; flex-direction: column; align-items: center; gap: 10px; min-width: 0; }
.si-feed { width: 100%; max-width: 560px; background: #fff; border: 1px solid #E2E8F0; border-radius: 14px; overflow: hidden; box-shadow: 0 14px 34px -24px rgba(15, 23, 42, .5); }
.si-feed header { display: flex; align-items: center; gap: 10px; padding: 12px 14px 6px; }
.si-avatar { width: 40px; height: 40px; border-radius: 10px; color: #fff; font-weight: 900; font-size: 14px; display: flex; align-items: center; justify-content: center; flex: none; }
.si-feed header b { display: block; font-size: 13.5px; color: #0F172A; }
.si-feed header small { font-size: 11.5px; color: #64748B; }
.si-kait { padding: 4px 14px 10px; font-size: 13.5px; line-height: 1.45; color: #1E293B; white-space: pre-line; }
.si-lagi { color: #64748B; font-weight: 600; }
.si-kanvas { position: relative; background: #F1F5F9; }
.si-kanvas canvas { display: block; width: 100%; height: auto; }
.si-kanvas.sibuk canvas { opacity: .55; }
.si-muat { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; gap: 8px; font-size: 12.5px; font-weight: 800; color: #0F172A; }
.si-muat i { width: 16px; height: 16px; border-radius: 999px; border: 2px solid rgba(15, 23, 42, .2); border-top-color: #0466C8; animation: si-putar 1s linear infinite; }
@keyframes si-putar { to { transform: rotate(360deg); } }
.si-feed footer { display: flex; justify-content: space-around; padding: 9px 8px; border-top: 1px solid #F1F5F9; font-size: 12px; font-weight: 700; color: #64748B; }
.si-peringatan { max-width: 560px; width: 100%; font-size: 12.5px; font-weight: 600; color: #92400E; background: #FFFBEB; border-radius: 10px; padding: 8px 12px; }
.si-nada { display: inline-flex; padding: 3px; border-radius: 10px; background: #F5F5F4; gap: 2px; }
.si-nada button { padding: 4px 9px; border-radius: 7px; font-size: 11.5px; font-weight: 800; color: #57534E; }
.si-nada button.aktif { background: #fff; color: #0F172A; box-shadow: 0 1px 3px rgba(15, 23, 42, .15); }
.si-caption { width: 100%; border: 1px solid #E2E8F0; border-radius: 12px; padding: 10px 12px; font-size: 13px; line-height: 1.5; color: #0F172A; resize: vertical; min-height: 260px; }
.si-hitung { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6px; font-size: 11.5px; color: #78716C; }
.si-hitung .awas { color: #B45309; font-weight: 700; }
.si-tautan { font-size: 12px; font-weight: 700; color: #0466C8; text-decoration: underline; text-underline-offset: 3px; }
.si-aksi { display: flex; flex-direction: column; gap: 8px; }
.si-linkedin { padding: 10px 12px; border-radius: 12px; background: #0A66C2; color: #fff; font-size: 13px; font-weight: 800; }
.si-linkedin:hover { background: #004182; }
.si-catatan { font-size: 11.5px; color: #78716C; line-height: 1.45; }
.si-kabar { font-size: 12.5px; font-weight: 700; color: #166534; background: #F0FDF4; border-radius: 10px; padding: 8px 12px; }
.si-kabar.galat { color: #B91C1C; background: #FEF2F2; }
:root[data-tema="gelap"] .si-kartu { background: #1B2124; border-color: #2E373C; }
:root[data-tema="gelap"] .si-templat button, :root[data-tema="gelap"] .si-format button { border-color: #2E373C; }
:root[data-tema="gelap"] .si-templat button b, :root[data-tema="gelap"] .si-format b { color: #E8EDEF; }
:root[data-tema="gelap"] .si-templat button.aktif, :root[data-tema="gelap"] .si-format button.aktif { background: #172A45; }
:root[data-tema="gelap"] .si-caption { background: #20272B; border-color: #2E373C; color: #E8EDEF; }
:root[data-tema="gelap"] .si-nada { background: #20272B; }
:root[data-tema="gelap"] .si-nada button.aktif { background: #2E373C; color: #fff; }
@media (prefers-reduced-motion: reduce) { .si-muat i { animation: none; } }
</style>
