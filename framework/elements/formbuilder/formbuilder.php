<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2024 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 * DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 * You can easily override all files under /astroid/ folder.
 * Just copy the file to JROOT/media/templates/site/{YOUR_TEMPLATE_NAME}/astroid/elements/module_position/module_position.php folder to create and override
 */

// No direct access.
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Astroid\Helper\Style;
use Astroid\Helper;
use Astroid\Framework;

extract($displayData);

$mainframe      =   Factory::getApplication();

$form_elements  = $params->get('form_elements', '');
$button_position  = $params->get('button_position', '');
if (empty($form_elements)) {
    return false;
}
$form_elements  = json_decode($form_elements);
if (empty($form_elements) || !count($form_elements)) {
    return false;
}
$row_column_cls     =   '';
$responsive_key     =   ['xxl', 'xl', 'lg', 'md', 'sm', 'xs'];
foreach ($responsive_key as $key) {
    if ($key !== 'xs') {
        $row_gutter         =   $params->get('row_gutter_'.$key, '');
        $column_gutter      =   $params->get('column_gutter_'. $key, '');
        if ($row_gutter) {
            $row_column_cls .=  ' gy-' . $key . '-' . $row_gutter;
        }
        if ($column_gutter) {
            $row_column_cls .=  ' gx-' . $key . '-' . $column_gutter;
        }
    } else {
        $row_gutter         =   $params->get('row_gutter', 3);
        $column_gutter      =   $params->get('column_gutter', 3);
        $row_column_cls     .=  ' gy-' . $row_gutter;
        $row_column_cls     .=  ' gx-' . $column_gutter;
    }
}

