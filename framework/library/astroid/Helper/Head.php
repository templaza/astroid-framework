<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Helper;

use Astroid\Framework;
use Astroid\Helper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Factory;

defined('_JEXEC') or die;

class Head
{
    public static function meta()
    {
        $document = Framework::getDocument();

        $document->addMeta('', 'IE=edge', ['http-equiv' => 'X-UA-Compatible']);
        $document->addMeta('viewport', 'width=device-width, initial-scale=1');
        $document->addMeta('HandheldFriendly', 'true');
        $document->addMeta('mobile-web-app-capable', 'YES');
    }

    public static function favicon()
    {
        $params = Framework::getTemplate()->getParams();
        $document = Factory::getApplication()->getDocument();
        $wa = $document->getWebAssetManager();
        $favicon = $params->get('favicon', '');
        if (!empty($favicon) && file_exists(JPATH_ROOT.'/'. Media::getPath() . '/' . $favicon)) {
            $wa->registerAndUseStyle('astroid.favicon', Media::getFullPath(true, $favicon), ['version' => 'auto'], ['rel' => 'shortcut icon'] + self::iconType(JPATH_ROOT.'/'. Media::getPath() . '/' . $favicon) + ['sizes' => 'any']);
        }
        $apple_touch_icon = $params->get('apple_touch_icon', '');
        if (!empty($apple_touch_icon) && ($apple_touch_icon != $favicon) && file_exists(JPATH_ROOT.'/'. Media::getPath() . '/' . $apple_touch_icon)) {
            $wa->registerAndUseStyle('astroid.apple-touch-icon', Media::getPath() . '/' . $apple_touch_icon, ['version' => 'auto'], ['rel' => 'apple-touch-icon'] + self::iconType(JPATH_ROOT.'/'. Media::getPath() . '/' . $apple_touch_icon) + ['sizes' => 'any']);
        }

        $site_webmanifest = $params->get('site_webmanifest', '');
        if (!empty($site_webmanifest)) {
            if ( (strpos( $site_webmanifest, 'http://' ) !== false) || (strpos( $site_webmanifest, 'https://' ) !== false) ) {
                $site_webmanifest = $params->get('site_webmanifest', '');
            } else {
                $site_webmanifest = Uri::root() . $params->get('site_webmanifest', '');
            }
            $wa->registerAndUseStyle('astroid.manifest', $site_webmanifest, ['version' => 'auto'], ['rel' => 'manifest', 'type' => 'application/json', 'crossorigin' => 'use-credentials']);
        }
    }

    /**
     * The type attribute of an icon link, or no attribute when the type of the file is unknown.
     * getimagesize() does not know SVG files before PHP 8.5.
     */
    protected static function iconType(string $file): array
    {
        if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'svg') {
            return ['type' => 'image/svg+xml'];
        }
        $info = @getimagesize($file);

        return empty($info['mime']) ? [] : ['type' => $info['mime']];
    }

    public static function scripts()
    {
        $template = Framework::getTemplate();
        $params = $template->getParams();
        $wa = Framework::getDocument()->getWA();
        if (Framework::isSite()) {
            $bootstrap_js = json_decode($params->get('bootstrap_js', '[]'), true);
            if (count($bootstrap_js)) {
                foreach ($bootstrap_js as $bootstrap) {
                    $wa->useScript('bootstrap.'.$bootstrap['value']);
                }
            }
            $wa->useScript('astroid.script');
        }
        if (Helper::getPluginParams()->get('astroid_debug', 0)) {
            $wa->useScript('bootstrap.tab');
            $wa->useScript('astroid.debug');
        }
        $color_mode = $template->getColorMode();
        $inlineScript = ['TEMPLATE_HASH = "'. md5($template->template) .'"'];
        if ($color_mode) {
            $enable_color_mode_transform    =   $params->get('enable_color_mode_transform', 0);
            if ($enable_color_mode_transform && $params->get('astroid_color_mode_enable', 0) == 1) {
                $colormode_transform_type               =   $params->get('colormode_transform_type', 'light_dark');
                $astroid_colormode_transform_offset     =   $params->get('astroid_colormode_transform_offset', 50);
                if ($colormode_transform_type === 'light_dark') {
                    $from   =   'light';
                    $to     =   'dark';
                } else {
                    $from   =   'dark';
                    $to     =   'light';
                }
                $wa->useScript('astroid.colortransform');
                $inlineScript[] = 'ASTROID_COLOR_TRANSFORM = {from:"'.$from.'", to:"'.$to.'", offset:'.$astroid_colormode_transform_offset.'}';
            } else {
                $inlineScript[] = 'ASTROID_COLOR_MODE ="'.$color_mode.'"';
            }
        }
        $wa->addInlineScript('const '. implode(', ', $inlineScript). ';');
    }

    public static function styles()
    {
        $document = Framework::getDocument();
        $document->loadFontAwesome();
        $document->astroidCSS();
        return '';
    }
}
