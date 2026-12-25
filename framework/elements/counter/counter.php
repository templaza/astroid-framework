<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 * DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 * You can easily override all files under /astroid/ folder.
 * Just copy the file to JROOT/media/templates/site/{YOUR_TEMPLATE_NAME}/astroid/elements/counter/counter.php folder to create and override
 */

// No direct access.
defined('_JEXEC') or die;

use Astroid\Framework;
use Astroid\Helper;
use Astroid\Helper\Style;
use Astroid\Helper\SubForm;
use Joomla\CMS\Language\Text;

extract($displayData);
$counters = new SubForm($params->get('counters', ''));
if (!count($counters->data)) {
    return false;
}
Framework::getDocument()->loadCounter();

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

$duration   = max(0, (int) $params->get('duration', 2000));
$title_tag  = $params->get('title_html_element', 'h6');
$title_tag  = in_array($title_tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div'], true) ? $title_tag : 'h6';

// Numbers are written as the language of the page writes them, here and in counter.js.
$point      = Text::_('DECIMALS_SEPARATOR');
$point      = $point === 'DECIMALS_SEPARATOR' ? '.' : $point;
$thousands  = Text::_('THOUSANDS_SEPARATOR');
$thousands  = $thousands === 'THOUSANDS_SEPARATOR' ? ',' : $thousands;
if (!(int) $params->get('separator', 1)) {
    $thousands = '';
}
$number = static function ($value, $default) {
    $value = Helper::parseNumber($value);
    return $value !== '' ? $value : $default;
};

// An item without a number is left out, for example when the mapped field of an article is empty.
$counters->data = array_filter($counters->data, static fn ($counter) => !$counter->params->exists('value') || trim((string) $counter->params->get('value', '')) !== '');
if (!count($counters->data)) {
    return false;
}

echo '<div class="as-counter"><div class="row' . $row_cls . '">';
foreach ($counters->data as $counter) {
    $value      = $number($counter->params->get('value', '100'), '0');
    $start      = $number($counter->params->get('start', '0'), '0');
    $decimals   = str_contains($value, '.') ? min(4, strlen(substr($value, strpos($value, '.') + 1))) : 0;
    $prefix     = $esc($counter->params->get('prefix', ''));
    $suffix     = $esc($counter->params->get('suffix', ''));
    $icon       = trim((string) $counter->params->get('icon', ''));
    $title      = (string) $counter->params->get('title', '');
    $content    = (string) $counter->params->get('description', '');
    $text       = $esc(number_format((float) $value, $decimals, $point, $thousands));

    echo '<div class="col"><div class="as-counter__item">';
    if ($icon !== '') {
        echo '<div class="as-counter__icon"><i class="' . $esc($icon) . '" aria-hidden="true"></i></div>';
    }
    // The final number is in the page for search engines, for screen readers and without JavaScript.
    echo '<div class="as-counter__number"><span class="visually-hidden">' . $prefix . $text . $suffix . '</span>'
        . '<span aria-hidden="true">' . $prefix . '<span class="as-counter__value"'
        . ' data-value="' . (float) $value . '" data-start="' . (float) $start . '" data-decimals="' . $decimals . '"'
        . ' data-duration="' . $duration . '" data-point="' . $esc($point) . '" data-thousands="' . $esc($thousands) . '">' . $text . '</span>'
        . $suffix . '</span></div>';
    if ($title !== '') {
        echo '<' . $title_tag . ' class="as-counter__title">' . $esc($title) . '</' . $title_tag . '>';
    }
    if ($content !== '') {
        echo '<div class="as-counter__text">' . $content . '</div>';
    }
    echo '</div></div>';
}
echo '</div></div>';

foreach (['number_font_style' => 'number', 'title_font_style' => 'title', 'content_font_style' => 'text'] as $name => $part) {
    $font_style = $params->get($name);
    if (!empty($font_style)) {
        Style::renderTypography('#' . $element->id . ' .as-counter__' . $part, $font_style, null, $element->isRoot);
    }
}
$title_heading_margin = $params->get('title_heading_margin', '');
if (!empty($title_heading_margin)) {
    Style::setSpacingStyle($element->style->child('.as-counter__title'), $title_heading_margin, 'margin');
}
$element->style->child('.as-counter__icon')->addCss('font-size', (int) $params->get('icon_size', 40) . 'px');
$icon_color = Style::getColor($params->get('icon_color', ''));
$element->style->child('.as-counter__icon')->addCss('color', $icon_color['light']);
$element->style_dark->child('.as-counter__icon')->addCss('color', $icon_color['dark']);