if (!function_exists('normalizeFloat')) {
    function normalizeFloat(string $value): ?float
    {
        $value = trim($value);

        if (str_contains($value, '/')) {
            $parts = explode('/', $value, 2);

            if (!is_numeric(trim($parts[0])) || !is_numeric(trim($parts[1]))) {
                return null;
            }

            $denominator = (float) trim($parts[1]);

            if ($denominator == 0.0) {
                return null;
            }

            return (float) trim($parts[0]) / $denominator;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}

$document = Framework::getDocument();
$show_label     =   $params->get('show_label', 1);
$pluginParams   =   Helper::getPluginParams('captcha', 'astroidcaptcha');
$captcha_attr   =   '';
if ($params->get('enable_captcha', 0) == 1) {
    $captcha_type   =   $pluginParams->get('captcha_type', 'default');
    $captcha_attr   =   ' data-captcha="'.$captcha_type.'"';
    if ($captcha_type == 'recaptcha') {
        $size = $pluginParams->get('g_size', 'normal');
        $captcha_attr .= ' data-sitekey="'.$pluginParams->get('g_site_key', '').'"';
        $captcha_attr .= ' data-size="'.$size.'"';
        if ($size == 'invisible') {
            $document->loadGoogleReCaptcha([], 'explicit');
            $captcha_attr .= ' data-badge="'.$pluginParams->get('badge', 'bottomright').'"';
        } else {
            $document->loadGoogleReCaptcha();
        }
        $captcha_attr .= ' data-tabindex="'.$pluginParams->get('tabindex', '0').'"';
    } else if ($captcha_type == 'turnstile') {
        $captcha_attr .= ' data-sitekey="'.$pluginParams->get('t_site_key', '').'"';
        $captcha_attr .= ' data-size="'.$pluginParams->get('t_size', 'normal').'"';
        $document->loadCloudFlareTurnstile();
    }
}

$source = 'template';
$layout_type = isset($options['layout_type']) && $options['layout_type'] ? $options['layout_type'] : '';
if (isset($options['source']) && $options['source']) {
    $source = $options['source'];
} elseif ($layout_type === '') {
    // The form is in the layout of the page. When that is a main layout a menu item chose, say
    // which one: the post of the form comes without the menu item and would look in the layout
    // of the style.
    $main_layout = Framework::getTemplate()->getMainLayoutName();
    if ($main_layout !== '') {
        $source = $main_layout;
        $layout_type = 'main_layouts';
    }
}

echo '<form id="'.$element->id.'_formbuilder" class="as-form-builder mt-4" method="post" action="'.Uri::root().'index.php?option=com_ajax&astroid=ajax_widget"'.$captcha_attr.'>';
echo '<div class="row'.$row_column_cls.'">';
$button_style       =   $params->get('button_style', 'primary');
$btn_text           =   $params->get('btn_text', '');
$button_outline     =   $params->get('button_outline', 0);

$button_size        =   $params->get('button_size', '');
$button_size        =   $button_size ? ' '. $button_size : '';

$button_radius      =   $params->get('btn_border_radius', '');
$button_bd_radius   =   $button_radius ? ' ' . $button_radius : '';

$button_margin_top  =   $params->get('button_margin_top', '4');
$button_margin      =   !empty($button_margin_top) ? ' mt-' . $button_margin_top : '';
$button_class   =   $button_style !== 'text' ? 'btn-' . (intval($button_outline) ? 'outline-' : '') . $button_style . $button_size. $button_bd_radius : 'as-btn-text text-uppercase text-reset';
if ($btn_text !== '') {
    $safeText = htmlspecialchars($btn_text, ENT_QUOTES, 'UTF-8');
    $btn_title = ($button_style === 'text') ? ('<small>' . $safeText . '</small>') : $safeText;
} else {
    $btn_title = $button_style === 'text' ? '<small>' . Text::_('JSUBMIT') . '</small>' : Text::_('JSUBMIT');
}

foreach ($form_elements as $key => $form_element) :
    $form_builder_item    =   Style::getSubFormParams($form_element->params);
    //Options
    $column     =   [];
    $column[]   =   (isset($form_builder_item['column_lg']) && $form_builder_item['column_lg']) ? 'col-lg-' . 12/normalizeFloat($form_builder_item['column_lg']) : 'col-lg-6';
    $column[]   =   (isset($form_builder_item['column_md']) && $form_builder_item['column_md']) ? 'col-md-' . 12/normalizeFloat($form_builder_item['column_md']) : 'col-md-6';
    $column[]   =   (isset($form_builder_item['column_sm']) && $form_builder_item['column_sm']) ? 'col-sm-' . 12/normalizeFloat($form_builder_item['column_sm']) : 'col-sm-12';
    $column[]   =   (isset($form_builder_item['column']) && $form_builder_item['column']) ? 'col-' . 12/normalizeFloat($form_builder_item['column']) : 'col-12';

    echo '<div class="'.implode(' ', $column).'">';
    if ($show_label && $form_builder_item['field_label']) {
        echo '<label class="form-label" for="as-form-builder-'.$form_builder_item['field_name'].'">'.$form_builder_item['field_label'].($form_builder_item['field_required'] == 1 ? ' <span class="text-danger">*</span>' : '').'</label>';
    }
    $required   =   $form_builder_item['field_required'] == 1 ? ' required' : '';
    // A text field or a textarea can take over the note that another widget left (js/formnote.js).
    $take_note  =   '';
    if (in_array($form_builder_item['type'], ['text', 'textarea'], true) && (int) ($form_builder_item['field_note'] ?? 0) === 1) {
        $take_note  =   ' data-astroid-form-note-target';
        $document->loadFormNote();
    }
    switch ($form_builder_item['type']) {
        case 'text':
            echo '<input id="as-form-builder-'.$form_builder_item['field_name'].'" class="w-100 form-control" type="text" name="as-form-builder-['.$form_builder_item['field_name'].']" placeholder="'.$form_builder_item['field_placeholder'].'"'.$required.$take_note.' />';
            break;
        case 'email':
            echo '<input id="as-form-builder-'.$form_builder_item['field_name'].'" class="w-100 form-control" type="email" name="as-form-builder-['.$form_builder_item['field_name'].']" placeholder="'.$form_builder_item['field_placeholder'].'"'.$required.' />';
            break;
        case 'phone':
            echo '<input id="as-form-builder-'.$form_builder_item['field_name'].'" class="w-100 form-control" type="tel" name="as-form-builder-['.$form_builder_item['field_name'].']" placeholder="'.$form_builder_item['field_placeholder'].'"'.$required.' />';
            break;
        case 'textarea':
            echo '<textarea id="as-form-builder-'.$form_builder_item['field_name'].'" class="w-100 form-control" name="as-form-builder-['.$form_builder_item['field_name'].']" placeholder="'.$form_builder_item['field_placeholder'].'" rows="5"'.$required.$take_note.'></textarea>';
            break;
        case 'select':
            if (!empty($form_builder_item['field_options'])) {
                $field_options = json_decode($form_builder_item['field_options'], true);
                echo '<select id="as-form-builder-'.$form_builder_item['field_name'].'" class="w-100 form-select" name="as-form-builder-['.$form_builder_item['field_name'].']"'.$required.'>';
                // Without an option that is chosen from the start the first line is an empty one, so that a visitor has to choose.
                $has_selected = false;
                foreach ($field_options as $field_option) {
                    if (Helper::loadParams($field_option['params'])->get('opt_selected', 0) == 1) {
                        $has_selected = true;
                        break;
                    }
                }
                if (!$has_selected) {
                    echo '<option value="">'.Text::_('JGLOBAL_SELECT_AN_OPTION').'</option>';
                }
                foreach ($field_options as $key_opt => $field_option) {
                    $field_option_params  =   Helper::loadParams($field_option['params']);
                    $selected   =   $field_option_params->get('opt_selected', 0) == 1 ? ' selected' : '';
                    echo '<option value="'.$field_option_params->get('opt_value', '').'"'.$selected.'>'.$field_option_params->get('opt_text', '').'</option>';
                }
                echo '</select>';
            }
            break;
        case 'checkbox':
            if (!empty($form_builder_item['field_options'])) {
                $field_options = json_decode($form_builder_item['field_options'], true);
                foreach ($field_options as $key_opt => $field_option) {
                    $field_option_params  =   Helper::loadParams($field_option['params']);
                    $checked   =   $field_option_params->get('opt_selected', 0) == 1 ? ' checked' : '';
                    echo '<div class="form-check">';
                    echo '<input class="form-check-input" type="checkbox" value="'.$field_option_params->get('opt_value', '').'" name="as-form-builder-['.$form_builder_item['field_name'].'][]" id="as-form-builder-checkbox-'.$form_builder_item['field_name'].'-'.$key_opt.'"'.$checked.$required.'>';
                    echo '<label class="form-check-label" for="as-form-builder-checkbox-'.$form_builder_item['field_name'].'-'.$key_opt.'">'.$field_option_params->get('opt_text', '').'</label>';
                    echo '</div>';
                }
            }
            break;
        case 'radio':
            if (!empty($form_builder_item['field_options'])) {
                $field_options = json_decode($form_builder_item['field_options'], true);
                foreach ($field_options as $key_opt => $field_option) {
                    $field_option_params  =   Helper::loadParams($field_option['params']);
                    $checked   =   $field_option_params->get('opt_selected', 0) == 1 ? ' checked' : '';
                    echo '<div class="form-check">';
                    echo '<input class="form-check-input" type="radio" value="'.$field_option_params->get('opt_value', '').'" name="as-form-builder-['.$form_builder_item['field_name'].']" id="as-form-builder-checkbox-'.$form_builder_item['field_name'].'-'.$key_opt.'"'.$checked.$required.'>';
                    echo '<label class="form-check-label" for="as-form-builder-checkbox-'.$form_builder_item['field_name'].'-'.$key_opt.'">'.$field_option_params->get('opt_text', '').'</label>';
                    echo '</div>';
                }
            }
            break;
        case 'date':
            echo '<input id="as-form-builder-'.$form_builder_item['field_name'].'" class="w-100 form-control" type="date" name="as-form-builder-['.$form_builder_item['field_name'].']"'.$required.' />';
            break;
        case 'range':
            echo '<input id="as-form-builder-'.$form_builder_item['field_name'].'" class="w-100 form-range" type="range" name="as-form-builder-['.$form_builder_item['field_name'].']" min="'.$form_builder_item['field_min'].'" max="'.$form_builder_item['field_max'].'" step="'.$form_builder_item['field_step'].'"'.$required.' />';
            break;
        case 'number':
            echo '<input id="as-form-builder-'.$form_builder_item['field_name'].'" class="w-100 form-control" type="number" name="as-form-builder-['.$form_builder_item['field_name'].']" min="'.$form_builder_item['field_min'].'" max="'.$form_builder_item['field_max'].'" step="'.$form_builder_item['field_step'].'"'.$required.' />';
            break;
    }
    echo '</div>';
endforeach;
if($button_position=='inside'){
    $column_btn     =   [];
    $column_btn[]   =   (isset($params['btn_column_lg']) && $params['btn_column_lg']) ? 'col-lg-' . 12/normalizeFloat($params['btn_column_lg']) : 'col-lg-6';
    $column_btn[]   =   (isset($params['btn_column_md']) && $params['btn_column_md']) ? 'col-md-' . 12/normalizeFloat($params['btn_column_md']) : 'col-md-6';
    $column_btn[]   =   (isset($params['btn_column_sm']) && $params['btn_column_sm']) ? 'col-sm-' . 12/normalizeFloat($params['btn_column_sm']) : 'col-sm-12';
    $column_btn[]   =   (isset($params['btn_column']) && $params['btn_column']) ? 'col-' . 12/normalizeFloat($params['btn_column']) : 'col-12';

    echo '<div class="'.implode(' ', $column_btn).'">';
        if ($params->get('enable_captcha', 0) == 1) {
            $captcha_type = $pluginParams->get('captcha_type', 'default');
            echo '<div class="mt-2 as-formbuilder-captcha">';
            if ($captcha_type == 'recaptcha') {
                echo '<div class="google-recaptcha"></div>';
            } else if ($captcha_type == 'turnstile') {
                echo '<div class="cloudflare-turnstile"></div>';
            } else {
                echo Helper\Captcha::loadCaptcha('as-formbuilder-captcha-' . $source . '-' . $element->unqid);
            }
            echo '</div>';
        }
    echo '<button type="button" class="as-form-builer-submit btn ' . $button_class . $button_margin . '">'.$btn_title.'</button>';
    echo '</div>';
}
echo '</div>';

echo '<input type="hidden" name="form_id" value="'.$element->unqid.'">';
echo '<input type="hidden" name="astroid_template_id" value="'.Framework::getTemplate()->id.'">';
echo '<input type="hidden" name="widget" value="formbuilder">';
echo '<input type="hidden" name="source" value="'. $source .'">';
if ($layout_type !== '') {
    echo '<input type="hidden" name="layout_type" value="'.htmlspecialchars($layout_type, ENT_QUOTES, 'UTF-8').'">';
    if ($layout_type == 'article_layouts') {
        echo '<input type="hidden" name="id" value="'.$mainframe->input->get('id', 0, 'INT').'">';
    }
    if ($layout_type == 'module_layouts') {
        echo '<input type="hidden" name="module_id" value="'.$options['module_id'].'">';
    }
}
echo '<input type="hidden" class="token" name="'.Session::getFormToken().'" value="1">';
// Left empty by people, filled in by many bots (checked in ajax.php).
echo '<div aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden"><input type="text" name="as_fb_hp_check" value="" tabindex="-1" autocomplete="off"></div>';
if($button_position!='inside'){
    if ($params->get('enable_captcha', 0) == 1) {
        $captcha_type = $pluginParams->get('captcha_type', 'default');
        echo '<div class="mt-2 as-formbuilder-captcha">';
        if ($captcha_type == 'recaptcha') {
            echo '<div class="google-recaptcha"></div>';
        } else if ($captcha_type == 'turnstile') {
            echo '<div class="cloudflare-turnstile"></div>';
        } else {
            echo Helper\Captcha::loadCaptcha('as-formbuilder-captcha-' . $source . '-' . $element->unqid);
        }
        echo '</div>';
    }
    echo '<button type="button" class="as-form-builer-submit btn ' . $button_class . $button_margin . '">'.$btn_title.'</button>';
}

echo '<div class="as-formbuilder-status mt-4"></div>';
echo '</form>';

$document->getWA()->registerAndUseScript('astroid.formbuilder', "astroid/formbuilder.min.js", ['relative' => true, 'version' => 'auto']);