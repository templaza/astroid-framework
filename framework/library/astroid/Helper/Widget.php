<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Helper;

use Joomla\CMS\Component\ComponentHelper;

defined('_JEXEC') or die;

/**
 * The widgets (elements) a site has turned off in the Astroid component (view=widgets).
 *
 * A widget that is off is not offered when an element is added to a layout. Layouts that use it
 * already keep showing it, and it can still be edited or removed there.
 */
class Widget
{
    /** The option of com_astroid that holds the types, separated by commas */
    public const OPTION = 'disabled_widgets';

    /** Parts a page layout cannot do without: they stay on */
    public const REQUIRED = ['component', 'message', 'module_position'];

    /** @var string[]|null */
    protected static $disabled = null;

    /**
     * The types of the widgets that are turned off.
     *
     * @return string[]
     */
    public static function disabled(): array
    {
        if (self::$disabled === null) {
            self::$disabled = [];
            try {
                if (ComponentHelper::isEnabled('com_astroid')) {
                    self::$disabled = self::parse((string) ComponentHelper::getParams('com_astroid')->get(self::OPTION, ''));
                }
            } catch (\Throwable $e) {
                self::$disabled = [];
            }
        }

        return self::$disabled;
    }

    public static function isDisabled(string $type): bool
    {
        return in_array($type, self::disabled(), true);
    }

    /**
     * The types in a stored value, without the ones that have to stay on.
     *
     * @return string[]
     */
    public static function parse(string $value): array
    {
        $types = [];
        foreach (explode(',', $value) as $type) {
            $type = trim($type);
            if ($type !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $type) && !in_array($type, self::REQUIRED, true)) {
                $types[$type] = $type;
            }
        }

        return array_values($types);
    }

    /** Read the option again, after it was saved. */
    public static function reset(): void
    {
        self::$disabled = null;
    }
}
