<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2024 AstroidFrame.work
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

// no direct access
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Astroid\Helper\Overrides;
use Astroid\Helper\Protect;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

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
                    $this->app->enqueueMessage('Astroid Library has been successful installed.');

                    return true;
                }

                public function update(InstallerAdapter $parent): bool
                {
                    $this->app->enqueueMessage('Astroid Library has been successful updated.');

                    return true;
                }

                public function uninstall(InstallerAdapter $parent): bool
                {
                    $this->app->enqueueMessage('Astroid Library has been successful uninstalled.');

                    return true;
                }

                public function preflight(string $type, InstallerAdapter $parent): bool
                {
                    return true;
                }

                public function postflight(string $type, InstallerAdapter $parent): bool
                {
                    // Plugins and modules are installed by the Astroid package (pkg_astroid).
                    if ($type == "update") {
                        Overrides::fix();
                    }

                    if ($type == "install" || $type == "update") {
                        $this->protectDataFolders();
                    }

                    return true;
                }

                /**
                 * Deny direct web access to the folders Astroid keeps template options and layouts in.
                 */
                private function protectDataFolders(): void
                {
                    if (!class_exists(Protect::class)) {
                        $file = realpath(JPATH_LIBRARIES . '/astroid/framework/library/astroid/Helper/Protect.php');
                        if ($file === false) {
                            return;
                        }
                        require_once $file;
                    }
                    Protect::all();
                }
            }
        );
    }
};