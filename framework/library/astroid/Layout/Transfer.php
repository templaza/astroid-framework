<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Layout;

use Astroid\Helper\Validate;

defined('_JEXEC') or die;

/**
 * Copies layouts between the JSON files and the database, in both directions.
 *
 * Only the files the user saved (the params folders) take part. The presets a template ships in
 * its astroid folder stay files: they are read as a fallback and may change with a template update.
 */
class Transfer
{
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
