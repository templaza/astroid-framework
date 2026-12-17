<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Builder;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

defined('_JEXEC') or die;

/**
 * Which page of the site the builder shows first.
 *
 * The layout of a style and a sub layout start on the home page. An article layout is only seen
 * on an article, so the builder starts on one that uses it.
 */
class Preview
{
    /**
     * The request of the page to start on, without the builder token: empty for the home page.
     *
     * @return  array<string, int|string>
     */
    public static function query(Target $target): array
    {
        if ($target->type !== 'article_layouts') {
            return [];
        }
        try {
            $article = self::article($target);
        } catch (\Throwable $e) {
            $article = null;
        }

        return $article ? ['option' => 'com_content', 'view' => 'article', 'id' => $article['id'], 'catid' => $article['catid']] : [];
    }

    /**
     * The newest published, public article in a category that shows its articles with the layout.
     * A category picks an article layout in its options; without a choice it uses "default".
     *
     * @return  array{id: int, catid: int}|null
     */
    protected static function article(Target $target): ?array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'params']))
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('extension') . ' = ' . $db->quote('com_content'))
            ->where($db->quoteName('published') . ' = 1');
        $categories = [];
        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $category) {
            $params = \json_decode((string) $category->params, true);
            $choice = is_array($params) && is_string($params['astroid_article_layout'] ?? null)
                ? \json_decode($params['astroid_article_layout'], true)
                : null;
            $layout   = is_array($choice) ? (string) ($choice['layout'] ?? '') : '';
            $template = is_array($choice) ? (string) ($choice['template'] ?? '') : '';
            if (($layout === '' ? 'default' : $layout) === $target->name && ($template === '' || $template === $target->template)) {
                $categories[] = (int) $category->id;
            }
        }
        if (!$categories) {
            return null;
        }
        $now      = Factory::getDate()->toSql();
        $public   = 1;
        $nowStart = $now;
        $nowEnd   = $now;
        $query    = $db->getQuery(true)
            ->select($db->quoteName(['id', 'catid']))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('state') . ' = 1')
            ->where($db->quoteName('access') . ' = :access')
            ->whereIn($db->quoteName('catid'), $categories)
            ->where('(' . $db->quoteName('publish_up') . ' IS NULL OR ' . $db->quoteName('publish_up') . ' <= :start)')
            ->where('(' . $db->quoteName('publish_down') . ' IS NULL OR ' . $db->quoteName('publish_down') . ' >= :end)')
            ->bind(':access', $public, ParameterType::INTEGER)
            ->bind(':start', $nowStart)
            ->bind(':end', $nowEnd)
            ->order($db->quoteName('id') . ' DESC');
        $row = $db->setQuery($query, 0, 1)->loadObject();

        return $row ? ['id' => (int) $row->id, 'catid' => (int) $row->catid] : null;
    }
}
