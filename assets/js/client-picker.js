(function() {
  if (window.MankaiClientPicker) {
    return;
  }
  const API = window.MankaiClientPicker = {};
  const CAP = 50;
  const INLINE_CAP = 5;
  const ROOT = "[data-cp-client-picker]";
  const CHEVRON = '<svg class="cp-client-picker__chevron" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="9 18 15 12 9 6"/></svg>';
  const DEFAULT_STRINGS = {
    empty: "No clients yet.",
    noMatch: "No matches. Try a different spelling.",
    more: "%d more. Keep typing to narrow.",
    change: "Change",
    clear: "Choose someone else"
  };
  const states = /* @__PURE__ */ new WeakMap();
  const esc = (text) => {
    const div = document.createElement("div");
    div.textContent = String(
      text === null || text === void 0 ? "" : text
    );
    return div.innerHTML.replace(/"/g, "&quot;").replace(/'/g, "&#39;");
  };
  const initials = (name) => {
    const parts = String(name || "").trim().split(/\s+/);
    const first = parts[0] ? parts[0].charAt(0) : "";
    const last = parts.length > 1 ? parts[parts.length - 1].charAt(0) : "";
    return (first + last).toUpperCase() || "\u2022";
  };
  const palette = (seed) => {
    const text = String(seed || "");
    let hash = 0;
    for (let i = 0; i < text.length; i++) {
      hash = (hash * 31 + text.charCodeAt(i)) % 4294967296;
    }
    return (hash >= 2147483648 ? 4294967296 - hash : hash) % 8;
  };
  const part = (root, name) => root.querySelector(".cp-client-picker__" + name);
  function avatarHtml(row, small) {
    const colour = Number.isInteger(row.palette) ? row.palette : palette(String(row.name || "").toLowerCase());
    let inner = '<span class="cp-conv-av__txt">' + esc(initials(row.name)) + "</span>";
    if (row.avatar_url) {
      inner += '<img class="cp-conv-av__img" src="' + esc(row.avatar_url) + '" alt="" loading="lazy" />';
    }
    return '<span class="cp-conv-av cp-conv-av--p' + colour + (small ? " cp-conv-av--sm" : "") + ' cp-client-picker__avatar" aria-hidden="true">' + inner + "</span>";
  }
  const isFlat = (root) => root.classList.contains("cp-client-picker--flat");
  function rowHtml(root, row, index) {
    const input = part(root, "input");
    const kind = "client" === String(row.kind || "") ? "client" : "lead";
    let html = '<li class="cp-client-picker__row" role="option" aria-selected="false" id="' + esc((input ? input.id : "cp-client-picker") + "-opt-" + index) + '" data-idx="' + index + '">';
    html += avatarHtml(row, isFlat(root));
    html += '<span class="cp-client-picker__text"><span class="cp-client-picker__top"><span class="cp-client-picker__name">' + esc(row.name || "") + "</span>";
    if (row.type_label) {
      html += '<span class="cp-client-picker__kind cp-client-picker__kind--' + kind + '">' + esc(row.type_label) + "</span>";
    }
    html += "</span>";
    if (row.email) {
      html += '<span class="cp-client-picker__email">' + esc(row.email) + "</span>";
    }
    html += "</span>";
    if (row.trailing) {
      html += '<span class="cp-client-picker__trailing' + (row.trailing_muted ? " cp-client-picker__trailing--muted" : "") + '">' + esc(row.trailing) + "</span>";
    }
    return html + (isFlat(root) ? CHEVRON : "") + "</li>";
  }
  function readJson(root, attribute, fallback) {
    try {
      const parsed = JSON.parse(root.getAttribute(attribute) || "");
      return parsed || fallback;
    } catch {
      return fallback;
    }
  }
  function stateOf(root) {
    let state = states.get(root);
    if (state) {
      return state;
    }
    state = {
      people: readJson(root, "data-cp-client-picker-people", []),
      shown: [],
      person: null,
      waiting: false,
      timer: 0,
      strings: Object.assign(
        {},
        DEFAULT_STRINGS,
        readJson(root, "data-cp-client-picker-strings", {})
      )
    };
    states.set(root, state);
    const preset = root.getAttribute("data-cp-client-picker-value");
    if (!root.hasAttribute("data-cp-client-picker-remote")) {
      API.render(root);
    }
    if (preset) {
      const found = state.people.find(
        (row) => String(row.id) === preset
      );
      if (found) {
        API.pick(root, found, { silent: true });
      }
    }
    return state;
  }
  const rowsOf = (root) => Array.from(
    part(root, "list").querySelectorAll('[role="option"]')
  );
  const activeIndex = (root) => rowsOf(root).findIndex(
    (row) => row.classList.contains("is-active")
  );
  function setActive(root, index) {
    const rows = rowsOf(root);
    const target = rows[index] || null;
    const input = part(root, "input");
    rows.forEach((row) => {
      row.classList.toggle("is-active", row === target);
      row.setAttribute(
        "aria-selected",
        row === target ? "true" : "false"
      );
    });
    if (target) {
      input.setAttribute("aria-activedescendant", target.id);
      target.scrollIntoView({ block: "nearest" });
    } else {
      input.removeAttribute("aria-activedescendant");
    }
  }
  function step(root, delta) {
    const last = rowsOf(root).length - 1;
    if (last >= 0) {
      setActive(
        root,
        Math.max(0, Math.min(last, activeIndex(root) + delta))
      );
    }
  }
  function say(root, text) {
    const note = part(root, "note");
    note.textContent = text;
    note.hidden = "" === text;
    note.className = "cp-client-picker__note";
  }
  function highlightFirst(root) {
    setActive(
      root,
      root.hasAttribute("data-cp-client-picker-first-active") && rowsOf(root).length ? 0 : -1
    );
  }
  function announce(root, row) {
    root.dispatchEvent(
      new window.CustomEvent("cp-client-picker:pick", {
        bubbles: true,
        detail: { row, root }
      })
    );
  }
  API.render = (root, term) => {
    const state = stateOf(root);
    const input = part(root, "input");
    const text = String(
      term === void 0 || term === null ? input.value : term
    ).toLowerCase().trim();
    const list = part(root, "list");
    const matches = state.people.filter(
      (row) => !text || String(
        (row.name || "") + " " + (row.email || "") + " " + (row.type_label || "")
      ).toLowerCase().indexOf(text) !== -1
    );
    const shown = matches.slice(
      0,
      root.classList.contains("cp-client-picker--inline") ? INLINE_CAP : CAP
    );
    state.shown = shown;
    list.innerHTML = shown.map((row, index) => rowHtml(root, row, index)).join("");
    if (!state.people.length) {
      say(root, state.strings.empty);
    } else if (!matches.length) {
      say(root, state.strings.noMatch);
    } else if (matches.length > shown.length) {
      say(
        root,
        state.strings.more.replace(
          "%d",
          String(matches.length - shown.length)
        )
      );
    } else {
      say(root, "");
    }
    highlightFirst(root);
  };
  API.setPeople = (root, rows) => {
    stateOf(root).people = Array.isArray(rows) ? rows : [];
    API.render(root);
  };
  API.setRows = (root, rows, meta) => {
    const state = stateOf(root);
    const info = meta || {};
    const list = part(root, "list");
    const label = part(root, "label");
    state.shown = rows;
    state.waiting = false;
    list.classList.remove("is-busy");
    list.innerHTML = rows.map((row, index) => rowHtml(root, row, index)).join("");
    label.textContent = info.label || "";
    label.hidden = !rows.length || !info.label;
    API.setState(root, info.note || { text: "" });
    highlightFirst(root);
  };
  API.setState = (root, state) => {
    const note = part(root, "note");
    say(root, state.text || "");
    note.classList.toggle("is-loading", !!state.loading);
    note.classList.toggle("is-empty", !!state.empty);
    note.classList.toggle("is-empty--search", "search" === state.empty);
    note.classList.toggle("is-empty--paid", "paid" === state.empty);
    const list = part(root, "list");
    list.classList.toggle("is-busy", !!state.loading);
    if (state.retry) {
      const button = document.createElement("button");
      button.type = "button";
      button.className = "cp-client-picker__retry";
      button.setAttribute("data-cp-client-picker-retry", "");
      button.textContent = state.retry;
      note.appendChild(document.createTextNode(" "));
      note.appendChild(button);
    }
  };
  API.wait = (root, on) => {
    stateOf(root).waiting = !!on;
  };
  function showPicked(root) {
    const box = part(root, "picked");
    if (!box) {
      return;
    }
    const state = stateOf(root);
    const person = state.person;
    box.hidden = !person;
    box.innerHTML = person ? '<span class="cp-client-picker__pill">' + avatarHtml(person, false) + '<span class="cp-client-picker__text"><span class="cp-client-picker__name">' + esc(person.name || "") + "</span>" + (person.email ? '<span class="cp-client-picker__email">' + esc(person.email) + "</span>" : "") + '</span><button type="button" class="cp-client-picker__change" data-cp-client-picker-change aria-label="' + esc(state.strings.clear) + '">' + esc(state.strings.change) + "</button></span>" : "";
    part(root, "search").hidden = !!person;
    part(root, "results").hidden = !!person;
  }
  API.pick = (root, row, options) => {
    const state = stateOf(root);
    state.person = row || null;
    const value = part(root, "value");
    if (value) {
      value.value = row && row.id !== void 0 && row.id !== null ? String(row.id) : "";
    }
    showPicked(root);
    if (!(options && options.silent)) {
      announce(root, state.person);
    }
  };
  API.clear = (root, options) => {
    const input = part(root, "input");
    input.value = "";
    API.pick(root, null, options);
    if (!root.hasAttribute("data-cp-client-picker-remote")) {
      API.render(root, "");
    }
  };
  API.get = (root) => stateOf(root).person;
  API.setStrings = (root, strings) => {
    Object.assign(stateOf(root).strings, strings || {});
  };
  API.focus = (root) => {
    part(root, "input").focus();
  };
  const rootOf = (target) => target && target.closest ? target.closest(ROOT) : null;
  function chooseRow(root, rowElement) {
    const state = stateOf(root);
    const row = state.shown[Number(rowElement.getAttribute("data-idx"))];
    if (row) {
      API.pick(root, row);
    }
  }
  document.addEventListener("input", (event) => {
    const root = event.target.matches && event.target.matches(".cp-client-picker__input") ? rootOf(event.target) : null;
    if (!root) {
      return;
    }
    if (!root.hasAttribute("data-cp-client-picker-remote")) {
      API.render(root);
      return;
    }
    const state = stateOf(root);
    const term = event.target.value.trim();
    window.clearTimeout(state.timer);
    state.waiting = true;
    state.timer = window.setTimeout(
      () => root.dispatchEvent(
        new window.CustomEvent("cp-client-picker:query", {
          bubbles: true,
          detail: { term, root }
        })
      ),
      term.length < 2 ? 0 : 220
    );
  });
  document.addEventListener("keydown", (event) => {
    const root = event.target.matches && event.target.matches(".cp-client-picker__input") ? rootOf(event.target) : null;
    if (!root) {
      return;
    }
    if ("ArrowDown" === event.key || "ArrowUp" === event.key) {
      event.preventDefault();
      step(root, "ArrowDown" === event.key ? 1 : -1);
    } else if ("Enter" === event.key) {
      event.preventDefault();
      const row = rowsOf(root)[activeIndex(root)];
      if (row && !stateOf(root).waiting) {
        chooseRow(root, row);
      }
    }
  });
  let pointerX = -1;
  let pointerY = -1;
  document.addEventListener("mousemove", (event) => {
    const moved = event.clientX !== pointerX || event.clientY !== pointerY;
    pointerX = event.clientX;
    pointerY = event.clientY;
    const row = event.target.closest ? event.target.closest(".cp-client-picker__row") : null;
    const root = rootOf(row);
    if (moved && root && !row.classList.contains("is-active")) {
      setActive(root, rowsOf(root).indexOf(row));
    }
  });
  document.addEventListener("click", (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const root = rootOf(target);
    if (!root) {
      return;
    }
    if (target.closest("[data-cp-client-picker-change]")) {
      event.preventDefault();
      API.clear(root);
      API.focus(root);
      return;
    }
    if (target.closest("[data-cp-client-picker-retry]")) {
      root.dispatchEvent(
        new window.CustomEvent("cp-client-picker:retry", {
          bubbles: true,
          detail: { root }
        })
      );
      return;
    }
    const row = target.closest(".cp-client-picker__row");
    if (row) {
      chooseRow(root, row);
    }
  });
  document.addEventListener("mousedown", (event) => {
    if (event.target.closest && event.target.closest(".cp-client-picker__results") && rootOf(event.target)) {
      event.preventDefault();
    }
  });
  document.addEventListener("focusin", (event) => {
    const root = rootOf(event.target);
    if (root) {
      stateOf(root);
    }
  });
  const start = () => document.querySelectorAll(ROOT).forEach(stateOf);
  if ("loading" === document.readyState) {
    document.addEventListener("DOMContentLoaded", start);
  } else {
    start();
  }
})();
