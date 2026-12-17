<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Joomla\Component\Astroid\Administrator\Controller;

use Joomla\CMS\MVC\Controller\BaseController;

\defined('_JEXEC') or die;

class DisplayController extends BaseController
{
    /**
     * The default view.
     *
     * @var    string
     */
    protected $default_view = 'dashboard';

    public function display($cachable = false, $urlparams = [])
    {
        // The first address of the layouts page.
        if ($this->input->getCmd('view') === 'layouts') {
            $this->input->set('view', 'mainlayouts');
        }

        return parent::display($cachable, $urlparams);
    }
}
