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
 * Checks what the AI answered against the catalog. Nothing of the answer is trusted: a widget
 * that is not in the catalog goes, so does a parameter the form of the widget does not have,
 * every value is brought to the kind of its field, HTML goes through the filter it is given, and
 * the columns of a row are made to add up to 12.
 *
 * What comes out has the shape of Schema::section() and only holds what the Composer may use.
 */
class Validator
{
    public const MAX_SECTIONS = 12;
    public const MAX_ROWS     = 4;
    public const MAX_COLUMNS  = 6;
    public const MAX_ELEMENTS = 8;
    public const MAX_ITEMS    = 12;

    protected Catalog $catalog;

    /** @var callable */
    protected $html;

    /** How many parts of the last answer were left out. */
    public int $dropped = 0;

    /**
     * @param callable $html  Cleans the HTML of an editor field: string in, string out
     */
    public function __construct(Catalog $catalog, callable $html)
    {
        $this->catalog = $catalog;
        $this->html    = $html;
    }

    /**
     * @return array  [['name' => string, 'brief' => string], …]
     *
     * @throws AiException  when there is no section in the answer
     */
    public function outline($raw): array
    {
        $sections = [];
        foreach (is_array($raw) && isset($raw['sections']) && is_array($raw['sections']) ? $raw['sections'] : [] as $item) {
            $name = is_array($item) ? self::plain($item['name'] ?? '', 80) : '';
            if ($name !== '' && count($sections) < self::MAX_SECTIONS) {
                $sections[] = ['name' => $name, 'brief' => self::plain($item['brief'] ?? '', 400)];
            }
        }
        if (!$sections) {
            throw new AiException('ASTROID_AI_ERROR_NO_OUTLINE', 502);
        }

        return $sections;
    }

    /**
     * @throws AiException  when nothing of the section can be used
     */
    public function section($raw): array
    {
        $this->dropped = 0;
        $rows = [];
        foreach (is_array($raw) && isset($raw['rows']) && is_array($raw['rows']) ? $raw['rows'] : [] as $row) {
            $columns = [];
            foreach (is_array($row) && isset($row['columns']) && is_array($row['columns']) ? $row['columns'] : [] as $column) {
                if (!is_array($column) || count($columns) >= self::MAX_COLUMNS) {
                    $this->dropped++;
                    continue;
                }
                $elements = [];
                foreach (isset($column['elements']) && is_array($column['elements']) ? $column['elements'] : [] as $element) {
                    $clean = count($elements) < self::MAX_ELEMENTS ? $this->element($element) : null;
                    if ($clean === null) {
                        $this->dropped++;
                    } else {
                        $elements[] = $clean;
                    }
                }
                $columns[] = ['size' => (int) (is_numeric($column['size'] ?? null) ? $column['size'] : 0), 'elements' => $elements];
            }
            // A row is worth keeping when it shows something.
            if (count($rows) < self::MAX_ROWS && array_filter(array_column($columns, 'elements'))) {
                $sizes = self::sizes(array_column($columns, 'size'));
                foreach ($columns as $index => &$column) {
                    $column['size'] = $sizes[$index];
                }
                unset($column);
                $rows[] = ['columns' => $columns];
            } elseif ($columns) {
                $this->dropped++;
            }
        }
        if (!$rows) {
            throw new AiException('ASTROID_AI_ERROR_NO_SECTION', 502);
        }

        return ['title' => self::plain(is_array($raw) ? ($raw['title'] ?? '') : '', 120), 'rows' => $rows];
    }

    /**
     * The texts of one widget as the AI rewrote them (see Content): the element of the answer,
     * with its list items kept at their place, so that each can be matched with the item it
     * was written for.
     *
     * @throws AiException  when the answer is not about this widget
     */
    public function content($raw, string $type): array
    {
        $widget = $this->catalog->get($type);
        if ($widget === null || !is_array($raw)) {
            throw new AiException('ASTROID_AI_ERROR_UNREADABLE', 502);
        }
        $this->dropped = 0;
        $lists = [];
        foreach (isset($raw['lists']) && is_array($raw['lists']) ? $raw['lists'] : [] as $list) {
            $field = is_array($list) && is_string($list['field'] ?? null) ? $list['field'] : '';
            if (!isset($widget['lists'][$field]) || isset($lists[$field])) {
                $this->dropped++;
                continue;
            }
            $items = [];
            foreach (isset($list['items']) && is_array($list['items']) ? array_slice($list['items'], 0, self::MAX_ITEMS) : [] as $item) {
                $items[] = ['params' => $this->params(is_array($item) ? ($item['params'] ?? null) : null, $widget['lists'][$field]['fields'])];
            }
            $lists[$field] = ['field' => $field, 'items' => $items];
        }

        return ['type' => $type, 'params' => $this->params($raw['params'] ?? null, $widget['fields']), 'lists' => array_values($lists)];
    }

