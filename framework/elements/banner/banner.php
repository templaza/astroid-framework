<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 * DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 * You can easily override all files under /astroid/ folder.
 * Just copy the file to JROOT/media/templates/site/{YOUR_TEMPLATE_NAME}/astroid/elements/banner/banner.php folder to create and override
 * See https://docs.joomdev.com/article/override-core-layouts/ for documentation
 */
use Joomla\CMS\Factory;
// No direct access.
defined('_JEXEC') or die;

$app = Factory::getApplication();
$jinput = $app->input;
$menuId = $jinput->get('Itemid', 0, 'INT');

$menu = $app->getMenu();
$item = $menu->getItem($menuId);
if (empty($item)) {
    return '';
}

$params = $item->getParams();
$esc    = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8', false);
$tags   = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div', 'span'];

$astroid_banner_visibility = $params->get('astroid_banner_visibility', "currentPage");
if ($astroid_banner_visibility == "currentPage") {
    if ((isset($item->query['option']) && $item->query['option'] != $jinput->get('option', '')) || (isset($item->query['view']) && $item->query['view'] != $jinput->get('view', '')) || (isset($item->query['layout']) && $item->query['layout'] != $jinput->get('layout', ''))) {
        return '';
    }
}
$style = ['display:flex', 'align-items:center'];

$banner_height = $params->get('astroid_banner_height', '');
if (!empty($banner_height)) {
    $style[] = 'height:' . $banner_height;
}

