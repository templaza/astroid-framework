<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 * DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 * You can easily override all files under /astroid/ folder.
 * Just copy the file to JROOT/media/templates/site/{YOUR_TEMPLATE_NAME}/astroid/elements/module_position/module_position.php folder to create and override
 */

// No direct access.
defined('_JEXEC') or die;

use Astroid\Helper;
use Astroid\Framework;
use Astroid\Helper\Style;
use Astroid\Helper\SubForm;

extract($displayData);
$images     = new SubForm($params->get('images', ''));
if (!count($images->getData())) {
    return false;
}
$enable_image_cover =   $params->get('enable_image_cover', 0);
$min_height         =   $params->get('min_height', 500);
$height             =   $params->get('height', '');
$slider_autoplay    =   $params->get('slider_autoplay', 0);
$slider_nav         =   $params->get('slider_nav', 1);
$slider_dotnav      =   $params->get('slider_dotnav', 0);
$slider_scrollbar   =   $params->get('slider_scrollbar', 0);
$interval           =   $params->get('interval', 3);
$slide_settings     =   array();
$slide_responsive   =   array();

$column_alignment           =   $params->get('column_alignment', '');

$responsive_key     =   [
    'xs'    => '',
    'sm'    => '576',
    'md'    => '768',
    'lg'    => '992',
    'xl'    => '1200',
    'xxl'   => '1400',
];
foreach ($responsive_key as $key => $min_width) {
    $column         =   $params->get($key . '_column', '');
    $slidesPerGroup =   $params->get($key . '_slidesPerGroup', '');
    $gutter         =   $params->get('gutter_' . $key, '10');
    if (!empty($column)) {
        if (!count($slide_settings)) {
            $slide_settings[]       =   'slidesPerView: ' . $column;
            if ($slidesPerGroup == '') {
                $slide_settings[]       =   'slidesPerGroup: ' . $slidesPerGroup;
            }
            $slide_settings[]       =   'spaceBetween: ' . $gutter;
        } elseif (!empty($min_width)) {
            $slide_responsive[]     =   $min_width . ': {slidesPerView: '.$column.($slidesPerGroup ? ',slidesPerGroup: '.$slidesPerGroup : '').',spaceBetween: '.$gutter.'}';
        }
    }
}

if ($slider_autoplay) {
    $slide_settings[]       =   'autoplay: {delay: '.($interval * 1000).'}';
}

if ($slider_dotnav) {
    $slide_settings[]       =   'pagination: {el: ".swiper-pagination",clickable: true,}';
}

if ($slider_nav) {
    $slide_settings[]       =   'navigation: {nextEl: ".swiper-button-next",prevEl: ".swiper-button-prev",}';
}
$speed              =   $params->get('speed', 0);
if (!empty($speed)) {
    $slide_settings[]   =   'speed:' . ($speed * 1000);
}
$loop               =   $params->get('loop', 0);
if (!empty($loop)) {
    $slide_settings[]   =   'loop:true';
}
$freemode           =   $params->get('freemode', 0);
if (!empty($freemode)) {
    $slide_settings[]   =   'freeMode: true';
}
$dir                =   $params->get('direction', '');
//$slide_settings[]   =   'autoHeight: true';
if (count($slide_responsive)) {
    $slide_settings[]       =   'breakpoints: {'.implode(',', $slide_responsive).'}';
}

$rounded_size       =   $params->get('rounded_size', '3');
$border_radius      =   $params->get('btn_border_radius', '');
if ($border_radius == 'rounded') {
    $border_radius  = ' ' . $border_radius . '-' . $rounded_size;
} else {
    $border_radius  = $border_radius !== '' ? ' ' . $border_radius : '';
}
$box_shadow     = $params->get('box_shadow', '');
$box_shadow     = $box_shadow !== '' ? ' ' . $box_shadow : '';
$hover_effect   = $params->get('hover_effect', '');
$hover_effect   = $hover_effect !== '' ? ' as-effect-' . $hover_effect : '';
$overlay_padding    = $params->get('overlay_padding', '3');
$overlay_position   = $params->get('overlay_position', 'justify-content-center align-items-center');

$title_html_element =   $params->get('title_html_element', 'h3');
$enable_title = $params->get('enable_title', 1);
$slider_visible = $params->get('slider_visible', '');

echo '<div class="swiper '.$slider_visible.' as-loading"'.(!empty($dir) ? ' dir="'.$dir.'"' : '').'>';
echo '<div class="swiper-wrapper'.(!empty($column_alignment) ? ' ' . $column_alignment : '').'">';
foreach ($images->getData() as $image) {
    if (!empty($image->params->get('image'))) {
        $use_link = $image->params->get('use_link') && trim((string) $image->params->get('link')) !== '';
        echo '<div class="swiper-slide">';
        if ($use_link) {
            echo '<a href="'.htmlspecialchars(Helper::safeUrl($image->params->get('link')), ENT_QUOTES, 'UTF-8', false).'" title="'.htmlspecialchars((string) $image->params->get('title'), ENT_QUOTES, 'UTF-8', false).'">';
        }
        echo '<div class="astroid-image-overlay-cover position-relative overflow-hidden' . ($enable_image_cover ? ' as-image-cover' : '') . $border_radius . $box_shadow . $hover_effect . '">';
        echo '<img src="'.htmlspecialchars((string) Astroid\Helper\Media::getMediaPath($image->params->get('image')), ENT_QUOTES, 'UTF-8', false).'" alt="'.htmlspecialchars((string) $image->params->get('title'), ENT_QUOTES, 'UTF-8', false).'" class="d-inline-block w-100'.($enable_image_cover ? ' object-fit-cover h-100' : '').'">';
        echo '</div>';
        if ($use_link) {
            echo '</a>';
        }
        if ($enable_title && $image->params->get('title')) {
            echo '<div class="position-absolute pe-none top-0 start-0 end-0 bottom-0 p-'.$overlay_padding.' d-flex '.$overlay_position.'"><'.$title_html_element.' class="astroid-heading mb-0">'.$image->params->get('title').'</'.$title_html_element.'></div>';
        }
        echo '</div>';
    }
}
echo '</div>';
if ($slider_dotnav) {
    echo '<div class="swiper-pagination"></div>';
}
if ($slider_nav) {
    echo '<div class="swiper-button-prev swiper-nav-button"></div><div class="swiper-button-next swiper-nav-button"></div>';
}
if ($slider_scrollbar) {
    echo '<div class="swiper-scrollbar"></div>';
}
echo '</div>';
$document = Framework::getDocument();

