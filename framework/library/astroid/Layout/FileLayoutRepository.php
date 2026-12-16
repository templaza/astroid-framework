<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Layout;

use Astroid\Helper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Filesystem\Path;

defined('_JEXEC') or die;

/**
 * Layouts stored as JSON files below the media folder.
 *
 * media/templates/site/{template}/params/{type}/{name}.json   saved by the user
 * media/templates/site/{template}/astroid/{type}/{name}.json  shipped with the template (presets)
 * media/templates/site/{template}/params/article_widget_data/{item}_{element}.json
 * media/mod_astroid_layout/params/{module}.json
 */
class FileLayoutRepository implements LayoutRepositoryInterface
{
    /**
     * Folder with the layouts the user saved.
     */
    protected function paramsPath(string $template, string $type): string
    {
        return JPATH_SITE . "/media/templates/site/{$template}/params/{$type}/";
    }

    /**
     * Folder with the layouts the template ships.
     */
    protected function presetsPath(string $template, string $type): string
    {
        return JPATH_SITE . "/media/templates/site/{$template}/astroid/{$type}/";
    }

    protected function imagesPath(string $template, string $type): string
    {
        return JPATH_SITE . "/media/templates/site/{$template}/images/{$type}/";
    }

    public function find(string $name, string $template, string $type): array
    {
        if ($name === '') {
            if ($type !== 'article_layouts') {
                return [];
            }
            if (file_exists(Path::clean($this->paramsPath($template, $type) . 'default.json'))) {
                $layout_path = Path::clean($this->paramsPath($template, $type) . 'default.json');
            } elseif (file_exists(Path::clean($this->presetsPath($template, $type) . 'default.json'))) {
                $layout_path = Path::clean($this->presetsPath($template, $type) . 'default.json');
            } else {
                $layout_path = Path::clean(JPATH_SITE . '/media/astroid/assets/json/article_layouts/default.json');
            }
        } else {
            if (file_exists(Path::clean($this->paramsPath($template, $type) . $name . '.json'))) {
                $layout_path = Path::clean($this->paramsPath($template, $type) . $name . '.json');
            } elseif (file_exists(Path::clean($this->presetsPath($template, $type) . $name . '.json'))) {
                $layout_path = Path::clean($this->presetsPath($template, $type) . $name . '.json');
            } else {
                return [];
            }
        }

        if (!file_exists($layout_path)) {
            return [];
        }
        $data = \json_decode(file_get_contents($layout_path), true);

        return is_array($data) ? $data : [];
    }

    public function list(string $template, string $type): array
    {
        // Layouts saved by the user win over the ones shipped with the template.
        $layouts = array_merge(
            $this->readFolder($this->presetsPath($template, $type), $template, $type),
            $this->readFolder($this->paramsPath($template, $type), $template, $type)
        );
        $merged = [];
        foreach ($layouts as $layout) {
            $merged[$layout['name']] = $layout;
        }

        return array_values($merged);
    }

    /**
     * List the layouts in one folder.
     */
    public function readFolder(string $path, string $template, string $type): array
    {
        if (!file_exists($path)) {
            return [];
        }

        $files = array_filter(glob($path . '*.json'), 'is_file');

        return array_map(function ($file) use ($template, $type) {
            $data = \json_decode(file_get_contents($file), true);

            return [
                'title' => Text::_($data['title'] ?? pathinfo($file, PATHINFO_FILENAME)),
                'desc' => Text::_($data['desc'] ?? ''),
                'thumbnail' => !empty($data['thumbnail']) ? Uri::root() . "media/templates/site/{$template}/images/{$type}/" . $data['thumbnail'] : '',
                'name' => pathinfo($file, PATHINFO_FILENAME)
            ];
        }, $files);
    }

    public function exists(string $name, string $template, string $type): bool
    {
        return $name !== '' && file_exists($this->paramsPath($template, $type) . $name . '.json');
    }

