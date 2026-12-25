<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 * DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 * You can easily override all files under /astroid/ folder.
 * Just copy the file to JROOT/media/templates/site/{YOUR_TEMPLATE_NAME}/astroid/elements/search/search.php folder to create and override
 */

// No direct access.
defined('_JEXEC') or die;

use Astroid\Framework;
use Astroid\Helper\Style;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Finder\Site\Helper\RouteHelper;

extract($displayData);
if (!ComponentHelper::isEnabled('com_finder')) {
    return false;
}

$app            = Factory::getApplication();
$document       = Framework::getDocument();
$wa             = $document->getWA();
$esc            = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$overlay        = $params->get('search_layout', 'field') === 'overlay';
$size           = $params->get('search_size', '');
$size           = in_array($size, ['sm', 'lg'], true) ? $size : '';
$button_style   = $params->get('search_button_style', 'primary');
$button_style   = in_array($button_style, ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'], true) ? $button_style : 'primary';
$placeholder    = trim((string) $params->get('search_placeholder', '')) ?: Text::_('JSEARCH_FILTER'); // a text of Joomla, in every language pack
$suggestions    = (int) $params->get('search_suggestions', 1) === 1 && ComponentHelper::getParams('com_finder')->get('show_autosuggest', 1);
$id             = 'search-' . $element->id;

if ($suggestions) {
    // The suggestions of Smart Search, loaded as mod_finder does.
    $app->getLanguage()->load('com_finder', JPATH_SITE);
    $wa->getRegistry()->addExtensionRegistryFile('com_finder');
    $wa->usePreset('awesomplete')->useScript('com_finder.finder');
    $app->getDocument()->addScriptOptions('finder-search', ['url' => Route::_('index.php?option=com_finder&task=suggestions.suggest&format=json&tmpl=component', false)]);
    Text::script('COM_FINDER_SEARCH_FORM_LIST_LABEL');
    Text::script('JLIB_JS_AJAX_ERROR_OTHER');
    Text::script('JLIB_JS_AJAX_ERROR_PARSE');
}

// The query of the address is lost when a form is sent with GET: it goes into hidden fields.
$action = new Uri(Route::_(RouteHelper::getSearchRoute(), false));
$hidden = '';
foreach ($action->getQuery(true) as $name => $value) {
    if ($name !== 'q' && is_scalar($value)) {
        $hidden .= '<input type="hidden" name="' . $esc($name) . '" value="' . $esc($value) . '">';
    }
}
$action->setQuery([]);

$form = '<form class="as-search__form js-finder-searchform" action="' . $esc($action->toString()) . '" method="get" role="search">'
    . '<label class="visually-hidden" for="' . $id . '">' . $esc($placeholder) . '</label>'
    . '<div class="input-group' . ($size !== '' ? ' input-group-' . $size : '') . '">'
    . '<input type="search" name="q" id="' . $id . '" class="form-control' . ($suggestions ? ' js-finder-search-query' : '') . '"'
    . ' value="' . $esc($app->getInput()->getString('q', '')) . '" placeholder="' . $esc($placeholder) . '" autocomplete="off" required>';
if ($overlay || (int) $params->get('search_button', 1) === 1) {
    $form .= '<button type="submit" class="btn btn-' . $button_style . '" aria-label="' . $esc(Text::_('JSEARCH_FILTER_SUBMIT')) . '"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button>';
}
$form .= '</div>' . $hidden . '</form>';

echo '<div class="as-search">';
if ($overlay) {
    $document->loadSearch();
    echo '<button type="button" class="as-search__open" aria-haspopup="dialog" aria-label="' . $esc($placeholder) . '"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button>';
    echo '<dialog class="as-search__dialog" aria-label="' . $esc($placeholder) . '">'
        . '<button type="button" class="as-search__close btn-close" aria-label="' . $esc(Text::_('JCLOSE')) . '"></button>'
        . $form . '</dialog>';
} else {
    echo $form;
}
echo '</div>';

if ($overlay) {
    $element->style->child('.as-search__open')->addCss('font-size', (int) $params->get('search_icon_size', 20) . 'px');
    $icon_color = Style::getColor($params->get('search_icon_color', ''));
    $element->style->child('.as-search__open')->addCss('color', $icon_color['light']);
    $element->style_dark->child('.as-search__open')->addCss('color', $icon_color['dark']);
}
