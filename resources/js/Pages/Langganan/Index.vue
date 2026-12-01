<script setup lang="ts">
/** Langganan workspace: paket, periode, modul pilihan, add-on, tagihan, riwayat (FSD §13). */
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import LencanaAnggota from '../../Components/LencanaAnggota.vue';
import KartuPenawaran from '../../Components/KartuPenawaran.vue';
import { rupiah, rupiahRingkas, tanggal, WARNA_STATUS, type PaketHarga, type RingkasHak, type TambahanHarga } from '../../anggota';
import { propHalaman } from '../../halaman';

interface Data {
  ringkas: RingkasHak | null;
  workspace: boolean;
  pemilik: boolean;
  perusahaan: { nama: string; izin: string | null; demo: boolean } | null;
  langganan: {
    paket: string; nama: string; lencana: string; siklus: string; status: string; statusLabel: string;
    mulai: string; berakhir: string; sisaHari: number; tenggangSampai: string | null; terbatasSampai: string | null;
    otomatis: boolean; berikutnya: { nama: string; siklus: string } | null;
  } | null;
  modul: Array<{ kunci: string; nama: string; dikunciSampai: string | null; bolehGanti: boolean }>;
  modulAudit: Array<{ kunci: string; nama: string }>;
  tambahanAktif: Array<{ kode: string; nama: string; mulai: string }>;
  tambahanDijual: TambahanHarga[];
  paket: PaketHarga[];
  tagihan: Array<{ nomor: string; jenis: string; total: number; status: string; statusLabel: string; tanggal: string; periode: string | null; bayar: string | null; faktur: string }>;
  riwayat: Array<{ peristiwa: string; tanggal: string; paket: string | null; oleh: string }>;
  ujiCoba: { pernah: boolean; paket: string; nama: string; hari: number };
  tautan: Record<string, string>;
}

const props = propHalaman<Data>();
const L = computed(() => props.langganan);
const ganti = ref<{ dari: string; ke: string } | null>(null);
const sibuk = ref(false);

const lain = computed(() => props.modulAudit.filter((m) => !props.modul.some((x) => x.kunci === m.kunci)));
const peringkat = (kode: string) => ['BRONZE', 'SILVER', 'GOLD', 'DIAMOND', 'VVIP'].indexOf(kode);
const upgrade = computed(() => props.paket.filter((p) => p.beli && (!L.value || L.value.status === 'uji_coba' || peringkat(p.kode) > peringkat(L.value.paket))));

function kirim(url: string, data: Record<string, string | number | boolean> = {}) {
  sibuk.value = true;
  router.post(url, data, { preserveScroll: true, onFinish: () => { sibuk.value = false; ganti.value = null; } });
}
</script>

