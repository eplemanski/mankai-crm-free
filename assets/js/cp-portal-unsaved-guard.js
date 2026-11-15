(function() {
  "use strict";
  const FALLBACK = {
    title: "Leave without saving?",
    message: "You have unsaved changes. If you leave now, they will be lost.",
    confirm: "Leave",
    cancel: "Keep editing"
  };
  function copy(key) {
    const labels = window.mankaiPortalUnsavedGuardLabels || window.cpPortalUnsavedGuardLabels || {};
    return labels[key] || FALLBACK[key];
  }
  function getDialog() {
    return window.mankaiPortalDialog && typeof window.mankaiPortalDialog.confirm === "function" ? window.mankaiPortalDialog : null;
  }
  function resolveRoot(root) {
    if (!root) {
      return null;
    }
    return typeof root === "string" ? document.querySelector(root) : root;
  }
  function dialogIsOpen() {
    return !!document.querySelector(".cp-portal-dialog-overlay");
  }
  function isVisible(el) {
    return !!el && el.getClientRects().length > 0 && el.getAttribute("aria-hidden") !== "true" && window.getComputedStyle(el).visibility !== "hidden";
  }
  function leavesThisPage(a) {
    if (!a || a.nodeName !== "A") {
      return false;
    }
    if (a.hasAttribute("download")) {
      return false;
    }
    if (a.closest("[data-cp-guard-allow]")) {
      return false;
    }
    const target = (a.getAttribute("target") || "").toLowerCase();
    if (target && target !== "_self") {
      return false;
    }
    const href = a.getAttribute("href") || "";
    if (!href || href.charAt(0) === "#") {
      return false;
    }
    const scheme = href.slice(0, 11).toLowerCase();
    if (scheme.indexOf("javascript:") === 0 || scheme.indexOf("mailto:") === 0 || scheme.indexOf("tel:") === 0 || scheme.indexOf("blob:") === 0 || scheme.indexOf("data:") === 0) {
      return false;
    }
    let url;
    try {
      url = new URL(a.href, window.location.href);
    } catch {
      return false;
    }
    if (url.protocol !== "http:" && url.protocol !== "https:") {
      return false;
    }
    if (url.origin === window.location.origin && url.pathname === window.location.pathname && url.search === window.location.search && url.hash !== window.location.hash) {
      return false;
    }
    return true;
  }
  let asking = null;
  function ask(override) {
    const dlg = getDialog();
    if (!dlg) {
      return Promise.resolve(true);
    }
    if (asking) {
      return asking;
    }
    override = override || {};
    asking = dlg.confirm({
      title: override.title || copy("title"),
      message: override.message || copy("message"),
      danger: true,
      confirmLabel: override.confirmLabel || copy("confirm"),
      cancelLabel: override.cancelLabel || copy("cancel")
    }).then(function(ok) {
      asking = null;
      return !!ok;
    });
    return asking;
  }
  const instances = [];
  let replaying = false;
  function replay(fn) {
    replaying = true;
    try {
      fn();
    } finally {
      replaying = false;
    }
  }
  const CLOCK_MS = 300;
  const AWAKE_MS = 1e4;
  const watched = [];
  let clockId = 0;
  let lastWake = 0;
  function clockNeeded() {
    if (document.hidden) {
      return false;
    }
    if (Date.now() - lastWake < AWAKE_MS) {
      return true;
    }
    return watched.some(function(w) {
      return w.root.isConnected && isVisible(w.root);
    });
  }
  function runClock() {
    for (let i = watched.length - 1; i >= 0; i--) {
      if (!watched[i].root.isConnected) {
        watched.splice(i, 1);
      }
    }
    watched.forEach(function(w) {
      w.tick();
    });
    if (clockId && !clockNeeded()) {
      window.clearInterval(clockId);
      clockId = 0;
    }
  }
  function wake() {
    lastWake = Date.now();
    if (!clockId && watched.length && !document.hidden) {
      runClock();
      clockId = window.setInterval(runClock, CLOCK_MS);
    }
  }
  ["pointerdown", "keydown", "focusin", "touchstart"].forEach(
    function(name) {
      document.addEventListener(name, wake, true);
    }
  );
  document.addEventListener("visibilitychange", function() {
    if (document.hidden) {
      window.clearInterval(clockId);
      clockId = 0;
    } else {
      wake();
    }
  });
  function fieldsOf(root, isIgnored) {
    return Array.prototype.filter.call(
      root.querySelectorAll("input, select, textarea"),
      function(f) {
        return !(isIgnored(f) || f.type === "file" || f.type === "button");
      }
    );
  }
  function keyOf(f, i) {
    return (f.name || f.id || "#" + i) + "|" + f.type;
  }
  function keysOf(root, isIgnored) {
    return fieldsOf(root, isIgnored).map(keyOf).join("\n");
  }
  function linesOf(root, isIgnored) {
    return fieldsOf(root, isIgnored).map(function(f, i) {
      let val = f.value;
      if (f.type === "checkbox" || f.type === "radio") {
        val = f.checked ? "1" : "0";
      }
      return keyOf(f, i) + "=" + val;
    });
  }
  function onlyAdded(few, many) {
    let at = 0;
    for (let i = 0; i < many.length && at < few.length; i++) {
      if (many[i] === few[at]) {
        at++;
      }
    }
    return at === few.length;
  }
  function isOnTop(el) {
    const box = el.getBoundingClientRect();
    if (!box.width || !box.height) {
      return false;
    }
    const hit = document.elementFromPoint(
      box.left + box.width / 2,
      box.top + box.height / 2
    );
    return !!hit && el.contains(hit);
  }
  function innerLayerOpen(root) {
    const layers = document.querySelectorAll(
      '[data-cp-esc-layer], .media-modal, [aria-modal="true"]'
    );
    for (let i = 0; i < layers.length; i++) {
      const el = layers[i];
      if (el !== root && !el.contains(root) && !root.contains(el) && isVisible(el) && (el.hasAttribute("data-cp-esc-layer") || isOnTop(el))) {
        return true;
      }
    }
    const drops = root.querySelectorAll(
      '[role="combobox"][aria-expanded="true"], [aria-haspopup][aria-expanded="true"], input[aria-expanded="true"]'
    );
    const active = root.ownerDocument.activeElement;
    for (let j = 0; j < drops.length; j++) {
      const controlled = document.getElementById(
        drops[j].getAttribute("aria-controls") || "-"
      );
      if (isVisible(drops[j]) && !!active && (drops[j].contains(active) || !!controlled && controlled.contains(active))) {
        return true;
      }
    }
    return false;
  }
  function init(opts) {
    opts = opts || {};
    const root = resolveRoot(opts.root);
    if (!root) {
      return null;
    }
    if (root.getAttribute("data-cp-guard-bound") === "1") {
      return root.cpUnsavedGuardApi || null;
    }
    root.setAttribute("data-cp-guard-bound", "1");
    const offs = [];
    const on = (target, ...args) => target.addEventListener(...args) || offs.push([target, args]);
    const state = { dirty: false, forced: false, armed: true };
    const exitSelector = opts.exitSelector || "";
    const backdropSelector = opts.backdropSelector || "";
    const saveSelector = opts.saveSelector || "";
    const ignoreSelector = opts.ignoreSelector || "";
    const override = {
      title: opts.title || "",
      message: opts.message || "",
      confirmLabel: opts.confirmLabel || "",
      cancelLabel: opts.cancelLabel || ""
    };
    const guardLinks = opts.guardLinks !== false;
    const saveEvent = opts.saveEvent === true;
    const compare = opts.compare === true;
    const restore = opts.restore === true;
    let pre = null;
    let baseline = null;
    let touched = false;
    let edited = false;
    let differed = false;
    let check = null;
    function isIgnored(el) {
      if (!el || !el.closest) {
        return false;
      }
      if (ignoreSelector && el.closest(ignoreSelector)) {
        return true;
      }
      return !!el.closest(
        "[data-cp-guard-ignore]:not([data-cp-unsaved-guard])"
      );
    }
    function markDirty() {
      state.forced = true;
      state.dirty = true;
    }
    function markClean() {
      state.forced = false;
      state.dirty = false;
      pre = null;
      baseline = null;
      touched = false;
      edited = false;
      differed = false;
    }
    function take() {
      const lines = linesOf(root, isIgnored);
      return {
        els: fieldsOf(root, isIgnored),
        lines,
        text: lines.join("\n"),
        keys: keysOf(root, isIgnored),
        originals: restore ? fieldsOf(root, isIgnored).map(function(f) {
          return { f, value: f.value, checked: f.checked };
        }) : []
      };
    }
    function refreshPre() {
      if (compare && !touched && isVisible(root)) {
        pre = take();
      }
    }
    function differsNow() {
      const lines = linesOf(root, isIgnored);
      if (lines.join("\n") === baseline.text) {
        return false;
      }
      if (!edited && !state.forced && onlyAdded(baseline.lines, lines)) {
        baseline = take();
        return false;
      }
      return true;
    }
    function swapped() {
      return !baseline.els.some(function(f) {
        return root.contains(f);
      });
    }
    function tick() {
      if (!compare || !isVisible(root)) {
        return;
      }
      if (!touched) {
        pre = take();
      } else if (baseline && !swapped()) {
        differed = differsNow();
      }
    }
    function onTouch() {
      if (!compare || touched) {
        return;
      }
      const now = take();
      if (!now.keys) {
        return;
      }
      touched = true;
      baseline = pre && pre.keys === now.keys ? pre : now;
    }
    function restoreFields() {
      (baseline ? baseline.originals : []).forEach(function(o) {
        o.f.value = o.value;
        o.f.checked = o.checked;
        o.f.dispatchEvent(new Event("change", { bubbles: true }));
      });
    }
    function disable() {
      state.armed = false;
    }
    function enable() {
      state.armed = true;
    }
    function setCheck(fn) {
      check = typeof fn === "function" ? fn : null;
    }
    function isDirty() {
      if (!root.isConnected) {
        return false;
      }
      if (compare && !isVisible(root)) {
        pre = null;
        baseline = null;
        touched = false;
        edited = false;
        differed = false;
        state.forced = false;
        return false;
      }
      if (compare && touched && baseline) {
        if (swapped()) {
          if (edited || differed) {
            markDirty();
            baseline = take();
            edited = false;
            differed = false;
          } else {
            pre = null;
            baseline = null;
            touched = false;
          }
        } else if (differsNow()) {
          differed = true;
          return true;
        }
      }
      return state.dirty || state.forced || (check ? !!check() : false);
    }
    function live() {
      return state.armed && isDirty();
    }
    function confirmLeave() {
      if (!live()) {
        return Promise.resolve(true);
      }
      return ask(override).then(function(ok) {
        if (ok) {
          restoreFields();
          markClean();
        }
        return ok;
      });
    }
    function onEdit(e) {
      if (isIgnored(e.target)) {
        return;
      }
      if (!compare) {
        state.dirty = true;
      }
    }
    root.addEventListener("input", onEdit, true);
    root.addEventListener("change", onEdit, true);
    if (compare) {
      ["mouseover", "touchstart", "focusin"].forEach(
        function(name) {
          root.addEventListener(name, refreshPre, true);
          root.addEventListener(name, wake, true);
        }
      );
      ["pointerdown", "keydown", "input", "change"].forEach(
        function(name) {
          root.addEventListener(name, onTouch, true);
        }
      );
      ["input", "change"].forEach(function(name) {
        root.addEventListener(
          name,
          function(e) {
            if (e.isTrusted && !isIgnored(e.target)) {
              edited = true;
            }
          },
          true
        );
      });
      watched.push({ root, tick });
      wake();
    }
    root.addEventListener("cp:dirty", function(e) {
      if (!isIgnored(e.target)) {
        markDirty();
      }
    });
    root.addEventListener("cp:saved", function() {
      markClean();
    });
    if (saveSelector && !saveEvent) {
      on(
        document,
        "click",
        function(e) {
          const ctrl = e.target.closest ? e.target.closest(saveSelector) : null;
          if (!ctrl || !root.isConnected) {
            return;
          }
          if (ctrl.form && root.contains(ctrl.form)) {
            return;
          }
          markClean();
        },
        true
      );
    }
    if (!saveEvent) {
      root.addEventListener(
        "submit",
        function() {
          markClean();
        },
        true
      );
    }
    function interceptWithDialog(e, ctrl) {
      if (!getDialog()) {
        return false;
      }
      e.preventDefault();
      e.stopPropagation();
      if (e.stopImmediatePropagation) {
        e.stopImmediatePropagation();
      }
      confirmLeave().then(function(ok) {
        if (!ok) {
          return;
        }
        const href = ctrl.getAttribute && ctrl.getAttribute("href");
        const own = ctrl.hasAttribute && (ctrl.hasAttribute("data-cp-confirm") || ctrl.hasAttribute("data-cp-confirm-title"));
        if (href && href !== "#" && href.charAt(0) !== "#" && !own) {
          disable();
          window.location.href = ctrl.href || href;
          return;
        }
        replay(function() {
          ctrl.click();
        });
      });
      return true;
    }
    if (exitSelector || backdropSelector) {
      on(
        document,
        "click",
        function(e) {
          if (replaying || !live() || !e.target.closest) {
            return;
          }
          let ctrl = exitSelector ? e.target.closest(exitSelector) : null;
          if (!ctrl && backdropSelector && e.target.matches(backdropSelector)) {
            ctrl = e.target;
          }
          if (!ctrl) {
            return;
          }
          interceptWithDialog(e, ctrl);
        },
        true
      );
    }
    if (guardLinks) {
      on(
        document,
        "click",
        function(e) {
          if (replaying || !live() || e.defaultPrevented) {
            return;
          }
          if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
            return;
          }
          const a = e.target.closest ? e.target.closest("a[href]") : null;
          if (!a || !leavesThisPage(a)) {
            return;
          }
          interceptWithDialog(e, a);
        },
        true
      );
    }
    on(window, "beforeunload", function(e) {
      if (live()) {
        e.preventDefault();
        e.returnValue = "";
        return "";
      }
    });
    const api = {
      root,
      markDirty,
      markClean,
      reset: markClean,
      setCheck,
      disable,
      enable,
      isDirty,
      confirmLeave,
      escapes: opts.escape === true,
      // A root taken out of the page for good (root.cpUnsavedGuardApi.release(), the app's screens).
      release() {
        offs.splice(0).forEach(
          ([t, a]) => t.removeEventListener(...a)
        );
        disable();
        instances.splice(instances.indexOf(api), 1);
      }
    };
    root.cpUnsavedGuardApi = api;
    instances.push(api);
    return api;
  }
  window.addEventListener(
    "keydown",
    function(e) {
      if (e.key !== "Escape" || replaying || dialogIsOpen()) {
        return;
      }
      const open = instances.filter(function(api) {
        return api.escapes && api.isDirty() && isVisible(api.root) && !innerLayerOpen(api.root);
      });
      if (!open.length) {
        return;
      }
      const holders = open.filter(function(api) {
        return api.root.contains(e.target);
      });
      const pick = (holders.length ? holders : open).reduce(
        function(best, api) {
          return best.root.contains(api.root) ? api : best;
        }
      );
      e.preventDefault();
      e.stopImmediatePropagation();
      const target = e.target;
      pick.confirmLeave().then(function(ok) {
        if (!ok) {
          return;
        }
        replay(function() {
          target.dispatchEvent(
            new KeyboardEvent("keydown", {
              key: "Escape",
              code: "Escape",
              keyCode: 27,
              which: 27,
              bubbles: true,
              cancelable: true
            })
          );
        });
      });
    },
    true
  );
  const DEFAULT_EXIT = "a.cp-ap-context-command-bar__back, .cp-page-back-row a.cp-nav-back, a.cp-nav-back, .cp-page-back-row a";
  const DEFAULT_SAVE = '.cp-ap-context-command-bar__save-cta, .cp-ap-context-command-bar__item--primary, button[type="submit"], input[type="submit"], [data-cp-save]';
  const DEFAULT_IGNORE = '[type="search"], [role="searchbox"], [role="combobox"], .cp-ws-rail__search, .cp-conv-workspace__search, .cp-pe-search-wrap, .cp-ap-list-search-form, .cp-admin-filter-search__input';
  function joinSel(base, extra) {
    extra = (extra || "").trim();
    return extra ? base + ", " + extra : base;
  }
  function bindDeclared(el) {
    if (el.getAttribute("data-cp-guard-bound") === "1") {
      return;
    }
    const flag = function(name) {
      return el.getAttribute("data-cp-guard-" + name) === "1";
    };
    init({
      root: el,
      exitSelector: joinSel(
        DEFAULT_EXIT,
        el.getAttribute("data-cp-guard-exit")
      ),
      backdropSelector: el.getAttribute("data-cp-guard-backdrop") || "",
      saveSelector: joinSel(
        DEFAULT_SAVE,
        el.getAttribute("data-cp-guard-save")
      ),
      ignoreSelector: joinSel(
        DEFAULT_IGNORE,
        el.getAttribute("data-cp-guard-ignore")
      ),
      guardLinks: el.getAttribute("data-cp-guard-links") !== "0",
      escape: flag("esc"),
      saveEvent: flag("save-event"),
      compare: flag("compare"),
      restore: flag("restore"),
      title: el.getAttribute("data-cp-guard-title") || "",
      message: el.getAttribute("data-cp-guard-message") || "",
      confirmLabel: el.getAttribute("data-cp-guard-confirm") || "",
      cancelLabel: el.getAttribute("data-cp-guard-cancel") || ""
    });
  }
  function autoInit() {
    const nodes = document.querySelectorAll("[data-cp-unsaved-guard]");
    Array.prototype.forEach.call(nodes, bindDeclared);
  }
  function forRoot(el) {
    if (!el || !el.closest) {
      return null;
    }
    const declared = el.closest("[data-cp-unsaved-guard]");
    if (declared) {
      bindDeclared(declared);
    }
    const root = el.closest("[data-cp-guard-bound]");
    return root && root.cpUnsavedGuardApi ? root.cpUnsavedGuardApi : null;
  }
  function send(el, name) {
    (el || document).dispatchEvent(
      new CustomEvent(name, { bubbles: true })
    );
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", autoInit);
  } else {
    autoInit();
  }
  window.cpPortalUnsavedGuard = {
    init,
    autoInit,
    ask,
    forRoot,
    // An editor with JavaScript state: "something changed" / "it was saved".
    dirty(el) {
      send(el, "cp:dirty");
    },
    saved(el) {
      send(el, "cp:saved");
    },
    // A function that says whether this root's JavaScript state differs from what was saved.
    setCheck(el, fn) {
      const api = forRoot(el);
      if (api) {
        api.setCheck(fn);
      }
    },
    // Start over for this root (a modal opened again): clean, new starting point.
    reset(el) {
      const api = forRoot(el);
      if (api) {
        api.reset();
      }
    },
    // Await before the page goes somewhere by script (the command palette): asks once when
    // anything on the page has unsaved changes, and on Leave the page may go without a browser prompt.
    leavePage() {
      const live = instances.filter(function(api) {
        return api.isDirty();
      });
      if (!live.length) {
        return Promise.resolve(true);
      }
      return ask().then(function(ok) {
        if (ok) {
          live.forEach(function(api) {
            api.markClean();
            api.disable();
          });
        }
        return ok;
      });
    },
    // Await before closing a panel or modal or switching record.
    confirmLeave(el) {
      const api = forRoot(el);
      return api ? api.confirmLeave() : Promise.resolve(true);
    }
  };
})();
