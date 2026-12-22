<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Helper;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Fields\Administrator\Helper\FieldsHelper;

defined('_JEXEC') or die;

/**
 * The custom fields of Joomla as fields of the dynamic content sources.
 * A field is saved in a layout as "field.{name}", so that the layout also works on a copy of the site.
 */
class CustomFields
{
    public const PREFIX = 'field.';

    private const CONTEXTS = [
        'content'    => 'com_content.article',
        'categories' => 'com_content.categories',
        'users'      => 'com_users.user',
    ];

    private static array $fields = [];
    private static array $values = [];

    public static function isCustomField(string $source, string $field): bool
    {
        return isset(self::CONTEXTS[$source]) && str_starts_with($field, self::PREFIX);
    }

    /**
     * The labels of the fields of a source that the current user may see.
     */
    public static function getLabels(string $source): array
    {
        $labels = [];
        foreach (self::getFields($source) as $name => $field) {
            $labels[self::PREFIX . $name] = Text::sprintf('ASTROID_DYNAMIC_CONTENT_CUSTOM_FIELD', Text::_($field->title));
        }
        return $labels;
    }

    /**
     * The id of a field, 0 if there is no such field or the current user may not see it.
     */
    public static function getId(string $source, string $field): int
    {
        return (int) (self::getFields($source)[substr($field, strlen(self::PREFIX))]->id ?? 0);
    }

    /**
     * The value of a field of one article, category or user, in the form a widget needs.
     */
    public static function getValue(string $source, string $field, object $item): string
    {
        if (!self::getId($source, $field)) {
            return '';
        }
        $key = $source . '.' . $item->id;
        if (!isset(self::$values[$key])) {
            self::$values[$key] = [];
            foreach (FieldsHelper::getFields(self::CONTEXTS[$source], $item, true) as $item_field) {
                self::$values[$key][$item_field->name] = $item_field;
            }
        }
        $item_field = self::$values[$key][substr($field, strlen(self::PREFIX))] ?? null;
        return $item_field ? self::format($item_field) : '';
    }

    private static function getFields(string $source): array
    {
        if (!isset(self::$fields[$source])) {
            self::$fields[$source] = [];
            if (isset(self::CONTEXTS[$source]) && ComponentHelper::isEnabled('com_fields')) {
                // Joomla leaves the check of the access level to the one who shows the field.
                $levels = Factory::getApplication()->getIdentity()?->getAuthorisedViewLevels() ?? Access::getAuthorisedViewLevels(0);
                foreach (FieldsHelper::getFields(self::CONTEXTS[$source]) as $field) {
                    if ($field->type !== 'note' && in_array((int) $field->access, $levels) && (empty($field->group_access) || in_array((int) $field->group_access, $levels))) {
                        self::$fields[$source][$field->name] = $field;
                    }
                }
            }
        }
        return self::$fields[$source];
    }

    private static function format(object $field): string
    {
        $raw = $field->rawvalue;
        switch ($field->type) {
            case 'media':
                // Address of the image only: the widget writes the tag.
                $image = is_string($raw) ? json_decode($raw) : null;
                $image = is_object($image) ? (string) ($image->imagefile ?? '') : (string) (is_array($raw) ? ($raw['imagefile'] ?? '') : $raw);
                return self::imageUrl($image);

            case 'imagelist':
                $image = (string) (is_array($raw) ? reset($raw) : $raw);
                if ($image === '' || $image === '-1') {
                    return '';
                }
                $directory = trim((string) $field->fieldparams->get('directory', ''), '/');
                return self::imageUrl('images/' . ($directory !== '' && $directory !== '-1' ? $directory . '/' : '') . $image);

            case 'color':
            case 'editor':
            case 'integer':
            case 'number':
            case 'text':
            case 'textarea':
            case 'url':
                // As it is saved, Joomla has filtered it for the group of its author.
                return is_scalar($raw) ? (string) $raw : '';

            case 'calendar':
            case 'checkboxes':
            case 'list':
            case 'radio':
            case 'sql':
            case 'user':
            case 'usergrouplist':
                // Text with entities. Most widgets escape it once more, so only "<" and ">" stay escaped.
                $text = html_entity_decode(strip_tags((string) $field->value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                return trim(str_replace(['<', '>'], ['&lt;', '&gt;'], $text));

            default:
                return trim((string) $field->value);
        }
    }

    private static function imageUrl(string $image): string
    {
        if ($image === '') {
            return '';
        }
        $url = HTMLHelper::_('cleanImageURL', $image)->url;
        return preg_match('~^(https?:)?//~i', $url) ? $url : Uri::root() . ltrim($url, '/');
    }
}
