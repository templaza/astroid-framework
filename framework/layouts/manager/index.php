<?php
/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;

defined('JPATH_BASE') or die;
extract($displayData);
$app      = Factory::getApplication();
$template = Astroid\Framework::getTemplate();
$document = Astroid\Framework::getDocument();
$plugin_params = Astroid\Helper::getPluginParams();
$color_mode =   $plugin_params->get('astroid_color_mode_enable', 0);
$color_mode_theme  =   $app->input->cookie->get('astroid_colormode', 'light');
$script_options = json_encode($document->getScriptOptions(), JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT);
if ($script_options === false) {
    // Log only the error message, never the option data.
    Log::addLogger(['text_file' => 'error.php'], Log::ERROR, ['astroid']);
    Log::add('Astroid manager: unable to encode script options: ' . json_last_error_msg(), Log::ERROR, 'astroid');
    http_response_code(500);
    echo Text::_('ASTROID_MANAGER_OPTIONS_LOAD_ERROR');
    return;
}
?>
<!DOCTYPE html>
<html id="astroid-html" data-bs-theme="<?php echo htmlspecialchars((string) $color_mode_theme, ENT_QUOTES, 'UTF-8'); ?>">
<head>
    <meta charset="utf-8" />
    <meta name="generator" content="Astroid Framework | Template Manager" />
    <title><?php echo $template->title; ?></title>
    <link href="<?php echo ASTROID_MEDIA_URL . '/images/favicon.png'; ?>" rel="shortcut icon" type="image/vnd.microsoft.icon" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <script type="application/json" id="astroid-script-options"><?php echo $script_options; ?></script>
    <?php echo $document->getStylesheets(); ?>
    <?php echo $document->getScripts('head'); ?>
</head>
<body>
<div id="astroid-app"></div>
<?php echo $document->getScripts('body'); ?>
</body>
</html>