<script setup lang="ts">
/**
 * Pendaftaran akun demo lewat tautan sekali pakai (PASANG Update 52).
 *
 * Datanya sama dengan yang biasa ditanyakan tim penjualan lewat WhatsApp:
 * perusahaan, bidang usaha, PIC, jabatan, surel, kontak, modul yang
 * diminati, dan kebutuhan. Pendaftar membuat sandinya sendiri — tidak ada
 * sandi demo bersama.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import InputSandi from '../../Components/InputSandi.vue';

defineOptions({ layout: GuestLayout });

const props = defineProps<{
  berlaku: boolean;
  masuk?: boolean;
  lamaHari?: number;
  tautanSampai?: string;
  bidang?: string[];
  modul?: Record<string, string>;
  sandiMinimal?: number;
  kirimKe?: string;
}>();

const form = useForm({
  nama_perusahaan: '', bidang_usaha: '', nama_pic: '', jabatan: '',
  email: '', kontak: '', modul_diminati: [] as string[], kebutuhan: '',
  password: '', password_confirmation: '',
});

function daftar() {
  if (!props.kirimKe) return;
  form.post(props.kirimKe, { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
  <Head title="Daftar akun demo" />

  <template v-if="!props.berlaku">
    <h2 class="auth-judul">Tautan tidak berlaku</h2>
    <p class="auth-ket mb-6">
      Tautan pendaftaran demo ini sudah dipakai, sudah lewat 24 jam, atau dicabut. Minta tautan baru kepada tim EQOHSEE.
    </p>
    <Link href="/login" class="auth-tombol inline-flex items-center justify-center">Ke halaman masuk</Link>
  </template>

  <template v-else>
    <h2 class="auth-judul">Coba EQOHSEE</h2>
    <p class="auth-ket mb-6">
      Isi data di bawah untuk membuat akun demo. Akun ini membuka semua modul dengan data contoh selama {{ props.lamaHari }} hari.
      Tautan ini berlaku sampai {{ props.tautanSampai }} dan hanya dapat dipakai sekali.
    </p>

    <div v-if="props.masuk" class="mb-4 rounded-xl bg-amber-50 border border-amber-100 text-amber-800 px-4 py-3 text-[12.5px]">
      Anda sedang masuk dengan akun lain. Keluar lebih dulu, lalu buka tautan ini lagi.
    </div>

    <div v-if="Object.keys(form.errors).length" class="mb-4 rounded-xl bg-red-50 border border-red-100 text-red-700 px-4 py-3 text-[12.5px]">
      <ul class="space-y-0.5"><li v-for="(pesan, k) in form.errors" :key="k">• {{ pesan }}</li></ul>
    </div>

    <form class="space-y-4" @submit.prevent="daftar">
      <div class="grid gap-4 xl:grid-cols-2 xl:gap-3">
        <div>
          <label class="label" for="demo-perusahaan">Nama perusahaan</label>
          <input id="demo-perusahaan" v-model="form.nama_perusahaan" required maxlength="150" autocomplete="organization" class="input">
        </div>
        <div>
          <label class="label" for="demo-bidang">Bidang usaha</label>
          <select id="demo-bidang" v-model="form.bidang_usaha" required class="input">
            <option value="">Pilih bidang usaha</option>
            <option v-for="b in props.bidang" :key="b" :value="b">{{ b }}</option>
          </select>
        </div>
      </div>

      <div class="grid gap-4 xl:grid-cols-2 xl:gap-3">
        <div>
          <label class="label" for="demo-pic">Nama PIC</label>
          <input id="demo-pic" v-model="form.nama_pic" required maxlength="150" autocomplete="name" class="input">
        </div>
        <div>
          <label class="label" for="demo-jabatan">Jabatan</label>
          <input id="demo-jabatan" v-model="form.jabatan" required maxlength="100" autocomplete="organization-title" class="input">
        </div>
      </div>

      <div class="grid gap-4 xl:grid-cols-2 xl:gap-3">
        <div>
          <label class="label" for="demo-email">Surel</label>
          <input id="demo-email" v-model="form.email" type="email" required maxlength="150" autocomplete="username" class="input">
        </div>
        <div>
          <label class="label" for="demo-kontak">Nomor kontak (WhatsApp)</label>
          <input id="demo-kontak" v-model="form.kontak" type="tel" required maxlength="30" autocomplete="tel" class="input" placeholder="0812 3456 7890">
        </div>
      </div>

      <fieldset>
        <legend class="label">Modul yang ingin dicoba</legend>
        <div class="grid gap-x-4 gap-y-1.5 sm:grid-cols-2 max-h-56 overflow-y-auto rounded-xl border border-[#D9DEE4] p-3">
          <label v-for="(nama, kunci) in props.modul" :key="kunci" class="inline-flex items-center gap-2 text-[13px] text-[#0F1720]">
            <input v-model="form.modul_diminati" type="checkbox" :value="kunci" class="rounded border-stone-300">{{ nama }}
          </label>
        </div>
        <p class="petunjuk">Semua modul tetap terbuka. Pilihan ini membantu kami menyiapkan pendampingan.</p>
      </fieldset>

      <div>
        <label class="label" for="demo-kebutuhan">Kebutuhan <span class="normal-case font-normal tracking-normal">(opsional)</span></label>
        <textarea id="demo-kebutuhan" v-model="form.kebutuhan" rows="3" maxlength="2000" class="input" placeholder="Mis. audit SMKP internal untuk 3 kontraktor, pelaporan bahaya dari lapangan"></textarea>
      </div>

      <div>
        <div class="grid gap-4 xl:grid-cols-2 xl:gap-3">
          <div><label class="label" for="demo-sandi">Kata sandi</label><InputSandi id="demo-sandi" v-model="form.password" required autocomplete="new-password" kelas="input" label="baru" /></div>
          <div><label class="label" for="demo-ulangi">Ulangi kata sandi</label><InputSandi id="demo-ulangi" v-model="form.password_confirmation" required autocomplete="new-password" kelas="input" label="ulangan" /></div>
        </div>
        <p class="petunjuk">Minimal {{ props.sandiMinimal }} huruf. Kata sandi ini hanya untuk Anda.</p>
      </div>

      <button type="submit" :disabled="form.processing || props.masuk" class="auth-tombol">
        {{ form.processing ? 'Menyiapkan akun…' : 'Buat akun demo' }}
      </button>
    </form>
  </template>
</template>

<style scoped>
.label { display:block; margin-bottom:.4rem; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.08em; color:#5E6875 }
.input { width:100%; min-height:46px; border:1px solid #D9DEE4; border-radius:.75rem; background:#fff; padding:.65rem 1rem; font-size:14.5px; color:#0F1720; transition:box-shadow .15s,border-color .15s }
.input:focus { outline:none; border-color:var(--eq-aksen); box-shadow:0 0 0 3px color-mix(in srgb, var(--eq-aksen) 18%, transparent) }
.petunjuk { margin:.45rem 0 0; font-size:11.5px; line-height:1.5; color:#5E6875 }
</style>
