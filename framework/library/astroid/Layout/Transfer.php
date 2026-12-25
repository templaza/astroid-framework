<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Layout;

use Astroid\Helper;
use Astroid\Helper\Validate;
use Joomla\CMS\Language\Text;

defined('_JEXEC') or die;

/**
 * Copies layouts between the JSON files and the database, in both directions.
 *
 * Only the files the user saved (the params folders) take part. The presets a template ships in
 * its astroid folder stay files: they are read as a fallback and may change with a template update.
 */
class Transfer
{
    /** The type newerFiles() gives to the widget data of an article. */
    public const TYPE_CONTENT = 'content';

    protected DatabaseLayoutRepository $database;

    protected FileLayoutRepository $files;

    public function __construct(?DatabaseLayoutRepository $database = null, ?FileLayoutRepository $files = null)
    {
        $this->database = $database ?: new DatabaseLayoutRepository();
        $this->files    = $files ?: new FileLayoutRepository();
    }

    /**
     * The layout files the user saved: [type, template, name, path] each.
     */
    protected function layoutFiles(): array
    {
        $found = [];
        foreach (Validate::LAYOUT_TYPES as $type) {
            foreach (glob(JPATH_SITE . '/media/templates/site/*/params/' . $type . '/*.json') ?: [] as $path) {
                $found[] = [$type, basename(dirname($path, 3)), pathinfo($path, PATHINFO_FILENAME), $path];
            }
        }

        return $found;
    }

    /**
     * The module layout files: [module id, path] each.
     */
    protected function moduleFiles(): array
    {
        $found = [];
        foreach (glob(JPATH_SITE . '/media/mod_astroid_layout/params/*.json') ?: [] as $path) {
            $id = pathinfo($path, PATHINFO_FILENAME);
            if (ctype_digit($id)) {
                $found[] = [(int) $id, $path];
            }
        }

        return $found;
    }

    /**
     * The article widget data files the user saved: [template, item id, element id, path] each.
     */
    protected function contentFiles(): array
    {
        $found = [];
        foreach (glob(JPATH_SITE . '/media/templates/site/*/params/article_widget_data/*.json') ?: [] as $path) {
            if (preg_match('/^(\d+)_(.+)$/', pathinfo($path, PATHINFO_FILENAME), $match)) {
                $found[] = [basename(dirname($path, 3)), (int) $match[1], $match[2], $path];
            }
        }

        return $found;
    }

