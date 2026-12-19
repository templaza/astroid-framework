<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Joomla\Component\Astroid\Administrator\Controller;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;

\defined('_JEXEC') or die;

/**
 * The actions of the list of widgets. Each one is a POST request with the form token.
 *
 *   task=widgets.publish    cid[] = the types of the widgets to turn on
 *   task=widgets.unpublish  cid[] = the types of the widgets to turn off
 */
class WidgetsController extends BaseController
{
    public function publish(): void
    {
        $this->change(true);
    }

    public function unpublish(): void
    {
        $this->change(false);
    }

    protected function change(bool $enabled): void
    {
        $this->checkToken();
        $this->setRedirect(Route::_('index.php?option=com_astroid&view=widgets', false));

        $user = $this->app->getIdentity();
        if (!$user->authorise('core.admin', 'com_astroid') && !$user->authorise('core.options', 'com_astroid')) {
            $this->setMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');

            return;
        }
        $model = $this->getModel('Widgets');
        if (!$model->isLibraryLoaded()) {
            $this->setMessage(Text::_('COM_ASTROID_CHECK_FRAMEWORK_MISSING'), 'error');

            return;
        }
        $types = array_values(array_filter(array_map('strval', (array) $this->input->post->get('cid', [], 'ARRAY')), static function (string $type): bool {
            return (bool) preg_match('/^[A-Za-z0-9_-]+$/', $type);
        }));
        if (!$types) {
            $this->setMessage(Text::_('JGLOBAL_NO_ITEM_SELECTED'), 'warning');

            return;
        }
        try {
            $done = $model->setEnabled($types, $enabled);
            $this->setMessage(Text::plural($enabled ? 'COM_ASTROID_WIDGETS_N_ENABLED' : 'COM_ASTROID_WIDGETS_N_DISABLED', $done));
        } catch (\Throwable $e) {
            $this->setMessage($e->getMessage(), 'error');
        }
    }
}
