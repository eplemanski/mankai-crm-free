(function() {
  const cfg = window.mankaiSessionReschedule;
  const form = document.getElementById("cp-se-panel-reschedule-form");
  const mount = document.getElementById("cp-se-schedule-mount");
  const dateEl = document.getElementById("cp-se-date");
  const timeEl = document.getElementById("cp-se-time");
  const lengthEl = document.getElementById("cp-se-duration");
  if (!cfg || !form || !mount || !dateEl || !timeEl || !lengthEl || typeof MankaiCalQuickSchedule === "undefined" || !MankaiCalQuickSchedule.mount || form.getAttribute("data-cp-bound") === "1") {
    return;
  }
  form.setAttribute("data-cp-bound", "1");
  const confirmBtn = form.querySelector('button[type="submit"]');
  const noteEl = document.getElementById("cp-se-reschedule-note");
  const sum = {
    fromDate: document.getElementById("cp-se-reschedule-from-date"),
    fromTime: document.getElementById("cp-se-reschedule-from-time"),
    toDate: document.getElementById("cp-se-reschedule-to-date"),
    toTime: document.getElementById("cp-se-reschedule-to-time")
  };
  const words = cfg.words || {};
  const notes = cfg.notes || {};
  let dayPicked = false;
  function normTime(value) {
    const m = /^(\d{1,2}):(\d{2})/.exec(String(value || "").trim());
    return m ? m[1].padStart(2, "0") + ":" + m[2] : "";
  }
  function current() {
    return {
      date: String(dateEl.value || ""),
      time: normTime(timeEl.value),
      min: parseInt(String(lengthEl.value || "0"), 10) || 0
    };
  }
  const original = current();
  if (Number.isFinite(cfg.storedMin)) {
    original.min = cfg.storedMin;
  }
  function clockOf(totalMinutes) {
    const day = (totalMinutes % 1440 + 1440) % 1440;
    const hour = Math.floor(day / 60);
    const clock = (hour % 12 || 12) + ":" + String(day % 60).padStart(2, "0");
    const ap = hour >= 12 ? "PM" : "AM";
    return { clock, ap, text: clock + " " + ap };
  }
  function formatRange(time, min) {
    const at = time.split(":");
    const start = parseInt(at[0], 10) * 60 + parseInt(at[1], 10);
    const from = clockOf(start);
    if (!min) {
      return from.text;
    }
    const to = clockOf(start + min);
    return from.ap === to.ap ? from.clock + " - " + to.text : from.text + " - " + to.text;
  }
  function formatDate(ymd) {
    const p = ymd.split("-").map(Number);
    const day = new Date(p[0], p[1] - 1, p[2]);
    if (isNaN(day.getTime())) {
      return ymd;
    }
    const opts = { weekday: "short", month: "short", day: "numeric" };
    if (day.getFullYear() !== (/* @__PURE__ */ new Date()).getFullYear()) {
      opts.year = "numeric";
    }
    try {
      return day.toLocaleDateString(cfg.locale, opts);
    } catch {
      return day.toLocaleDateString(void 0, opts);
    }
  }
  function setLine(node, text, prompt) {
    node.textContent = text;
    node.hidden = !text;
    node.classList.toggle("is-prompt", !!prompt);
  }
  function paintFrom() {
    if (!original.date) {
      setLine(sum.fromDate, words.notScheduled, true);
      setLine(sum.fromTime, "");
      return;
    }
    setLine(sum.fromDate, formatDate(original.date));
    setLine(
      sum.fromTime,
      original.time ? formatRange(original.time, original.min) : ""
    );
  }
  function paintTo(now, changed) {
    if (!now.date) {
      setLine(sum.toDate, words.pickDay, true);
      setLine(sum.toTime, "");
    } else if (!now.time) {
      setLine(sum.toDate, formatDate(now.date));
      setLine(sum.toTime, words.pickTime, true);
    } else if (!changed) {
      setLine(sum.toDate, words.same, true);
      setLine(sum.toTime, "");
    } else {
      setLine(sum.toDate, formatDate(now.date));
      setLine(sum.toTime, formatRange(now.time, now.min));
    }
  }
  function paintNote(moved, changed) {
    noteEl.hidden = !changed;
    noteEl.textContent = moved ? notes.move || "" : notes.length || "";
  }
  function refresh() {
    const now = current();
    const moved = now.date !== original.date || now.time !== original.time;
    const ready = !!now.date && !!now.time;
    const changed = ready && (moved || now.min !== original.min);
    paintTo(now, changed);
    paintNote(moved, changed);
    if (confirmBtn) {
      confirmBtn.disabled = !changed;
    }
  }
  function showTimes(picker) {
    const slots = picker.querySelector(".cp-qs__slots");
    if (!slots) {
      return;
    }
    const foot = form.querySelector(".cp-ep-panel-footer");
    slots.style.scrollMarginBottom = (foot ? foot.offsetHeight : 0) + 16 + "px";
    slots.scrollIntoView({ block: "nearest", behavior: "smooth" });
  }
  function watchPicker() {
    const picker = mount.querySelector(".cp-qs");
    if (!picker || !window.MutationObserver) {
      return;
    }
    new window.MutationObserver(function() {
      const now = picker.getAttribute("data-state");
      refresh();
      if (dayPicked && (now === "ready" || now === "empty")) {
        dayPicked = false;
        showTimes(picker);
      }
    }).observe(picker, {
      attributes: true,
      attributeFilter: ["data-state"]
    });
  }
  function mountPicker() {
    if (MankaiCalQuickSchedule.destroy) {
      MankaiCalQuickSchedule.destroy(mount);
    }
    mount.innerHTML = "";
    MankaiCalQuickSchedule.mount(mount, {
      ajaxUrl: cfg.ajaxUrl,
      nonce: cfg.nonce,
      hiddenDateId: "cp-se-date",
      hiddenTimeId: "cp-se-time",
      sessionDurationInputId: "cp-se-duration",
      slotStartOnly: true,
      slotsTitle: words.startTime,
      anywayRow: true,
      onSlotChange: refresh,
      getMode() {
        return "session";
      },
      getSessionType() {
        const el = document.getElementById("cp-se-type");
        return el && el.value ? String(el.value) : "";
      },
      getAppointmentTypeId() {
        return "";
      },
      getLegacyDuration() {
        return current().min > 0 ? current().min : 60;
      },
      getPickLeadId() {
        return "0";
      },
      getExcludeSessionId() {
        return cfg.sessionId;
      }
    });
  }
  paintFrom();
  mountPicker();
  watchPicker();
  mount.addEventListener("click", function(e) {
    if (e.target.closest && e.target.closest(".cp-qs__day")) {
      dayPicked = true;
      refresh();
    }
  });
  lengthEl.addEventListener("change", function() {
    if (mount._cpQsRefresh) {
      mount._cpQsRefresh();
    }
    refresh();
  });
  refresh();
})();
