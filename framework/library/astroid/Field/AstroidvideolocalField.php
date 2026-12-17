<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */
// Check to ensure this file is included in Joomla!
namespace Astroid\Field;
defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\Language\Text;

/**
 * Lists video files found anywhere below /images (recursively).
 * The stored value is the path relative to /images, e.g. "videos/intro.mp4".
 */
class AstroidvideolocalField extends ListField
{

    protected $type = 'astroidvideolocal';

    protected function getOptions()
    {
        $options = [];
        $root    = JPATH_ROOT . '/images';
        $filter  = '/\.(mov|mpg|mp4|ogv|webm|mts|avi|wmv)$/i';

        $options[] = (object) ['value' => '', 'text' => Text::_('JOPTION_DO_NOT_USE'), 'disable' => false];

        if (is_dir($root)) {
            $files = [];
            try {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS)
                );
                foreach ($iterator as $file) {
                    if ($file->isFile() && preg_match($filter, $file->getFilename())) {
                        $files[] = str_replace('\\', '/', substr($file->getPathname(), \strlen($root) + 1));
                    }
                }
            } catch (\Exception $e) {
                // unreadable directory: fall through with what we have
            }
            natcasesort($files);
            foreach ($files as $path) {
                $options[] = (object) ['value' => $path, 'text' => $path, 'disable' => false];
            }
        }

        return array_merge(parent::getOptions(), $options);
    }
}
