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
    @if ($kind === 'confirmation')
        <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px"><tr><td style="padding:0 4px 12px;{{ $font }};font-size:12px;line-height:18px;color:#7a7a72;font-style:italic">This message was sent from a notification-only email address that does not accept incoming email. Please do not reply to this message. If you have any questions, please email us at <a href="mailto:{{ $contactEmail }}" style="color:#7a7a72">{{ $contactEmail }}</a>.</td></tr></table>
    @endif
    <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden">
        <tr><td align="center" style="background:#050505;padding:20px 28px">
            <img src="{{ asset('images/email-logo.png') }}" alt="Ace the Himalaya" width="97" height="60" style="display:block;margin:0 auto;border:0;outline:none;width:97px;height:60px">
        </td></tr>
        <tr><td style="height:4px;background:#EFBF04;font-size:0;line-height:0">&nbsp;</td></tr>
        <tr><td class="em-body" style="padding:28px 28px 8px;{{ $p }}">{!! $body !!}</td></tr>
        <tr><td style="padding:16px 28px 20px"><table role="presentation" cellpadding="0" cellspacing="0"><tr>
            <td style="background:#fbf3cc;border-radius:8px;padding:8px 14px;{{ $font }};font-size:13px;line-height:18px;color:#141414"><b>REF ID</b>&nbsp; {{ $ref }}</td>
            @if ($kind === 'admin')
                @if ($ip)
                    <td width="8"></td>
                    <td style="background:#f4f4f2;border-radius:8px;padding:8px 14px;{{ $font }};font-size:13px;line-height:18px;color:#444"><b>IP</b>&nbsp; <a href="https://ipinfo.io/{{ urlencode($ip) }}" target="_blank" rel="noopener" style="color:#141414;text-decoration:underline">{{ $ip }}</a></td>
                @endif
                <td width="8"></td>
                <td style="background:#f4f4f2;border-radius:8px;padding:8px 14px;{{ $font }};font-size:13px;line-height:18px;color:#444">{{ $when }}</td>
            @endif
        </tr></table></td></tr>
        @if (count($rows))
            <tr><td style="padding:0 28px"><div style="height:1px;background:#e4e4e0"></div></td></tr>
            @if ($kind === 'confirmation')
                <tr><td style="padding:20px 28px 4px;{{ $p }}">These are the details you submitted to us.</td></tr>
            @endif
            <tr><td><table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                @foreach ($rows as $i => $r)
                    <tr><td style="padding:14px 28px;{{ $loop->last ? '' : 'border-bottom:1px solid #ececea;' }}">
                        <div style="{{ $font }};font-size:13px;line-height:18px;color:#7a7a72;font-weight:600">{{ $r['label'] }}</div>
                        <div style="{{ $font }};font-size:16px;line-height:24px;color:#141414;margin-top:2px">{!! $r['html'] !!}</div>
                    </td></tr>
                @endforeach
            </table></td></tr>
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
