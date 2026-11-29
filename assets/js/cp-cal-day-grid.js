(function() {
  "use strict";
  const DAY_SLOT = 56;
  const GUTTER = 68;
  const DEFAULT_FIRST_HOUR = 6;
  const DEFAULT_LAST_HOUR = 22;
  function pad(n) {
    return (n < 10 ? "0" : "") + n;
  }
  function minutesOf(t) {
    const p = String(t || "").split(":");
    return (parseInt(p[0], 10) || 0) * 60 + (parseInt(p[1], 10) || 0);
  }
  function timeOf(minutes) {
    const m = minutes % 1440;
    return pad(Math.floor(m / 60)) + ":" + pad(m % 60);
  }
  function spanOf(ev, ds, o) {
    if (ev.type === "blocked" && ev.all_day) {
      return null;
    }
    const bw = o.windowOf(ev, ds);
    if (bw && bw[0] <= 0 && bw[1] >= 1440) {
      return null;
    }
    const start = bw ? bw[0] : minutesOf(ev.start_time || "09:00");
    const end = bw ? bw[1] : minutesOf(ev.end_time || "10:00");
    const label = o.fmtTime(timeOf(start)) + " \u2013 " + o.fmtTime(timeOf(end));
    return { start, end: end < start ? 1440 : end, label };
  }
  function eventHtml(ev, span, firstHour, o) {
    let cls = "cp-cal-timeline-evt cp-cal-timeline-evt--day";
    if (ev.type !== "blocked" && (ev.conflict_codes || []).length) {
      cls += " cp-cal-timeline-evt--conflict";
    }
    const top = Math.max(
      0,
      (span.start - firstHour * 60) / 60 * DAY_SLOT
    );
    const height = Math.max(
      36,
      (span.end - span.start) / 60 * DAY_SLOT
    );
    return '<div class="' + cls + '" style="top:' + top + "px;height:" + height + "px;background:" + o.escAttr(ev.color || "#0a0a0a") + ';" data-event-id="' + o.escAttr(String(ev.id)) + '" data-event-type="' + o.escAttr(String(ev.type)) + '">' + o.escHtml(o.eventTitle(ev)) + '<span class="cp-cal-timeline-evt__time">' + o.escHtml(span.label) + "</span></div>";
  }
  function html(o) {
    const ds = o.ds;
    const shown = o.eventsOnDate(ds).map(function(ev) {
      return { ev, span: spanOf(ev, ds, o) };
    }).filter(function(p) {
      return p.span;
    });
    let first = DEFAULT_FIRST_HOUR;
    let last = DEFAULT_LAST_HOUR;
    shown.forEach(function(p) {
      first = Math.min(first, Math.floor(p.span.start / 60));
      last = Math.max(last, Math.ceil(p.span.end / 60) - 1);
    });
    last = Math.min(23, last);
    let labels = "";
    let rows = "";
    for (let h = first; h <= last; h++) {
      labels += '<div class="cp-cal-timeline-hour"><span class="cp-cal-timeline-hour-label">' + (window.MankaiCalWeekClock.clock24() ? pad(h) + ":00" : (h % 12 || 12) + ":00 " + (h >= 12 ? o.strings.pm : o.strings.am)) + "</span></div>";
      rows += '<div class="cp-cal-timeline-hour" data-date="' + ds + '" data-hour="' + pad(h) + ':00"' + (o.past ? ' data-cal-past="1"' : "") + "></div>";
    }
    const events = shown.map(function(p) {
      return eventHtml(p.ev, p.span, first, o);
    }).join("");
    const cols = "grid-template-columns:" + GUTTER + "px 1fr;";
    return '<div class="cp-cal-timeline-scroll cp-cal-day-view"><div class="cp-cal-timeline cp-cal-timeline--day' + (o.past ? " cp-cal-timeline--past" : "") + '"><div class="cp-cal-timeline-header cp-cal-timeline-header--day" style="' + cols + '"><span class="cp-cal-timeline-head-cell" aria-hidden="true"></span><span class="cp-cal-timeline-head-cell">' + o.escHtml(o.title) + '</span></div><div class="cp-cal-timeline-body cp-cal-timeline-body--day" style="' + cols + '"><div>' + labels + '</div><div class="cp-cal-timeline-col">' + rows + events + "</div></div></div></div>";
  }
  window.MankaiCalDayGrid = { html };
})();
