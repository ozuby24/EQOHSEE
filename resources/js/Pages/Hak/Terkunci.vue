<script setup lang="ts">
/**
 * Layar 402 — modul di luar paket workspace (FSD §13). Bukan galat: ini
 * ajakan. Menyebut modulnya, paket termurah yang membukanya, harganya,
 * dan satu langkah berikutnya yang paling masuk akal untuk akun ini.
 */
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import LencanaAnggota from '../../Components/LencanaAnggota.vue';
import { rupiah, type RingkasHak } from '../../anggota';

const props = defineProps<{
  nama: string;
  kunci: string;
  pembuka: { paket: string | null; nama: string | null; harga: number | null; tambahan: string | null; namaTambahan: string | null };
  ringkas: RingkasHak | null;
  bolehUjiCoba: boolean;
  pemilik: boolean;
  tautan: { harga: string; langganan: string; workspace: string; checkout: string | null };
  /** Batas uji coba (Update 35): bukan modul di luar paket, tetapi pintu yang terbuka sesudah membayar. */
  ujiCoba?: {
    alasan: 'kuota' | 'cetak' | 'lanjut'; uraian: string; sisaHari: number | null;
    paket: Array<{ kode: string; nama: string; harga: number | null; checkout: string }>;
  } | null;
}>();

const LENCANA: Record<string, string> = { SILVER: 'perak', GOLD: 'emas', DIAMOND: 'berlian', VVIP: 'vvip' };
const diDemo = computed(() => props.ringkas?.demo ?? false);
const tawaranUjiCoba = computed(() => props.ringkas?.ujiCoba ?? null);
</script>

