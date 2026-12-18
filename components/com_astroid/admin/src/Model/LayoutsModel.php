<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Joomla\Component\Astroid\Administrator\Model;

use Astroid\Helper;
use Astroid\Layout\Draft;
use Astroid\Layout\Repository;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Language\Text;

\defined('_JEXEC') or die;

/**
 * The layouts of the Astroid templates, and where each of them is used.
 *
 * A page is laid out by a page layout: the layout a template style holds itself, or a named
 * main layout (multi layouts) that a style or a menu item points at. Sub layouts are parts that
 * page layouts include, article layouts lay out an article.
 */
class LayoutsModel extends DashboardModel
{
    /** @var array|null What getLayouts() found, until a layout is changed */
    protected $layouts;

    /** @var array<string, int> The id of the lock of a checked out layout, by "type/template/name" */
    protected $lockIds = [];

    /**
     * Everything the layouts page shows of each Astroid template.
     *
     * @return  array  keyed by template name: styles, main, sub and article
     */
    public function getLayouts(): array
    {
        if ($this->layouts !== null) {
            return $this->layouts;
        }
        $result = [];
        $locks  = $this->lockMap();
        $menus  = $this->menuLayouts();
        foreach ($this->getTemplates() as $template => $info) {
            $styles = [];
            $users  = [];
            foreach ($info['styles'] as $style) {
                $named    = $this->namedLayout($template, (int) $style->id);
                $styles[] = [
                    'id'     => (int) $style->id,
                    'title'  => (string) $style->title,
                    'home'   => (string) $style->home !== '0',
                    'layout' => $named,
                    'lock'   => $locks['style/' . $template . '/' . (int) $style->id] ?? '',
                ];
                if ($named !== '') {
                    $users[$named][] = (string) $style->title;
                }
            }
            $result[$template] = [
                'styles'  => $styles,
                'main'    => $this->listOf($template, 'main_layouts', $locks),
                'sub'     => $this->listOf($template, 'layouts', $locks),
                'article' => $this->listOf($template, 'article_layouts', $locks),
            ];
            foreach ($result[$template]['main'] as &$layout) {
                $layout['styles'] = $users[$layout['name']] ?? [];
                $layout['menus']  = $menus[$layout['name']] ?? [];
            }
            unset($layout);
            $inside = $this->subLayoutUse($template, $info['styles']);
            foreach ($result[$template]['sub'] as &$layout) {
                $layout['layouts'] = $inside[$layout['name']] ?? [];
            }
            unset($layout);
        }

        return $this->layouts = $result;
    }

    /**
     * The rows of a list of layouts: every layout of one type, of all templates or of one.
     *
     * The list of page layouts starts, per template, with the layouts the styles hold themselves.
     * Each row has kind (style or layout), template, name (the id of the style for kind style),
     * title, desc, lock, saved, home, style (a style of the template, for the preview) and used:
     * the lines that say what uses the layout, empty when nothing does.
     */
    public function getItems(string $type, string $template = '', string $search = ''): array
    {
        $key   = ['main_layouts' => 'main', 'layouts' => 'sub', 'article_layouts' => 'article'][$type] ?? 'main';
        $items = [];
        foreach ($this->getLayouts() as $name => $data) {
            if ($template !== '' && $template !== $name) {
                continue;
            }
            $first = (int) ($data['styles'][0]['id'] ?? 0);
            if ($key === 'main') {
                foreach ($data['styles'] as $style) {
                    $items[] = [
                        'kind' => 'style', 'template' => $name, 'name' => (string) $style['id'], 'style' => (int) $style['id'],
                        'title' => Text::sprintf('COM_ASTROID_LAYOUTS_STYLE_LAYOUT', $style['title']), 'desc' => '',
                        'lock' => $style['lock'], 'saved' => false, 'home' => $style['home'], 'named' => $style['layout'],
                        'lockId' => $this->lockIds['style/' . $name . '/' . $style['id']] ?? 0,
                        'modified' => $this->fileTime(JPATH_SITE . '/media/templates/site/' . $name . '/params/' . (int) $style['id'] . '.json'),
                        'used' => [$style['layout'] === '' ? Text::_('COM_ASTROID_LAYOUTS_STYLE_OWN') : Text::sprintf('COM_ASTROID_LAYOUTS_STYLE_NAMED', $style['layout'])],
                    ];
                }
            }
            foreach ($data[$key] as $layout) {
                $used = [];
                if (!empty($layout['styles'])) {
                    $used[] = Text::sprintf('COM_ASTROID_LAYOUTS_USED_STYLES', implode(', ', $layout['styles']));
                }
                if (!empty($layout['menus'])) {
                    $used[] = Text::sprintf('COM_ASTROID_LAYOUTS_USED_MENUS', implode(', ', $layout['menus']));
                }
                if (!empty($layout['layouts'])) {
                    $used[] = Text::sprintf('COM_ASTROID_LAYOUTS_USED_IN', implode(', ', $layout['layouts']));
                }
                $items[] = [
                    'kind' => 'layout', 'template' => $name, 'name' => $layout['name'], 'style' => $first,
                    'title' => $layout['title'], 'desc' => $layout['desc'], 'lock' => $layout['lock'],
                    'saved' => $layout['saved'], 'home' => false, 'named' => '', 'used' => $used,
                    'lockId' => $this->lockIds[$type . '/' . $name . '/' . $layout['name']] ?? 0,
                    'modified' => $layout['modified'],
                ];
            }
        }
        $search = trim($search);
        if ($search !== '') {
            $items = array_values(array_filter($items, static function (array $item) use ($search): bool {
                return stripos($item['title'] . ' ' . $item['desc'] . ' ' . $item['name'], $search) !== false;
            }));
        }

        return $items;
    }

