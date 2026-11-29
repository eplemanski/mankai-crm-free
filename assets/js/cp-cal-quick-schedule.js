(function() {
  const NS = window.MankaiCalQuickSchedule = window.MankaiCalQuickSchedule || {};
  if (NS.cpCalQuickScheduleLoaded) {
    return;
  }
  NS.cpCalQuickScheduleLoaded = true;
  const DAY_HEADS_FALLBACK = ["Su", "Mo", "Tu", "We", "Th", "Fr", "Sa"];
  const MONTHS_FALLBACK = [
    "January",
    "February",
    "March",
    "April",
    "May",
    "June",
    "July",
    "August",
    "September",
    "October",
    "November",
    "December"
  ];
  function qsDayHeads() {
    const lists = [window.mankaiCalDays, window.mankaiQsDayHeads];
    return lists.find((list) => list && list.length === 7) || DAY_HEADS_FALLBACK;
  }
  function qsMonths() {
    const lists = [window.mankaiCalMonths, window.mankaiQsMonths];
    return lists.find((list) => list && list.length === 12) || MONTHS_FALLBACK;
  }
  function pad(n) {
    return n < 10 ? "0" + n : "" + n;
  }
  function fmtYmd(d) {
    return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate());
  }
  function siteTodayYmd() {
    const tz = typeof window.mankaiCalSiteTz === "string" ? window.mankaiCalSiteTz : "";
    if (tz) {
      try {
        return new Intl.DateTimeFormat("en-CA", {
          timeZone: tz,
          year: "numeric",
          month: "2-digit",
          day: "2-digit"
        }).format(/* @__PURE__ */ new Date());
      } catch (e) {
      }
    }
    if (typeof window.mankaiCalSiteTodayYmd === "string" && /^\d{4}-\d{2}-\d{2}$/.test(window.mankaiCalSiteTodayYmd)) {
      return window.mankaiCalSiteTodayYmd;
    }
    return fmtYmd(/* @__PURE__ */ new Date());
  }
  function wizardStr(key, fallback) {
    return window.MankaiCalQuickWizard && window.MankaiCalQuickWizard.str ? window.MankaiCalQuickWizard.str(key, fallback) : fallback;
  }
  function longDate(ymd) {
    const p = String(ymd || "").split("-");
    if (p.length !== 3) {
      return "";
    }
    try {
      return new Intl.DateTimeFormat(
        document.documentElement.lang || void 0,
        {
          weekday: "long",
          month: "long",
          day: "numeric",
          timeZone: "UTC"
        }
      ).format(new Date(Date.UTC(+p[0], +p[1] - 1, +p[2])));
    } catch {
      return ymd;
    }
  }
  function wizardMarkup() {
    const chev = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">';
    return '<div class="cp-qs__cal"><div class="cp-qs__head"><button type="button" class="cp-qs__nav cp-qs__prev" aria-label="">' + chev + '<path d="M15 6l-6 6 6 6"/></svg></button><span class="cp-qs__month" aria-live="polite"></span><button type="button" class="cp-qs__nav cp-qs__next" aria-label="">' + chev + '<path d="M9 6l6 6-6 6"/></svg></button></div><div class="cp-qs__grid"></div></div><div class="cp-qs__slots"><p class="cp-qs__slots-title"></p><p class="cp-qs__slots-date"></p><p class="cp-qs__alert" role="alert" data-cp-qs-err="slot" hidden></p><div class="cp-qs__slot-list"></div><p class="cp-qs__msg" role="status"></p></div>';
  }
  function slotsHeading(cfg, startOnly) {
    if (cfg.slotsTitle) {
      return cfg.slotsTitle;
    }
    if (startOnly) {
      return "Start time";
    }
    return typeof window.mankaiQsStrPickTime === "string" ? window.mankaiQsStrPickTime : "Available times";
  }
  function sessionMinutes(cfg) {
    const field = cfg.sessionDurationInputId ? document.getElementById(cfg.sessionDurationInputId) : null;
    const own = cfg.getLegacyDuration ? cfg.getLegacyDuration() : 60;
    const mins = parseInt(String(field ? field.value : own), 10);
    return !isNaN(mins) && mins > 0 ? mins : 0;
  }
  function sessionAsk(cfg) {
    return {
      ajaxUrl: cfg.ajaxUrl,
      nonce: cfg.nonce,
      type: cfg.getSessionType ? cfg.getSessionType() : "",
      duration: sessionMinutes(cfg),
      exclude: cfg.getExcludeSessionId ? cfg.getExcludeSessionId() : 0,
      lead: cfg.getPickLeadId ? cfg.getPickLeadId() : 0,
      row: !!cfg.anywayRow
    };
  }
  function offerAnyway(box, cfg, date, onPick) {
    if (window.mankaiSlotCheck && window.mankaiSlotCheck.anyway) {
      const ask = sessionAsk(cfg);
      ask.date = date;
      window.mankaiSlotCheck.anyway(box, ask, onPick);
    }
  }
  function grayFullDays(elGrid, cfg) {
    const appointment = cfg.getMode && cfg.getMode() === "appointment";
    if (appointment || !cfg.ajaxUrl || !cfg.nonce) {
      return;
    }
    if (!window.mankaiSlotCheck || !window.mankaiSlotCheck.grayDays) {
      if (document.readyState === "loading") {
        document.addEventListener(
          "DOMContentLoaded",
          function() {
            grayFullDays(elGrid, cfg);
          },
          { once: true }
        );
      }
      return;
    }
    window.mankaiSlotCheck.grayDays(
      elGrid.querySelectorAll("[data-date]"),
      sessionAsk(cfg),
      "cp-qs__day--disabled",
      "cp-qs__day--none"
    );
  }
  function forgetFreeDays() {
    if (window.mankaiSlotCheck) {
      window.mankaiSlotCheck.months = {};
    }
  }
  NS.destroy = function(mountEl) {
    if (!mountEl || !mountEl._cpQsDestroy) {
      return;
    }
    mountEl._cpQsDestroy();
    mountEl._cpQsDestroy = null;
  };
  NS.mount = function(mountEl, cfg) {
    if (!mountEl || !cfg) {
      return;
    }
    NS.destroy(mountEl);
    const ajaxUrl = cfg.ajaxUrl || "";
    const nonce = cfg.nonce || "";
    const getMode = cfg.getMode || function() {
      return "session";
    };
    const getSessionType = cfg.getSessionType || function() {
      return "";
    };
    const getAppointmentTypeId = cfg.getAppointmentTypeId || function() {
      return "";
    };
    const getLegacyDuration = cfg.getLegacyDuration || function() {
      return 60;
    };
    const getPickLeadId = cfg.getPickLeadId || function() {
      return "0";
    };
    const getExcludeSessionId = cfg.getExcludeSessionId || function() {
      return "0";
    };
    const hDate = document.getElementById(cfg.hiddenDateId);
    const hTime = cfg.hiddenTimeId ? document.getElementById(cfg.hiddenTimeId) : null;
    const onSlotChange = cfg.onSlotChange || function() {
    };
    const slotStartOnly = !!cfg.slotStartOnly;
    const wizard = cfg.variant === "wizard" || mountEl.getAttribute("data-cp-qs-variant") === "wizard";
    const stacked = mountEl.getAttribute("data-cp-qs-layout") === "stacked";
    function slotTimeKey(v) {
      if (v == null || v === "") {
        return "";
      }
      const parts = String(v).trim().split(":");
      if (parts.length < 2) {
        return String(v).trim();
      }
      const hh = parseInt(parts[0], 10);
      const mm = parseInt(parts[1], 10);
      if (isNaN(hh) || isNaN(mm)) {
        return String(v).trim();
      }
      return pad(hh) + ":" + pad(mm);
    }
    function formatAmpm(hhmm) {
      const key = slotTimeKey(hhmm);
      if (!key || key.indexOf(":") === -1) {
        return "";
      }
      const parts = key.split(":");
      const h = parseInt(parts[0], 10);
      const m = parseInt(parts[1], 10);
      if (isNaN(h) || isNaN(m)) {
        return "";
      }
      if (window.mankaiCalClock24 === true) {
        return pad(h) + ":" + pad(m);
      }
      const ampm = h >= 12 ? "PM" : "AM";
      let h12 = h % 12;
      if (h12 === 0) {
        h12 = 12;
      }
      return h12 + ":" + pad(m) + " " + ampm;
    }
    const bootToday = siteTodayYmd().split("-");
    let viewMonth = new Date(
      parseInt(bootToday[0], 10),
      parseInt(bootToday[1], 10) - 1,
      1
    );
    let selectedDateStr = "";
    let selectedSlotValue = "";
    let emptyDays = {};
    let slotsAsked = 0;
    const root = document.createElement("div");
    root.className = wizard ? "cp-qs cp-qs--wizard" + (stacked ? " cp-qs--stacked" : "") : "cp-qs";
    root.innerHTML = '<div class="cp-qs__head"><button type="button" class="cp-qs__nav cp-qs__prev" aria-label="">&lsaquo;</button><span class="cp-qs__month"></span><button type="button" class="cp-qs__nav cp-qs__next" aria-label="">&rsaquo;</button></div><div class="cp-qs__grid"></div><div class="cp-qs__slots"><p class="cp-qs__slots-title"></p><div class="cp-qs__slot-list"></div><p class="cp-qs__msg" role="status"></p></div>';
    if (wizard) {
      root.innerHTML = wizardMarkup();
    }
    mountEl.appendChild(root);
    const elMonth = root.querySelector(".cp-qs__month");
    const elGrid = root.querySelector(".cp-qs__grid");
    const elSlots = root.querySelector(".cp-qs__slot-list");
    const elMsg = root.querySelector(".cp-qs__msg");
    const elSlotsTitle = root.querySelector(".cp-qs__slots-title");
    const btnPrev = root.querySelector(".cp-qs__prev");
    const btnNext = root.querySelector(".cp-qs__next");
    const elSlotsDate = root.querySelector(".cp-qs__slots-date");
    const elAlert = root.querySelector(".cp-qs__alert");
    const elAnyway = root.appendChild(document.createElement("div"));
    elAnyway.className = "cp-qs__anyway";
    elAnyway.hidden = true;
    let typedValue = "";
    if (btnPrev) {
      btnPrev.setAttribute(
        "aria-label",
        typeof window.mankaiQsStrPrevMonth === "string" ? window.mankaiQsStrPrevMonth : "Previous month"
      );
    }
    if (btnNext) {
      btnNext.setAttribute(
        "aria-label",
        typeof window.mankaiQsStrNextMonth === "string" ? window.mankaiQsStrNextMonth : "Next month"
      );
    }
    function renderMonthGrid() {
      const y = viewMonth.getFullYear();
      const m = viewMonth.getMonth();
      const months = qsMonths();
      const weekStart = (Number(window.mankaiCalWeekStart) || 0) % 7;
      const heads = qsDayHeads().slice(weekStart).concat(qsDayHeads().slice(0, weekStart));
      elMonth.textContent = months[m] + " " + y;
      elGrid.innerHTML = "";
      for (let h = 0; h < 7; h++) {
        const hd = document.createElement("div");
        hd.className = "cp-qs__dhead";
        hd.textContent = heads[h];
        elGrid.appendChild(hd);
      }
      const first = new Date(y, m, 1);
      const firstDow = (first.getDay() - weekStart + 7) % 7;
      const dim = new Date(y, m + 1, 0).getDate();
      const todayYmd = siteTodayYmd();
      for (let p = 0; p < firstDow; p++) {
        const emp = document.createElement("div");
        emp.className = "cp-qs__day cp-qs__day--empty";
        elGrid.appendChild(emp);
      }
      for (let d = 1; d <= dim; d++) {
        const ds = y + "-" + pad(m + 1) + "-" + pad(d);
        if (ds < todayYmd) {
          const cellDisabled = document.createElement("button");
          cellDisabled.type = "button";
          cellDisabled.className = "cp-qs__day cp-qs__day--disabled";
          cellDisabled.textContent = String(d);
          cellDisabled.disabled = true;
          if (wizard) {
            styleWizardDay(cellDisabled, ds);
          }
          elGrid.appendChild(cellDisabled);
        } else {
          const cell = document.createElement("button");
          cell.type = "button";
          cell.className = "cp-qs__day";
          cell.textContent = String(d);
          cell.setAttribute("data-date", ds);
          if (ds === todayYmd) {
            cell.classList.add("cp-qs__day--today");
          }
          if (selectedDateStr === ds) {
            cell.classList.add("is-selected");
          }
          if (wizard) {
            styleWizardDay(cell, ds);
          }
          (function(dateStr, btn) {
            btn.addEventListener("click", function() {
              const prev = elGrid.querySelector(
                ".cp-qs__day.is-selected"
              );
              if (prev) {
                prev.classList.remove("is-selected");
              }
              btn.classList.add("is-selected");
              selectedDateStr = dateStr;
              if (hDate) {
                hDate.value = dateStr;
              }
              if (hTime) {
                hTime.value = "";
              }
              selectedSlotValue = "";
              clearAlert();
              loadSlots();
            });
          })(ds, cell);
          elGrid.appendChild(cell);
        }
      }
      if (wizard) {
        finishWizardGrid(firstDow + dim, y, m);
      }
      grayFullDays(elGrid, cfg);
    }
    function styleWizardDay(cell, ds) {
      cell.setAttribute("aria-label", longDate(ds));
      cell.classList.toggle("cp-qs__day--none", !!emptyDays[ds]);
    }
    function finishWizardGrid(used, y, m) {
      for (let tail = (7 - used % 7) % 7; tail > 0; tail--) {
        const filler = document.createElement("div");
        filler.className = "cp-qs__day cp-qs__day--empty";
        elGrid.appendChild(filler);
      }
      const t = siteTodayYmd().split("-");
      btnPrev.disabled = y === +t[0] && m === +t[1] - 1;
    }
    function setMsg(text, isErr, retry) {
      if (!elMsg) {
        return;
      }
      elMsg.textContent = text || "";
      elMsg.classList.toggle("cp-qs__msg--error", !!isErr);
      if (wizard && retry && text) {
        const again = document.createElement("button");
        again.type = "button";
        again.className = "crm-btn crm-btn--secondary crm-btn--sm cp-qs__retry";
        again.textContent = wizardStr("retry", "Try again");
        again.addEventListener("click", loadSlots);
        elMsg.appendChild(again);
      }
    }
    function setState(state) {
      if (wizard) {
        root.setAttribute("data-state", state);
      }
    }
    function clearAlert() {
      if (elAlert) {
        elAlert.hidden = true;
        elAlert.textContent = "";
      }
    }
    function markDay(ds, none) {
      const cell = elGrid.querySelector('[data-date="' + ds + '"]');
      if (none) {
        emptyDays[ds] = true;
      } else {
        delete emptyDays[ds];
      }
      if (cell) {
        cell.classList.toggle("cp-qs__day--none", none);
      }
    }
    function fillSlotsHead() {
      if (elSlotsTitle) {
        elSlotsTitle.textContent = slotsHeading(cfg, slotStartOnly);
      }
      if (elSlotsDate) {
        elSlotsDate.textContent = longDate(selectedDateStr);
      }
    }
    function noTimesText() {
      return wizardStr(
        "noSlotsOn",
        "Nothing is free on %s. Pick another day."
      ).replace("%s", longDate(selectedDateStr));
    }
    function pressSlot(prev, b) {
      if (prev) {
        prev.setAttribute("aria-pressed", "false");
      }
      b.setAttribute("aria-pressed", "true");
      clearAlert();
    }
    function slotButton(sl) {
      const b = document.createElement("button");
      b.type = "button";
      b.className = "cp-qs__slot";
      b.textContent = slotStartOnly ? formatAmpm(sl.value) || sl.label || sl.value : sl.label || sl.value;
      b.setAttribute("data-value", sl.value);
      b.addEventListener("click", function() {
        const prev = elSlots.querySelector(
          ".cp-qs__slot.is-selected"
        );
        if (prev) {
          prev.classList.remove("is-selected");
        }
        b.classList.add("is-selected");
        if (wizard) {
          pressSlot(prev, b);
        }
        selectedSlotValue = sl.value;
        if (hTime) {
          hTime.value = sl.value;
        }
        onSlotChange();
      });
      return b;
    }
    function pickTyped(sl) {
      let b = elSlots.querySelector('[data-value="' + sl.value + '"]');
      if (!b) {
        b = slotButton(sl);
        const later = Array.prototype.find.call(
          elSlots.children,
          function(other) {
            return other.getAttribute("data-value") > sl.value;
          }
        );
        elSlots.insertBefore(b, later || null);
      }
      setMsg("");
      setState("ready");
      typedValue = sl.value;
      b.click();
    }
    function loadSlots() {
      if (!selectedDateStr || !ajaxUrl || !nonce) {
        elSlots.innerHTML = "";
        if (elSlotsTitle) {
          elSlotsTitle.textContent = "";
        }
        return;
      }
      const mode = getMode();
      const fd = new FormData();
      fd.append("action", "mankai_cal_quick_slots");
      fd.append("nonce", nonce);
      fd.append("date", selectedDateStr);
      fd.append("pick_lead_id", getPickLeadId());
      fd.append("exclude_session_id", getExcludeSessionId());
      if (mode === "appointment") {
        fd.append("mode", "appointment");
        fd.append("appointment_type_id", getAppointmentTypeId());
        fd.append(
          "appointment_duration",
          String(getLegacyDuration())
        );
      } else {
        fd.append("mode", "session");
        fd.append("session_type", getSessionType());
        fd.append(
          "session_duration",
          String(sessionMinutes(cfg))
        );
      }
      if (typedValue && hTime && hTime.value === typedValue) {
        hTime.value = "";
        selectedSlotValue = "";
      }
      typedValue = "";
      elAnyway.innerHTML = "";
      elAnyway.hidden = true;
      setMsg("");
      elSlots.innerHTML = "";
      if (elSlotsTitle) {
        elSlotsTitle.textContent = "";
      }
      if (wizard) {
        setState("loading");
        fillSlotsHead();
        setMsg(wizardStr("loading", "Finding times\u2026"));
      }
      const asked = ++slotsAsked;
      fetch(ajaxUrl, {
        method: "POST",
        body: fd,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(resp) {
        if (asked !== slotsAsked) {
          return;
        }
        if (!resp || !resp.success || !resp.data) {
          setMsg(
            resp && resp.data && resp.data.message || (typeof window.mankaiQsStrLoadFailed === "string" ? window.mankaiQsStrLoadFailed : "Could not load slots."),
            true,
            true
          );
          setState("error");
          return;
        }
        const data = resp.data;
        if (data.needs_type) {
          setMsg(
            typeof window.mankaiQsStrSelectType === "string" ? window.mankaiQsStrSelectType : "Select a type first."
          );
          return;
        }
        const slots = data.slots || [];
        if (wizard) {
          markDay(selectedDateStr, !slots.length);
          setState(slots.length ? "ready" : "empty");
        }
        if (elSlotsTitle && (slots.length || !wizard)) {
          elSlotsTitle.textContent = slotsHeading(
            cfg,
            slotStartOnly
          );
        }
        const none = wizard ? noTimesText() : window.mankaiQsStrNoSlots || "No times for this date.";
        setMsg(slots.length ? "" : data.note || none);
        if (data.anyway) {
          const inColumn = wizard && !slots.length;
          (inColumn ? elSlots.parentNode : root).appendChild(
            elAnyway
          );
          elAnyway.hidden = false;
          offerAnyway(
            elAnyway,
            cfg,
            selectedDateStr,
            pickTyped
          );
        }
        slots.forEach(function(sl) {
          elSlots.appendChild(slotButton(sl));
        });
        if (hTime && hTime.value) {
          const wantNorm = slotTimeKey(hTime.value);
          if (wantNorm) {
            const btns = elSlots.querySelectorAll(".cp-qs__slot");
            for (let k = 0; k < btns.length; k++) {
              if (slotTimeKey(
                btns[k].getAttribute(
                  "data-value"
                ) || ""
              ) === wantNorm) {
                btns[k].click();
                break;
              }
            }
          }
        }
        if (wizard && hTime && hTime.value && !elSlots.querySelector(".cp-qs__slot.is-selected")) {
          hTime.value = "";
          selectedSlotValue = "";
        }
      }).catch(function() {
        if (asked !== slotsAsked) {
          return;
        }
        setMsg(
          typeof window.mankaiQsStrNetworkError === "string" && !wizard ? window.mankaiQsStrNetworkError : wizardStr("loadFailed", "Network error."),
          true,
          true
        );
        setState("error");
      });
    }
    btnPrev.addEventListener("click", function() {
      viewMonth.setMonth(viewMonth.getMonth() - 1);
      const t = siteTodayYmd().split("-");
      const cur = new Date(
        parseInt(t[0], 10),
        parseInt(t[1], 10) - 1,
        1
      );
      if (viewMonth < cur) {
        viewMonth = cur;
      }
      renderMonthGrid();
    });
    btnNext.addEventListener("click", function() {
      viewMonth.setMonth(viewMonth.getMonth() + 1);
      renderMonthGrid();
    });
    const refreshTypes = function() {
      emptyDays = {};
      forgetFreeDays();
      renderMonthGrid();
      if (selectedDateStr) {
        loadSlots();
      }
    };
    mountEl._cpQsDestroy = function() {
      mountEl.innerHTML = "";
    };
    mountEl._cpQsRefresh = refreshTypes;
    mountEl._cpQsPickToday = function() {
      selectedDateStr = siteTodayYmd();
      if (hDate) {
        hDate.value = selectedDateStr;
      }
      const t = selectedDateStr.split("-");
      viewMonth = new Date(
        parseInt(t[0], 10),
        parseInt(t[1], 10) - 1,
        1
      );
      renderMonthGrid();
      loadSlots();
    };
    mountEl._cpQsPickDate = function(dateStr, timeStr) {
      let want = /^\d{4}-\d{2}-\d{2}$/.test(String(dateStr || "")) ? String(dateStr) : "";
      const today = siteTodayYmd();
      if (!want || want < today) {
        want = today;
      }
      selectedDateStr = want;
      if (hDate) {
        hDate.value = want;
      }
      selectedSlotValue = timeStr ? slotTimeKey(timeStr) : "";
      if (hTime) {
        hTime.value = selectedSlotValue;
      }
      const p2 = want.split("-");
      viewMonth = new Date(
        parseInt(p2[0], 10),
        parseInt(p2[1], 10) - 1,
        1
      );
      renderMonthGrid();
      loadSlots();
    };
    renderMonthGrid();
    if (hDate && hDate.value && /^\d{4}-\d{2}-\d{2}$/.test(hDate.value)) {
      selectedDateStr = hDate.value;
      const p = hDate.value.split("-");
      viewMonth = new Date(
        parseInt(p[0], 10),
        parseInt(p[1], 10) - 1,
        1
      );
      renderMonthGrid();
      loadSlots();
    }
    return mountEl;
  };
})();
