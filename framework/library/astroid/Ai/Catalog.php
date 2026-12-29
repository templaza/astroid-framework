<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Ai;

use Astroid\Helper;
use Astroid\Helper\Widget;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;

defined('_JEXEC') or die;

/**
 * The widgets the AI may use, and what it may set on each of them.
 *
 * The catalog is read from the XML form of every widget that is turned on: the widgets of
 * Astroid, of the enabled plugins of the group "astroid" (Astroid Pro) and of the template. Of a
 * form only the fields that hold content are listed (texts, choices, icons and lists of items):
 * colours, spacing and typography stay with the design of the template. Images are never set by
 * the AI: the sample content of the widget fills them.
 *
 * The catalog is what the AI is told about, and what its answer is checked against.
 *
 * A widget: type, title, description, fields, lists (the fields of each list of items), sample
 * and images (the names of the image fields).
 * A field: name, kind (text, textarea, html, url, icon, choice, switch, number or options), label,
 * for a choice its options and default, for a number min and max, for options its columns.
 */
class Catalog
{
    /** Widgets that need a setup the AI cannot do, or that take code. */
    public const EXCLUDED = ['component', 'message', 'module_position', 'rawhtml', 'svg', 'map', 'navigation', 'sublayout', 'toast', 'video', 'video_button'];

    /** Fields that take code or an address of the site owner: never for the AI to set. */
    protected const UNSAFE = '/^(attribute|recipient|redirect_url|enable_redirect|enable_captcha|custom_icon|image_color_mode)$|(^|_)(email|class|css|script|js)(_|$)/i';

    /** The field types of a widget form the AI may fill, and what each one holds. */
    protected const KINDS = [
        'astroidtext'     => 'text',
        'astroidlink'     => 'url',
        'astroidtextarea' => 'textarea',
        'astroideditor'   => 'html',
        'astroidicons'    => 'icon',
        'astroidlist'     => 'choice',
        'astroidradio'    => 'choice',
        'astroidrange'    => 'number',
    ];

    /** @var array<string, array> */
    protected array $widgets = [];

    /**
     * @param array    $sources    type => ['xml' => path of the form, 'sample' => array, 'pro' => bool]
     * @param string   $root       The folder the "formsource" of a list of items is relative to
     * @param callable $translate  Gives the text of a language key
     */
    public function __construct(array $sources, string $root, ?callable $translate = null)
    {
        $translate = $translate ?: static function (string $key): string {
            return $key;
        };
        foreach ($sources as $type => $source) {
            $widget = $this->read((string) $type, $source, rtrim($root, '/\\'), $translate);
            if ($widget !== null) {
                $this->widgets[(string) $type] = $widget;
            }
        }
        ksort($this->widgets);
    }

    /**
     * The catalog of a site template: every widget that is turned on.
     */
    public static function forTemplate(string $template): self
    {
        Helper::loadLanguage('astroid');
        $folders = [[JPATH_LIBRARIES . '/astroid/framework/elements', false]];
        $plugins = JPATH_SITE . '/plugins/astroid';
        if (is_dir($plugins)) {
            foreach ((array) scandir($plugins) as $plugin) {
                if ($plugin === '.' || $plugin === '..' || !is_dir($plugins . '/' . $plugin . '/elements') || !PluginHelper::isEnabled('astroid', $plugin)) {
                    continue;
                }
                Helper::loadLanguage($plugin, 'admin');
                Helper::loadLanguage('plg_astroid_' . $plugin, 'admin');
                $folders[] = [$plugins . '/' . $plugin . '/elements', $plugin === 'astroidpro'];
            }
        }
        if ($template !== '' && is_dir(JPATH_SITE . '/media/templates/site/' . $template . '/astroid/elements')) {
            Helper::loadLanguage('tpl_' . $template);
            $folders[] = [JPATH_SITE . '/media/templates/site/' . $template . '/astroid/elements', false];
        }

        // A later folder wins, as it does when the element is rendered.
        $sources = [];
        $root    = Uri::root();
        foreach ($folders as [$folder, $pro]) {
            foreach ((array) scandir($folder) as $type) {
                $xml = $folder . '/' . $type . '/' . $type . '.xml';
                if ($type === '.' || $type === '..' || !is_file($xml) || Widget::isDisabled((string) $type)) {
                    continue;
                }
                $sample = [];
                if (is_file($folder . '/' . $type . '/sample.json')) {
                    $sample = \json_decode((string) file_get_contents($folder . '/' . $type . '/sample.json'), true);
                    $sample = is_array($sample) && !array_is_list($sample) ? $sample : [];
                    array_walk_recursive($sample, static function (&$value) use ($root) {
                        if (is_string($value)) {
                            $value = str_replace('{site_root}', $root, $value);
                        }
                    });
                }
                $sources[(string) $type] = ['xml' => $xml, 'sample' => $sample, 'pro' => $pro];
            }
        }

        return new self($sources, JPATH_ROOT, static function (string $key): string {
            return Text::_($key);
        });
    }