$document->loadSwiper('#'.$element->id.' .swiper', implode(',', $slide_settings));
if ($enable_image_cover) {
    if (!empty($height)) {
        $element->style->child('.as-image-cover')->addCss('min-height', $min_height . 'px');
        $element->style->child('.as-image-cover')->addCss('height', $height);
    } else {
        $element->style->child('.as-image-cover')->addCss('height', $min_height . 'px');
    }
}

$overlay_type       =   $params->get('overlay_type', '');
switch ($overlay_type) {
    case 'color':
        $overlay_color      =   Style::getColor($params->get('overlay_color', ''));
        $element->style->child('.astroid-image-overlay-cover:after')->addCss('background-color', $overlay_color['light']);
        $element->style_dark->child('.astroid-image-overlay-cover:after')->addCss('background-color', $overlay_color['dark']);
        break;
    case 'background-color':
        $overlay_gradient   =   $params->get('overlay_gradient', '');
        if (!empty($overlay_gradient)) {
            $element->style->child('.astroid-image-overlay-cover:after')->addCss('background-image', Style::getGradientValue($overlay_gradient));
        }
        break;
}

if ($overlay_padding == 'custom') {
    $overlay_custom_padding   =   $params->get('overlay_custom_padding', '');
    if (!empty($overlay_custom_padding)) {
        Style::setSpacingStyle($element->style->child('.p-custom'), $overlay_custom_padding);
    }
}


$title_font_style   =   $params->get('title_font_style');
if (!empty($title_font_style)) {
    Style::renderTypography('#'.$element->id.' .astroid-heading', $title_font_style, null, $element->isRoot);
}
$slider_nav_height      =   $params->get('slider_nav_height', '');
$nav_height = json_decode($slider_nav_height, true);
if (json_last_error() === JSON_ERROR_NONE && is_array($nav_height)) {
    $element->style->child('.swiper-nav-button')->addResponsiveCSS('height', $nav_height, $nav_height['postfix']);
}
$slider_nav_width      =   $params->get('slider_nav_width', '');
$nav_width = json_decode($slider_nav_width, true);
if (json_last_error() === JSON_ERROR_NONE && is_array($nav_width)) {
    $element->style->child('.swiper-nav-button')->addResponsiveCSS('width', $nav_width, $nav_width['postfix']);
}
$nav_border    =   json_decode($params->get('slider_nav_border', ''), true);
if (!empty($nav_border)) {
    Style::addBorderStyle('#'. $element->id . ' .swiper-nav-button', $nav_border, 'global', $element->isRoot);
}
$nav_radius  =   $params->get('slider_nav_radius', '');
if (!empty($nav_radius)) {
    Style::setSpacingStyle($element->style->child('.swiper-nav-button'), $nav_radius,'radius');
}
$nav_icon_size        =   $params->get('nav_icon_size', '44');
$element->style->child('.swiper-button-next:after, .swiper-button-prev:after')->addCss('font-size', $nav_icon_size.'px');
$nav_color     = Style::getColor($params->get('nav_color', ''));
$element->style->child('.swiper-nav-button')->addCss('color', $nav_color['light']);
$element->style_dark->child('.swiper-nav-button')->addCss('color', $nav_color['dark']);

$nav_bg_color     = Style::getColor($params->get('nav_bg_color', ''));
$element->style->child('.swiper-nav-button')->addCss('background-color', $nav_bg_color['light']);
$element->style_dark->child('.swiper-nav-button')->addCss('background-color', $nav_bg_color['dark']);

$nav_bg_color_hover     = Style::getColor($params->get('nav_bg_color_hover', ''));
$element->style->child('.swiper-nav-button:hover')->addCss('background-color', $nav_bg_color_hover['light']);
$element->style_dark->child('.swiper-nav-button:hover')->addCss('background-color', $nav_bg_color_hover['dark']);

$nav_color_hover     = Style::getColor($params->get('nav_color_hover', ''));
$element->style->child('.swiper-nav-button:hover')->addCss('color', $nav_color_hover['light']);
$element->style_dark->child('.swiper-nav-button:hover')->addCss('color', $nav_color_hover['dark']);

$nav_border_hover    =   json_decode($params->get('slider_nav_border_hover', ''), true);
if (!empty($nav_border_hover)) {
    Style::addBorderStyle('#'. $element->id . ' .swiper-nav-button:hover', $nav_border_hover, 'global', $element->isRoot);
}
$next_margin   =   $params->get('next_margin', '');
if (!empty($next_margin)) {
    Style::setSpacingStyle($element->style->child('.swiper-button-next'), $next_margin, 'margin');
}
$preview_margin   =   $params->get('preview_margin', '');
if (!empty($preview_margin)) {
    Style::setSpacingStyle($element->style->child('.swiper-button-prev'), $preview_margin, 'margin');
}