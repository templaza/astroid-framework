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

/** @var \Joomla\Component\Astroid\Administrator\View\Layouts\HtmlView $this */

$builder = function (string $template, string $type, string $name, int $style = 0): string {
    $url = 'index.php?option=com_astroid&view=builder&from=layouts';
    if ($type === 'style') {
        return Route::_($url . '&style=' . $style);
    }

    return Route::_($url . ($style > 0 ? '&style=' . $style : '') . '&type=' . $type . '&template=' . rawurlencode($template) . '&name=' . rawurlencode($name));
};
$lock = function (string $editor): string {
    return $editor === '' ? '' : ' <span class="badge bg-warning text-dark" data-lock="1">'
        . Text::sprintf('COM_ASTROID_LAYOUTS_EDITED_BY', $this->escape($editor)) . '</span>';
};
$open = function (string $href): string {
    return $this->canBuild
        ? '<a class="btn btn-sm btn-primary text-nowrap" data-action="front-end-builder" href="' . $href . '">' . Text::_('COM_ASTROID_BUILDER_OPEN') . '</a>'
        : '';
};
$shown = $this->template !== '' ? [$this->template => $this->layouts[$this->template]] : $this->layouts;
?>
<?php if (empty($this->layouts)) : ?>
    <div class="alert alert-info"><?php echo Text::_('COM_ASTROID_TEMPLATES_NONE'); ?></div>
<?php else : ?>
    <?php if (count($this->layouts) > 1) : ?>
        <ul class="nav nav-pills mb-3" data-list="templates">
            <li class="nav-item">
                <a class="nav-link<?php echo $this->template === '' ? ' active' : ''; ?>" href="<?php echo Route::_('index.php?option=com_astroid&view=layouts'); ?>"><?php echo Text::_('JALL'); ?></a>
            </li>
            <?php foreach (array_keys($this->layouts) as $name) : ?>
                <li class="nav-item">
                    <a class="nav-link<?php echo $this->template === $name ? ' active' : ''; ?>" href="<?php echo Route::_('index.php?option=com_astroid&view=layouts&template=' . rawurlencode($name)); ?>"><?php echo $this->escape($name); ?></a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php foreach ($shown as $template => $data) : ?>
        <?php $first = $data['styles'][0]['id'] ?? 0; ?>
        <div class="card mb-4" data-template="<?php echo $this->escape($template); ?>">
            <div class="card-header">
                <h2 class="h4 m-0"><?php echo Text::sprintf('COM_ASTROID_LAYOUTS_OF_TEMPLATE', $this->escape($template)); ?></h2>
            </div>
            <div class="card-body">
                <h3 class="h5"><?php echo Text::_('COM_ASTROID_LAYOUTS_PAGE'); ?></h3>
                <p class="form-text"><?php echo Text::_('COM_ASTROID_LAYOUTS_PAGE_HELP'); ?></p>
                <table class="table align-middle" data-list="page">
                    <thead>
                        <tr>
                            <th scope="col" class="w-40"><?php echo Text::_('COM_ASTROID_LAYOUTS_LAYOUT'); ?></th>
                            <th scope="col"><?php echo Text::_('COM_ASTROID_LAYOUTS_USED_BY'); ?></th>
                            <th scope="col"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($data['styles'] as $style) : ?>
                            <tr data-type="style" data-name="<?php echo (int) $style['id']; ?>">
                                <th scope="row">
                                    <?php echo Text::sprintf('COM_ASTROID_LAYOUTS_STYLE_LAYOUT', $this->escape($style['title'])); ?>
                                    <?php if ($style['home']) : ?>
                                        <span class="badge bg-primary"><?php echo Text::_('JDEFAULT'); ?></span>
                                    <?php endif; ?>
                                    <?php echo $lock($style['lock']); ?>
                                </th>
                                <td>
                                    <?php if ($style['layout'] !== '') : ?>
                                        <?php echo Text::sprintf('COM_ASTROID_LAYOUTS_STYLE_NAMED', $this->escape($style['layout'])); ?>
                                    <?php else : ?>
                                        <?php echo Text::_('COM_ASTROID_LAYOUTS_STYLE_OWN'); ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap justify-content-end gap-2">
                                        <?php echo $style['layout'] === '' ? $open($builder($template, 'style', '', $style['id'])) : ''; ?>
                                        <a class="btn btn-sm btn-secondary text-nowrap" href="<?php echo Route::_('index.php?option=com_ajax&astroid=manager&id=' . (int) $style['id']); ?>"><?php echo Text::_('COM_ASTROID_TEMPLATES_OPTIONS'); ?></a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php foreach ($data['main'] as $layout) : ?>
                            <tr data-type="main_layouts" data-name="<?php echo $this->escape($layout['name']); ?>">
                                <th scope="row">
                                    <?php echo $this->escape($layout['title']); ?>
                                    <?php echo $lock($layout['lock']); ?>
                                    <?php if ($layout['desc'] !== '') : ?>
                                        <div class="small fw-normal text-muted"><?php echo $this->escape($layout['desc']); ?></div>
                                    <?php endif; ?>
                                </th>
                                <td>
                                    <?php if (!$layout['styles'] && !$layout['menus']) : ?>
                                        <span class="badge bg-secondary"><?php echo Text::_('COM_ASTROID_LAYOUTS_UNUSED'); ?></span>
                                    <?php endif; ?>
                                    <?php if ($layout['styles']) : ?>
                                        <div><?php echo Text::sprintf('COM_ASTROID_LAYOUTS_USED_STYLES', $this->escape(implode(', ', $layout['styles']))); ?></div>
                                    <?php endif; ?>
                                    <?php if ($layout['menus']) : ?>
                                        <div><?php echo Text::sprintf('COM_ASTROID_LAYOUTS_USED_MENUS', $this->escape(implode(', ', $layout['menus']))); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap justify-content-end gap-2">
                                        <?php echo $open($builder($template, 'main_layouts', $layout['name'], (int) $first)); ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php foreach (['sub' => ['layouts', 'COM_ASTROID_LAYOUTS_SUB'], 'article' => ['article_layouts', 'COM_ASTROID_LAYOUTS_ARTICLE']] as $key => [$type, $label]) : ?>
                    <h3 class="h5 mt-4"><?php echo Text::_($label); ?></h3>
                    <p class="form-text"><?php echo Text::_($label . '_HELP'); ?></p>
                    <?php if (!$data[$key]) : ?>
                        <p class="text-muted" data-empty="<?php echo $type; ?>"><?php echo Text::_('COM_ASTROID_LAYOUTS_NONE'); ?></p>
                    <?php else : ?>
                        <table class="table align-middle" data-list="<?php echo $type; ?>">
                            <tbody>
                                <?php foreach ($data[$key] as $layout) : ?>
                                    <tr data-type="<?php echo $type; ?>" data-name="<?php echo $this->escape($layout['name']); ?>">
                                        <th scope="row">
                                            <?php echo $this->escape($layout['title']); ?>
                                            <?php echo $lock($layout['lock']); ?>
                                            <?php if ($layout['desc'] !== '') : ?>
                                                <div class="small fw-normal text-muted"><?php echo $this->escape($layout['desc']); ?></div>
                                            <?php endif; ?>
                                        </th>
                                        <td>
                                            <div class="d-flex flex-wrap justify-content-end gap-2">
                                                <?php echo $open($builder($template, $type, $layout['name'], (int) $first)); ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php endforeach; ?>
                <p class="form-text mb-0"><?php echo Text::_('COM_ASTROID_LAYOUTS_CREATE_HELP'); ?></p>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
