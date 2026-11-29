(function() {
  const cfg = window.mankaiColFilterSearch;
  if (!cfg || window.mankaiColFilterSearchReady) {
    return;
  }
  window.mankaiColFilterSearchReady = true;
  const BOX = ".cp-colf-search";
  const PICKER = "[data-cp-client-picker]";
  const i18n = cfg.i18n || {};
  const states = /* @__PURE__ */ new WeakMap();
  const stateOf = (root) => {
    if (!states.has(root)) {
      states.set(root, { count: 0, answers: /* @__PURE__ */ new Map() });
    }
    return states.get(root);
  };
  const pickerIn = (node) => node && node.closest && node.closest(BOX) ? node.closest(PICKER) : null;
  const fmt = (text, term) => String(text).replace("%s", term);
  const resized = () => document.dispatchEvent(
    new window.CustomEvent("cp-col-filter:resize")
  );
  function ask(root, term) {
    const box = root.closest(BOX);
    const body = new window.URLSearchParams({
      action: "mankai_column_filter_search",
      nonce: cfg.nonce,
      source: box.getAttribute("data-cp-colf-source") || "",
      q: term
    });
    return window.fetch(cfg.ajaxUrl, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then((response) => response.json()).then((answer) => {
      if (!answer || !answer.success) {
        throw new Error("refused");
      }
      return answer.data;
    });
  }
  function answerFor(root, term) {
    const state = stateOf(root);
    const key = term.toLowerCase();
    if (!state.answers.has(key)) {
      const pending = ask(root, term);
      state.answers.set(key, pending);
      pending.catch(() => state.answers.delete(key));
    }
    return state.answers.get(key);
  }
  function show(root, term, data) {
    const rows = Array.isArray(data.rows) ? data.rows : [];
    let note = { text: "" };
    if (!rows.length) {
      note = "search" === data.mode ? { text: fmt(i18n.noMatch, term) } : { text: i18n.nobody };
    }
    window.MankaiClientPicker.setRows(root, rows, {
      label: data.label || "",
      note
    });
    resized();
  }
  function load(root, term) {
    const state = stateOf(root);
    const mine = ++state.count;
    window.MankaiClientPicker.wait(root, true);
    window.MankaiClientPicker.setState(root, {
      text: i18n.searching,
      loading: true
    });
    answerFor(root, term).then((data) => {
      if (mine === state.count) {
        show(root, term, data);
      }
    }).catch(() => {
      if (mine !== state.count) {
        return;
      }
      window.MankaiClientPicker.wait(root, false);
      window.MankaiClientPicker.setState(root, {
        text: i18n.failed,
        retry: i18n.tryAgain
      });
      resized();
    });
  }
  function apply(root, row) {
    const box = root.closest(BOX);
    const href = (box.getAttribute("data-cp-colf-url") || "").replace(
      "__ID__",
      encodeURIComponent(String(row.id))
    );
    let target = null;
    try {
      target = new window.URL(href, window.location.href);
    } catch {
      return;
    }
    if (target.origin !== window.location.origin) {
      return;
    }
    const link = document.createElement("a");
    link.href = target.toString();
    link.hidden = true;
    (root.closest(".cp-filter-menu") || box).appendChild(link);
    link.click();
    link.remove();
  }
  function warm(event) {
    const button = event.target instanceof Element ? event.target.closest(
      '[data-cp-col-kind="search"] .cp-col-filter__btn'
    ) : null;
    const panel = button ? document.getElementById(
      button.getAttribute("aria-controls") || ""
    ) : null;
    const root = panel ? panel.querySelector(BOX + " " + PICKER) : null;
    if (root) {
      answerFor(root, "").catch(() => {
      });
    }
  }
  document.addEventListener("pointerover", warm);
  document.addEventListener("focusin", warm);
  document.addEventListener("cp-col-filter:open", (event) => {
    const root = event.detail.panel.querySelector(BOX + " " + PICKER);
    if (!root) {
      return;
    }
    const input = root.querySelector(".cp-client-picker__input");
    if (input) {
      input.value = "";
    }
    load(root, "");
  });
  document.addEventListener("cp-client-picker:query", (event) => {
    const root = pickerIn(event.target);
    if (root) {
      load(root, event.detail.term);
    }
  });
  document.addEventListener("cp-client-picker:retry", (event) => {
    const root = pickerIn(event.target);
    const input = root ? root.querySelector(".cp-client-picker__input") : null;
    if (root && input) {
      load(root, input.value.trim());
    }
  });
  document.addEventListener("cp-client-picker:pick", (event) => {
    const root = pickerIn(event.target);
    if (root && event.detail.row) {
      apply(root, event.detail.row);
    }
  });
})();
