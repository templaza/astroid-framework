<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 * 	DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 *  You can easily override all files under /frontend/ folder.
 *	Just copy the file to ROOT/templates/YOURTEMPLATE/html/frontend/blog/ folder to create and override
 */
use Joomla\CMS\Language\Text;
// No direct access.
defined('_JEXEC') or die;
extract($displayData);

$params = $article->attribs;
if (is_string($params)) {
    $params = $article->params;
}
$status = (int) $params->get('astroid_article_badge', 0);
if (!$status) {
    return;
}
$type = (int) $params->get('astroid_article_badge_type', 2);
if ($type < 1 || $type > 6) {
    $type = 2;
}
// A CSS colour (hex, rgb/rgba/hsl/hsla or a name) or the default: the value goes into a style block.
$cssColor = function ($value, string $default): string {
    $value = trim((string) $value);
    return preg_match('/^(#[0-9a-f]{3,8}|(rgb|rgba|hsl|hsla)\([0-9.,%\s\/a-z]*\)|[a-z]+)$/i', $value) ? $value : $default;
};
if ($type != 1) {
?>
    <div class="article-badge article-badge-<?php echo $type; ?>"><?php echo Text::_('ASTROID_ARTICLE_OPTIONS_BADGE_' . $type . '_LBL'); ?></div>
<?php } else { ?>
    <div class="article-badge article-badge-1 article-badge-custom-<?php echo (int) $article->id; ?>"><?php echo htmlspecialchars(Text::_($params->get('astroid_article_badge_text', '')), ENT_QUOTES, 'UTF-8'); ?></div>
<?php
    $color = $cssColor($params->get('astroid_article_badge_text_color', '#fff'), '#fff');
    $bg = $cssColor($params->get('astroid_article_badge_color', '#000'), '#000');
    $style = '.article-badge.article-badge-custom-' . (int) $article->id . '{color: ' . $color . '; background-color: ' . $bg . ';} .article-badge.article-badge-custom-' . (int) $article->id . ':after{ border-left-color: ' . $bg . '}';
    Astroid\Framework::getDocument()->addStyleDeclaration($style);
} ?>