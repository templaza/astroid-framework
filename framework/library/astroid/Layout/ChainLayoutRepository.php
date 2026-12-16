<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Layout;

use Astroid\Helper;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Path;

defined('_JEXEC') or die;

/**
 * Database first, files second.
 *
 * Reading: a layout in the database wins; without one the files are read as before, so templates
 * and sites that only have files keep working without a migration.
 * Writing: always to the database. The files are left as they are, except when a layout is
 * deleted: then the files go too, or the layout would come back from them.
 *
 * If the database cannot be read (for example the tables are missing), reading falls back to the
 * files so the site keeps rendering.
 */
class ChainLayoutRepository implements LayoutRepositoryInterface
{
    protected DatabaseLayoutRepository $database;

    protected FileLayoutRepository $files;

    /**
     * Layouts already read in this request.
     */
    protected array $cache = [];

    public function __construct(?DatabaseLayoutRepository $database = null, ?FileLayoutRepository $files = null)
    {
        $this->database = $database ?: new DatabaseLayoutRepository();
        $this->files    = $files ?: new FileLayoutRepository();
    }

    /**
     * Run a read on the database; a failure counts as "nothing found".
     */
    protected function read(callable $read, $default)
    {
        try {
            return $read();
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public function find(string $name, string $template, string $type): array
    {
        $key = $type . '|' . $template . '|' . $name;
        if (!isset($this->cache[$key])) {
            // An empty name asks for the default article layout, which is named "default".
            $lookup = ($name === '' && $type === 'article_layouts') ? 'default' : $name;
            $layout = $this->read(fn () => $this->database->find($lookup, $template, $type), []);
            $this->cache[$key] = $layout ?: $this->files->find($name, $template, $type);
        }

        return $this->cache[$key];
    }

    public function list(string $template, string $type): array
    {
        $merged = [];
        foreach ($this->files->list($template, $type) as $layout) {
            $merged[$layout['name']] = $layout;
        }
        foreach ($this->read(fn () => $this->database->list($template, $type), []) as $layout) {
            $merged[$layout['name']] = $layout;
        }

        return array_values($merged);
    }

    public function exists(string $name, string $template, string $type): bool
    {
        return $this->read(fn () => $this->database->exists($name, $template, $type), false)
            || $this->files->exists($name, $template, $type);
    }

    public function save(string $name, string $template, string $type, array $layout): void
    {
        $this->database->save($name, $template, $type, $layout);
        $this->cache = [];
    }

    /**
     * The layout is copied to the database under its new name and its row under the old name is
     * removed. A file with the old name stays, so a layout that only exists as a file is still
     * listed under the old name until a layout of that name is saved or it is deleted.
     */
    public function rename(string $name, string $newName, string $template, string $type): void
    {
        $layout = $this->find($name, $template, $type);
        if ($layout) {
            $layout['name'] = $newName;
            $this->database->save($newName, $template, $type, $layout);
            $this->database->delete([$name], $template, $type);
        }
        $this->cache = [];
    }

    public function delete(array $names, string $template, string $type): bool
    {
        if (empty($names)) {
            return false;
        }
        $thumbnails = $this->database->delete($names, $template, $type);
        $images     = Path::clean(JPATH_SITE . "/media/templates/site/{$template}/images/{$type}/");
        foreach ($thumbnails as $thumbnail) {
            $thumbnail = basename($thumbnail);
            if ($thumbnail !== '' && file_exists($images . $thumbnail)) {
                File::delete($images . $thumbnail);
            }
        }
        $this->files->delete($names, $template, $type);
        $this->cache = [];

        return true;
    }

    /**
     * Presets are files: the user's layout files are copied first, then the layouts in the
     * database are written over them.
     */
    public function copyToPresets(string $template, string $type): bool
    {
        $copied  = $this->files->copyToPresets($template, $type);
        $layouts = $this->read(fn () => $this->database->all($template, $type), []);
        foreach ($layouts as $name => $layout) {
            Helper::putContents(Path::clean(JPATH_SITE . "/media/templates/site/{$template}/astroid/{$type}/" . $name . '.json'), \json_encode($layout));
        }

        return $copied || !empty($layouts);
    }

    public function findModuleLayout($moduleId): array
    {
        $layout = $this->read(fn () => $this->database->findModuleLayout($moduleId), null);

        return $layout ?? $this->files->findModuleLayout($moduleId);
    }

    public function saveModuleLayout($moduleId, string $json): void
    {
        $this->database->saveModuleLayout($moduleId, $json);
    }

    public function findContentData(string $template, $itemId, string $elementId): ?array
    {
        $data = $this->read(fn () => $this->database->findContentData($template, $itemId, $elementId), null);

        return $data ?? $this->files->findContentData($template, $itemId, $elementId);
    }

    public function saveContentData(string $template, $itemId, string $elementId, string $json): void
    {
        $this->database->saveContentData($template, $itemId, $elementId, $json);
    }

    public function deleteContentData(string $template, $itemId, string $elementId): void
    {
        $this->database->deleteContentData($template, $itemId, $elementId);
        $this->files->deleteContentData($template, $itemId, $elementId);
    }

    public function deleteContentDataOfItem($itemId): void
    {
        $this->read(fn () => $this->database->deleteContentDataOfItem($itemId), null);
        $this->files->deleteContentDataOfItem($itemId);
    }
}
