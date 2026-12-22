<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Element;

use Astroid\Framework;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Language\Text;
use Joomla\Filesystem\Path;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Astroid\Helper;
use Astroid\Builder\Mode;
use Astroid\Layout\Repository;
use Astroid\Layout\FileLayoutRepository;

defined('_JEXEC') or die;

class Layout
{
    public static function render($role = '')
    {
        if (Mode::alone() && Mode::target()->type === 'layouts') {
            // The builder shows a sub layout that this page does not use: the sub layout is the page.
            return self::renderSublayout(Mode::target()->name, Mode::target()->template, 'layouts', [], $role);
        }
        Framework::getDebugger()->log('Render Layout');
        $template = Framework::getTemplate();
        $layout = $template->getLayout();
        $devices = isset($layout['devices']) && $layout['devices'] ? $layout['devices'] : [
            [
                'code'=> 'lg',
                'icon'=> 'fa-solid fa-computer',
                'title'=> 'title'
            ]
        ];
        $content = '';
        foreach ($layout['sections'] as $index => $section) {
            $section = new Section($section, $devices, [], $role);
            $section->path = (string) $index;
            $content .= $section->render();
        }
        Framework::getDebugger()->log('Render Layout');
        return $content;
    }

    public static function renderSublayout($source, $template = '', $type = 'layouts', $options = array(), $role = '')
    {
        Framework::getDebugger()->log('Render '.$source.' Layout');
        // In the preview frame of the builder the draft is shown in place of the saved layout.
        // An article without a layout of its own uses the article layout named "default".
        $edited     = (string) $source === '' && $type === 'article_layouts' ? 'default' : (string) $source;
        $layout     = Mode::layoutFor((string) $type, (string) ($template ?: Framework::getTemplate()->template), $edited);
        if ($layout === null) {
            $sublayout  = self::getDataLayout($source, $template, $type);
            if (!isset($sublayout['data']) || !$sublayout['data']) {
                return '';
            }
            if (is_string($sublayout['data'])) {
                $layout     = \json_decode($sublayout['data'], true);
            } else {
                $layout     = $sublayout['data'];
            }
        }
        $devices    = isset($layout['devices']) && $layout['devices'] ? $layout['devices'] : [
            [
                'code'=> 'lg',
                'icon'=> 'fa-solid fa-computer',
                'title'=> 'title'
            ]
        ];
        $options['layout_type'] = $type;
        $options['source'] = $source;
        // A sub layout that shows itself, also by way of another one, would never end.
        static $open = [];
        $key = $type . '/' . $template . '/' . $source;
        if (isset($open[$key])) {
            return '';
        }
        $open[$key] = true;
        $content = '';
        try {
            foreach ($layout['sections'] as $index => $section) {
                $section = new Section($section, $devices, $options, $role);
                $section->path = (string) $index;
                $content .= $section->render();
            }
        } finally {
            unset($open[$key]);
        }
        Framework::getDebugger()->log('Render '.$source.' Layout');
        return $content;
    }

    public static function getDatalayouts($template = '', $type = ''): array
    {
        if (!$template) {
            $template = Framework::getTemplate()->template;
        }

        return Repository::get()->list((string) $template, (string) $type);
    }

    /**
     * @deprecated Use \Astroid\Layout\Repository::get()->list() instead.
     */
    public static function readLayoutsFromPath($path, $template, $type): array
    {
        return (new FileLayoutRepository())->readFolder((string) $path, (string) $template, (string) $type);
    }

    public static function getDataLayout($filename = '', $template = '', $type = '')
    {
        if (!$template) {
            $template   =   Framework::getTemplate()->template;
        }

        return Repository::get()->find((string) $filename, (string) $template, (string) $type);
    }

    public static function deleteDatalayouts($layouts = [], $template = '', $type = ''): bool
    {
        if (empty($layouts)) {
            return false;
        }
        if (!$template) {
            $template = Framework::getTemplate()->template;
        }

        return Repository::get()->delete((array) $layouts, (string) $template, (string) $type);
    }

    public static function saveLayoutPreset($filearea, $template_name = ''): bool
    {
        if (empty($filearea)) {
            return false;
        }
        if (empty($template_name)) {
            $template_name = Framework::getTemplate()->template;
        }

        return Repository::get()->copyToPresets((string) $template_name, (string) $filearea);
    }

    public static function getLayoutPresets($filearea, $template_name = '', $full_path = false): array
    {
        if (empty($filearea)) {
            return [];
        }
        if (empty($template_name)) {
            $template_name = Framework::getTemplate()->template;
        }
        $presets_path = JPATH_SITE . "/media/templates/site/{$template_name}/astroid/{$filearea}/";
        if (!is_dir($presets_path)) {
            return [];
        }

        return Folder::files($presets_path, '\.json$', false, $full_path);
    }

    public static function loadModuleLayout($id)
    {
        return Repository::get()->findModuleLayout($id);
    }
}
