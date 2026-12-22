<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 * DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 * You can easily override all files under /astroid/ folder.
 * Just copy the file to JROOT/media/templates/site/{YOUR_TEMPLATE_NAME}/astroid/elements/table/table.php folder to create and override
 */

// No direct access.
defined('_JEXEC') or die;

use Astroid\Helper\Style;
use Joomla\CMS\Filter\InputFilter;

extract($displayData);
$data = trim((string) $params->get('table_data', ''), "\r\n");
if (trim($data) === '') {
    return false;
}

// Cells copied from a spreadsheet are separated by tabs. In CSV the first line tells the separator.
$line       = strtok($data, "\r\n");
$separator  = ',';
$most       = 0;
foreach (["\t", ';', '|', ','] as $candidate) {
    if (substr_count($line, $candidate) > $most) {
        $most      = substr_count($line, $candidate);
        $separator = $candidate;
        if ($candidate === "\t") {
            break;
        }
    }
}
$rows   = [];
$width  = 0;
$stream = fopen('php://temp', 'r+');
fwrite($stream, $data);
rewind($stream);
while (($cells = fgetcsv($stream, null, $separator, '"', '')) !== false) {
    if ($cells === [null]) {
        continue;
    }
    $rows[] = array_map(static fn ($cell) => trim((string) $cell), $cells);
    $width  = max($width, count($cells));
}
fclose($stream);

$esc    = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$filter = InputFilter::getInstance(
    ['a', 'b', 'br', 'code', 'del', 'em', 'i', 'img', 'small', 'span', 'strong', 'sub', 'sup', 'u'],
    ['alt', 'aria-hidden', 'aria-label', 'class', 'height', 'href', 'rel', 'src', 'target', 'title', 'width'],
    0,
    0
);
// Simple HTML is kept. In a cell without tags a "<" is only a character.
$html   = static fn ($value) => preg_match('~<[a-z/]~i', $value) ? $filter->clean($value, 'html') : nl2br($esc($value));

$stack      = $params->get('table_mobile', 'scroll') === 'stack';
$caption    = trim((string) $params->get('table_caption', ''));
$head_col   = (int) $params->get('table_head_column', 0) === 1;
$highlight  = (int) $params->get('table_highlight', 0);
$align      = $params->get('table_align', 'start');
$align      = in_array($align, ['center', 'end'], true) ? ' text-' . $align : '';
$head       = (int) $params->get('table_head_row', 1) === 1 && count($rows) > 1 ? array_shift($rows) : [];

$cls = 'as-table table mb-0';
$cls .= match ($params->get('table_border', 'rows')) {
    'all'   => ' table-bordered',
    'none'  => ' table-borderless',
    default => '',
};
$cls .= (int) $params->get('table_striped', 0) ? ' table-striped' : '';
$cls .= (int) $params->get('table_hover', 0) ? ' table-hover' : '';
$cls .= (int) $params->get('table_compact', 0) ? ' table-sm' : '';
$cls .= $stack ? ' as-table--stack' : '';

// A table that is shown as blocks is no table for a screen reader any more, unless its roles are told.
$role       = static fn ($name) => $stack ? ' role="' . $name . '"' : '';
$cell_cls   = static function ($index) use ($align, $highlight) {
    $cell = trim(($index > 0 ? $align : '') . ($index + 1 === $highlight ? ' is-highlighted' : ''));
    return $cell !== '' ? ' class="' . $cell . '"' : '';
};

if (!$stack) {
    // Focusable, so that a wide table can be scrolled with the keyboard.
    echo '<div class="table-responsive" tabindex="0"' . ($caption !== '' ? ' role="region" aria-label="' . $esc($caption) . '"' : '') . '>';
}
echo '<table class="' . $cls . '"' . $role('table') . '>';
if ($caption !== '') {
    echo '<caption>' . $esc($caption) . '</caption>';
}
if ($head) {
    echo '<thead' . $role('rowgroup') . '><tr' . $role('row') . '>';
    for ($i = 0; $i < $width; $i++) {
        echo '<th scope="col"' . $role('columnheader') . $cell_cls($i) . '>' . $html($head[$i] ?? '') . '</th>';
    }
    echo '</tr></thead>';
}
echo '<tbody' . $role('rowgroup') . '>';
foreach ($rows as $row) {
    echo '<tr' . $role('row') . '>';
    for ($i = 0; $i < $width; $i++) {
        $label = $stack && ($head[$i] ?? '') !== '' ? ' data-label="' . $esc(strip_tags($head[$i])) . '"' : '';
        if ($i === 0 && $head_col) {
            echo '<th scope="row"' . $role('rowheader') . $cell_cls($i) . $label . '>' . $html($row[$i] ?? '') . '</th>';
        } else {
            echo '<td' . $role('cell') . $cell_cls($i) . $label . '>' . $html($row[$i] ?? '') . '</td>';
        }
    }
    echo '</tr>';
}
echo '</tbody></table>';
if (!$stack) {
    echo '</div>';
}

$head_font_style = $params->get('head_font_style');
if (!empty($head_font_style)) {
    Style::renderTypography('#' . $element->id . ' .as-table th', $head_font_style, null, $element->isRoot);
}
$content_font_style = $params->get('content_font_style');
if (!empty($content_font_style)) {
    Style::renderTypography('#' . $element->id . ' .as-table td', $content_font_style, null, $element->isRoot);
}
$head_bgcolor = Style::getColor($params->get('head_bgcolor', ''));
$element->style->child('.as-table thead')->addCss('--bs-table-bg', $head_bgcolor['light']);
$element->style_dark->child('.as-table thead')->addCss('--bs-table-bg', $head_bgcolor['dark']);
$highlight_color = Style::getColor($params->get('table_highlight_color', ''));
$element->style->child('.as-table')->addCss('--ast-highlight', $highlight_color['light']);
$element->style_dark->child('.as-table')->addCss('--ast-highlight', $highlight_color['dark']);
