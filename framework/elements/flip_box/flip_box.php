<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 * DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 * You can easily override all files under /astroid/ folder.
 * Just copy the file to JROOT/media/templates/site/{YOUR_TEMPLATE_NAME}/astroid/elements/flip_box/flip_box.php folder to create and override
 */

// No direct access.
defined('_JEXEC') or die;

use Astroid\Helper\Media;
use Astroid\Helper\Style;
use Astroid\Helper\SubForm;

extract($displayData);
$items = (new SubForm($params->get('fb_items', '')))->getData();
if (!count($items)) {
    return false;
}

$esc        = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$row_cls    = '';
foreach (['xxl' => '', 'xl' => '', 'lg' => 3, 'md' => 1, 'sm' => 1, 'xs' => 1] as $key => $default) {
    $column = (int) $params->get($key . '_column', $default);
    if ($key !== 'xs') {
        $row_gutter     = $params->get('row_gutter_' . $key, '');
        $column_gutter  = $params->get('column_gutter_' . $key, '');
        $row_cls .= $column ? ' row-cols-' . $key . '-' . $column : '';
        $row_cls .= is_numeric($row_gutter) ? ' gy-' . $key . '-' . (int) $row_gutter : '';
        $row_cls .= is_numeric($column_gutter) ? ' gx-' . $key . '-' . (int) $column_gutter : '';
    } else {
        $row_cls .= $column ? ' row-cols-' . $column : '';
        $row_cls .= ' gy-' . (int) $params->get('row_gutter', 3) . ' gx-' . (int) $params->get('column_gutter', 3);
    }
}

$option     = static function ($name, array $allowed) use ($params) {
    $value = $params->get($name, $allowed[0]);
    return in_array($value, $allowed, true) ? $value : $allowed[0];
};
$title_tag  = $option('fb_title_tag', ['h4', 'h2', 'h3', 'h5', 'h6', 'div']);
$button     = $option('fb_button', ['light', 'primary', 'secondary', 'dark', 'link']);

echo '<div class="as-flip as-flip--' . $option('fb_effect', ['horizontal', 'vertical', 'fade']) . ' as-flip--' . $option('fb_align', ['center', 'start']) . '"><div class="row' . $row_cls . '">';
foreach ($items as $item) {
    $title      = trim((string) $item->params->get('fbi_title', ''));
    $text       = trim((string) $item->params->get('fbi_text', ''));
    $icon       = trim((string) $item->params->get('fbi_icon', ''));
    $image      = trim((string) $item->params->get('fbi_image', ''));
    $back_title = trim((string) $item->params->get('fbi_back_title', ''));
    $back_text  = trim((string) $item->params->get('fbi_back_text', ''));
    $link       = trim((string) $item->params->get('fbi_link', ''));
    $link       = preg_match('#^(javascript|data|vbscript):#i', $link) ? '' : $link;
    $link_title = trim((string) $item->params->get('fbi_link_title', ''));
    $has_button = $link !== '' && $link_title !== '';

    // The box turns on hover and on focus. A box with a button gets the focus through the button.
    echo '<div class="col"><div class="as-flip__box"' . ($has_button ? '' : ' tabindex="0" role="group" aria-label="' . $esc($title !== '' ? $title : $back_title) . '"') . '><div class="as-flip__inner">';
    echo '<div class="as-flip__face as-flip__front' . ($image !== '' ? ' as-flip__face--image' : '') . '">';
    if ($image !== '') {
        echo '<img class="as-flip__image" src="' . $esc(Media::getMediaPath($image)) . '" alt="" loading="lazy">';
    }
    if ($icon !== '') {
        echo '<i class="as-flip__icon ' . $esc($icon) . '" aria-hidden="true"></i>';
    }
    if ($title !== '') {
        echo '<' . $title_tag . ' class="as-flip__title">' . $esc($title) . '</' . $title_tag . '>';
    }
    if ($text !== '') {
        echo '<div class="as-flip__text">' . nl2br($esc($text)) . '</div>';
    }
    echo '</div><div class="as-flip__face as-flip__back">';
    if ($back_title !== '') {
        echo '<div class="as-flip__title h4">' . $esc($back_title) . '</div>';
    }
    if ($back_text !== '') {
        echo '<div class="as-flip__text">' . $back_text . '</div>';
    }
    if ($has_button) {
        $blank = $item->params->get('fbi_link_target', '') === '_blank';
        echo '<a class="as-flip__button btn btn-' . $button . '" href="' . $esc($link) . '"' . ($blank ? ' target="_blank" rel="noopener"' : '') . '>' . $esc($link_title) . '</a>';
    }
    echo '</div></div></div></div>';
}
echo '</div></div>';

$flip       = $element->style->child('.as-flip');
$flip_dark  = $element->style_dark->child('.as-flip');
foreach (['fb_height' => ['--as-flip-height', 280], 'fb_radius' => ['--as-flip-radius', 12], 'fb_icon_size' => ['--as-flip-icon-size', 48]] as $name => [$property, $default]) {
    $flip->addCss($property, max(0, (int) $params->get($name, $default)) . 'px');
}
foreach (['front_bg', 'front_color', 'back_bg', 'back_color'] as $name) {
    $color = Style::getColor($params->get('fb_' . $name, ''));
    $flip->addCss('--as-flip-' . str_replace('_', '-', $name), $color['light']);
    $flip_dark->addCss('--as-flip-' . str_replace('_', '-', $name), $color['dark']);
}
foreach (['fb_title_font' => '.as-flip__title', 'fb_text_font' => '.as-flip__text'] as $name => $selector) {
    $font_style = $params->get($name);
    if (!empty($font_style)) {
        Style::renderTypography('#' . $element->id . ' ' . $selector, $font_style, null, $element->isRoot);
    }
}
