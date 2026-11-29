(function() {
  "use strict";
  function pad(n) {
    return (n < 10 ? "0" : "") + n;
  }
  function weekStart() {
    return (Number(window.mankaiCalWeekStart) || 0) % 7;
  }
  function clock24() {
    return window.mankaiCalClock24 === true;
  }
  function rotate(list) {
    const s = weekStart();
    return list.slice(s).concat(list.slice(0, s));
  }
  function column(dow) {
    return (dow - weekStart() + 7) % 7;
  }
  function alignToWeek(first, last) {
    first.setDate(first.getDate() - column(first.getDay()));
    last.setDate(last.getDate() + 6 - column(last.getDay()));
  }
  function time(h, m, am, pm) {
    if (clock24()) {
      return pad(h) + ":" + m;
    }
    return (h % 12 || 12) + ":" + m + "\xA0" + (h >= 12 ? pm : am);
  }
  window.MankaiCalWeekClock = {
    weekStart,
    clock24,
    rotate,
    column,
    alignToWeek,
    time
  };
})();
