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
$badges = ['success' => 'bg-success', 'warning' => 'bg-warning text-dark', 'danger' => 'bg-danger', 'info' => 'bg-secondary'];
// Stat, label, view it links to, icon and a short line on what it counts.
$tiles  = [
    ['main_layouts', 'COM_ASTROID_MENU_PAGE_LAYOUTS', 'mainlayouts', 'icon-file-alt', 'COM_ASTROID_DASH_TILE_PAGE_LAYOUTS'],
    ['layouts', 'COM_ASTROID_MENU_SUB_LAYOUTS', 'sublayouts', 'icon-puzzle-piece', 'COM_ASTROID_DASH_TILE_SUB_LAYOUTS'],
    ['article_layouts', 'COM_ASTROID_MENU_ARTICLE_LAYOUTS', 'articlelayouts', 'icon-file', 'COM_ASTROID_DASH_TILE_ARTICLE_LAYOUTS'],
    ['templates', 'COM_ASTROID_STATS_TEMPLATES', '', 'icon-paint-brush', 'COM_ASTROID_DASH_TILE_TEMPLATES'],
    ['styles', 'COM_ASTROID_STATS_STYLES', '', 'icon-palette', 'COM_ASTROID_DASH_TILE_STYLES'],
    ['editing', 'COM_ASTROID_STATS_EDITING', '', 'icon-checkedout', 'COM_ASTROID_DASH_TILE_EDITING'],
];

// The default style of the site, for the quick actions of the welcome panel.
$home = null;
foreach ($this->templates as $name => $template) {
    foreach ($template['styles'] as $style) {
        if ($home === null || (string) $style->home !== '0') {
            $home = $style;
        }
        if ((string) $style->home !== '0') {
            break 2;
        }
    }
}

// System checks that need attention: a warning or an error. Info is only information.
$issues = count(array_filter($this->checks, static function (array $check): bool {
    return in_array($check[2], ['warning', 'danger'], true);
}));

