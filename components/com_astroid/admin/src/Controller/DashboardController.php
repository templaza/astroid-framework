<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Joomla\Component\Astroid\Administrator\Controller;

use Astroid\Helper;
use Astroid\Layout\Transfer;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;

\defined('_JEXEC') or die;

class DashboardController extends BaseController
{
    /**
     * Check the token, the permission and the library; redirects back with an error otherwise.
     */
    protected function allowed(string $action): bool
    {
        $this->checkToken();
        $this->setRedirect(Route::_('index.php?option=com_astroid&view=dashboard', false));

        if (!$this->app->getIdentity()->authorise($action, 'com_astroid')) {
            $this->setMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');

            return false;
        }
        if (!$this->getModel('Dashboard')->isLibraryLoaded()) {
            $this->setMessage(Text::_('COM_ASTROID_CHECK_FRAMEWORK_MISSING'), 'error');

            return false;
        }

        return true;
    }

    /**
     * Copy the layout files that are not in the database yet into the database.
     */
    public function importFiles(): void
    {
        if (!$this->allowed('core.admin')) {
            return;
        }
        try {
            $result = (new Transfer())->importFiles();
            $this->setMessage(Text::sprintf('COM_ASTROID_STORAGE_IMPORT_DONE', $result['copied'], $result['skipped']));
        } catch (\Throwable $e) {
            $this->setMessage($e->getMessage(), 'error');
        }
    }

    /**
     * Write the layouts in the database to files.
     */
    public function exportDatabase(): void
    {
        if (!$this->allowed('core.admin')) {
            return;
        }
        try {
            $this->setMessage(Text::sprintf('COM_ASTROID_STORAGE_EXPORT_DONE', (new Transfer())->exportDatabase()));
        } catch (\Throwable $e) {
            $this->setMessage($e->getMessage(), 'error');
        }
    }

    /**
     * Clear the compiled CSS of every Astroid template.
     */
    public function clearCache(): void
    {
        if (!$this->allowed('core.manage')) {
            return;
        }
        $cleared = 0;
        foreach (array_keys($this->getModel('Dashboard')->getTemplates()) as $template) {
            try {
                Helper::clearCacheByTemplate($template);
                $cleared++;
            } catch (\Throwable $e) {
                $this->app->enqueueMessage($template . ': ' . $e->getMessage(), 'warning');
            }
        }
        $this->setMessage(Text::plural('COM_ASTROID_CACHE_CLEARED', $cleared));
    }
}
