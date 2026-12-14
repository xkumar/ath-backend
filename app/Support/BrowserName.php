<?php

namespace App\Support;

/**
 * "Chrome 150 on macOS" from the text a browser sends about itself. That text names several browsers for old
 * compatibility reasons (Mozilla, AppleWebKit, Chrome, Safari...), so the order of the checks matters.
 */
class BrowserName
{
    /** The pattern that gives a browser away => its name. The first match wins: the special ones also say "Chrome" or "Safari". */
    private const BROWSERS = [
        '~(?:Edg|EdgA|EdgiOS)/(\d+)~' => 'Edge',
        '~(?:OPR|OPiOS)/(\d+)~' => 'Opera',
        '~SamsungBrowser/(\d+)~' => 'Samsung Internet',
        '~FBAV/(\d+)~' => 'Facebook app',
        '~Instagram (\d+)~' => 'Instagram app',
        '~(?:Firefox|FxiOS)/(\d+)~' => 'Firefox',
        '~(?:Chrome|CriOS)/(\d+)~' => 'Chrome',
        '~Version/(\d+)[\d.]* .*Safari/~' => 'Safari',
    ];

    /** iPhone and Android come first: their text also says "Mac OS X" and "Linux". */
    private const SYSTEMS = ['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac OS X' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'];

    /** The text itself when neither the browser nor the system can be told. */
    public static function describe(?string $agent): ?string
    {
        if (blank($agent)) {
            return null;
        }
        $browser = null;
        foreach (self::BROWSERS as $pattern => $name) {
            if (preg_match($pattern, $agent, $m)) {
                $browser = $name.' '.$m[1];
                break;
            }
        }
        $system = null;
        foreach (self::SYSTEMS as $mark => $name) {
            if (str_contains($agent, $mark)) {
                $system = $name;
                break;
            }
        }

        return match (true) {
            $browser && $system => "$browser on $system",
            (bool) $browser => $browser,
            (bool) $system => "Unknown browser on $system",
            default => $agent,
        };
    }
}
