<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Helper;

use Astroid\Component\Article;
use Astroid\Helper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Router\Route;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Registry\Registry;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Event\Content;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Access\Access;

defined('_JEXEC') or die;

class DynamicContent {
    public string $source;
    public int $start;
    public int $quantity;
    public array $conditions;
    public string $order;
    public string $order_dir;
    public mixed $dynamic_content;
    public Registry $options;
    private object $_db;
    private object $_app;
    private mixed $_article;
    private array $_special = [];
    private array $_dates = [];

    public function __construct($source = '', $start = 1, $quantity = 10, $conditions = [], $order = '', $order_dir = '', $dynamic_content = null, $options = '') {
        $this->source = $source;
        $this->start = (int) $start;
        $this->quantity = (int) $quantity;
        $this->conditions = $conditions;
        $this->order = $order;
        $this->order_dir = $order_dir;
        $this->dynamic_content = $dynamic_content;
        $this->options = new Registry();
        if (is_string($options)) {
            $this->options->loadString($options);
        } elseif (is_array($options)) {
            $this->options->loadArray($options);
        }
        $this->_db = Factory::getContainer()->get(DatabaseInterface::class);
        $this->_app = Factory::getApplication();
        Helper::loadLanguage('com_content');
    }

    /**
     * A date of the database as a date field of a widget stores it: in the time zone of the site, without a text around it.
     */
    public static function date($value): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        if ($value === '' || str_starts_with($value, '0000')) {
            return '';
        }
        try {
            return HTMLHelper::_('date', $value, 'Y-m-d H:i:s');
        } catch (\Exception $e) {
            return '';
        }
    }

    /**
     * Whether a setting of a widget or an item gets its value from a field.
     */
    public static function isMapped(Registry $params, string $name): bool
    {
        $settings = Helper::isPro() ? $params->get('dynamic_content_settings') : null;
        if (is_array($settings)) {
            // The params of an item that SubForm filled from a source: Registry::merge() made
            // arrays of the objects.
            $settings = json_decode((string) json_encode($settings));
        }
        return is_object($settings) && isset($settings->source, $settings->dynamic_content->{$name}->value) && $settings->source !== 'none';
    }

    public function getContent() {
        if (empty($this->source) || empty($this->dynamic_content) || $this->source === 'none' || (is_object($this->dynamic_content) && empty(get_object_vars($this->dynamic_content)))) {
            return [];
        }
        $sources = Constants::DynamicSourceFields();
        if (!isset($sources[$this->source]) || empty($sources[$this->source]['fields'])) {
            return [];
        }

        $query = $this->_db->getQuery(true);
        $query->from($this->_db->quoteName('#__' . $this->source, $this->source));
        $joins = [];
        $hasSelect = false;

        if (!empty(Constants::DynamicSourceFields()[$this->source]['depends'])) {
            foreach (Constants::DynamicSourceFields()[$this->source]['depends'] as $depend) {
                $joins[] = $depend;
            }
        }
        foreach ($this->dynamic_content as $key => $value) {
            // Only fields defined in Constants::DynamicSourceFields() can be selected.
            if (!is_object($value) || !isset($value->value, $value->category->value) || !$this->isAllowedField($value->category->value, $value->value) || !preg_match('/^[A-Za-z0-9_\-]+$/', (string) $key)) {
                continue;
            }
            $query->select($this->buildSelect($value, (string) $key));
            // The date fields of a widget ask for a date they can read, not for the text for a visitor.
            if (($value->as ?? '') === 'date') {
                $this->_dates[(string) $key] = true;
            }
            $hasSelect = true;
            if ($value->category->value !== $this->source && !in_array($value->category->value, $joins)) {
                $joins[] = $value->category->value;
            }
        }
        if (!$hasSelect) {
            return [];
        }
        if (!empty(Constants::DynamicSourceFields()[$this->source]['where'])) {
            foreach (Constants::DynamicSourceFields()[$this->source]['where'] as $where) {
                $query->where($where);
            }
        }

        if (!empty($joins)) {
            foreach ($joins as $join) {
                if (isset(Constants::DynamicSourceFields()[$join]['joins'][$this->source])) {
                    $joinObj = Constants::DynamicSourceFields()[$join]['joins'][$this->source];
                    if (!empty(Constants::DynamicSourceFields()[$join]['where'])) {
                        foreach (Constants::DynamicSourceFields()[$join]['where'] as $where) {
                            $query->where($where);
                        }
                    }
                    $query->join($joinObj['join'], '#__' . $join . ' AS ' . $join . ' ON ' . $joinObj['on']);
                }
            }
        }

        if ($this->source === 'content') {
            $this->defaultContentQuery($query);
        } elseif ($this->source === 'categories') {
            $this->defaultCategoryQuery($query);
        }

        if (!empty($this->conditions)) {
            // The conditions are combined into one group, so that an OR never cancels the publish, access and language filters above.
            $condition_group = '';
            foreach ($this->conditions as $condition) {
                if (is_object($condition)) {
                    $condition = json_decode(json_encode($condition), true);
                }
                $condition_query = $this->buildCondition($condition);
                if (empty($condition_query)) {
                    continue;
                }
                if ($condition_group === '') {
                    $condition_group = '(' . $condition_query . ')';
                } else {
                    $glue = (isset($condition['operator']) && $condition['operator'] === 'OR') ? ' OR ' : ' AND ';
                    $condition_group .= $glue . '(' . $condition_query . ')';
                }
            }
            if ($condition_group !== '') {
                $query->where('(' . $condition_group . ')');
            }
        }

        if (!empty($this->order)) {
            if ($this->order === 'random') {
                $query->order('RAND()');
            } elseif (isset($sources[$this->source]['order'][$this->order])) {
                $order_dir = strtoupper((string) $this->order_dir) === 'ASC' ? 'ASC' : 'DESC';
                $query->order($this->_db->quoteName($this->source . '.' . $this->order) . ' ' . $order_dir);
            }
        }
        $query->setLimit($this->quantity, $this->start - 1);
        $this->_db->setQuery($query);
        $result = $this->_db->loadObjectList();
        if (!empty($this->_special)) {
            foreach ($result as $value) {
                foreach ($this->_special as $specialKey => $specialValue) {
                    if (isset($value->{$specialKey})) {
                        $specialValue['date'] = !empty($this->_dates[$specialKey]);
                        $value->{$specialKey} = $this->getSpecialValue($value->{$specialKey}, $specialValue);
                    }
                }
            }
        }
        return $result;
    }
    private function buildSelect($value, $key): string
    {
        if (CustomFields::isCustomField($value->category->value, $value->value)) {
            $this->_special[$key] = [
                'category' => $value->category->value,
                'value' => $value->value
            ];
            $columns = match ($value->category->value) {
                'content' => "content.id, ':', content.catid, ':', content.language",
                'categories' => "categories.id, ':0:', categories.language",
                default => $value->category->value . '.id'
            };
            return 'CONCAT(' . $columns . ') AS ' . $this->_db->quoteName($key);
        }
        return match ($value->category->value) {
            'content' => match (true) {
                $value->value === 'text' => 'CONCAT(' . $value->category->value . '.introtext, ' . $value->category->value . '.fulltext) AS ' . $this->_db->quoteName($key),
                $value->value === 'link' => $this->getContentQuery($value, $key, 'link'),
                $value->value === 'rating' => $this->getContentQuery($value, $key, 'rating'),
                $value->value === 'votes' => $this->getContentQuery($value, $key, 'votes'),
                $value->value === 'publish_up', $value->value === 'created', $value->value === 'modified', $value->value === 'created_by', $value->value === 'modified_by' => $this->getContentQuery($value, $key, $value->value),
                str_starts_with($value->value, 'images.') => $this->getContentQuery( $value, $key, 'params', 'images'),
                str_starts_with($value->value, 'urls.') => $this->getContentQuery($value, $key, 'params', 'urls'),
                str_starts_with($value->value, 'event.') => $this->getContentQuery($value, $key, 'event'),
                default => $value->category->value . '.' . $value->value . ' AS ' . $this->_db->quoteName($key)
            },
            'categories' => match (true) {
                in_array($value->value, ['created_time', 'modified_time', 'created_user_id', 'modified_user_id']) => (function () use ($value, $key) {
                    $this->_special[$key] = [
                        'category' => $value->category->value,
                        'value' => $value->value
                    ];
                    return $value->category->value . '.' . $value->value . ' AS ' . $this->_db->quoteName($key);
                })(),
                str_starts_with($value->value, 'params.') => (function () use ($value, $key) {
                    $this->_special[$key] = [
                        'category' => $value->category->value,
                        'value' => $value->value
                    ];
                    return 'categories.params AS ' . $this->_db->quoteName($key);
                })(),
                $value->value === 'link' => (function () use ($value, $key) {
                    $this->_special[$key] = [
                        'category' => $value->category->value,
                        'value' => $value->value
                    ];
                    return 'CONCAT(categories.id,' . $this->_db->quote(':') . ', categories.language) AS ' . $this->_db->quoteName($key);
                })(),
                $value->value === 'article_count' => (function () use ($value, $key) {
                    $subquery = $this->_db->getQuery(true);
                    $subquery->select('COUNT(*)')
                        ->from('#__content AS content')
                        ->where('content.catid = categories.id');
                    $subquery->where('content.state = 1');
                    $this->defaultContentQuery($subquery, true);
                    return '('.$subquery->__toString().') AS ' . $this->_db->quoteName($key);
                })(),
                default => $value->category->value . '.' . $value->value . ' AS ' . $this->_db->quoteName($key)
            },
            default => $value->category->value . '.' . $value->value . ' AS ' . $this->_db->quoteName($key)
        };
    }
    private function getContentQuery($value, $key, $type, $param = ''): string
    {
        return match ($type) {
            'link' => (function () use ($value, $key) {
                $this->_special[$key] = [
                    'category' => $value->category->value,
                    'value' => $value->value
                ];
                return 'CONCAT(content.id,' . $this->_db->quote(':') . ', content.alias, ' . $this->_db->quote(':') . ', content.catid, ' . $this->_db->quote(':') . ', content.language) AS ' . $this->_db->quoteName($key);
            })(),
            'rating', 'votes', 'event' => (function () use ($value, $key) {
                $this->_special[$key] = [
                    'category' => $value->category->value,
                    'value' => $value->value
                ];
                return 'content.id AS ' . $this->_db->quoteName($key);
            })(),
            'params' => (function () use ($value, $key, $param) {
                $this->_special[$key] = [
                    'category' => $value->category->value,
                    'value' => $value->value
                ];
                return 'content.'.$param.' AS ' . $this->_db->quoteName($key);
            })(),
            'publish_up', 'modified', 'created', 'created_by', 'modified_by' => (function () use ($value, $key) {
                $this->_special[$key] = [
                    'category' => $value->category->value,
                    'value' => $value->value
                ];
                return $value->category->value . '.' . $value->value . ' AS ' . $this->_db->quoteName($key);
            })(),
            default => ''
        };
    }
    private function getSpecialValue($value, $specialValue) {
        if (CustomFields::isCustomField($specialValue['category'], $specialValue['value'])) {
            $columns = explode(':', $value);
            $item = (object) ['id' => (int) $columns[0]];
            if (!empty($columns[1])) {
                // Fields can be assigned to categories.
                $item->catid = (int) $columns[1];
            }
            if (isset($columns[2])) {
                $item->language = $columns[2];
            }
            return CustomFields::getValue($specialValue['category'], $specialValue['value'], $item, !empty($specialValue['date']));
        }
        if (!empty($specialValue['date']) && in_array($specialValue['value'], ['publish_up', 'modified', 'created', 'created_time', 'modified_time'], true)) {
            return self::date($value);
        }
        return match ($specialValue['category']) {
            'content' => match (true) {
                $specialValue['value'] === 'publish_up', $specialValue['value'] === 'modified', $specialValue['value'] === 'created' => (function () use ($value, $specialValue) {
                    return match ($specialValue['value']) {
                        'publish_up' => Text::sprintf('COM_CONTENT_PUBLISHED_DATE_ON', HTMLHelper::_('date', $value, Text::_('DATE_FORMAT_LC3'))),
                        'modified' => Text::sprintf('COM_CONTENT_LAST_UPDATED', HTMLHelper::_('date', $value, Text::_('DATE_FORMAT_LC3'))),
                        'created' => Text::sprintf('COM_CONTENT_CREATED_DATE_ON', HTMLHelper::_('date', $value, Text::_('DATE_FORMAT_LC3')))
                    };
                })(),
                $specialValue['value'] === 'created_by', $specialValue['value'] === 'modified_by' => (function () use ($value, $specialValue) {
                    $user = Factory::getUser($value);
                    return $user->name;
                })(),
                $specialValue['value'] === 'link' => (function () use ($value) {
                    $link = explode(':', $value);
                    return Route::_(RouteHelper::getArticleRoute(($link[1] ? ($link[0] . ':' . $link[1]) : $link[0]), $link[2], $link[3]));
                })(),
                ($specialValue['value'] === 'rating' || $specialValue['value'] === 'votes') => (function () use ($value, $specialValue) {
                    $article   = $this->getArticle($value);
                    if ($specialValue['value'] === 'rating') {
                        return $article->rating_count > 0 ? (string) $article->rating : '';
                    } else {
                        return $article->rating_count;
                    }
                })(),
                str_starts_with($specialValue['value'], 'images.') => (function () use ($value, $specialValue) {
                    $attribs = new Registry();
                    $attribs->loadString($value);
                    $field = explode('.', $specialValue['value']);
                    $fieldVal = $attribs->get($field[1], '');
                    if (($field[1] === 'image_intro' || $field[1] === 'image_fulltext') && !empty($fieldVal)) {
                        return Uri::root().$fieldVal;
                    } else {
                        return $fieldVal;
                    }
                })(),
                str_starts_with($specialValue['value'], 'urls.') => (function () use ($value, $specialValue) {
                    $attribs = new Registry();
                    $attribs->loadString($value);
                    $field = explode('.', $specialValue['value']);
                    return $attribs->get($field[1], '');
                })(),
                str_starts_with($specialValue['value'], 'event.') => (function () use ($value, $specialValue) {
                    $article   = $this->getArticle($value);
                    $dispatcher = $this->_app->getDispatcher();

                    // Process the content plugins.
                    PluginHelper::importPlugin('content', null, true, $dispatcher);

                    $contentEventArguments = [
                        'context' => 'com_content.article',
                        'subject' => $article,
                        'params'  => $article->params,
                    ];

                    $field = explode('.', $specialValue['value']);
                    $contentEvents = match($field[1]) {
                        'afterDisplayTitle'    => new Content\AfterTitleEvent('onContentAfterTitle', $contentEventArguments),
                        'beforeDisplayContent' => new Content\BeforeDisplayEvent('onContentBeforeDisplay', $contentEventArguments),
                        'afterDisplayContent'  => new Content\AfterDisplayEvent('onContentAfterDisplay', $contentEventArguments),
                        default => ''
                    };
                    if (!$contentEvents) {
                        return '';
                    }
                    $results = $dispatcher->dispatch($contentEvents->getName(), $contentEvents)->getArgument('result', []);
                    return $results ? trim(implode("\n", $results)) : '';
                })(),
                default => $value
            },
            'categories' => match (true) {
                $specialValue['value'] === 'created_time' => (function () use ($value) {
                    return Text::sprintf('COM_CONTENT_CREATED_DATE_ON', HTMLHelper::_('date', $value, Text::_('DATE_FORMAT_LC3')));;
                })(),
                $specialValue['value'] === 'modified_time' => (function () use ($value) {
                    return Text::sprintf('COM_CONTENT_LAST_UPDATED', HTMLHelper::_('date', $value, Text::_('DATE_FORMAT_LC3')));
                })(),
                $specialValue['value'] === 'created_user_id', $specialValue['value'] === 'modified_user_id' => (function () use ($value) {
                    $user = Factory::getUser($value);
                    return $user->name;
                })(),
                str_starts_with($specialValue['value'], 'params.') => (function () use ($value, $specialValue) {
                    $attribs = new Registry();
                    $attribs->loadString($value);
                    $field = explode('.', $specialValue['value']);
                    $fieldVal = $attribs->get($field[1], '');
                    if ($field[1] === 'image' && !empty($fieldVal)) {
                        return Uri::root().$fieldVal;
                    } else {
                        return $fieldVal;
                    }
                })(),
                $specialValue['value'] === 'link' => (function () use ($value) {
                    $link = explode(':', $value);
                    return Route::_(RouteHelper::getCategoryRoute($link[0], $link[1]));
                })(),
                default => $value
            },
            default => $value
        };
    }
    /**
     * Check that a field belongs to a source that can be used with the current source.
     */
    private function isAllowedField($category, $field): bool
    {
        if (!is_string($category) || !is_string($field)) {
            return false;
        }
        $sources = Constants::DynamicSourceFields();
        // A custom field that was deleted, or that the visitor may not see, is allowed: it is empty.
        return (isset($sources[$category]['fields'][$field]) || CustomFields::isCustomField($category, $field))
            && in_array($this->source, $sources[$category]['filters'] ?? [], true);
    }

    private function buildCondition($condition): string
    {
        if (!is_array($condition) || !isset($condition['field']['value'], $condition['field']['category']['value'], $condition['condition'])
            || !$this->isAllowedField($condition['field']['category']['value'], $condition['field']['value'])
            || CustomFields::isAlt($condition['field']['value'])
            || !in_array($condition['condition'], ['!', '!!', '=', '!=', '~=', '!~=', '<', '>', '^=', '!^=', '$=', '!$='], true)) {
            return '';
        }
        $condition['value'] = isset($condition['value']) && is_scalar($condition['value']) ? (string) $condition['value'] : '';
        if (CustomFields::isCustomField($condition['field']['category']['value'], $condition['field']['value'])) {
            return $this->buildCustomFieldCondition($condition);
        }
        $condition_field = match($condition['field']['category']['value']) {
            'categories' =>  match (true) {
                $condition['field']['value'] === 'article_count' => (function () use ($condition) {
                    $subquery = $this->_db->getQuery(true);
                    $subquery->select('COUNT(*)')
                        ->from('#__content AS content')
                        ->where('content.catid = categories.id');
                    $subquery->where('content.state = 1');
                    $this->defaultContentQuery($subquery, true);
                    return '(' . $subquery->__toString() . ')';
                })(),
                str_starts_with($condition['field']['value'], 'params.') => (function () use ($condition) {
                    return $condition['field']['category']['value'] . '.params';
                })(),
                $condition['field']['value'] === 'link' => '',
                default => $condition['field']['category']['value'] . '.' . $condition['field']['value']
            },
            'content' => match (true) {
                str_starts_with($condition['field']['value'], 'images.') => (function () use ($condition) {
                   return $condition['field']['category']['value'] . '.images';
                })(),
                str_starts_with($condition['field']['value'], 'urls.') => (function () use ($condition) {
                    return $condition['field']['category']['value'] . '.urls';
                })(),
                str_starts_with($condition['field']['value'], 'event.'),
                $condition['field']['value'] === 'link',
                ($condition['field']['value'] === 'rating' || $condition['field']['value'] === 'votes') => '',
                default => $condition['field']['category']['value'] . '.' . $condition['field']['value']
            },
            default => $condition['field']['category']['value'] . '.' . $condition['field']['value']
        };
        return !empty($condition_field) ? match ($condition['condition']) {
            '!' => '(' . $condition_field . ' IS NULL OR ' . $condition_field . ' = ' . $this->_db->quote('') . ')',
            '!!' => '(' . $condition_field . ' IS NOT NULL AND ' . $condition_field . ' != ' . $this->_db->quote('') . ')',
            '~=' => $condition_field . ' LIKE ' . $this->_db->quote('%' . $condition['value'] . '%'),
            '!~=' => $condition_field . ' NOT LIKE ' . $this->_db->quote('%' . $condition['value'] . '%'),
            '^=' => $condition_field . ' LIKE ' . $this->_db->quote($condition['value'] . '%'),
            '!^=' => $condition_field . ' NOT LIKE ' . $this->_db->quote($condition['value'] . '%'),
            '$=' => $condition_field . ' LIKE ' . $this->_db->quote('%' . $condition['value']),
            '!$=' => $condition_field . ' NOT LIKE ' . $this->_db->quote('%' . $condition['value']),
            default => $condition_field . ' ' . $condition['condition'] . ' ' . $this->_db->quote($condition['value']),
        } : '';
    }
    /**
     * A custom field has one row for each of its values, none if it is empty: "is" means that one of the values matches.
     */
    private function buildCustomFieldCondition(array $condition): string
    {
        $source  = $condition['field']['category']['value'];
        $value   = $condition['value'];
        $compare = match ($condition['condition']) {
            '!', '!!' => match (CustomFields::getType($source, $condition['field']['value'])) {
                // Joomla saves a media field without an image as {"imagefile":"","alt_text":""}.
                'media' => "fv.value != '' AND fv.value NOT LIKE " . $this->_db->quote('%"imagefile":""%'),
                'imagelist' => "fv.value NOT IN ('', '-1')",
                default => "fv.value != ''"
            },
            '~=', '!~=' => 'fv.value LIKE ' . $this->_db->quote('%' . $value . '%'),
            '^=', '!^=' => 'fv.value LIKE ' . $this->_db->quote($value . '%'),
            '$=', '!$=' => 'fv.value LIKE ' . $this->_db->quote('%' . $value),
            '<', '>' => is_numeric($value)
                ? 'fv.value + 0 ' . $condition['condition'] . ' ' . (float) $value
                : 'fv.value ' . $condition['condition'] . ' ' . $this->_db->quote($value),
            default => 'fv.value = ' . $this->_db->quote($value),
        };
        $query = $this->_db->getQuery(true)
            ->select('1')
            ->from($this->_db->quoteName('#__fields_values', 'fv'))
            ->where('fv.field_id = ' . CustomFields::getId($source, $condition['field']['value']))
            ->where('fv.item_id = CONCAT(' . $source . '.id)')
            ->where($compare);
        $not = in_array($condition['condition'], ['!', '!=', '!~=', '!^=', '!$='], true);
        return ($not ? 'NOT ' : '') . 'EXISTS (' . $query . ')';
    }
    private function getArticle($id): object
    {
        if (isset($this->_article->id) && $this->_article->id === $id) {
            return $this->_article;
        }
        $component      = $this->_app->bootComponent('com_content')->getMVCFactory();
        $model          = $component->createModel('Article', 'Site');
        $this->_article = $model->getItem($id);
        return $this->_article;
    }
    private function defaultContentQuery($query, $subquery = false) : void
    {
        $content_catids = $this->options->get('content_catids', []);
        if (!empty($content_catids) && !$subquery)
        {
            $include_subcategories = $this->options->get('content_include_subcategories', 'exclude');
            $catids = [];
            foreach ($content_catids as $category) {
                if (is_object($category) && isset($category->value)) {
                    $catids[] = (int) $category->value;
                }
            }
            $categories = Article::getCategories($catids, $include_subcategories === 'include');
            $categories = array_filter(array_unique(array_map('intval', array_merge($categories, $catids))));
            if (empty($categories)) {
                $categories = [0];
            }
            $query->where($this->_db->quoteName('content.catid')." IN (" . implode( ',', $categories ) . ")");
        }
        // publishing
        $nowDate = Factory::getDate()->toSql();
        $query->extendWhere(
            'AND',
            [
                'content.publish_up IS NULL',
                'content.publish_up <= ' . $this->_db->quote($nowDate),
            ],
            'OR'
        )->extendWhere(
            'AND',
            [
                'content.publish_down IS NULL',
                'content.publish_down >= ' . $this->_db->quote($nowDate),
            ],
            'OR'
        );
        // Language filter
        if ($this->_app->isClient('site') && $this->_app->getLanguageFilter()) {
            $query->where('content.language IN (' . $this->_db->Quote(Factory::getLanguage()->getTag()) . ',' . $this->_db->Quote('*') . ')');
        }
        $authorised = Access::getAuthorisedViewLevels($this->_app->getIdentity()->id);
        $query->where($this->_db->quoteName('content.access')." IN (" . implode( ',', $authorised ) . ")");
        if (!$subquery) {
            // Like Joomla, an article also needs access to its own category. A subquery counts the articles of a category that is already checked.
            $query->where($this->_db->quoteName('categories.access')." IN (" . implode( ',', $authorised ) . ")");
        }
    }

    private function defaultCategoryQuery($query, $subquery = false) : void
    {
        $category_parent = $this->options->get('category_parent', 1);
        if ($category_parent && !$subquery) {
            $query->where($this->_db->quoteName('categories.parent_id') . ' = ' . (int) $category_parent);
        }
        $query->where($this->_db->quoteName('categories.access')." IN (" . implode( ',', Factory::getUser()->getAuthorisedViewLevels() ) . ")");
        if ($this->_app->isClient('site') && $this->_app->getLanguageFilter()) {
            $query->where('categories.language IN (' . $this->_db->Quote(Factory::getLanguage()->getTag()) . ',' . $this->_db->Quote('*') . ')');
        }
    }
}