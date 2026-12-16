<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Layout;

use Joomla\CMS\Component\ComponentHelper;

defined('_JEXEC') or die;

/**
 * Gives access to the layout repository in use.
 */
class Repository
{
    protected static ?LayoutRepositoryInterface $instance = null;

    public static function get(): LayoutRepositoryInterface
    {
        if (self::$instance === null) {
            self::$instance = self::useDatabase() ? new ChainLayoutRepository() : new FileLayoutRepository();
        }
        return self::$instance;
    }

    /**
     * Layouts go to the database when the Astroid component is installed and enabled, unless its
     * options ask for files. Without the component Astroid works with files only, as it always did.
     */
    protected static function useDatabase(): bool
    {
        try {
            if (!ComponentHelper::isEnabled('com_astroid')) {
                return false;
            }

            return ComponentHelper::getParams('com_astroid')->get('storage', 'database') !== 'files';
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function set(?LayoutRepositoryInterface $repository): void
    {
        self::$instance = $repository;
    }
}
