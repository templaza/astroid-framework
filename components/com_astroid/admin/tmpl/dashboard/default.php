<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

\defined('_JEXEC') or die;
?>
<div class="card">
    <div class="card-body">
        <h2 class="card-title"><?php echo Text::_('COM_ASTROID_DASHBOARD_TITLE'); ?></h2>
        <p class="card-text"><?php echo Text::_('COM_ASTROID_DASHBOARD_INTRO'); ?></p>
        <a class="btn btn-primary" href="<?php echo Route::_('index.php?option=com_templates&view=styles&client_id=0'); ?>">
            <?php echo Text::_('COM_ASTROID_DASHBOARD_TEMPLATE_STYLES'); ?>
        </a>
    </div>
</div>