    protected function element($raw): ?array
    {
        $type   = is_array($raw) && is_string($raw['type'] ?? null) ? $raw['type'] : '';
        $widget = $this->catalog->get($type);
        if ($widget === null) {
            return null;
        }
        $lists = [];
        foreach (isset($raw['lists']) && is_array($raw['lists']) ? $raw['lists'] : [] as $list) {
            $field = is_array($list) && is_string($list['field'] ?? null) ? $list['field'] : '';
            if (!isset($widget['lists'][$field]) || isset($lists[$field])) {
                $this->dropped++;
                continue;
            }
            $items = [];
            foreach (isset($list['items']) && is_array($list['items']) ? $list['items'] : [] as $item) {
                $params = $this->params(is_array($item) ? ($item['params'] ?? null) : null, $widget['lists'][$field]['fields']);
                if ($params && count($items) < self::MAX_ITEMS) {
                    $items[] = ['params' => $params];
                } else {
                    $this->dropped++;
                }
            }
            if ($items) {
                $lists[$field] = ['field' => $field, 'items' => $items];
            }
        }

        return ['type' => $type, 'params' => $this->params($raw['params'] ?? null, $widget['fields']), 'lists' => array_values($lists)];
    }

    /**
     * @param array $fields  name => field of the catalog
     */
    protected function params($raw, array $fields): array
    {
        $params = [];
        foreach (is_array($raw) ? $raw : [] as $param) {
            $name = is_array($param) && is_string($param['name'] ?? null) ? $param['name'] : '';
            if (!isset($fields[$name]) || isset($params[$name]) || !is_scalar($param['value'] ?? null)) {
                $this->dropped++;
                continue;
            }
            $value = $this->value((string) $param['value'], $fields[$name]);
            if ($value === null) {
                $this->dropped++;
            } else {
                $params[$name] = ['name' => $name, 'value' => $value];
            }
        }

        return array_values($params);
    }

    /**
     * The value as its field takes it, or null when it is of no use.
     */
    protected function value(string $value, array $field): ?string
    {
        switch ($field['kind']) {
            case 'text':
                return self::plain($value, 300);
            case 'textarea':
                return self::plain($value, 2000, true);
            case 'html':
                // Code goes with what it holds, before the filter takes the other tags away.
                $value = (string) preg_replace('~<(script|style|iframe|object|embed|svg|template|noscript)\b[^>]*>.*?(</\1\s*>|$)~is', '', mb_substr($value, 0, 8000));

                return trim((string) ($this->html)($value));
            case 'url':
                $value = trim($value);

                return preg_match('~^(https?://|mailto:|tel:|/(?!/)|#|index\.php\?)[^\s<>"\'\\\\]*$~i', $value) ? mb_substr($value, 0, 500) : '#';
            case 'icon':
                $value = trim(preg_replace('/\s+/', ' ', $value));

                return preg_match('/^(fa[srlbdt]?|fa-(solid|regular|brands|light|thin|duotone)|as-icon)( [a-z0-9-]+){1,3}$/', $value) ? $value : null;
            case 'choice':
                return in_array($value, $field['options'], true) ? $value : null;
            case 'switch':
                return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true) ? '1' : '0';
            case 'number':
                if (!is_numeric(trim($value))) {
                    return null;
                }

                return (string) (0 + max($field['min'], min($field['max'], round((float) $value, 2))));
            case 'options':
                $rows = self::rows($value, count($field['columns']));

                return $rows ? implode("\n", array_map(static fn (array $row): string => implode(' | ', $row), $rows)) : null;
        }

        return null;
    }

    /**
     * The rows of a field of kind "options": a row on a line, its texts separated by "|". A row
     * that gives fewer texts than there are columns repeats its first one.
     *
     * @return string[][]
     */
    public static function rows(string $value, int $columns): array
    {
        $rows = [];
        foreach (preg_split('/\R/u', mb_substr($value, 0, 4000)) ?: [] as $line) {
            $cells = array_map(static fn (string $cell): string => self::plain($cell, 200), explode('|', $line, $columns));
            if ($columns < 1 || $cells[0] === '' || count($rows) >= self::MAX_ITEMS) {
                continue;
            }
            for ($i = 1; $i < $columns; $i++) {
                if (($cells[$i] ?? '') === '') {
                    $cells[$i] = $cells[0];
                }
            }
            $rows[] = $cells;
        }

        return $rows;
    }

    protected static function plain($value, int $limit, bool $lines = false): string
    {
        $value = is_scalar($value) ? html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
        $value = $lines ? preg_replace('/[ \t]+/', ' ', $value) : preg_replace('/\s+/', ' ', $value);

        return mb_substr(trim((string) $value), 0, $limit);
    }

    /**
     * Widths that add up to 12, as close to the wanted ones as they can be.
     *
     * @param int[] $sizes
     *
     * @return int[]
     */
    public static function sizes(array $sizes): array
    {
        $count = count($sizes);
        if ($count === 0) {
            return [];
        }
        $sizes = array_map(static function ($size): int {
            return max(1, min(12, (int) $size));
        }, array_values($sizes));
        $sum = array_sum($sizes);
        if ($sum === 12) {
            return $sizes;
        }
        $scaled = array_map(static function (int $size) use ($sum): int {
            return max(1, (int) floor($size * 12 / $sum));
        }, $sizes);
        // What rounding left over goes to the widest columns, what is too much comes off them.
        $rest = 12 - array_sum($scaled);
        while ($rest !== 0) {
            $at = array_keys($scaled, max($scaled))[0];
            if ($rest > 0) {
                $order = $sizes;
                arsort($order);
                foreach (array_keys($order) as $index) {
                    if ($rest === 0) {
                        break;
                    }
                    $scaled[$index]++;
                    $rest--;
                }
            } else {
                $scaled[$at]--;
                $rest++;
            }
        }

        return $scaled;
    }
}
