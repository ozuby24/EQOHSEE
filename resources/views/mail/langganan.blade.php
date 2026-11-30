<x-mail::message>
# {{ $judul }}

{{ $sapaan }}

@foreach ($paragraf as $p)
{{ $p }}

@endforeach
@if (count($rincian))
<x-mail::table>
| | |
|:--|--:|
@foreach ($rincian as $label => $nilai)
| {{ $label }} | **{{ $nilai }}** |
@endforeach
</x-mail::table>
@endif
@if ($tombol)
<x-mail::button :url="$tombol['url']">
{{ $tombol['label'] }}
</x-mail::button>
@endif

Salam,<br>
Tim {{ config('app.name') }}

<x-mail::subcopy>
{{ $catatan ?? 'Email ini dikirim otomatis oleh '.config('app.name').' untuk pemilik workspace. Jangan membalas email ini — hubungi kami lewat halaman Langganan bila ada pertanyaan.' }}
</x-mail::subcopy>
</x-mail::message>
