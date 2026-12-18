<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

\defined('_JEXEC') or die;

/** @var \Joomla\Component\Astroid\Administrator\View\Dashboard\HtmlView $this */

$action = Route::_('index.php?option=com_astroid');
$badges = ['success' => 'bg-success', 'warning' => 'bg-warning text-dark', 'danger' => 'bg-danger', 'info' => 'bg-info text-dark'];
$tiles  = [
    ['main_layouts', 'COM_ASTROID_MENU_PAGE_LAYOUTS', 'mainlayouts', 'icon-file-alt'],
    ['layouts', 'COM_ASTROID_MENU_SUB_LAYOUTS', 'sublayouts', 'icon-puzzle-piece'],
    ['article_layouts', 'COM_ASTROID_MENU_ARTICLE_LAYOUTS', 'articlelayouts', 'icon-file-alt'],
    ['templates', 'COM_ASTROID_STATS_TEMPLATES', '', 'icon-paint-brush'],
    ['styles', 'COM_ASTROID_STATS_STYLES', '', 'icon-palette'],
    ['editing', 'COM_ASTROID_STATS_EDITING', '', 'icon-checkedout'],
];
$active = 'dashboard';
require dirname(__DIR__) . '/common/submenu.php';
?>
<?php if ($this->stats) : ?>
    <div class="row g-3 mb-3" data-list="stats">
        <?php foreach ($tiles as [$stat, $label, $view, $icon]) : ?>
            <div class="col-6 col-md-4 col-xl-2">
                <div class="card h-100 text-center" data-stat="<?php echo $stat; ?>">
                    <div class="card-body">
                        <div class="display-6 fw-bold" data-value="1"><?php echo (int) ($this->stats[$stat] ?? 0); ?></div>
                        <div class="text-muted"><span class="<?php echo $icon; ?>" aria-hidden="true"></span> <?php echo Text::_($label); ?></div>
                        <?php if ($view !== '') : ?>
                            <a class="stretched-link" href="<?php echo Route::_('index.php?option=com_astroid&view=' . $view); ?>"><span class="visually-hidden"><?php echo Text::_($label); ?></span></a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<div class="row g-3">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center">
                <h2 class="h4 m-0 flex-grow-1"><?php echo Text::_('COM_ASTROID_TEMPLATES_TITLE'); ?></h2>
                <?php if (!empty($this->templates)) : ?>
                    <form action="<?php echo $action; ?>" method="post">
                        <input type="hidden" name="task" value="dashboard.clearCache">
                        <?php echo HTMLHelper::_('form.token'); ?>
                        <button type="submit" class="btn btn-sm btn-secondary"><?php echo Text::_('COM_ASTROID_CACHE_CLEAR'); ?></button>
                    </form>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if (empty($this->templates)) : ?>
                    <p class="m-0"><?php echo Text::_('COM_ASTROID_TEMPLATES_NONE'); ?></p>
                <?php else : ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col"><?php echo Text::_('COM_ASTROID_TEMPLATES_STYLE'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_ASTROID_TEMPLATES_TEMPLATE'); ?></th>
                                <th scope="col"><?php echo Text::_('JVERSION'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_ASTROID_TEMPLATES_DATA_FOLDER'); ?></th>
                                <th scope="col"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->templates as $name => $template) : ?>
                                <?php $folder = $this->folders[$name] ?? ['exists' => false, 'writable' => false, 'protected' => false]; ?>
                                <?php foreach ($template['styles'] as $style) : ?>
                                    <tr>
                                        <th scope="row">
                                            <?php echo $this->escape($style->title); ?>
                                            <?php if ((string) $style->home !== '0') : ?>
                                                <span class="badge bg-primary"><?php echo Text::_('JDEFAULT'); ?></span>
                                            <?php endif; ?>
                                        </th>
                                        <td>
                                            <a data-action="template-layouts" title="<?php echo $this->escape(Text::_('COM_ASTROID_TEMPLATES_LAYOUTS')); ?>"
                                               href="<?php echo Route::_('index.php?option=com_astroid&view=mainlayouts&filter_search=&filter_template=' . rawurlencode($name)); ?>"><?php echo $this->escape($name); ?></a>
                                        </td>
                                        <td><?php echo $this->escape($template['version']); ?></td>
                                        <td>
                                            <?php if (!$folder['writable']) : ?>
                                                <span class="badge bg-danger"><?php echo Text::_('COM_ASTROID_FOLDER_NOT_WRITABLE'); ?></span>
                                            <?php elseif ($folder['exists'] && !$folder['protected']) : ?>
                                                <span class="badge bg-warning text-dark"><?php echo Text::_('COM_ASTROID_FOLDER_NOT_PROTECTED'); ?></span>
                                            <?php else : ?>
                                                <span class="badge bg-success"><?php echo Text::_('COM_ASTROID_FOLDER_OK'); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="d-flex flex-wrap justify-content-end gap-2">
                                                <?php if ($this->canBuild) : ?>
                                                    <a class="btn btn-sm btn-secondary text-nowrap" href="<?php echo Route::_('index.php?option=com_astroid&view=builder&style=' . (int) $style->id); ?>">
                                                        <?php echo Text::_('COM_ASTROID_BUILDER_OPEN'); ?>
                                                    </a>
                                                <?php endif; ?>
                                                <a class="btn btn-sm btn-primary text-nowrap" href="<?php echo Route::_('index.php?option=com_ajax&astroid=manager&id=' . (int) $style->id); ?>">
                                                    <?php echo Text::_('COM_ASTROID_TEMPLATES_OPTIONS'); ?>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                <?php if ($this->needsServerRule) : ?>
                    <div class="alert alert-warning mb-0">
                        <p><?php echo Text::_('COM_ASTROID_FOLDER_NGINX'); ?></p>
                        <pre class="mb-0"><code>location ~ ^/media/(templates/site/[^/]+|mod_astroid_layout)/params/ { deny all; }</code></pre>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="h4 m-0"><?php echo Text::_('COM_ASTROID_STORAGE_TITLE'); ?></h2>
            </div>
            <div class="card-body">
                <?php if ($this->storage === null) : ?>
                    <p class="m-0"><?php echo Text::_('COM_ASTROID_STORAGE_UNAVAILABLE'); ?></p>
                <?php else : ?>
                    <?php if (!empty($this->storage['databaseOnly'])) : ?>
                        <div class="alert alert-warning" data-warning="database-only">
                            <?php echo Text::plural('COM_ASTROID_STORAGE_DATABASE_ONLY', (int) $this->storage['databaseOnly']); ?>
                        </div>
                    <?php endif; ?>
                    <p><?php echo Text::_('COM_ASTROID_STORAGE_INTRO'); ?></p>
                    <ul>
                        <li><?php echo Text::sprintf('COM_ASTROID_STORAGE_IN_DATABASE', (int) $this->storage['database']); ?></li>
                        <li><?php echo Text::sprintf('COM_ASTROID_STORAGE_IN_FILES', (int) $this->storage['files']); ?></li>
                        <li><?php echo Text::sprintf('COM_ASTROID_STORAGE_FILES_ONLY', (int) $this->storage['filesOnly']); ?></li>
                    </ul>
                    <?php if ($this->canAdmin) : ?>
                        <div class="d-flex flex-wrap gap-2">
                            <form action="<?php echo $action; ?>" method="post">
                                <input type="hidden" name="task" value="dashboard.importFiles">
                                <?php echo HTMLHelper::_('form.token'); ?>
                                <button type="submit" class="btn btn-primary" <?php echo $this->storage['filesOnly'] ? '' : 'disabled'; ?>>
                                    <?php echo Text::_('COM_ASTROID_STORAGE_IMPORT'); ?>
                                </button>
                            </form>
                            <form action="<?php echo $action; ?>" method="post" onsubmit="return confirm('<?php echo $this->escape(Text::_('COM_ASTROID_STORAGE_EXPORT_CONFIRM', true)); ?>');">
                                <input type="hidden" name="task" value="dashboard.exportDatabase">
                                <?php echo HTMLHelper::_('form.token'); ?>
                                <button type="submit" class="btn btn-secondary" <?php echo $this->storage['database'] ? '' : 'disabled'; ?>>
                                    <?php echo Text::_('COM_ASTROID_STORAGE_EXPORT'); ?>
                                </button>
                            </form>
                        </div>
                        <p class="form-text mb-0 mt-2"><?php echo Text::_('COM_ASTROID_STORAGE_HELP'); ?></p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <?php if ($this->locks) : ?>
            <div class="card mb-4">
                <div class="card-header">
                    <h2 class="h4 m-0"><?php echo Text::_('COM_ASTROID_LOCKS_TITLE'); ?></h2>
                </div>
                <ul class="list-group list-group-flush">
                    <?php foreach ($this->locks as $lock) : ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                            <div>
                                <strong><?php echo $this->escape($lock->name); ?></strong>
                                <div class="small text-muted">
                                    <?php echo $this->escape(trim($lock->template . ' / ' . $lock->type, ' /')); ?><br>
                                    <?php echo Text::sprintf(
                                        'COM_ASTROID_LOCKS_BY',
                                        $this->escape((string) ($lock->editor ?: '#' . (int) $lock->checked_out)),
                                        $lock->checked_out_time ? HTMLHelper::_('date', $lock->checked_out_time, Text::_('DATE_FORMAT_LC5')) : ''
                                    ); ?>
                                </div>
                            </div>
                            <?php if ($this->canCheckin) : ?>
                                <form action="<?php echo $action; ?>" method="post">
                                    <input type="hidden" name="task" value="dashboard.checkin">
                                    <input type="hidden" name="id" value="<?php echo (int) $lock->id; ?>">
                                    <?php echo HTMLHelper::_('form.token'); ?>
                                    <button type="submit" class="btn btn-sm btn-secondary"><?php echo Text::_('JTOOLBAR_CHECKIN'); ?></button>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="card-footer form-text"><?php echo Text::_('COM_ASTROID_LOCKS_HELP'); ?></div>
            </div>
        <?php endif; ?>
        <div class="card">
            <div class="card-header">
                <h2 class="h4 m-0"><?php echo Text::_('COM_ASTROID_CHECK_TITLE'); ?></h2>
            </div>
            <ul class="list-group list-group-flush">
                <?php foreach ($this->checks as [$label, $value, $state]) : ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <?php echo Text::_($label); ?>
                        <span class="badge <?php echo $badges[$state] ?? 'bg-secondary'; ?>"><?php echo $this->escape(Text::_($value)); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
