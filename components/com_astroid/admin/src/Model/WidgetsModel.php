<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Joomla\Component\Astroid\Administrator\Model;

use Astroid\Helper;
use Astroid\Helper\Widget;
use Astroid\Layout\Repository;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Table\Extension;
use Joomla\Registry\Registry;

\defined('_JEXEC') or die;

/**
 * The widgets (elements) of the site, and which of them are turned off.
 *
 * Widgets come from Astroid itself, from the enabled plugins of the group "astroid" (Astroid Pro
 * is one) and from the Astroid templates. One that is turned off is not offered when an element
 * is added to a layout; layouts that use it already are not changed.
 */
class WidgetsModel extends DashboardModel
{
    /** @var array|null */
    protected $widgets;

    /**
     * Every widget: type, title, desc, icon, category, source (core, plugin or template),
     * sourceName, required and enabled. Sorted by title.
     */
    public function getWidgets(): array
    {
        if ($this->widgets !== null) {
            return $this->widgets;
        }
        if (!$this->isLibraryLoaded()) {
            return $this->widgets = [];
        }
        Helper::loadLanguage('astroid');

        $found = [];
        $this->scan(JPATH_LIBRARIES . '/astroid/framework/elements', 'core', '', $found);

        $plugins = JPATH_SITE . '/plugins/astroid';
        if (is_dir($plugins)) {
            foreach ((array) scandir($plugins) as $plugin) {
                if ($plugin === '.' || $plugin === '..' || !is_dir($plugins . '/' . $plugin . '/elements') || !PluginHelper::isEnabled('astroid', $plugin)) {
                    continue;
                }
                Helper::loadLanguage($plugin, 'admin');
                Helper::loadLanguage('plg_astroid_' . $plugin, 'admin');
                $this->scan($plugins . '/' . $plugin . '/elements', 'plugin', $plugin, $found);
            }
        }

        foreach (array_keys($this->getTemplates()) as $template) {
            $folder = JPATH_SITE . '/media/templates/site/' . $template . '/astroid/elements';
            if (is_dir($folder)) {
                Helper::loadLanguage('tpl_' . $template);
                Helper::loadLanguage($template);
                $this->scan($folder, 'template', $template, $found);
            }
        }

        $off = Widget::parse((string) $this->params()->get(Widget::OPTION, ''));
        foreach ($found as &$widget) {
            $widget['title']    = Text::_($widget['title']);
            // A description without a text in the language files, or that repeats the title, is left out.
            $desc               = Text::_($widget['desc']);
            $widget['desc']     = ($desc === $widget['desc'] && preg_match('/^[A-Z0-9_]+$/', $desc)) || $desc === $widget['title'] ? '' : $desc;
            $widget['category'] = implode(', ', array_filter(array_map(static function (string $name): string {
                return Text::_(trim($name));
            }, explode(',', $widget['category']))));
            $widget['required'] = in_array($widget['type'], Widget::REQUIRED, true);
            $widget['enabled']  = !in_array($widget['type'], $off, true);
        }
        unset($widget);

        $found = array_values($found);
        usort($found, static function (array $a, array $b): int {
            return strnatcasecmp($a['title'], $b['title']) ?: strcmp($a['type'], $b['type']);
        });

        return $this->widgets = $found;
    }

    /**
     * The rows of the list: the widgets that match the filters.
     *
     * @param string $state   '' for all, 1 for the ones that are on, 0 for the ones that are off
     * @param string $source  '' for all, "core", "plugin:<name>" or "template:<name>"
     */
    public function getItems(string $search = '', string $state = '', string $source = ''): array
    {
        $search = trim($search);

        return array_values(array_filter($this->getWidgets(), static function (array $widget) use ($search, $state, $source): bool {
            if ($state !== '' && $widget['enabled'] !== ($state === '1')) {
                return false;
            }
            if ($source !== '' && $source !== self::sourceKey($widget)) {
                return false;
            }

            return $search === '' || stripos($widget['title'] . ' ' . $widget['desc'] . ' ' . $widget['type'] . ' ' . $widget['category'], $search) !== false;
        }));
    }

    /**
     * Where the widgets come from, for the filter: key and the name to show.
     *
     * @return array<string, string>
     */
    public function getSources(): array
    {
        $sources = [];
        foreach ($this->getWidgets() as $widget) {
            $sources[self::sourceKey($widget)] = self::sourceTitle($widget);
        }

        return $sources;
    }

    public static function sourceKey(array $widget): string
    {
        return $widget['source'] === 'core' ? 'core' : $widget['source'] . ':' . $widget['sourceName'];
    }

    public static function sourceTitle(array $widget): string
    {
        if ($widget['source'] === 'core') {
            return Text::_('COM_ASTROID_WIDGETS_SOURCE_CORE');
        }
        if ($widget['source'] === 'plugin') {
            return $widget['sourceName'] === 'astroidpro' ? Text::_('COM_ASTROID_WIDGETS_SOURCE_PRO') : Text::sprintf('COM_ASTROID_WIDGETS_SOURCE_PLUGIN', $widget['sourceName']);
        }

        return Text::sprintf('COM_ASTROID_WIDGETS_SOURCE_TEMPLATE', $widget['sourceName']);
    }

