@php
    $font = 'font-family:Inter,Arial,Helvetica,sans-serif';
    $p = $font.';font-size:15px;line-height:24px;color:#444';
@endphp
<!doctype html>
<html>
<head><meta charset="utf-8"><meta name="format-detection" content="telephone=no,address=no,email=no,date=no,url=no"><meta name="x-apple-disable-message-reformatting"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $subject }}</title>
<style>
    .em-body p{margin:0 0 12px}
    .em-body p:last-child{margin-bottom:0}
    .em-body a{color:#141414}
    /* the head office block has no links: mail programs that turn phone numbers and addresses into links are told to leave them as plain text */
    a[x-apple-data-detectors],.em-foot a:not(.em-site),u + #body .em-foot a:not(.em-site),#MessageViewBody .em-foot a:not(.em-site){color:inherit!important;text-decoration:none!important;font-size:inherit!important;font-family:inherit!important;font-weight:inherit!important;line-height:inherit!important;pointer-events:none}
</style></head>
<body id="body" style="margin:0;padding:0;background:#f4f4f2;{{ $font }};color:#141414">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f2;padding:24px 12px">
<tr><td align="center">
    @if (false)   {{-- the booking email invites replies (they reach the team), so the form emails' "do not reply" line is left out --}}
        <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px"><tr><td style="padding:0 4px 12px;{{ $font }};font-size:12px;line-height:18px;color:#7a7a72;font-style:italic">This message was sent from a notification-only email address that does not accept incoming email. Please do not reply to this message. If you have any questions, please email us at <a href="mailto:{{ $contactEmail }}" style="color:#7a7a72">{{ $contactEmail }}</a>.</td></tr></table>
    @endif
    <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden">
        <tr><td align="center" style="background:#050505;padding:20px 28px">
            <img src="{{ asset('images/email-logo.png') }}" alt="Ace the Himalaya" width="97" height="60" style="display:block;margin:0 auto;border:0;outline:none;width:97px;height:60px">
        </td></tr>
        <tr><td style="height:4px;background:#EFBF04;font-size:0;line-height:0">&nbsp;</td></tr>
@php
    $marker = 'margin:28px 0 4px;padding:0 0 8px;border-bottom:2px solid #EFBF04';
    $at = strpos($body, '<h3 style="'.$marker);
    $intro = $at === false ? $body : substr($body, 0, $at);
    $details = $at === false ? '' : substr($body, $at);
@endphp
        <tr><td class="em-body" style="padding:28px 28px 0;{{ $p }}">{!! $intro !!}</td></tr>
        @if ($kind === 'admin')
        {{-- the chips wrap onto the next line on a phone instead of making the email wider than the screen --}}
        <tr><td style="padding:16px 28px 12px;font-size:0;line-height:0">
            @php $chip = 'display:inline-block;margin:0 8px 8px 0;border-radius:8px;padding:8px 14px;'.$font.';font-size:13px;line-height:18px'; @endphp
            @if ($ref)<span style="{{ $chip }};background:#fbf3cc;color:#141414"><b>REF ID</b>&nbsp; {{ $ref }}</span>@endif
            @if ($payRef)<span style="{{ $chip }};background:#f4f4f2;color:#444"><b>PAY ID</b>&nbsp; {{ $payRef }}</span>@endif
            <span style="{{ $chip }};background:#f4f4f2;color:#444">{{ $when }}</span>
        </td></tr>
        @endif
        @if ($details !== '')
            <tr><td class="em-body" style="padding:0 28px 8px;{{ $p }}">{!! $details !!}</td></tr>
        @endif
        <tr><td style="height:16px;font-size:0;line-height:0">&nbsp;</td></tr>
        <tr><td class="em-foot" style="background:#050505;padding:28px;{{ $font }};font-size:13px;line-height:22px;color:#d8d8d2;text-align:center">
            @if ($footer['address'] || count($footer['landlines']) || count($footer['sos']))
                <div style="color:#fff;font-weight:700;font-size:14px;margin-bottom:4px">Head Office</div>
                @if ($footer['address']){!! nl2br(e($footer['address'])) !!}<br>@endif
                @if (count($footer['landlines']))Tel: {{ implode(', ', $footer['landlines']) }}<br>@endif
                @if (count($footer['sos']))Emergency SOS: {{ implode(' and ', $footer['sos']) }} (24/7)@endif
            @endif
            @if (count($footer['team']))
                <div style="height:1px;background:#2a2a28;margin:18px 0"></div>
                <div style="color:#fff;font-weight:700;font-size:14px;margin-bottom:4px">Speak with our team</div>
                @foreach ($footer['team'] as $m){{ $m['name'] }}: {{ $m['phone'] }}<br>@endforeach
            @endif
            <div style="margin-top:18px"><a class="em-site" href="{{ $siteUrl }}" style="color:#EFBF04;font-size:15px;font-weight:600;text-decoration:none">{{ $siteHost }}</a></div>
        </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
