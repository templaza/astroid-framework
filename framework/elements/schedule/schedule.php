<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 * DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 * You can easily override all files under /astroid/ folder.
 * Just copy the file to JROOT/media/templates/site/{YOUR_TEMPLATE_NAME}/astroid/elements/schedule/schedule.php folder to create and override
 */

// No direct access.
defined('_JEXEC') or die;

use Astroid\Framework;
use Astroid\Helper\Media;
use Astroid\Helper\Style;
use Astroid\Helper\SubForm;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

extract($displayData);

$esc        = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$safe_url   = static fn ($url) => preg_match('#^\s*(javascript|data|vbscript):#i', (string) $url) ? '' : trim((string) $url);
$option     = static function ($name, array $allowed) use ($params) {
    $value = $params->get($name, $allowed[0]);
    return in_array($value, $allowed, true) ? $value : $allowed[0];
};

// The sessions: those of the sub form, then one for each line of the text field.
$rows = [];
foreach ((new SubForm($params->get('sc_items', '')))->getData() as $item) {
    $row = [];
    foreach (['day', 'start', 'end', 'room', 'title', 'track', 'person', 'link', 'text', 'image'] as $name) {
        $row[$name] = trim((string) $item->params->get('sci_' . $name, ''));
    }
    $rows[] = $row;
}
foreach (preg_split('/[\r\n]+/', (string) $params->get('sc_lines', '')) as $line) {
    if (trim($line) === '') {
        continue;
    }
    $cells  = array_pad(array_map('trim', explode('|', $line)), 7, '');
    $times  = array_pad(preg_split('/\s*[-–—]\s*/u', $cells[1], 2), 2, '');
    $rows[] = ['day' => $cells[0], 'start' => $times[0], 'end' => $times[1], 'room' => $cells[2], 'title' => $cells[3], 'track' => $cells[4], 'person' => $cells[5], 'link' => $cells[6], 'text' => '', 'image' => ''];
}

// A day is a date, or a weekday for a timetable that comes back every week. Index 0 is Monday, as in the script.
$weekdays   = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY'];
$day_key    = static function (string $value) use ($weekdays): ?string {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?!\d)/', $value, $match)) {
        return checkdate((int) $match[2], (int) $match[3], (int) $match[1]) ? $match[0] : null;
    }
    $value = mb_strtolower($value);
    foreach ($weekdays as $index => $name) {
        if ($value !== '' && in_array($value, [strtolower($name), strtolower(substr($name, 0, 3)), mb_strtolower(Text::_($name)), mb_strtolower(Text::_(substr($name, 0, 3)))], true)) {
            return 'w' . $index;
        }
    }
    return null;
};
// Minutes of the day. Times can be written as 9, 9:00, 9.00, 9am or 9:00 PM, also after a date.
$minute     = static function (string $value): ?int {
    $value = preg_replace('/^\d{4}-\d{2}-\d{2}[T\s]+/', '', $value);
    if (!preg_match('/^(\d{1,2})(?:[:.](\d{2}))?(?::\d{2})?\s*([ap]\.?m\.?)?$/i', $value, $match)) {
        return null;
    }
    $hour = (int) $match[1];
    $half = strtolower($match[3] ?? '');
    if ($half !== '') {
        if ($hour < 1 || $hour > 12) {
            return null;
        }
        $hour = $hour % 12 + ($half[0] === 'p' ? 12 : 0);
    }
    $minutes = $hour * 60 + (int) ($match[2] ?? 0);
    return (int) ($match[2] ?? 0) > 59 || $minutes > 1440 ? null : $minutes;
};

$zone       = (string) Factory::getApplication()->get('offset', 'UTC');
try {
    $timezone = new \DateTimeZone($zone);
} catch (\Exception $error) {
    $zone     = 'UTC';
    $timezone = new \DateTimeZone('UTC');
}
$night      = max(0, min(10, (int) $params->get('sc_night', 0))) * 60;
$sessions   = [];
foreach ($rows as $row) {
    $day    = $day_key($row['day']);
    $from   = $minute($row['start']);
    if ($day === null || $from === null || $row['title'] === '') {
        continue;
    }
    // After midnight a session can still belong to the evening before.
    $from  += $from < $night ? 1440 : 0;
    $to     = $minute($row['end']);
    $open   = $to === null;
    if ($open) {
        $to  = $from + 30;
    } else {
        while ($to <= $from) {
            $to += 1440;
        }
    }
    $session = ['key' => $day, 'from' => $from, 'to' => $to, 'open' => $open] + $row;
    // Two sessions with the same words at the same time are the same session in the plan of the visitor.
    $session['id'] = substr(md5(implode('|', [$day, $from, $row['room'], $row['title']])), 0, 10);
    if ($day[0] !== 'w') {
        $midnight = static fn (int $minutes) => (new \DateTime($day . ' 00:00:00', $timezone))->modify('+' . intdiv($minutes, 1440) . ' days')->setTime(intdiv($minutes % 1440, 60), $minutes % 60)->getTimestamp();
        $session['start_at'] = $midnight($from);
        $session['end_at']   = $midnight($to);
    }
    $sessions[] = $session;
}
if (!count($sessions)) {
    return false;
}

