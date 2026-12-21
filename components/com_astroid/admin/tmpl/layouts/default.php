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
use Joomla\Component\Astroid\Administrator\Controller\LayoutsController;

\defined('_JEXEC') or die;

/** @var \Joomla\Component\Astroid\Administrator\View\Layouts\HtmlView $this */

$view    = LayoutsController::VIEWS[$this->type];
$key     = strtoupper($this->type);
$builder = function (array $item): string {
    $url = 'index.php?option=com_astroid&view=builder&from=layouts';
    if ($item['kind'] === 'style') {
        return Route::_($url . '&style=' . (int) $item['style']);
    }

    return Route::_($url . ($item['style'] > 0 ? '&style=' . (int) $item['style'] : '') . '&type=' . $this->type
        . '&template=' . rawurlencode($item['template']) . '&name=' . rawurlencode($item['name']));
};
if ($this->canBuild) {
    HTMLHelper::_('bootstrap.modal', '#astroidLayoutDialog');
    $document = Factory::getApplication()->getDocument();
    $document->addScriptOptions('astroid.layouts', [
        'new'    => Text::_('COM_ASTROID_LAYOUTS_NEW_' . $key),
        'newAi'  => Text::_('COM_ASTROID_LAYOUTS_NEW_AI_TITLE'),
        'rename' => Text::_('COM_ASTROID_LAYOUTS_RENAME'),
        'fixed'  => Text::_('COM_ASTROID_LAYOUTS_SHIPPED'),
    ]);
    $document->getWebAssetManager()->useScript('core')->addInlineScript(<<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    var dialog = document.getElementById('astroidLayoutDialog');
    var list = document.getElementById('adminForm');
    if (!dialog || !list || !window.Joomla) {
        return;
    }
    var text = Joomla.getOptions('astroid.layouts') || {};
    var form = dialog.querySelector('form');
    var open = function (task, row, ai) {
        document.getElementById('astroidLayoutDialogTitle').textContent = task === 'create' ? (ai ? text.newAi : text.new) : text.rename;
        form.elements.task.value = 'layouts.' + task;
        // New with AI: the same new layout, and the builder starts with the AI dialog.
        form.elements.ai.value = ai ? '1' : '0';
        dialog.querySelector('[data-help="ai"]').hidden = !ai;
        form.elements.name.value = row ? row.getAttribute('data-name') : '';
        form.elements.title.value = row ? row.getAttribute('data-title') : '';
        form.elements.desc.value = row ? row.getAttribute('data-desc') : '';
        if (row) {
            form.elements.template.value = row.getAttribute('data-template');
        } else if (list.elements.filter_template && list.elements.filter_template.value) {
            form.elements.template.value = list.elements.filter_template.value;
        }
        dialog.querySelector('[data-field="template"]').hidden = task !== 'create' || form.elements.template.options.length < 2;
        dialog.querySelector('[data-help="create"]').hidden = task !== 'create' || !!ai;
        window.bootstrap.Modal.getOrCreateInstance(dialog).show();
    };
    dialog.addEventListener('shown.bs.modal', function () {
        form.elements.title.select();
    });
    // New and Rename open the dialog; the other buttons of the toolbar submit the list.
    var submit = Joomla.submitbutton;
    Joomla.submitbutton = function (task) {
        if (task === 'layouts.create' || task === 'layouts.createai') {
            open('create', null, task === 'layouts.createai');
        } else if (task === 'layouts.rename') {
            var box = list.querySelector('input[name="cid[]"]:checked');
            var row = box ? box.closest('tr') : null;
            if (row && row.getAttribute('data-saved') !== '1') {
                Joomla.renderMessages({ warning: [text.fixed] });
            } else if (row) {
                open('rename', row);
            }
        } else if (typeof submit === 'function') {
            submit.apply(this, arguments);
        } else {
            Joomla.submitform(task, list);
        }
    };
});
JS);
}
if ($this->canCheckin) {
    Factory::getApplication()->getDocument()->getWebAssetManager()->addInlineScript(<<<'JS'
document.addEventListener('click', function (event) {
    var button = event.target.closest ? event.target.closest('#adminForm [data-action="checkin"]') : null;
    if (button) {
        button.form.elements.task.value = 'layouts.checkin';
    }
});
JS);
}
$active = $view;
require dirname(__DIR__) . '/common/submenu.php';
?>
<form action="<?php echo Route::_('index.php?option=com_astroid&view=' . $view); ?>" method="post" name="adminForm" id="adminForm">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <div class="astroid-intro" data-help="list">
                    <span class="icon-info-circle" aria-hidden="true"></span>
                    <p><?php echo Text::_('COM_ASTROID_LAYOUTS_HELP_' . $key); ?></p>
                </div>
                <div class="d-flex flex-wrap gap-2 mb-3" data-list="filters">
                    <div class="input-group w-auto">
                        <label class="visually-hidden" for="filter_search"><?php echo Text::_('JSEARCH_FILTER'); ?></label>
                        <input type="text" class="form-control" name="filter_search" id="filter_search" value="<?php echo $this->escape($this->filterSearch); ?>" placeholder="<?php echo Text::_('JSEARCH_FILTER'); ?>">
                        <button type="submit" class="btn btn-primary" aria-label="<?php echo Text::_('JSEARCH_FILTER_SUBMIT'); ?>"><span class="icon-search" aria-hidden="true"></span></button>
                    </div>
                    <?php if ($this->templates) : ?>
                        <label class="visually-hidden" for="filter_template"><?php echo Text::_('COM_ASTROID_TEMPLATES_TEMPLATE'); ?></label>
                        <select class="form-select w-auto" name="filter_template" id="filter_template" onchange="this.form.submit();">
                            <option value=""><?php echo Text::_('COM_ASTROID_LAYOUTS_ALL_TEMPLATES'); ?></option>
                            <?php foreach ($this->templates as $name) : ?>
                                <option value="<?php echo $this->escape($name); ?>"<?php echo $this->filterTemplate === $name ? ' selected' : ''; ?>><?php echo $this->escape($name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <?php if ($this->filterSearch !== '' || $this->filterTemplate !== '') : ?>
                        <a class="btn btn-secondary" data-action="clear" href="<?php echo Route::_('index.php?option=com_astroid&view=' . $view . '&filter_search=&filter_template='); ?>"><?php echo Text::_('JSEARCH_FILTER_CLEAR'); ?></a>
                    <?php endif; ?>
                    <?php if ($this->pagination->total > 5) : ?>
                        <div class="ms-auto" data-list="limit">
                            <label class="visually-hidden" for="limit"><?php echo Text::_('JGLOBAL_LIST_LIMIT'); ?></label>
                            <?php echo $this->pagination->getLimitBox(); ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if (!$this->templates) : ?>
                    <div class="alert alert-info"><?php echo Text::_('COM_ASTROID_TEMPLATES_NONE'); ?></div>
                <?php elseif (!$this->items && $this->filterSearch !== '') : ?>
                    <div class="alert alert-info" data-empty="<?php echo $this->type; ?>">
                        <span class="icon-info-circle" aria-hidden="true"></span>
                        <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                    </div>
                <?php elseif (!$this->items) : ?>
                    <div class="card astroid-panel" data-empty="<?php echo $this->type; ?>">
                        <div class="card-body astroid-empty">
                            <span class="astroid-empty__icon <?php echo $this->type === 'layouts' ? 'icon-puzzle-piece' : 'icon-file-alt'; ?>" aria-hidden="true"></span>
                            <p class="astroid-empty__title"><?php echo Text::_('COM_ASTROID_LAYOUTS_NONE_' . $key); ?></p>
                            <?php if ($this->canBuild) : ?>
                                <p class="astroid-empty__text"><?php echo Text::_('COM_ASTROID_LAYOUTS_EMPTY_HELP'); ?></p>
                                <button type="button" class="btn btn-primary" data-action="empty-create" onclick="Joomla.submitbutton('layouts.create');">
                                    <span class="icon-plus" aria-hidden="true"></span>
                                    <?php echo Text::_('COM_ASTROID_LAYOUTS_NEW_' . $key); ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else : ?>
                    <table class="table itemList" id="layoutList" data-list="<?php echo $this->type; ?>">
                        <caption class="visually-hidden"><?php echo Text::_('COM_ASTROID_LAYOUTS_TITLE_' . $key); ?></caption>
                        <thead>
                            <tr>
                                <td class="w-1 text-center"><?php echo HTMLHelper::_('grid.checkall'); ?></td>
                                <th scope="col"><?php echo HTMLHelper::_('grid.sort', 'JGLOBAL_TITLE', 'title', $this->direction, $this->order); ?></th>
                                <th scope="col" class="w-30"><?php echo Text::_('COM_ASTROID_LAYOUTS_USED_BY'); ?></th>
                                <th scope="col" class="w-15 d-none d-md-table-cell"><?php echo HTMLHelper::_('grid.sort', 'COM_ASTROID_TEMPLATES_TEMPLATE', 'template', $this->direction, $this->order); ?></th>
                                <th scope="col" class="w-15 d-none d-lg-table-cell"><?php echo HTMLHelper::_('grid.sort', 'COM_ASTROID_LAYOUTS_NAME', 'name', $this->direction, $this->order); ?></th>
                                <th scope="col" class="w-10 d-none d-lg-table-cell"><?php echo HTMLHelper::_('grid.sort', 'JGLOBAL_MODIFIED', 'modified', $this->direction, $this->order); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->items as $i => $item) : ?>
                                <?php $used = array_filter($item['used']); ?>
                                <tr class="row<?php echo $i % 2; ?>" data-type="<?php echo $item['kind'] === 'style' ? 'style' : $this->type; ?>"
                                    data-template="<?php echo $this->escape($item['template']); ?>" data-name="<?php echo $this->escape($item['name']); ?>"
                                    data-title="<?php echo $this->escape($item['title']); ?>" data-desc="<?php echo $this->escape($item['desc']); ?>"
                                    data-saved="<?php echo $item['saved'] ? 1 : 0; ?>">
                                    <td class="text-center">
                                        <?php if ($item['kind'] === 'layout') : ?>
                                            <?php echo HTMLHelper::_('grid.id', $i, $item['template'] . ':' . $item['name'], false, 'cid', 'cb', $item['title']); ?>
                                        <?php endif; ?>
                                    </td>
                                    <th scope="row" class="has-context">
                                        <?php if ($item['lock'] !== '') : ?>
                                            <?php $editing = $this->escape(Text::sprintf('COM_ASTROID_LAYOUTS_EDITED_BY', $item['lock'])); ?>
                                            <?php if ($this->canCheckin && $item['lockId'] > 0) : ?>
                                                <button type="submit" class="btn btn-sm btn-warning me-1" data-lock="1" data-action="checkin" name="lock" value="<?php echo (int) $item['lockId']; ?>"
                                                        title="<?php echo $editing . ' ' . $this->escape(Text::_('COM_ASTROID_LAYOUTS_CHECKIN')); ?>">
                                                    <span class="icon-checkedout" aria-hidden="true"></span>
                                                    <?php echo $this->escape($item['lock']); ?>
                                                </button>
                                            <?php else : ?>
                                                <span class="badge bg-warning text-dark me-1" data-lock="1" title="<?php echo $editing; ?>">
                                                    <span class="icon-checkedout" aria-hidden="true"></span>
                                                    <?php echo $this->escape($item['lock']); ?>
                                                </span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if ($this->canBuild && !($item['kind'] === 'style' && $item['named'] !== '')) : ?>
                                            <a data-action="front-end-builder" href="<?php echo $builder($item); ?>" title="<?php echo $this->escape(Text::_('COM_ASTROID_LAYOUTS_EDIT_IN_BUILDER')); ?>"><?php echo $this->escape($item['title']); ?></a>
                                        <?php else : ?>
                                            <?php echo $this->escape($item['title']); ?>
                                        <?php endif; ?>
                                        <?php if ($item['home']) : ?>
                                            <span class="badge bg-primary"><?php echo Text::_('JDEFAULT'); ?></span>
                                        <?php endif; ?>
                                        <?php if ($item['kind'] === 'style') : ?>
                                            <span class="badge text-bg-info"><?php echo Text::_('COM_ASTROID_LAYOUTS_KIND_STYLE'); ?></span>
                                        <?php elseif (!$item['saved']) : ?>
                                            <span class="badge bg-secondary"><?php echo Text::_('COM_ASTROID_LAYOUTS_KIND_SHIPPED'); ?></span>
                                        <?php endif; ?>
                                        <?php if ($item['desc'] !== '') : ?>
                                            <div class="small fw-normal text-muted"><?php echo $this->escape($item['desc']); ?></div>
                                        <?php endif; ?>
                                        <?php if ($item['kind'] === 'style') : ?>
                                            <div class="small fw-normal">
                                                <a href="<?php echo Route::_('index.php?option=com_ajax&astroid=manager&id=' . (int) $item['style']); ?>"><?php echo Text::_('COM_ASTROID_TEMPLATES_OPTIONS'); ?></a>
                                            </div>
                                        <?php endif; ?>
                                    </th>
                                    <td>
                                        <?php if (!$used) : ?>
                                            <?php if ($this->type !== 'article_layouts') : ?>
                                                <span class="badge bg-secondary" data-unused="1"><?php echo Text::_('COM_ASTROID_LAYOUTS_UNUSED'); ?></span>
                                            <?php endif; ?>
                                        <?php else : ?>
                                            <?php foreach ($used as $line) : ?>
                                                <div><?php echo $this->escape($line); ?></div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="d-none d-md-table-cell"><?php echo $this->escape($item['template']); ?></td>
                                    <td class="d-none d-lg-table-cell small text-break"><?php echo $item['kind'] === 'layout' ? $this->escape($item['name']) : ''; ?></td>
                                    <td class="d-none d-lg-table-cell small" data-modified="<?php echo $this->escape($item['modified']); ?>">
                                        <?php echo $item['modified'] !== '' ? HTMLHelper::_('date', $item['modified'], Text::_('DATE_FORMAT_LC4')) : ''; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php echo $this->pagination->getListFooter(); ?>
                <?php endif; ?>
                <input type="hidden" name="filter_order" value="<?php echo $this->escape($this->order); ?>">
                <input type="hidden" name="filter_order_Dir" value="<?php echo $this->escape($this->direction); ?>">
                <input type="hidden" name="task" value="">
                <input type="hidden" name="type" value="<?php echo $this->type; ?>">
                <input type="hidden" name="boxchecked" value="0">
                <?php echo HTMLHelper::_('form.token'); ?>
            </div>
        </div>
    </div>
