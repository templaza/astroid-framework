<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Helper;

use Astroid\Helper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

defined('_JEXEC') or die;

/**
 * The pages a link field (astroidlink) can pick from: menu items, articles, categories and what
 * plugins add. A picked page is stored as its address without SEF (index.php?…), which Joomla
 * turns into the address of the page when it shows the link.
 *
 * Plugins of the groups "astroid" and "system" can add their own pages:
 * - onAstroidLinkSources(&$sources): add ['name' => 'shop', 'label' => 'Product', 'icon' => 'fa-solid fa-cart-shopping']
 * - onAstroidLinkItems($source, $search, $offset, $limit, &$result): for their own source, set
 *   $result to ['items' => [['title' => '', 'link' => 'index.php?…', 'note' => '']], 'more' => bool]
 * - onAstroidLinkTitle($link, $query, &$title): for their own links, set $title to
 *   ['title' => 'Blue shirt', 'label' => 'Product']
 */
class Link
{
    /** How many pages one request returns. */
    public const LIMIT = 30;

    /** The sources of the framework and the Font Awesome icon of each. */
    protected const SOURCES = [
        'menu'     => 'fa-solid fa-bars',
        'article'  => 'fa-regular fa-file-lines',
        'category' => 'fa-regular fa-folder',
    ];

    /**
     * @param  string[]  $only  The names of the sources a field asks for; all of them when empty
     * @return array  [['name' => string, 'label' => string, 'icon' => string], …]
     */
    public static function sources(array $only = []): array
    {
        $sources = [];
        foreach (self::SOURCES as $name => $icon) {
            $sources[$name] = ['name' => $name, 'label' => Text::_('ASTROID_LINK_SOURCE_' . strtoupper($name)), 'icon' => $icon];
        }
        $more = [];
        self::trigger('onAstroidLinkSources', ['sources' => &$more]);
        foreach (is_array($more) ? $more : [] as $source) {
            $name  = is_array($source) && is_string($source['name'] ?? null) ? $source['name'] : '';
            $label = is_array($source) ? self::plain($source['label'] ?? '', 40) : '';
            $icon  = is_array($source) && is_string($source['icon'] ?? null) && preg_match('/^[a-z0-9 -]{1,60}$/', $source['icon']) ? $source['icon'] : 'fa-solid fa-link';
            if (preg_match('/^[a-z][a-z0-9_]{0,30}$/', $name) && $label !== '' && !isset($sources[$name]) && count($sources) < 12) {
                $sources[$name] = ['name' => $name, 'label' => $label, 'icon' => $icon];
            }
        }
        $only = array_filter(array_map('trim', $only), 'strlen');
        if ($only) {
            $sources = array_intersect_key($sources, array_flip($only));
        }

        return array_values($sources);
    }

    /**
     * @return array  ['items' => [['title', 'link', 'note', 'group', 'level'], …], 'more' => bool]
     *                An item with an empty link cannot be picked: a heading or a separator of a menu.
     */
    public static function items(string $source, string $search = '', int $offset = 0): array
    {
        $search = mb_substr(trim($search), 0, 100);
        $offset = max(0, $offset);
        switch ($source) {
            case 'menu':
                $rows = self::menuItems($search, $offset);
                break;
            case 'article':
                $rows = self::articles($search, $offset);
                break;
            case 'category':
                $rows = self::categories($search, $offset);
                break;
            default:
                if (!in_array($source, array_column(self::sources(), 'name'), true)) {
                    throw new \Exception('Bad Request', 400);
                }
                $result = null;
                self::trigger('onAstroidLinkItems', ['source' => $source, 'search' => $search, 'offset' => $offset, 'limit' => self::LIMIT, 'result' => &$result]);
                $rows = [];
                foreach (is_array($result) && is_array($result['items'] ?? null) ? $result['items'] : [] as $row) {
                    if (is_array($row) && count($rows) < self::LIMIT) {
                        $rows[] = $row;
                    }
                }

                return ['items' => array_map([self::class, 'item'], $rows), 'more' => !empty($result['more'])];
        }
        $more = count($rows) > self::LIMIT;

        return ['items' => array_map([self::class, 'item'], array_slice($rows, 0, self::LIMIT)), 'more' => $more];
    }