    public function save(string $name, string $template, string $type, array $layout): void
    {
        Helper::putContents($this->paramsPath($template, $type) . $name . '.json', \json_encode($layout));
    }

    public function rename(string $name, string $newName, string $template, string $type): void
    {
        $path = $this->paramsPath($template, $type);
        File::move($path . $name . '.json', $path . $newName . '.json');
    }

    public function delete(array $names, string $template, string $type): bool
    {
        if (empty($names)) {
            return false;
        }

        $images_path = Path::clean($this->imagesPath($template, $type));
        foreach ([Path::clean($this->paramsPath($template, $type)), Path::clean($this->presetsPath($template, $type))] as $path) {
            foreach ($names as $name) {
                if (!file_exists($path . $name . '.json')) {
                    continue;
                }
                $data = \json_decode(file_get_contents($path . $name . '.json'), true);
                File::delete($path . $name . '.json');
                if (!empty($data['thumbnail']) && file_exists($images_path . $data['thumbnail'])) {
                    File::delete($images_path . $data['thumbnail']);
                }
            }
        }

        return true;
    }

    public function copyToPresets(string $template, string $type): bool
    {
        $presets_path = $this->presetsPath($template, $type);
        $params_path = $this->paramsPath($template, $type);
        if (!file_exists($params_path)) {
            return false;
        }
        if (!is_dir($presets_path) && !Folder::create($presets_path)) {
            return false;
        }
        foreach (Folder::files($params_path, '\.json$', false, false) as $file) {
            Helper::putContents(Path::clean($presets_path . $file), file_get_contents(Path::clean($params_path . $file)));
        }

        return true;
    }

    public function findModuleLayout($moduleId): array
    {
        $layout_path = Path::clean(JPATH_SITE . '/media/mod_astroid_layout/params/' . $moduleId . '.json');
        if (empty($moduleId) || !file_exists($layout_path)) {
            return ['sections' => []];
        }
        $data = \json_decode(file_get_contents($layout_path), true);

        return is_array($data) ? $data : ['sections' => []];
    }

    public function saveModuleLayout($moduleId, string $json): void
    {
        Helper::putContents(JPATH_SITE . '/media/mod_astroid_layout/params/' . $moduleId . '.json', $json);
    }

    /**
     * The two files that can hold the widget data of an item: the user's first, then the template's.
     */
    protected function contentDataFiles(string $template, $itemId, string $elementId): array
    {
        $file = $itemId . '_' . $elementId . '.json';

        return [
            Path::clean(JPATH_SITE . "/media/templates/site/{$template}/params/article_widget_data/" . $file),
            Path::clean(JPATH_SITE . "/media/templates/site/{$template}/astroid/article_widget_data/" . $file),
        ];
    }

    public function findContentData(string $template, $itemId, string $elementId): ?array
    {
        foreach ($this->contentDataFiles($template, $itemId, $elementId) as $file) {
            if (file_exists($file)) {
                $data = \json_decode(file_get_contents($file), true);

                return is_array($data) ? $data : null;
            }
        }

        return null;
    }

    public function saveContentData(string $template, $itemId, string $elementId, string $json): void
    {
        Helper::putContents($this->contentDataFiles($template, $itemId, $elementId)[0], $json);
    }

    public function deleteContentData(string $template, $itemId, string $elementId): void
    {
        foreach ($this->contentDataFiles($template, $itemId, $elementId) as $file) {
            if (file_exists($file)) {
                File::delete($file);
            }
        }
    }

    public function deleteContentDataOfItem($itemId): void
    {
        $templates = Folder::folders(JPATH_SITE . '/media/templates/site');
        foreach ($templates as $template) {
            foreach (['astroid', 'params'] as $area) {
                $path = Path::clean(JPATH_SITE . '/media/templates/site/' . $template . '/' . $area . '/article_widget_data');
                if (file_exists($path)) {
                    File::delete(Folder::files($path, '^' . $itemId . '_', false, true));
                }
            }
        }
    }
}
