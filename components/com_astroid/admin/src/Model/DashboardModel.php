<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Joomla\Component\Astroid\Administrator\Model;

use Astroid\Framework;
use Astroid\Helper;
use Astroid\Helper\Template;
use Astroid\Layout\Draft;
use Astroid\Layout\Transfer;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Plugin\PluginHelper;

\defined('_JEXEC') or die;

class DashboardModel extends BaseDatabaseModel
{
    /**
     * Whether the Astroid library can be used. Its classes are registered by the system plugin;
     * when that is disabled the autoloader is loaded from the library folder.
     */
    public function isLibraryLoaded(): bool
    {
        if (class_exists(Framework::class)) {
            return true;
        }
        $autoload = realpath(JPATH_LIBRARIES . '/astroid/framework/library/vendor/autoload.php');
        if ($autoload !== false) {
            require_once $autoload;
        }

        return class_exists(Framework::class);
    }

    /**
     * The installed Astroid templates with their styles.
     *
     * @return  array  keyed by template name: version and styles (id, title, home)
     */
    public function getTemplates(): array
    {
        if (!$this->isLibraryLoaded()) {
            return [];
        }

        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'template', 'title', 'home']))
            ->from($db->quoteName('#__template_styles'))
            ->where($db->quoteName('client_id') . ' = 0')
            ->order($db->quoteName('template') . ' ASC, ' . $db->quoteName('id') . ' ASC');

        $templates = [];
        $checked   = [];
        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $style) {
            if (!isset($checked[$style->template])) {
                $checked[$style->template] = Template::isAstroidTemplate(JPATH_SITE . '/templates/' . $style->template . '/templateDetails.xml');
            }
            $info = $checked[$style->template];
            if ($info === false) {
                continue;
            }
            if (!isset($templates[$style->template])) {
                $templates[$style->template] = ['version' => is_array($info) ? (string) ($info['version'] ?? '') : '', 'styles' => []];
            }
            $templates[$style->template]['styles'][] = $style;
        }

        return $templates;
    }

    /**
     * System checks: label (language key), value and state (success, warning or danger) each.
     */
    public function getChecks(): array
    {
        $checks   = [];
        $checks[] = ['COM_ASTROID_CHECK_PHP', PHP_VERSION, version_compare(PHP_VERSION, '8.2.0', '>=') ? 'success' : 'danger'];
        $checks[] = ['COM_ASTROID_CHECK_JOOMLA', JVERSION, version_compare(JVERSION, '4.4.0', '>=') ? 'success' : 'danger'];

        $plugin   = PluginHelper::isEnabled('system', 'astroid');
        $checks[] = ['COM_ASTROID_CHECK_PLUGIN', $plugin ? 'JENABLED' : 'JDISABLED', $plugin ? 'success' : 'danger'];

        if ($this->isLibraryLoaded()) {
            $checks[] = ['COM_ASTROID_CHECK_FRAMEWORK', (string) Framework::getVersion(), 'success'];
            $checks[] = ['COM_ASTROID_CHECK_PRO', Helper::isPro() ? 'COM_ASTROID_CHECK_PRO_ACTIVE' : 'COM_ASTROID_CHECK_PRO_INACTIVE', Helper::isPro() ? 'success' : 'info'];
        } else {
            $checks[] = ['COM_ASTROID_CHECK_FRAMEWORK', 'COM_ASTROID_CHECK_FRAMEWORK_MISSING', 'danger'];
        }

        $database = ComponentHelper::getParams('com_astroid')->get('storage', 'database') !== 'files';
        $checks[] = ['COM_ASTROID_CHECK_STORAGE', $database ? 'COM_ASTROID_CONFIG_STORAGE_DATABASE' : 'COM_ASTROID_CONFIG_STORAGE_FILES', $database ? 'success' : 'warning'];

        return $checks;
    }

    /**
     * The data folder of each Astroid template: writable and protected against direct web access.
     *
     * @return  array  keyed by template name: exists, writable and protected
     */
    public function getFolders(): array
    {
        $folders = [];
        foreach (array_keys($this->getTemplates()) as $template) {
            $path = JPATH_SITE . '/media/templates/site/' . $template . '/params';
            $folders[$template] = [
                'exists'    => is_dir($path),
                'writable'  => is_dir($path) ? is_writable($path) : is_writable(dirname($path)),
                'protected' => is_file($path . '/.htaccess') && is_file($path . '/web.config'),
            ];
        }

        return $folders;
    }

    /**
     * Whether the web server ignores .htaccess files, so the data folders need a server rule.
     */
    public function needsServerRule(): bool
    {
        return stripos((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''), 'nginx') !== false;
    }

    /**
     * The layouts that are checked out for editing, with the name of the editor.
     */
    public function getLocks(): array
    {
        if (!$this->isLibraryLoaded()) {
            return [];
        }
        try {
            return (new Draft())->locks();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Number of layouts in the database, in files and in files only, and the files that are newer
     * than the database, or null when unavailable.
     */
    public function getStorage(): ?array
    {
        if (!$this->isLibraryLoaded()) {
            return null;
        }
        try {
            $transfer = new Transfer();
            $status   = $transfer->status();
            // With the storage option Files the layouts that are only in the database are not used.
            $files    = ComponentHelper::getParams('com_astroid')->get('storage', 'database') === 'files';
            $status['databaseOnly'] = $files ? $transfer->databaseOnly() : 0;
            // With the storage option Database a file that was saved later is not used.
            $status['newerFiles']   = $files ? [] : $transfer->newerFiles();

            return $status;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
