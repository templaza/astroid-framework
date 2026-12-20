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
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Toolbar\ToolbarHelper;

\defined('_JEXEC') or die;

/**
 * A list of the layouts of one type, of every Astroid template: page layouts (view=mainlayouts),
 * sub layouts (view=sublayouts) or article layouts (view=articlelayouts). The three views differ
 * only in the type; they share this class and the template tmpl/layouts/default.php.
 */
class HtmlView extends BaseHtmlView
{
    /** @var string The type of the layouts: main_layouts, layouts or article_layouts */
    public $type = 'main_layouts';

    /** @var array The rows of the list */
    public $items = [];

    /** @var string[] The Astroid templates of the site */
    public $templates = [];

    /** @var string The template the list is limited to, '' for all */
    public $filterTemplate = '';

    /** @var string */
    public $filterSearch = '';

    /** @var string The column the list is sorted by: template, title or name */
    public $order = 'template';

    /** @var string asc or desc */
    public $direction = 'asc';

    /** @var Pagination */
    public $pagination;

    /** @var bool Whether the user may release the lock of a layout somebody has checked out */
    public $canCheckin = false;

    /** @var bool Whether the user may create, change and delete layouts */
    public $canBuild = false;

    /** @var bool Whether a new layout can be made with AI: it is set up and the user may use it */
    public $canAi = false;

    public function display($tpl = null)
    {
        $app   = Factory::getApplication();
        $user  = $app->getIdentity();
        $admin = $user->authorise('core.admin', 'com_astroid');
        if (!$admin && !$user->authorise('core.manage', 'com_astroid')) {
            throw new \Exception(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $model = $app->bootComponent('com_astroid')->getMVCFactory()->createModel('Layouts', 'Administrator', ['ignore_request' => true]);

        $this->templates      = array_keys($model->getTemplates());
        // Like the lists of Joomla, the list remembers its filters.
        $state                = 'com_astroid.' . $this->type . '.filter.';
        // The three lists share the choice of the template.
        $this->filterTemplate = (string) $app->getUserStateFromRequest('com_astroid.layouts.filter.template', 'filter_template', '', 'cmd');
        if (!in_array($this->filterTemplate, $this->templates, true)) {
            $this->filterTemplate = '';
        }
        $this->filterSearch = trim((string) $app->getUserStateFromRequest($state . 'search', 'filter_search', '', 'string'));
        $this->items        = $model->getItems($this->type, $this->filterTemplate, $this->filterSearch);

        // Sorting and paging, as in the lists of Joomla.
        $this->order = (string) $app->getUserStateFromRequest($state . 'order', 'filter_order', 'template', 'cmd');
        if (!in_array($this->order, ['title', 'template', 'name', 'modified'], true)) {
            $this->order = 'template';
        }
        $this->direction = strtolower((string) $app->getUserStateFromRequest($state . 'dir', 'filter_order_Dir', 'asc', 'cmd')) === 'desc' ? 'desc' : 'asc';
        if ($this->order !== 'template' || $this->direction === 'desc') {
            // By template the rows keep the order of the model: the layout of each style first.
            $order = $this->order;
            $sign  = $this->direction === 'desc' ? -1 : 1;
            usort($this->items, static function (array $a, array $b) use ($order, $sign): int {
                return $sign * (strnatcasecmp((string) $a[$order], (string) $b[$order]) ?: strnatcasecmp($a['title'], $b['title']));
            });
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
        $this->canBuild     = $model->isLibraryLoaded() && \Astroid\Layout\Draft::available()
            && ($admin || $user->authorise('astroid.layout.edit', 'com_astroid'));

        $this->canCheckin = $model->isLibraryLoaded() && ($admin || $user->authorise('core.manage', 'com_checkin'));

        $key = strtoupper($this->type);
        ToolbarHelper::title(Text::_('COM_ASTROID') . ': ' . Text::_('COM_ASTROID_LAYOUTS_TITLE_' . $key), 'bookmark');
        if ($this->canBuild && $this->templates) {
            // The template of the page turns these into the dialog and the actions of the list.
            ToolbarHelper::addNew('layouts.create');
            $this->canAi = $this->type !== 'article_layouts' && \Astroid\Ai\Settings::load()->ready()
                && ($admin || $user->authorise(\Astroid\Ai\Settings::PERMISSION, 'com_astroid'));
            if ($this->canAi) {
                ToolbarHelper::custom('layouts.createai', 'wand', '', 'COM_ASTROID_LAYOUTS_NEW_AI', false);
            }
            ToolbarHelper::editList('layouts.rename', 'COM_ASTROID_LAYOUTS_RENAME');
            ToolbarHelper::custom('layouts.duplicate', 'copy', '', 'COM_ASTROID_LAYOUTS_DUPLICATE', true);
            ToolbarHelper::deleteList('COM_ASTROID_LAYOUTS_DELETE_CONFIRM', 'layouts.delete');
        }
        if ($admin || $user->authorise('core.options', 'com_astroid')) {
            ToolbarHelper::preferences('com_astroid');
        }

        $this->addTemplatePath(JPATH_ADMINISTRATOR . '/components/com_astroid/tmpl/layouts');
        $this->setLayout('default');

        parent::display($tpl);
    }
}
