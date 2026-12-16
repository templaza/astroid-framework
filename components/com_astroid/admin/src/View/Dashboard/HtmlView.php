<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Joomla\Component\Astroid\Administrator\View\Dashboard;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

\defined('_JEXEC') or die;

class HtmlView extends BaseHtmlView
{
    /** @var array Astroid templates and their styles */
    public $templates = [];

    /** @var array System checks */
    public $checks = [];

    /** @var array Data folder state per template */
    public $folders = [];

    /** @var array|null Layout counts */
    public $storage;

    /** @var bool */
    public $needsServerRule = false;

    /** @var bool */
    public $canAdmin = false;

    /** @var array Layouts that are checked out for editing */
    public $locks = [];

    /** @var bool */
    public $canCheckin = false;

    /** @var bool */
    public $canBuild = false;

    public function display($tpl = null)
    {
        $model                 = $this->getModel();
        $this->templates       = $model->getTemplates();
        $this->checks          = $model->getChecks();
        $this->folders         = $model->getFolders();
        $this->storage         = $model->getStorage();
        $this->needsServerRule = $model->needsServerRule();

        $user           = Factory::getApplication()->getIdentity();
        $this->canAdmin = $user->authorise('core.admin', 'com_astroid');

        // The builder keeps its drafts in a table of this component, so it needs the library too.
        $this->canBuild = $model->isLibraryLoaded() && \Astroid\Layout\Draft::available()
            && ($this->canAdmin || $user->authorise('astroid.layout.edit', 'com_astroid'));

        $this->locks      = $model->getLocks();
        $this->canCheckin = $this->canAdmin || $user->authorise('core.manage', 'com_checkin');

        ToolbarHelper::title(Text::_('COM_ASTROID'), 'bookmark');
        if ($this->canAdmin || $user->authorise('core.options', 'com_astroid')) {
            ToolbarHelper::preferences('com_astroid');
        }

        parent::display($tpl);
    }
}