    /**
     * The page a stored link opens, to show its title next to the address.
     *
     * @return array|null  ['title' => string, 'label' => string], or null when the link is not a page that is known
     */
    public static function describe(string $link): ?array
    {
        $link = html_entity_decode(trim($link), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (!preg_match('/^index\.php\?([^#]+)/', $link, $match)) {
            return null;
        }
        parse_str($match[1], $query);
        $option = is_string($query['option'] ?? null) ? $query['option'] : '';
        $view   = is_string($query['view'] ?? null) ? $query['view'] : '';
        $id     = is_scalar($query['id'] ?? null) ? (int) $query['id'] : 0;
        $itemId = is_scalar($query['Itemid'] ?? null) ? (int) $query['Itemid'] : 0;
        $db     = Factory::getContainer()->get(DatabaseInterface::class);

        if ($option === 'com_content' && $view === 'article' && $id > 0) {
            $title = self::value($db, '#__content', $id);

            return $title === null ? null : ['title' => $title, 'label' => Text::_('ASTROID_LINK_SOURCE_ARTICLE')];
        }
        if ($option === 'com_content' && $view === 'category' && $id > 0) {
            $title = self::value($db, '#__categories', $id);

            return $title === null ? null : ['title' => $title, 'label' => Text::_('ASTROID_LINK_SOURCE_CATEGORY')];
        }
        if ($option !== '') {
            $title = null;
            self::trigger('onAstroidLinkTitle', ['link' => $link, 'query' => $query, 'title' => &$title]);
            if (is_array($title) && self::plain($title['title'] ?? '', 200) !== '') {
                return ['title' => self::plain($title['title'], 200), 'label' => self::plain($title['label'] ?? '', 40)];
            }
        }
        // A link that is only a menu item. With a component in it, the menu item says where the
        // page is shown, not which page it is.
        if ($itemId > 0 && $option === '') {
            $title = self::value($db, '#__menu', $itemId);

            return $title === null ? null : ['title' => $title, 'label' => Text::_('ASTROID_LINK_SOURCE_MENU')];
        }

        return null;
    }

    protected static function menuItems(string $search, int $offset): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.id', 'a.title', 'a.level', 'a.type', 'a.link', 'a.language', 'a.params']))
            ->select($db->quoteName('t.title', 'menu'))
            ->from($db->quoteName('#__menu', 'a'))
            ->join('INNER', $db->quoteName('#__menu_types', 't'), $db->quoteName('t.menutype') . ' = ' . $db->quoteName('a.menutype'))
            ->where($db->quoteName('a.client_id') . ' = 0')
            ->where($db->quoteName('a.published') . ' = 1')
            ->where($db->quoteName('a.parent_id') . ' > 0')
            ->order($db->quoteName(['t.title', 'a.menutype', 'a.lft']));
        self::search($db, $query, $search, 'a.title');
        $query->setLimit(self::LIMIT + 1, $offset);

        $rows = [];
        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $link = 'index.php?Itemid=' . (int) $row->id;
            if ($row->type === 'url') {
                // An address typed into the menu item: another site, or an anchor of the page.
                $link = (string) $row->link;
            } elseif ($row->type === 'alias') {
                $target = (int) (new Registry((string) $row->params))->get('aliasoptions', 0);
                $link   = $target > 0 ? 'index.php?Itemid=' . $target : '';
            } elseif ($row->type !== 'component') {
                $link = '';
            }
            $rows[] = [
                'title' => $row->title,
                'link'  => $link,
                'note'  => self::language($row->language),
                'group' => $row->menu,
                'level' => $search === '' ? (int) $row->level - 1 : 0,
            ];
        }