// Rooms and tracks keep the order in which they are entered, days and sessions follow the clock.
$rooms      = array_values(array_unique(array_filter(array_column($sessions, 'room'), 'strlen')));
$tracks     = [];
$palette    = ['var(--bs-primary)', 'var(--bs-success)', 'var(--bs-warning)', 'var(--bs-danger)', 'var(--bs-info)', 'var(--bs-secondary)'];
foreach (array_unique(array_filter(array_column($sessions, 'track'), 'strlen')) as $track) {
    $tracks[$track] = $palette[count($tracks) % count($palette)];
}
foreach (preg_split('/[\r\n]+/', (string) $params->get('sc_tracks', '')) as $line) {
    $cells = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
    if (isset($tracks[$cells[0]]) && preg_match('/^(#[0-9a-f]{3,8}|[a-z]+|(rgba?|hsla?|var)\([-\w\s.,%\/]+\))$/i', $cells[1])) {
        $tracks[$cells[0]] = $cells[1];
    }
}
usort($sessions, static fn ($a, $b) => [$a['key'][0] === 'w' ? 0 : 1, $a['key'], $a['from'], $a['to']] <=> [$b['key'][0] === 'w' ? 0 : 1, $b['key'], $b['from'], $b['to']]);
$days       = [];
foreach ($sessions as $session) {
    $days[$session['key']][] = $session;
}

$layout     = $option('sc_layout', ['rooms', 'lanes', 'days', 'list']);
$tabs       = $layout !== 'days' && count($days) > 1 && (int) $params->get('sc_tabs', 1) === 1;
$plan       = (int) $params->get('sc_plan', 0) === 1;
$filter     = (int) $params->get('sc_filter', 1) === 1 && count($tracks) > 1;
$title_tag  = $option('sc_title_tag', ['h4', 'h3', 'h5', 'h6', 'div']);
$event      = trim((string) $params->get('sc_event', ''));
$twelve     = $params->get('sc_time', '24') === '12';
$clock      = static function (int $minutes) use ($twelve): string {
    $hour   = intdiv($minutes, 60) % 24;
    $rest   = str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    if (!$twelve) {
        return str_pad((string) $hour, 2, '0', STR_PAD_LEFT) . ':' . $rest;
    }
    return (($hour % 12) ?: 12) . ':' . $rest . ' ' . ($hour < 12 ? 'AM' : 'PM');
};
$day_name   = static fn (string $key) => $key[0] === 'w' ? Text::_($weekdays[(int) $key[1]]) : (new Date($key . ' 12:00:00', 'UTC'))->format(Text::_('ASTROID_WIDGET_SCHEDULE_DATE_FORMAT'), false, true);
$show_now   = (int) $params->get('sc_now', 1) === 1;
if ($tabs || $plan || $filter || $show_now) {
    Framework::getDocument()->loadSchedule();
}

