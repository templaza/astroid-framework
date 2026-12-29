<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 * DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 * You can easily override all files under /astroid/ folder.
 * Just copy the file to JROOT/media/templates/site/{YOUR_TEMPLATE_NAME}/astroid/elements/opening_hours/opening_hours.php folder to create and override
 */

// No direct access.
defined('_JEXEC') or die;

use Astroid\Framework;
use Astroid\Helper\Style;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

extract($displayData);

$esc    = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

// "09:00-12:30, 14:00-18:00 = Anna" becomes [[540, 750, ''], [840, 1080, 'Anna']], in minutes of the day.
// A part that ends before it starts runs into the next day: 22:00-02:00 is [1320, 1560]. Times can be
// written as 9, 9:00, 9.00, 9am or 9:00 PM.
$minute = static function (string $hour, string $minute, string $half): ?int {
    $hour   = (int) $hour;
    $minute = (int) $minute;
    if ($half !== '') {
        if ($hour < 1 || $hour > 12) {
            return null;
        }
        $hour = $hour % 12 + (strtolower($half[0]) === 'p' ? 12 : 0);
    }
    return $minute > 59 || $hour * 60 + $minute > 1440 ? null : $hour * 60 + $minute;
};
$parse  = static function ($value) use ($minute): array {
    $list = [];
    $time = '(\d{1,2})(?:[:.](\d{2}))?\s*([ap]\.?m\.?)?';
    foreach (preg_split('/[,;\r\n]+/', (string) $value) as $part) {
        if (!preg_match('/^\s*' . $time . '\s*(?:-|–|—)\s*' . $time . '\s*(?:=\s*(.*?))?\s*$/iu', $part, $match)) {
            continue;
        }
        $from   = $minute($match[1], $match[2] ?? '', $match[3] ?? '');
        $to     = $minute($match[4], $match[5] ?? '', $match[6] ?? '');
        if ($from === null || $to === null || $from > 1439) {
            continue;
        }
        $list[] = [$from, $to <= $from ? $to + 1440 : $to, trim((string) ($match[7] ?? ''))];
    }
    usort($list, static fn ($a, $b) => $a[0] <=> $b[0]);
    return $list;
};

// Index 0 is Monday, as in the script.
$keys   = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
$names  = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY'];
$days   = [];
$empty  = true;
foreach ($keys as $index => $key) {
    $days[$index] = $parse($params->get('oh_' . $key, ''));
    $empty = $empty && !count($days[$index]);
}

// Special days: "2027-12-24 | 09:00-13:00 | Christmas Eve". Without times the day is closed.
$zone       = (string) Factory::getApplication()->get('offset', 'UTC');
try {
    $today  = (new \DateTime('now', new \DateTimeZone($zone)))->format('Y-m-d');
} catch (\Exception $error) {
    $zone   = 'UTC';
    $today  = gmdate('Y-m-d');
}
$special    = [];
foreach (preg_split('/[\r\n]+/', (string) $params->get('oh_special', '')) as $line) {
    $cells  = array_map('trim', explode('|', $line));
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $cells[0], $match) || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
        continue;
    }
    $special[$cells[0]] = ['times' => $parse($cells[1] ?? ''), 'note' => (string) ($cells[2] ?? '')];
}
ksort($special);

if ($empty && !count($special)) {
    return false;
}

$twelve     = $params->get('oh_time', '24') === '12';
$clock      = static function (int $minutes) use ($twelve): string {
    $hour    = intdiv($minutes, 60) % 24;
    $minute  = str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    if (!$twelve) {
        return str_pad((string) $hour, 2, '0', STR_PAD_LEFT) . ':' . $minute;
    }
    return (($hour % 12) ?: 12) . ':' . $minute . ' ' . ($hour < 12 ? 'AM' : 'PM');
};
$closed     = trim((string) $params->get('oh_closed', ''));
$closed     = $closed !== '' ? $closed : Text::_('ASTROID_WIDGET_OPENING_HOURS_CLOSED');
$times      = static function (array $list) use ($clock, $closed, $esc): string {
    if (!count($list)) {
        return '<span class="as-hours__time">' . $esc($closed) . '</span>';
    }
    $html = '';
    foreach ($list as $part) {
        // From midnight to midnight is said in words.
        $html .= '<span class="as-hours__time">' . ($part[0] === 0 && $part[1] === 1440 ? $esc(Text::_('ASTROID_WIDGET_OPENING_HOURS_ALL_DAY')) : $clock($part[0]) . ' – ' . $clock($part[1]));
        $html .= $part[2] !== '' ? ' <span class="as-hours__who">' . $esc($part[2]) . '</span>' : '';
        $html .= '</span>';
    }
    return $html;
};

