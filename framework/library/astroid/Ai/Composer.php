<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Ai;

defined('_JEXEC') or die;

/**
 * Turns a checked section (Validator::section) into the layout data of Astroid, the way the
 * Front-end Builder makes a section, a row, a column and an element: ids, the sizes for every
 * screen, parameters as a list of name and value, and a list of items as the JSON the item form
 * stores.
 *
 * A widget starts from the settings and the images of its sample content, as it does when it is
 * added by hand. The placeholder texts of the sample are left out.
 */
class Composer
{
    protected Catalog $catalog;

    public function __construct(Catalog $catalog)
    {
        $this->catalog = $catalog;
    }

    public function section(array $section, string $fallbackTitle = 'Astroid Section'): array
    {
        $rows = [];
        foreach ($section['rows'] as $row) {
            $cols = [];
            foreach ($row['columns'] as $column) {
                $size     = (int) $column['size'];
                // Narrow columns stand two in a line on a tablet, the others under each other.
                $tablet   = $size <= 3 ? 6 : 12;
                $elements = [];
                foreach ($column['elements'] as $element) {
                    $made = $this->element($element);
                    if ($made !== null) {
                        $elements[] = $made;
                    }
                }
                $cols[] = [
                    'id'       => self::id(),
                    'type'     => 'column',
                    'size'     => ['xxl' => $size, 'xl' => $size, 'lg' => $size, 'md' => $tablet, 'sm' => 12, 'xs' => 12],
                    'elements' => $elements,
                ];
            }
            $rows[] = ['id' => self::id(), 'type' => 'row', 'cols' => $cols];
        }

        return [
            'id'     => self::id(),
            'type'   => 'section',
            'rows'   => $rows,
            'params' => [['name' => 'title', 'value' => $section['title'] !== '' ? $section['title'] : $fallbackTitle]],
        ];
    }

    protected function element(array $element): ?array
    {
        $widget = $this->catalog->get($element['type']);
        if ($widget === null) {
            return null;
        }
        $sample = $widget['sample'];
        $values = ['title' => $widget['title']];
        foreach ($sample as $name => $value) {
            // The texts of the sample are placeholders: a text the AI did not write stays empty.
            $kind = $widget['fields'][$name]['kind'] ?? '';
            if (!isset($widget['lists'][$name]) && is_scalar($value) && !in_array($kind, ['text', 'textarea', 'html'], true)) {
                $values[$name] = (string) $value;
            }
        }
        foreach ($element['params'] as $param) {
            $values[$param['name']] = $param['value'];
        }
        $given = array_column($element['lists'], 'items', 'field');
        foreach ($widget['lists'] as $name => $list) {
            $samples = isset($sample[$name]) && is_array($sample[$name]) ? array_values(array_filter($sample[$name], 'is_array')) : [];
            $items   = [];
            if (isset($given[$name])) {
                foreach ($given[$name] as $index => $item) {
                    $item = array_column($item['params'], 'value', 'name');
                    foreach ($list['fields'] as $key => $field) {
                        if ($field['kind'] === 'options') {
                            if (isset($item[$key])) {
                                $item[$key] = self::rows($item[$key], $field['columns']);
                            }
                        } elseif (!isset($item[$key]) && $field['kind'] === 'switch') {
                            // A switch the AI did not set is off or on as the form has it, not
                            // as another item of the sample happens to say (a required field).
                            $item[$key] = (string) $field['default'];
                        }
                    }
                    if ($samples) {
                        // What the AI does not write (the image, the style) comes from the sample
                        // items in turn; their texts do not.
                        $base = $samples[$index % count($samples)];
                        foreach ($base as $key => $value) {
                            $kind = $list['fields'][$key]['kind'] ?? '';
                            if (!isset($item[$key]) && is_scalar($value) && !in_array($kind, ['text', 'textarea', 'html', 'url', 'options'], true)) {
                                $item[$key] = (string) $value;
                            }
                        }
                    }
                    $items[] = $item;
                }
            } else {
                $items = $samples;
            }
            if ($items) {
                $values[$name] = (string) \json_encode(array_map(static function (array $item): array {
                    $params = [];
                    foreach ($item as $key => $value) {
                        if (is_scalar($value)) {
                            $params[] = ['name' => (string) $key, 'value' => (string) $value];
                        }
                    }

                    return ['id' => self::id(), 'params' => $params];
                }, $items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        $params = [];
        foreach ($values as $name => $value) {
            $params[] = ['name' => (string) $name, 'value' => $value];
        }

        return ['id' => self::id(), 'type' => $element['type'], 'state' => 1, 'params' => $params];
    }

    /**
     * The rows of a field of kind "options" (Validator::rows) as the JSON a list stores.
     *
     * @param string[] $columns
     */
    protected static function rows(string $value, array $columns): string
    {
        $rows = [];
        foreach (Validator::rows($value, count($columns)) as $cells) {
            $params = [];
            foreach ($columns as $index => $name) {
                $params[] = ['name' => $name, 'value' => $cells[$index]];
            }
            $rows[] = ['id' => self::id(), 'params' => $params];
        }

        return (string) \json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    protected static function id(): string
    {
        return (string) random_int(1000000000000, 9999999999999);
    }
}