    protected function read(string $type, array $source, string $root, callable $translate): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $type) || in_array($type, self::EXCLUDED, true) || empty($source['xml']) || !is_file($source['xml'])) {
            return null;
        }
        $xml = @simplexml_load_file($source['xml']);
        if (!$xml || (string) $xml->element_type !== 'widget' || (string) $xml->multiple === 'false' || !isset($xml->form)) {
            return null;
        }
        $sample = isset($source['sample']) && is_array($source['sample']) ? $source['sample'] : [];
        $widget = [
            'type'        => $type,
            'title'       => self::label($translate, (string) $xml->title) ?: $type,
            'description' => self::label($translate, (string) $xml->description),
            'pro'         => !empty($source['pro']),
            'fields'      => [],
            'lists'       => [],
            'images'      => [],
            'sample'      => $sample,
        ];
        // A field inside the form of a list of items belongs to the items, not to the widget.
        foreach ($xml->form->xpath('.//fieldset[@name="general-settings"]/field[not(ancestor::field)]') ?: [] as $field) {
            $name  = (string) $field['name'];
            $kind  = (string) $field['type'];
            $group = (string) $field['astroidgroup'];
            if ($name === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $name)) {
                continue;
            }
            if ($kind === 'astroidmedia') {
                if ((string) $field['media'] === '' || (string) $field['media'] === 'images') {
                    $widget['images'][] = $name;
                }
            } elseif ($kind === 'astroidsubform') {
                $file = $root . '/' . ltrim((string) $field['formsource'], '/\\');
                $list = (string) $field['formsource'] !== '' && is_file($file) ? @simplexml_load_file($file) : false;
                if ($list) {
                    $fields = [];
                    $images = [];
                    $first  = isset($sample[$name][0]) && is_array($sample[$name][0]) ? $sample[$name][0] : [];
                    foreach ($list->xpath('.//fieldset[@name="general-settings"]/field[not(ancestor::field)]') ?: [] as $item) {
                        if ((string) $item['type'] === 'astroidsubform') {
                            // The rows an item has of its own, such as the options of a select.
                            if (($entry = self::rows($item, $translate)) !== null) {
                                $fields[$entry['name']] = $entry;
                            }
                        } elseif ((string) $item['type'] === 'astroidmedia' && in_array((string) $item['media'], ['', 'images'], true)) {
                            $images[] = (string) $item['name'];
                        } elseif (($entry = self::field($item, $translate)) !== null) {
                            // Of the choices of an item only the ones its sample content sets.
                            if (in_array($entry['kind'], ['choice', 'switch'], true) && !array_key_exists($entry['name'], $first)) {
                                continue;
                            }
                            $fields[$entry['name']] = $entry;
                        }
                    }
                    // The value that goes with a custom attribute of the HTML.
                    if ($list->xpath('.//field[@name="attribute"]')) {
                        unset($fields['value']);
                    }
                    if ($fields) {
                        $widget['lists'][$name] = ['label' => self::label($translate, (string) $field['label']), 'fields' => $fields, 'images' => $images];
                    }
                }
            } elseif (($entry = self::field($field, $translate)) !== null) {
                // The choices that say how the widget looks are left to the template, except the
                // ones of the first group and the ones the sample content sets.
                if (in_array($entry['kind'], ['choice', 'switch', 'number'], true) && $group !== '' && $group !== 'general' && !array_key_exists($name, $sample)) {
                    continue;
                }
                $widget['fields'][$name] = $entry;
            }
        }
        if (!$widget['fields'] && !$widget['lists']) {
            return null;
        }

        return $widget;
    }

    protected static function field(\SimpleXMLElement $field, callable $translate): ?array
    {
        $name = (string) $field['name'];
        $type = (string) $field['type'];
        if (!isset(self::KINDS[$type]) || !preg_match('/^[A-Za-z0-9_-]+$/', $name) || preg_match(self::UNSAFE, $name)) {
            return null;
        }
        $entry = ['name' => $name, 'kind' => self::KINDS[$type], 'label' => self::label($translate, (string) ($field['label'] ?: $field['title']))];
        if ($entry['kind'] === 'choice') {
            $options = [];
            foreach ($field->option as $option) {
                $options[] = (string) $option['value'];
            }
            if ((string) $field['astroid-switch'] === 'true') {
                $entry['kind'] = 'switch';
            } elseif (count($options) < 2 || count($options) > 12) {
                // A list that is filled when the form is shown, or one too long to explain.
                return null;
            } else {
                $entry['options'] = $options;
            }
            $entry['default'] = (string) $field['default'];
        } elseif ($entry['kind'] === 'number') {
            // A size per screen is stored another way, and is design anyway.
            if ((string) $field['responsive'] === 'true' || !is_numeric((string) $field['min']) || !is_numeric((string) $field['max'])) {
                return null;
            }
            $entry['min']     = (float) $field['min'];
            $entry['max']     = (float) $field['max'];
            $entry['default'] = (string) $field['default'];
        } elseif ($entry['kind'] === 'text' && preg_match('/(^|_)(link|url|href)$/', $name)) {
            $entry['kind'] = 'url';
        }

        return $entry;
    }

    /**
     * A list inside an item whose rows are a few one-line texts: the field of kind "options",
     * with the names of those texts as its columns.
     */
    protected static function rows(\SimpleXMLElement $field, callable $translate): ?array
    {
        $name = (string) $field['name'];
        if (!isset($field->form) || !preg_match('/^[A-Za-z0-9_-]+$/', $name) || preg_match(self::UNSAFE, $name)) {
            return null;
        }
        $columns = [];
        foreach ($field->form->xpath('.//field') ?: [] as $column) {
            $key = (string) $column['name'];
            if (preg_match(self::UNSAFE, $key)) {
                // Rows that carry code, such as the custom attributes of a button.
                return null;
            }
            if (in_array((string) $column['type'], ['astroidtext', 'astroidlink'], true) && preg_match('/^[A-Za-z0-9_-]+$/', $key)) {
                $columns[] = $key;
            }
        }
        if (!$columns || count($columns) > 4) {
            return null;
        }

        return ['name' => $name, 'kind' => 'options', 'label' => self::label($translate, (string) $field['label']), 'columns' => $columns];
    }

    protected static function label(callable $translate, string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            return '';
        }
        $text = trim(strip_tags((string) $translate($key)));

        // A key without a text in the language files says nothing.
        return $text === $key && preg_match('/^[A-Z0-9_]+$/', $key) ? '' : $text;
    }

    /** @return string[] */
    public function types(): array
    {
        return array_keys($this->widgets);
    }

    public function has(string $type): bool
    {
        return isset($this->widgets[$type]);
    }

    public function get(string $type): ?array
    {
        return $this->widgets[$type] ?? null;
    }

    public function isEmpty(): bool
    {
        return !$this->widgets;
    }

    /**
     * The catalog as the AI reads it: JSON, the same text for the same widgets, so that the
     * provider can keep it in its prompt cache.
     */
    public function describe(): string
    {
        $list = [];
        foreach ($this->widgets as $widget) {
            $entry = ['type' => $widget['type'], 'title' => $widget['title']];
            if ($widget['description'] !== '' && $widget['description'] !== $widget['title']) {
                $entry['description'] = $widget['description'];
            }
            if ($widget['images']) {
                $entry['shows_images'] = true;
            }
            $entry['fields'] = array_map([self::class, 'describeField'], array_values($widget['fields']));
            foreach ($widget['lists'] as $name => $items) {
                $entry['lists'][] = [
                    'field'        => $name,
                    'label'        => $items['label'],
                    'shows_images' => (bool) $items['images'],
                    'item_fields'  => array_map([self::class, 'describeField'], array_values($items['fields'])),
                ];
            }
            $list[] = $entry;
        }

        return (string) \json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    protected static function describeField(array $field): array
    {
        $entry = ['name' => $field['name'], 'kind' => $field['kind']];
        if ($field['label'] !== '') {
            $entry['label'] = $field['label'];
        }
        if (isset($field['options'])) {
            $entry['options'] = $field['options'];
        }
        if (isset($field['columns'])) {
            $entry['columns'] = $field['columns'];
        }
        if (isset($field['min'])) {
            $entry['min'] = $field['min'];
            $entry['max'] = $field['max'];
        }
        if (isset($field['default']) && $field['default'] !== '') {
            $entry['default'] = $field['default'];
        }

        return $entry;
    }
}
