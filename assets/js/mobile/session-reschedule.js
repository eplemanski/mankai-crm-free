(function() {
  const ajaxUrl = window.mankaiMobileSessionReschedule.ajaxUrl;
  const calNonce = window.mankaiMobileSessionReschedule.calNonce;
  const i18n = window.mankaiMobileSessionReschedule.i18n;
  function setNote(el, cls, text) {
    el.innerHTML = "";
    const p = document.createElement("p");
    p.className = cls;
    p.textContent = text;
    el.appendChild(p);
  }
  function setLabel(btn, text) {
    (btn.querySelector(".cpm-action__label") || btn).textContent = text;
  }
  const DAY_NAMES = i18n.dayNames || "Sun,Mon,Tue,Wed,Thu,Fri,Sat".split(",");
  const MONTH_NAMES = i18n.monthNames || "Jan,Feb,Mar,Apr,May,Jun,Jul,Aug,Sep,Oct,Nov,Dec".split(",");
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
    r.setDate(
      r.getDate() - (r.getDay() - (i18n.weekStart || 0) + 7) % 7
    );
    return r;
  }
  function firstDay(rs2, today) {
    const own = /* @__PURE__ */ new Date(
      (rs2.getAttribute("data-slot-date") || "") + "T00:00:00"
    );
    return !isNaN(own.getTime()) && own > today ? own : today;
  }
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
  function minutesOf(rs2) {
    return parseInt(rs2.getAttribute("data-slot-duration"), 10) || 60;
  }
  function askOf(rs2) {
    const mode = rs2.getAttribute("data-slot-mode") || "session";
    if (!window.mankaiSlotCheck || mode !== "session") {
      return null;
    }
    return {
      ajaxUrl,
      nonce: calNonce,
      type: rs2.getAttribute("data-slot-type") || "",
      duration: minutesOf(rs2),
      exclude: rs2.getAttribute("data-ev-id") || 0
    };
  }
  function grayFullDays(rs2, daysEl) {
    const ask = askOf(rs2);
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
  function renderSlotsInto(slotsEl, day, dateStr) {
    slotsEl.innerHTML = "";
    if (!day.slots.length) {
      const none = document.createElement("p");
      none.className = "cpm-resched__slots-empty";
      none.textContent = day.note || i18n.noSlots || "No available times for this day.";
      slotsEl.appendChild(none);
      return;
    }
    const grid = document.createElement("div");
    grid.className = "cpm-resched__slot-grid";
    day.slots.forEach(function(slot) {
      const b = document.createElement("button");
      b.type = "button";
      b.className = "cpm-resched__slot";
      b.setAttribute("data-slot-value", slot.value);
      b.setAttribute("data-slot-date", dateStr);
      b.setAttribute("data-slot-full", slot.label);
      const parts = splitSlotRange(slot.label);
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
    });
    slotsEl.appendChild(grid);
  }
  function offerAnyway(rs2, slotsEl, day, dateStr, onPick) {
    const ask = askOf(rs2);
    if (!day.anyway || !ask || !window.mankaiSlotCheck.anyway) {
      return;
    }
    ask.date = dateStr;
    window.mankaiSlotCheck.anyway(slotsEl, ask, function(picked) {
      onPick(window.mankaiSlotCheck.withSlot(day, picked), picked);
    });
  }
  function showRefusal(sheet, saveBtn, slotBtn, message) {
    const err = sheet.querySelector("[data-resched-error]");
    if (err) {
      err.textContent = message;
      err.hidden = false;
    }
    saveBtn.disabled = false;
    setLabel(saveBtn, i18n.confirm);
    Object.keys(slotCache).forEach(function(key) {
      delete slotCache[key];
    });
    if (window.mankaiSlotCheck) {
      window.mankaiSlotCheck.months = {};
    }
    if (slotBtn && slotBtn.parentNode) {
      slotBtn.parentNode.removeChild(slotBtn);
    }
  }
  function initReschedCal(rs2) {
    if (!rs2 || rs2._cpmInit) {
      return;
    }
    rs2._cpmInit = true;
    const today = /* @__PURE__ */ new Date();
    today.setHours(0, 0, 0, 0);
    let weekStart = startOfWeek(firstDay(rs2, today));
    let selected = null, chosenSlot = null;
    const monthEl = rs2.querySelector("[data-resched-month]");
    const daysEl = rs2.querySelector("[data-resched-days]");
    const slotsEl = rs2.querySelector("[data-resched-slots]");
    const confirmEl = rs2.querySelector("[data-resched-confirm]");
    const summaryEl = rs2.querySelector("[data-resched-summary]");
    const mode = rs2.getAttribute("data-slot-mode") || "session";
    const slotType = rs2.getAttribute("data-slot-type") || "";
    function renderWeek() {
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
      grayFullDays(rs2, daysEl);
    }
    function loadSlots(dateStr) {
      setNote(
        slotsEl,
        "cpm-resched__slots-loading",
        i18n.loading || "Loading\u2026"
      );
      if (confirmEl) {
        confirmEl.hidden = true;
      }
      chosenSlot = null;
      const key = rs2.id + dateStr + "-" + minutesOf(rs2);
      if (slotCache[key]) {
        renderSlots(slotCache[key], dateStr);
        return;
      }
      const fd = new FormData();
      fd.append("action", "mankai_cal_quick_slots");
      fd.append("nonce", calNonce);
      fd.append("date", dateStr);
      fd.append("mode", mode);
      fd.append("session_type", slotType);
      fd.append("session_duration", minutesOf(rs2));
      fd.append(
        "exclude_session_id",
        rs2.getAttribute("data-ev-id") || ""
      );
      fetch(ajaxUrl, {
        method: "POST",
        body: fd,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(resp) {
        const day = dayAnswer(resp);
        slotCache[key] = day;
        if (selected && ymd(selected) === dateStr) {
          renderSlots(day, dateStr);
        }
      }).catch(function() {
        setNote(
          slotsEl,
          "cpm-resched__slots-empty",
          i18n.slotsFailed || "Could not load slots."
        );
      });
    }
    function renderSlots(day, dateStr) {
      const take = function(withIt, picked) {
        renderSlots(withIt, dateStr);
        selectSlot(
          slotsEl.querySelector(
            '[data-slot-value="' + picked.value + '"]'
          )
        );
      };
      renderSlotsInto(slotsEl, day, dateStr);
      offerAnyway(rs2, slotsEl, day, dateStr, take);
    }
    function selectSlot(slotBtn) {
      const prev = slotsEl.querySelectorAll(
        ".cpm-resched__slot.is-selected"
      );
      for (let p = 0; p < prev.length; p++) {
        prev[p].classList.remove("is-selected");
      }
      slotBtn.classList.add("is-selected");
      const refusal = rs2.querySelector("[data-resched-error]");
      if (refusal) {
        refusal.hidden = true;
      }
      const fullLabel = slotBtn.getAttribute("data-slot-full") || slotBtn.textContent;
      chosenSlot = {
        date: slotBtn.getAttribute("data-slot-date"),
        time: slotBtn.getAttribute("data-slot-value"),
        label: fullLabel
      };
      if (confirmEl && summaryEl) {
        const dp = /* @__PURE__ */ new Date(chosenSlot.date + "T12:00:00");
        summaryEl.textContent = DAY_NAMES[dp.getDay()] + ", " + MONTH_NAMES[dp.getMonth()] + " " + dp.getDate() + " \xB7 " + chosenSlot.label;
        confirmEl.hidden = false;
      }
    }
    function shiftWeek(days) {
      weekStart = addDays(weekStart, days);
      selected = null;
      chosenSlot = null;
      renderWeek();
      setNote(
        slotsEl,
        "cpm-resched__slots-empty",
        i18n.pickDay || "Pick a day to see available times"
      );
      if (confirmEl) {
        confirmEl.hidden = true;
      }
    }
    rs2.addEventListener("click", function(e) {
      const dayBtn = e.target.closest ? e.target.closest("[data-date]") : null;
      if (dayBtn && !dayBtn.disabled) {
        selected = /* @__PURE__ */ new Date(
          dayBtn.getAttribute("data-date") + "T12:00:00"
        );
        renderWeek();
        loadSlots(dayBtn.getAttribute("data-date"));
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
    rs2.addEventListener("mankai-resched-length", function() {
      shiftWeek(0);
    });
    renderWeek();
  }
  const rs = document.getElementById("cpm-sheet-reschedule");
  if (rs) {
    const obs = new MutationObserver(function() {
      if (!rs.hidden) {
        initReschedCal(rs);
      }
    });
    obs.observe(rs, { attributes: true, attributeFilter: ["hidden"] });
  }
  document.addEventListener(
    "click",
    function(e) {
      const saveBtn = e.target.closest ? e.target.closest("[data-resched-save]") : null;
      if (!saveBtn) {
        return;
      }
      const sheet = saveBtn.closest("[data-cpm-ev-resched]");
      if (!sheet) {
        return;
      }
      e.preventDefault();
      e.stopPropagation();
      const selSlot = sheet.querySelector(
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
      fd.append("post_id", sheet.getAttribute("data-ev-id"));
      fd.append("new_date", newDate);
      if (newTime) {
        fd.append("new_time", newTime);
      }
      if (sheet.getAttribute("data-resched-addons")) {
        fd.append(
          "cp_portal_session_addons_json",
          sheet.getAttribute("data-resched-addons")
        );
      }
      fetch(ajaxUrl, {
        method: "POST",
        body: fd,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(resp) {
        const refused = resp && !resp.success ? resp.data : null;
        if (refused && refused.message) {
          showRefusal(sheet, saveBtn, selSlot, refused.message);
          return;
        }
        const fb = sheet.querySelector("[data-resched-feedback]");
        if (fb) {
          fb.hidden = false;
          const t = fb.querySelector(
            ".cpm-ev-sheet__feedback-text"
          );
          if (t) {
            t.textContent = resp && resp.success ? i18n.rescheduled || "Rescheduled!" : i18n.saveFailed || "Could not save. Try again.";
          }
        }
        const conf = sheet.querySelector(
          "[data-resched-confirm]"
        );
        if (conf) {
          conf.hidden = true;
        }
        const cal = sheet.querySelector("[data-resched-cal]");
        if (cal) {
          cal.hidden = true;
        }
        const slots = sheet.querySelector("[data-resched-slots]");
        if (slots) {
          slots.hidden = true;
        }
        setTimeout(function() {
          if (window.mankaiAdminPortalSheet) {
            window.mankaiAdminPortalSheet.close(sheet.id);
          }
          if (resp && resp.success) {
            setTimeout(function() {
              location.reload();
            }, 400);
          }
        }, 1200);
      }).catch(function() {
        saveBtn.disabled = false;
        setLabel(saveBtn, i18n.confirm);
      });
    },
    true
  );
})();
