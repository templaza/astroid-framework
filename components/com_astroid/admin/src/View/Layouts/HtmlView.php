<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Joomla\Component\Astroid\Administrator\View\Layouts;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

\defined('_JEXEC') or die;

/**
 * The layouts of the Astroid templates: page layouts, sub layouts and article layouts, with
 * where each is used and the way into the Front-end Builder.
 */
class HtmlView extends BaseHtmlView
{
    /** @var array Layouts per template */
    public $layouts = [];

    /** @var string The template that is shown, '' for all */
    public $template = '';

    /** @var bool */
    public $canBuild = false;

    public function display($tpl = null)
    {
        $app   = Factory::getApplication();
        $user  = $app->getIdentity();
        $admin = $user->authorise('core.admin', 'com_astroid');
        if (!$admin && !$user->authorise('core.manage', 'com_astroid')) {
            throw new \Exception(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $model          = $this->getModel();
        $this->layouts  = $model->getLayouts();
        $this->template = (string) $app->input->getCmd('template', '');
        if ($this->template !== '' && !isset($this->layouts[$this->template])) {
            $this->template = '';
        }
        $this->canBuild = $model->isLibraryLoaded() && \Astroid\Layout\Draft::available()
            && ($admin || $user->authorise('astroid.layout.edit', 'com_astroid'));

        ToolbarHelper::title(Text::_('COM_ASTROID_LAYOUTS_TITLE'), 'bookmark');
        ToolbarHelper::link('index.php?option=com_astroid', 'COM_ASTROID_LAYOUTS_DASHBOARD', 'arrow-left');
        if ($admin || $user->authorise('core.options', 'com_astroid')) {
            ToolbarHelper::preferences('com_astroid');
        }

        parent::display($tpl);
    }
}