<template>
  <Head :title="`${nama} terkunci`" />

  <div class="max-w-[760px] mx-auto">
    <!-- ══ Batas uji coba (Update 35) ══ -->
    <section v-if="ujiCoba" class="rounded-3xl bg-white border border-stone-100 shadow-card overflow-hidden">
      <div class="px-6 py-8 sm:px-10 text-white"
           style="background: linear-gradient(135deg, #072420 0%, #0F5C52 60%, #13806B 100%)">
        <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-cam-lime-light">
          Uji coba {{ ringkas?.namaPaket?.split(' — ')[0] ?? '' }}<template v-if="ujiCoba.sisaHari !== null"> · {{ ujiCoba.sisaHari }} hari lagi</template>
        </p>
        <h1 class="text-[26px] sm:text-[30px] font-extrabold mt-3 leading-tight">{{ nama }}</h1>
        <p class="text-[13.5px] text-white/80 mt-2 max-w-xl leading-relaxed">{{ ujiCoba.uraian }}</p>
      </div>

      <div class="px-6 py-6 sm:px-10">
        <p class="text-[12px] font-bold uppercase tracking-[0.14em] text-stone-500">Lanjutkan dengan berlangganan</p>
        <div class="mt-3 grid gap-3 sm:grid-cols-2">
          <div v-for="(p, i) in ujiCoba.paket" :key="p.kode"
               class="rounded-2xl border p-4 flex flex-col gap-3"
               :class="i === 0 ? 'border-cam-lime/50 bg-cam-lime-soft/40' : 'border-stone-200'">
            <div class="flex items-center gap-3">
              <LencanaAnggota :lencana="LENCANA[p.kode] ?? 'vvip'" :ukuran="34" />
              <div>
                <p class="text-[14px] font-bold text-cam-ink">{{ p.nama }}</p>
                <p v-if="p.harga" class="text-[12.5px] text-stone-600"><span class="num font-semibold text-cam-ink">{{ rupiah(p.harga) }}</span>/bulan</p>
              </div>
            </div>
            <a v-if="pemilik" :href="p.checkout"
               class="inline-flex justify-center rounded-xl px-4 py-2.5 text-[13px] font-bold transition"
               :class="i === 0 ? 'bg-cam-lime text-white hover:bg-cam-lime-dark' : 'border border-stone-200 text-cam-ink hover:bg-stone-50'">
              Bayar {{ p.nama.split(' — ')[0] }}
            </a>
          </div>
        </div>
        <p class="mt-4 text-[12px] text-stone-600 leading-relaxed">
          Data yang sudah Anda isi selama uji coba tetap ada, dan langsung terbuka penuh begitu pembayaran lunas —
          QRIS lewat gateway dikonfirmasi otomatis.
        </p>
        <p v-if="!pemilik" class="mt-2 text-[11.5px] text-stone-500">Minta pemilik workspace Anda untuk berlangganan.</p>
      </div>
    </section>

    <section v-else class="rounded-3xl bg-white border border-stone-100 shadow-card overflow-hidden">
      <div class="px-6 py-8 sm:px-10 text-white"
           style="background: linear-gradient(135deg, #072420 0%, #0F5C52 60%, #13806B 100%)">
        <div class="flex items-center gap-3">
          <span class="inline-grid place-items-center w-11 h-11 rounded-2xl bg-white/10">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <rect x="4.5" y="10.5" width="15" height="10" rx="2.2" /><path d="M8 10.5V7.8a4 4 0 0 1 8 0v2.7" />
            </svg>
          </span>
          <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-cam-lime-light">Tidak termasuk paket Anda</p>
        </div>
        <h1 class="text-[26px] sm:text-[30px] font-extrabold mt-4 leading-tight">{{ nama }}</h1>
        <p class="text-[13.5px] text-white/75 mt-2 max-w-xl leading-relaxed">
          Paket workspace Anda saat ini
          <strong class="text-white">{{ ringkas?.namaPaket ?? 'Bronze — Free' }}</strong>
          belum membuka modul ini. Data Anda tidak hilang — modulnya terbuka begitu paket yang sesuai aktif.
        </p>
      </div>

      <div class="px-6 py-6 sm:px-10 grid gap-5 sm:grid-cols-[1fr_auto] items-center">
        <div v-if="pembuka.paket" class="flex items-start gap-3">
          <LencanaAnggota :lencana="LENCANA[pembuka.paket] ?? 'vvip'" :ukuran="40" />
          <div>
            <p class="text-[12px] text-stone-500">Paket termurah yang membukanya</p>
            <p class="text-[16px] font-bold text-cam-ink">{{ pembuka.nama }}</p>
            <p v-if="pembuka.harga" class="text-[13px] text-stone-600 mt-0.5">
              mulai <span class="num font-semibold text-cam-ink">{{ rupiah(pembuka.harga) }}</span>/bulan
              <template v-if="pembuka.namaTambahan"> + add-on <strong>{{ pembuka.namaTambahan }}</strong></template>
            </p>
            <p v-else class="text-[13px] text-stone-600 mt-0.5">Harga sesuai kontrak — hubungi tim EQOHSEE.</p>
          </div>
        </div>

        <div class="flex flex-col gap-2 sm:items-end">
          <template v-if="diDemo">
            <a v-if="bolehUjiCoba" :href="tautan.workspace"
               class="inline-flex justify-center rounded-xl bg-cam-lime px-4 py-2.5 text-[13px] font-bold text-white hover:bg-cam-lime-dark">
              Coba {{ tawaranUjiCoba?.nama ?? 'Silver' }} gratis {{ tawaranUjiCoba?.hari ?? 7 }} hari
            </a>
            <a :href="tautan.harga" class="inline-flex justify-center rounded-xl border border-stone-200 px-4 py-2.5 text-[13px] font-bold text-cam-ink hover:bg-stone-50">
              Lihat paket
            </a>
          </template>
          <template v-else>
            <a v-if="pemilik && tautan.checkout" :href="tautan.checkout"
               class="inline-flex justify-center rounded-xl bg-cam-lime px-4 py-2.5 text-[13px] font-bold text-white hover:bg-cam-lime-dark">
              Upgrade ke {{ pembuka.nama?.split(' — ')[0] }}
            </a>
            <Link :href="tautan.langganan" class="inline-flex justify-center rounded-xl border border-stone-200 px-4 py-2.5 text-[13px] font-bold text-cam-ink hover:bg-stone-50">
              Kelola langganan
            </Link>
            <p v-if="!pemilik" class="text-[11.5px] text-stone-500 max-w-[220px] sm:text-right">
              Minta pemilik workspace Anda untuk meng-upgrade paket.
            </p>
          </template>
        </div>
      </div>
    </section>
  </div>
</template>
