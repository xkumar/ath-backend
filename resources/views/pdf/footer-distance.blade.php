{{-- the contact line of the internal distance PDF: the email, the website and the WhatsApp numbers are links --}}
@php
    $link = 'color: #050505; text-decoration: underline;';
    $email = 'info@acethehimalaya.com';
    $site = 'www.acethehimalaya.com';
    $phones = ['+977 9851233710', '+977 9851102225'];
@endphp
<table width="100%" style="border-top: 0.8pt solid #d8d8d2; font-family: inter; font-size: 7.5pt; color: #3a3a36;">
    <tr>
        <td width="86%" style="padding-top: 5pt; vertical-align: top;">Email: <a href="mailto:{{ $email }}" style="{{ $link }}">{{ $email }}</a> &nbsp;&middot;&nbsp; <a href="https://{{ $site }}" style="{{ $link }}">{{ $site }}</a> &nbsp;&middot;&nbsp; Mobile/WhatsApp: @foreach ($phones as $p)<a href="https://wa.me/{{ preg_replace('/\D+/', '', $p) }}" style="{{ $link }}">{{ $p }}</a>@if (! $loop->last), @endif @endforeach</td>
        <td width="14%" style="padding-top: 5pt; text-align: right; vertical-align: top;">Page {PAGENO} of {nbpg}</td>
    </tr>
</table>
