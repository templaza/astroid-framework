<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Layout;

defined('_JEXEC') or die;

/**
 * Storage of everything the Layout Builder produces: layouts of a template (main layouts,
 * sub layouts, article layouts), layouts of the Astroid Layout module and the widget data
 * an article overrides in its article layout.
 *
 * A layout is identified by its type, the template it belongs to and its name.
 * The layout itself is an array with the keys title, desc, thumbnail, name and data.
 */
interface LayoutRepositoryInterface
{
    /**
     * Get one layout. An empty name asks for the default layout of the type, which only
     * article layouts have. Returns an empty array when there is no such layout.
     */
    public function find(string $name, string $template, string $type): array;

    /**
     * List the layouts of a type: title, desc, thumbnail (url) and name of each.
     */
    public function list(string $template, string $type): array;

    /**
     * Whether a layout saved by the user exists (layouts shipped with the template do not count).
     */
    public function exists(string $name, string $template, string $type): bool;

    /**
     * Create or replace a layout.
     */
    public function save(string $name, string $template, string $type, array $layout): void;

    /**
     * Give a layout saved by the user another name.
     */
    public function rename(string $name, string $newName, string $template, string $type): void;

    /**
     * Delete layouts by name, together with their thumbnails.
     */
    public function delete(array $names, string $template, string $type): bool;

    /**
     * Copy the layouts saved by the user to the presets the template ships (the astroid folder).
     */
    public function copyToPresets(string $template, string $type): bool;

    /**
     * Get the layout of an Astroid Layout module. Returns ['sections' => []] when it has none.
     */
    public function findModuleLayout($moduleId): array;

    /**
     * Save the layout (a JSON string) of an Astroid Layout module.
     */
    public function saveModuleLayout($moduleId, string $json): void;

    /**
     * Get the data an item (an article) stores for one widget of its layout, or null.
     */
    public function findContentData(string $template, $itemId, string $elementId): ?array;

    /**
     * Save the data (a JSON string) an item stores for one widget of its layout.
     */
    public function saveContentData(string $template, $itemId, string $elementId, string $json): void;

    /**
     * Delete the data an item stores for one widget of its layout.
     */
    public function deleteContentData(string $template, $itemId, string $elementId): void;

    /**
     * Delete all widget data of an item, in every template.
     */
    public function deleteContentDataOfItem($itemId): void;
}
