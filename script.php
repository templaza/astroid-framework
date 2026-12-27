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
                    // No message: Joomla also calls this when it updates the library.
                    return true;
                }

                public function preflight(string $type, InstallerAdapter $parent): bool
                {
                    return true;
                }

                public function postflight(string $type, InstallerAdapter $parent): bool
                {
                    // Plugins and modules are installed by the Astroid package (pkg_astroid).
                    // Joomla also calls this for the old version, which it uninstalls during an update.
                    if ($type !== "install" && $type !== "update") {
                        return true;
                    }

                    $this->loadLibrary();
                    if ($type == "update") {
                        Overrides::fix();
                    }
                    $this->protectDataFolders();

                    return true;
                }

                /**
                 * Make the classes of the library that was just installed available.
                 *
                 * The system plugin registers the autoloader, but not in this request when it is disabled
                 * or when the library files were missing. A loader that is registered may also remember a
                 * class as missing from the moment the old files were gone.
                 */
                private function loadLibrary(): void
                {
                    $library  = JPATH_LIBRARIES . '/astroid/framework/library';
                    $autoload = realpath($library . '/vendor/autoload.php');
                    if ($autoload !== false) {
                        require_once $autoload;
                    }

                    spl_autoload_register(static function (string $class) use ($library): void {
                        if (strncmp($class, 'Astroid\\', 8) === 0) {
                            $file = $library . '/astroid/' . str_replace('\\', '/', substr($class, 8)) . '.php';
                            if (is_file($file)) {
                                require_once $file;
                            }
                        }
                    });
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