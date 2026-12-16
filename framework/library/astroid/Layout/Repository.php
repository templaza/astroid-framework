<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Layout;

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
            self::$instance = new FileLayoutRepository();
        }
        return self::$instance;
    }

    public static function set(?LayoutRepositoryInterface $repository): void
    {
        self::$instance = $repository;
    }
}
