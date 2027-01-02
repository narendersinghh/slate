<?php
declare(strict_types=1);

namespace Slate;

/**
 * The site icon as /favicon.ico. Browsers, feed readers and search tools ask for that address directly. Some servers
 * (LiteSpeed on shared hosting) answer a missing .ico themselves and never pass it to Slate, so when the site icon is
 * saved a real favicon.ico (48 × 48, PNG inside an ICO file) is written to the site folder. A favicon.ico that Slate did
 * not write is never replaced or removed. Where the folder is not writable, Slate answers /favicon.ico itself.
 */
final class SiteIcon
{
    private const FILE = SLATE_ROOT . '/favicon.ico';
    private const MARK = 'favicon_written'; // md5 of the file Slate wrote last

    /** A 48 × 48 PNG of the icon (the middle square of a picture that is not square), or null without an image library. */
    public static function png(?array $m = null): ?string
    {
        $m ??= ($id = (int)Options::get('site_icon')) ? Media::find($id) : null;
        $src = $m ? SLATE_UPLOADS . '/' . $m['path'] : '';
        if (!$m || !is_file($src) || $m['mime'] === 'image/svg+xml' || !ImageOptimizer::supported() || !($img = @imagecreatefromstring((string)file_get_contents($src)))) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $side = min($w, $h);
        $out = imagecreatetruecolor(48, 48);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefilledrectangle($out, 0, 0, 48, 48, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $img, 0, 0, (int)(($w - $side) / 2), (int)(($h - $side) / 2), 48, 48, $side, $side);
        ob_start();
        imagepng($out, null, 9);
        return (string)ob_get_clean();
    }

    /** An ICO file holding one 48 × 48 PNG image. */
    public static function ico(string $png): string
    {
        return pack('vvv', 0, 1, 1) . pack('CCCCvvVV', 48, 48, 0, 0, 1, 32, strlen($png), 22) . $png;
    }

    /** Write (or remove) favicon.ico in the site folder after the site icon changed. False when the folder is not writable. */
    public static function write(): bool
    {
        Options::lazy(self::MARK);
        $mine = is_file(self::FILE) && hash_equals((string)Options::get(self::MARK, ''), (string)md5_file(self::FILE));
        if (is_file(self::FILE) && !$mine) {
            return true; // the site's own favicon.ico: left alone
        }
        $png = (int)Options::get('site_icon') ? self::png() : null;
        if ($png === null) {
            if ($mine) {
                @unlink(self::FILE);
                Options::delete(self::MARK);
            }
            return true;
        }
        $ico = self::ico($png);
        if (@file_put_contents(self::FILE, $ico, LOCK_EX) === false) {
            return false;
        }
        @chmod(self::FILE, 0644);
        Options::set(self::MARK, md5($ico), false);
        return true;
    }
}
