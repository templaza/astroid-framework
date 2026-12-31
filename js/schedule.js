/* Astroid Framework: Schedule widget. The days as tabs, the filter by track, the plan of the visitor with a
   calendar file, and the mark on what is on at this moment. The clock of the site is used for "now", not the
   clock of the visitor. The plan stays in this browser (localStorage), nothing is sent. */
(function () {
  'use strict';

  const DAY = 1440;

  function all(selector, root) {
    return Array.prototype.slice.call(root.querySelectorAll(selector));
  }

  function read(key) {
    try {
      const list = JSON.parse(window.localStorage.getItem(key) || '[]');
      return Array.isArray(list) ? list : [];
    } catch (error) {
      return [];
    }
  }

  function write(key, list) {
    try {
      window.localStorage.setItem(key, JSON.stringify(list));
    } catch (error) {
      // The storage is switched off: the plan lasts as long as the page.
    }
  }

  // The date, the weekday (0 for Monday) and the minute of the day in the time zone of the site.
  function clock(zone, shift) {
    const date = new Date(Date.now() - (shift || 0) * 60000);
    const value = {};
    try {
      new Intl.DateTimeFormat('en-GB', {
        timeZone: zone, hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit'
      }).formatToParts(date).forEach(function (part) { value[part.type] = part.value; });
    } catch (error) {
      return null;
    }
    const day = new Date(value.year + '-' + value.month + '-' + value.day + 'T00:00:00Z');
    return { date: day.toISOString().slice(0, 10), weekday: (day.getUTCDay() + 6) % 7, minute: (parseInt(value.hour, 10) % 24) * 60 + parseInt(value.minute, 10) };
  }

  function isOn(session, now) {
    if (session.start) {
      const seconds = Date.now() / 1000;
      return seconds >= session.start && seconds < session.end;
    }
    // A week is a circle: Sunday night runs into Monday.
    const minute = now.weekday * DAY + now.minute;
    const from = session.weekday * DAY + session.from;
    const length = session.to - session.from;
    return ((minute - from) % (7 * DAY) + 7 * DAY) % (7 * DAY) < length;
  }

  function overlap(a, b) {
    if (a.start && b.start) {
      return a.start < b.end && b.start < a.end;
    }
    return !a.start && !b.start && a.weekday === b.weekday && a.from < b.to && b.from < a.to;
  }

  // ---- the calendar file ----
  function escape(text) {
    return String(text || '').replace(/([\\;,])/g, '\\$1').replace(/\r?\n/g, '\\n');
  }

  // A line of a calendar file has 75 bytes at most.
  function fold(line) {
    const encoder = new TextEncoder();
    let out = '';
    let size = 0;
    Array.from(line).forEach(function (letter) {
      const bytes = encoder.encode(letter).length;
      if (size + bytes > 74) {
        out += '\r\n ';
        size = 1;
      }
      out += letter;
      size += bytes;
    });
    return out;
  }

  function utc(seconds) {
    return new Date(seconds * 1000).toISOString().replace(/[-:]|\.\d+/g, '');
  }

  // The next day with this weekday, as the first of a series that comes back every week.
  function local(session, minutes, zone) {
    const now = clock(zone) || { date: new Date().toISOString().slice(0, 10), weekday: (new Date().getUTCDay() + 6) % 7 };
    const date = new Date(now.date + 'T00:00:00Z');
    date.setUTCDate(date.getUTCDate() + (session.weekday - now.weekday + 7) % 7);
    date.setUTCMinutes(minutes);
    return date.toISOString().slice(0, 19).replace(/[-:]/g, '');
  }

  function calendar(sessions, data) {
    const rows = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Astroid Framework//Schedule//EN', 'CALSCALE:GREGORIAN'];
    sessions.forEach(function (session) {
      rows.push('BEGIN:VEVENT', 'UID:' + session.id + '@' + window.location.hostname, 'DTSTAMP:' + utc(Date.now() / 1000));
      if (session.start) {
        rows.push('DTSTART:' + utc(session.start), 'DTEND:' + utc(session.end));
      } else {
        rows.push('DTSTART;TZID=' + data.zone + ':' + local(session, session.from, data.zone), 'DTEND;TZID=' + data.zone + ':' + local(session, session.to, data.zone), 'RRULE:FREQ=WEEKLY');
      }
      rows.push('SUMMARY:' + escape((data.event ? data.event + ': ' : '') + session.title));
      const place = [session.room, data.place].filter(Boolean).join(', ');
      if (place) { rows.push('LOCATION:' + escape(place)); }
      if (session.person) { rows.push('DESCRIPTION:' + escape(session.person)); }
      if (session.url) { rows.push('URL:' + session.url); }
      rows.push('END:VEVENT');
    });
    rows.push('END:VCALENDAR');
    return rows.map(fold).join('\r\n') + '\r\n';
  }

  function download(text, name) {
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([text], { type: 'text/calendar' }));
    link.download = (name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'schedule') + '.ics';
    link.click();
    setTimeout(function () { URL.revokeObjectURL(link.href); }, 4000);
  }

  // ---- one widget ----
  function start(root) {
    if (root.__astSchedule) { return; }
    root.__astSchedule = true;

    const data = JSON.parse(root.getAttribute('data-as-schedule'));
    const items = all('.as-sched__item', root).map(function (node) {
      const link = node.querySelector('.as-sched__title a');
      const session = JSON.parse(node.getAttribute('data-session'));
      session.url = link ? link.href : '';
      return { node: node, session: session, pick: node.querySelector('.as-sched__pick') };
    });
    const tabs = all('[role="tab"]', root);
    const tracks = all('[data-filter]', root);
    const mine = root.querySelector('.as-sched__mine');
    const save = root.querySelector('.as-sched__save');
    const say = root.querySelector('.as-sched__say');
    let chosen = read(data.store);

    function pressed(button) {
      return !!button && button.getAttribute('aria-pressed') === 'true';
    }

    function open(tab, focus) {
      tabs.forEach(function (other) {
        const on = other === tab;
        other.setAttribute('aria-selected', String(on));
        other.tabIndex = on ? 0 : -1;
        document.getElementById(other.getAttribute('aria-controls')).hidden = !on;
      });
      if (focus) { tab.focus(); }
    }

    function filter() {
      const on = tracks.filter(pressed).map(function (button) { return button.getAttribute('data-filter'); });
      const only = pressed(mine);
      items.forEach(function (item) {
        const out = (on.length > 0 && on.indexOf(item.node.getAttribute('data-track')) < 0) || (only && chosen.indexOf(item.session.id) < 0);
        item.node.classList.toggle('is-out', out);
      });
    }

    function paint() {
      const list = items.filter(function (item) { return chosen.indexOf(item.session.id) >= 0; });
      let clash = false;
      items.forEach(function (item) {
        const on = list.indexOf(item) >= 0;
        const hit = on && list.some(function (other) { return other.session.id !== item.session.id && overlap(item.session, other.session); });
        clash = clash || hit;
        item.node.classList.toggle('is-mine', on);
        item.node.classList.toggle('is-clash', hit);
        item.pick.setAttribute('aria-pressed', String(on));
      });
      const text = !list.length ? data.text.none : (list.length === 1 ? data.text.one : data.text.many.replace('%d', list.length));
      say.textContent = text + (clash ? ' ' + data.text.clash : '');
      if (!list.length) { mine.setAttribute('aria-pressed', 'false'); }
      mine.hidden = save.hidden = !list.length;
      filter();
    }

    tabs.forEach(function (tab, index) {
      tab.addEventListener('click', function () { open(tab); });
      tab.addEventListener('keydown', function (event) {
        const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
        if (step) {
          event.preventDefault();
          open(tabs[(index + (getComputedStyle(root).direction === 'rtl' ? -step : step) + tabs.length) % tabs.length], true);
        }
      });
    });
    tracks.concat(mine || []).forEach(function (button) {
      button.addEventListener('click', function () {
        button.setAttribute('aria-pressed', String(!pressed(button)));
        filter();
      });
    });

    if (say) {
      items.forEach(function (item) {
        item.pick.addEventListener('click', function () {
          // Another tab may have changed the plan in the meantime.
          chosen = read(data.store).length ? read(data.store) : chosen;
          const at = chosen.indexOf(item.session.id);
          if (at < 0) { chosen.push(item.session.id); } else { chosen.splice(at, 1); }
          write(data.store, chosen);
          // Every schedule on the page with the same plan, this one too.
          document.dispatchEvent(new CustomEvent('astroid:schedule:plan', { detail: { store: data.store, plan: chosen } }));
        });
      });
      save.addEventListener('click', function () {
        download(calendar(items.filter(function (item) { return chosen.indexOf(item.session.id) >= 0; }).map(function (item) { return item.session; }), data), data.event);
      });
      document.addEventListener('astroid:schedule:plan', function (event) {
        if (event.detail.store === data.store) {
          chosen = event.detail.plan.slice();
          paint();
        }
      });
      window.addEventListener('storage', function (event) {
        if (event.key === data.store) {
          chosen = read(data.store);
          paint();
        }
      });
      paint();
    }

    // Today first, when today is one of the days. A night belongs to the day before until the hour set in the widget.
    const today = clock(data.zone, data.night);
    if (today && tabs.length) {
      const tab = tabs.filter(function (button) {
        const day = button.getAttribute('data-day');
        return day === today.date || day === 'w' + today.weekday;
      })[0];
      if (tab) { open(tab); }
    }
    if (data.now) {
      const mark = function () {
        const now = clock(data.zone);
        items.forEach(function (item) {
          const on = (!!item.session.start || !!now) && isOn(item.session, now);
          const badge = item.node.querySelector('.as-sched__now');
          item.node.classList.toggle('is-now', on);
          if (on && !badge) {
            const label = document.createElement('span');
            label.className = 'as-sched__now';
            label.textContent = data.text.now;
            item.node.querySelector('.as-sched__meta').appendChild(label);
          } else if (!on && badge) {
            badge.remove();
          }
        });
      };
      mark();
      window.setInterval(mark, 60000);
    }
  }

  function run() {
    all('[data-as-schedule]', document).forEach(start);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', run);
  } else {
    run();
  }
})();