<template>
  <Head title="Langganan" />

  <div class="space-y-5">
    <!-- Penawaran lanjut personal sesudah uji coba (Update 33). -->
    <KartuPenawaran v-if="props.ringkas?.penawaran" :penawaran="props.ringkas.penawaran" />
    <!-- ══ Belum punya workspace (Bronze di perusahaan demo) ══ -->
    <section v-if="!props.workspace" class="rounded-2xl bg-white border border-stone-100 shadow-card p-6">
      <div class="flex items-start gap-4">
        <LencanaAnggota lencana="perunggu" :ukuran="40" />
        <div class="min-w-0 flex-1">
          <h2 class="text-[17px] font-extrabold text-cam-ink">Anda di paket Bronze — gratis</h2>
          <p class="text-[12.5px] text-stone-600 mt-1 leading-relaxed">
            Akun Anda berada di perusahaan demo: contoh modul audit dapat dibaca, tetapi tidak dapat diisi.
            Buat workspace untuk perusahaan Anda sendiri<template v-if="!props.ujiCoba.pernah"> dan dapatkan uji coba {{ props.ujiCoba.nama }} {{ props.ujiCoba.hari }} hari</template>.
          </p>
          <div class="flex flex-wrap gap-2 mt-4">
            <a :href="props.tautan.workspace" class="rounded-xl bg-cam-lime px-4 py-2.5 text-[13px] font-bold text-white hover:bg-cam-lime-dark">
              {{ props.ujiCoba.pernah ? 'Buat workspace' : `Buat workspace & coba ${props.ujiCoba.nama} ${props.ujiCoba.hari} hari` }}
            </a>
            <a :href="props.tautan.harga" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[13px] font-bold text-cam-ink hover:bg-stone-50">Lihat paket</a>
          </div>
        </div>
      </div>
    </section>

    <template v-else>
      <!-- ══ Ringkasan paket ══ -->
      <section class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
        <div class="p-5 sm:p-6 flex flex-col md:flex-row md:items-center gap-5">
          <div class="flex items-center gap-4 min-w-0 flex-1">
            <LencanaAnggota :lencana="L?.lencana ?? 'perunggu'" :status="L?.status" :sisa-hari="L?.sisaHari" :ukuran="48" />
            <div class="min-w-0">
              <p class="text-[11.5px] text-stone-500">{{ props.perusahaan?.nama }} · {{ props.perusahaan?.izin ?? 'Workspace' }}</p>
              <h2 class="text-[19px] font-extrabold text-cam-ink leading-tight">{{ L?.nama ?? 'Bronze — Free' }}</h2>
              <div class="flex flex-wrap items-center gap-2 mt-1.5">
                <span v-if="L" class="rounded-full border px-2.5 py-0.5 text-[11px] font-bold" :class="WARNA_STATUS[L.status]">{{ L.statusLabel }}</span>
                <span v-if="L" class="text-[12px] text-stone-600">
                  {{ L.siklus }} · berakhir {{ tanggal(L.berakhir) }} <template v-if="L.sisaHari">({{ L.sisaHari }} hari lagi)</template>
                </span>
                <span v-else class="text-[12px] text-stone-600">Belum berlangganan — modul di luar Bronze terkunci.</span>
              </div>
            </div>
          </div>
          <div v-if="props.pemilik" class="flex flex-wrap gap-2 md:justify-end">
            <button v-if="L && ['aktif', 'tenggang', 'terbatas'].includes(L.status) && L.siklus !== 'kontrak'" type="button"
                    class="rounded-xl bg-cam-lime px-4 py-2.5 text-[13px] font-bold text-white hover:bg-cam-lime-dark disabled:opacity-50"
                    :disabled="sibuk" @click="kirim(props.tautan.perpanjang)">Perpanjang sekarang</button>
            <a :href="props.tautan.harga" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[13px] font-bold text-cam-ink hover:bg-stone-50">
              {{ L ? 'Ubah paket' : 'Pilih paket' }}
            </a>
            <a :href="props.tautan.tim" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[13px] font-bold text-cam-ink hover:bg-stone-50">Anggota tim</a>
          </div>
        </div>

        <div v-if="L && (L.status === 'tenggang' || L.status === 'terbatas')" class="px-5 sm:px-6 py-3 border-t text-[12.5px]"
             :class="L.status === 'tenggang' ? 'bg-amber-50 border-amber-200 text-amber-900' : 'bg-rose-50 border-rose-200 text-rose-700'">
          <template v-if="L.status === 'tenggang'">Periode sudah berakhir. Akses penuh tetap berjalan sampai {{ tanggal(L.tenggangSampai) }} — bayar tagihan perpanjangan agar tidak masuk masa terbatas.</template>
          <template v-else>Masa terbatas: data hanya dapat dibaca dan diekspor sampai {{ tanggal(L.terbatasSampai) }}, lalu workspace kembali ke Bronze. Data tidak dihapus.</template>
        </div>
        <div v-if="L?.status === 'uji_coba'" class="px-5 sm:px-6 py-3 border-t bg-sky-50 border-sky-200 text-sky-800 text-[12.5px]">
          Uji coba {{ L.nama.split(' — ')[0] }} berakhir {{ tanggal(L.berakhir) }} — selama uji coba, audit berhenti di Berita Acara Tahap I.
          Pilih paket kapan saja: uji coba langsung berganti menjadi langganan berbayar saat lunas, dan seluruh data uji coba terbuka penuh.
        </div>
        <div v-if="L?.berikutnya" class="px-5 sm:px-6 py-3 border-t bg-stone-50 text-[12.5px] text-stone-700 flex flex-wrap items-center gap-2">
          Mulai {{ tanggal(L.berakhir) }} paket berubah ke <strong>{{ L.berikutnya.nama }}</strong> ({{ L.berikutnya.siklus }}).
          <button v-if="props.pemilik" type="button" class="font-semibold text-cam-orange hover:underline" :disabled="sibuk"
                  @click="kirim(props.tautan.batalTurun)">Batalkan perubahan</button>
        </div>
        <div v-if="L && props.pemilik && L.siklus !== 'kontrak' && L.status !== 'uji_coba'" class="px-5 sm:px-6 py-3 border-t border-stone-100 flex items-center gap-3 text-[12.5px] text-stone-600">
          <label class="inline-flex items-center gap-2 cursor-pointer">
            <input type="checkbox" class="accent-[#13806B]" :checked="L.otomatis" :disabled="sibuk"
                   @change="kirim(props.tautan.otomatis, { aktif: ($event.target as HTMLInputElement).checked })">
            Terbitkan tagihan perpanjangan otomatis 14 hari sebelum berakhir
          </label>
        </div>
      </section>

      <div class="grid gap-5 lg:grid-cols-2">
        <!-- ══ Modul audit pilihan ══ -->
        <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
          <header class="px-5 py-3.5 border-b border-stone-100">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Modul audit pilihan</h3>
            <p class="text-[11.5px] text-stone-500 mt-0.5">Termasuk paket. Diamond & VVIP membuka keenamnya.</p>
          </header>
          <ul v-if="props.modul.length" class="divide-y divide-stone-100">
            <li v-for="m in props.modul" :key="m.kunci" class="px-5 py-3 flex items-center gap-3 text-[12.5px]">
              <span class="min-w-0 flex-1 font-semibold text-cam-ink">{{ m.nama }}</span>
              <template v-if="props.pemilik">
                <button v-if="m.bolehGanti" type="button" class="font-semibold text-cam-orange hover:underline"
                        @click="ganti = { dari: m.kunci, ke: lain[0]?.kunci ?? '' }">Ganti</button>
                <span v-else class="text-[11px] text-stone-400">dapat diganti {{ tanggal(m.dikunciSampai) }}</span>
              </template>
            </li>
          </ul>
          <p v-else class="px-5 py-4 text-[12.5px] text-stone-500">
            {{ L?.paket === 'DIAMOND' || L?.paket === 'VVIP' ? 'Seluruh modul audit standar terbuka.' : 'Belum ada modul audit pilihan.' }}
          </p>
          <div v-if="ganti" class="px-5 py-4 border-t border-stone-100 bg-stone-50 flex flex-wrap items-center gap-2 text-[12.5px]">
            <span>Ganti ke</span>
            <select v-model="ganti.ke" aria-label="Modul audit pengganti" class="rounded-lg border-stone-200 text-[12.5px] py-1.5">
              <option v-for="m in lain" :key="m.kunci" :value="m.kunci">{{ m.nama }}</option>
            </select>
            <button type="button" class="rounded-lg bg-cam-lime px-3 py-1.5 font-bold text-white disabled:opacity-50" :disabled="sibuk || !ganti.ke"
                    @click="kirim(props.tautan.modul, { dari: ganti!.dari, ke: ganti!.ke })">Simpan</button>
            <button type="button" class="font-semibold text-stone-500" @click="ganti = null">Batal</button>
          </div>
        </section>

        <!-- ══ Add-on ══ -->
        <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
          <header class="px-5 py-3.5 border-b border-stone-100">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Add-on</h3>
            <p class="text-[11.5px] text-stone-500 mt-0.5">Paket Safety & ESG untuk Gold dan Diamond — prorata sampai akhir periode.</p>
          </header>
          <ul class="divide-y divide-stone-100">
            <li v-for="t in props.tambahanDijual" :key="t.kode" class="px-5 py-3 flex items-start gap-3 text-[12.5px]">
              <span class="min-w-0 flex-1">
                <span class="block font-semibold text-cam-ink">{{ t.nama }}</span>
                <span class="block text-[11px] text-stone-500 mt-0.5">{{ t.modul.join(' · ') }}</span>
              </span>
              <span v-if="t.aktif" class="rounded-full border px-2.5 py-0.5 text-[11px] font-bold" :class="WARNA_STATUS.aktif">Aktif</span>
              <button v-else-if="t.boleh && props.pemilik" type="button"
                      class="rounded-lg border border-cam-lime px-3 py-1.5 text-[12px] font-bold text-cam-lime-deep hover:bg-cam-lime-soft disabled:opacity-50 whitespace-nowrap"
                      :disabled="sibuk" @click="kirim(props.tautan.tambahan, { kode: t.kode })">
                Tambah · {{ rupiahRingkas(t.perkiraan ?? t.harga) }}
              </button>
              <span v-else class="num text-[11.5px] text-stone-400 whitespace-nowrap">{{ rupiah(t.harga) }}/bln</span>
            </li>
          </ul>
        </section>
      </div>

      <!-- ══ Upgrade ══ -->
      <section v-if="props.pemilik && upgrade.length" class="rounded-2xl bg-white border border-stone-100 shadow-card p-5">
        <h3 class="text-[13.5px] font-bold text-cam-ink">{{ L && L.status !== 'uji_coba' ? 'Upgrade paket' : 'Pilih paket' }}</h3>
        <div class="grid gap-3 sm:grid-cols-3 mt-3">
          <a v-for="p in upgrade" :key="p.kode" :href="`/harga/checkout/${p.slug}`"
             class="rounded-xl border border-stone-200 p-4 hover:border-cam-lime hover:bg-cam-lime-soft/30 transition">
            <span class="flex items-center gap-2">
              <LencanaAnggota :lencana="p.lencana" :ukuran="22" />
              <span class="text-[13.5px] font-extrabold text-cam-ink">{{ p.nama.split(' — ')[0] }}</span>
            </span>
            <span class="block num text-[12.5px] text-stone-600 mt-2">{{ rupiah(p.bulanan) }}/bulan</span>
            <span class="block text-[11px] text-stone-500 mt-1">{{ p.sorotan[0] }}</span>
          </a>
        </div>
      </section>

      <div class="grid gap-5 lg:grid-cols-[3fr_2fr]">
        <!-- ══ Tagihan ══ -->
        <section class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
          <header class="px-5 py-3.5 border-b border-stone-100 flex items-center justify-between gap-2">
            <h3 class="text-[13.5px] font-bold text-cam-ink">Tagihan</h3>
            <a :href="props.tautan.tagihan" class="text-[12px] font-semibold text-cam-lime-deep hover:underline">Semua tagihan →</a>
          </header>
          <div v-if="props.tagihan.length" class="overflow-x-auto">
            <table class="w-full min-w-[520px] text-[12.5px]">
              <tbody class="divide-y divide-stone-100">
                <tr v-for="t in props.tagihan" :key="t.nomor">
                  <td class="px-5 py-2.5"><span class="num font-semibold text-cam-ink">{{ t.nomor }}</span><span class="block text-[11px] text-stone-500">{{ t.jenis }} · {{ tanggal(t.tanggal) }}</span></td>
                  <td class="px-3 py-2.5 num font-semibold text-cam-ink whitespace-nowrap">{{ rupiah(t.total) }}</td>
                  <td class="px-3 py-2.5"><span class="rounded-full border px-2 py-0.5 text-[10.5px] font-bold whitespace-nowrap" :class="WARNA_STATUS[t.status]">{{ t.statusLabel }}</span></td>
                  <td class="px-5 py-2.5 text-right whitespace-nowrap"><a v-if="t.bayar" :href="t.bayar" class="font-bold text-cam-orange hover:underline">Bayar</a><a :href="t.faktur" target="_blank" rel="noopener" class="ml-3 font-semibold text-stone-500 hover:text-cam-ink hover:underline">{{ t.status === 'lunas' ? 'Kwitansi' : 'Faktur' }}</a></td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-else class="px-5 py-4 text-[12.5px] text-stone-500">Belum ada tagihan membership.</p>
        </section>

        <!-- ══ Riwayat ══ -->
        <section class="rounded-2xl bg-white border border-stone-100 shadow-card">
          <header class="px-5 py-3.5 border-b border-stone-100"><h3 class="text-[13.5px] font-bold text-cam-ink">Riwayat</h3></header>
          <ol v-if="props.riwayat.length" class="divide-y divide-stone-100">
            <li v-for="(r, i) in props.riwayat" :key="i" class="px-5 py-2.5 text-[12.5px]">
              <span class="font-semibold text-cam-ink">{{ r.peristiwa }}</span><template v-if="r.paket"> · {{ r.paket }}</template>
              <span class="block text-[11px] text-stone-500">{{ tanggal(r.tanggal) }} · oleh {{ r.oleh }}</span>
            </li>
          </ol>
          <p v-else class="px-5 py-4 text-[12.5px] text-stone-500">Belum ada riwayat.</p>
        </section>
      </div>

      <p v-if="!props.pemilik" class="text-[12px] text-stone-500 px-1">Hanya pemilik workspace yang dapat mengubah paket, add-on, dan modul pilihan.</p>
    </template>
  </div>
</template>
