(function() {
  if (window.mankaiDateRangeReady) {
    return;
  }
  window.mankaiDateRangeReady = true;
  const ROOT = "[data-cp-date-range]";
  const states = /* @__PURE__ */ new WeakMap();
  const NAV = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="';
  const pad = (number) => String(number).padStart(2, "0");
  const ymd = (year, month, day) => year + "-" + pad(month + 1) + "-" + pad(day);
  function parts(text) {
    const found = /^(\d{4})-(\d{2})-(\d{2})$/.exec(text || "");
    return found ? {
      y: Number(found[1]),
      m: Number(found[2]) - 1,
      d: Number(found[3])
    } : null;
  }
  function shift(text, days) {
    const p = parts(text);
    const next = new Date(Date.UTC(p.y, p.m, p.d + days));
    return ymd(
      next.getUTCFullYear(),
      next.getUTCMonth(),
      next.getUTCDate()
    );
  }
  function shiftMonth(text, months) {
    const p = parts(text);
    const target = new Date(Date.UTC(p.y, p.m + months, 1));
    const last = new Date(
      Date.UTC(target.getUTCFullYear(), target.getUTCMonth() + 1, 0)
    ).getUTCDate();
    return ymd(
      target.getUTCFullYear(),
      target.getUTCMonth(),
      Math.min(p.d, last)
    );
  }
  const weekday = (text) => {
    const p = parts(text);
    return new Date(Date.UTC(p.y, p.m, p.d)).getUTCDay();
  };
  function parse(text) {
    const typed = text.trim();
    if ("" === typed) {
      return "";
    }
    let y = NaN;
    let m = NaN;
    let d = NaN;
    let found = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(typed);
    if (found) {
      [y, m, d] = [
        Number(found[1]),
        Number(found[2]) - 1,
        Number(found[3])
      ];
    } else if (found = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(typed)) {
      [y, m, d] = [
        Number(found[3]),
        Number(found[1]) - 1,
        Number(found[2])
      ];
    } else {
      const when = /* @__PURE__ */ new Date(typed + " 12:00");
      [y, m, d] = [
        when.getFullYear(),
        when.getMonth(),
        when.getDate()
      ];
    }
    const check = new Date(Date.UTC(y, m, d));
    const real = y >= 1e3 && check.getUTCFullYear() === y && check.getUTCMonth() === m && check.getUTCDate() === d;
    return real ? ymd(y, m, d) : null;
  }
  function stateOf(root) {
    let state = states.get(root);
    if (state) {
      return state;
    }
    const value = (which) => root.querySelector('[data-cp-date-value="' + which + '"]').value;
    const lang = document.documentElement.lang || "en-US";
    let strings = {};
    try {
      strings = JSON.parse(
        root.getAttribute("data-cp-date-strings") || "{}"
      );
    } catch {
      strings = {};
    }
    state = {
      from: value("from"),
      to: value("to"),
      today: root.getAttribute("data-cp-date-today") || "",
      week: Number(root.getAttribute("data-cp-date-week")) || 0,
      strings,
      words: new window.Intl.DateTimeFormat(lang, {
        month: "short",
        day: "numeric",
        year: "numeric"
      }),
      month: new window.Intl.DateTimeFormat(lang, {
        month: "long",
        year: "numeric"
      }),
      full: new window.Intl.DateTimeFormat(lang, {
        weekday: "long",
        month: "long",
        day: "numeric",
        year: "numeric"
      }),
      short: new window.Intl.DateTimeFormat(lang, { weekday: "short" })
    };
    state.applied = { from: state.from, to: state.to };
    state.editing = state.from && !state.to ? "to" : "from";
    state.focus = state.from || state.to || state.today || ymd(2e3, 0, 1);
    states.set(root, state);
    build(root, state);
    return state;
  }
  const asDate = (text) => {
    const p = parts(text);
    return new Date(p.y, p.m, p.d, 12);
  };
  function build(root, state) {
    const mount = root.querySelector("[data-cp-date-calendar]");
    mount.innerHTML = '<div class="cp-date-range__head"><button type="button" class="cp-date-range__nav" data-cp-date-nav="-1">' + NAV + '15 18 9 12 15 6"/></svg></button><span class="cp-date-range__month" aria-live="polite"></span><button type="button" class="cp-date-range__nav" data-cp-date-nav="1">' + NAV + '9 18 15 12 9 6"/></svg></button></div><div class="cp-date-range__grid" role="group"></div>';
    mount.querySelector('[data-cp-date-nav="-1"]').setAttribute("aria-label", state.strings.prev || "");
    mount.querySelector('[data-cp-date-nav="1"]').setAttribute("aria-label", state.strings.next || "");
    draw(root, state, false);
    document.dispatchEvent(
      new window.CustomEvent("cp-col-filter:resize")
    );
  }
  function dayHtml(state, day, outside) {
    const classes = ["cp-date-range__day"];
    const edge = (day === state.from) + (day === state.to);
    if (outside) {
      classes.push("is-outside");
    }
    if (day === state.today) {
      classes.push("is-today");
    }
    if (day === state.from) {
      classes.push("is-start");
    }
    if (day === state.to) {
      classes.push("is-end");
    }
    if (state.from && state.to && day > state.from && day < state.to) {
      classes.push("is-between");
    }
    return '<div role="button" class="' + classes.join(" ") + '" data-date="' + day + '" tabindex="' + (day === state.focus ? "0" : "-1") + '" aria-pressed="' + (edge > 0 ? "true" : "false") + '" aria-label="' + state.full.format(asDate(day)) + '">' + Number(day.slice(8)) + "</div>";
  }
  function draw(root, state, focus) {
    const view = parts(state.focus);
    const first = ymd(view.y, view.m, 1);
    const start = shift(
      first,
      -((weekday(first) - state.week + 7) % 7)
    );
    let html = "";
    for (let i = 0; i < 7; i++) {
      html += '<span class="cp-date-range__dow">' + state.short.format(asDate(shift(start, i))) + "</span>";
    }
    for (let i = 0; i < 42; i++) {
      const day = shift(start, i);
      html += dayHtml(state, day, parts(day).m !== view.m);
    }
    root.querySelector(".cp-date-range__month").textContent = state.month.format(asDate(first));
    const grid = root.querySelector(".cp-date-range__grid");
    grid.innerHTML = html;
    if (focus) {
      const tile = grid.querySelector(
        '[data-date="' + state.focus + '"]'
      );
      if (tile) {
        tile.focus({ preventScroll: true });
      }
    }
  }
  function sync(root, state, focus) {
    root.querySelector('[data-cp-date-value="from"]').value = state.from;
    root.querySelector('[data-cp-date-value="to"]').value = state.to;
    root.querySelectorAll("[data-cp-date-input]").forEach(
      function(box) {
        const which = box.getAttribute("data-cp-date-input");
        box.value = state[which] ? state.words.format(asDate(state[which])) : "";
        box.removeAttribute("aria-invalid");
        box.closest(".cp-date-range__field").classList.toggle(
          "is-editing",
          which === state.editing
        );
      }
    );
    root.querySelectorAll("[data-cp-date-quick]").forEach(
      function(button) {
        const on = button.getAttribute("data-from") === state.from && button.getAttribute("data-to") === state.to && ("" !== state.from || "" !== state.to);
        button.classList.toggle("is-active", on);
        button.setAttribute("aria-pressed", on ? "true" : "false");
      }
    );
    draw(root, state, focus);
  }
  const hideError = (root) => {
    root.querySelector(".cp-date-range__error").hidden = true;
  };
  function choose(root, state, day) {
    if ("to" === state.editing && state.from) {
      if (day < state.from) {
        state.to = state.from;
        state.from = day;
      } else {
        state.to = day;
      }
      state.editing = "from";
    } else {
      state.from = day;
      if (state.to && state.to < day) {
        state.to = "";
      }
      state.editing = "to";
    }
    state.focus = day;
    hideError(root);
    sync(root, state, true);
  }
  function submit(root) {
    if ("function" === typeof root.requestSubmit) {
      root.requestSubmit();
    } else if (root.dispatchEvent(
      new window.Event("submit", {
        bubbles: true,
        cancelable: true
      })
    )) {
      root.submit();
    }
  }
  function readBoxes(root, state) {
    let valid = true;
    root.querySelectorAll("[data-cp-date-input]").forEach(
      function(box) {
        const which = box.getAttribute("data-cp-date-input");
        const day = parse(box.value);
        if (null === day) {
          box.setAttribute("aria-invalid", "true");
          valid = false;
        } else {
          state[which] = day;
        }
      }
    );
    if (valid && state.from && state.to && state.to < state.from) {
      [state.from, state.to] = [state.to, state.from];
    }
    return valid;
  }
  const rootOf = (node) => node instanceof Element ? node.closest(ROOT) : null;
  document.addEventListener("cp-col-filter:open", function(event) {
    const root = event.detail.panel.querySelector(ROOT);
    if (root) {
      const state = stateOf(root);
      state.from = state.applied.from;
      state.to = state.applied.to;
      state.editing = state.from && !state.to ? "to" : "from";
      state.focus = state.from || state.to || state.today || state.focus;
      sync(root, state, false);
    }
  });
  document.addEventListener("click", function(event) {
    const root = rootOf(event.target);
    if (!root) {
      return;
    }
    const state = stateOf(root);
    const tile = event.target.closest(".cp-date-range__day");
    const nav = event.target.closest("[data-cp-date-nav]");
    const quick = event.target.closest("[data-cp-date-quick]");
    if (tile) {
      choose(root, state, tile.getAttribute("data-date"));
    } else if (nav) {
      state.focus = shiftMonth(
        state.focus,
        Number(nav.getAttribute("data-cp-date-nav"))
      );
      draw(root, state, false);
    } else if (quick) {
      state.from = quick.getAttribute("data-from");
      state.to = quick.getAttribute("data-to");
      hideError(root);
      sync(root, state, false);
      submit(root);
    }
  });
  document.addEventListener("focusin", function(event) {
    const root = rootOf(event.target);
    const box = root ? event.target.closest("[data-cp-date-input]") : null;
    if (box) {
      stateOf(root).editing = box.getAttribute("data-cp-date-input");
      root.querySelectorAll(".cp-date-range__field").forEach(
        function(field) {
          field.classList.toggle(
            "is-editing",
            field === box.closest(".cp-date-range__field")
          );
        }
      );
    }
  });
  document.addEventListener("input", function(event) {
    const root = rootOf(event.target);
    if (root && event.target.closest("[data-cp-date-input]")) {
      hideError(root);
    }
  });
  document.addEventListener("change", function(event) {
    const root = rootOf(event.target);
    const box = root ? event.target.closest("[data-cp-date-input]") : null;
    if (!box) {
      return;
    }
    const day = parse(box.value);
    if (null === day) {
      box.setAttribute("aria-invalid", "true");
      return;
    }
    const state = stateOf(root);
    state[box.getAttribute("data-cp-date-input")] = day;
    if (day) {
      state.focus = day;
    }
    sync(root, state, false);
  });
  document.addEventListener("keydown", function(event) {
    const tile = event.target instanceof Element ? event.target.closest(".cp-date-range__day") : null;
    const root = rootOf(tile);
    const steps = {
      ArrowLeft: -1,
      ArrowRight: 1,
      ArrowUp: -7,
      ArrowDown: 7
    };
    if (!root) {
      return;
    }
    const state = stateOf(root);
    let next = null;
    if (event.key in steps) {
      next = shift(state.focus, steps[event.key]);
    } else if ("Home" === event.key) {
      next = shift(
        state.focus,
        -((weekday(state.focus) - state.week + 7) % 7)
      );
    } else if ("End" === event.key) {
      next = shift(
        state.focus,
        6 - (weekday(state.focus) - state.week + 7) % 7
      );
    } else if ("PageUp" === event.key || "PageDown" === event.key) {
      next = shiftMonth(
        state.focus,
        (event.shiftKey ? 12 : 1) * ("PageUp" === event.key ? -1 : 1)
      );
    }
    if (next) {
      event.preventDefault();
      state.focus = next;
      draw(root, state, true);
    } else if ("Enter" === event.key || " " === event.key) {
      event.preventDefault();
      choose(root, state, state.focus);
    }
  });
  document.addEventListener(
    "submit",
    function(event) {
      const root = rootOf(event.target);
      if (!root || root !== event.target) {
        return;
      }
      const state = stateOf(root);
      if (!readBoxes(root, state)) {
        event.preventDefault();
        event.stopImmediatePropagation();
        root.querySelector(".cp-date-range__error").hidden = false;
        const bad = root.querySelector('[aria-invalid="true"]');
        if (bad) {
          bad.focus();
        }
        return;
      }
      root.querySelector('[data-cp-date-value="from"]').value = state.from;
      root.querySelector('[data-cp-date-value="to"]').value = state.to;
    },
    true
  );
})();
