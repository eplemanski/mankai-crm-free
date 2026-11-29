window.mankaiBfLocale = function(C) {
  const lang = C.lang || "en-US";
  const weekStart = Number(C.weekStart) || 0;
  const clock12 = !C.timeFormat || /a/i.test(C.timeFormat);
  const clockPad = /H/.test(C.timeFormat || "");
  const intl = (opts, y, m, d) => {
    try {
      return new Intl.DateTimeFormat(lang, opts).format(
        new Date(y, m, d)
      );
    } catch {
      return "";
    }
  };
  return {
    lang,
    monthNames: Array.from(
      { length: 12 },
      (_, i) => intl({ month: "long" }, 2021, i, 1)
    ),
    // January 3, 2021 is a Sunday.
    dayNames: Array.from(
      { length: 7 },
      (_, i) => intl({ weekday: "short" }, 2021, 0, 3 + (i + weekStart) % 7)
    ),
    // The column a month's first day falls in.
    firstColumn: (y, m) => (new Date(y, m, 1).getDay() - weekStart + 7) % 7,
    clock: (h, m) => {
      if (!/^en(-|$)/i.test(lang)) {
        try {
          return new Intl.DateTimeFormat(lang, {
            hour: clockPad ? "2-digit" : "numeric",
            minute: "2-digit",
            hourCycle: clock12 ? "h12" : "h23"
          }).format(new Date(2021, 0, 3, h, m));
        } catch {
        }
      }
      const mm = String(m).padStart(2, "0");
      if (clock12) {
        return (h % 12 || 12) + ":" + mm + " " + (h >= 12 ? "PM" : "AM");
      }
      return (clockPad ? String(h).padStart(2, "0") : h) + ":" + mm;
    }
  };
};