    /**
     * The layouts that use each widget: the layouts of the template styles, the page layouts, sub
     * layouts and article layouts of every Astroid template, as they are saved.
     *
     * @return array<string, string[]> The titles of the layouts, by the type of the widget
     */
    public function getUsage(): array
    {
        if (!$this->isLibraryLoaded()) {
            return [];
        }
        $use  = [];
        $note = static function ($data, string $title) use (&$use): void {
            if (is_string($data)) {
                $data = \json_decode($data, true);
            }
            if (!is_array($data)) {
                return;
            }
            $stack = [$data];
            while ($stack) {
                $node = array_pop($stack);
                // An element of a column: it has a type and an id, and parameters of its own.
                if (is_string($node['type'] ?? null) && isset($node['id']) && array_key_exists('params', $node)
                    && !in_array($node['type'], ['section', 'row', 'column', 'sublayout'], true)) {
                    $use[$node['type']][$title] = $title;
                }
                foreach ($node as $child) {
                    if (is_array($child)) {
                        $stack[] = $child;
                    }
                }
            }
        };
        foreach ($this->getTemplates() as $template => $info) {
            $many = count($this->getTemplates()) > 1;
            $name = static function (string $title) use ($many, $template): string {
                return $many ? $title . ' (' . $template . ')' : $title;
            };
            try {
                foreach ($info['styles'] as $style) {
                    $file   = JPATH_SITE . '/media/templates/site/' . $template . '/params/' . (int) $style->id . '.json';
                    $params = is_file($file) ? \json_decode((string) file_get_contents($file), true) : null;
                    $layout = is_array($params) ? ($params['layout'] ?? '') : '';
                    if (is_string($layout) && Helper::isJsonString($layout)) {
                        $note($layout, $name(Text::sprintf('COM_ASTROID_LAYOUTS_STYLE_LAYOUT', (string) $style->title)));
                    }
                }
                $repository = Repository::get();
                foreach (['main_layouts', 'layouts', 'article_layouts'] as $type) {
                    foreach ($repository->list($template, $type) as $item) {
                        $found = $repository->find((string) $item['name'], $template, $type);
                        $note($found['data'] ?? null, $name(trim((string) ($found['title'] ?? '')) ?: (string) $item['name']));
                    }
                }
            } catch (\Throwable $e) {
                // A layout that cannot be read is not counted.
            }
        }

        return array_map('array_values', $use);
    }

    /**
     * Turn widgets on or off.
     *
     * @param string[] $types
     *
     * @return int How many widgets changed
     */
    public function setEnabled(array $types, bool $enabled): int
    {
        $known = [];
        foreach ($this->getWidgets() as $widget) {
            $known[$widget['type']] = $widget;
        }
        $table = new Extension($this->getDatabase());
        if (!$table->load(['type' => 'component', 'element' => 'com_astroid'])) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_COMPONENT_NOT_FOUND'), 404);
        }
        $params = new Registry((string) $table->params);
        $off    = array_flip(Widget::parse((string) $params->get(Widget::OPTION, '')));
        $before = $off;
        foreach ($types as $type) {
            $type = (string) $type;
            if (!isset($known[$type])) {
                continue;
            }
            if ($enabled) {
                unset($off[$type]);
            } elseif (!$known[$type]['required']) {
                $off[$type] = true;
            }
        }
        $changed = count(array_diff_key($off, $before)) + count(array_diff_key($before, $off));
        if ($changed === 0) {
            return 0;
        }
        $list = array_keys($off);
        sort($list);
        $params->set(Widget::OPTION, implode(',', $list));
        $table->params = (string) $params;
        if (!$table->store()) {
            throw new \RuntimeException((string) $table->getError(), 500);
        }
        // The options of a component are cached with the list of extensions.
        $this->cleanCache('_system');
        Widget::reset();
        $this->widgets = null;

        return $changed;
    }

    /**
     * The saved options of the component, read from the database: not the cached copy.
     */
    protected function params(): Registry
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_astroid'));

        return new Registry((string) $db->setQuery($query)->loadResult());
    }

    /**
     * Add the widgets of a folder: one folder per widget, with <type>.xml in it. A type that was
     * found before stays as it is: a template or a plugin may replace a widget of Astroid.
     */
    protected function scan(string $folder, string $source, string $name, array &$found): void
    {
        if (!is_dir($folder)) {
            return;
        }
        foreach ((array) scandir($folder) as $type) {
            $file = $folder . '/' . $type . '/' . $type . '.xml';
            if ($type === '.' || $type === '..' || isset($found[$type]) || !preg_match('/^[A-Za-z0-9_-]+$/', (string) $type) || !is_file($file)) {
                continue;
            }
            $xml = @simplexml_load_file($file);
            if ($xml === false) {
                continue;
            }
            $found[$type] = [
                'type'       => (string) $type,
                'title'      => trim((string) $xml->title) ?: (string) $type,
                'desc'       => trim((string) $xml->description),
                'icon'       => trim((string) $xml->icon),
                'category'   => trim((string) $xml->category),
                'source'     => $source,
                'sourceName' => $name,
            ];
        }
    }
}
