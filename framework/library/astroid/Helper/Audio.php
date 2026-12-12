<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Helper;

\defined('_JEXEC') or die;

class Audio
{
    /**
     * Form filter for the SoundCloud field.
     * Accepts a SoundCloud embed code, a SoundCloud URL or a track ID and
     * returns a clean embed code built by Astroid (or an empty string).
     */
    public static function filterSoundCloud($value)
    {
        return self::soundCloudEmbed(\is_string($value) ? $value : '');
    }

    /**
     * Form filter for the Spotify field.
     * Returns a normalised Spotify URI (spotify:type:id) or an empty string.
     */
    public static function filterSpotify($value)
    {
        $uri = self::spotifyUri(\is_string($value) ? $value : '');
        return $uri ? 'spotify:' . $uri['type'] . ':' . $uri['id'] : '';
    }

    /**
     * Returns the SoundCloud player URL (https://w.soundcloud.com/player/...) for the given
     * embed code, URL or track ID, or an empty string if the input is not a SoundCloud source.
     */
    public static function soundCloudSrc($value = '')
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        // Track ID only
        if (preg_match('/^\d+$/', $value)) {
            return 'https://w.soundcloud.com/player/?url=' . rawurlencode('https://api.soundcloud.com/tracks/' . $value);
        }

        // Embed code: take the src of the first iframe
        if (stripos($value, '<iframe') !== false) {
            if (!preg_match('/<iframe\b[^>]*?\bsrc\s*=\s*(["\'])(.*?)\1/is', $value, $matches)) {
                return '';
            }
            $value = trim($matches[2]);
        }

        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('/[\s"\'<>`\\\\]/', $value)) {
            return '';
        }

        if (strpos($value, '//') === 0) {
            $value = 'https:' . $value;
        }

        $parts = parse_url($value);
        if ($parts === false || empty($parts['host']) || !\in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return '';
        }

        $host = strtolower($parts['host']);

        // SoundCloud player URL
        if ($host === 'w.soundcloud.com') {
            if (($parts['path'] ?? '') !== '/player/' && ($parts['path'] ?? '') !== '/player') {
                return '';
            }
            return 'https://w.soundcloud.com/player/' . (isset($parts['query']) ? '?' . $parts['query'] : '');
        }

        // SoundCloud page URL (track, playlist, user)
        if (\in_array($host, ['soundcloud.com', 'www.soundcloud.com', 'm.soundcloud.com', 'on.soundcloud.com', 'api.soundcloud.com'], true)) {
            $url = 'https://' . $host . ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
            return 'https://w.soundcloud.com/player/?url=' . rawurlencode($url);
        }

        return '';
    }

    /**
     * Returns a safe SoundCloud iframe for the given embed code, URL or track ID.
     */
    public static function soundCloudEmbed($value = '')
    {
        $src = self::soundCloudSrc($value);
        if ($src === '') {
            return '';
        }

        $height = 166;
        if (\is_string($value) && preg_match('/<iframe\b[^>]*?\bheight\s*=\s*["\']?(\d{2,4})/is', $value, $matches)) {
            $height = max(20, min(1000, (int) $matches[1]));
        }

        return '<iframe width="100%" height="' . $height . '" scrolling="no" style="border:0" allow="autoplay" src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '"></iframe>';
    }

    /**
     * Parses a Spotify URI (spotify:track:ID) or URL (https://open.spotify.com/track/ID).
     *
     * @return  array|null  ['type' => ..., 'id' => ...] or null if invalid
     */
    public static function spotifyUri($value = '')
    {
        $value = trim((string) $value);
        $types = 'track|album|playlist|episode|show|artist';

        if (preg_match('/^spotify:(' . $types . '):([A-Za-z0-9]{1,64})$/', $value, $matches)) {
            return ['type' => $matches[1], 'id' => $matches[2]];
        }

        if (preg_match('#^https?://(?:open|embed)\.spotify\.com/(?:intl-[A-Za-z-]+/)?(?:embed/)?(' . $types . ')/([A-Za-z0-9]{1,64})(?:[/?\#].*)?$#', $value, $matches)) {
            return ['type' => $matches[1], 'id' => $matches[2]];
        }

        return null;
    }

    /**
     * Returns the Spotify embed URL for the given URI/URL, or an empty string.
     */
    public static function spotifySrc($value = '')
    {
        $uri = self::spotifyUri($value);
        if (!$uri) {
            return '';
        }
        return 'https://open.spotify.com/embed/' . $uri['type'] . '/' . $uri['id'];
    }
}