$active = 'dashboard';
require dirname(__DIR__) . '/common/submenu.php';
?>
<div class="astroid-dashboard">
    <section class="astroid-hero card mb-3" data-panel="welcome">
        <div class="card-body">
            <div class="astroid-hero__text">
                <p class="astroid-hero__eyebrow">
                    <span class="icon-bolt" aria-hidden="true"></span>
                    Astroid Framework<?php echo $this->version !== '' ? ' ' . $this->escape($this->version) : ''; ?>
                    <?php if ($this->isPro) : ?>
                        <span class="badge astroid-badge-pro ms-1">Pro</span>
                    <?php endif; ?>
                </p>
                <h2 class="astroid-hero__title"><?php echo Text::_('COM_ASTROID_DASH_WELCOME'); ?></h2>
                <p class="astroid-hero__lead"><?php echo Text::_('COM_ASTROID_DASH_WELCOME_TEXT'); ?></p>
            </div>
            <div class="astroid-hero__actions">
                <?php if ($home !== null && $this->canBuild) : ?>
                    <a class="btn btn-primary" data-action="home-builder" href="<?php echo Route::_('index.php?option=com_astroid&view=builder&from=dashboard&style=' . (int) $home->id); ?>">
                        <span class="icon-pencil-alt" aria-hidden="true"></span>
                        <?php echo Text::_('COM_ASTROID_DASH_OPEN_BUILDER'); ?>
                    </a>
                <?php endif; ?>
                <?php if ($home !== null) : ?>
                    <a class="btn btn-outline-primary" data-action="home-options" href="<?php echo Route::_('index.php?option=com_ajax&astroid=manager&id=' . (int) $home->id); ?>">
                        <span class="icon-options" aria-hidden="true"></span>
                        <?php echo Text::_('COM_ASTROID_TEMPLATES_OPTIONS'); ?>
                    </a>
                <?php endif; ?>
                <a class="btn btn-link" href="<?php echo $this->escape($this->links['docs']); ?>" target="_blank" rel="noopener noreferrer">
                    <span class="icon-book" aria-hidden="true"></span>
                    <?php echo Text::_('COM_ASTROID_DASH_DOCS'); ?>
                    <span class="icon-external-link-alt small" aria-hidden="true"></span>
                    <span class="visually-hidden"><?php echo Text::_('JBROWSERTARGET_NEW'); ?></span>
                </a>
                <?php if ($home !== null) : ?>
                    <p class="astroid-hero__note"><?php echo Text::sprintf('COM_ASTROID_DASH_DEFAULT_STYLE', $this->escape($home->title)); ?></p>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <?php if ($this->stats) : ?>
        <div class="astroid-stats mb-3" data-list="stats">
            <?php foreach ($tiles as [$stat, $label, $view, $icon, $hint]) : ?>
                <?php
                $value = (int) ($this->stats[$stat] ?? 0);
                $href  = $view !== '' ? Route::_('index.php?option=com_astroid&view=' . $view) : ($stat === 'editing' && $value > 0 ? '#astroid-locks' : '');
                $tone  = $stat === 'editing' && $value > 0 ? ' astroid-stat--warning' : '';
                ?>
                <div class="astroid-stat card<?php echo $tone . ($href !== '' ? ' astroid-stat--link' : ''); ?>" data-stat="<?php echo $stat; ?>">
                    <div class="card-body">
                        <span class="astroid-stat__icon <?php echo $icon; ?>" aria-hidden="true"></span>
                        <div class="astroid-stat__body">
                            <div class="astroid-stat__value" data-value="1"><?php echo $value; ?></div>
                            <div class="astroid-stat__label"><?php echo Text::_($label); ?></div>
                            <div class="astroid-stat__hint"><?php echo Text::_($hint); ?></div>
                        </div>
                        <?php if ($href !== '') : ?>
                            <span class="astroid-stat__go icon-chevron-right" aria-hidden="true"></span>
                            <a class="stretched-link" href="<?php echo $href; ?>"><span class="visually-hidden"><?php echo Text::_($label); ?></span></a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-xl-8">
            <section class="card astroid-panel mb-3" data-panel="templates">
                <div class="card-header astroid-panel__header">
                    <div class="flex-grow-1">
                        <h2 class="astroid-panel__title"><?php echo Text::_('COM_ASTROID_TEMPLATES_TITLE'); ?></h2>
                        <p class="astroid-panel__desc"><?php echo Text::_('COM_ASTROID_DASH_TEMPLATES_DESC'); ?></p>
                    </div>
                    <?php if (!empty($this->templates)) : ?>
                        <form action="<?php echo $action; ?>" method="post">
                            <input type="hidden" name="task" value="dashboard.clearCache">
                            <?php echo HTMLHelper::_('form.token'); ?>
                            <button type="submit" class="btn btn-sm btn-outline-secondary text-nowrap" title="<?php echo $this->escape(Text::_('COM_ASTROID_DASH_CACHE_HELP')); ?>">
                                <span class="icon-refresh" aria-hidden="true"></span>
                                <?php echo Text::_('COM_ASTROID_CACHE_CLEAR'); ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php if (empty($this->templates)) : ?>
                    <div class="card-body">
                        <div class="astroid-empty">
                            <span class="astroid-empty__icon icon-paint-brush" aria-hidden="true"></span>
                            <p class="astroid-empty__title"><?php echo Text::_('COM_ASTROID_TEMPLATES_NONE'); ?></p>
                            <p class="astroid-empty__text"><?php echo Text::_('COM_ASTROID_DASH_TEMPLATES_NONE_HELP'); ?></p>
                            <a class="btn btn-primary" href="<?php echo $this->escape($this->links['website']); ?>" target="_blank" rel="noopener noreferrer">
                                <?php echo Text::_('COM_ASTROID_DASH_TEMPLATES_BROWSE'); ?>
                                <span class="icon-external-link-alt" aria-hidden="true"></span>
                                <span class="visually-hidden"><?php echo Text::_('JBROWSERTARGET_NEW'); ?></span>
                            </a>
                        </div>
                    </div>
                <?php else : ?>
                    <div class="table-responsive">
                        <table class="table astroid-table mb-0">
                            <caption class="visually-hidden"><?php echo Text::_('COM_ASTROID_TEMPLATES_TITLE'); ?></caption>
                            <thead>
                                <tr>
                                    <th scope="col"><?php echo Text::_('COM_ASTROID_TEMPLATES_STYLE'); ?></th>
                                    <th scope="col" class="d-none d-md-table-cell"><?php echo Text::_('COM_ASTROID_TEMPLATES_TEMPLATE'); ?></th>
                                    <th scope="col" class="d-none d-lg-table-cell"><?php echo Text::_('COM_ASTROID_TEMPLATES_DATA_FOLDER'); ?></th>
                                    <th scope="col" class="text-end"><span class="visually-hidden"><?php echo Text::_('COM_ASTROID_DASH_ACTIONS'); ?></span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($this->templates as $name => $template) : ?>
                                    <?php $folder = $this->folders[$name] ?? ['exists' => false, 'writable' => false, 'protected' => false]; ?>
                                    <?php $layouts = Route::_('index.php?option=com_astroid&view=mainlayouts&filter_search=&filter_template=' . rawurlencode($name)); ?>
                                    <?php foreach ($template['styles'] as $style) : ?>
                                        <tr>
                                            <th scope="row">
                                                <span class="astroid-table__title"><?php echo $this->escape($style->title); ?></span>
                                                <?php if ((string) $style->home !== '0') : ?>
                                                    <span class="badge bg-primary ms-1"><span class="icon-star" aria-hidden="true"></span> <?php echo Text::_('JDEFAULT'); ?></span>
                                                <?php endif; ?>
                                                <div class="astroid-table__meta d-md-none"><?php echo $this->escape($name . ($template['version'] !== '' ? ' · ' . $template['version'] : '')); ?></div>
                                            </th>
                                            <td class="d-none d-md-table-cell">
                                                <a data-action="template-layouts" title="<?php echo $this->escape(Text::_('COM_ASTROID_TEMPLATES_LAYOUTS')); ?>" href="<?php echo $layouts; ?>"><?php echo $this->escape($name); ?></a>
                                                <?php if ($template['version'] !== '') : ?>
                                                    <div class="astroid-table__meta"><?php echo Text::_('JVERSION') . ' ' . $this->escape($template['version']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="d-none d-lg-table-cell">
                                                <?php if (!$folder['writable']) : ?>
                                                    <span class="astroid-status astroid-status--danger" title="<?php echo $this->escape(Text::_('COM_ASTROID_DASH_FOLDER_NOT_WRITABLE_HELP')); ?>">
                                                        <span class="icon-exclamation-triangle" aria-hidden="true"></span> <?php echo Text::_('COM_ASTROID_FOLDER_NOT_WRITABLE'); ?>
                                                    </span>
                                                <?php elseif ($folder['exists'] && !$folder['protected']) : ?>
                                                    <span class="astroid-status astroid-status--warning" title="<?php echo $this->escape(Text::_('COM_ASTROID_DASH_FOLDER_NOT_PROTECTED_HELP')); ?>">
                                                        <span class="icon-exclamation-triangle" aria-hidden="true"></span> <?php echo Text::_('COM_ASTROID_FOLDER_NOT_PROTECTED'); ?>
                                                    </span>
                                                <?php else : ?>
                                                    <span class="astroid-status astroid-status--success" title="<?php echo $this->escape(Text::_('COM_ASTROID_DASH_FOLDER_OK_HELP')); ?>">
                                                        <span class="icon-check-circle" aria-hidden="true"></span> <?php echo Text::_('COM_ASTROID_FOLDER_OK'); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="d-flex flex-wrap justify-content-end gap-2">
                                                    <?php if ($this->canBuild) : ?>
                                                        <a class="btn btn-sm btn-outline-secondary text-nowrap" data-action="template-builder" title="<?php echo $this->escape(Text::_('COM_ASTROID_LAYOUTS_EDIT_IN_BUILDER')); ?>"
                                                           href="<?php echo Route::_('index.php?option=com_astroid&view=builder&from=dashboard&style=' . (int) $style->id); ?>">
                                                            <span class="icon-pencil-alt" aria-hidden="true"></span>
                                                            <?php echo Text::_('COM_ASTROID_DASH_EDIT_LAYOUT'); ?>
                                                        </a>
                                                    <?php endif; ?>
                                                    <a class="btn btn-sm btn-primary text-nowrap" href="<?php echo Route::_('index.php?option=com_ajax&astroid=manager&id=' . (int) $style->id); ?>">
                                                        <span class="icon-options" aria-hidden="true"></span>
                                                        <?php echo Text::_('COM_ASTROID_TEMPLATES_OPTIONS'); ?>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <?php if ($this->needsServerRule) : ?>
                    <div class="card-body pt-0">
                        <div class="alert alert-warning mb-0">
                            <p><?php echo Text::_('COM_ASTROID_FOLDER_NGINX'); ?></p>
                            <pre class="mb-0"><code>location ~ ^/media/(templates/site/[^/]+|mod_astroid_layout)/params/ { deny all; }</code></pre>
                        </div>
                    </div>
                <?php endif; ?>
            </section>

            <section class="card astroid-panel" data-panel="storage">
                <div class="card-header astroid-panel__header">
                    <div class="flex-grow-1">
                        <h2 class="astroid-panel__title"><?php echo Text::_('COM_ASTROID_STORAGE_TITLE'); ?></h2>
                        <p class="astroid-panel__desc"><?php echo Text::_('COM_ASTROID_STORAGE_INTRO'); ?></p>
                    </div>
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
                        <?php if (!empty($this->storage['newerFiles'])) : ?>
                            <form class="alert alert-warning" data-warning="newer-files" action="<?php echo $action; ?>" method="post" onsubmit="return confirm('<?php echo $this->escape(Text::_('COM_ASTROID_STORAGE_NEWER_CONFIRM', true)); ?>');">
                                <p><?php echo Text::plural('COM_ASTROID_STORAGE_NEWER_FILES', count($this->storage['newerFiles'])); ?></p>
                                <?php // With seconds: both versions can be of the same minute.
                                $format = preg_replace('/(?<!\\\\)i/', 'i:s', Text::_('DATE_FORMAT_LC5'), 1); ?>
                                <?php foreach ($this->storage['newerFiles'] as $id => $item) : ?>
                                    <div class="form-check mb-2">
                                        <?php if ($this->canAdmin) : ?>
                                            <input class="form-check-input" type="checkbox" name="items[]" value="<?php echo $this->escape($id); ?>" id="newer-<?php echo $this->escape($id); ?>">
                                        <?php endif; ?>
                                        <label class="form-check-label" for="newer-<?php echo $this->escape($id); ?>">
                                            <strong><?php echo $this->escape($item['title'] !== '' ? $item['title'] : $item['name']); ?></strong>
                                            <span class="small d-block">
                                                <?php echo $this->escape(trim($item['template'] . ' / ' . $item['type'] . ' / ' . $item['name'], ' /')); ?><br>
                                                <?php echo Text::sprintf(
                                                    'COM_ASTROID_STORAGE_NEWER_TIMES',
                                                    HTMLHelper::_('date', $item['file'], $format),
                                                    HTMLHelper::_('date', $item['database'], $format)
                                                ); ?>
                                            </span>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                                <?php if ($this->canAdmin) : ?>
                                    <?php echo HTMLHelper::_('form.token'); ?>
                                    <div class="d-flex flex-wrap gap-2 mt-3">
                                        <button type="submit" name="task" value="dashboard.useFiles" class="btn btn-sm btn-primary"><?php echo Text::_('COM_ASTROID_STORAGE_USE_FILES'); ?></button>
                                        <button type="submit" name="task" value="dashboard.keepDatabase" class="btn btn-sm btn-outline-secondary"><?php echo Text::_('COM_ASTROID_STORAGE_KEEP_DATABASE'); ?></button>
                                    </div>
                                <?php endif; ?>
                            </form>
                        <?php endif; ?>
                        <div class="astroid-metrics" data-list="storage">
                            <div class="astroid-metric">
                                <span class="astroid-metric__icon icon-database" aria-hidden="true"></span>
                                <div>
                                    <div class="astroid-metric__value"><?php echo (int) $this->storage['database']; ?></div>
                                    <div class="astroid-metric__label"><?php echo Text::_('COM_ASTROID_DASH_STORAGE_DATABASE'); ?></div>
                                </div>
                            </div>
                            <div class="astroid-metric">
                                <span class="astroid-metric__icon icon-file" aria-hidden="true"></span>
                                <div>
                                    <div class="astroid-metric__value"><?php echo (int) $this->storage['files']; ?></div>
                                    <div class="astroid-metric__label"><?php echo Text::_('COM_ASTROID_DASH_STORAGE_FILES'); ?></div>
                                </div>
                            </div>
                            <div class="astroid-metric<?php echo $this->storage['filesOnly'] ? ' astroid-metric--attention' : ''; ?>">
                                <span class="astroid-metric__icon icon-folder-open" aria-hidden="true"></span>
                                <div>
                                    <div class="astroid-metric__value"><?php echo (int) $this->storage['filesOnly']; ?></div>
                                    <div class="astroid-metric__label"><?php echo Text::_('COM_ASTROID_DASH_STORAGE_FILES_ONLY'); ?></div>
                                </div>
                            </div>
                        </div>
                        <?php if ($this->storage['filesOnly']) : ?>
                            <p class="astroid-panel__hint"><?php echo Text::plural('COM_ASTROID_DASH_STORAGE_FILES_ONLY_HINT', (int) $this->storage['filesOnly']); ?></p>
                        <?php endif; ?>
                        <?php if ($this->canAdmin) : ?>
                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <form action="<?php echo $action; ?>" method="post">
                                    <input type="hidden" name="task" value="dashboard.importFiles">
                                    <?php echo HTMLHelper::_('form.token'); ?>
                                    <button type="submit" class="btn btn-primary" <?php echo $this->storage['filesOnly'] ? '' : 'disabled'; ?>>
                                        <span class="icon-upload" aria-hidden="true"></span>
                                        <?php echo Text::_('COM_ASTROID_STORAGE_IMPORT'); ?>
                                    </button>
                                </form>
                                <form action="<?php echo $action; ?>" method="post" onsubmit="return confirm('<?php echo $this->escape(Text::_('COM_ASTROID_STORAGE_EXPORT_CONFIRM', true)); ?>');">
                                    <input type="hidden" name="task" value="dashboard.exportDatabase">
                                    <?php echo HTMLHelper::_('form.token'); ?>
                                    <button type="submit" class="btn btn-outline-secondary" <?php echo $this->storage['database'] ? '' : 'disabled'; ?>>
                                        <span class="icon-download" aria-hidden="true"></span>
                                        <?php echo Text::_('COM_ASTROID_STORAGE_EXPORT'); ?>
                                    </button>
                                </form>
                            </div>
                            <p class="form-text mb-0 mt-2"><?php echo Text::_('COM_ASTROID_STORAGE_HELP'); ?></p>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <div class="col-xl-4">
            <?php if ($this->locks) : ?>
                <section class="card astroid-panel astroid-panel--warning mb-3" id="astroid-locks" data-panel="locks">
                    <div class="card-header astroid-panel__header">
                        <h2 class="astroid-panel__title"><span class="icon-checkedout" aria-hidden="true"></span> <?php echo Text::_('COM_ASTROID_LOCKS_TITLE'); ?></h2>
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
                                        <button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo Text::_('JTOOLBAR_CHECKIN'); ?></button>
                                    </form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="card-footer form-text"><?php echo Text::_('COM_ASTROID_LOCKS_HELP'); ?></div>
                </section>
            <?php endif; ?>

            <?php if ($this->ai !== '') : ?>
                <?php $aiBadge = ['off' => 'bg-secondary', 'nokey' => 'bg-warning text-dark', 'ready' => 'bg-success'][$this->ai]; ?>
                <section class="card astroid-panel mb-3" data-panel="ai" data-state="<?php echo $this->ai; ?>">
                    <div class="card-header astroid-panel__header">
                        <div class="flex-grow-1">
                            <h2 class="astroid-panel__title">
                                <?php echo Text::_('COM_ASTROID_DASH_AI_TITLE'); ?>
                                <span class="badge bg-info ms-1"><?php echo Text::_('COM_ASTROID_BUILDER_AI_BETA'); ?></span>
                            </h2>
                        </div>
                        <span class="badge <?php echo $aiBadge; ?>"><?php echo Text::_('COM_ASTROID_DASH_AI_STATE_' . strtoupper($this->ai)); ?></span>
                    </div>
                    <div class="card-body">
                        <p class="mb-2"><?php echo Text::_('COM_ASTROID_DASH_AI_TEXT'); ?></p>
                        <p class="<?php echo $this->ai === 'ready' || $this->canOptions ? 'mb-3' : 'mb-2'; ?>"><?php echo Text::_('COM_ASTROID_DASH_AI_' . strtoupper($this->ai)); ?></p>
                        <?php if ($this->ai === 'ready') : ?>
                            <a class="btn btn-outline-primary w-100" data-action="ai-layouts" href="<?php echo Route::_('index.php?option=com_astroid&view=mainlayouts'); ?>">
                                <?php echo Text::_('COM_ASTROID_MENU_PAGE_LAYOUTS'); ?>
                            </a>
                        <?php elseif ($this->canOptions) : ?>
                            <a class="btn btn-primary w-100" data-action="ai-options" href="<?php echo Route::_('index.php?option=com_config&view=component&component=com_astroid&return=' . base64_encode('index.php?option=com_astroid')); ?>">
                                <span class="icon-options" aria-hidden="true"></span>
                                <?php echo Text::_('COM_ASTROID_DASH_AI_OPTIONS'); ?>
                            </a>
                        <?php else : ?>
                            <p class="form-text mb-0"><?php echo Text::_('COM_ASTROID_DASH_AI_ASK_ADMIN'); ?></p>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>

            <section class="card astroid-panel mb-3" data-panel="system">
                <div class="card-header astroid-panel__header">
                    <div class="flex-grow-1">
                        <h2 class="astroid-panel__title"><?php echo Text::_('COM_ASTROID_CHECK_TITLE'); ?></h2>
                        <?php if ($issues) : ?>
                            <p class="astroid-panel__desc astroid-status astroid-status--warning" data-summary="issues">
                                <span class="icon-exclamation-triangle" aria-hidden="true"></span>
                                <?php echo Text::plural('COM_ASTROID_DASH_CHECK_ISSUES', $issues); ?>
                            </p>
                        <?php else : ?>
                            <p class="astroid-panel__desc astroid-status astroid-status--success" data-summary="ok">
                                <span class="icon-check-circle" aria-hidden="true"></span>
                                <?php echo Text::_('COM_ASTROID_DASH_CHECK_OK'); ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
                <ul class="list-group list-group-flush">
                    <?php foreach ($this->checks as [$label, $value, $state]) : ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                            <?php echo Text::_($label); ?>
                            <span class="badge <?php echo $badges[$state] ?? 'bg-secondary'; ?>"><?php echo $this->escape(Text::_($value)); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>

            <?php if (!$this->isPro && $this->version !== '') : ?>
                <section class="card astroid-panel astroid-pro mb-3" data-panel="pro">
                    <div class="card-body">
                        <span class="badge astroid-badge-pro mb-2">Astroid Pro</span>
                        <h2 class="astroid-panel__title mb-2"><?php echo Text::_('COM_ASTROID_DASH_PRO_TITLE'); ?></h2>
                        <p class="mb-2"><?php echo Text::_('COM_ASTROID_DASH_PRO_TEXT'); ?></p>
                        <ul class="astroid-checklist">
                            <li><?php echo Text::_('COM_ASTROID_DASH_PRO_POINT_WIDGETS'); ?></li>
                            <li><?php echo Text::_('COM_ASTROID_DASH_PRO_POINT_AI'); ?></li>
                        </ul>
                        <a class="btn btn-primary w-100" data-action="go-pro" href="<?php echo $this->escape($this->links['pro'] . '?utm_source=joomla_admin&utm_medium=dashboard&utm_campaign=go_pro'); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo Text::_('COM_ASTROID_DASH_PRO_BUTTON'); ?>
                            <span class="icon-external-link-alt" aria-hidden="true"></span>
                            <span class="visually-hidden"><?php echo Text::_('JBROWSERTARGET_NEW'); ?></span>
                        </a>
                    </div>
                </section>
            <?php endif; ?>

            <section class="card astroid-panel" data-panel="help">
                <div class="card-header astroid-panel__header">
                    <div class="flex-grow-1">
                        <h2 class="astroid-panel__title"><?php echo Text::_('COM_ASTROID_DASH_HELP_TITLE'); ?></h2>
                        <p class="astroid-panel__desc"><?php echo Text::_('COM_ASTROID_DASH_HELP_DESC'); ?></p>
                    </div>
                </div>
                <div class="list-group list-group-flush astroid-links">
                    <?php foreach ([
                        ['docs', 'icon-book', 'COM_ASTROID_DASH_HELP_DOCS', 'COM_ASTROID_DASH_HELP_DOCS_DESC'],
                        ['videos', 'icon-video', 'COM_ASTROID_DASH_HELP_VIDEOS', 'COM_ASTROID_DASH_HELP_VIDEOS_DESC'],
                        ['issues', 'icon-comments', 'COM_ASTROID_DASH_HELP_ISSUES', 'COM_ASTROID_DASH_HELP_ISSUES_DESC'],
                        ['jed', 'icon-star', 'COM_ASTROID_DASH_HELP_REVIEW', 'COM_ASTROID_DASH_HELP_REVIEW_DESC'],
                    ] as [$link, $icon, $title, $desc]) : ?>
                        <a class="list-group-item list-group-item-action" data-link="<?php echo $link; ?>" href="<?php echo $this->escape($this->links[$link]); ?>" target="_blank" rel="noopener noreferrer">
                            <span class="astroid-links__icon <?php echo $icon; ?>" aria-hidden="true"></span>
                            <span class="astroid-links__text">
                                <strong><?php echo Text::_($title); ?></strong>
                                <small><?php echo Text::_($desc); ?></small>
                            </span>
                            <span class="icon-external-link-alt astroid-links__go" aria-hidden="true"></span>
                            <span class="visually-hidden"><?php echo Text::_('JBROWSERTARGET_NEW'); ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    </div>
</div>
