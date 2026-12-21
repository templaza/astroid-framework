<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\Component\Astroid\Administrator\Model\WidgetsModel;

\defined('_JEXEC') or die;

/** @var \Joomla\Component\Astroid\Administrator\View\Widgets\HtmlView $this */

// The button of a row: what a click does, and what it says.
$states = [
    1 => ['unpublish', 'JENABLED', 'COM_ASTROID_WIDGETS_DISABLE', 'JENABLED', true, 'publish', 'publish'],
    0 => ['publish', 'JDISABLED', 'COM_ASTROID_WIDGETS_ENABLE', 'JDISABLED', true, 'unpublish', 'unpublish'],
];
// Most widgets have an icon of the icon font of Astroid.
Factory::getApplication()->getDocument()->getWebAssetManager()->registerAndUseStyle('astroid.linearicons', 'media/astroid/assets/vendor/linearicons/font.min.css');
$filtered = $this->filterSearch !== '' || $this->filterState !== '' || $this->filterSource !== '';
$active   = 'widgets';
require dirname(__DIR__) . '/common/submenu.php';
?>
<form action="<?php echo Route::_('index.php?option=com_astroid&view=widgets'); ?>" method="post" name="adminForm" id="adminForm">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <div class="astroid-intro" data-help="list">
                    <span class="icon-info-circle" aria-hidden="true"></span>
                    <p>
                        <?php echo Text::_('COM_ASTROID_WIDGETS_HELP'); ?>
                        <?php if ($this->offCount > 0) : ?>
                            <span class="badge bg-secondary ms-1" data-count="off"><?php echo Text::plural('COM_ASTROID_WIDGETS_N_OFF', $this->offCount); ?></span>
                        <?php endif; ?>
                    </p>
                </div>
                <div class="d-flex flex-wrap gap-2 mb-3" data-list="filters">
                    <div class="input-group w-auto">
                        <label class="visually-hidden" for="filter_search"><?php echo Text::_('JSEARCH_FILTER'); ?></label>
                        <input type="text" class="form-control" name="filter_search" id="filter_search" value="<?php echo $this->escape($this->filterSearch); ?>" placeholder="<?php echo Text::_('JSEARCH_FILTER'); ?>">
                        <button type="submit" class="btn btn-primary" aria-label="<?php echo Text::_('JSEARCH_FILTER_SUBMIT'); ?>"><span class="icon-search" aria-hidden="true"></span></button>
                    </div>
                    <label class="visually-hidden" for="filter_state"><?php echo Text::_('JSTATUS'); ?></label>
                    <select class="form-select w-auto" name="filter_state" id="filter_state" onchange="this.form.submit();">
                        <option value=""><?php echo Text::_('JOPTION_SELECT_PUBLISHED'); ?></option>
                        <option value="1"<?php echo $this->filterState === '1' ? ' selected' : ''; ?>><?php echo Text::_('JENABLED'); ?></option>
                        <option value="0"<?php echo $this->filterState === '0' ? ' selected' : ''; ?>><?php echo Text::_('JDISABLED'); ?></option>
                    </select>
                    <?php if (count($this->sources) > 1) : ?>
                        <label class="visually-hidden" for="filter_source"><?php echo Text::_('COM_ASTROID_WIDGETS_SOURCE'); ?></label>
                        <select class="form-select w-auto" name="filter_source" id="filter_source" onchange="this.form.submit();">
                            <option value=""><?php echo Text::_('COM_ASTROID_WIDGETS_ALL_SOURCES'); ?></option>
                            <?php foreach ($this->sources as $key => $title) : ?>
                                <option value="<?php echo $this->escape($key); ?>"<?php echo $this->filterSource === $key ? ' selected' : ''; ?>><?php echo $this->escape($title); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <?php if ($filtered) : ?>
                        <a class="btn btn-secondary" data-action="clear" href="<?php echo Route::_('index.php?option=com_astroid&view=widgets&filter_search=&filter_state=&filter_source='); ?>"><?php echo Text::_('JSEARCH_FILTER_CLEAR'); ?></a>
                    <?php endif; ?>
                    <?php if ($this->pagination->total > 5) : ?>
                        <div class="ms-auto" data-list="limit">
                            <label class="visually-hidden" for="limit"><?php echo Text::_('JGLOBAL_LIST_LIMIT'); ?></label>
                            <?php echo $this->pagination->getLimitBox(); ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if (!$this->libraryLoaded) : ?>
                    <div class="alert alert-warning"><?php echo Text::_('COM_ASTROID_CHECK_FRAMEWORK_MISSING'); ?></div>
                <?php elseif (!$this->items) : ?>
                    <div class="alert alert-info" data-empty="widgets">
                        <span class="icon-info-circle" aria-hidden="true"></span>
                        <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                    </div>
                <?php else : ?>
                    <table class="table itemList" id="widgetList" data-list="widgets">
                        <caption class="visually-hidden"><?php echo Text::_('COM_ASTROID_WIDGETS_TITLE'); ?></caption>
                        <thead>
                            <tr>
                                <td class="w-1 text-center"><?php echo HTMLHelper::_('grid.checkall'); ?></td>
                                <th scope="col" class="w-1 text-center"><?php echo Text::_('JSTATUS'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_ASTROID_WIDGETS_WIDGET'); ?></th>
                                <th scope="col" class="w-15"><?php echo Text::_('COM_ASTROID_WIDGETS_USED_IN'); ?></th>
                                <th scope="col" class="w-15 d-none d-md-table-cell"><?php echo Text::_('JCATEGORY'); ?></th>
                                <th scope="col" class="w-15 d-none d-md-table-cell"><?php echo Text::_('COM_ASTROID_WIDGETS_SOURCE'); ?></th>
                                <th scope="col" class="w-15 d-none d-lg-table-cell"><?php echo Text::_('COM_ASTROID_WIDGETS_TYPE'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->items as $i => $item) : ?>
                                <tr class="row<?php echo $i % 2; ?>" data-widget="<?php echo $this->escape($item['type']); ?>" data-enabled="<?php echo $item['enabled'] ? 1 : 0; ?>">
                                    <td class="text-center">
                                        <?php if (!$item['required']) : ?>
                                            <?php echo HTMLHelper::_('grid.id', $i, $item['type'], false, 'cid', 'cb', $item['title']); ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($item['required']) : ?>
                                            <span class="tbody-icon" data-required="1" title="<?php echo $this->escape(Text::_('COM_ASTROID_WIDGETS_REQUIRED')); ?>">
                                                <span class="icon-lock" aria-hidden="true"></span>
                                                <span class="visually-hidden"><?php echo Text::_('COM_ASTROID_WIDGETS_REQUIRED'); ?></span>
                                            </span>
                                        <?php else : ?>
                                            <?php echo HTMLHelper::_('jgrid.state', $states, $item['enabled'] ? 1 : 0, $i, 'widgets.', $this->canChange); ?>
                                        <?php endif; ?>
                                    </td>
                                    <th scope="row">
                                        <?php if (preg_match('/^[A-Za-z0-9 _-]+$/', $item['icon'])) : ?>
                                            <span class="<?php echo $this->escape($item['icon']); ?> fa-fw text-muted me-1" data-icon="1" aria-hidden="true"></span>
                                        <?php endif; ?>
                                        <?php echo $this->escape($item['title']); ?>
                                        <?php if ($item['desc'] !== '') : ?>
                                            <div class="small fw-normal text-muted"><?php echo $this->escape($item['desc']); ?></div>
                                        <?php endif; ?>
                                    </th>
                                    <td class="small" data-used="<?php echo count($this->usage[$item['type']] ?? []); ?>">
                                        <?php $layouts = $this->usage[$item['type']] ?? []; ?>
                                        <?php if (!$layouts) : ?>
                                            <span class="badge bg-secondary"><?php echo Text::_('COM_ASTROID_LAYOUTS_UNUSED'); ?></span>
                                        <?php else : ?>
                                            <span title="<?php echo $this->escape(implode(', ', $layouts)); ?>"><?php echo Text::plural('COM_ASTROID_WIDGETS_N_LAYOUTS', count($layouts)); ?></span>
                                            <div class="text-muted text-break"><?php echo $this->escape(implode(', ', array_slice($layouts, 0, 3)) . (count($layouts) > 3 ? ', …' : '')); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="d-none d-md-table-cell small"><?php echo $this->escape($item['category']); ?></td>
                                    <td class="d-none d-md-table-cell small"><?php echo $this->escape(WidgetsModel::sourceTitle($item)); ?></td>
                                    <td class="d-none d-lg-table-cell small text-break"><?php echo $this->escape($item['type']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php echo $this->pagination->getListFooter(); ?>
                <?php endif; ?>
                <input type="hidden" name="task" value="">
                <input type="hidden" name="boxchecked" value="0">
                <?php echo HTMLHelper::_('form.token'); ?>
            </div>
        </div>
    </div>
</form>
