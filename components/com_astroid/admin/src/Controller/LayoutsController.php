<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Joomla\Component\Astroid\Administrator\Controller;

use Astroid\Helper\Validate;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;

\defined('_JEXEC') or die;

/**
 * The actions of the lists of layouts. Each one is a POST request with the form token and the
 * type of the layouts (main_layouts, layouts, article_layouts).
 *
 *   task=layouts.create     template, title, desc; opens the new layout in the Front-end Builder
 *                           (ai = 1: with the dialog that makes the page with AI)
 *   task=layouts.rename     template, name, title, desc
 *   task=layouts.duplicate  cid[] = "template:name"
 *   task=layouts.delete     cid[] = "template:name"
 *   task=layouts.checkin    lock = the id of the lock of a checked out layout
 */
class LayoutsController extends BaseController
{
    public const VIEWS = ['main_layouts' => 'mainlayouts', 'layouts' => 'sublayouts', 'article_layouts' => 'articlelayouts'];

    /** @var string */
    protected $type = '';

    /**
     * Check the token, the permission and the library, and read which type of layouts the request
     * is about. Redirects back to the list with an error otherwise.
     */
    protected function allowed(): bool
    {
        $this->checkToken();
        $this->setRedirect(Route::_('index.php?option=com_astroid&view=mainlayouts', false));

        $user = $this->app->getIdentity();
        if (!$user->authorise('core.admin', 'com_astroid') && !$user->authorise('astroid.layout.edit', 'com_astroid')) {
            $this->setMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');

            return false;
        }
        if (!$this->getModel('Layouts')->isLibraryLoaded()) {
            $this->setMessage(Text::_('COM_ASTROID_CHECK_FRAMEWORK_MISSING'), 'error');

            return false;
        }
        try {
            $this->type = Validate::layoutType($this->input->post->get('type', '', 'RAW'));
            if (!isset(self::VIEWS[$this->type])) {
                throw new \Exception('Invalid layout type', 400);
            }
        } catch (\Throwable $e) {
            $this->setMessage($e->getMessage(), 'error');

            return false;
        }
        // Back to the list the request came from.
        $this->setRedirect(Route::_('index.php?option=com_astroid&view=' . self::VIEWS[$this->type], false));

        return true;
    }

    /**
     * The name of an Astroid template of this site.
     */
    protected function template($value): string
    {
        $template = Validate::template($value, true);
        if (!isset($this->getModel('Layouts')->getTemplates()[$template])) {
            throw new \Exception('Invalid template', 400);
        }

        return $template;
    }

    /**
     * The selected layouts: [template, name] each.
     */
    protected function selected(): array
    {
        $list = [];
        foreach ((array) $this->input->post->get('cid', [], 'ARRAY') as $id) {
            $parts = explode(':', (string) $id, 2);
            if (count($parts) === 2) {
                $list[] = [$this->template($parts[0]), Validate::layoutName($parts[1], true)];
            }
        }
        if (!$list) {
            throw new \Exception(Text::_('JGLOBAL_NO_ITEM_SELECTED'), 400);
        }

        return $list;
    }

    /**
     * Release the lock of one checked out layout (lock = its id). Like Joomla's Global Check-in
     * this needs the manage permission of com_checkin, or the admin permission of this component.
     */
    public function checkin(): void
    {
        $this->checkToken();
        $type = (string) $this->input->post->getCmd('type', '');
        $this->setRedirect(Route::_('index.php?option=com_astroid&view=' . (self::VIEWS[$type] ?? 'mainlayouts'), false));

        $user = $this->app->getIdentity();
        if (!$user->authorise('core.admin', 'com_astroid') && !$user->authorise('core.manage', 'com_checkin')) {
            $this->setMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');

            return;
        }
        if (!$this->getModel('Layouts')->isLibraryLoaded()) {
            $this->setMessage(Text::_('COM_ASTROID_CHECK_FRAMEWORK_MISSING'), 'error');

            return;
        }
        try {
            $this->setMessage(Text::plural('COM_ASTROID_LOCKS_CHECKED_IN', $this->getModel('Layouts')->checkin($this->input->post->getInt('lock', 0))));
        } catch (\Throwable $e) {
            $this->setMessage($e->getMessage(), 'error');
        }
    }

    /**
     * Create a layout and open it in the Front-end Builder.
     */
    public function create(): void
    {
        if (!$this->allowed()) {
            return;
        }
        try {
            $model    = $this->getModel('Layouts');
            $template = $this->template($this->input->post->get('template', '', 'RAW'));
            $name     = $model->create(
                $template,
                $this->type,
                (string) $this->input->post->get('title', '', 'STRING'),
                (string) $this->input->post->get('desc', '', 'STRING')
            );
            $style = (int) ($model->getTemplates()[$template]['styles'][0]->id ?? 0);
            $this->setRedirect(Route::_(
                'index.php?option=com_astroid&view=builder&from=layouts' . ($style > 0 ? '&style=' . $style : '')
                . '&type=' . $this->type . '&template=' . rawurlencode($template) . '&name=' . rawurlencode($name)
                // New with AI: the builder starts with the AI dialog, for who may use it.
                . ($this->input->post->getInt('ai', 0) === 1 ? '&ai=1' : ''),
                false
            ));
        } catch (\Throwable $e) {
            $this->setMessage($e->getMessage(), 'error');
        }
    }

    /**
     * Change the title and the description of a layout.
     */
    public function rename(): void
    {
        if (!$this->allowed()) {
            return;
        }
        try {
            $this->getModel('Layouts')->rename(
                $this->template($this->input->post->get('template', '', 'RAW')),
                $this->type,
                Validate::layoutName($this->input->post->get('name', '', 'RAW'), true),
                (string) $this->input->post->get('title', '', 'STRING'),
                (string) $this->input->post->get('desc', '', 'STRING')
            );
            $this->setMessage(Text::_('COM_ASTROID_LAYOUTS_RENAMED'));
        } catch (\Throwable $e) {
            $this->setMessage($e->getMessage(), 'error');
        }
    }

    public function duplicate(): void
    {
        if (!$this->allowed()) {
            return;
        }
        try {
            $done = 0;
            foreach ($this->selected() as [$template, $name]) {
                $this->getModel('Layouts')->duplicate($template, $this->type, $name);
                $done++;
            }
            $this->setMessage(Text::plural('COM_ASTROID_LAYOUTS_N_DUPLICATED', $done));
        } catch (\Throwable $e) {
            $this->setMessage($e->getMessage(), 'error');
        }
    }

    /**
     * Delete the selected layouts. One that is in use, shipped with the template or edited by
     * somebody else stays, with a message that says why.
     */
    public function delete(): void
    {
        if (!$this->allowed()) {
            return;
        }
        try {
            $done = 0;
            foreach ($this->selected() as [$template, $name]) {
                try {
                    $this->getModel('Layouts')->remove($template, $this->type, $name);
                    $done++;
                } catch (\Throwable $e) {
                    $this->app->enqueueMessage($this->getModel('Layouts')->titleOf($template, $this->type, $name) . ': ' . $e->getMessage(), 'warning');
                }
            }
            if ($done > 0) {
                $this->setMessage(Text::plural('COM_ASTROID_LAYOUTS_N_DELETED', $done));
            }
        } catch (\Throwable $e) {
            $this->setMessage($e->getMessage(), 'error');
        }
    }
}