    /**
     * The numbers the dashboard shows: templates, styles, layouts of each type and layouts that
     * are being edited.
     */
    public function getStats(): array
    {
        $stats = ['templates' => 0, 'styles' => 0, 'main_layouts' => 0, 'layouts' => 0, 'article_layouts' => 0, 'editing' => 0];
        foreach ($this->getLayouts() as $data) {
            $stats['templates']++;
            $stats['styles']          += count($data['styles']);
            $stats['main_layouts']    += count($data['main']);
            $stats['layouts']         += count($data['sub']);
            $stats['article_layouts'] += count($data['article']);
        }
        $stats['editing'] = count($this->getLocks());

        return $stats;
    }

    /**
     * The layouts of one type: name, title, desc and the editor who has it checked out.
     */
    protected function listOf(string $template, string $type, array $locks): array
    {
        try {
            $list = Repository::get()->list($template, $type);
        } catch (\Throwable $e) {
            return [];
        }
        $layouts  = [];
        $modified = $this->modifiedMap($template, $type);
        foreach ($list as $layout) {
            $name = (string) ($layout['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $layouts[] = [
                'name'  => $name,
                'title' => trim((string) ($layout['title'] ?? '')) ?: $name,
                'desc'  => (string) ($layout['desc'] ?? ''),
                'lock'  => $locks[$type . '/' . $template . '/' . $name] ?? '',
                // A layout the template ships can be copied, but not changed or deleted here.
                'saved' => Repository::get()->exists($name, $template, $type),
                // When it was saved last: from the database, else from its file.
                'modified' => $modified[$name]
                    ?? $this->fileTime(JPATH_SITE . '/media/templates/site/' . $template . '/params/' . $type . '/' . $name . '.json')
                    ?: $this->fileTime(JPATH_SITE . '/media/templates/site/' . $template . '/astroid/' . $type . '/' . $name . '.json'),
            ];
        }
        usort($layouts, static fn (array $a, array $b): int => strcasecmp($a['title'], $b['title']));

        return $layouts;
    }

    /**
     * When each layout of a type in the database was saved last: name => date (UTC, SQL format).
     */
    protected function modifiedMap(string $template, string $type): array
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName(['name', 'modified']))
            ->from($db->quoteName('#__astroid_layouts'))
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('template') . ' = :template')
            ->bind(':type', $type)
            ->bind(':template', $template);
        try {
            return $db->setQuery($query)->loadAssocList('name', 'modified') ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * When a file was changed last (UTC, SQL format), or '' when it does not exist.
     */
    protected function fileTime(string $file): string
    {
        $time = is_file($file) ? @filemtime($file) : false;

        return $time ? gmdate('Y-m-d H:i:s', $time) : '';
    }

    /**
     * Release the lock of a checked out layout; its working copy is kept. Returns the number of
     * locks released.
     */
    public function checkin(int $lockId): int
    {
        return $lockId > 0 ? (new Draft())->release([$lockId]) : 0;
    }

    /**
     * The name of the main layout a style points at, or '' when the style holds its own layout.
     */
    protected function namedLayout(string $template, int $styleId): string
    {
        $file = JPATH_SITE . '/media/templates/site/' . $template . '/params/' . $styleId . '.json';
        if (!is_file($file)) {
            return '';
        }
        $params = \json_decode((string) file_get_contents($file), true);
        $layout = is_array($params) ? ($params['layout'] ?? '') : '';

        return is_string($layout) && $layout !== '' && !Helper::isJsonString($layout) ? $layout : '';
    }

    /**
     * The published site menu items that choose a main layout, by the name of that layout.
     *
     * @return  array<string, string[]>  titles of the menu items
     */
    protected function menuLayouts(): array
    {
        $db    = $this->getDatabase();
        $like  = '%"astroidlayout"%';
        $query = $db->getQuery(true)
            ->select($db->quoteName(['title', 'params']))
            ->from($db->quoteName('#__menu'))
            ->where($db->quoteName('client_id') . ' = 0')
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('params') . ' LIKE :needle')
            ->bind(':needle', $like)
            ->order($db->quoteName('lft'));
        $menus = [];
        try {
            $items = $db->setQuery($query)->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        foreach ($items as $item) {
            $params = \json_decode((string) $item->params, true);
            $layout = is_array($params) && is_string($params['astroidlayout'] ?? null) ? $params['astroidlayout'] : '';
            if ($layout !== '') {
                $menus[$layout][] = (string) $item->title;
            }
        }

        return $menus;
    }

    /**
     * Who edits which layout: "type/template/name" => name of the editor.
     */
    protected function lockMap(): array
    {
        $map = [];
        try {
            $locks = (new Draft())->locks();
        } catch (\Throwable $e) {
            return [];
        }
        foreach ($locks as $lock) {
            $map[$lock->type . '/' . $lock->template . '/' . $lock->name] = (string) ($lock->editor ?: '#' . (int) $lock->checked_out);
            $this->lockIds[$lock->type . '/' . $lock->template . '/' . $lock->name] = (int) $lock->id;
        }

        return $map;
    }

    /**
     * The layouts that include each sub layout: name of the sub layout => titles of the layouts.
     *
     * @param   object[]  $styles  The styles of the template
     *
     * @return  array<string, string[]>
     */
    protected function subLayoutUse(string $template, array $styles): array
    {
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
                if (($node['type'] ?? '') === 'sublayout' && is_array($node['params'] ?? null)) {
                    foreach ($node['params'] as $param) {
                        if (is_array($param) && ($param['name'] ?? '') === 'source' && is_string($param['value'] ?? null) && $param['value'] !== '') {
                            $use[$param['value']][$title] = $title;
                        }
                    }
                }
                foreach ($node as $child) {
                    if (is_array($child)) {
                        $stack[] = $child;
                    }
                }
            }
        };
        try {
            foreach ($styles as $style) {
                $file   = JPATH_SITE . '/media/templates/site/' . $template . '/params/' . (int) $style->id . '.json';
                $params = is_file($file) ? \json_decode((string) file_get_contents($file), true) : null;
                $layout = is_array($params) ? ($params['layout'] ?? '') : '';
                if (is_string($layout) && Helper::isJsonString($layout)) {
                    $note($layout, Text::sprintf('COM_ASTROID_LAYOUTS_STYLE_LAYOUT', (string) $style->title));
                }
            }
            $repository = Repository::get();
            foreach (['main_layouts', 'layouts', 'article_layouts'] as $type) {
                foreach ($repository->list($template, $type) as $item) {
                    $found = $repository->find((string) $item['name'], $template, $type);
                    $note($found['data'] ?? null, trim((string) ($found['title'] ?? '')) ?: (string) $item['name']);
                }
            }
        } catch (\Throwable $e) {
            return [];
        }

        return array_map('array_values', $use);
    }

    /**
     * Create a layout to start from and return its name.
     *
     * A page layout starts with the component, so the page shows its content; a sub layout with
     * one empty section; an article layout with a copy of the default article layout.
     */
    public function create(string $template, string $type, string $title, string $desc): string
    {
        $title = $this->title($title);
        if ($type === 'article_layouts') {
            $default = Repository::get()->find('', $template, $type);
            $data    = $default['data'] ?? null;
            if (is_string($data)) {
                $data = \json_decode($data, true);
            }
        }
        if (empty($data['sections']) || !is_array($data['sections'])) {
            $column = ['id' => $this->id(), 'type' => 'column', 'size' => ['xxl' => 12, 'xl' => 12, 'lg' => 12, 'md' => 12, 'sm' => 12, 'xs' => 12], 'elements' => []];
            if ($type === 'main_layouts') {
                $column['elements'][] = ['id' => $this->id(), 'type' => 'component', 'state' => 1, 'params' => [['name' => 'title', 'value' => 'Component Area']]];
            }
            $data = [
                'sections' => [[
                    'id'     => $this->id(),
                    'type'   => 'section',
                    'rows'   => [['id' => $this->id(), 'type' => 'row', 'cols' => [$column]]],
                    'params' => [['name' => 'title', 'value' => 'Astroid Section']],
                ]],
            ];
        }
        if (empty($data['devices'])) {
            $data['devices'] = [
                ['code' => 'lg', 'icon' => 'fa-solid fa-computer', 'title' => 'Large Device'],
                ['code' => 'md', 'icon' => 'fa-solid fa-laptop', 'title' => 'Medium Device'],
                ['code' => 'sm', 'icon' => 'fa-solid fa-tablet-screen-button', 'title' => 'On Tablet'],
                ['code' => 'xs', 'icon' => 'fa-solid fa-mobile-screen', 'title' => 'On Mobile'],
            ];
        }
        $name = $this->name($title);
        $this->layouts = null;
        Repository::get()->save($name, $template, $type, ['title' => $title, 'desc' => trim($desc), 'thumbnail' => '', 'name' => $name, 'data' => $data]);

        return $name;
    }

    /**
     * Copy a layout under a new name and return that name.
     */
    public function duplicate(string $template, string $type, string $name, string $title = ''): string
    {
        $layout = $this->existing($template, $type, $name);
        $title  = trim($title) !== '' ? $this->title($title) : Text::sprintf('COM_ASTROID_LAYOUTS_COPY_OF', trim((string) ($layout['title'] ?? '')) ?: $name);
        $copy   = $this->name($title);
        $this->layouts = null;
        Repository::get()->save($copy, $template, $type, [
            'title'     => $title,
            'desc'      => (string) ($layout['desc'] ?? ''),
            'thumbnail' => '',
            'name'      => $copy,
            'data'      => is_string($layout['data']) ? \json_decode($layout['data'], true) : $layout['data'],
        ]);

        return $copy;
    }

    /**
     * Change the title and the description of a layout. Its name, which styles, menu items and
     * Sub Layout elements refer to, stays.
     */
    public function rename(string $template, string $type, string $name, string $title, string $desc): void
    {
        $layout = $this->existing($template, $type, $name, true);
        Draft::assertEditable($name, $template, $type);
        $layout['title']     = $this->title($title);
        $layout['desc']      = trim($desc);
        $layout['thumbnail'] = basename(str_replace('\\', '/', (string) ($layout['thumbnail'] ?? '')));
        $layout['name']      = $name;
        $this->layouts = null;
        Repository::get()->save($name, $template, $type, $layout);
    }

    /**
     * Delete a layout that nothing uses and nobody else edits.
     */
    public function remove(string $template, string $type, string $name): void
    {
        $this->existing($template, $type, $name, true);
        Draft::assertEditable($name, $template, $type);
        $all = $this->getLayouts()[$template] ?? [];
        foreach ($all[['main_layouts' => 'main', 'layouts' => 'sub', 'article_layouts' => 'article'][$type]] ?? [] as $layout) {
            if ($layout['name'] === $name && (!empty($layout['styles']) || !empty($layout['menus']) || !empty($layout['layouts']))) {
                throw new \Exception(Text::_('COM_ASTROID_LAYOUTS_DELETE_USED'), 409);
            }
        }
        Repository::get()->delete([$name], $template, $type);
        $this->layouts = null;
        Draft::forget([$name], $template, $type);
    }

    /**
     * The title a layout was given, or its name when it has none or does not exist.
     */
    public function titleOf(string $template, string $type, string $name): string
    {
        try {
            $layout = Repository::get()->find($name, $template, $type);
        } catch (\Throwable $e) {
            $layout = [];
        }

        return trim((string) ($layout['title'] ?? '')) ?: $name;
    }

    /**
     * A layout that exists; with $saved only one the user saved, not one the template ships.
     */
    protected function existing(string $template, string $type, string $name, bool $saved = false): array
    {
        $layout = Repository::get()->find($name, $template, $type);
        if (!$layout || !isset($layout['data'])) {
            throw new \Exception(Text::_('COM_ASTROID_LAYOUTS_NOT_FOUND'), 404);
        }
        if ($saved && !Repository::get()->exists($name, $template, $type)) {
            throw new \Exception(Text::_('COM_ASTROID_LAYOUTS_SHIPPED'), 409);
        }

        return $layout;
    }

    protected function title(string $title): string
    {
        $title = trim(strip_tags($title));
        if ($title === '') {
            throw new \Exception(Text::_('COM_ASTROID_LAYOUTS_TITLE_MISSING'), 400);
        }

        return function_exists('mb_substr') ? mb_substr($title, 0, 150) : substr($title, 0, 150);
    }

    /**
     * A new layout name, made the way Template Options makes it: the title and a unique part.
     */
    protected function name(string $title): string
    {
        $base = preg_replace('/[^A-Za-z0-9_\-]/', '', OutputFilter::stringURLSafe($title));

        return uniqid(substr($base !== '' ? $base : 'layout', 0, 100) . '-');
    }

    protected function id(): string
    {
        return (string) random_int(1000000000000, 9999999999999);
    }
}
