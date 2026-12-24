<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Ai;

use Astroid\Helper;
use Joomla\CMS\Plugin\PluginHelper;

defined('_JEXEC') or die;

/**
 * Where the plugins of the group "astroid" add to the AI of the builder. Each is an event:
 *
 *   onAstroidAiContext(&$lines, $template)   lines about the owner of the site (a name, a trade,
 *                                            a tone) that go with every request to the AI
 *   onAstroidAiIdeas(&$ideas)                descriptions of pages the dialog offers to start
 *                                            from: [['label' => , 'text' => , 'group' => ], …]
 *   onAstroidAiActions(&$actions)            what the AI can do with the texts of the selected
 *                                            widget: [['name' => , 'label' => , 'options' =>
 *                                            [['value' => , 'label' => , 'language' => bool], …]], …]
 *                                            (language: the option asks for a language)
 *   onAstroidAiRun($action, $input, $provider, &$answer)
 *                                            do such an action: ask $provider (Astroid\Ai\Provider)
 *                                            and set $answer to what ask() gave. $input holds
 *                                            texts (see Content::texts), option, language, note,
 *                                            reference (the catalog as the AI reads it) and
 *                                            schema (of the answer: the widget with its texts)
 *
 * What a plugin gives is cleaned here, and what the AI answers to an action is checked by the
 * Validator like every other answer.
 */
class Extension
{
    protected const MAX_LINES   = 12;
    protected const MAX_IDEAS   = 60;
    protected const MAX_ACTIONS = 8;

    public static function context(string $template): string
    {
        $lines = [];
        self::trigger('onAstroidAiContext', ['lines' => &$lines, 'template' => $template]);
        $clean = [];
        foreach (is_array($lines) ? $lines : [] as $line) {
            $line = self::plain($line, 400);
            if ($line !== '' && count($clean) < self::MAX_LINES) {
                $clean[] = '- ' . $line;
            }
        }

        return implode("\n", $clean);
    }

    /** @return array  [['label' => string, 'text' => string, 'group' => string], …] */
    public static function ideas(): array
    {
        $ideas = [];
        self::trigger('onAstroidAiIdeas', ['ideas' => &$ideas]);
        $clean = [];
        foreach (is_array($ideas) ? $ideas : [] as $idea) {
            $label = is_array($idea) ? self::plain($idea['label'] ?? '', 60) : '';
            $text  = is_array($idea) ? self::plain($idea['text'] ?? '', 1500) : '';
            if ($label !== '' && $text !== '' && count($clean) < self::MAX_IDEAS) {
                $clean[] = ['label' => $label, 'text' => $text, 'group' => self::plain($idea['group'] ?? '', 60)];
            }
        }

        return $clean;
    }

    /** @return array  [['name' => string, 'label' => string, 'options' => [['value', 'label', 'language' => bool], …]], …] */
    public static function actions(): array
    {
        $actions = [];
        self::trigger('onAstroidAiActions', ['actions' => &$actions]);
        $clean = [];
        foreach (is_array($actions) ? $actions : [] as $action) {
            $name  = is_array($action) && is_string($action['name'] ?? null) ? $action['name'] : '';
            $label = is_array($action) ? self::plain($action['label'] ?? '', 60) : '';
            if (!preg_match('/^[a-z][a-z0-9_]{0,30}$/', $name) || $label === '' || isset($clean[$name]) || count($clean) >= self::MAX_ACTIONS) {
                continue;
            }
            $options = [];
            foreach (isset($action['options']) && is_array($action['options']) ? $action['options'] : [] as $option) {
                $value = is_array($option) && is_string($option['value'] ?? null) ? $option['value'] : '';
                $text  = is_array($option) ? self::plain($option['label'] ?? '', 60) : '';
                if (preg_match('/^[a-z][a-z0-9_]{0,30}$/', $value) && $text !== '' && count($options) < 12) {
                    $options[] = ['value' => $value, 'label' => $text, 'language' => !empty($option['language'])];
                }
            }
            $clean[$name] = ['name' => $name, 'label' => $label, 'options' => $options];
        }

        return array_values($clean);
    }

    /**
     * @return array|null  What Provider::ask() gave to the plugin that does the action, or null
     *                     when no plugin does it
     */
    public static function run(string $action, array $input, Provider $provider): ?array
    {
        $answer = null;
        self::trigger('onAstroidAiRun', ['action' => $action, 'input' => $input, 'provider' => $provider, 'answer' => &$answer]);

        return is_array($answer) && is_array($answer['data'] ?? null) ? $answer : null;
    }

    protected static function trigger(string $name, array $arguments): void
    {
        try {
            PluginHelper::importPlugin('astroid');
            Helper::triggerEvent($name, $arguments);
        } catch (AiException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // A plugin that fails does not take the AI of the builder with it.
        }
    }

    protected static function plain($value, int $limit): string
    {
        $value = is_scalar($value) ? html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';

        return mb_substr(trim((string) preg_replace('/\s+/', ' ', $value)), 0, $limit);
    }
}
