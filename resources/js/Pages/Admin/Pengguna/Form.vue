<script setup lang="ts">
/**
 * Formulir pengguna.
 *
 * Kata sandi dikirim kosong saat menyunting dan server membuangnya —
 * mengirimnya kosong sebagai nilai baru akan mengunci akun orang setiap
 * kali ada yang membetulkan nomor teleponnya.
 */
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import InputSandi from '../../../Components/InputSandi.vue';
import type { HalamanFormPengguna } from '../../../types';

const props = defineProps<HalamanFormPengguna>();

const form = useForm({ ...props.awal });

/* Kuota auditi audit SMKP (Aurorasys): paling banyak `maksAuditi` akun
   auditi aktif per perusahaan. Perusahaan asal auditi yang sedang diubah
   tetap boleh dipilih — akunnya sudah terhitung. */
const auditi = computed(() => form.audit_role === 'company' && !form.is_admin);
const terhitung = props.awal.audit_role === 'company' && !props.awal.is_admin && props.awal.active && props.awal.company_id !== ''
  ? String(props.awal.company_id) : null;
const terpakai = (id: string | number | boolean) => props.auditiAktif?.[String(id)] ?? 0;
const penuh = (id: string) => auditi.value && !!form.active && id !== terhitung && terpakai(id) >= props.maksAuditi;

function simpan() {
  if (props.tersimpan) form.put(props.tautan.simpan);
  else form.post(props.tautan.simpan);
}

const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-4 py-2.5 text-[13.5px] transition';
const label = 'block text-[11.5px] font-bold uppercase tracking-wide text-stone-500 mb-1.5';
const kepala = 'text-[10px] font-bold uppercase tracking-[0.15em] text-stone-400';
</script>

