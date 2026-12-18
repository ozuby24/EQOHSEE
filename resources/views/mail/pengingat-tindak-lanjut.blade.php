<x-mail::message>
# Pengingat Tindak Lanjut Temuan Audit

Yth. Auditi **{{ $perusahaan->name }}**,

@if ($manual)
tim auditor mengingatkan {{ count($temuan) }} temuan audit SMKP berikut yang belum ditutup. Mohon sampaikan tindakan perbaikan beserta buktinya sebelum target penyelesaian.
@elseif ($lewat)
{{ count($temuan) }} temuan audit SMKP berikut belum ditutup, dan sebagian sudah melewati target penyelesaian. Mohon segera sampaikan tindakan perbaikan beserta buktinya.
@else
batas waktu tindak lanjut {{ count($temuan) }} temuan audit SMKP berikut sudah dekat. Mohon sampaikan tindakan perbaikan beserta buktinya sebelum target penyelesaian.
@endif

<x-mail::table>
| Temuan | Kategori | Target | Sisa waktu |
|:-------|:---------|:-------|:-----------|
@foreach ($temuan as $t)
| [{{ $t['nomor'] }}]({{ $t['url'] }}) · {{ $t['kode'] }} | {{ $t['kategori'] }} | {{ $t['target'] }} | {{ $t['sisa'] === null ? '-' : ($t['sisa'] < 0 ? 'lewat '.abs($t['sisa']).' hari' : $t['sisa'].' hari') }} |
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
@if ($manual)
Email ini dikirim dari {{ config('app.name') }} atas permintaan tim auditor. Jangan membalas email ini.
@else
Email ini dikirim otomatis dari {{ config('app.name') }} {{ $jadwal }} untuk setiap temuan yang belum ditutup. Jangan membalas email ini.
@endif
</x-mail::subcopy>
</x-mail::message>
