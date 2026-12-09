<?php

/**
 * PHPStan bootstrap: loads a Joomla installation so Joomla's classes and
 * constants are known while analysing Astroid.
 *
 * Point JOOMLA_PATH at an unpacked Joomla full package (CI downloads one).
 */

$joomla = getenv('JOOMLA_PATH');

if (!$joomla || !is_file($joomla . '/includes/defines.php')) {
    fwrite(STDERR, "Set JOOMLA_PATH to an unpacked Joomla full package.\n");
    exit(1);
}

\define('_JEXEC', 1);
\define('JPATH_PLATFORM', 1);
\define('JPATH_BASE', realpath($joomla));

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_LIBRARIES . '/loader.php';
JLoader::setup();
require_once JPATH_LIBRARIES . '/vendor/autoload.php';

JLoader::register('JNamespacePsr4Map', JPATH_LIBRARIES . '/namespacemap.php');
(new JNamespacePsr4Map())->load();

// Legacy J* class aliases (e.g. JDocumentError), shipped by the Joomla 5
// "Behaviour - Backward Compatibility" plugin.
$classmap = JPATH_ROOT . '/plugins/behaviour/compat/src/classmap/classmap.php';

if (is_file($classmap)) {
    require_once $classmap;
}

// Astroid's bundled third-party libraries (scssphp, minify, php-font-lib).
require_once dirname(__DIR__, 2) . '/framework/library/vendor/autoload.php';