<template>
  <Head :title="judul" />

  <div class="max-w-2xl mx-auto">
    <form class="bg-white rounded-2xl shadow-card border border-stone-100 p-6 space-y-6"
          @submit.prevent="simpan">

      <div v-if="Object.keys(form.errors).length"
           class="rounded-xl bg-red-50 border border-red-100 text-red-700 px-4 py-3 text-[12.5px]">
        <ul class="space-y-0.5">
          <li v-for="(pesan, k) in form.errors" :key="k">• {{ pesan }}</li>
        </ul>
      </div>

      <div class="space-y-4">
        <p :class="kepala">Identitas</p>
        <div class="grid sm:grid-cols-2 gap-4">
          <div>
            <label :class="label">Nama lengkap</label>
            <input v-model="form.name" :class="isian">
          </div>
          <div>
            <label :class="label">Email</label>
            <input v-model="form.email" type="email" :class="isian">
          </div>
        </div>
        <div>
          <label :class="label">
            Kata sandi <template v-if="tersimpan">(kosongkan bila tidak diubah)</template>
          </label>
          <InputSandi v-model="form.password" autocomplete="new-password" :kelas="isian" />
          <p class="text-[11px] text-stone-400 mt-1">
            Minimal 8 karakter. Default bila kosong: <code class="text-cam-lime-deep">password</code>
          </p>
        </div>
      </div>

      <div class="space-y-4 pt-1">
        <p :class="kepala">Peran &amp; Akses</p>
        <div class="grid sm:grid-cols-2 gap-4">
          <div>
            <label :class="label">Peran LMS</label>
            <select v-model="form.lms_role" :class="isian" aria-label="Peran LMS">
              <option value="">— tanpa peran —</option>
              <option v-for="o in opsi.lms" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
            </select>
          </div>
          <div>
            <label :class="label">Peran Audit</label>
            <select v-model="form.audit_role" :class="isian" aria-label="Peran Audit">
              <option value="">— tanpa peran —</option>
              <option v-for="o in opsi.audit" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
            </select>
          </div>
        </div>

        <div>
          <label :class="label">Peran OHSE</label>
          <select v-model="form.ohse_role" :class="isian" aria-label="Peran OHSE">
            <option value="">— tanpa peran —</option>
            <option v-for="o in (opsi.ohse ?? [])" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
          <p class="text-[11px] text-stone-500 mt-1">
            Hanya tim OHSE yang menerbitkan kartu masuk dan meloloskan pengajuan MCU.
            Tahap sebelumnya membubuhkan paraf, dan paraf tidak menerbitkan apa pun.
            <b>Paramedis</b> memaraf tahap pembacaan hasil MCU — sengaja tidak dapat
            dirangkap tim OHSE, supaya yang membaca hasil bukan yang memutuskannya.
          </p>
        </div>

        <div>
          <label :class="label">Peran Energi &amp; Karbon</label>
          <select v-model="form.energi_role" :class="isian" aria-label="Peran Energi dan Karbon">
            <option value="">— tanpa peran (input lapangan) —</option>
            <option v-for="o in (opsi.energi ?? [])" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
          <p class="text-[11px] text-stone-500 mt-1">
            Menentukan siapa yang memverifikasi dan mengunci data energi, mengelola registri faktor emisi,
            menyusun laporan ESDM/GRK, dan membuka dasbor kontrol direksi.
          </p>
        </div>

        <div>
          <label :class="label">Peran MERANTI</label>
          <select v-model="form.meranti_role" :class="isian" aria-label="Peran MERANTI">
            <option value="">— bawaan (lihat &amp; tambah data) —</option>
            <option v-for="o in (opsi.meranti ?? [])" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
          <p class="text-[11px] text-stone-500 mt-1">
            Aplikasi Reklamasi &amp; Nursery. Data Master mengelola data master, peran, log, dan impor;
            EMC boleh mengubah dan menghapus; Manager hanya melihat.
          </p>
        </div>

        <div>
          <label :class="label">Peran PROPERTIA</label>
          <select v-model="form.propertia_role" :class="isian" aria-label="Peran PROPERTIA">
            <option value="">— bawaan (lihat &amp; tambah data) —</option>
            <option v-for="o in (opsi.propertia ?? [])" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
          <p class="text-[11px] text-stone-500 mt-1">
            Aplikasi developer perumahan. Pengelola mengelola data master, peran, dan log;
            staf boleh mengubah dan menghapus; pemantau hanya melihat.
          </p>
        </div>

        <div>
          <label :class="label">Peran Crocolie Garage</label>
          <select v-model="form.crocolie_role" :class="isian" aria-label="Peran Crocolie Garage">
            <option value="">— bawaan (lihat &amp; tambah data) —</option>
            <option v-for="o in (opsi.crocolie ?? [])" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
          <p class="text-[11px] text-stone-500 mt-1">
            Toko thrift. Pemilik mengelola voucher, kategori, peran, dan log; tim kemas hanya memajukan
            pesanan di antrean; pemantau hanya melihat.
          </p>
        </div>

        <div>
          <label :class="label">Peran OHSEC Statistik</label>
          <select v-model="form.statistik_role" :class="isian" aria-label="Peran OHSEC Statistik">
            <option value="">— bawaan (lihat &amp; tambah data) —</option>
            <option v-for="o in (opsi.statistik ?? [])" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
          <p class="text-[11px] text-stone-500 mt-1">
            Statistik K3 tambang. KTT/PJO menyetujui jam kerja, mengunci periode, dan mengesahkan laporan;
            HSE memverifikasi; dokter memegang data medis (diagnosis, spell, PAK); pemantau hanya melihat.
          </p>
        </div>

        <div>
          <label :class="label">Peran MOHIS</label>
          <select v-model="form.mohis_role" :class="isian" aria-label="Peran MOHIS">
            <option value="">— tanpa akses —</option>
            <option v-for="o in (opsi.mohis ?? [])" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
          </select>
          <p class="text-[11px] text-stone-500 mt-1">
            Kesehatan kerja tambang. Data medis pekerja hanya terbuka bagi dokter dan paramedis; HSE, HR,
            dan manajemen melihat status kelayakan atau angka agregat. Beri peran seperlunya — tanpa peran,
            akun ini tidak dapat membuka MOHIS sama sekali.
          </p>
        </div>
        <div>
          <label :class="label">Perusahaan</label>
          <select v-model="form.company_id" :class="isian" aria-label="Perusahaan" :required="auditi">
            <option value="">— tidak ada —</option>
            <option v-for="c in opsi.perusahaan" :key="c.nilai" :value="c.nilai" :disabled="penuh(c.nilai)">
              {{ c.label }}{{ penuh(c.nilai) ? ` — auditi penuh ${terpakai(c.nilai)}/${maksAuditi}` : '' }}
            </option>
          </select>
          <p v-if="auditi && form.company_id !== ''" class="text-[11px] text-stone-500 mt-1">
            Auditi aktif di perusahaan ini: {{ terpakai(form.company_id) + (form.active ? 1 : 0) }} dari {{ maksAuditi }} (termasuk akun ini).
          </p>
          <p v-else-if="auditi" class="text-[11px] text-stone-500 mt-1">
            Auditi wajib ditempatkan pada perusahaannya — paling banyak {{ maksAuditi }} akun auditi aktif per IUP/PJP.
          </p>
        </div>

        <div class="flex flex-wrap gap-5 pt-1">
          <label class="flex items-center gap-2.5 text-[13px] text-stone-600 cursor-pointer">
            <input v-model="form.is_admin" type="checkbox" :disabled="props.bolehAdmin === false"
                   class="rounded border-stone-300 accent-[color:var(--eq-aksen,#13806B)] disabled:opacity-40">
            <span class="font-semibold">Administrator</span>
            <span class="text-[11px] text-stone-400">
              {{ props.bolehAdmin === false ? '(hanya superadmin yang dapat mengubah)' : '(akses penuh semua modul)' }}
            </span>
          </label>
          <label class="flex items-center gap-2.5 text-[13px] text-stone-600 cursor-pointer">
            <input v-model="form.active" type="checkbox"
                   class="rounded border-stone-300 accent-[color:var(--eq-aksen,#13806B)]">
            <span class="font-semibold">Akun aktif</span>
          </label>
        </div>
      </div>

      <div class="space-y-4 pt-1">
        <p :class="kepala">Data Pegawai</p>
        <div class="grid sm:grid-cols-2 gap-4">
          <div>
            <label :class="label">NRP / NIK</label>
            <input v-model="form.employee_id" :class="isian">
          </div>
          <div>
            <label :class="label">Jabatan</label>
            <select v-model="form.position" :class="isian" aria-label="Jabatan">
              <option value="">— pilih jabatan —</option>
              <option v-for="j in opsi.jabatan" :key="j" :value="j">{{ j }}</option>
            </select>
            <p class="text-[10.5px] text-stone-400 mt-1">Menentukan golongan &amp; target KPI.</p>
          </div>
          <div>
            <label :class="label">Departemen</label>
            <input v-model="form.department" list="dlDeptAdmin" :class="isian">
            <datalist id="dlDeptAdmin">
              <option v-for="d in opsi.departemen" :key="d" :value="d" />
            </datalist>
          </div>
          <div>
            <label :class="label">Telepon</label>
            <input v-model="form.phone" :class="isian">
          </div>
        </div>
      </div>

      <div class="flex items-center gap-3 pt-1">
        <button type="submit" :disabled="form.processing"
                class="lime-gradient shadow-glow rounded-xl text-white px-5 py-2.5 text-[12.5px]
                       font-bold hover:brightness-105 transition disabled:opacity-40">
          {{ form.processing ? 'Menyimpan…' : 'Simpan' }}
        </button>
        <a :href="tautan.batal" class="text-[12.5px] font-semibold text-stone-400 hover:text-cam-ink">Batal</a>
      </div>
    </form>
  </div>
</template>
