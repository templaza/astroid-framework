<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Joomla\Component\Astroid\Administrator\View\Widgets;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Toolbar\ToolbarHelper;

\defined('_JEXEC') or die;

/**
 * The list of the widgets of the site, where each of them can be turned on and off.
 */
class HtmlView extends BaseHtmlView
{
    /** @var array The rows of the list */
    public $items = [];

    /** @var array<string, string> Where widgets come from, for the filter */
    public $sources = [];

    /** @var string */
    public $filterSearch = '';

    /** @var string '', 1 or 0 */
    public $filterState = '';

    /** @var string */
    public $filterSource = '';

    /** @var array<string, string[]> The layouts that use each widget, by type */
    public $usage = [];

    /** @var int How many widgets are turned off, of all */
    public $offCount = 0;

    /** @var Pagination */
    public $pagination;

    /** @var bool Whether the user may turn widgets on and off */
    public $canChange = false;

    /** @var bool */
    public $libraryLoaded = true;

    public function display($tpl = null)
    {
        $app   = Factory::getApplication();
        $user  = $app->getIdentity();
        $admin = $user->authorise('core.admin', 'com_astroid');
        if (!$admin && !$user->authorise('core.manage', 'com_astroid')) {
            throw new \Exception(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $model = $app->bootComponent('com_astroid')->getMVCFactory()->createModel('Widgets', 'Administrator', ['ignore_request' => true]);

        $this->libraryLoaded = $model->isLibraryLoaded();
        $this->sources       = $model->getSources();
        $state               = 'com_astroid.widgets.filter.';
        $this->filterSearch  = trim((string) $app->getUserStateFromRequest($state . 'search', 'filter_search', '', 'string'));
        $this->filterState   = (string) $app->getUserStateFromRequest($state . 'state', 'filter_state', '', 'cmd');
        if (!in_array($this->filterState, ['0', '1'], true)) {
            $this->filterState = '';
        }
        $this->filterSource = (string) $app->getUserStateFromRequest($state . 'source', 'filter_source', '', 'string');
        if (!isset($this->sources[$this->filterSource])) {
            $this->filterSource = '';
        }
        $this->items = $model->getItems($this->filterSearch, $this->filterState, $this->filterSource);
        $this->usage = $model->getUsage();
        foreach ($model->getWidgets() as $widget) {
            $this->offCount += $widget['enabled'] ? 0 : 1;
        }

        $limit = (int) $app->getUserStateFromRequest('global.list.limit', 'limit', (int) $app->get('list_limit', 20), 'uint');
        $start = (int) $app->getUserStateFromRequest($state . 'start', 'limitstart', 0, 'uint');
        $total = count($this->items);
        if ($limit > 0) {
            $start = $start >= $total ? 0 : (int) (floor($start / $limit) * $limit);
        } else {
            $start = 0;
        }
        $app->setUserState($state . 'start', $start);
        $this->pagination = new Pagination($total, $start, $limit);
        $this->items      = $limit > 0 ? array_slice($this->items, $start, $limit) : $this->items;

        $this->canChange = $this->libraryLoaded && ($admin || $user->authorise('core.options', 'com_astroid'));

        ToolbarHelper::title(Text::_('COM_ASTROID') . ': ' . Text::_('COM_ASTROID_WIDGETS_TITLE'), 'bookmark');
        if ($this->canChange) {
            ToolbarHelper::publish('widgets.publish', 'JTOOLBAR_ENABLE', true);
            ToolbarHelper::unpublish('widgets.unpublish', 'JTOOLBAR_DISABLE', true);
        }
        if ($admin || $user->authorise('core.options', 'com_astroid')) {
            ToolbarHelper::preferences('com_astroid');
        }

        parent::display($tpl);
    }
}