// The rows: one for each day, or one for each run of days with the same times.
$order      = $params->get('oh_first', 'monday') === 'sunday' ? [6, 0, 1, 2, 3, 4, 5] : [0, 1, 2, 3, 4, 5, 6];
$group      = (int) $params->get('oh_group', 0) === 1;
$rows       = [];
foreach ($order as $index) {
    $last = count($rows) - 1;
    if ($group && $last >= 0 && $rows[$last]['times'] === $days[$index]) {
        $rows[$last]['days'][] = $index;
        continue;
    }
    $rows[] = ['days' => [$index], 'times' => $days[$index]];
}

$status     = (int) $params->get('oh_status', 1) === 1;
$mark_today = (int) $params->get('oh_today', 1) === 1;
$data       = [
    'zone'      => $zone,
    'twelve'    => $twelve,
    'status'    => $status,
    'today'     => $mark_today,
    'days'      => $days,
    'special'   => array_map(static fn ($day) => $day['times'], $special),
    'names'     => array_map(static fn ($name) => Text::_($name), $names),
    'text'      => [
        'open'      => Text::_('ASTROID_WIDGET_OPENING_HOURS_OPEN_NOW'),
        'closed'    => Text::_('ASTROID_WIDGET_OPENING_HOURS_CLOSED_NOW'),
        'until'     => Text::_('ASTROID_WIDGET_OPENING_HOURS_UNTIL'),
        'today'     => Text::_('ASTROID_WIDGET_OPENING_HOURS_OPENS_TODAY'),
        'tomorrow'  => Text::_('ASTROID_WIDGET_OPENING_HOURS_OPENS_TOMORROW'),
        'day'       => Text::_('ASTROID_WIDGET_OPENING_HOURS_OPENS_DAY'),
    ],
];
if ($status || $mark_today) {
    Framework::getDocument()->loadOpeningHours();
}

$class      = 'as-hours' . ((int) $params->get('oh_divider', 1) === 1 ? ' as-hours--divider' : '');
echo '<div class="' . $class . '" data-as-hours="' . $esc(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '">';
if ($status) {
    // Filled in by openinghours.js, with the time of the site and not of the visitor.
    echo '<p class="as-hours__status" hidden><span class="as-hours__state"></span> <span class="as-hours__next"></span></p>';
}
if (!$empty) {
    echo '<dl class="as-hours__list">';
    foreach ($rows as $row) {
        $first  = Text::_($names[$row['days'][0]]);
        $label  = count($row['days']) > 1 ? $first . ' – ' . Text::_($names[end($row['days'])]) : $first;
        echo '<div class="as-hours__row' . (!count($row['times']) ? ' as-hours__row--closed' : '') . '" data-days="' . implode(',', $row['days']) . '">';
        echo '<dt class="as-hours__day">' . $esc($label) . '</dt><dd class="as-hours__times">' . $times($row['times']) . '</dd></div>';
    }
    echo '</dl>';
}
// The special days that are still to come. The script hides those that have passed on a cached page.
$coming     = array_slice(array_filter($special, static fn ($date) => $date >= $today, ARRAY_FILTER_USE_KEY), 0, 10, true);
if (count($coming)) {
    echo '<dl class="as-hours__list as-hours__special">';
    foreach ($coming as $date => $day) {
        $name   = (new Date($date . ' 12:00:00', 'UTC'))->format(Text::_('DATE_FORMAT_LC3'), false, true);
        echo '<div class="as-hours__row' . (!count($day['times']) ? ' as-hours__row--closed' : '') . '" data-date="' . $date . '">';
        echo '<dt class="as-hours__day">' . $esc($name) . ($day['note'] !== '' ? ' <span class="as-hours__note">' . $esc($day['note']) . '</span>' : '') . '</dt>';
        echo '<dd class="as-hours__times">' . $times($day['times']) . '</dd></div>';
    }
    echo '</dl>';
}
echo '</div>';

$hours      = $element->style->child('.as-hours');
$hours_dark = $element->style_dark->child('.as-hours');
foreach (['oh_open_color' => '--as-hours-open', 'oh_closed_color' => '--as-hours-closed', 'oh_today_bg' => '--as-hours-today-bg'] as $name => $property) {
    $color = Style::getColor($params->get($name, ''));
    $hours->addCss($property, $color['light']);
    $hours_dark->addCss($property, $color['dark']);
}
foreach (['oh_status_font' => '.as-hours__status', 'oh_day_font' => '.as-hours__day', 'oh_time_font' => '.as-hours__times'] as $name => $selector) {
    $font_style = $params->get($name);
    if (!empty($font_style)) {
        Style::renderTypography('#' . $element->id . ' ' . $selector, $font_style, null, $element->isRoot);
    }
}
