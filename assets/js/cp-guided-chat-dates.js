(function() {
  "use strict";
  const PARTS = window.mankaiGuidedChatParts = window.mankaiGuidedChatParts || {};
  const ICON_PREV = "m15 6-6 6 6 6";
  const ICON_NEXT = "m9 6 6 6-6 6";
  const SUNDAY = "2023-01-0";
  let hold = null;
  let lastBlock = {};
  let lastSaid = "";
  function pad(n) {
    return String(n).padStart(2, "0");
  }
  function toDate(str) {
    const p = String(str).split("-");
    return new Date(Date.UTC(+p[0], +p[1] - 1, +p[2] || 1));
  }
  function toStr(d) {
    return d.getUTCFullYear() + "-" + pad(d.getUTCMonth() + 1) + "-" + pad(d.getUTCDate());
  }
  function shiftDays(str, n) {
    const d = toDate(str);
    d.setUTCDate(d.getUTCDate() + n);
    return toStr(d);
  }
  function daysIn(month) {
    const d = toDate(month + "-01");
    return new Date(
      Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 0)
    ).getUTCDate();
  }
  function shiftMonth(str, n) {
    const d = toDate(str);
    const day = d.getUTCDate();
    d.setUTCDate(1);
    d.setUTCMonth(d.getUTCMonth() + n);
    const month = toStr(d).slice(0, 7);
    return month + "-" + pad(Math.min(day, daysIn(month)));
  }
  function monthOf(str) {
    return String(str).slice(0, 7);
  }
  function fmt(K, str, opts) {
    const options = Object.assign({ timeZone: "UTC" }, opts);
    const lang = K.lang();
    try {
      return new Intl.DateTimeFormat(lang || void 0, options).format(
        toDate(str)
      );
    } catch {
      try {
        return new Intl.DateTimeFormat(void 0, options).format(
          toDate(str)
        );
      } catch {
        return String(str);
      }
    }
  }
  function weekStart(K) {
    try {
      const loc = new Intl.Locale(K.lang() || navigator.language);
      const info = typeof loc.getWeekInfo === "function" ? loc.getWeekInfo() : loc.weekInfo;
      if (info && info.firstDay) {
        return info.firstDay % 7;
      }
    } catch {
    }
    return 0;
  }
  function clockText(seconds) {
    return Math.floor(seconds / 60) + ":" + pad(seconds % 60);
  }
  function navButton(K, label, iconPath) {
    const btn = K.h("button", "cp-gchat__nav", "", {
      type: "button",
      "aria-label": label
    });
    btn.appendChild(K.icon(iconPath, 16));
    return btn;
  }
  function weekdayRow(st) {
    const K = st.K;
    const row = K.h("div", "cp-gchat__cal-row", "", { role: "row" });
    for (let i = 0; i < 7; i++) {
      const date = SUNDAY + (1 + (st.weekStart + i) % 7);
      row.appendChild(
        K.h(
          "div",
          "cp-gchat__cal-dow",
          fmt(K, date, { weekday: "short" }),
          {
            role: "columnheader",
            "aria-label": fmt(K, date, { weekday: "long" })
          }
        )
      );
    }
    return row;
  }
  function dayLabel(st, date, open) {
    const K = st.K;
    const text = fmt(K, date, {
      weekday: "long",
      year: "numeric",
      month: "long",
      day: "numeric"
    });
    if (open === null) {
      return text;
    }
    return text + ", " + (open ? K.S("dayOpen", "available") : K.S("dayClosed", "not available"));
  }
  function dayButton(st, date) {
    const loaded = st.days !== null;
    const open = loaded && !!st.days[date];
    const past = date < st.today;
    let cls = "cp-gchat__day " + (open ? "is-open" : "is-closed");
    cls += date === st.today ? " is-today" : "";
    cls += date === st.selected ? " is-selected" : "";
    cls += past ? " is-past" : "";
    const btn = st.K.h("button", cls, String(+date.slice(8)), {
      type: "button",
      "data-date": date,
      tabindex: date === st.focusDate ? "0" : "-1",
      "aria-label": dayLabel(st, date, loaded ? open : null)
    });
    if (date === st.selected) {
      btn.setAttribute("aria-pressed", "true");
    }
    if (past) {
      btn.setAttribute("aria-disabled", "true");
    }
    btn.addEventListener("click", function() {
      pickDay(st, date, btn);
    });
    return btn;
  }
  function dayCell(st, date) {
    const cell = st.K.h("div", "cp-gchat__cal-cell", "", {
      role: "gridcell"
    });
    if (date) {
      cell.appendChild(dayButton(st, date));
    } else {
      cell.setAttribute("aria-hidden", "true");
    }
    return cell;
  }
  function syncNav(st) {
    const busy = st.days === null;
    st.prevBtn.setAttribute(
      "aria-disabled",
      busy || !st.prev ? "true" : "false"
    );
    st.nextBtn.setAttribute(
      "aria-disabled",
      busy || !st.next ? "true" : "false"
    );
  }
  function paint(st) {
    const K = st.K;
    const label = fmt(K, st.month + "-01", {
      month: "long",
      year: "numeric"
    });
    st.label.textContent = label;
    st.grid.textContent = "";
    st.grid.setAttribute("aria-label", label);
    st.grid.setAttribute(
      "aria-busy",
      st.days === null ? "true" : "false"
    );
    st.grid.appendChild(weekdayRow(st));
    const first = toDate(st.month + "-01").getUTCDay();
    const cells = [];
    for (let i = 0; i < (first - st.weekStart + 7) % 7; i++) {
      cells.push("");
    }
    for (let d = 1; d <= daysIn(st.month); d++) {
      cells.push(st.month + "-" + pad(d));
    }
    while (cells.length % 7) {
      cells.push("");
    }
    for (let r = 0; r < cells.length; r += 7) {
      const row = K.h("div", "cp-gchat__cal-row", "", { role: "row" });
      cells.slice(r, r + 7).forEach(function(date) {
        row.appendChild(dayCell(st, date));
      });
      st.grid.appendChild(row);
    }
  }
  function defaultFocus(st, preferred) {
    const inMonth = function(date) {
      return typeof date === "string" && monthOf(date) === st.month;
    };
    if (inMonth(preferred)) {
      return preferred;
    }
    if (inMonth(st.selected)) {
      return st.selected;
    }
    if (inMonth(st.today)) {
      return st.today;
    }
    const open = Object.keys(st.days || {}).sort();
    return open.length ? open[0] : st.month + "-01";
  }
  function focusTile(st, date, quiet) {
    let target = null;
    st.grid.querySelectorAll("button[data-date]").forEach(function(tile) {
      const on = tile.getAttribute("data-date") === date;
      tile.setAttribute("tabindex", on ? "0" : "-1");
      target = on ? tile : target;
    });
    st.focusDate = date;
    if (target) {
      target.focus({ preventScroll: !!quiet });
    }
  }
  function calError(st, err) {
    const K = st.K;
    st.msg.textContent = "";
    const rate = err && err.code === "rate";
    st.msg.appendChild(
      K.h(
        "span",
        "",
        rate ? K.S("rate", "Please wait a moment, then try again.") : K.S("error", "Something went wrong. Please try again.")
      )
    );
    st.msg.appendChild(
      K.pill(K.S("retry", "Try again"), function() {
        loadMonth(st, st.month, false);
      })
    );
    st.msg.hidden = false;
  }
  function loadMonth(st, month, focus) {
    const seq = ++st.seq;
    st.month = month;
    st.days = null;
    st.msg.hidden = true;
    paint(st);
    syncNav(st);
    return st.K.request("GET", "dates", { month, type: st.type }).then(function(res) {
      if (seq !== st.seq) {
        return;
      }
      st.days = {};
      (res.days || []).forEach(function(day) {
        st.days[day] = true;
      });
      st.prev = !!res.prev;
      st.next = !!res.next;
      st.today = res.today || st.today;
      st.focusDate = defaultFocus(st, focus);
      paint(st);
      syncNav(st);
      if (focus) {
        focusTile(st, st.focusDate, focus === true);
      }
    }).catch(function(err) {
      if (seq === st.seq) {
        st.days = {};
        paint(st);
        calError(st, err);
      }
    });
  }
  function gotoDate(st, target) {
    const month = monthOf(target);
    if (month === st.month) {
      focusTile(st, target);
      return;
    }
    if (month < st.month ? st.prev : st.next) {
      loadMonth(st, month, target);
    }
  }
  function onGridKey(st, ev) {
    const tile = ev.target.closest && ev.target.closest("button[data-date]");
    if (!tile || ev.altKey || ev.ctrlKey || ev.metaKey) {
      return;
    }
    const date = tile.getAttribute("data-date");
    const idx = (toDate(date).getUTCDay() - st.weekStart + 7) % 7;
    const moves = {
      ArrowLeft: shiftDays(date, -1),
      ArrowRight: shiftDays(date, 1),
      ArrowUp: shiftDays(date, -7),
      ArrowDown: shiftDays(date, 7),
      Home: shiftDays(date, -idx),
      End: shiftDays(date, 6 - idx),
      PageUp: shiftMonth(date, -1),
      PageDown: shiftMonth(date, 1)
    };
    if (moves[ev.key]) {
      ev.preventDefault();
      gotoDate(st, moves[ev.key]);
    }
  }
  function stepMonth(st, step) {
    const open = step < 0 ? st.prev : st.next;
    if (st.days === null || !open) {
      return;
    }
    loadMonth(st, monthOf(shiftMonth(st.month + "-01", step)), false);
  }
  function buildPicker(st) {
    const K = st.K;
    const box = K.h("div", "cp-gchat__picker");
    const head = K.h("div", "cp-gchat__cal-head");
    st.prevBtn = navButton(
      K,
      K.S("prevMonth", "Previous month"),
      ICON_PREV
    );
    st.nextBtn = navButton(
      K,
      K.S("nextMonth", "Next month"),
      ICON_NEXT
    );
    st.label = K.h("div", "cp-gchat__cal-month", "", {
      "aria-live": "polite"
    });
    st.prevBtn.addEventListener("click", function() {
      stepMonth(st, -1);
    });
    st.nextBtn.addEventListener("click", function() {
      stepMonth(st, 1);
    });
    head.append(st.prevBtn, st.label, st.nextBtn);
    st.grid = K.h("div", "cp-gchat__cal-grid", "", { role: "grid" });
    st.grid.addEventListener("keydown", function(ev) {
      onGridKey(st, ev);
    });
    st.msg = K.h("p", "cp-gchat__cal-msg", "", { role: "alert" });
    st.msg.hidden = true;
    box.append(head, st.grid, st.msg);
    return box;
  }
  function calendar(K, block) {
    const st = {
      K,
      block,
      month: block.first_month || K.today().slice(0, 7),
      type: String(block.default_type || ""),
      days: null,
      prev: false,
      next: false,
      today: K.today(),
      focusDate: "",
      selected: "",
      busy: false,
      seq: 0,
      weekStart: weekStart(K)
    };
    K.choices(buildPicker(st));
    loadMonth(st, st.month, K.isOpen());
  }
  function changePill(K) {
    return K.backPill(
      K.S("changeSession", "Change session"),
      function() {
        K.retire();
        picker(
          K,
          Object.assign({}, lastBlock, { default_type: "" })
        );
      }
    );
  }
  function calendarStep(K, block) {
    lastBlock = block;
    lastSaid = "";
    K.say(block.intro);
    calendar(K, block);
    K.backRow(
      (block.types || []).length > 1 ? [changePill(K)] : []
    );
  }
  function picker(K, block) {
    if (block.default_type || !(block.types || []).length) {
      calendarStep(K, block);
      return;
    }
    K.chooseType({
      types: block.types,
      groups: block.groups,
      prompt: block.type_prompt,
      pick: block.pick_prompt,
      done(type) {
        calendarStep(
          K,
          Object.assign({}, block, { default_type: type.key })
        );
      }
    });
  }
  function fetchDay(K, date, type, alt) {
    return K.request("GET", "day", {
      date,
      type: type || "",
      alt: alt ? 1 : 0
    });
  }
  function pickDay(st, date, tile) {
    const K = st.K;
    if (st.busy || date < st.today) {
      return;
    }
    st.busy = true;
    st.selected = date;
    st.focusDate = date;
    st.grid.querySelectorAll("button[data-date]").forEach(function(other) {
      const on = other === tile;
      other.classList.toggle("is-selected", on);
      other.setAttribute("aria-pressed", on ? "true" : "false");
    });
    fetchDay(K, date, st.type).then(function(res) {
      K.retire();
      K.visitor(
        res.label || fmt(K, date, {
          weekday: "long",
          month: "long",
          day: "numeric"
        })
      );
      showDay(K, res, date, st.type);
    }).catch(function(err) {
      st.busy = false;
      st.selected = "";
      tile.classList.remove("is-selected");
      tile.setAttribute("aria-pressed", "false");
      K.say(K.errorText(err));
    });
  }
  function goDay(K, date, type, echo, alt) {
    K.retire();
    if (echo) {
      K.visitor(echo);
    }
    const wait = K.loading();
    return fetchDay(K, date, type, alt).then(function(res) {
      wait.remove();
      showDay(K, res, date, type);
    }).catch(function(err) {
      wait.remove();
      K.showError(err, function() {
        goDay(K, date, type, "");
      });
    });
  }
  function typeChoices(K, res, date) {
    const box = K.h("div", "cp-gchat__topics");
    res.types.forEach(function(type) {
      box.appendChild(
        K.topicButton(type.label, function() {
          goDay(K, date, type.key, type.label);
        })
      );
    });
    K.choices(box);
  }
  const FIRST_TIMES = 12;
  function timeChoices(K, times, date, type) {
    const box = K.h("div", "cp-gchat__times");
    const addTime = function(slot) {
      box.appendChild(
        K.pill(slot.label, function() {
          holdSlot(K, date, type, slot, false);
        })
      );
    };
    times.slice(0, FIRST_TIMES).forEach(addTime);
    if (times.length > FIRST_TIMES) {
      const more = K.pill(K.S("moreTimes", "More times"), function() {
        more.remove();
        times.slice(FIRST_TIMES).forEach(addTime);
        box.children[FIRST_TIMES].focus();
      });
      box.appendChild(more);
    }
    K.choices(box);
  }
  function altChoices(K, alternatives, type) {
    const box = K.h("div", "cp-gchat__topics");
    alternatives.forEach(function(alt) {
      box.appendChild(
        K.topicButton(alt.label, function() {
          goDay(K, alt.date, type, alt.label, true);
        })
      );
    });
    K.choices(box);
  }
  function anotherDatePill(K, type) {
    return K.pill(K.S("anotherDate", "Pick another date"), function() {
      lastSaid = "";
      const month = K.context().length ? monthOf(K.context()[0].date) : "";
      K.retire();
      K.visitor(K.S("anotherDate", "Pick another date"));
      calendarStep(
        K,
        Object.assign({}, lastBlock, {
          default_type: type,
          first_month: month || lastBlock.first_month
        })
      );
    });
  }
  function showDay(K, res, date, type) {
    const chosen = String(res.type || type || "");
    K.setDate(date, chosen);
    if (lastSaid !== date + "|" + res.open) {
      K.say(res.say);
      lastSaid = date + "|" + res.open;
    }
    if (res.open && !chosen && (res.types || []).length) {
      K.say(res.types_say);
      typeChoices(K, res, date);
    } else if (res.open && (res.times || []).length) {
      K.say(res.times_say);
      timeChoices(K, res.times, date, chosen);
    }
    if ((res.alternatives || []).length) {
      K.say(res.alt_say);
      altChoices(K, res.alternatives, chosen);
    }
    const extras = [];
    const url = K.safeUrl(res.book && res.book.url);
    if (url) {
      extras.push(
        K.linkPill(
          res.book.label || K.S("bookNow", "Book now"),
          url,
          "is-primary"
        )
      );
    }
    extras.push(anotherDatePill(K, chosen));
    K.backRow(extras);
  }
  const HOLD_KEY = "cp_gchat_hold";
  function saveHold(data) {
    try {
      if (data) {
        window.sessionStorage.setItem(
          HOLD_KEY,
          JSON.stringify(data)
        );
      } else {
        window.sessionStorage.removeItem(HOLD_KEY);
      }
    } catch {
    }
    window.dispatchEvent(
      new window.CustomEvent("cp-gchat-hold", { detail: data || null })
    );
  }
  function clearHold() {
    if (!hold) {
      return;
    }
    window.clearInterval(hold.timer);
    hold.card.remove();
    hold = null;
  }
  function tickHold() {
    if (!hold) {
      return;
    }
    const left = Math.round((hold.until - Date.now()) / 1e3);
    if (left > 0) {
      hold.clock.textContent = clockText(left);
      return;
    }
    const K = hold.K;
    clearHold();
    saveHold(null);
    K.say(K.holdEnded());
  }
  function heldLabel(K, when) {
    return when ? K.S("heldWhen", "%s, held for").replace("%s", () => when) : K.S("held", "Held for you");
  }
  function holdCard(K, res) {
    const card = K.h("div", "cp-gchat__hold");
    const timer = K.h("span", "cp-gchat__timer", "", { role: "timer" });
    const clock = K.h("span", "cp-gchat__timer-clock");
    timer.append(K.h("span", "", heldLabel(K, res.when)), clock);
    card.appendChild(timer);
    const url = K.safeUrl(res.book && res.book.url);
    if (url) {
      card.appendChild(
        K.linkPill(
          res.book.label || K.S("bookNow", "Book now"),
          url,
          "is-primary"
        )
      );
    }
    return { card, clock };
  }
  function holdMade(K, res, date, type) {
    clearHold();
    K.setDate(date, type);
    K.say(res.say);
    const parts = holdCard(K, res);
    const seconds = parseInt(res.expires_in, 10) || (parseInt(res.minutes, 10) || 10) * 60;
    K.add(parts.card);
    K.focusOn(parts.card.querySelector("a"));
    hold = {
      K,
      card: parts.card,
      clock: parts.clock,
      until: Date.now() + seconds * 1e3,
      timer: window.setInterval(tickHold, 1e3)
    };
    saveHold({
      until: hold.until,
      when: String(res.when || ""),
      url: K.safeUrl(res.book && res.book.url) || "",
      token: String((K.boot() || {}).token || "")
    });
    tickHold();
    K.backRow([anotherDatePill(K, type)]);
  }
  function restoreHold(K, saved) {
    if (hold || !saved || saved.until - Date.now() < 1e3) {
      return;
    }
    const parts = holdCard(K, {
      book: { url: saved.url },
      when: saved.when
    });
    K.add(parts.card);
    K.focusOn(parts.card.querySelector("a"));
    bringIntoView(parts.card);
    hold = {
      K,
      card: parts.card,
      clock: parts.clock,
      until: saved.until,
      timer: window.setInterval(tickHold, 1e3)
    };
    tickHold();
  }
  function bringIntoView(card) {
    window.requestAnimationFrame(function() {
      window.requestAnimationFrame(function() {
        const body = card.closest(".cp-gchat__body");
        if (body) {
          body.scrollTop = body.scrollHeight;
        }
      });
    });
  }
  window.addEventListener("cp-gchat-show-hold", function() {
    const link = hold && hold.card.isConnected && hold.card.querySelector("a");
    if (link) {
      bringIntoView(hold.card);
      link.focus({ preventScroll: true });
    }
  });
  function holdFailed(K, err, date, type, slot) {
    if (err && err.code === "taken") {
      const times = err.body && err.body.times;
      K.say(err.message);
      if (Array.isArray(times) && times.length) {
        timeChoices(K, times, date, type);
      }
      K.backRow([anotherDatePill(K, type)]);
      return;
    }
    K.showError(err, function() {
      holdSlot(K, date, type, slot, true);
    });
  }
  function holdSlot(K, date, type, slot, again) {
    if (!again) {
      K.retire();
      K.visitor(slot.label);
    }
    const wait = K.loading();
    return K.request("POST", "hold", { date, time: slot.value, type }).then(function(res) {
      wait.remove();
      holdMade(K, res, date, type);
    }).catch(function(err) {
      wait.remove();
      holdFailed(K, err, date, type, slot);
    });
  }
  PARTS.dates = { picker, restoreHold };
})();
