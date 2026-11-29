(function() {
  const page = document.querySelector(".cpm-calendar-page");
  const viewport = page ? page.querySelector(".cpm-cal-viewport") : null;
  const track = viewport ? viewport.querySelector(".cpm-cal-track") : null;
  const cfg = window.mankaiMobileCalendar;
  if (!track || !cfg || !cfg.month || !cfg.ajaxUrl || !cfg.fragNonce || page.hasAttribute("data-cpm-cal-months")) {
    return;
  }
  page.setAttribute("data-cpm-cal-months", "1");
  const text = cfg.i18n || {};
  const todayYmd = String(cfg.today || "");
  const todayYm = todayYmd.slice(0, 7);
  const SLIDE_MIN_MS = 150;
  const SLIDE_MAX_MS = 300;
  const FRESH_MS = 45e3;
  const RETRY_MS = 4e3;
  const FETCH_MS = 15e3;
  const PREFETCH_MS = 250;
  const ADDRESS_MS = 250;
  const reduceMotion = window.matchMedia ? window.matchMedia("(prefers-reduced-motion: reduce)") : { matches: false };
  const titleBox = page.querySelector(".cpm-cal-title");
  const titleText = page.querySelector(".cpm-cal-title__text");
  const titleLive = page.querySelector(".cpm-cal-title .cpm-cal-sr");
  const todayBtn = page.querySelector("[data-cal-today]");
  const stepLinks = Array.from(page.querySelectorAll("[data-cal-step]"));
  const baseUrl = stepLinks.length ? stepLinks[0].href : window.location.href;
  const names = Object.assign({}, cfg.months);
  const cache = /* @__PURE__ */ new Map();
  const inflight = /* @__PURE__ */ new Map();
  const failedAt = /* @__PURE__ */ new Map();
  let epoch = 0;
  let closedDays = Array.isArray(cfg.closedDays) ? cfg.closedDays : [];
  let cur = cfg.month;
  let panes = null;
  let anim = null;
  let addressTimer = 0;
  let toldAbout = "";
  function toastError(message) {
    if (window.mankaiPortalToast) {
      window.mankaiPortalToast.show({
        variant: "error",
        title: text.errorTitle || "",
        message
      });
    }
  }
  function monthNumber(ym) {
    return Number(ym.slice(0, 4)) * 12 + Number(ym.slice(5, 7)) - 1;
  }
  function shiftMonth(ym, delta) {
    const n = monthNumber(ym) + delta;
    const year = Math.floor(n / 12);
    const month = n - year * 12 + 1;
    return year + "-" + (month < 10 ? "0" : "") + month;
  }
  function monthNames(ym) {
    if (!names[ym]) {
      const year = Number(ym.slice(0, 4));
      const date = new Date(
        Date.UTC(year, Number(ym.slice(5, 7)) - 1, 15)
      );
      const spell = function(style) {
        try {
          return new window.Intl.DateTimeFormat(
            document.documentElement.lang || void 0,
            { month: style, year: "numeric", timeZone: "UTC" }
          ).format(date);
        } catch {
          return ym;
        }
      };
      names[ym] = [spell("long"), spell("short")];
    }
    return names[ym];
  }
  function monthUrl(ym, lean) {
    const url = new URL(baseUrl, window.location.href);
    url.searchParams.set("cp_cal_month", ym);
    if (lean) {
      url.searchParams.set("cp_cal_lean", "1");
    } else {
      url.searchParams.delete("cp_cal_lean");
    }
    return url.toString();
  }
  function parseMonth(resp) {
    const html = resp && resp.success && resp.data ? resp.data.html : "";
    const doc = new window.DOMParser().parseFromString(
      html || "",
      "text/html"
    );
    const grid = doc.querySelector(".cpm-cal-grid");
    const node = doc.getElementById("cpm-cal-data");
    if (!grid || !node) {
      throw new Error("not a month");
    }
    return {
      grid: grid.innerHTML,
      data: JSON.parse(node.textContent || "{}"),
      at: Date.now()
    };
  }
  function requestMonth(ym) {
    const body = new window.FormData();
    body.append("action", "mankai_mobile_fragment");
    body.append("nonce", cfg.fragNonce);
    body.append("url", monthUrl(ym, true));
    const ctrl = window.AbortController ? new window.AbortController() : null;
    const timer = window.setTimeout(function() {
      if (ctrl) {
        ctrl.abort();
      }
    }, FETCH_MS);
    return window.fetch(cfg.ajaxUrl, {
      method: "POST",
      body,
      credentials: "same-origin",
      signal: ctrl ? ctrl.signal : void 0
    }).then(function(r) {
      return r.json();
    }).then(parseMonth).finally(function() {
      window.clearTimeout(timer);
    });
  }
  function load(ym, force) {
    const have = cache.get(ym);
    if (have && !force && Date.now() - have.at < FRESH_MS) {
      return Promise.resolve(have);
    }
    if (inflight.has(ym)) {
      return inflight.get(ym);
    }
    if (!force && Date.now() - (failedAt.get(ym) || 0) < RETRY_MS) {
      return Promise.resolve(have || null);
    }
    const asked = epoch;
    const promise = requestMonth(ym).then(
      function(entry) {
        if (asked !== epoch) {
          return load(ym, force);
        }
        cache.set(ym, entry);
        failedAt.delete(ym);
        return entry;
      },
      function() {
        if (asked === epoch) {
          failedAt.set(ym, Date.now());
        }
        return have || null;
      }
    ).finally(function() {
      if (inflight.get(ym) === promise) {
        inflight.delete(ym);
      }
    });
    inflight.set(ym, promise);
    return promise;
  }
  function applyData(entry) {
    const data = entry.data || {};
    window.mankaiMobileCal = window.mankaiMobileCal || {};
    window.mankaiMobileCal.dayEventData = data.dayEvents || {};
    window.mankaiMobileCal.dayLabels = data.dayLabels || {};
    window.mankaiMobileCal.dateLabels = data.dateLabels || {};
  }
  function noteClosedDays(pane) {
    const found = {};
    pane.querySelectorAll(".cpm-cal-grid__day--closed").forEach(
      function(tile) {
        const date = tile.getAttribute("data-date") || "";
        const day = (/* @__PURE__ */ new Date(date + "T12:00:00Z")).getUTCDay();
        if (!Number.isNaN(day)) {
          found[day] = true;
        }
      }
    );
    if (pane.querySelector(".cpm-cal-grid__day")) {
      closedDays = Object.keys(found).map(Number);
    }
  }
  function emptyTiles(ym) {
    const year = Number(ym.slice(0, 4));
    const month = Number(ym.slice(5, 7)) - 1;
    const weekStart = (Number(cfg.weekStart) || 0) % 7;
    const lead = (new Date(Date.UTC(year, month, 1)).getUTCDay() - weekStart + 7) % 7;
    const length = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();
    const count = Math.ceil((lead + length) / 7) * 7;
    let html = "";
    for (let i = 0; i < count; i++) {
      const day = new Date(Date.UTC(year, month, 1 - lead + i));
      const ymd = day.toISOString().slice(0, 10);
      const other = day.getUTCMonth() !== month;
      const closed = !other && closedDays.indexOf((i + weekStart) % 7) !== -1;
      let cls = "cpm-cal-grid__day";
      if (other) {
        cls += " cpm-cal-grid__day--other-month";
      }
      if (ymd === todayYmd) {
        cls += " cpm-cal-grid__day--today";
      } else if (ymd < todayYmd) {
        cls += " cpm-cal-grid__day--past";
      }
      cls += closed ? " cpm-cal-grid__day--closed" : "";
      html += '<div class="' + cls + '" data-date="' + ymd + '">';
      html += '<span class="cpm-cal-grid__num">' + day.getUTCDate() + "</span>";
      if (closed) {
        html += '<span class="cpm-cal-grid__closed">' + (text.closed || "") + "</span>";
      }
      html += "</div>";
    }
    return html;
  }
  function setGrid(pane, html, ready) {
    const grid = document.createElement("div");
    grid.className = "cpm-cal-grid";
    grid.setAttribute("role", "group");
    grid.setAttribute("aria-label", text.days || "");
    if (!ready) {
      grid.setAttribute("aria-hidden", "true");
    }
    grid.innerHTML = html;
    pane.el.textContent = "";
    pane.el.appendChild(grid);
    pane.el.classList.toggle("is-pending", !ready);
    if (window.mankaiMobileCal && window.mankaiMobileCal.fitTiles) {
      window.mankaiMobileCal.fitTiles(pane.el);
    }
  }
  function paint(pane, entry) {
    if (pane.at !== entry.at) {
      if (pane.grid !== entry.grid) {
        setGrid(pane, entry.grid, true);
      }
      pane.el.classList.remove("is-pending");
      pane.grid = entry.grid;
      pane.at = entry.at;
    }
    if (pane === panes.cur) {
      applyData(entry);
      noteClosedDays(pane.el);
      toldAbout = "";
    }
  }
  function fillPane(pane, ym, quiet) {
    const have = cache.get(ym);
    if (pane.ym !== ym) {
      pane.ym = ym;
      pane.el.setAttribute("data-month", ym);
      pane.grid = "";
      pane.at = 0;
      setGrid(pane, emptyTiles(ym), false);
    }
    if (have) {
      paint(pane, have);
    }
    if (quiet || have && Date.now() - have.at < FRESH_MS) {
      return;
    }
    load(ym).then(function(entry) {
      if (pane.ym !== ym) {
        return;
      }
      if (entry) {
        paint(pane, entry);
      } else if (!pane.at && pane === panes.cur && toldAbout !== ym) {
        toldAbout = ym;
        toastError(text.monthFailed || "");
      }
    });
  }
  function resetPane(pane) {
    const ym = pane.ym;
    pane.ym = "";
    fillPane(pane, ym);
  }
  function updateTitle() {
    const label = monthNames(cur);
    const away = cur !== todayYm;
    if (todayBtn) {
      todayBtn.hidden = !away;
    }
    if (titleLive) {
      titleLive.textContent = label[0];
    }
    if (!titleText || !titleBox) {
      return;
    }
    titleText.textContent = label[0];
    if (away || titleBox.scrollWidth > titleBox.clientWidth + 1) {
      titleText.textContent = label[1];
    }
  }
  function updateSteps() {
    stepLinks.forEach(function(link) {
      const step = Number(link.getAttribute("data-cal-step"));
      link.href = monthUrl(shiftMonth(cur, step), false);
    });
  }
  function writeAddress() {
    try {
      const url = new URL(window.location.href);
      if (cur === todayYm) {
        url.searchParams.delete("cp_cal_month");
      } else {
        url.searchParams.set("cp_cal_month", cur);
      }
      if (url.href !== window.location.href) {
        window.history.replaceState(
          window.history.state,
          "",
          url.href
        );
      }
    } catch {
    }
  }
  function reconcile() {
    fillPane(panes.prev, shiftMonth(cur, -1));
    fillPane(panes.cur, cur);
    fillPane(panes.next, shiftMonth(cur, 1));
    if (cache.size > 16) {
      const here = monthNumber(cur);
      cache.forEach(function(entry, ym) {
        if (Math.abs(monthNumber(ym) - here) > 6) {
          cache.delete(ym);
        }
      });
    }
  }
  function setCurrent(ym) {
    cur = ym;
    [panes.prev, panes.cur, panes.next].forEach(function(pane) {
      const here = pane === panes.cur;
      pane.el.classList.toggle("is-current", here);
      pane.el.toggleAttribute("inert", !here);
      if (here) {
        pane.el.removeAttribute("aria-hidden");
      } else {
        pane.el.setAttribute("aria-hidden", "true");
      }
    });
    updateTitle();
    updateSteps();
    window.clearTimeout(addressTimer);
    addressTimer = window.setTimeout(writeAddress, ADDRESS_MS);
    if (cache.has(ym)) {
      applyData(cache.get(ym));
    }
  }
  function settle() {
    if (anim) {
      window.clearTimeout(anim.timer);
      anim = null;
    }
    track.style.transition = "";
    track.style.transform = "";
    reconcile();
  }
  function slide(from, to, speed) {
    if (from === to || reduceMotion.matches) {
      settle();
      return;
    }
    track.getBoundingClientRect();
    const ms = Math.round(
      Math.min(
        SLIDE_MAX_MS,
        Math.max(
          SLIDE_MIN_MS,
          Math.abs(to - from) / Math.max(speed || 0, 0.6)
        )
      )
    );
    track.style.transition = "transform " + ms + "ms cubic-bezier(0.22, 0.8, 0.3, 1)";
    track.style.transform = "translate3d(" + to + "px, 0, 0)";
    anim = { timer: window.setTimeout(settle, ms + 120) };
  }
  function rotate(dir) {
    const spare = dir > 0 ? panes.prev : panes.next;
    if (dir > 0) {
      panes = { prev: panes.cur, cur: panes.next, next: spare };
      track.appendChild(spare.el);
    } else {
      panes = { prev: spare, cur: panes.prev, next: panes.cur };
      track.insertBefore(spare.el, track.firstChild);
    }
    return spare;
  }
  function sayOffline(ym) {
    const failed = new window.CustomEvent("cpm:ajax-nav-failed", {
      cancelable: true,
      detail: { url: monthUrl(ym, false) }
    });
    if (document.dispatchEvent(failed)) {
      toastError(text.monthFailed || "");
    }
  }
  function commit(dir, offset, speed) {
    const side = dir > 0 ? panes.next : panes.prev;
    const width = viewport.getBoundingClientRect().width;
    if (!cache.has(side.ym) && false === window.navigator.onLine) {
      slide(offset - width, -width, speed);
      sayOffline(side.ym);
      return false;
    }
    track.style.transition = "none";
    const spare = rotate(dir);
    const from = dir > 0 ? offset : offset - 2 * width;
    track.style.transform = "translate3d(" + from + "px, 0, 0)";
    setCurrent(panes.cur.ym);
    fillPane(spare, shiftMonth(cur, dir));
    slide(from, -width, speed);
    return true;
  }
  function overlayOpen() {
    return document.body.classList.contains("cpm-cal-day-module-open") || !!document.querySelector(".cpm-sheet:not([hidden])");
  }
  function goTo(ym) {
    if (ym === cur || overlayOpen() || months.dragging) {
      return false;
    }
    if (anim) {
      settle();
    }
    const dir = monthNumber(ym) > monthNumber(cur) ? 1 : -1;
    const side = dir > 0 ? panes.next : panes.prev;
    if (side.ym !== ym) {
      fillPane(side, ym);
    }
    const moved = commit(dir, 0, 0);
    if (!moved) {
      settle();
    }
    return moved;
  }
  function go(dir) {
    return goTo(shiftMonth(cur, dir));
  }
  function refresh() {
    epoch += 1;
    cache.clear();
    inflight.clear();
    failedAt.clear();
    const ym = cur;
    [panes.prev, panes.next].forEach(resetPane);
    return load(ym, true).then(function(entry) {
      if (!entry) {
        window.location.reload();
        return;
      }
      if (panes.cur.ym === ym) {
        paint(panes.cur, entry);
      } else {
        resetPane(panes.cur);
      }
    });
  }
  function makePane(el) {
    const node = el || document.createElement("div");
    node.className = "cpm-cal-pane";
    return { el: node, ym: "", grid: "", at: 0 };
  }
  function begin() {
    const first = track.querySelector(".cpm-cal-pane");
    const grid = first.querySelector(".cpm-cal-grid");
    const middle = makePane(first);
    middle.ym = cur;
    middle.grid = grid ? grid.innerHTML : "";
    middle.at = Date.now();
    panes = {
      prev: makePane(null),
      cur: middle,
      next: makePane(null)
    };
    cache.set(cur, {
      grid: middle.grid,
      data: {
        dayEvents: cfg.dayEvents,
        dayLabels: cfg.dayLabels,
        dateLabels: cfg.dateLabels
      },
      at: middle.at
    });
    track.insertBefore(panes.prev.el, first);
    track.appendChild(panes.next.el);
    fillPane(panes.prev, shiftMonth(cur, -1), true);
    fillPane(panes.next, shiftMonth(cur, 1), true);
    track.classList.add("is-ready");
    setCurrent(cur);
    const ahead = function() {
      window.setTimeout(reconcile, PREFETCH_MS);
    };
    if (document.readyState === "complete") {
      ahead();
    } else {
      window.addEventListener("load", ahead);
    }
  }
  track.addEventListener("transitionend", function(e) {
    if (e.target === track && e.propertyName === "transform" && anim) {
      settle();
    }
  });
  stepLinks.forEach(function(link) {
    link.addEventListener("click", function(e) {
      e.preventDefault();
      e.stopPropagation();
      go(Number(link.getAttribute("data-cal-step")));
    });
  });
  if (todayBtn) {
    todayBtn.addEventListener("click", function() {
      goTo(todayYm);
    });
  }
  window.addEventListener("online", function() {
    failedAt.clear();
    reconcile();
  });
  window.addEventListener("resize", updateTitle);
  window.addEventListener("pagehide", writeAddress);
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(updateTitle);
  }
  const months = {
    refresh,
    go,
    goTo,
    dragging: false,
    moving() {
      return !!anim || months.dragging;
    },
    current() {
      return cur;
    },
    // What the swipe script needs: the elements, and moving the track.
    kit: {
      viewport,
      track,
      commit,
      slide,
      overlayOpen,
      sliding() {
        return !!anim;
      },
      finishSlide() {
        if (anim) {
          settle();
        }
      }
    }
  };
  window.mankaiMobileCal = window.mankaiMobileCal || {};
  window.mankaiMobileCal.months = months;
  begin();
})();
