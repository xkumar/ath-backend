<?php

namespace App\Support;

/**
 * Pictures brought over from the old site keep the file name they had there, capitals and underscores included, so their old address
 * only changes at the front: /wp-content/uploads/2022/09/Name.jpg becomes /storage/2022/09/Name.jpg.
 */
class OriginalName
{
    /** The file name an old address ends with, made safe to store; null when it is one that must never sit in a public folder. */
    public static function fromUrl(string $url): ?string
    {
        $name = basename(str_replace('\\', '/', rawurldecode((string) parse_url($url, PHP_URL_PATH))));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $name));
        if ($name === '' || str_starts_with($name, '.') || preg_match('/\.(php\d*|phtml|pht|phar|cgi|pl|sh|htaccess|html?|xhtml|js)$/i', $name)) {
            return null;
        }

        return $name;
    }

    /** "2022/09/Name.jpg" for an address under /wp-content/uploads/, else null. */
    public static function uploadPath(string $url): ?string
    {
        $name = self::fromUrl($url);

        return $name !== null && preg_match('~/wp-content/uploads/(\d{4}/\d{2})/[^/]+$~', (string) parse_url($url, PHP_URL_PATH), $m) ? $m[1].'/'.$name : null;
    }
}
