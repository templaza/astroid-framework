<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Helper;

use Astroid\Helper;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Log\Log;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Registry\Registry;

defined('_JEXEC') or die;

/**
 * Serves Google Fonts from this site instead of from Google.
 *
 * The first time a font is needed, the server downloads its stylesheet and font files and keeps them
 * in media/astroid_fonts. Browsers of visitors only ever talk to this site. When a font cannot be
 * downloaded it is left out, it never falls back to the servers of Google.
 */
class GoogleFonts
{
    /** Folder below the site root. Outside media/astroid, so an update of Astroid keeps the fonts. */
    protected const FOLDER = 'media/astroid_fonts';

    /** Seconds one page request may spend on downloads. Larger fonts continue on the next request. */
    protected const TIME_LIMIT = 10;

    /** Seconds to wait after a failed download before it is tried again. */
    protected const RETRY_AFTER = 600;

    /** Google picks the font format by browser. This one gets WOFF2 files split by character set. */
    protected const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

    protected static ?float $deadline = null;

    public static function isLocal(): bool
    {
        return Helper::getPluginParams()->get('astroid_load_googlefonts', 'cdn') === 'local';
    }

    /**
     * Get the local stylesheet of a font, and download the font first if it is not there yet.
     *
     * @param   string  $family  The family parameter of the Google Fonts CSS API, e.g. "Nunito:ital,wght@0,400;0,700"
     *
     * @return  string|null  Path relative to the site root, or null if the font is not available (yet)
     */
    public static function getStylesheet(string $family): ?string
    {
        $name   = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', explode(':', $family)[0]), '-')) ?: 'font';
        $folder = self::FOLDER . '/' . $name;
        $css    = $folder . '/' . md5($family) . '.css';
        $base   = JPATH_SITE . '/' . $folder . '/' . md5($family);

        if (is_file($base . '.css')) {
            return $css;
        }
        if (is_file($base . '.failed') && time() - (int) filemtime($base . '.failed') < self::RETRY_AFTER) {
            return null;
        }

        $lock = null;
        try {
            if (!is_dir(\dirname($base))) {
                Folder::create(\dirname($base));
            }
            // One request downloads, the others do not wait for it.
            $lock = fopen($base . '.lock', 'c');
            if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
                return null;
            }
            if (!is_file($base . '.css') && !self::download($family, $base)) {
                return null;
            }
            @unlink($base . '.failed');
            return $css;
        } catch (\Throwable $e) {
            @touch($base . '.failed');
            Log::add('Google Font "' . $family . '" could not be stored on this site: ' . $e->getMessage(), Log::WARNING, 'astroid');
            return null;
        } finally {
            if (is_resource($lock)) {
                fclose($lock);
            }
        }
    }

    /**
     * Download the stylesheet and all font files of a font.
     *
     * @return  bool  False if the time limit was reached. The files so far are kept for the next request.
     */
    protected static function download(string $family, string $base): bool
    {
        self::$deadline ??= microtime(true) + self::TIME_LIMIT;

        // The stylesheet of an unfinished download is reused, so the next request asks for the same files.
        $source = is_file($base . '.part') ? (string) file_get_contents($base . '.part') : '';
        if ($source === '') {
            if (microtime(true) >= self::$deadline) {
                return false;
            }
            $source = self::request('https://fonts.googleapis.com/css2?family=' . str_replace(' ', '+', $family) . '&display=swap');
            if (!str_contains($source, '@font-face')) {
                throw new \RuntimeException('Unexpected stylesheet');
            }
            self::write($base . '.part', $source);
        }

        $files  = [];
        $source = preg_replace_callback('/url\(\s*[\'"]?([^\'")\s]+)[\'"]?\s*\)/i', function ($match) use (&$files) {
            if (!str_starts_with($match[1], 'https://fonts.gstatic.com/')) {
                throw new \RuntimeException('Unexpected font address');
            }
            $file         = md5($match[1]) . '.woff2';
            $files[$file] = $match[1];
            return 'url("' . $file . '")';
        }, $source);

        foreach ($files as $file => $url) {
            $path = \dirname($base) . '/' . $file;
            if (is_file($path)) {
                continue;
            }
            if (microtime(true) >= self::$deadline) {
                return false;
            }
            $font = self::request($url);
            if (!str_starts_with($font, 'wOF2')) {
                throw new \RuntimeException('Unexpected font file');
            }
            self::write($path, $font);
        }

        self::write($base . '.css', $source);
        @unlink($base . '.part');
        return true;
    }

    protected static function request(string $url): string
    {
        $http     = HttpFactory::getHttp(new Registry(['userAgent' => self::USER_AGENT]));
        $response = $http->get($url, [], 5);
        if ((int) $response->code !== 200) {
            throw new \RuntimeException('HTTP status ' . $response->code);
        }
        return (string) $response->body;
    }

    /**
     * Write to a temporary file first, so that visitors never get half a file.
     */
    protected static function write(string $path, string $content): void
    {
        $temp = $path . '.tmp';
        if (!File::write($temp, $content) || !@rename($temp, $path)) {
            throw new \RuntimeException('Could not write ' . basename($path));
        }
    }
}
