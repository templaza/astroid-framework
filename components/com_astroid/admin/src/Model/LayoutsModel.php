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
    /**
     * Everything the layouts page shows of each Astroid template.
     *
     * @return  array  keyed by template name: styles, main, sub and article
     */
    public function getLayouts(): array
    {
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
        }

        return $result;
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
        $layouts = [];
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
            ];
        }
        usort($layouts, static fn (array $a, array $b): int => strcasecmp($a['title'], $b['title']));

        return $layouts;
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
        }

        return $map;
    }
}
