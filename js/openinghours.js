/* Astroid Framework: Opening Hours widget. Says whether the place is open at this moment and when that
   changes, and marks the row of today. The clock of the site is used, not the clock of the visitor. */
(function () {
  'use strict';

  const DAY = 1440;

  // The date and the minute of the day in the time zone of the site.
  function now(zone) {
    let parts = null;
    try {
      parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: zone, hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit'
      }).formatToParts(new Date());
    } catch (error) {
      parts = null;
    }
    const value = {};
    if (parts) {
      parts.forEach(function (part) { value[part.type] = parseInt(part.value, 10); });
    } else {
      // A zone that this browser does not know: the clock of the visitor is the best there is.
      const date = new Date();
      value.year = date.getFullYear(); value.month = date.getMonth() + 1; value.day = date.getDate();
      value.hour = date.getHours(); value.minute = date.getMinutes();
    }
    return { year: value.year, month: value.month, day: value.day, minute: (value.hour % 24) * 60 + value.minute };
  }

  // The day that is a number of days away: its date as YYYY-MM-DD and its weekday, 0 for Monday.
  function day(today, offset) {
    const date = new Date(Date.UTC(today.year, today.month - 1, today.day + offset));
    return { date: date.toISOString().slice(0, 10), weekday: (date.getUTCDay() + 6) % 7 };
  }

  function clock(minutes, twelve) {
    const hour = Math.floor(minutes / 60) % 24;
    const minute = String(minutes % 60).padStart(2, '0');
    if (!twelve) {
      return String(hour).padStart(2, '0') + ':' + minute;
    }
    return (hour % 12 || 12) + ':' + minute + ' ' + (hour < 12 ? 'AM' : 'PM');
  }

  // The opening times of a day: those of a special day come before those of the week.
  function times(data, when) {
    const special = data.special || {};
    if (Object.prototype.hasOwnProperty.call(special, when.date)) {
      return special[when.date] || [];
    }
    return (data.days || [])[when.weekday] || [];
  }

  function state(data, today) {
    const minute = today.minute;
    let until = null;
    // Open now: in a part of today, or in a part of yesterday that runs past midnight.
    times(data, day(today, 0)).forEach(function (part) {
      if (minute >= part[0] && minute < part[1]) { until = Math.max(until === null ? 0 : until, part[1]); }
    });
    times(data, day(today, -1)).forEach(function (part) {
      if (minute + DAY >= part[0] && minute + DAY < part[1]) { until = Math.max(until === null ? 0 : until, part[1] - DAY); }
    });
    if (until !== null) {
      // Hours that go on at the moment of closing, 00:00-24:00 on the days that follow for one, count as one stretch.
      for (let round = 0; round < 8; round++) {
        const offset = Math.floor(until / DAY);
        const rest = until - offset * DAY;
        let longer = until;
        [0, -1].forEach(function (back) {
          times(data, day(today, offset + back)).forEach(function (part) {
            const from = part[0] + back * DAY;
            const to = part[1] + back * DAY;
            if (rest >= from && rest < to) { longer = Math.max(longer, offset * DAY + to); }
          });
        });
        if (longer === until) { break; }
        until = longer;
      }
      // Open for a day or longer: there is no closing time worth telling.
      return { open: true, until: until - minute >= DAY ? null : until };
    }
    // Closed: the next time that the doors open, in the two weeks to come.
    for (let offset = 0; offset < 15; offset++) {
      const when = day(today, offset);
      const next = times(data, when).filter(function (part) { return offset > 0 || part[0] > minute; })[0];
      if (next) {
        return { open: false, offset: offset, weekday: when.weekday, from: next[0] };
      }
    }
    return { open: false, offset: -1 };
  }

  function update(root) {
    const data = root.__astHours;
    const today = now(data.zone);
    const date = day(today, 0);
    const text = data.text || {};

    if (data.status) {
      const status = root.querySelector('.as-hours__status');
      const result = state(data, today);
      let next = '';
      if (result.open) {
        next = result.until === null ? '' : (text.until || '').replace('%s', clock(result.until, data.twelve));
      } else if (result.offset === 0) {
        next = (text.today || '').replace('%s', clock(result.from, data.twelve));
      } else if (result.offset === 1) {
        next = (text.tomorrow || '').replace('%s', clock(result.from, data.twelve));
      } else if (result.offset > 1) {
        next = (text.day || '').replace('%1$s', (data.names || [])[result.weekday] || '').replace('%2$s', clock(result.from, data.twelve));
      }
      root.classList.toggle('is-open', result.open);
      root.classList.toggle('is-closed', !result.open);
      if (status) {
        const state = status.querySelector('.as-hours__state');
        const after = status.querySelector('.as-hours__next');
        const label = result.open ? text.open : text.closed;
        if (state.textContent !== label) { state.textContent = label; }
        if (after.textContent !== next) { after.textContent = next; }
        status.hidden = false;
      }
    }

    // A special day that has passed leaves the list, also on a page that comes from a cache.
    let special = false;
    root.querySelectorAll('.as-hours__row[data-date]').forEach(function (row) {
      const value = row.getAttribute('data-date');
      row.hidden = value < date.date;
      row.classList.toggle('is-today', data.today && value === date.date);
      special = special || value === date.date;
    });
    const list = root.querySelector('.as-hours__special');
    if (list) {
      list.hidden = !list.querySelector('.as-hours__row:not([hidden])');
    }
    root.querySelectorAll('.as-hours__row[data-days]').forEach(function (row) {
      const mine = row.getAttribute('data-days').split(',').indexOf(String(date.weekday)) !== -1;
      row.classList.toggle('is-today', !!data.today && mine && !special);
    });
  }

  function init(root) {
    if (!root || root.__astHours) { return; }
    try {
      root.__astHours = JSON.parse(root.getAttribute('data-as-hours') || '{}');
    } catch (error) {
      return;
    }
    update(root);
    // The state changes with the clock: look again twice a minute while the widget is on the page.
    const timer = window.setInterval(function () {
      if (!document.body.contains(root)) {
        window.clearInterval(timer);
        return;
      }
      update(root);
    }, 30000);
  }

  function initAll(scope) {
    (scope || document).querySelectorAll('.as-hours[data-as-hours]').forEach(init);
  }

  // Public API
  window.AstroidOpeningHours = { init: init, initAll: initAll };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { initAll(); });
  } else {
    initAll();
  }
})();