</form>
<?php if ($this->canBuild && $this->templates) : ?>
    <div class="modal fade" id="astroidLayoutDialog" tabindex="-1" aria-labelledby="astroidLayoutDialogTitle" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" method="post" action="<?php echo Route::_('index.php?option=com_astroid'); ?>">
                <div class="modal-header">
                    <h3 class="modal-title" id="astroidLayoutDialogTitle"></h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo Text::_('JCLOSE'); ?>"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-3" data-field="template">
                        <label class="form-label" for="astroidLayoutTemplate"><?php echo Text::_('COM_ASTROID_TEMPLATES_TEMPLATE'); ?></label>
                        <select class="form-select" name="template" id="astroidLayoutTemplate">
                            <?php foreach ($this->templates as $name) : ?>
                                <option value="<?php echo $this->escape($name); ?>"><?php echo $this->escape($name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="astroidLayoutTitle"><?php echo Text::_('JGLOBAL_TITLE'); ?></label>
                        <input class="form-control" type="text" name="title" id="astroidLayoutTitle" maxlength="150" required>
                    </div>
                    <div>
                        <label class="form-label" for="astroidLayoutDesc"><?php echo Text::_('JGLOBAL_DESCRIPTION'); ?></label>
                        <input class="form-control" type="text" name="desc" id="astroidLayoutDesc" maxlength="255">
                    </div>
                    <p class="form-text mb-0 mt-3" data-help="create"><?php echo Text::_('COM_ASTROID_LAYOUTS_NEW_HELP'); ?></p>
                    <p class="form-text mb-0 mt-3" data-help="ai" hidden><?php echo Text::_('COM_ASTROID_LAYOUTS_NEW_AI_HELP'); ?></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo Text::_('JCANCEL'); ?></button>
                    <button type="submit" class="btn btn-primary" data-action="confirm"><?php echo Text::_('JSAVE'); ?></button>
                </div>
                <input type="hidden" name="task" value="">
                <input type="hidden" name="type" value="<?php echo $this->type; ?>">
                <input type="hidden" name="name" value="">
                <input type="hidden" name="ai" value="0">
                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
        </div>
    </div>
<?php endif; ?>
