<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Layout;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

defined('_JEXEC') or die;

/**
 * Layouts stored in the tables of com_astroid.
 *
 * #__astroid_layouts       one row per layout, identified by (type, template, name). Module layouts
 *                          use the type "module", an empty template and the module id as name.
 * #__astroid_content_data  the widget data an article overrides in its article layout.
 *
 * Unlike the file repository this one knows nothing about the layouts a template ships: a layout
 * that is not in the database is simply not found. ChainLayoutRepository combines the two.
 */
class DatabaseLayoutRepository
{
    public const TYPE_MODULE = 'module';

    public const CONTEXT_ARTICLE = 'com_content.article';

    protected DatabaseInterface $db;

    public function __construct(?DatabaseInterface $db = null)
    {
        $this->db = $db ?: Factory::getContainer()->get(DatabaseInterface::class);
    }

    /**
     * Get the row of a layout, or null.
     */
    protected function row(string $name, string $template, string $type): ?object
    {
        $db    = $this->db;
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'name', 'title', 'description', 'thumbnail', 'data']))
            ->from($db->quoteName('#__astroid_layouts'))
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('template') . ' = :template')
            ->where($db->quoteName('name') . ' = :name')
            ->bind(':type', $type)
            ->bind(':template', $template)
            ->bind(':name', $name);

        return $db->setQuery($query)->loadObject() ?: null;
    }

    /**
     * Get one layout in the shape the layout files have, or an empty array.
     */
    public function find(string $name, string $template, string $type): array
    {
        if ($name === '') {
            return [];
        }
        $row = $this->row($name, $template, $type);
        if (!$row) {
            return [];
        }
        $data = \json_decode((string) $row->data, true);

        return [
            'title'     => $row->title,
            'desc'      => (string) $row->description,
            'thumbnail' => $row->thumbnail,
            'data'      => is_array($data) ? $data : [],
            'name'      => $row->name,
        ];
    }

    /**
     * List the layouts of a type: title, desc, thumbnail (url) and name of each.
     */
    public function list(string $template, string $type): array
    {
        $db    = $this->db;
        $query = $db->getQuery(true)
            ->select($db->quoteName(['name', 'title', 'description', 'thumbnail']))
            ->from($db->quoteName('#__astroid_layouts'))
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('template') . ' = :template')
            ->order($db->quoteName('id') . ' ASC')
            ->bind(':type', $type)
            ->bind(':template', $template);

        $layouts = [];
        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $layouts[] = [
                'title'     => Text::_($row->title !== '' ? $row->title : $row->name),
                'desc'      => Text::_((string) $row->description),
                'thumbnail' => $row->thumbnail !== '' ? Uri::root() . "media/templates/site/{$template}/images/{$type}/" . $row->thumbnail : '',
                'name'      => $row->name,
            ];
        }

        return $layouts;
    }

    /**
     * The complete layouts of a type, as find() returns them, keyed by name.
     */
    public function all(string $template, string $type): array
    {
        $layouts = [];
        foreach ($this->list($template, $type) as $item) {
            $layouts[$item['name']] = $this->find($item['name'], $template, $type);
        }

        return $layouts;
    }

    public function exists(string $name, string $template, string $type): bool
    {
        return $name !== '' && $this->row($name, $template, $type) !== null;
    }

    /**
     * When a layout was last saved (UTC), or null when it is not in the database.
     */
    public function modified(string $name, string $template, string $type): ?string
    {
        $db    = $this->db;
        $query = $db->getQuery(true)
            ->select($db->quoteName('modified'))
            ->from($db->quoteName('#__astroid_layouts'))
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('template') . ' = :template')
            ->where($db->quoteName('name') . ' = :name')
            ->bind(':type', $type)
            ->bind(':template', $template)
            ->bind(':name', $name);

        return $db->setQuery($query)->loadResult() ?: null;
    }

    /**
     * When the widget data of an item was last saved (UTC), or null when it is not in the database.
     */
    public function contentModified(string $template, $itemId, string $elementId): ?string
    {
        $id = $this->contentDataId($template, (int) $itemId, $elementId);
        if (!$id) {
            return null;
        }
        $db    = $this->db;
        $query = $db->getQuery(true)
            ->select($db->quoteName('modified'))
            ->from($db->quoteName('#__astroid_content_data'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadResult() ?: null;
    }

    /**
     * Create or replace a layout. $layout has the keys title, desc, thumbnail and data;
     * data is the layout itself, as an array or a JSON string.
     */
    public function save(string $name, string $template, string $type, array $layout): void
    {
        $data = $layout['data'] ?? [];
        $json = is_string($data) ? $data : (string) \json_encode($data);

        $row = (object) [
            'title'       => (string) ($layout['title'] ?? ''),
            'description' => (string) ($layout['desc'] ?? ''),
            'thumbnail'   => (string) ($layout['thumbnail'] ?? ''),
            'data'        => $json,
            'hash'        => md5($json),
            'modified'    => Factory::getDate()->toSql(),
            'modified_by' => $this->userId(),
        ];

        $existing = $this->row($name, $template, $type);
        if ($existing) {
            $row->id = (int) $existing->id;
            $this->db->updateObject('#__astroid_layouts', $row, 'id');

            return;
        }

        $row->uuid       = $this->uuid();
        $row->type       = $type;
        $row->template   = $template;
        $row->name       = $name;
        $row->created    = $row->modified;
        $row->created_by = $row->modified_by;
        $this->db->insertObject('#__astroid_layouts', $row);
    }

    /**
     * Delete layouts by name. Returns the thumbnails the deleted layouts used.
     */
    public function delete(array $names, string $template, string $type): array
    {
        $thumbnails = [];
        $db         = $this->db;
        foreach ($names as $name) {
            $name = (string) $name;
            $row  = $this->row($name, $template, $type);
            if (!$row) {
                continue;
            }
            if ($row->thumbnail !== '') {
                $thumbnails[] = $row->thumbnail;
            }
            $id    = (int) $row->id;
            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__astroid_layouts'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $id, ParameterType::INTEGER);
            $db->setQuery($query)->execute();

            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__astroid_assignments'))
                ->where($db->quoteName('layout_id') . ' = :id')
                ->bind(':id', $id, ParameterType::INTEGER);
            $db->setQuery($query)->execute();
        }

        return $thumbnails;
    }

    /**
     * Get the layout of a module, or null when it has none in the database.
     */
    public function findModuleLayout($moduleId): ?array
    {
        if (empty($moduleId)) {
            return null;
        }
        $row = $this->row((string) $moduleId, '', self::TYPE_MODULE);
        if (!$row) {
            return null;
        }
        $data = \json_decode((string) $row->data, true);

        return is_array($data) ? $data : null;
    }

    public function saveModuleLayout($moduleId, string $json): void
    {
        $this->save((string) $moduleId, '', self::TYPE_MODULE, ['data' => $json]);
    }

    /**
     * Get the id of the widget data row of an item, or 0.
     */
    protected function contentDataId(string $template, int $itemId, string $elementId): int
    {
        $db      = $this->db;
        $context = self::CONTEXT_ARTICLE;
        $query   = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__astroid_content_data'))
            ->where($db->quoteName('context') . ' = :context')
            ->where($db->quoteName('item_id') . ' = :item')
            ->where($db->quoteName('template') . ' = :template')
            ->where($db->quoteName('element_id') . ' = :element')
            ->bind(':context', $context)
            ->bind(':item', $itemId, ParameterType::INTEGER)
            ->bind(':template', $template)
            ->bind(':element', $elementId);

        return (int) $db->setQuery($query)->loadResult();
    }

    public function findContentData(string $template, $itemId, string $elementId): ?array
    {
        $id = $this->contentDataId($template, (int) $itemId, $elementId);
        if (!$id) {
            return null;
        }
        $db    = $this->db;
        $query = $db->getQuery(true)
            ->select($db->quoteName('data'))
            ->from($db->quoteName('#__astroid_content_data'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $data = \json_decode((string) $db->setQuery($query)->loadResult(), true);

        return is_array($data) ? $data : null;
    }

    public function saveContentData(string $template, $itemId, string $elementId, string $json): void
    {
        $row = (object) [
            'data'     => $json,
            'modified' => Factory::getDate()->toSql(),
        ];
        $id = $this->contentDataId($template, (int) $itemId, $elementId);
        if ($id) {
            $row->id = $id;
            $this->db->updateObject('#__astroid_content_data', $row, 'id');

            return;
        }
        $row->context    = self::CONTEXT_ARTICLE;
        $row->item_id    = (int) $itemId;
        $row->template   = $template;
        $row->element_id = $elementId;
        $this->db->insertObject('#__astroid_content_data', $row);
    }

    public function deleteContentData(string $template, $itemId, string $elementId): void
    {
        $id = $this->contentDataId($template, (int) $itemId, $elementId);
        if (!$id) {
            return;
        }
        $db    = $this->db;
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__astroid_content_data'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    public function deleteContentDataOfItem($itemId): void
    {
        $db      = $this->db;
        $itemId  = (int) $itemId;
        $context = self::CONTEXT_ARTICLE;
        $query   = $db->getQuery(true)
            ->delete($db->quoteName('#__astroid_content_data'))
            ->where($db->quoteName('context') . ' = :context')
            ->where($db->quoteName('item_id') . ' = :item')
            ->bind(':context', $context)
            ->bind(':item', $itemId, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    /**
     * Number of layouts (module layouts included) and of article widget data rows.
     */
    public function counts(): array
    {
        $db    = $this->db;
        $query = $db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__astroid_layouts'));
        $layouts = (int) $db->setQuery($query)->loadResult();
        $query = $db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__astroid_content_data'));
        $content = (int) $db->setQuery($query)->loadResult();

        return ['layouts' => $layouts, 'content' => $content];
    }

    /**
     * Every layout row: type, template, name, title, description, thumbnail and data (JSON).
     */
    public function rows(): array
    {
        $db    = $this->db;
        $query = $db->getQuery(true)
            ->select($db->quoteName(['type', 'template', 'name', 'title', 'description', 'thumbnail', 'data']))
            ->from($db->quoteName('#__astroid_layouts'))
            ->order($db->quoteName('id') . ' ASC');

        return $db->setQuery($query)->loadObjectList() ?: [];
    }

    /**
     * Every article widget data row: template, item_id, element_id and data (JSON).
     */
    public function contentRows(): array
    {
        $db      = $this->db;
        $context = self::CONTEXT_ARTICLE;
        $query   = $db->getQuery(true)
            ->select($db->quoteName(['template', 'item_id', 'element_id', 'data']))
            ->from($db->quoteName('#__astroid_content_data'))
            ->where($db->quoteName('context') . ' = :context')
            ->order($db->quoteName('id') . ' ASC')
            ->bind(':context', $context);

        return $db->setQuery($query)->loadObjectList() ?: [];
    }

    protected function userId(): int
    {
        try {
            $user = Factory::getApplication()->getIdentity();

            return $user ? (int) $user->id : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * A random (version 4) UUID.
     */
    protected function uuid(): string
    {
        $bytes    = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
