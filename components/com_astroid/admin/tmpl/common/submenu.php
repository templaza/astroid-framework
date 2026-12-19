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

/**
 * The views of the component as tabs. $active is the name of the view that is shown.
 *
 * @var string $active
 */
$astroidViews = [
    'dashboard'      => 'COM_ASTROID_MENU_DASHBOARD',
    'mainlayouts'    => 'COM_ASTROID_MENU_PAGE_LAYOUTS',
    'sublayouts'     => 'COM_ASTROID_MENU_SUB_LAYOUTS',
    'articlelayouts' => 'COM_ASTROID_MENU_ARTICLE_LAYOUTS',
    'widgets'        => 'COM_ASTROID_MENU_WIDGETS',
];
?>
<ul class="nav nav-tabs mb-3" data-list="views">
    <?php foreach ($astroidViews as $astroidView => $astroidLabel) : ?>
        <li class="nav-item">
            <a class="nav-link<?php echo $active === $astroidView ? ' active' : ''; ?>" data-view="<?php echo $astroidView; ?>"<?php echo $active === $astroidView ? ' aria-current="page"' : ''; ?>
               href="<?php echo Route::_('index.php?option=com_astroid&view=' . $astroidView); ?>"><?php echo Text::_($astroidLabel); ?></a>
        </li>
    <?php endforeach; ?>
</ul>
