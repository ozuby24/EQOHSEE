<script setup lang="ts">
/*
  Pengguna & Peran aplikasi berkatalog. Akunnya akun EQOHSEE; yang diatur
  di sini hanya peran aplikasi ini (kolom users.{aplikasi}_role).
  Administrator EQOHSEE selalu berakses penuh.
*/
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';

const props = propHalaman();
const cari = ref('');
const sibuk = ref<number | null>(null);
const app = computed(() => props.aplikasi);

function atur(id: number, peran: string) {
  sibuk.value = id;
  router.put(`/${app.value.kunci}/pengguna/${id}`, { peran: peran || null }, { preserveScroll: true, onFinish: () => { sibuk.value = null; } });
}
const tampil = (u: any) => !cari.value || `${u.nama} ${u.email} ${u.jabatan ?? ''}`.toLowerCase().includes(cari.value.toLowerCase());
</script>

<template>
  <Head :title="`Pengguna & Peran · ${app.nama}`" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <input v-model="cari" type="search" placeholder="Cari nama, surel, jabatan" aria-label="Cari pengguna" class="pg-i">
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <Kartu :judul="`Peran ${app.nama}`" ket="Administrator EQOHSEE selalu berakses penuh" ikon="shield-check" warna="biru" rapat>
      <ul class="px-5 pb-4 grid gap-2 sm:grid-cols-2 text-[12.5px]">
        <li v-for="p in props.peran ?? []" :key="p.nilai" class="pg-peran"><b>{{ p.label.split(' — ')[0] }}</b><span>{{ p.label.split(' — ')[1] }}</span></li>
        <li class="pg-peran"><b>Bawaan</b><span>Akun tanpa peran: lihat dan tambah data, tanpa mengubah atau menghapus.</span></li>
      </ul>
    </Kartu>

    <Kartu judul="Pengguna" :ket="`${(props.akun ?? []).length} akun`" ikon="users" rapat>
      <div class="overflow-x-auto">
        <table class="w-full text-[12.5px] pg-tabel">
          <thead><tr><th>Nama</th><th>Jabatan</th><th>Peran {{ app.nama }}</th><th>Hak yang berlaku</th></tr></thead>
          <tbody class="divide-y divide-stone-100">
            <tr v-for="u in (props.akun ?? []).filter(tampil)" :key="u.id" :class="{ 'opacity-60': !u.aktif }">
              <td><p class="font-bold text-cam-ink">{{ u.nama }}</p><p class="text-[11px] text-stone-500">{{ u.email }}<template v-if="!u.aktif"> · nonaktif</template></p></td>
              <td>{{ u.jabatan || '—' }}</td>
              <td>
                <span v-if="u.admin" class="pg-admin">Administrator</span>
                <select v-else :value="u.peran ?? ''" class="pg-i" :disabled="sibuk === u.id" :aria-label="`Peran ${app.nama} ${u.nama}`" @change="atur(u.id, ($event.target as HTMLSelectElement).value)">
                  <option value="">Bawaan</option>
                  <option v-for="p in props.peran ?? []" :key="p.nilai" :value="p.nilai">{{ p.label.split(' — ')[0] }}</option>
                </select>
              </td>
              <td class="text-[11.5px] text-stone-600">{{ u.efektif }}</td>
            </tr>
            <tr v-if="!(props.akun ?? []).length"><td colspan="4" class="px-5 py-6 text-center text-stone-400">Belum ada pengguna di perusahaan ini.</td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>
  </div>
</template>

<style scoped>
.pg-i { border-radius: 10px; border: 1px solid #E7E5E4; font-size: 12.5px; padding: 6px 10px; min-width: 210px; background: #fff; }
.pg-peran { display: flex; flex-direction: column; gap: 2px; padding: 10px 12px; border-radius: 12px; background: #F7F9FC; border: 1px solid #E6ECF5; }
.pg-peran b { color: #12305A; }
.pg-peran span { color: #57534E; font-size: 11.5px; }
.pg-tabel thead th { text-align: left; font-size: 11px; font-weight: 700; color: #78716C; padding: 8px 12px; background: #FAFAF9; white-space: nowrap; }
.pg-tabel td { padding: 9px 12px; vertical-align: middle; }
.pg-tabel th:first-child, .pg-tabel td:first-child { padding-left: 20px; }
.pg-admin { display: inline-block; padding: 3px 10px; border-radius: 999px; background: #12305A; color: #fff; font-size: 11px; font-weight: 800; }
:root[data-tema="gelap"] .pg-i { background: #20272B; border-color: #2E373C; color: #D5DDE1; }
:root[data-tema="gelap"] .pg-peran { background: #20272B; border-color: #2E373C; }
:root[data-tema="gelap"] .pg-peran b { color: #BFD5FA; }
:root[data-tema="gelap"] .pg-peran span { color: #B4BEC3; }
:root[data-tema="gelap"] .pg-tabel thead th { background: #20272B; color: #93A1A8; }
</style>
