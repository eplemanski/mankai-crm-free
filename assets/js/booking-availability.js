(function() {
  const YMD = /^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/;
  function offerWindow(st) {
    let s = String(st.offering_start || "").trim();
    let e = String(st.offering_end || "").trim();
    if (!YMD.test(s)) {
      s = "";
    }
    if (!YMD.test(e)) {
      e = "";
    }
    if (s && e && e < s) {
      const tmp = s;
      s = e;
      e = tmp;
    }
    return { start: s, end: e };
  }
  function asYmdList(raw) {
    if (typeof raw === "string") {
      const trim = raw.trim();
      if (!trim) {
        return [];
      }
      if (trim.charAt(0) === "[") {
        try {
          raw = JSON.parse(trim);
        } catch {
          raw = trim.split(/[\s,]+/);
        }
      } else {
        raw = trim.split(/[\s,]+/);
      }
    }
    if (Object.prototype.toString.call(raw) === "[object Object]") {
      const mapped = [];
      for (const mk in raw) {
        if (!Object.prototype.hasOwnProperty.call(raw, mk)) {
          continue;
        }
        mapped.push(raw[mk]);
        mapped.push(mk);
      }
      raw = mapped;
    }
    if (Object.prototype.toString.call(raw) !== "[object Array]") {
      return [];
    }
    const seen = {};
    const list = [];
    for (let yi = 0; yi < raw.length; yi++) {
      let y = String(raw[yi] || "").trim();
      if (y.indexOf(" ") >= 0) {
        y = y.slice(0, y.indexOf(" "));
      }
      if (YMD.test(y) && !seen[y]) {
        seen[y] = 1;
        list.push(y);
      }
    }
    list.sort();
    return list;
  }
  function availMode(st, offerDates) {
    let src = String(st.availability_source || "global");
    if (src === "custom") {
      src = "weekly";
    }
    if (src !== "global" && src !== "weekly" && src !== "limited") {
      src = "global";
    }
    if (src === "limited" || offerDates.length) {
      return "limited";
    }
    return src;
  }
  function dayTimesOf(st) {
    let raw = st.offering_day_times;
    if (typeof raw === "string") {
      try {
        raw = JSON.parse(raw);
      } catch {
        raw = {};
      }
    }
    return raw && typeof raw === "object" ? raw : {};
  }
  function ownWeekdays(st, studio) {
    let customDays = st.available_days;
    if (Object.prototype.toString.call(customDays) !== "[object Array]") {
      customDays = [];
    }
    let availDays;
    if (customDays && customDays.length) {
      availDays = customDays;
    } else {
      const studioDays = [];
      for (let sdi = 0; sdi < studio.length; sdi++) {
        if (studio[sdi] && String(studio[sdi].is_available) === "1") {
          studioDays.push(studio[sdi].day_of_week);
        }
      }
      availDays = studioDays.length ? studioDays : ["monday", "tuesday", "wednesday", "thursday", "friday"];
    }
    const nativeAvailMap = {};
    const cStart = st.available_start_time || "09:00";
    const cEnd = st.available_end_time || "17:00";
    for (let ci = 0; ci < availDays.length; ci++) {
      nativeAvailMap[availDays[ci]] = { start: cStart, end: cEnd };
    }
    return { availDays, nativeAvailMap };
  }
  window.mankaiBfAvailability = {
    /**
     * The picker's rules for one session type, or null when the type books on the studio hours and has
     * nothing of its own to add.
     *
     * @param {Object} st     The session type row (window.MANKAI_BF.sessionType).
     * @param {Object} studio The studio side: { calAvail, availDays, nativeAvailMap }.
     * @return {?{offerStart: string, offerEnd: string, dayOffered: Function, hoursForDate: Function}} The rules.
     */
    forType(st, studio) {
      const offerDates = asYmdList(st.offering_dates);
      const mode = availMode(st, offerDates);
      const win = offerWindow(st);
      const hasStudioRows = !!(studio.calAvail && studio.calAvail.length);
      if (mode === "global" && !win.start && !win.end && hasStudioRows) {
        return null;
      }
      let availDays = studio.availDays;
      let nativeAvailMap = studio.nativeAvailMap;
      if (mode !== "global" || !hasStudioRows) {
        const own = ownWeekdays(st, studio.calAvail);
        availDays = own.availDays;
        nativeAvailMap = own.nativeAvailMap;
      }
      const offerDayTimes = dayTimesOf(st);
      return {
        offerStart: win.start,
        offerEnd: win.end,
        // Whether the type is offered on a date: a limited dates type on its dates (or its first and
        // last date), any other on its weekdays.
        dayOffered(ds, dayName) {
          if (mode === "limited") {
            if (offerDates.length || !(win.start || win.end)) {
              return offerDates.indexOf(ds) >= 0;
            }
            return !(win.start && ds < win.start || win.end && ds > win.end);
          }
          return availDays.indexOf(dayName) >= 0;
        },
        // The hours of a date: its weekday's, or the times set for that date on a limited dates type.
        hoursForDate(dateStr, dayName) {
          const fallback = nativeAvailMap[dayName] || {
            start: st.available_start_time || "09:00",
            end: st.available_end_time || "17:00"
          };
          let start = fallback.start || "09:00";
          let end = fallback.end || "17:00";
          if (mode !== "limited") {
            return { start, end };
          }
          const row = offerDayTimes[dateStr];
          if (typeof row === "string") {
            if (row) {
              start = row;
            }
          } else if (row && typeof row === "object") {
            if (row.start || row.start_time) {
              start = row.start || row.start_time;
            }
            if (row.end || row.end_time) {
              end = row.end || row.end_time;
            }
          }
          return { start, end };
        }
      };
    }
  };
})();
