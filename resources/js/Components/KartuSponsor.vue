<script setup lang="ts">
/**
 * Item bersponsor Monetag (Direct Link) — PASANG Update 29.
 *
 * Berlabel jelas "Sponsor" dan dibuka di tab baru HANYA bila pengguna
 * mengkliknya sendiri. Tidak ada pop-under dan tidak ada klik yang
 * dibelokkan: keduanya dilarang AdSense pada halaman yang sama, dan
 * pengguna Bronze yang sekali tertipu tombol "Unduh" berhenti memercayai
 * tombol mana pun di aplikasi ini.
 *
 * Tautannya menunjuk ke /sponsor/{tempat} milik sendiri — dihitung per
 * tempat, lalu dialihkan ke Direct Link yang diatur admin. Tampil hanya
 * untuk akun yang diperlihatkan iklan (prop bersama `iklanJaringan`) dan
 * tempat yang dinyalakan admin.
 */
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { IklanJaringan } from '../types';

const props = defineProps<{ tempat: 'dasbor' | 'kursus' }>();

const halaman = usePage<{ iklanJaringan?: IklanJaringan | null }>();
const monetag = computed(() => halaman.props.iklanJaringan?.monetag ?? null);
const tautan = computed(() => monetag.value?.tautan?.[props.tempat] ?? null);
const hilangkan = computed(() => halaman.props.iklanJaringan?.hilangkan ?? null);
</script>

<template>
  <aside v-if="monetag && tautan" class="eq-sponsor" aria-label="Sponsor">
    <span class="eq-sponsor-ikon" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
           stroke-linecap="round" stroke-linejoin="round">
        <path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1Z" />
        <path d="M15.5 8.5a5 5 0 0 1 0 7M18.5 6a9 9 0 0 1 0 12" />
      </svg>
    </span>
    <div class="eq-sponsor-isi">
      <span class="eq-sponsor-label">Sponsor</span>
      <p class="eq-sponsor-judul">{{ monetag.judul }}</p>
      <p class="eq-sponsor-uraian">{{ monetag.uraian }}</p>
    </div>
    <div class="eq-sponsor-aksi">
      <a :href="tautan" target="_blank" rel="sponsored noopener" class="eq-sponsor-tombol">Lihat penawaran ↗</a>
      <a v-if="hilangkan" :href="hilangkan" class="eq-sponsor-hilangkan">Hilangkan iklan</a>
    </div>
  </aside>
</template>

<style>
.eq-sponsor {
  display: flex; flex-wrap: wrap; align-items: center; gap: .75rem 1rem;
  padding: .85rem 1rem; border-radius: 1rem;
  border: 1px solid var(--sponsor-garis, #E3E9E4);
  background: var(--sponsor-latar, linear-gradient(135deg, #FBFCFA 0%, #F2F7EC 100%));
}
.eq-sponsor-ikon {
  display: inline-flex; align-items: center; justify-content: center; flex: none;
  width: 38px; height: 38px; border-radius: 12px;
  background: var(--sponsor-ikon-latar, #E9F3DC); color: var(--sponsor-ikon, #4D7A1F);
}
.eq-sponsor-ikon svg { width: 20px; height: 20px; }
.eq-sponsor-isi { flex: 1 1 14rem; min-width: 0; }
.eq-sponsor-label {
  font-size: 9.5px; font-weight: 800; letter-spacing: .16em; text-transform: uppercase;
  color: var(--sponsor-label, #6B7C76);
}
.eq-sponsor-judul { margin: .1rem 0 0; font-size: 13.5px; font-weight: 700; color: var(--sponsor-judul, #0B2E29); }
.eq-sponsor-uraian { margin: .15rem 0 0; font-size: 12px; line-height: 1.45; color: var(--sponsor-uraian, #52645E); }
.eq-sponsor-aksi { display: flex; align-items: center; gap: .75rem; }
.eq-sponsor-tombol {
  display: inline-flex; align-items: center; font-size: 12.5px; font-weight: 700;
  padding: .5rem .9rem; border-radius: 999px;
  background: var(--sponsor-tombol, #13806B); color: #fff;
}
.eq-sponsor-tombol:hover { filter: brightness(1.06); }
.eq-sponsor-tombol:focus-visible { outline: 3px solid #A9CF5E; outline-offset: 2px; }
.eq-sponsor-hilangkan { font-size: 11.5px; font-weight: 600; color: var(--sponsor-hilangkan, #0F5C52); }
.eq-sponsor-hilangkan:hover { text-decoration: underline; }
:root[data-tema="gelap"] .eq-sponsor {
  --sponsor-garis: #2A3B40; --sponsor-latar: #132024; --sponsor-ikon-latar: rgba(169,207,94,.12);
  --sponsor-ikon: #A9CF5E; --sponsor-label: #8FA39C; --sponsor-judul: #E6F0EC; --sponsor-uraian: #A7B8B2;
  --sponsor-hilangkan: #A9CF5E;
}
</style>
