<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/** @var \Joomla\Component\Astroid\Administrator\View\Builder\HtmlView $this */

// The whole document: the builder runs without the administrator template (see the view).
$page  = $this->page;
$nonce = $page['nonce'] !== '' ? ' nonce="' . $this->escape($page['nonce']) . '"' : '';

// "<" is escaped so that nothing in the data can end the script element.
$json = json_encode($this->config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
if ($json === false) {
    throw new \RuntimeException(Text::_('COM_ASTROID_BUILDER_ERROR'), 500);
}
?>
<!DOCTYPE html>
<html lang="<?php echo $this->escape($page['lang']); ?>" dir="<?php echo $this->escape($page['dir']); ?>" data-bs-theme="<?php echo $this->escape($page['theme']); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo $this->escape($page['title']); ?></title>
    <link href="<?php echo $this->escape($page['icon']); ?>" rel="icon" type="image/png">
<?php foreach ($page['styles'] as $style) : ?>
    <link href="<?php echo $this->escape($style); ?>" rel="stylesheet">
<?php endforeach; ?>
</head>
<body>
    <script type="application/json" id="astroid-builder-options"><?php echo $json; ?></script>
    <div id="astroid-builder">
        <p class="p-3"><?php echo Text::_('COM_ASTROID_BUILDER_LOADING'); ?></p>
    </div>
<?php foreach ($page['scripts'] as $script) : ?>
    <script<?php echo $script['module'] ? ' type="module"' : ''; ?> src="<?php echo $this->escape($script['src']); ?>"<?php echo $nonce; ?>></script>
<?php endforeach; ?>
</body>
</html>
