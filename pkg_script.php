<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Install script of the Astroid package (library, component, plugins and modules).
 *
 * Up to Astroid 3.6 the library installed its plugins and modules itself. The package does that
 * now; this script only keeps what the library script did afterwards: enabling them and placing
 * the Clear Cache module.
 */
return new class () implements ServiceProviderInterface {
    public function register(Container $container)
    {
        $container->set(
            InstallerScriptInterface::class,
            new class (
                $container->get(AdministratorApplication::class),
                $container->get(DatabaseInterface::class)
            ) implements InstallerScriptInterface {
                private AdministratorApplication $app;
                private DatabaseInterface $db;

                public function __construct(AdministratorApplication $app, DatabaseInterface $db)
                {
                    $this->app = $app;
                    $this->db  = $db;
                }

                public function install(InstallerAdapter $parent): bool
                {
                    return true;
                }

                public function update(InstallerAdapter $parent): bool
                {
                    return true;
                }

                public function uninstall(InstallerAdapter $parent): bool
                {
                    return true;
                }

                public function preflight(string $type, InstallerAdapter $parent): bool
                {
                    return true;
                }

                public function postflight(string $type, InstallerAdapter $parent): bool
                {
                    if ($type !== 'install' && $type !== 'update') {
                        return true;
                    }

                    $this->enable('plugin', 'astroid', 'system');
                    $this->enable('plugin', 'astroidcaptcha', 'captcha');
                    foreach (['mod_astroid_menu', 'mod_astroid_layout', 'mod_astroid_clear_cache'] as $module) {
                        $this->enable('module', $module);
                        $this->assignModuleToAllPages($module);
                    }
                    $this->publishClearCacheModule();
                    $this->removeLegacyFolders();

                    return true;
                }

                private function enable(string $type, string $element, string $folder = ''): void
                {
                    $db    = $this->db;
                    $query = $db->getQuery(true)
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('enabled') . ' = 1')
                        ->where($db->quoteName('type') . ' = :type')
                        ->where($db->quoteName('element') . ' = :element')
                        ->bind(':type', $type)
                        ->bind(':element', $element);
                    if ($folder !== '') {
                        $query->where($db->quoteName('folder') . ' = :folder')
                            ->bind(':folder', $folder);
                    }
                    $db->setQuery($query)->execute();
                }

                /**
                 * The Clear Cache module belongs in the status bar of the administrator.
                 */
                private function publishClearCacheModule(): void
                {
                    $db     = $this->db;
                    $module = 'mod_astroid_clear_cache';
                    $pos    = 'status';
                    $params = '{"layout":"_:default","moduleclass_sfx":"","style":"0","module_tag":"div","bootstrap_size":"0","header_tag":"h3","header_class":""}';
                    $query  = $db->getQuery(true)
                        ->update($db->quoteName('#__modules'))
                        ->set($db->quoteName('published') . ' = 1')
                        ->set($db->quoteName('position') . ' = :position')
                        ->set($db->quoteName('params') . ' = :params')
                        ->where($db->quoteName('module') . ' = :module')
                        ->bind(':position', $pos)
                        ->bind(':params', $params)
                        ->bind(':module', $module);
                    $db->setQuery($query)->execute();
                }

                /**
                 * Show the first instance of a module on all pages, unless it already has an assignment.
                 */
                private function assignModuleToAllPages(string $module): void
                {
                    $db    = $this->db;
                    $query = $db->getQuery(true)
                        ->select($db->quoteName('id'))
                        ->from($db->quoteName('#__modules'))
                        ->where($db->quoteName('module') . ' = :module')
                        ->bind(':module', $module);
                    $id = (int) $db->setQuery($query)->loadResult();
                    if (!$id) {
                        return;
                    }

                    $query = $db->getQuery(true)
                        ->select($db->quoteName('moduleid'))
                        ->from($db->quoteName('#__modules_menu'))
                        ->where($db->quoteName('moduleid') . ' = :id')
                        ->bind(':id', $id, ParameterType::INTEGER);
                    if ($db->setQuery($query)->loadResult()) {
                        return;
                    }

                    $query = $db->getQuery(true)
                        ->insert($db->quoteName('#__modules_menu'))
                        ->columns([$db->quoteName('moduleid'), $db->quoteName('menuid')])
                        ->values(':id, 0')
                        ->bind(':id', $id, ParameterType::INTEGER);
                    $db->setQuery($query)->execute();
                }

                /**
                 * Astroid 3.6 and older kept a copy of its plugins and modules inside the library folder.
                 */
                private function removeLegacyFolders(): void
                {
                    foreach (['plugins', 'modules'] as $folder) {
                        $path = JPATH_LIBRARIES . '/astroid/' . $folder;
                        if (is_dir($path)) {
                            try {
                                \Joomla\Filesystem\Folder::delete($path);
                            } catch (\Exception $e) {
                                // Leftover folders do no harm.
                            }
                        }
                    }
                }
            }
        );
    }
};
