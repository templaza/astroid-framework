<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Field;

defined('_JEXEC') or die;

use Astroid\Element\Layout;
use Joomla\CMS\Language\Text;

/**
 * A list of the sub layouts of the template. The value is the name of the sub layout.
 */
class AstroidsublayoutlistField extends AstroidlistField
{
    protected function getOptions()
    {
        $options = [(object) ['value' => '', 'text' => Text::_('ASTROID_SELECT_SUB_LAYOUT')]];
        foreach (Layout::getDatalayouts('', 'layouts') as $layout) {
            $layout    = (array) $layout;
            $options[] = (object) ['value' => $layout['name'], 'text' => Text::_($layout['title'])];
        }
        return $options;
    }
}
