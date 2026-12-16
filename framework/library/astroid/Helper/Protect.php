<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Helper;

defined('_JEXEC') or die;

/**
 * Keeps the folders Astroid stores its data in from being served by the web server.
 *
 * Template options and layouts live below the public media folder but are only ever read by PHP,
 * so direct requests to them are denied with an .htaccess (Apache, LiteSpeed) and a web.config (IIS).
 * This class has no dependencies so the install script can load it on its own.
 */
class Protect
{
    protected const HTACCESS = <<<'TXT'
# Astroid Framework: these files are read by PHP only.
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order deny,allow
    Deny from all
</IfModule>

TXT;

    protected const WEBCONFIG = <<<'TXT'
<?xml version="1.0" encoding="UTF-8"?>
<configuration>
    <system.webServer>
        <security>
            <authorization>
                <remove users="*" roles="" verbs="" />
                <add accessType="Deny" users="*" />
            </authorization>
        </security>
    </system.webServer>
</configuration>

TXT;

    protected static array $done = [];

    /**
     * Write the deny files into a folder, unless they are already there.
     */
    public static function folder(string $dir): void
    {
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        if ($dir === '' || isset(self::$done[$dir])) {
            return;
        }
        self::$done[$dir] = true;
        if (!is_dir($dir)) {
            return;
        }
        foreach (['.htaccess' => self::HTACCESS, 'web.config' => self::WEBCONFIG] as $name => $content) {
            if (!file_exists($dir . '/' . $name)) {
                @file_put_contents($dir . '/' . $name, $content);
            }
        }
    }

    /**
     * Protect the data folder a file belongs to, if it is inside one.
     */
    public static function forFile(string $file): void
    {
        $file = str_replace('\\', '/', $file);
        if (preg_match('#^(.*/media/(?:templates/site/[^/]+|mod_astroid_layout)/params)/#', $file, $match)) {
            self::folder($match[1]);
        }
    }

    /**
     * Protect the data folders of every template and of the layout module.
     */
    public static function all(): void
    {
        $folders = glob(JPATH_ROOT . '/media/templates/site/*/params', GLOB_ONLYDIR) ?: [];
        $folders[] = JPATH_ROOT . '/media/mod_astroid_layout/params';
        foreach ($folders as $folder) {
            self::folder($folder);
        }
    }
}
