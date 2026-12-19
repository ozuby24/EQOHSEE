/**
 * Suara untuk asisten AI — dikte lewat mikrofon dan jawaban yang dibacakan.
 *
 * Semuanya memakai kemampuan peramban sendiri (Web Speech API), tanpa paket
 * tambahan dan tanpa server suara: tidak ada biaya, tidak ada yang perlu
 * dipasang di VPS.
 *
 * Yang perlu diketahui pemakainya:
 * - Dikte (SpeechRecognition) ada di Chrome, Edge, dan Safari — termasuk
 *   Chrome Android dan Safari iPhone. Firefox tidak punya, jadi tombolnya
 *   tidak ditampilkan di sana, bukan ditampilkan lalu gagal.
 * - Chrome dan Edge mengirim rekaman suara ke layanan pengenal suara
 *   penyedia perambannya untuk diubah menjadi teks. Teksnya tetap masuk ke
 *   kotak isian dulu dan tidak terkirim sebelum pemakai menekan tombol.
 * - Membacakan (speechSynthesis) memakai suara bahasa Indonesia yang ada di
 *   perangkat. Bila tidak ada, peramban memakai suara bawaannya.
 * - Mikrofon hanya bisa dipakai di https (atau localhost), dan tajuk
 *   Permissions-Policy harus mengizinkan `microphone=(self)`.
 */
import { onBeforeUnmount, ref } from 'vue';

const BAHASA = 'id-ID';

type Pengenal = {
  lang: string;
  continuous: boolean;
  interimResults: boolean;
  maxAlternatives: number;
  start(): void;
  stop(): void;
  abort(): void;
  onresult: ((e: any) => void) | null;
  onerror: ((e: any) => void) | null;
  onend: (() => void) | null;
};

function kelasPengenal(): (new () => Pengenal) | null {
  if (typeof window === 'undefined') return null;
  const w = window as any;
  return w.SpeechRecognition ?? w.webkitSpeechRecognition ?? null;
}

/** Pesan galat dikte dalam bahasa pemakai. */
function artiGalat(kode: string): string {
  switch (kode) {
    case 'not-allowed':
    case 'service-not-allowed':
      return 'Izin mikrofon ditolak. Izinkan mikrofon untuk situs ini di pengaturan peramban.';
    case 'audio-capture':
      return 'Mikrofon tidak ditemukan atau sedang dipakai aplikasi lain.';
    case 'network':
      return 'Pengenal suara butuh koneksi internet. Coba lagi saat sinyal lebih baik.';
    case 'language-not-supported':
      return 'Peramban ini belum mengenali bahasa Indonesia untuk dikte.';
    default:
      return 'Dikte berhenti. Coba lagi.';
  }
}

/**
 * Dikte ke kotak isian. `tambah` dipanggil dengan teks final setiap kali
 * satu kalimat selesai dikenali; `sementara` berisi tebakan yang masih
 * berjalan, untuk ditampilkan saja.
 */
export function useDikte(tambah: (teks: string) => void) {
  const Kelas = kelasPengenal();
  const didukung = !!Kelas && (typeof window === 'undefined' || window.isSecureContext !== false);
  const mendengar = ref(false);
  const sementara = ref('');
  const galat = ref<string | null>(null);
  let pengenal: Pengenal | null = null;

  function mulai() {
    if (!Kelas || mendengar.value) return;
    galat.value = null;
    sementara.value = '';

    const p = new Kelas();
    p.lang = BAHASA;
    p.continuous = true;
    p.interimResults = true;
    p.maxAlternatives = 1;

    p.onresult = (e: any) => {
      let antara = '';
      for (let i = e.resultIndex; i < e.results.length; i++) {
        const hasil = e.results[i];
        const teks = String(hasil[0]?.transcript ?? '');
        if (hasil.isFinal) {
          const rapi = teks.trim();
          if (rapi) tambah(rapi);
        } else {
          antara += teks;
        }
      }
      sementara.value = antara.trim();
    };
    p.onerror = (e: any) => {
      /* "no-speech" dan "aborted" bukan kesalahan pemakai: diam saja. */
      if (e?.error && e.error !== 'no-speech' && e.error !== 'aborted') {
        galat.value = artiGalat(e.error);
      }
    };
    p.onend = () => {
      mendengar.value = false;
      sementara.value = '';
      pengenal = null;
    };

    pengenal = p;
    try {
      p.start();
      mendengar.value = true;
    } catch {
      pengenal = null;
      galat.value = artiGalat('');
    }
  }

  function berhenti() {
    pengenal?.stop();
  }

  function alih() {
    mendengar.value ? berhenti() : mulai();
  }

  onBeforeUnmount(() => pengenal?.abort());

  return { didukung, mendengar, sementara, galat, mulai, berhenti, alih };
}

/** Teks jawaban tanpa tanda Markdown, supaya tidak ikut terbaca. */
export function teksLisan(isi: string): string {
  return isi
    .replace(/```[\s\S]*?```/g, ' ')
    .replace(/`([^`]*)`/g, '$1')
    .replace(/!?\[([^\]]*)\]\([^)]*\)/g, '$1')
    .replace(/https?:\/\/\S+/g, 'tautan')
    .replace(/^\s{0,3}#{1,6}\s+/gm, '')
    .replace(/^\s*[-*+]\s+/gm, '')
    .replace(/[*_~>|]/g, '')
    .replace(/\s+/g, ' ')
    .trim();
}

function suaraIndonesia(): SpeechSynthesisVoice | null {
  const semua = window.speechSynthesis.getVoices();
  return semua.find(v => v.lang === BAHASA)
    ?? semua.find(v => v.lang.toLowerCase().startsWith('id'))
    ?? null;
}

/** Membacakan teks. Hanya satu bacaan berjalan pada satu waktu. */
export function useBaca() {
  const didukung = typeof window !== 'undefined' && 'speechSynthesis' in window
    && typeof (window as any).SpeechSynthesisUtterance === 'function';
  const membaca = ref<string | number | null>(null);

  function berhenti() {
    if (!didukung) return;
    window.speechSynthesis.cancel();
    membaca.value = null;
  }

  function baca(isi: string, kunci: string | number = 'baca') {
    if (!didukung) return;
    const teks = teksLisan(isi);
    if (!teks) return;

    window.speechSynthesis.cancel();
    const u = new SpeechSynthesisUtterance(teks);
    u.lang = BAHASA;
    const v = suaraIndonesia();
    if (v) u.voice = v;
    u.onend = () => { if (membaca.value === kunci) membaca.value = null; };
    u.onerror = () => { if (membaca.value === kunci) membaca.value = null; };
    membaca.value = kunci;
    window.speechSynthesis.speak(u);
  }

  function alih(isi: string, kunci: string | number) {
    membaca.value === kunci ? berhenti() : baca(isi, kunci);
  }

  /* Daftar suara sebagian peramban baru terisi sesudah halaman dimuat. */
  if (didukung) window.speechSynthesis.getVoices();

  onBeforeUnmount(berhenti);

  return { didukung, membaca, baca, berhenti, alih };
}
