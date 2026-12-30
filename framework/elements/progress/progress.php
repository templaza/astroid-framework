<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-3.0.html GNU/GPLv3 or Later
 * DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 * You can easily override all files under /astroid/ folder.
 * Just copy the file to JROOT/media/templates/site/{YOUR_TEMPLATE_NAME}/astroid/elements/progress/progress.php folder to create and override
 */

// No direct access.
defined('_JEXEC') or die;

use Astroid\Framework;
use Astroid\Helper\Style;
use Astroid\Helper\SubForm;
use Joomla\CMS\Language\Text;

extract($displayData);
$progress_items = new SubForm($params->get('progress_items', ''));
// An item whose value was emptied is left out, as in the Counter widget.
$progress_items->data = array_filter($progress_items->data, static fn ($item) => !$item->params->exists('value') || trim((string) $item->params->get('value', '')) !== '');
if (!count($progress_items->getdata())) {
    return false;
}
$document = Framework::getDocument();
$document->loadProgress();

$label_position     =   $params->get('label_position', 'top');
$bar_style          =   $params->get('bar_style', 'primary');
if (!in_array($bar_style, ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark', 'custom'], true)) {
    $bar_style = 'primary';
}
$label_position     =   in_array($label_position, ['top', 'inside', 'follow', 'none'], true) ? $label_position : 'top';
$bar_border_radius      =   $params->get('bar_border_radius', '');
$striped            =   (int) $params->get('striped', 0);
$striped_animated   =   (int) $params->get('striped_animated', 0);

$title_html_element =   $params->get('title_html_element', 'h6');
$title_font_style   =   $params->get('title_font_style');
if (!empty($title_font_style)) {
    Style::renderTypography('#'.$element->id.' .astroid-progress__title', $title_font_style, null, $element->isRoot);
}
$title_heading_margin=  $params->get('title_heading_margin', '');

$value_font_style   =   $params->get('value_font_style');
if (!empty($value_font_style)) {
    Style::renderTypography('#'.$element->id.' .astroid-progress__value', $value_font_style, null, $element->isRoot);
}

$content_font_style =   $params->get('content_font_style');
if (!empty($content_font_style)) {
    Style::renderTypography('#'.$element->id.' .astroid-progress__text', $content_font_style, null, $element->isRoot);
}

$item_spacing = $params->get('item_spacing', '{"xxl":"24","xl":"24","lg":"24","md":"24","sm":"24","xs":"24","postfix":"px"}');
$item_spacing_data = \json_decode($item_spacing, true);
if (json_last_error() === JSON_ERROR_NONE && is_array($item_spacing_data)) {
    $item_spacing_data = array_map(
        static fn ($value) => is_numeric($value) && (float) $value === 0.0 ? '0.0' : $value,
        $item_spacing_data
    );
    $element->style->child('.astroid-progress')->addResponsiveCSS('--asp-gap', $item_spacing_data, $item_spacing_data['postfix'] ?? 'px');
}

$bar_height = $params->get('bar_height', '{"xxl":"16","xl":"16","lg":"16","md":"16","sm":"16","xs":"16","postfix":"px"}');
$bar_height_data = \json_decode($bar_height, true);
if (json_last_error() === JSON_ERROR_NONE && is_array($bar_height_data)) {
    $element->style->child('.astroid-progress .progress')->addResponsiveCSS('--bs-progress-height', $bar_height_data, $bar_height_data['postfix'] ?? 'px');
}

$bar_color = $bar_style === 'custom'
    ? Style::getColor($params->get('bar_color', ''))
    : ['light' => 'var(--bs-' . $bar_style . ')', 'dark' => 'var(--bs-' . $bar_style . ')'];
$element->style->child('.astroid-progress')->addCss('--asp-bar-color', $bar_color['light']);
$element->style_dark->child('.astroid-progress')->addCss('--asp-bar-color', $bar_color['dark']);

$bar_text_color = Style::getColor($params->get('bar_text_color', ''));
if (empty($bar_text_color['light']) && in_array($bar_style, ['warning', 'info', 'light'])) {
    $bar_text_color['light'] = '#000';
    if (empty($bar_text_color['dark'])) {
        $bar_text_color['dark'] = '#000';
    }
}
$element->style->child('.astroid-progress')->addCss('--asp-bar-text', $bar_text_color['light']);
$element->style_dark->child('.astroid-progress')->addCss('--asp-bar-text', $bar_text_color['dark']);

$track_color = Style::getColor($params->get('track_color', ''));
$element->style->child('.astroid-progress .progress')->addCss('--bs-progress-bg', $track_color['light']);
$element->style_dark->child('.astroid-progress .progress')->addCss('--bs-progress-bg', $track_color['dark']);

$progress_cls = match ($bar_border_radius) {
    'none'  =>  ' rounded-0',
    'pill'  =>  ' rounded-pill',
    default =>  ''
};

$bar_cls = 'progress-bar';
if ($striped) {
    $bar_cls .= ' progress-bar-striped';
    if ($striped_animated) {
        $bar_cls .= ' progress-bar-animated';
    }
}
if ($bar_border_radius === 'pill') {
    $bar_cls .= ' rounded-pill';
}

// Numbers are written as the language of the page writes them, here and in progress.js.
$point = Text::_('DECIMALS_SEPARATOR');
$point = $point === 'DECIMALS_SEPARATOR' ? '.' : $point;

$normalize_number = static function ($value, $default) {
    // "10%" is the number 10: the percent sign belongs in the suffix.
    $value = \Astroid\Helper::parseNumber(rtrim(trim((string) $value), '%'));
    return $value !== '' ? $value : (string) $default;
};

echo '<div class="astroid-progress astroid-progress--label-' . htmlspecialchars($label_position, ENT_QUOTES, 'UTF-8') . '">';
foreach ($progress_items->getdata() as $item) {
    // A value that is not a number shows as 0, not as the 90 of a new item.
    $value      =   $normalize_number($item->params->get('value', 90), 0);
    $max        =   (float) $normalize_number($item->params->get('max_value', 100), 100);
    $max        =   $max > 0 ? $max : 100;
    $decimals   =   str_contains($value, '.') ? min(4, strlen(substr($value, strpos($value, '.') + 1))) : 0;
    $value      =   max(0, (float) $value);
    $prefix     =   (string) $item->params->get('prefix', '');
    $suffix     =   (string) $item->params->get('suffix', '');
    $duration   =   (int) $item->params->get('duration', 1200);
    $title      =   $item->params->get('title', '');
    $initial    =   htmlspecialchars($prefix . number_format(0, $decimals, $point, '') . $suffix, ENT_QUOTES, 'UTF-8');
    $value_html =   '<span class="astroid-progress__value">' . $initial . '</span>';

    $item_bar_color = Style::getColor($item->params->get('bar_color', ''));
    $element->style->child('#progress-' . $item->id)->addCss('--asp-bar-color', $item_bar_color['light']);
    $element->style_dark->child('#progress-' . $item->id)->addCss('--asp-bar-color', $item_bar_color['dark']);

    echo '<div id="progress-' . $item->id . '" class="astroid-progress__item"'
        . ' data-value="' . $value . '"'
        . ' data-max="' . $max . '"'
        . ' data-decimals="' . $decimals . '"'
        . ' data-point="' . htmlspecialchars($point, ENT_QUOTES, 'UTF-8') . '"'
        . ' data-prefix="' . htmlspecialchars($prefix, ENT_QUOTES, 'UTF-8') . '"'
        . ' data-suffix="' . htmlspecialchars($suffix, ENT_QUOTES, 'UTF-8') . '"'
        . ' data-duration="' . $duration . '">';

    $show_header_value = $label_position === 'top';
    if (!empty($title) || $show_header_value) {
        echo '<div class="astroid-progress__header">';
        if (!empty($title)) {
            echo '<' . $title_html_element . ' class="astroid-progress__title">' . $title . '</' . $title_html_element . '>';
        }
        if ($show_header_value) {
            echo $value_html;
        }
        echo '</div>';
    }

    echo '<div class="astroid-progress__track">';
    if ($label_position === 'follow') {
        echo $value_html;
    }
    echo '<div class="progress' . $progress_cls . '" role="progressbar"'
        . ' aria-label="' . htmlspecialchars(trim(strip_tags((string) $title)) ?: Text::_('ASTROID_WIDGET_PROGRESS_LABEL'), ENT_QUOTES, 'UTF-8') . '"'
        . ' aria-valuenow="0" aria-valuemin="0" aria-valuemax="' . $max . '" aria-valuetext="' . $initial . '">';
    echo '<div class="' . $bar_cls . '" style="width: 0%">' . ($label_position === 'inside' ? $value_html : '') . '</div>';
    echo '</div>';
    echo '</div>';

    if (!empty($item->params->get('description', ''))) {
        echo '<div class="astroid-progress__text">' . $item->params->get('description', '') . '</div>';
    }
    echo '</div>';
}
echo '</div>';
if (!empty($title_heading_margin)) {
    Style::setSpacingStyle($element->style->child('.astroid-progress__title'), $title_heading_margin, 'margin');
}
