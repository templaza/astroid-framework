<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Helper;

use Astroid\Helper;
use Joomla\CMS\Language\Text;
use ScssPhp\ScssPhp\Compiler;
use ScssPhp\ScssPhp\Exception\SassException;
use ScssPhp\ScssPhp\OutputStyle;

defined('_JEXEC') or die;

/**
 * The Custom CSS (SCSS) of the sections, rows, columns and elements of a layout.
 */
class CustomCss
{
    /**
     * The CSS of one part of a layout, '' when there is nothing in it.
     *
     * @throws  SassException  when the Custom CSS has a mistake in it
     */
    public static function compile(string $id, string $css): string
    {
        $scss = new Compiler();
        $scss->setOutputStyle(OutputStyle::COMPRESSED);

        return trim($scss->compileString('#' . $id . '{' . $css . '}')->getCss());
    }

    /**
     * The message for the editor when parts of a layout, or one element, have Custom CSS with a
     * mistake in it: the page leaves that CSS out. '' when there is none.
     */
    public static function warning(array $data): string
    {
        $parts = self::mistakes($data);
        if (!$parts) {
            return '';
        }
        Helper::loadLanguage('astroid');

        return Text::sprintf('ASTROID_CUSTOM_CSS_SKIPPED', implode('; ', $parts));
    }

    private static function mistakes(array $node): array
    {
        $found  = [];
        $params = is_array($node['params'] ?? null) ? Helper::loadParams($node['params']) : null;
        $css    = $params ? $params->get('custom_css', '') : '';
        $css    = is_string($css) ? trim($css) : '';
        if ($css !== '') {
            try {
                self::compile('check', $css);
            } catch (SassException $e) {
                $title   = $params->get('title', '');
                $title   = is_string($title) ? trim(strip_tags($title)) : '';
                $type    = (string) ($node['type'] ?? '');
                // The rest of the message shows the code with the mistake in it.
                $found[] = ($title !== '' ? $title . ' (' . $type . ')' : $type) . ': ' . strtok($e->getMessage(), "\n");
            }
        }
        foreach (['sections', 'rows', 'cols', 'elements'] as $list) {
            foreach (is_array($node[$list] ?? null) ? $node[$list] : [] as $child) {
                if (is_array($child)) {
                    $found = array_merge($found, self::mistakes($child));
                }
            }
        }

        return $found;
    }
}
