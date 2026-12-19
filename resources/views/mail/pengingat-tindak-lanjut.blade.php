<x-mail::message>
# Pengingat Tindak Lanjut Temuan Audit

Yth. {{ $nama !== '' ? $nama.' — ' : '' }}{{ $auditi ? 'Auditi' : 'Penanggung jawab tindak lanjut' }} **{{ $perusahaan->name }}**,

@if ($pic !== '')
tim auditor mengingatkan {{ count($temuan) }} temuan audit SMKP berikut dengan penanggung jawab (PIC) **{{ $pic }}** belum ditutup{{ $lewat ? ' — '.$lewat.' di antaranya sudah melewati batas waktu' : '' }}. Mohon sampaikan tindakan perbaikan beserta buktinya agar temuan dapat diverifikasi dan ditutup.
@else
batas waktu tindak lanjut {{ count($temuan) }} temuan audit SMKP berikut sudah dekat. Mohon sampaikan tindakan perbaikan beserta buktinya sebelum target penyelesaian.
@endif

<x-mail::table>
| Temuan | Kategori | Target | Sisa waktu |
|:-------|:---------|:-------|:-----------|
@foreach ($temuan as $t)
| [{{ $t['nomor'] }}]({{ $t['url'] }}) · {{ $t['kode'] }} | {{ $t['kategori'] }} | {{ $t['target'] }} | {{ $t['sisa'] === null ? '—' : ($t['sisa'] < 0 ? 'Terlambat '.abs($t['sisa']).' hari' : $t['sisa'].' hari') }} |
@endforeach
</x-mail::table>

@foreach ($temuan as $t)
**{{ $t['nomor'] }} · {{ $t['kode'] }}** ({{ $t['audit'] }}, status {{ $t['status'] }})<br>
{{ \Illuminate\Support\Str::limit($t['uraian'], 300) }}

@endforeach
<x-mail::button :url="$daftar">
Buka Tindak Lanjut Temuan
</x-mail::button>

Abaikan email ini bila tindak lanjutnya sudah dikirim — auditor akan memverifikasi lalu menutup temuannya. Bila target penyelesaian perlu disesuaikan, hubungi tim auditor.

Salam,<br>
Tim Audit SMKP — {{ config('app.name') }}

<x-mail::subcopy>
@if ($pic !== '')
Email ini dikirim tim auditor melalui tombol Kirim pengingat (PIC {{ $pic }}) di {{ config('app.name') }}. Pengingat terjadwal tetap berjalan. Jangan membalas email ini.
@elseif ($auditi)
Email ini dikirim otomatis ke akun auditi {{ $perusahaan->name }} di {{ config('app.name') }} {{ $jadwal }} sebelum batas waktu tindak lanjut setiap temuan. Jangan membalas email ini.
@else
Email ini dikirim otomatis {{ $jadwal }} sebelum batas waktu tindak lanjut kepada penerima yang ditetapkan auditor untuk temuan {{ $perusahaan->name }} di {{ config('app.name') }}. Jangan membalas email ini.
@endif
</x-mail::subcopy>
</x-mail::message>
