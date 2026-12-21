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
 * The texts of one widget of a layout, for the actions of the AI that change words and nothing
 * else (see Extension): read out of the element in the shape the AI answers in, and the answer
 * turned into the changes the builder makes to that element.
 */
class Content
{
    protected const KINDS = ['text', 'textarea', 'html'];

    /**
     * @param array $element  An element of the layout: type and params ([['name', 'value'], …])
     *
     * @return array|null  type, params and lists ([['field', 'items' => [['params'], …]], …]) with
     *                     the texts that are filled in, or null when the widget has none
     */
    public static function texts(Catalog $catalog, array $element): ?array
    {
        $type   = is_string($element['type'] ?? null) ? $element['type'] : '';
        $widget = $catalog->get($type);
        if ($widget === null) {
            return null;
        }
        $values = [];
        foreach (isset($element['params']) && is_array($element['params']) ? $element['params'] : [] as $param) {
            if (is_array($param) && is_string($param['name'] ?? null) && is_scalar($param['value'] ?? null)) {
                $values[$param['name']] = (string) $param['value'];
            }
        }
        $params = self::pick($values, $widget['fields']);
        $lists  = [];
        foreach ($widget['lists'] as $field => $list) {
            $rows  = isset($values[$field]) ? \json_decode($values[$field], true) : null;
            $items = [];
            foreach (is_array($rows) ? array_slice($rows, 0, Validator::MAX_ITEMS) : [] as $row) {
                $own = [];
                foreach (is_array($row) && isset($row['params']) && is_array($row['params']) ? $row['params'] : [] as $param) {
                    if (is_array($param) && is_string($param['name'] ?? null) && is_scalar($param['value'] ?? null)) {
                        $own[$param['name']] = (string) $param['value'];
                    }
                }
                // An item without a text keeps its place: the answer is matched by position.
                $items[] = ['params' => self::pick($own, $list['fields'])];
            }
            if (array_filter(array_column($items, 'params'))) {
                $lists[] = ['field' => $field, 'items' => $items];
            }
        }
        if (!$params && !$lists) {
            return null;
        }

        return ['type' => $type, 'params' => $params, 'lists' => $lists];
    }

    /**
     * What to change in the element: only texts that were there, each list item by its position.
     *
     * @param array $before  What texts() gave
     * @param array $after   The answer of the AI, checked (Validator::content)
     *
     * @return array  params (name => value) and lists (field => [[name => value, …], …])
     */
    public static function patch(array $before, array $after): array
    {
        $patch = ['params' => [], 'lists' => []];
        $new   = array_column($after['params'] ?? [], 'value', 'name');
        foreach ($before['params'] as $param) {
            if (isset($new[$param['name']]) && $new[$param['name']] !== '' && $new[$param['name']] !== $param['value']) {
                $patch['params'][$param['name']] = $new[$param['name']];
            }
        }
        $given = array_column($after['lists'] ?? [], 'items', 'field');
        foreach ($before['lists'] as $list) {
            $items = [];
            foreach ($list['items'] as $index => $item) {
                $new = array_column($given[$list['field']][$index]['params'] ?? [], 'value', 'name');
                $own = [];
                foreach ($item['params'] as $param) {
                    if (isset($new[$param['name']]) && $new[$param['name']] !== '' && $new[$param['name']] !== $param['value']) {
                        $own[$param['name']] = $new[$param['name']];
                    }
                }
                $items[] = $own;
            }
            if (array_filter($items)) {
                $patch['lists'][$list['field']] = $items;
            }
        }

        return $patch;
    }

    protected static function pick(array $values, array $fields): array
    {
        $params = [];
        foreach ($fields as $name => $field) {
            if (in_array($field['kind'], self::KINDS, true) && isset($values[$name]) && trim($values[$name]) !== '') {
                $params[] = ['name' => $name, 'value' => mb_substr($values[$name], 0, 8000)];
            }
        }

        return $params;
    }
}
