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
 * The JSON schemas of what the AI answers. They are short on purpose: not the layout data of
 * Astroid, with its ids and hundreds of settings, but a description the Composer turns into it.
 *
 * Structured output wants every property required and no other property allowed, and has no
 * objects with free keys: so the parameters are a list of name and value.
 */
class Schema
{
    /** The outline of a page: its sections from top to bottom. */
    public static function outline(): array
    {
        return self::object([
            'sections' => [
                'type'  => 'array',
                'items' => self::object([
                    'name'  => ['type' => 'string', 'description' => 'A short name, two or three words'],
                    'brief' => ['type' => 'string', 'description' => 'One sentence: what the section says and which widgets show it'],
                ]),
            ],
        ]);
    }

    /**
     * One section: rows of columns of widgets.
     *
     * @param string[] $types  The widget types of the catalog
     */
    public static function section(array $types): array
    {
        $element = self::element($types);

        return self::object([
            'title' => ['type' => 'string', 'description' => 'The name of the section in the builder'],
            'rows'  => [
                'type'  => 'array',
                'items' => self::object([
                    'columns' => [
                        'type'  => 'array',
                        'items' => self::object([
                            'size'     => ['type' => 'integer', 'description' => 'Width in twelfths: the columns of a row add up to 12'],
                            'elements' => ['type' => 'array', 'items' => $element],
                        ]),
                    ],
                ]),
            ],
        ]);
    }

    /**
     * One widget: its type, its parameters and its lists of items.
     *
     * @param string[] $types  The widget types it may be
     */
    public static function element(array $types): array
    {
        $params = [
            'type'  => 'array',
            'items' => self::object(['name' => ['type' => 'string'], 'value' => ['type' => 'string']]),
        ];

        return self::object([
            'type'   => ['type' => 'string', 'enum' => array_values($types)],
            'params' => $params,
            'lists'  => [
                'type'        => 'array',
                'description' => 'The lists of items of the widget, empty when it has none',
                'items'       => self::object([
                    'field' => ['type' => 'string'],
                    'items' => ['type' => 'array', 'items' => self::object(['params' => $params])],
                ]),
            ],
        ]);
    }

    protected static function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
    }
}
