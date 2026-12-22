<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 * DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 * You can easily override all files under /astroid/ folder.
 * Just copy the file to JROOT/media/templates/site/{YOUR_TEMPLATE_NAME}/astroid/elements/tabs/tabs.php folder to create and override
 */

// No direct access.
defined('_JEXEC') or die;

use Astroid\Element\Layout;
use Astroid\Framework;
use Astroid\Helper\Style;
use Astroid\Helper\SubForm;

extract($displayData);
$tabs = new SubForm($params->get('tabs', ''));
if (!count($tabs->data)) {
    return false;
}
Framework::getDocument()->loadTabs();

$option = static function ($name, array $allowed) use ($params) {
    $value = $params->get($name, $allowed[0]);
    return in_array($value, $allowed, true) ? $value : $allowed[0];
};
$esc            = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$tabs_style     = $option('tabs_style', ['tabs', 'pills', 'underline']);
$position       = $option('tabs_position', ['top', 'start', 'end']);
$align          = $position === 'top' ? $option('tabs_align', ['start', 'center', 'end', 'fill']) : 'start';
$mobile         = $option('tabs_mobile', ['scroll', 'accordion']);
$icon_position  = $option('tabs_icon_position', ['start', 'top']);
$vertical       = $position !== 'top';

$nav        = '';
$panels     = '';
foreach ($tabs->data as $key => $tab) {
    $id     = $element->id . '-' . $key;
    $active = $key === 0;
    $icon   = trim((string) $tab->params->get('icon', ''));
    $label  = ($icon !== '' ? '<i class="as-tabs__icon ' . $esc($icon) . '" aria-hidden="true"></i>' : '')
        . '<span class="as-tabs__title">' . $esc($tab->params->get('title', '')) . '</span>';

    if ($tab->params->get('content_type', 'text') === 'sublayout') {
        $source  = (string) $tab->params->get('sublayout', '');
        $content = $source !== '' ? Layout::renderSublayout($source, '', 'layouts', [], 'sublayout') : '';
    } else {
        $content = $tab->params->get('content', '');
    }

    $nav .= '<button type="button" class="nav-link' . ($active ? ' active' : '') . '" id="tab-' . $id . '" role="tab" aria-controls="tabpanel-' . $id . '"'
        . ' aria-selected="' . ($active ? 'true' : 'false') . '"' . ($active ? '' : ' tabindex="-1"') . '>' . $label . '</button>';

    if ($mobile === 'accordion') {
        $panels .= '<button type="button" class="as-tabs__toggle" aria-controls="tabpanel-' . $id . '" aria-expanded="' . ($active ? 'true' : 'false') . '">' . $label . '</button>';
    }
    $panels .= '<div class="tab-pane' . ($active ? ' active' : '') . '" id="tabpanel-' . $id . '" role="tabpanel" aria-labelledby="tab-' . $id . '" tabindex="0">' . $content . '</div>';
}

echo '<div class="as-tabs as-tabs--' . $tabs_style . ' as-tabs--' . $position . ' as-tabs--align-' . $align
    . ' as-tabs--mobile-' . $mobile . ' as-tabs--icon-' . $icon_position . '">';
echo '<div class="as-tabs__nav nav nav-' . $tabs_style . '" role="tablist"' . ($vertical ? ' aria-orientation="vertical"' : '') . '>' . $nav . '</div>';
echo '<div class="as-tabs__content tab-content">' . $panels . '</div>';
echo '</div>';

$root = $element->style->child('.as-tabs');
$root->addCss('--ast-gap', (int) $params->get('tabs_gap', 24) . 'px');
if ($vertical) {
    $root->addCss('--ast-nav-width', max(10, min(60, (int) $params->get('tabs_nav_width', 25))) . '%');
}

// Colors of the tabs, and of the headings they turn into on a phone.
$states = [
    ''        => ['.nav-link', '.as-tabs__toggle'],
    '_hover'  => ['.nav-link:hover', '.as-tabs__toggle:hover'],
    '_active' => ['.nav-link.active', '.as-tabs__toggle[aria-expanded=true]'],
];
foreach ($states as $state => $selectors) {
    $color   = Style::getColor($params->get('color' . $state, ''));
    $bgcolor = Style::getColor($params->get('bgcolor' . $state, ''));
    foreach ($selectors as $selector) {
        $element->style->child($selector)->addCss('color', $color['light']);
        $element->style_dark->child($selector)->addCss('color', $color['dark']);
        $element->style->child($selector)->addCss('background-color', $bgcolor['light']);
        $element->style_dark->child($selector)->addCss('background-color', $bgcolor['dark']);
    }
}

$title_font_style = $params->get('title_font_style');
if (!empty($title_font_style)) {
    Style::renderTypography('#' . $element->id . ' .nav-link, #' . $element->id . ' .as-tabs__toggle', $title_font_style, null, $element->isRoot);
}
$title_padding = $params->get('title_padding', '');
if (!empty($title_padding)) {
    Style::setSpacingStyle($element->style->child('.nav-link'), $title_padding);
    Style::setSpacingStyle($element->style->child('.as-tabs__toggle'), $title_padding);
}
$title_radius = $params->get('title_radius', '');
if (!empty($title_radius)) {
    Style::setSpacingStyle($element->style->child('.nav-link'), $title_radius, 'radius');
}

$content_font_style = $params->get('content_font_style');
if (!empty($content_font_style)) {
    Style::renderTypography('#' . $element->id . ' .tab-pane', $content_font_style, null, $element->isRoot);
}
$content_padding = $params->get('content_padding', '');
if (!empty($content_padding)) {
    Style::setSpacingStyle($element->style->child('.tab-pane'), $content_padding);
}
$bgcolor_content = Style::getColor($params->get('bgcolor_content', ''));
$element->style->child('.tab-pane')->addCss('background-color', $bgcolor_content['light']);
$element->style_dark->child('.tab-pane')->addCss('background-color', $bgcolor_content['dark']);
