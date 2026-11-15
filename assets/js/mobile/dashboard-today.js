(function() {
  const ajaxUrl = window.mankaiMobileDashboardToday.ajaxUrl;
  const nonce = window.mankaiMobileDashboardToday.outcomeNonce;
  const calNonce = window.mankaiMobileDashboardToday.calNonce;
  const i18n = window.mankaiMobileDashboardToday.i18n;
  function setLabel(btn, text) {
    (btn.querySelector(".cpm-action__label") || btn).textContent = text;
  }
  function setNote(el, cls, text) {
    el.innerHTML = "";
    const p = document.createElement("p");
    p.className = cls;
    p.textContent = text;
    el.appendChild(p);
  }
  function failureText(resp) {
    return resp && resp.data && resp.data.message ? resp.data.message : i18n.saveFailed;
  }
  const DAY_NAMES = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];
  const MONTH_NAMES = [
    "Jan",
    "Feb",
    "Mar",
    "Apr",
    "May",
    "Jun",
    "Jul",
    "Aug",
    "Sep",
    "Oct",
    "Nov",
    "Dec"
  ];
  function pad(n) {
    return n < 10 ? "0" + n : "" + n;
  }
  function ymd(d) {
    return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate());
  }
  function addDays(d, n) {
    const r = new Date(d);
    r.setDate(r.getDate() + n);
    return r;
  }
  function startOfWeek(d) {
    const r = new Date(d);
    r.setDate(r.getDate() - r.getDay());
    return r;
  }
  function firstDay(rs, today) {
    const own = /* @__PURE__ */ new Date(
      (rs.getAttribute("data-slot-date") || "") + "T00:00:00"
    );
    return !isNaN(own.getTime()) && own > today ? own : today;
  }
  function suggestOutcome(iso) {
    if (!iso) {
      return "";
    }
    const d = iso.indexOf("T") > -1 ? new Date(iso) : null;
    if (!d || isNaN(d)) {
      return "";
    }
    return (Date.now() - d.getTime()) / 6e4 > 15 ? "completed" : "";
  }
  function reloadWhenClosed(sheet) {
    const watch = new window.MutationObserver(function() {
      if (sheet.hidden) {
        watch.disconnect();
        location.reload();
      }
    });
    watch.observe(sheet, {
      attributes: true,
      attributeFilter: ["hidden"]
    });
  }
  function clearErrorWhenClosed(sheet, selector) {
    new window.MutationObserver(function() {
      const err = sheet.querySelector(selector);
      if (sheet.hidden && err) {
        err.hidden = true;
      }
    }).observe(sheet, {
      attributes: true,
      attributeFilter: ["hidden"]
    });
  }
  function showFeedback(sheet, msg, next) {
    const opts = sheet.querySelector("[data-ev-options]");
    const fb = sheet.querySelector("[data-ev-feedback]");
    const err = sheet.querySelector("[data-ev-error]");
    if (err) {
      err.hidden = true;
    }
    if (opts) {
      opts.hidden = true;
    }
    if (fb) {
      fb.hidden = false;
      const t = fb.querySelector(".cpm-ev-sheet__feedback-text");
      if (t) {
        t.textContent = msg || i18n.updated;
      }
    }
    if (next) {
      next.hidden = false;
      reloadWhenClosed(sheet);
      return;
    }
    setTimeout(function() {
      if (window.mankaiAdminPortalSheet) {
        window.mankaiAdminPortalSheet.close(sheet.id);
      }
      setTimeout(function() {
        location.reload();
      }, 400);
    }, 1200);
  }
  function showFailure(sheet, msg) {
    const err = sheet.querySelector("[data-ev-error]");
    if (err) {
      err.textContent = msg || i18n.saveFailed;
      err.hidden = false;
    }
    const rows = sheet.querySelectorAll("[data-ev-outcome]");
    for (let n = 0; n < rows.length; n++) {
      rows[n].classList.remove("is-saving");
    }
  }
  const allSheets = document.querySelectorAll("[data-cpm-ev-sheet]");
  for (let i = 0; i < allSheets.length; i++) {
    const sh = allSheets[i], iso = sh.getAttribute("data-ev-start") || "";
    const sug = sh.getAttribute("data-ev-done") === "1" ? "" : suggestOutcome(iso);
    if (sug) {
      const ob = sh.querySelectorAll("[data-ev-outcome]");
      for (let j = 0; j < ob.length; j++) {
        if (ob[j].getAttribute("data-ev-outcome") === sug) {
          ob[j].classList.add("is-suggested");
        }
      }
    }
    clearErrorWhenClosed(sh, "[data-ev-error]");
  }
  function askThen(btn, go) {
    const message = btn.getAttribute("data-cp-confirm") || "";
    if (!message) {
      go();
      return;
    }
    const dialog = window.mankaiPortalDialog;
    if (!dialog || !dialog.confirm) {
      return;
    }
    dialog.confirm({
      title: btn.getAttribute("data-cp-confirm-title") || "",
      message,
      confirmLabel: btn.getAttribute("data-cp-confirm-ok") || "",
      cancelLabel: i18n.cancel,
      danger: btn.getAttribute("data-cp-confirm-danger") === "1"
    }).then(function(ok) {
      if (ok) {
        go();
      }
    });
  }
  function saveOutcome(sheet, outcome) {
    const allB = sheet.querySelectorAll("[data-ev-outcome]");
    for (let k = 0; k < allB.length; k++) {
      allB[k].classList.add("is-saving");
    }
    const err = sheet.querySelector("[data-ev-error]");
    if (err) {
      err.hidden = true;
    }
    const fd = new FormData();
    fd.append("action", "mankai_dash_event_outcome");
    fd.append("nonce", nonce);
    fd.append("event_id", sheet.getAttribute("data-ev-id"));
    fd.append("event_type", sheet.getAttribute("data-ev-type"));
    fd.append("outcome", outcome);
    fetch(ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      if (!(resp && resp.success)) {
        showFailure(sheet, failureText(resp));
        return;
      }
      showFeedback(
        sheet,
        resp.data && resp.data.message ? resp.data.message : "",
        "completed" === outcome ? sheet.querySelector("[data-ev-next]") : null
      );
    }).catch(function() {
      showFailure(sheet, "");
    });
  }
  document.addEventListener(
    "click",
    function(e) {
      const btn = e.target.closest ? e.target.closest("[data-ev-outcome]") : null;
      if (!btn) {
        return;
      }
      const sheet = btn.closest("[data-cpm-ev-sheet]");
      if (!sheet) {
        return;
      }
      e.preventDefault();
      e.stopPropagation();
      const outcome = btn.getAttribute("data-ev-outcome");
      if (outcome === "rescheduled") {
        const rid = sheet.getAttribute("data-ev-resched");
        if (rid && window.mankaiAdminPortalSheet) {
          window.mankaiAdminPortalSheet.close(sheet.id);
          window.mankaiAdminPortalSheet.open(rid);
          initReschedCal(document.getElementById(rid));
        }
        return;
      }
      askThen(btn, function() {
        saveOutcome(sheet, outcome);
      });
    },
    true
  );
  const slotCache = {};
  function splitSlotRange(lbl) {
    if (!lbl) {
      return { start: "", end: "" };
    }
    const m = lbl.match(/^(.+?)\s*[–—\-]\s*(.+)$/);
    if (m) {
      return { start: m[1].trim(), end: m[2].trim() };
    }
    return { start: lbl.trim(), end: "" };
  }
  function renderWeekInto(daysEl, monthEl, weekStart, today, selected) {
    daysEl.innerHTML = "";
    const endDay = addDays(weekStart, 6);
    monthEl.textContent = MONTH_NAMES[weekStart.getMonth()] + " " + weekStart.getFullYear() + (endDay.getMonth() !== weekStart.getMonth() ? " \u2013 " + MONTH_NAMES[endDay.getMonth()] + " " + endDay.getFullYear() : "");
    for (let d = 0; d < 7; d++) {
      const dt = addDays(weekStart, d);
      const isToday = ymd(dt) === ymd(today);
      const isPast = dt < today;
      const isSel = selected && ymd(dt) === ymd(selected);
      const cell = document.createElement("button");
      cell.type = "button";
      cell.className = "cpm-resched__day" + (isToday ? " is-today" : "") + (isPast ? " is-past" : "") + (isSel ? " is-selected" : "");
      cell.disabled = isPast;
      cell.setAttribute("data-date", ymd(dt));
      cell.innerHTML = '<span class="cpm-resched__day-name">' + DAY_NAMES[dt.getDay()] + '</span><span class="cpm-resched__day-num">' + dt.getDate() + "</span>";
      daysEl.appendChild(cell);
    }
    grayFullDays(daysEl);
  }
  function askOf(rs) {
    if (!rs || !window.mankaiSlotCheck || rs.getAttribute("data-slot-mode") !== "session") {
      return null;
    }
    const minutes = parseInt(rs.getAttribute("data-slot-duration"), 10);
    return {
      ajaxUrl,
      nonce: calNonce,
      type: rs.getAttribute("data-slot-type") || "",
      duration: minutes || 60,
      exclude: rs.getAttribute("data-ev-id") || 0
    };
  }
  function grayFullDays(daysEl) {
    const ask = askOf(daysEl.closest("[data-cpm-ev-resched]"));
    if (ask && window.mankaiSlotCheck.grayDays) {
      window.mankaiSlotCheck.grayDays(
        daysEl.querySelectorAll("[data-date]"),
        ask,
        "is-past",
        "is-closed"
      );
    }
  }
  function dayAnswer(resp) {
    const data = resp && resp.success && resp.data ? resp.data : {};
    return {
      slots: data.slots || [],
      note: data.note || "",
      anyway: !!data.anyway
    };
  }
  function offerAnyway(rs, slotsEl, day, dateStr) {
    const ask = askOf(rs);
    if (!day.anyway || !ask || !window.mankaiSlotCheck.anyway) {
      return;
    }
    ask.date = dateStr;
    window.mankaiSlotCheck.anyway(slotsEl, ask, function(picked) {
      renderSlotsInto(
        slotsEl,
        window.mankaiSlotCheck.withSlot(day, picked),
        dateStr
      );
      slotsEl.querySelector('[data-slot-value="' + picked.value + '"]').click();
    });
  }
  function buildSlotGrid(slots, dateStr) {
    const grid = document.createElement("div");
    grid.className = "cpm-resched__slot-grid";
    for (let s = 0; s < slots.length; s++) {
      const b = document.createElement("button");
      b.type = "button";
      b.className = "cpm-resched__slot";
      b.setAttribute("data-slot-value", slots[s].value);
      b.setAttribute("data-slot-date", dateStr);
      b.setAttribute("data-slot-full", slots[s].label);
      const parts = splitSlotRange(slots[s].label);
      const inner = document.createElement("span");
      inner.className = "cpm-resched__slot-inner";
      const st = document.createElement("span");
      st.className = "cpm-resched__slot-start";
      st.textContent = parts.start;
      inner.appendChild(st);
      if (parts.end) {
        const en = document.createElement("span");
        en.className = "cpm-resched__slot-end";
        en.textContent = parts.end;
        inner.appendChild(en);
      }
      b.appendChild(inner);
      grid.appendChild(b);
    }
    return grid;
  }
  function renderSlotsInto(slotsEl, day, dateStr) {
    const rs = slotsEl.closest("[data-cpm-ev-resched]");
    const picked = rs ? rs.querySelector(".cpm-resched__day.is-selected") : null;
    if (!picked || picked.getAttribute("data-date") !== dateStr) {
      return;
    }
    slotsEl.innerHTML = "";
    if (day.slots.length) {
      slotsEl.appendChild(buildSlotGrid(day.slots, dateStr));
    } else {
      setNote(
        slotsEl,
        "cpm-resched__slots-empty",
        day.note || i18n.noSlots
      );
    }
    offerAnyway(rs, slotsEl, day, dateStr);
  }
  function markSlot(slotsEl, slotBtn) {
    const prev = slotsEl.querySelectorAll(
      ".cpm-resched__slot.is-selected"
    );
    for (let p = 0; p < prev.length; p++) {
      prev[p].classList.remove("is-selected");
    }
    slotBtn.classList.add("is-selected");
    return {
      date: slotBtn.getAttribute("data-slot-date"),
      time: slotBtn.getAttribute("data-slot-value"),
      label: slotBtn.getAttribute("data-slot-full") || slotBtn.textContent
    };
  }
  function slotSummary(slot) {
    const dp = /* @__PURE__ */ new Date(slot.date + "T12:00:00");
    return DAY_NAMES[dp.getDay()] + ", " + MONTH_NAMES[dp.getMonth()] + " " + dp.getDate() + " \xB7 " + slot.label;
  }
  function startOfToday() {
    const d = /* @__PURE__ */ new Date();
    d.setHours(0, 0, 0, 0);
    return d;
  }
  function clearSaveError(rs) {
    const err = rs.querySelector("[data-resched-error]");
    if (err) {
      err.hidden = true;
    }
  }
  function slotsRequest(rs, dateStr) {
    const mode = rs.getAttribute("data-slot-mode") || "appointment";
    const slotType = rs.getAttribute("data-slot-type") || "";
    const dur = parseInt(rs.getAttribute("data-slot-duration"), 10) || 60;
    const postId = rs.getAttribute("data-ev-id") || "";
    const fd = new FormData();
    fd.append("action", "mankai_cal_quick_slots");
    fd.append("nonce", calNonce);
    fd.append("date", dateStr);
    fd.append("mode", mode);
    if (mode === "session") {
      fd.append("session_type", slotType);
      fd.append("session_duration", dur);
      fd.append("exclude_session_id", postId);
    } else {
      fd.append("appointment_type_id", slotType);
      fd.append("appointment_duration", dur);
      fd.append("pick_lead_id", postId);
    }
    return fetch(ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    });
  }
  function initReschedCal(rs) {
    if (!rs || rs._cpmInit) {
      return;
    }
    rs._cpmInit = true;
    clearErrorWhenClosed(rs, "[data-resched-error]");
    const today = startOfToday();
    let weekStart = startOfWeek(firstDay(rs, today));
    let selected = null;
    let chosenSlot = null;
    const monthEl = rs.querySelector("[data-resched-month]");
    const daysEl = rs.querySelector("[data-resched-days]");
    const slotsEl = rs.querySelector("[data-resched-slots]");
    const confirmEl = rs.querySelector("[data-resched-confirm]");
    const summaryEl = rs.querySelector("[data-resched-summary]");
    function renderWeek() {
      renderWeekInto(daysEl, monthEl, weekStart, today, selected);
    }
    function loadSlots(dateStr) {
      setNote(slotsEl, "cpm-resched__slots-loading", i18n.loading);
      if (confirmEl) {
        confirmEl.hidden = true;
      }
      chosenSlot = null;
      if (slotCache[rs.id + dateStr]) {
        renderSlotsInto(
          slotsEl,
          slotCache[rs.id + dateStr],
          dateStr
        );
        return;
      }
      slotsRequest(rs, dateStr).then(function(r) {
        return r.json();
      }).then(function(resp) {
        const day = dayAnswer(resp);
        slotCache[rs.id + dateStr] = day;
        renderSlotsInto(slotsEl, day, dateStr);
      }).catch(function() {
        setNote(
          slotsEl,
          "cpm-resched__slots-empty",
          i18n.slotsFailed
        );
      });
    }
    function selectSlot(slotBtn) {
      chosenSlot = markSlot(slotsEl, slotBtn);
      clearSaveError(rs);
      if (confirmEl && summaryEl) {
        summaryEl.textContent = slotSummary(chosenSlot);
        confirmEl.hidden = false;
      }
    }
    function shiftWeek(days) {
      weekStart = addDays(weekStart, days);
      selected = null;
      chosenSlot = null;
      renderWeek();
      setNote(slotsEl, "cpm-resched__slots-empty", i18n.pickDay);
      if (confirmEl) {
        confirmEl.hidden = true;
      }
    }
    rs.addEventListener("click", function(e) {
      const dayBtn = e.target.closest ? e.target.closest("[data-date]") : null;
      if (dayBtn && !dayBtn.disabled) {
        const ds = dayBtn.getAttribute("data-date");
        selected = /* @__PURE__ */ new Date(ds + "T12:00:00");
        renderWeek();
        loadSlots(ds);
        return;
      }
      const slotBtn = e.target.closest ? e.target.closest("[data-slot-value]") : null;
      if (slotBtn) {
        selectSlot(slotBtn);
        return;
      }
      if (e.target.closest && e.target.closest("[data-resched-prev]")) {
        shiftWeek(-7);
        return;
      }
      if (e.target.closest && e.target.closest("[data-resched-next]")) {
        shiftWeek(7);
      }
    });
    renderWeek();
  }
  function showMoved(rs) {
    const fb = rs.querySelector("[data-resched-feedback]");
    if (fb) {
      fb.hidden = false;
      const t = fb.querySelector(".cpm-ev-sheet__feedback-text");
      if (t) {
        t.textContent = i18n.rescheduled;
      }
    }
    const picker = rs.querySelectorAll(
      "[data-resched-confirm], [data-resched-cal], [data-resched-slots]"
    );
    for (let p = 0; p < picker.length; p++) {
      picker[p].hidden = true;
    }
    setTimeout(function() {
      if (window.mankaiAdminPortalSheet) {
        window.mankaiAdminPortalSheet.close(rs.id);
      }
      setTimeout(function() {
        location.reload();
      }, 400);
    }, 1200);
  }
  function showMoveFailure(rs, saveBtn, msg) {
    const err = rs.querySelector("[data-resched-error]");
    if (err) {
      err.textContent = msg || i18n.saveFailed;
      err.hidden = false;
    }
    saveBtn.disabled = false;
    setLabel(saveBtn, i18n.confirm);
  }
  document.addEventListener(
    "click",
    function(e) {
      const saveBtn = e.target.closest ? e.target.closest("[data-resched-save]") : null;
      if (!saveBtn) {
        return;
      }
      const rs = saveBtn.closest("[data-cpm-ev-resched]");
      if (!rs) {
        return;
      }
      e.preventDefault();
      e.stopPropagation();
      const selSlot = rs.querySelector(
        ".cpm-resched__slot.is-selected"
      );
      if (!selSlot) {
        return;
      }
      const newDate = selSlot.getAttribute("data-slot-date");
      if (!newDate) {
        return;
      }
      const newTime = selSlot.getAttribute("data-slot-value");
      saveBtn.disabled = true;
      setLabel(saveBtn, i18n.saving);
      const fd = new FormData();
      fd.append("action", "mankai_cal_reschedule");
      fd.append("nonce", calNonce);
      fd.append("post_id", rs.getAttribute("data-ev-id"));
      fd.append("new_date", newDate);
      if (newTime) {
        fd.append("new_time", newTime);
      }
      fetch(ajaxUrl, {
        method: "POST",
        body: fd,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(resp) {
        if (!(resp && resp.success)) {
          showMoveFailure(rs, saveBtn, failureText(resp));
          return;
        }
        showMoved(rs);
      }).catch(function() {
        showMoveFailure(rs, saveBtn, "");
      });
    },
    true
  );
})();
