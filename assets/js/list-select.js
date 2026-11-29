(function() {
  if (window.mankaiListSelectReady) {
    return;
  }
  window.mankaiListSelectReady = true;
  const words = window.mankaiListSelect || {};
  const TOAST_KEY = "cpListSelectToast";
  const state = {
    bar: null,
    list: null,
    toggle: null,
    picked: /* @__PURE__ */ new Set(),
    asking: false,
    busy: false
  };
  function items() {
    return state.list ? Array.prototype.slice.call(
      state.list.querySelectorAll("[data-cp-select-item]")
    ) : [];
  }
  function inView(item) {
    return !item.hidden && null !== item.offsetParent;
  }
  function fill(template, count) {
    return String(template || "").replace("%d", String(count));
  }
  function mark(item, on) {
    const id = item.getAttribute("data-cp-select-item");
    if (on) {
      state.picked.add(id);
    } else {
      state.picked.delete(id);
    }
    item.classList.toggle("is-selected", on);
    const check = item.querySelector("[data-cp-select-check]");
    if (check) {
      check.setAttribute("aria-checked", on ? "true" : "false");
    }
  }
  function refresh() {
    if (!state.bar) {
      return;
    }
    const count = state.picked.size;
    const shown = items().filter(inView);
    const every = shown.length > 0 && shown.every(function(item) {
      return state.picked.has(
        item.getAttribute("data-cp-select-item")
      );
    });
    state.bar.querySelector("[data-cp-select-count]").textContent = count ? fill(words.selected, count) : words.none || "";
    const all = state.bar.querySelector("[data-cp-select-all]");
    all.textContent = every ? words.clear : words.all;
    all.disabled = 0 === shown.length;
    state.bar.querySelector("[data-cp-select-delete]").disabled = 0 === count || state.busy;
  }
  function tabOrder(selecting) {
    items().forEach(function(item) {
      item.querySelectorAll(
        "a[href], button, input, select, textarea"
      ).forEach(function(el) {
        if (el.hasAttribute("data-cp-select-check")) {
          el.tabIndex = selecting ? 0 : -1;
        } else if (selecting) {
          if (el.hasAttribute("tabindex")) {
            el.setAttribute(
              "data-cp-select-tabindex",
              el.getAttribute("tabindex")
            );
          }
          el.tabIndex = -1;
        } else if (el.hasAttribute("data-cp-select-tabindex")) {
          el.setAttribute(
            "tabindex",
            el.getAttribute("data-cp-select-tabindex")
          );
          el.removeAttribute("data-cp-select-tabindex");
        } else {
          el.removeAttribute("tabindex");
        }
      });
    });
  }
  function start(toggle) {
    const bar = document.getElementById(
      toggle.getAttribute("data-cp-select-toggle") || ""
    );
    const list = bar ? document.getElementById(bar.getAttribute("data-target") || "") : null;
    if (!list) {
      return;
    }
    state.bar = bar;
    state.list = list;
    state.toggle = toggle;
    state.picked.clear();
    list.setAttribute("data-cp-selecting", "");
    document.body.classList.add("cp-list-selecting");
    toggle.setAttribute("aria-pressed", "true");
    bar.hidden = false;
    tabOrder(true);
    refresh();
  }
  function stop() {
    if (!state.list) {
      return;
    }
    items().forEach(function(item) {
      mark(item, false);
    });
    tabOrder(false);
    state.list.removeAttribute("data-cp-selecting");
    document.body.classList.remove("cp-list-selecting");
    state.toggle.setAttribute("aria-pressed", "false");
    state.bar.hidden = true;
    state.toggle.focus();
    state.bar = null;
    state.list = null;
    state.toggle = null;
  }
  function selectAll() {
    const shown = items().filter(inView);
    const every = shown.every(function(item) {
      return state.picked.has(
        item.getAttribute("data-cp-select-item")
      );
    });
    shown.forEach(function(item) {
      mark(item, !every);
    });
    refresh();
  }
  function toast(variant, title, message) {
    if (window.mankaiPortalToast && window.mankaiPortalToast.show) {
      window.mankaiPortalToast.show({ variant, title, message });
    }
  }
  function confirmIt(question, note, verb) {
    if (window.mankaiPortalDialog && window.mankaiPortalDialog.confirm) {
      return window.mankaiPortalDialog.confirm({
        title: question,
        message: note,
        confirmLabel: verb,
        danger: true
      });
    }
    return Promise.resolve(
      // eslint-disable-next-line no-alert -- only when the shell dialog is missing.
      window.confirm(note ? question + " " + note : question)
    );
  }
  function request(bar, action) {
    const body = new window.FormData();
    body.append("action", action);
    body.append("nonce", bar.getAttribute("data-nonce") || "");
    let fields = {};
    try {
      fields = JSON.parse(bar.getAttribute("data-fields") || "{}");
    } catch {
      fields = {};
    }
    Object.keys(fields).forEach(function(name) {
      body.append(name, String(fields[name]));
    });
    state.picked.forEach(function(id) {
      body.append("ids[]", id);
    });
    return body;
  }
  function confirmWords(bar, count) {
    const own = {
      title: fill(
        bar.getAttribute(1 === count ? "data-one" : "data-many"),
        count
      ),
      message: bar.getAttribute("data-note") || "",
      verb: bar.getAttribute("data-verb") || ""
    };
    const summary = bar.getAttribute("data-summary") || "";
    if (!summary) {
      return Promise.resolve(own);
    }
    return window.fetch(words.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body: request(bar, summary)
    }).then(function(response) {
      return response.json();
    }).then(function(json) {
      return json && json.success && json.data && json.data.title ? Object.assign(own, json.data) : own;
    }).catch(function() {
      return own;
    });
  }
  function ask() {
    const bar = state.bar;
    const count = state.picked.size;
    if (!bar || !count || state.busy || state.asking) {
      return;
    }
    if (bar.getAttribute("data-undo")) {
      send(bar);
      return;
    }
    state.asking = true;
    confirmWords(bar, count).then(function(said) {
      return confirmIt(said.title, said.message, said.verb);
    }).then(function(ok) {
      state.asking = false;
      if (ok && state.bar === bar) {
        send(bar);
      }
    });
  }
  function remember(note) {
    try {
      window.sessionStorage.setItem(TOAST_KEY, JSON.stringify(note));
    } catch {
    }
  }
  function send(bar) {
    const button = bar.querySelector("[data-cp-select-delete]");
    const body = request(bar, bar.getAttribute("data-action") || "");
    state.busy = true;
    button.disabled = true;
    button.textContent = words.working || button.textContent;
    window.fetch(words.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then(function(response) {
      return response.json();
    }).then(function(json) {
      if (!json || !json.success) {
        throw new Error(
          json && json.data && json.data.message || ""
        );
      }
      const done = (json.data.deleted || []).length;
      const failed = (json.data.failed || []).length;
      const lines = [];
      if (done) {
        lines.push(
          fill(
            bar.getAttribute(
              1 === done ? "data-done-one" : "data-done-many"
            ),
            done
          )
        );
      }
      if (failed) {
        lines.push(fill(words.partial, failed));
      }
      if (json.data.note) {
        lines.push(String(json.data.note));
      }
      const note = {
        variant: failed ? "error" : "success",
        title: failed ? words.error : words.done,
        message: lines.join(" ")
      };
      if (json.data.undo && json.data.undo.token) {
        note.undo = Object.assign({}, json.data.undo, {
          label: note.message
        });
      }
      remember(note);
      window.location.reload();
    }).catch(function(err) {
      state.busy = false;
      button.textContent = bar.getAttribute("data-verb") || "";
      refresh();
      toast(
        "error",
        words.error,
        err && err.message || words.failed
      );
    });
  }
  function showRemembered() {
    let note = null;
    try {
      note = JSON.parse(
        window.sessionStorage.getItem(TOAST_KEY) || "null"
      );
      window.sessionStorage.removeItem(TOAST_KEY);
    } catch {
      return;
    }
    if (note && note.undo && window.mankaiUndo) {
      window.mankaiUndo.offer(note.undo);
    } else if (note && note.message) {
      toast(note.variant, note.title, note.message);
    }
  }
  document.addEventListener("click", function(event) {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) {
      return;
    }
    const toggle = target.closest("[data-cp-select-toggle]");
    if (toggle) {
      event.preventDefault();
      if (state.toggle === toggle) {
        stop();
      } else {
        if (state.list) {
          stop();
        }
        start(toggle);
      }
      return;
    }
    if (!state.bar) {
      return;
    }
    if (target.closest("[data-cp-select-all]")) {
      selectAll();
      return;
    }
    if (target.closest("[data-cp-select-delete]")) {
      ask();
    }
  });
  document.addEventListener(
    "click",
    function(event) {
      const target = event.target instanceof Element ? event.target : null;
      const item = target && state.list ? target.closest("[data-cp-select-item]") : null;
      if (!item || !state.list.contains(item)) {
        return;
      }
      event.preventDefault();
      event.stopPropagation();
      mark(
        item,
        !state.picked.has(item.getAttribute("data-cp-select-item"))
      );
      refresh();
    },
    true
  );
  document.addEventListener("keydown", function(event) {
    if ("Escape" === event.key && state.bar && !state.asking && !state.busy) {
      stop();
    }
  });
  document.addEventListener("cp:list-tabs-change", function() {
    if (!state.list) {
      return;
    }
    items().forEach(function(item) {
      if (!inView(item)) {
        mark(item, false);
      }
    });
    refresh();
  });
  function showToggles() {
    document.querySelectorAll("[data-cp-select-toggle]").forEach(function(toggle) {
      const bar = document.getElementById(
        toggle.getAttribute("data-cp-select-toggle") || ""
      );
      const list = bar ? document.getElementById(
        bar.getAttribute("data-target") || ""
      ) : null;
      toggle.hidden = !(list && list.querySelector("[data-cp-select-item]"));
    });
  }
  showToggles();
  document.addEventListener("cp:live-swap", function() {
    if (state.list && !state.list.isConnected) {
      state.picked.clear();
      state.toggle.setAttribute("aria-pressed", "false");
      document.body.classList.remove("cp-list-selecting");
      if (state.bar.isConnected) {
        state.bar.hidden = true;
      }
      state.bar = null;
      state.list = null;
      state.toggle = null;
    }
    showToggles();
  });
  if ("loading" === document.readyState) {
    document.addEventListener("DOMContentLoaded", showRemembered);
  } else {
    showRemembered();
  }
})();
