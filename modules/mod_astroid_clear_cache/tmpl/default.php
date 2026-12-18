<?php
/**
 * @package Jollyany
 * @author TemPlaza http://www.templaza.com
 * @copyright Copyright (c) 2010 - 2022 Jollyany
 * @license http://www.gnu.org/licenses/gpl-3.0.html GNU/GPLv3 or later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;

$hideLinks = $app->input->getBool('hidemainmenu');
if ($hideLinks) {
	return;
}
?>
<?php if ($app->getIdentity()->authorise('core.manage', 'com_modules')) : ?>
<a class="header-item-content astroid-clear-cache"
   href="#"
   data-token="<?php echo htmlspecialchars(Session::getFormToken(), ENT_QUOTES, 'UTF-8'); ?>"
   title="<?php echo Text::_('ASTROID_SHORTCUT_CACHE_DESC'); ?>">
    <div class="header-item-icon">
        <div class="w-auto">
            <span class="icon-refresh" aria-hidden="true"></span>
        </div>
    </div>
    <div class="header-item-text">
		<?php echo Text::_('ASTROID_CLEAR_CACHE'); ?>
    </div>
</a>
<?php endif; ?>