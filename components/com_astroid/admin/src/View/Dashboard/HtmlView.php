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

    /** @var array Numbers of templates, styles and layouts */
    public $stats = [];

    /** @var string The version of the Astroid library, '' when it is not installed */
    public $version = '';

    /** @var bool Whether Astroid Pro is installed and active */
    public $isPro = false;

    /** @var string Creating pages with AI: 'off', 'nokey' (on, without an API key), 'ready', '' when the library is not installed */
    public $ai = '';

    /** @var bool Whether the user may open the options of the component */
    public $canOptions = false;

    /** @var array<string, string> Links to the website, the documentation and the community of Astroid */
    public $links = [
        'docs'    => 'https://docs.astroidframe.work/',
        'videos'  => 'https://www.youtube.com/@Astroid-Joomla-Seamlessly',
        'issues'  => 'https://github.com/templaza/astroid-framework/issues',
        'jed'     => 'https://extensions.joomla.org/extension/astroid-framework/',
        'pro'     => 'https://astroidframe.work/pricing',
        'website' => 'https://astroidframe.work/',
    ];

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
        $this->stats      = $model->isLibraryLoaded()
            ? Factory::getApplication()->bootComponent('com_astroid')->getMVCFactory()->createModel('Layouts', 'Administrator', ['ignore_request' => true])->getStats()
            : [];
        $this->canCheckin = $this->canAdmin || $user->authorise('core.manage', 'com_checkin');
        if ($model->isLibraryLoaded()) {
            $this->version = (string) \Astroid\Framework::getVersion();
            $this->isPro   = (bool) \Astroid\Helper::isPro();
            $settings      = \Astroid\Ai\Settings::load();
            $this->ai      = $settings->ready() ? 'ready' : ($settings->enabled ? 'nokey' : 'off');
        }

        ToolbarHelper::title(Text::_('COM_ASTROID') . ': ' . Text::_('COM_ASTROID_MENU_DASHBOARD'), 'bookmark');
        $this->canOptions = $this->canAdmin || $user->authorise('core.options', 'com_astroid');
        if ($this->canOptions) {
            ToolbarHelper::preferences('com_astroid');
        }

        parent::display($tpl);
    }
}