    /**
     * Whether the names of a database row can be used in a file path: the template is installed
     * and the layout name and element id hold no path parts.
     */
    protected function safe($template, $name = null, $elementId = null): bool
    {
        try {
            Validate::template($template, true);
            if ($name !== null) {
                Validate::layoutName($name, true);
            }
            if ($elementId !== null) {
                Validate::elementId($elementId);
            }
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    /**
     * How many items are in the database, in files, and in files only.
     */
    public function status(): array
    {
        $counts    = $this->database->counts();
        $files     = 0;
        $filesOnly = 0;
        foreach ($this->layoutFiles() as [$type, $template, $name]) {
            $files++;
            if (!$this->database->exists($name, $template, $type)) {
                $filesOnly++;
            }
        }
        foreach ($this->moduleFiles() as [$id]) {
            $files++;
            if ($this->database->findModuleLayout($id) === null) {
                $filesOnly++;
            }
        }
        foreach ($this->contentFiles() as [$template, $itemId, $elementId]) {
            $files++;
            if ($this->database->findContentData($template, $itemId, $elementId) === null) {
                $filesOnly++;
            }
        }

        return [
            'database'  => $counts['layouts'] + $counts['content'],
            'files'     => $files,
            'filesOnly' => $filesOnly,
        ];
    }

    /**
     * The files with a later date than their counterpart in the database that hold something else.
     * It happens when layouts were saved while the storage option was Files, but also when an older
     * file was restored or uploaded: the date alone does not tell which version is newer.
     *
     * Files that are older than the database are left out: that is how it should be, saving a
     * layout to the database does not change its file.
     *
     * @return  array  keyed by an id of the item: type, template, name, title, file and database
     *                 (the times of both versions, in UTC)
     */
    public function newerFiles(): array
    {
        $found = [];

        foreach ($this->layoutFiles() as [$type, $template, $name, $path]) {
            $modified = $this->database->modified($name, $template, $type);
            if (!$this->isNewer($path, $modified)) {
                continue;
            }
            $layout = \json_decode((string) file_get_contents($path), true);
            if (!is_array($layout) || !isset($layout['data'])
                || $this->comparable($layout) === $this->comparable($this->database->find($name, $template, $type))) {
                continue;
            }
            $found[md5($type . '|' . $template . '|' . $name)] = $this->newerFile($type, $template, $name, (string) ($layout['title'] ?? ''), $path, $modified);
        }

        foreach ($this->moduleFiles() as [$id, $path]) {
            $type     = DatabaseLayoutRepository::TYPE_MODULE;
            $modified = $this->database->modified((string) $id, '', $type);
            if (!$this->isNewer($path, $modified)) {
                continue;
            }
            $layout = \json_decode((string) file_get_contents($path), true);
            if (!is_array($layout) || \json_encode($layout) === \json_encode($this->database->findModuleLayout($id))) {
                continue;
            }
            $found[md5($type . '||' . $id)] = $this->newerFile($type, '', (string) $id, '', $path, $modified);
        }

        foreach ($this->contentFiles() as [$template, $itemId, $elementId, $path]) {
            $modified = $this->database->contentModified($template, $itemId, $elementId);
            if (!$this->isNewer($path, $modified)) {
                continue;
            }
            $data = \json_decode((string) file_get_contents($path), true);
            if (!is_array($data) || \json_encode($data) === \json_encode($this->database->findContentData($template, $itemId, $elementId))) {
                continue;
            }
            $name = $itemId . '_' . $elementId;
            $found[md5(self::TYPE_CONTENT . '|' . $template . '|' . $name)] = $this->newerFile(self::TYPE_CONTENT, $template, $name, '', $path, $modified);
        }

        return $found;
    }

    protected function newerFile(string $type, string $template, string $name, string $title, string $path, string $modified): array
    {
        return [
            'type'     => $type,
            'template' => $template,
            'name'     => $name,
            'title'    => $title,
            'path'     => $path,
            'file'     => gmdate('Y-m-d H:i:s', (int) filemtime($path)),
            'database' => $modified,
        ];
    }

    /**
     * Whether a file was saved after the version in the database. False without a version there.
     */
    protected function isNewer(string $path, ?string $modified): bool
    {
        return $modified !== null && filemtime($path) > strtotime($modified . ' UTC');
    }

    /**
     * What makes up a layout, in one shape for files and database.
     */
    protected function comparable(array $layout): string
    {
        $data = $layout['data'] ?? [];

        return (string) \json_encode([
            (string) ($layout['title'] ?? ''),
            (string) ($layout['desc'] ?? ''),
            (string) ($layout['thumbnail'] ?? ''),
            is_string($data) ? \json_decode($data, true) : $data,
        ]);
    }

    /**
     * Settle items of newerFiles(): put the file in the database, or write the version in the
     * database over the file. Ids that are not in newerFiles() any more are ignored. The version
     * that is replaced is kept as a file in the folder backup next to the layouts.
     *
     * @param   string[]  $ids       keys of newerFiles()
     * @param   bool      $useFiles  true to use the files, false to keep the database
     *
     * @return  int  number of items settled
     *
     * @throws  \Exception  when the copy of the version that is replaced cannot be written
     */
    public function settle(array $ids, bool $useFiles): int
    {
        $count = 0;
        foreach (array_intersect_key($this->newerFiles(), array_flip($ids)) as $item) {
            ['type' => $type, 'template' => $template, 'name' => $name] = $item;
            $json = (string) file_get_contents($item['path']);
            $this->backup($item['path'], $useFiles ? $this->databaseVersion($item) : $json);

            if ($type === DatabaseLayoutRepository::TYPE_MODULE) {
                $useFiles
                    ? $this->database->saveModuleLayout($name, $json)
                    : $this->files->saveModuleLayout($name, (string) \json_encode($this->database->findModuleLayout($name)));
            } elseif ($type === self::TYPE_CONTENT) {
                [$itemId, $elementId] = explode('_', $name, 2);
                $useFiles
                    ? $this->database->saveContentData($template, $itemId, $elementId, $json)
                    : $this->files->saveContentData($template, $itemId, $elementId, (string) \json_encode($this->database->findContentData($template, $itemId, $elementId)));
            } else {
                $useFiles
                    ? $this->database->save($name, $template, $type, \json_decode($json, true))
                    : $this->files->save($name, $template, $type, $this->database->find($name, $template, $type));
            }
            $count++;
        }

        return $count;
    }

    /**
     * The version of an item in the database, as its file would hold it.
     */
    protected function databaseVersion(array $item): string
    {
        ['type' => $type, 'template' => $template, 'name' => $name] = $item;
        if ($type === DatabaseLayoutRepository::TYPE_MODULE) {
            $data = $this->database->findModuleLayout($name);
        } elseif ($type === self::TYPE_CONTENT) {
            [$itemId, $elementId] = explode('_', $name, 2);
            $data = $this->database->findContentData($template, $itemId, $elementId);
        } else {
            $data = $this->database->find($name, $template, $type);
        }

        return (string) \json_encode($data);
    }

    /**
     * Keep a version that is about to be replaced: params/main_layouts/home.json goes to
     * params/backup/main_layouts/home-20261225-101500.json.
     */
    protected function backup(string $path, string $json): void
    {
        $path   = str_replace('\\', '/', $path);
        $params = substr($path, 0, strrpos($path, '/params/') + 8);
        $file   = $params . 'backup/' . substr($path, strlen($params), -5) . '-' . gmdate('Ymd-His') . '.json';
        Helper::putContents($file, $json);
        if (!is_file($file)) {
            throw new \RuntimeException(Text::sprintf('COM_ASTROID_STORAGE_BACKUP_FAILED', str_replace(JPATH_SITE . '/', '', $file)));
        }
    }

    /**
     * How many layouts are in the database only. They are not used while the storage option is
     * Files.
     */
    public function databaseOnly(): int
    {
        $count = 0;
        foreach ($this->database->rows() as $row) {
            if (in_array($row->type, Validate::LAYOUT_TYPES, true) && $this->safe($row->template, $row->name)
                && !$this->files->exists((string) $row->name, (string) $row->template, (string) $row->type)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Copy every file that has no counterpart in the database into the database. Files are not
     * changed and existing database entries are not overwritten.
     *
     * @return  array  copied and skipped counts
     */
    public function importFiles(): array
    {
        $copied  = 0;
        $skipped = 0;

        foreach ($this->layoutFiles() as [$type, $template, $name, $path]) {
            $layout = \json_decode((string) file_get_contents($path), true);
            if (!is_array($layout) || !isset($layout['data']) || $this->database->exists($name, $template, $type)) {
                $skipped++;
                continue;
            }
            $this->database->save($name, $template, $type, $layout);
            $copied++;
        }

        foreach ($this->moduleFiles() as [$id, $path]) {
            $json = (string) file_get_contents($path);
            if (!is_array(\json_decode($json, true)) || $this->database->findModuleLayout($id) !== null) {
                $skipped++;
                continue;
            }
            $this->database->saveModuleLayout($id, $json);
            $copied++;
        }

        foreach ($this->contentFiles() as [$template, $itemId, $elementId, $path]) {
            $json = (string) file_get_contents($path);
            if (!is_array(\json_decode($json, true)) || $this->database->findContentData($template, $itemId, $elementId) !== null) {
                $skipped++;
                continue;
            }
            $this->database->saveContentData($template, $itemId, $elementId, $json);
            $copied++;
        }

        return ['copied' => $copied, 'skipped' => $skipped];
    }

    /**
     * Write everything in the database to the files the file storage reads, replacing files of
     * the same name. The database is not changed.
     *
     * @return  int  number of files written
     */
    public function exportDatabase(): int
    {
        $written = 0;

        foreach ($this->database->rows() as $row) {
            if ($row->type === DatabaseLayoutRepository::TYPE_MODULE) {
                if (!ctype_digit((string) $row->name)) {
                    continue;
                }
                $this->files->saveModuleLayout($row->name, (string) $row->data);
                $written++;
                continue;
            }
            if (!in_array($row->type, Validate::LAYOUT_TYPES, true) || !$this->safe($row->template, $row->name)) {
                continue;
            }
            $data = \json_decode((string) $row->data, true);
            $this->files->save($row->name, $row->template, $row->type, [
                'title'     => $row->title,
                'desc'      => (string) $row->description,
                'thumbnail' => $row->thumbnail,
                'data'      => is_array($data) ? $data : [],
                'name'      => $row->name,
            ]);
            $written++;
        }

        foreach ($this->database->contentRows() as $row) {
            if (!$this->safe($row->template, null, $row->element_id)) {
                continue;
            }
            $this->files->saveContentData($row->template, (int) $row->item_id, $row->element_id, (string) $row->data);
            $written++;
        }

        return $written;
    }
}