$astroid_banner_enabled = $params->get('astroid_banner_enabled');
if ($astroid_banner_enabled) {
    $astroid_banner_title_enabled = $params->get('astroid_banner_title_enabled', 1);
    if ($astroid_banner_title_enabled) {
        $astroid_banner_title = $params->get('astroid_banner_title', '');
        $astroid_banner_subtitle = $params->get('astroid_banner_subtitle', '');
        // The banner title may hold HTML: it is filtered for the group of its author when the menu item is saved.
        $astroid_banner_title = empty($astroid_banner_title) ? $esc($item->title) : $astroid_banner_title;
        $astroid_banner_title_tag = $params->get('astroid_banner_title_tag', 'h3');
        $astroid_banner_title_tag = in_array($astroid_banner_title_tag, $tags, true) ? $astroid_banner_title_tag : 'h3';
        $astroid_banner_subtitle_tag = $params->get('astroid_banner_subtitle_tag', 'p');
        $astroid_banner_subtitle_tag = in_array($astroid_banner_subtitle_tag, $tags, true) ? $astroid_banner_subtitle_tag : 'p';
    }
    $astroid_banner_buttons = $params->get('astroid_banner_buttons', '');
    $astroid_banner_bgcolor = $params->get('astroid_banner_bgcolor', '');

    $astroid_banner_bgimage = $params->get('astroid_banner_bgimage', '');
    $astroid_banner_bgimage_position = $params->get('astroid_banner_bgimage_position', '');
    if ($astroid_banner_bgimage_position == 'custom') {
        $astroid_banner_bgimage_position_x = $params->get('astroid_banner_bgimage_position_x', '');
        $astroid_banner_bgimage_position_y = $params->get('astroid_banner_bgimage_position_y', '');
        if (!empty($astroid_banner_bgimage_position_x)) {
            $style[] = 'background-position-x:' . $astroid_banner_bgimage_position_x;
        }
        if (!empty($astroid_banner_bgimage_position_y)) {
            $style[] = 'background-position-y:' . $astroid_banner_bgimage_position_y;
        }
    } elseif (!empty($astroid_banner_bgimage_position)) {
        $style[] = 'background-position:' . $astroid_banner_bgimage_position;
    }
    $astroid_banner_bgimage_repeat = $params->get('astroid_banner_bgimage_repeat', '');
    if (!empty($astroid_banner_bgimage_repeat)) {
        $style[] = 'background-repeat:' . $astroid_banner_bgimage_repeat;
    }
    $astroid_banner_bgimage_size = $params->get('astroid_banner_bgimage_size', '');
    if ($astroid_banner_bgimage_size == 'custom') {
        $astroid_banner_bgimage_width = $params->get('astroid_banner_bgimage_width', '');
        if (!empty($astroid_banner_bgimage_width)) {
            $style[] = 'background-size:' . $astroid_banner_bgimage_width;
        }
    } elseif (!empty($astroid_banner_bgimage_size)) {
        $style[] = 'background-size:' . $astroid_banner_bgimage_size;
    }

    $astroid_banner_bgimage_attachment = $params->get('astroid_banner_bgimage_attachment', '');
    if (!empty($astroid_banner_bgimage_attachment)) {
        $style[] = 'background-attachment:' . $astroid_banner_bgimage_attachment;
    }

    $astroid_banner_overlay_color = $params->get('astroid_banner_overlay_color', '');

    $astroid_banner_class = $params->get('astroid_banner_class', '');
    $astroid_banner_wrapper = $params->get('astroid_banner_wrapper', '');
    $astroid_banner_textcolor = $params->get('astroid_banner_textcolor', '');
    $astroid_banner_subtextcolor = $params->get('astroid_banner_subtextcolor', '');


    if (!empty($astroid_banner_bgcolor)) {
        $style[] = 'background-color:' . $astroid_banner_bgcolor;
    }
    if (!empty($astroid_banner_bgimage)) {
        $style[] = 'background-image:url(' . $astroid_banner_bgimage . ')';
    }
    $style = !empty($style) ? 'style="' . $esc(implode(';', $style)) . '"' : '';
    $styletext = ['width:100%'];
    $stylesubtext = ['width:100%'];
    if (!empty($astroid_banner_textcolor)) {
        $styletext[] = 'color:' . $astroid_banner_textcolor;
    }
    if (!empty($astroid_banner_subtextcolor)) {
        $stylesubtext[] = 'color:' . $astroid_banner_subtextcolor;
    }
    $styletext = !empty($styletext) ? 'style="' . $esc(implode(';', $styletext)) . '"' : '';
    $stylesubtext = !empty($stylesubtext) ? 'style="' . $esc(implode(';', $stylesubtext)) . '"' : '';
    ?>
    <div class="astroid-banner-inner position-relative<?php echo !empty($astroid_banner_class) ? ' ' . $esc($astroid_banner_class) : ''; ?>" <?php echo $style; ?>>
        <?php
        if (!empty($astroid_banner_overlay_color)) {
            echo '<div class="astroid-banner-overlay position-absolute top-0 start-0 bottom-0 end-0" style="background-color: '.$esc($astroid_banner_overlay_color).';"></div>';
        }
        echo '<div class="' . $esc($astroid_banner_wrapper) . '" style="z-index:1;">';
        if ($astroid_banner_title_enabled) {
            echo '<' . $astroid_banner_title_tag . ' class="astroid-banner-title"' . (!empty($styletext) ? ' ' . $styletext : '') . '>' . $astroid_banner_title . '</' . $astroid_banner_title_tag . '>';
            if (!empty($astroid_banner_subtitle)) {
                echo '<' . $astroid_banner_subtitle_tag . ' class="astroid-banner-subtitle"' . $stylesubtext . '>' . $esc($astroid_banner_subtitle) . '</' . $astroid_banner_subtitle_tag . '>';
            }
        }
        if (!empty($astroid_banner_buttons)) {
            echo '<div class="astroid-banner-cta mt-3">';
            foreach ($astroid_banner_buttons as $banner_button) {
                if (isset($banner_button->text) && isset($banner_button->link) && isset($banner_button->class) && $banner_button->text && $banner_button->link) {
                    $button_link = (string) $banner_button->link;
                    // Links that run a script are not printed.
                    if (preg_match('/^(javascript|vbscript|data):/i', preg_replace('/[\x00-\x20]+/', '', html_entity_decode($button_link, ENT_QUOTES | ENT_HTML5, 'UTF-8')))) {
                        continue;
                    }
                    $link_target = isset($banner_button->target) && $banner_button->target ? ' target="'.$esc($banner_button->target).'"' : '';
                    echo '<a class="'.$esc($banner_button->class).'" href="'.$esc($button_link).'"'.$link_target.'>'.$esc($banner_button->text).'</a> ';
                }
            }
            echo '</div>';
        }
        echo '</div>';
        ?>
    </div>
    <?php
}
?>