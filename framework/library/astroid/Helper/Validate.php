<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Helper;

defined('_JEXEC') or die;

/**
 * Validation of request values that end up in a file system path.
 *
 * Every method returns the checked value or throws an exception with code 400.
 */
class Validate
{
    /**
     * Folders below media/templates/site/{template}/params that hold layouts.
     */
    public const LAYOUT_TYPES = ['main_layouts', 'layouts', 'article_layouts'];

    /**
     * Extensions a file may be renamed to in the media manager (the same ones it may be uploaded with).
     */
    public const MEDIA_EXTENSIONS = ['jpeg', 'jpg', 'png', 'gif', 'ico', 'odg', 'xcf', 'bmp', 'tiff', 'webp', 'svg', 'mp4', 'mpeg', 'mpg'];

    /**
     * Name of an installed site template. An empty value is returned as is unless $required is set,
     * so callers can keep falling back to the active template.
     */
    public static function template($value, bool $required = false): string
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            if ($required) {
                throw new \Exception('Template is missing', 400);
            }
            return '';
        }
        if (!preg_match('/^[A-Za-z0-9_\-]+$/', $value) || !is_dir(JPATH_SITE . '/templates/' . $value)) {
            throw new \Exception('Invalid template', 400);
        }
        return $value;
    }

    public static function layoutType($value): string
    {
        if (!is_string($value) || !in_array($value, self::LAYOUT_TYPES, true)) {
            throw new \Exception('Invalid layout type', 400);
        }
        return $value;
    }

    /**
     * File name (without extension) of a layout. An empty value is returned as is unless $required is set.
     */
    public static function layoutName($value, bool $required = false): string
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            if ($required) {
                throw new \Exception('Layout name is missing', 400);
            }
            return '';
        }
        if (strlen($value) > 191 || !preg_match('/^[A-Za-z0-9_\-]+$/', $value)) {
            throw new \Exception('Invalid layout name', 400);
        }
        return $value;
    }

    /**
     * Id of a layout element (section, row, column, widget).
     */
    public static function elementId($value): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        if ($value === '' || strlen($value) > 64 || !preg_match('/^[A-Za-z0-9_\-]+$/', $value)) {
            throw new \Exception('Invalid element id', 400);
        }
        return $value;
    }

    /**
     * A single file or folder name: no path separators, no dot files, no parent references.
     */
    public static function fileName($value): string
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '' || $value === '.' || $value === '..' || $value[0] === '.' || preg_match('#[/\\\\\x00-\x1f]#', $value)) {
            throw new \Exception('Invalid file name', 400);
        }
        return $value;
    }

    /**
     * A relative folder without parent references, e.g. "2026/12". An empty value is allowed.
     */
    public static function relativePath($value): string
    {
        $value = is_string($value) ? trim(str_replace('\\', '/', $value), "/ \t\n\r") : '';
        if ($value === '') {
            return '';
        }
        if (preg_match('/[\x00-\x1f]/', $value)) {
            throw new \Exception('Invalid folder', 400);
        }
        foreach (explode('/', $value) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new \Exception('Invalid folder', 400);
            }
        }
        return $value;
    }

    /**
     * A folder inside one of the given root folders (relative to the site root).
     */
    public static function folderInside($value, array $roots): string
    {
        $value = self::relativePath($value);
        foreach ($roots as $root) {
            $root = trim(str_replace('\\', '/', (string) $root), '/');
            if ($root !== '' && ($value === $root || str_starts_with($value, $root . '/'))) {
                return $value;
            }
        }
        throw new \Exception('Invalid folder', 400);
    }

    /**
     * New name of a media file: a single file name with an extension the media manager accepts.
     */
    public static function mediaFileName($value): string
    {
        $value = self::fileName($value);
        $extension = strtolower(pathinfo($value, PATHINFO_EXTENSION));
        if (!in_array($extension, self::MEDIA_EXTENSIONS, true)) {
            throw new \Exception('Invalid file extension', 400);
        }
        return $value;
    }
}
