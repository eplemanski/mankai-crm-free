(function() {
  const cfg = window.mankaiMobileAjax || {};
  const ajaxUrl = cfg.ajaxUrl || "";
  const nonce = cfg.nonce || "";
  if (!ajaxUrl || !nonce) {
    return;
  }
  let inflight = null;
  const LINK_SEL = [
    "a[data-cpm-ajax]",
    "a.cpm-sessions-page__chip",
    "a.cpm-clients-page__chip",
    "a.cpm-inbox-page__chip",
    ".cpm-cal-month-nav a",
    "a.cpm-load-more-btn",
    "a.cpm-inbox-page__pager-btn",
    "a.cpm-hub__pager-link"
  ].join(",");
  const SEARCH_FORM_SEL = [
    ".cpm-clients-page__search-form",
    ".cpm-hub__search-form"
  ].join(",");
  const REGIONS = [
    "[data-cpm-filter-fade]",
    ".cpm-sessions-page__list",
    ".cpm-clients-page__list",
    ".cpm-inbox-page__list",
    ".cpm-clients-page__results-hint",
    ".cpm-clients-page__load-more",
    ".cpm-inbox-page__pager",
    ".cpm-hub__list",
    ".cpm-hub__pager",
    ".cpm-cal-view",
    "#cpm-cal-data",
    ".cpm-inbox-page__badge"
  ];
  function pageRoot() {
    return document.querySelector(".cp-admin-portal-content [data-route]") || document.querySelector("[data-route]");
  }
  function applyCalData() {
    const node = document.getElementById("cpm-cal-data");
    if (!node) {
      return;
    }
    try {
      const data = JSON.parse(node.textContent || "{}");
      window.mankaiMobileCal = window.mankaiMobileCal || {};
      window.mankaiMobileCal.dayEventData = data.dayEvents || {};
      window.mankaiMobileCal.dayLabels = data.dayLabels || {};
      window.mankaiMobileCal.dateLabels = data.dateLabels || {};
    } catch {
    }
  }
  function closeCalDayModule() {
    const mod = document.getElementById("cpm-cal-day-module");
    if (!mod) {
      return;
    }
    mod.classList.remove("cpm-cal-day-module--visible");
    mod.hidden = true;
    mod.setAttribute("aria-hidden", "true");
    document.body.classList.remove("cpm-cal-day-module-open");
  }
  function syncFilterFade() {
    const wraps = document.querySelectorAll("[data-cpm-filter-fade]");
    wraps.forEach(function(wrap) {
      const strip = wrap.querySelector('[role="tablist"]') || wrap.querySelector('[class*="__filters"]');
      if (!strip) {
        return;
      }
      const max = strip.scrollWidth - strip.clientWidth;
      const sl = strip.scrollLeft;
      const none = max <= 1;
      wrap.classList.toggle("is-at-start", none || sl <= 1);
      wrap.classList.toggle("is-at-end", none || sl >= max - 1);
      const active = strip.querySelector(".is-active");
      if (active && typeof active.scrollIntoView === "function") {
        active.scrollIntoView({ inline: "center", block: "nearest" });
      }
    });
  }
  function insertRegion(currentRoot, node, selector) {
    if (selector.indexOf("results-hint") !== -1) {
      const afterFilters = currentRoot.querySelector(
        "[data-cpm-filter-fade]"
      );
      if (afterFilters) {
        afterFilters.insertAdjacentElement("afterend", node);
        return;
      }
    }
    if (selector.indexOf("load-more") !== -1 || selector.indexOf("pager") !== -1) {
      const list = currentRoot.querySelector(
        ".cpm-clients-page__list, .cpm-inbox-page__list, .cpm-hub__list"
      );
      if (list) {
        list.insertAdjacentElement("afterend", node);
        return;
      }
    }
    if (selector === ".cpm-inbox-page__badge") {
      const title = currentRoot.querySelector(
        ".cpm-mobile-header__title, .cpm-hdr__title, h1"
      );
      if (title) {
        title.appendChild(node);
        return;
      }
    }
    currentRoot.appendChild(node);
  }
  function swapRegion(currentRoot, nextRoot, selector) {
    const a = currentRoot.querySelector(selector);
    const b = nextRoot.querySelector(selector);
    if (a && b) {
      a.replaceWith(b);
      return;
    }
    if (a && !b) {
      a.remove();
      return;
    }
    if (!a && b) {
      insertRegion(currentRoot, b, selector);
    }
  }
  function applyFragment(html, url, push) {
    const current = pageRoot();
    if (!current) {
      window.location.assign(url);
      return;
    }
    const box = document.createElement("div");
    box.innerHTML = html;
    const next = box.querySelector("[data-route]") || box.firstElementChild;
    if (!next) {
      window.location.assign(url);
      return;
    }
    if ((current.getAttribute("data-route") || "") !== (next.getAttribute("data-route") || "")) {
      window.location.assign(url);
      return;
    }
    closeCalDayModule();
    REGIONS.forEach(function(sel) {
      swapRegion(current, next, sel);
    });
    applyCalData();
    window.requestAnimationFrame(syncFilterFade);
    if (push) {
      history.pushState({ mankaiMobileAjaxNav: 1 }, "", url);
    }
    window.scrollTo(0, 0);
  }
  function openAfterFailure(url) {
    const failed = new window.CustomEvent("cpm:ajax-nav-failed", {
      cancelable: true,
      detail: { url }
    });
    if (document.dispatchEvent(failed)) {
      window.location.assign(url);
    }
  }
  function go(url, push) {
    if (!url) {
      return;
    }
    push = push !== false;
    const current = pageRoot();
    if (current) {
      current.classList.add("is-cpm-ajaxing");
    }
    if (inflight) {
      inflight.abort();
    }
    inflight = new AbortController();
    const fd = new FormData();
    fd.append("action", "mankai_mobile_fragment");
    fd.append("nonce", nonce);
    fd.append("url", url);
    fetch(ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin",
      signal: inflight.signal
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      if (!resp || !resp.success || !resp.data || !resp.data.html) {
        window.location.assign(url);
        return;
      }
      applyFragment(resp.data.html, resp.data.url || url, push);
    }).catch(function(err) {
      if (err && err.name === "AbortError") {
        return;
      }
      openAfterFailure(url);
    }).finally(function() {
      const root = pageRoot();
      if (root) {
        root.classList.remove("is-cpm-ajaxing");
      }
    });
  }
  window.mankaiMobileAjaxGo = function(url) {
    go(url, true);
  };
  function formToUrl(form) {
    const url = new URL(
      form.getAttribute("action") || window.location.href,
      window.location.href
    );
    const data = new FormData(form);
    data.forEach(function(val, key) {
      if (val) {
        url.searchParams.set(key, String(val));
      } else {
        url.searchParams.delete(key);
      }
    });
    url.searchParams.set("cp_surface", "mobile");
    return url.toString();
  }
  document.addEventListener("click", function(e) {
    if (e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
      return;
    }
    const a = e.target.closest ? e.target.closest(LINK_SEL) : null;
    if (!a || !a.href) {
      return;
    }
    if (a.target && a.target !== "" && a.target !== "_self") {
      return;
    }
    e.preventDefault();
    go(a.href, true);
  });
  document.addEventListener("submit", function(e) {
    const form = e.target;
    if (!form || !form.matches) {
      return;
    }
    if (!form.matches(SEARCH_FORM_SEL)) {
      return;
    }
    e.preventDefault();
    go(formToUrl(form), true);
  });
  document.addEventListener(
    "scroll",
    function(e) {
      const strip = e.target;
      if (!strip || !strip.closest) {
        return;
      }
      const wrap = strip.closest("[data-cpm-filter-fade]");
      if (!wrap || !wrap.contains(strip)) {
        return;
      }
      const max = strip.scrollWidth - strip.clientWidth;
      const sl = strip.scrollLeft;
      const none = max <= 1;
      wrap.classList.toggle("is-at-start", none || sl <= 1);
      wrap.classList.toggle("is-at-end", none || sl >= max - 1);
    },
    true
  );
  window.addEventListener("resize", function() {
    window.requestAnimationFrame(syncFilterFade);
  });
  window.addEventListener("popstate", function() {
    go(window.location.href, false);
  });
  if (!history.state || !history.state.mankaiMobileAjaxNav) {
    history.replaceState(
      { mankaiMobileAjaxNav: 1 },
      "",
      window.location.href
    );
  }
  applyCalData();
  window.requestAnimationFrame(syncFilterFade);
})();