$card       = static function (array $session, string $style = '') use ($esc, $safe_url, $clock, $title_tag, $tracks, $plan): string {
    $link   = $safe_url($session['link']);
    $title  = $esc($session['title']);
    $data   = ['id' => $session['id'], 'title' => $session['title'], 'room' => $session['room'], 'person' => $session['person'], 'from' => $session['from'], 'to' => $session['to']];
    $data  += isset($session['start_at']) ? ['start' => $session['start_at'], 'end' => $session['end_at']] : ['weekday' => (int) $session['key'][1]];
    $style .= $session['track'] !== '' ? '--as-sched-track:' . $tracks[$session['track']] . ';' : '';

    $html   = '<article class="as-sched__item' . ($session['track'] !== '' ? ' as-sched__item--track' : '') . '" data-track="' . $esc($session['track']) . '" data-session="' . $esc(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"' . ($style !== '' ? ' style="' . $esc($style) . '"' : '') . '>';
    $html  .= '<p class="as-sched__meta"><span class="as-sched__time">' . $clock($session['from']) . ($session['open'] ? '' : ' – ' . $clock($session['to'])) . '</span>';
    $html  .= $session['room'] !== '' ? ' <span class="as-sched__room">' . $esc($session['room']) . '</span>' : '';
    $html  .= '</p>';
    $html  .= '<' . $title_tag . ' class="as-sched__title">' . ($link !== '' ? '<a href="' . $esc($link) . '">' . $title . '</a>' : $title) . '</' . $title_tag . '>';
    if ($session['text'] !== '') {
        $html .= '<p class="as-sched__text">' . nl2br($esc($session['text'])) . '</p>';
    }
    if ($session['person'] !== '' || $session['image'] !== '') {
        $html .= '<p class="as-sched__person">' . ($session['image'] !== '' ? '<img src="' . $esc(Media::getMediaPath($session['image'])) . '" alt="" loading="lazy">' : '') . $esc($session['person']) . '</p>';
    }
    if ($session['track'] !== '') {
        $html .= '<p class="as-sched__track">' . $esc($session['track']) . '</p>';
    }
    if ($plan) {
        $html .= '<button type="button" class="as-sched__pick" aria-pressed="false" aria-label="' . $esc(Text::sprintf('ASTROID_WIDGET_SCHEDULE_PICK', $session['title'])) . '"><i class="fa-regular fa-star" aria-hidden="true"></i><i class="fa-solid fa-star" aria-hidden="true"></i></button>';
    }
    return $html . '</article>';
};

/**
 * Places the sessions on a grid of equal parts of an hour. $groups is the list of rooms or days that stand side by side.
 * Sessions of one group that overlap get a track of their own, so that none covers another.
 */
$grid       = static function (array $list, array $groups, callable $group_of, callable $name_of, bool $lanes, bool $by_day) use ($card, $clock, $esc): string {
    $from   = intdiv(min(array_column($list, 'from')), 60) * 60;
    $to     = (int) ceil(max(array_column($list, 'to')) / 60) * 60;
    // The largest part of an hour that every session starts and ends on, but not smaller than five minutes.
    $slot   = 60;
    foreach ($list as $session) {
        foreach ([$session['from'], $session['to']] as $time) {
            while ($slot > 5 && $time % $slot !== 0) {
                $slot = [60 => 30, 30 => 15, 15 => 5][$slot];
            }
        }
    }
    $line   = static fn (int $minutes) => (int) round(($minutes - $from) / $slot) + 2;
    $place  = static fn (string $time, string $group) => $lanes ? 'grid-column:' . $time . ';grid-row:' . $group . ';' : 'grid-row:' . $time . ';grid-column:' . $group . ';';
    $html   = '';
    $all    = [];
    $at     = 2;
    foreach ($groups as $group) {
        $ends   = [];
        $cards  = [];
        foreach ($list as $index => $session) {
            if ($group_of($session) !== $group) {
                continue;
            }
            $sub = 0;
            while (isset($ends[$sub]) && $ends[$sub] > $session['from']) {
                $sub++;
            }
            $ends[$sub] = $session['to'];
            $cards[$index] = $card($session, $place($line($session['from']) . '/' . max($line($session['from']) + 1, $line($session['to'])), (string) ($at + $sub)));
        }
        $span   = max(1, count($ends));
        $html  .= '<p class="as-sched__head" style="' . $place('1', $at . '/span ' . $span) . '">' . $esc($name_of($group)) . '</p>';
        // Days follow each other in the code, rooms are mixed by the clock: that is the list on a small screen.
        if ($by_day) {
            $html .= implode('', $cards);
        } else {
            $all  += $cards;
        }
        $at    += $span;
    }
    ksort($all);
    $html  .= implode('', $all);
    $ticks  = '';
    for ($hour = $from; $hour < $to; $hour += 60) {
        $ticks .= '<span class="as-sched__tick" aria-hidden="true" style="' . $place((string) $line($hour), '1/-1') . '"><span>' . $clock($hour) . '</span></span>';
    }
    // An hour in which nothing starts or runs takes little room when the hours run down.
    $sizes  = [];
    for ($hour = $from; $hour < $to; $hour += 60) {
        $busy    = count(array_filter($list, static fn ($session) => $session['from'] < $hour + 60 && $session['to'] > $hour)) > 0;
        $sizes[] = 'repeat(' . intdiv(60, $slot) . ',minmax(calc(var(--as-sched-' . ($busy ? 'hour' : 'idle') . ')*' . round($slot / 60, 4) . '),auto))';
    }
    return '<div class="as-sched__scroll" tabindex="0" role="group" aria-label="' . $esc(Text::_('ASTROID_WIDGET_SCHEDULE_LABEL')) . '"><div class="as-sched__grid" style="--as-sched-groups:' . ($at - 2) . ';--as-sched-slots:' . intdiv($to - $from, $slot) . ';--as-sched-part:' . round($slot / 60, 4) . ';--as-sched-rows:' . implode(' ', $sizes) . '">' . $ticks . $html . '</div></div>';
};

$data       = [
    'zone'  => $zone,
    'night' => $night,
    'now'   => $show_now,
    'event' => $event,
    'place' => trim((string) $params->get('sc_place', '')),
    // The same event on two pages shares one plan.
    'store' => 'astroid.schedule.' . ($event !== '' ? substr(md5($event), 0, 10) : $element->id),
    'text'  => [
        'none'  => Text::_('ASTROID_WIDGET_SCHEDULE_PLAN_NONE'),
        'one'   => Text::_('ASTROID_WIDGET_SCHEDULE_PLAN_ONE'),
        'many'  => Text::_('ASTROID_WIDGET_SCHEDULE_PLAN_MANY'),
        'clash' => Text::_('ASTROID_WIDGET_SCHEDULE_PLAN_CLASH'),
        'now'   => Text::_('ASTROID_WIDGET_SCHEDULE_ON_NOW'),
    ],
];
echo '<div class="as-sched as-sched--' . $layout . ($plan ? ' as-sched--plan' : '') . '" data-as-schedule="' . $esc(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '">';

if ($tabs || $filter || $plan) {
    echo '<div class="as-sched__bar">';
    if ($tabs) {
        echo '<div class="as-sched__tabs" role="tablist" aria-label="' . $esc(Text::_('ASTROID_WIDGET_SCHEDULE_DAYS')) . '">';
        foreach (array_keys($days) as $index => $key) {
            $id = $element->id . '-day-' . $index;
            echo '<button type="button" class="as-sched__button" role="tab" id="' . $id . '-tab" aria-controls="' . $id . '" data-day="' . $key . '" aria-selected="' . ($index ? 'false" tabindex="-1' : 'true') . '">' . $esc($day_name($key)) . '</button>';
        }
        echo '</div>';
    }
    if ($filter) {
        echo '<div class="as-sched__tracks" role="group" aria-label="' . $esc(Text::_('ASTROID_WIDGET_SCHEDULE_TRACKS_LABEL')) . '">';
        foreach ($tracks as $track => $color) {
            echo '<button type="button" class="as-sched__button" aria-pressed="false" data-filter="' . $esc($track) . '" style="' . $esc('--as-sched-track:' . $color) . '">' . $esc($track) . '</button>';
        }
        echo '</div>';
    }
    if ($plan) {
        echo '<div class="as-sched__plan"><p class="as-sched__say" aria-live="polite">' . $esc(Text::_('ASTROID_WIDGET_SCHEDULE_PLAN_NONE')) . '</p>';
        echo '<button type="button" class="as-sched__button as-sched__mine" aria-pressed="false" hidden>' . $esc(Text::_('ASTROID_WIDGET_SCHEDULE_PLAN_MINE')) . '</button>';
        echo '<button type="button" class="as-sched__button as-sched__save" hidden>' . $esc(Text::_('ASTROID_WIDGET_SCHEDULE_PLAN_SAVE')) . '</button></div>';
    }
    echo '</div>';
}
if ($tabs) {
    // Without a script all days stand below each other.
    echo '<noscript><style>#' . $element->id . ' .as-sched__day[hidden]{display:block!important}</style></noscript>';
}

if ($layout === 'days') {
    echo $grid($sessions, array_keys($days), static fn ($session) => $session['key'], $day_name, false, true);
} else {
    foreach (array_keys($days) as $index => $key) {
        $id = $element->id . '-day-' . $index;
        echo '<section class="as-sched__day" id="' . $id . '"' . ($tabs ? ' role="tabpanel" aria-labelledby="' . $id . '-tab"' . ($index ? ' hidden' : '') : '') . '>';
        if (!$tabs) {
            echo '<p class="as-sched__date">' . $esc($day_name($key)) . '</p>';
        }
        if ($layout === 'list') {
            echo '<div class="as-sched__list">' . implode('', array_map($card, $days[$key])) . '</div>';
        } else {
            $here   = array_column($days[$key], 'room');
            $groups = array_values(array_filter($rooms, static fn ($room) => in_array($room, $here, true)));
            // Sessions without a room, such as a break, stand in a column of their own at the end.
            if (in_array('', $here, true)) {
                $groups[] = '';
            }
            echo $grid($days[$key], $groups, static fn ($session) => $session['room'], static fn ($room) => $room, $layout === 'lanes', false);
        }
        echo '</section>';
    }
}
echo '</div>';

$color = Style::getColor($params->get('sc_card_bg', ''));
$element->style->child('.as-sched')->addCss('--as-sched-bg', $color['light']);
$element->style_dark->child('.as-sched')->addCss('--as-sched-bg', $color['dark']);
foreach (['sc_title_font' => '.as-sched__title', 'sc_meta_font' => '.as-sched__meta'] as $name => $selector) {
    $font_style = $params->get($name);
    if (!empty($font_style)) {
        Style::renderTypography('#' . $element->id . ' ' . $selector, $font_style, null, $element->isRoot);
    }
}
