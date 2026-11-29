(function() {
  "use strict";
  const SKIP = {
    conversations: 1
  };
  function skipBar(bar) {
    if (!bar) {
      return true;
    }
    if (!bar.classList.contains("cp-ap-context-command-bar--hub-list") && !bar.classList.contains(
      "cp-ap-context-command-bar--expand-search"
    )) {
      return true;
    }
    if (bar.classList.contains("cp-ap-context-command-bar--workspace")) {
      return true;
    }
    const ctx = bar.getAttribute("data-cp-shell-context") || "";
    if (ctx.indexOf("workspace-") === 0) {
      return true;
    }
    return !!SKIP[ctx];
  }
  function inputOf(wrap) {
    return wrap.querySelector(
      'input[type="search"], input[type="text"].cp-admin-filter-search__input'
    );
  }
  function setOpen(wrap, open) {
    wrap.classList.toggle("is-open", !!open);
    wrap.setAttribute("data-cp-hub-search-open", open ? "1" : "0");
    const btn = wrap.querySelector("button");
    if (btn) {
      btn.setAttribute("aria-expanded", open ? "true" : "false");
    }
  }
  function bindWrap(wrap) {
    if (!wrap || wrap.getAttribute("data-cp-hub-expand-bound") === "1") {
      return;
    }
    wrap.setAttribute("data-cp-hub-expand-bound", "1");
    wrap.classList.add("cp-hub-expand-search");
    const input = inputOf(wrap);
    if (!input) {
      return;
    }
    if ((input.value || "").trim()) {
      setOpen(wrap, true);
    } else {
      setOpen(wrap, false);
    }
    const toggle = wrap.querySelector("button");
    if (toggle) {
      toggle.addEventListener("click", function(e) {
        if (wrap.classList.contains("is-open")) {
          return;
        }
        e.preventDefault();
        e.stopPropagation();
        setOpen(wrap, true);
        window.setTimeout(function() {
          try {
            input.focus();
          } catch (err) {
          }
        }, 20);
      });
    }
    input.addEventListener("focus", function() {
      setOpen(wrap, true);
    });
    input.addEventListener("blur", function() {
      window.setTimeout(function() {
        if (wrap.contains(document.activeElement)) {
          return;
        }
        if ((input.value || "").trim()) {
          setOpen(wrap, true);
          return;
        }
        setOpen(wrap, false);
      }, 80);
    });
    wrap.addEventListener("keydown", function(e) {
      if (e.key !== "Escape") {
        return;
      }
      if ((input.value || "").trim()) {
        return;
      }
      setOpen(wrap, false);
      try {
        input.blur();
      } catch (err) {
      }
    });
  }
  function bindBar(bar) {
    if (skipBar(bar)) {
      return;
    }
    const nodes = bar.querySelectorAll(
      'form[role="search"], .cp-hub-expand-search'
    );
    for (let i = 0; i < nodes.length; i++) {
      bindWrap(nodes[i]);
    }
    const cal = bar.querySelector("#cp-cal-search");
    if (cal && cal.parentElement) {
      bindWrap(cal.parentElement);
    }
  }
  function init() {
    bindBar(document.getElementById("cp-ap-context-command-bar"));
  }
  window.mankaiHubExpandSearchBind = bindBar;
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
