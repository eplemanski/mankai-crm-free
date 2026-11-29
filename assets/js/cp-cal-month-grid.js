(function() {
  "use strict";
  function eventHtml(ev, o) {
    const blocked = ev.type === "blocked";
    let cls = blocked ? "cp-cal-evt cp-cal-evt--blocked" : "cp-cal-evt";
    if (!blocked && (ev.conflict_codes || []).length) {
      cls += " cp-cal-evt--conflict";
    }
    if (!blocked && o.matchesSearch(ev)) {
      cls += " cp-cal-evt--search-hit";
    }
    const style = blocked ? "" : "background:" + (ev.color || "#525252") + ";";
    return '<div class="' + cls + '" style="' + o.escAttr(style) + '" data-event-id="' + o.escAttr(String(ev.id)) + '" data-event-type="' + o.escAttr(String(ev.type)) + '">' + o.eventInner(ev) + "</div>";
  }
  function otherDayHtml(n) {
    return '<div class="cp-cal-day cp-cal-day--other"><div class="cp-cal-day__hdr"><span class="cp-cal-day__num">' + n + "</span></div></div>";
  }
  function dayHeadHtml(day, ds, past, closed, o) {
    const s = o.strings;
    let out = '<div class="cp-cal-day__hdr"><button type="button" class="cp-cal-day__num" data-cal-open-day="' + ds + '" aria-label="' + o.escAttr(String(s.openDay).replace("%s", o.label(ds))) + '">' + day.getDate() + "</button>";
    if (closed) {
      out += '<span class="cp-cal-day__closed">' + o.escHtml(s.closed) + "</span>";
    }
    out += '<span class="cp-cal-day__tools">';
    if (!past) {
      out += '<button type="button" class="cp-cal-day__add" data-cal-add-day="' + ds + '" aria-label="' + o.escAttr(String(s.addOn).replace("%s", o.label(ds))) + '">+</button>';
    }
    if (o.ghSunSvg) {
      out += '<button type="button" class="cp-cal-day__sun" data-gh-date="' + ds + '" title="' + o.escAttr(s.goldenHour) + '">' + o.ghSunSvg + "</button>";
    }
    return out + "</span></div>";
  }
  function dayHtml(day, o) {
    const ds = o.fmtDate(day);
    const past = ds < o.today;
    const closed = !o.isAvailableDay(o.dayFull[day.getDay()]);
    const events = o.eventsOnDate(ds);
    const cls = "cp-cal-day" + (ds === o.today ? " cp-cal-day--today" : "") + (past ? " cp-cal-day--past" : " cp-cal-day--bookable") + (closed ? " cp-cal-day--unavail" : "");
    let out = '<div class="' + cls + '" data-date="' + ds + '"' + (past ? ' data-cal-past="1"' : "") + ">" + dayHeadHtml(day, ds, past, closed, o) + '<div class="cp-cal-day__evts">';
    for (let i = 0; i < Math.min(events.length, 3); i++) {
      out += eventHtml(events[i], o);
    }
    if (events.length > 3) {
      out += '<button type="button" class="cp-cal-day__more" data-cal-open-day="' + ds + '">' + o.escHtml(
        String(o.strings.more).replace(
          /%d/g,
          String(events.length - 3)
        )
      ) + "</button>";
    }
    return out + "</div></div>";
  }
  function html(o) {
    const first = new Date(o.y, o.m, 1);
    const daysInMonth = new Date(o.y, o.m + 1, 0).getDate();
    const lead = window.MankaiCalWeekClock.column(first.getDay());
    const prevDays = new Date(o.y, o.m, 0).getDate();
    let out = '<div class="cp-cal-month-scroll"><div class="cp-cal-month">';
    for (let i = 0; i < 7; i++) {
      out += '<div class="cp-cal-month-head">' + o.escHtml(o.heads[i]) + "</div>";
    }
    for (let p = lead - 1; p >= 0; p--) {
      out += otherDayHtml(prevDays - p);
    }
    for (let d = 1; d <= daysInMonth; d++) {
      out += dayHtml(new Date(o.y, o.m, d), o);
    }
    const trail = (7 - (lead + daysInMonth) % 7) % 7;
    for (let r = 1; r <= trail; r++) {
      out += otherDayHtml(r);
    }
    return out + "</div></div>";
  }
  window.MankaiCalMonthGrid = { html };
})();
