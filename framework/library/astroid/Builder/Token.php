<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Builder;

use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;

defined('_JEXEC') or die;

/**
 * The token that lets the site show a layout draft to its editor.
 *
 * The administrator and the site have separate login sessions, so the page in the builder's
 * preview frame cannot tell who is looking at it. The builder therefore passes a token: the id of
 * the editor, the layout being edited and an expiry time, signed with the secret of the site.
 * It grants nothing by itself: the site still checks the permission of that user and that the
 * layout is checked out to them (see Mode).
 *
 * The token is part of an address, which can be copied. So it only works in the browser that opened
 * the builder: that one has a cookie with a random key, and the key is part of what is signed.
 */
class Token
{
    public const LIFETIME = 7200;

    /** The cookie with the key of the browser; the rest of its name depends on the site. */
    protected const COOKIE = 'astroid_builder_';

    public static function create(int $userId, Target $target, ?int $lifetime = null): string
    {
        $payload = self::encode(\json_encode([
            'u' => $userId,
            't' => $target->type,
            'p' => $target->template,
            'n' => $target->name,
            'e' => time() + ($lifetime ?? self::LIFETIME),
        ]));

        return $payload . '.' . self::sign($payload, self::browser(true));
    }

    /**
     * The user id and target of a valid token, or null.
     *
     * @return  array|null  ['user' => int, 'target' => Target]
     */
    public static function verify($token): ?array
    {
        if (!is_string($token) || strlen($token) > 1024 || substr_count($token, '.') !== 1) {
            return null;
        }
        [$payload, $signature] = explode('.', $token);
        $browser = self::browser();
        if ($payload === '' || $browser === '' || !hash_equals(self::sign($payload, $browser), $signature)) {
            return null;
        }
        $data = \json_decode((string) self::decode($payload), true);
        if (!is_array($data) || !isset($data['u'], $data['t'], $data['p'], $data['n'], $data['e']) || (int) $data['e'] < time() || (int) $data['u'] <= 0) {
            return null;
        }
        try {
            $target = new Target((string) $data['t'], (string) $data['p'], (string) $data['n']);
        } catch (\Exception $e) {
            return null;
        }

        return ['user' => (int) $data['u'], 'target' => $target];
    }

    protected static function sign(string $payload, string $browser): string
    {
        return self::encode(hash_hmac('sha256', 'astroid.builder.' . $browser . '.' . $payload, self::secret(), true));
    }

    protected static function secret(): string
    {
        $secret = (string) Factory::getApplication()->get('secret');
        if ($secret === '') {
            throw new \RuntimeException('The site has no secret to sign the builder token with');
        }

        return $secret;
    }

    /**
     * The key of this browser, or '' when it has none.
     *
     * @param   bool  $create  Give the browser a key when it has none. The cookie is sent to the whole
     *                         site, as the builder is in the administrator and the preview is not, and
     *                         ends with the browser session. Scripts cannot read it.
     */
    protected static function browser(bool $create = false): string
    {
        // Several sites can be on one host: each has its own cookie.
        $name    = self::COOKIE . substr(hash_hmac('sha256', 'astroid.builder.cookie', self::secret()), 0, 12);
        $cookies = Factory::getApplication()->input->cookie;
        $key     = (string) $cookies->get($name, '', 'RAW');
        if (preg_match('/^[0-9a-f]{64}$/', $key)) {
            return $key;
        }
        if (!$create) {
            return '';
        }
        $key = bin2hex(random_bytes(32));
        $cookies->set($name, $key, [
            'expires'  => 0,
            'path'     => rtrim(Uri::root(true), '/') . '/',
            'secure'   => Uri::getInstance()->isSsl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        return $key;
    }

    protected static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    protected static function decode(string $value)
    {
        return base64_decode(strtr($value, '-_', '+/'), true);
    }
}