        return $rows;
    }

    protected static function articles(string $search, int $offset): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.id', 'a.title', 'a.catid', 'a.language']))
            ->select($db->quoteName('c.title', 'category'))
            ->from($db->quoteName('#__content', 'a'))
            ->join('LEFT', $db->quoteName('#__categories', 'c'), $db->quoteName('c.id') . ' = ' . $db->quoteName('a.catid'))
            ->where($db->quoteName('a.state') . ' = 1');
        self::search($db, $query, $search, 'a.title', 'a.id');
        // What was written last is what is linked most often.
        $query->order($search === '' ? [$db->quoteName('a.modified') . ' DESC', $db->quoteName('a.id') . ' DESC'] : [$db->quoteName('a.title') . ' ASC', $db->quoteName('a.id') . ' ASC']);
        $query->setLimit(self::LIMIT + 1, $offset);

        $rows = [];
        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $rows[] = [
                'title' => $row->title,
                'link'  => RouteHelper::getArticleRoute((int) $row->id, (int) $row->catid, $row->language),
                'note'  => implode(' · ', array_filter([(string) $row->category, self::language($row->language)], 'strlen')),
            ];
        }

        return $rows;
    }

    protected static function categories(string $search, int $offset): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.id', 'a.title', 'a.level', 'a.language']))
            ->from($db->quoteName('#__categories', 'a'))
            ->where($db->quoteName('a.extension') . ' = ' . $db->quote('com_content'))
            ->where($db->quoteName('a.published') . ' = 1')
            ->order($db->quoteName('a.lft'));
        self::search($db, $query, $search, 'a.title', 'a.id');
        $query->setLimit(self::LIMIT + 1, $offset);

        $rows = [];
        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $rows[] = [
                'title' => $row->title,
                'link'  => RouteHelper::getCategoryRoute((int) $row->id, $row->language),
                'note'  => self::language($row->language),
                'level' => $search === '' ? (int) $row->level - 1 : 0,
            ];
        }

        return $rows;
    }

    /** Titles that hold the words typed, or the page with the id typed. */
    protected static function search(DatabaseInterface $db, $query, string $search, string $title, string $id = ''): void
    {
        if ($search === '') {
            return;
        }
        $like = '%' . str_replace(' ', '%', $db->escape($search, true)) . '%';
        if ($id !== '' && ctype_digit($search)) {
            $number = (int) $search;
            $query->where('(' . $db->quoteName($title) . ' LIKE :linksearch OR ' . $db->quoteName($id) . ' = :linkid)')
                ->bind(':linkid', $number, ParameterType::INTEGER);
        } else {
            $query->where($db->quoteName($title) . ' LIKE :linksearch');
        }
        $query->bind(':linksearch', $like);
    }

    protected static function value(DatabaseInterface $db, string $table, int $id): ?string
    {
        $query = $db->getQuery(true)
            ->select($db->quoteName('title'))
            ->from($db->quoteName($table))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $title = $db->setQuery($query)->loadResult();

        return is_string($title) && $title !== '' ? $title : null;
    }

    /** The language of a page, on a site with more than one language. */
    protected static function language($language): string
    {
        $language = (string) $language;

        return $language !== '' && $language !== '*' && Multilanguage::isEnabled() ? $language : '';
    }

    protected static function item(array $row): array
    {
        $link = is_string($row['link'] ?? null) ? trim($row['link']) : '';

        return [
            'title' => self::plain($row['title'] ?? '', 200),
            'link'  => mb_substr($link, 0, 2000),
            'note'  => self::plain($row['note'] ?? '', 120),
            'group' => self::plain($row['group'] ?? '', 120),
            'level' => max(0, min(8, (int) ($row['level'] ?? 0))),
        ];
    }

    protected static function plain($value, int $limit): string
    {
        // Titles are shown as text, never as HTML.
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', is_scalar($value) ? (string) $value : '')), 0, $limit);
    }

    protected static function trigger(string $name, array $arguments): void
    {
        try {
            PluginHelper::importPlugin('astroid');
            Helper::triggerEvent($name, $arguments);
        } catch (\Throwable $e) {
            // A plugin that fails does not take the link field with it.
        }
    }
}
