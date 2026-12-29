<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 * DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 * You can easily override all files under /astroid/ folder.
 * Just copy the file to JROOT/media/templates/site/{YOUR_TEMPLATE_NAME}/astroid/elements/steps/steps.php folder to create and override
 */

// No direct access.
defined('_JEXEC') or die;

use Astroid\Framework;
use Astroid\Helper\Media;
use Astroid\Helper\Style;
use Astroid\Helper\SubForm;

extract($displayData);
$items = (new SubForm($params->get('st_items', '')))->getData();
if (!count($items)) {
    return false;
}

$esc        = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$option     = static function ($name, array $allowed) use ($params) {
    $value = $params->get($name, $allowed[0]);
    return in_array($value, $allowed, true) ? $value : $allowed[0];
};
$title_tag  = $option('st_title_tag', ['h4', 'h2', 'h3', 'h5', 'h6', 'div']);
$start      = trim((string) $params->get('st_start', '1'));
$start      = is_numeric($start) ? (int) $start : 1;
$layout     = $option('st_layout', ['horizontal', 'vertical', 'alternate']);
$line       = (int) $params->get('st_line', 1) === 1;
// The line can fill while the visitor scrolls past the steps (steps.js). Without the script every step looks reached.
$progress   = $line && (int) $params->get('st_progress', 0) === 1;
$class      = 'as-steps as-steps--' . $layout . ' as-steps--' . $option('st_marker', ['solid', 'outline', 'plain']);
$class     .= $layout === 'horizontal' && $params->get('st_align', 'start') === 'center' ? ' as-steps--center' : '';
$class     .= $line ? ' as-steps--line' : '';
$class     .= $progress ? ' as-steps--progress' : '';
if ($progress) {
    Framework::getDocument()->loadSteps();
}

// Safari does not announce a list without markers as a list, so the role is written out.
echo '<ol class="' . $class . '" role="list"' . ($start !== 1 ? ' start="' . $start . '"' : '') . '>';
foreach ($items as $index => $item) {
    $title  = trim((string) $item->params->get('sti_title', ''));
    $text   = trim((string) $item->params->get('sti_text', ''));
    $icon   = trim((string) $item->params->get('sti_icon', ''));
    $image  = trim((string) $item->params->get('sti_image', ''));
    $label  = trim((string) $item->params->get('sti_label', ''));
    $number = $start + $index;

    echo '<li class="as-steps__item"><div class="as-steps__marker' . ($image !== '' ? ' as-steps__marker--image' : '') . '">';
    if ($image !== '') {
        echo '<img src="' . $esc(Media::getMediaPath($image)) . '" alt="" loading="lazy"><span class="visually-hidden">' . $number . '</span>';
    } else {
        echo $icon !== '' ? '<i class="' . $esc($icon) . '" aria-hidden="true"></i><span class="visually-hidden">' . $number . '</span>' : $number;
    }
    echo '</div><div class="as-steps__body">';
    if ($label !== '') {
        echo '<div class="as-steps__label">' . $esc($label) . '</div>';
    }
    if ($title !== '') {
        echo '<' . $title_tag . ' class="as-steps__title">' . $esc($title) . '</' . $title_tag . '>';
    }
    if ($text !== '') {
        echo '<div class="as-steps__text">' . $text . '</div>';
    }
    echo '</div></li>';
}
echo '</ol>';

$steps      = $element->style->child('.as-steps');
$steps_dark = $element->style_dark->child('.as-steps');
$steps->addCss('--as-steps-size', max(24, min(120, (int) $params->get('st_size', 48))) . 'px');
foreach (['st_color' => '--as-steps-color', 'st_number_color' => '--as-steps-number-color', 'st_line_color' => '--as-steps-line-color'] as $name => $property) {
    $color = Style::getColor($params->get($name, ''));
    $steps->addCss($property, $color['light']);
    $steps_dark->addCss($property, $color['dark']);
}
foreach (['st_title_font' => '.as-steps__title', 'st_label_font' => '.as-steps__label', 'st_text_font' => '.as-steps__text'] as $name => $selector) {
    $font_style = $params->get($name);
    if (!empty($font_style)) {
        Style::renderTypography('#' . $element->id . ' ' . $selector, $font_style, null, $element->isRoot);
    }
}
