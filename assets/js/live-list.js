(function() {
  if (window.mankaiLiveListReady) {
    return;
  }
  window.mankaiLiveListReady = true;
  let pending = null;
  function map(root, attr) {
    const out = {};
    root.querySelectorAll("[" + attr + "]").forEach(function(el) {
      out[el.getAttribute(attr)] = el;
    });
    return out;
  }
  function live() {
    return null !== document.querySelector("[data-cp-live-region]");
  }
  function keepTab(url) {
    document.querySelectorAll("[data-cp-list-tabs]").forEach(function(nav) {
      const param = nav.getAttribute("data-param");
      const tab = nav.querySelector(".cp-list-tabs__tab.is-active");
      const key = tab ? tab.getAttribute("data-tab") : "";
      if (param && key && !url.searchParams.has(param)) {
        url.searchParams.set(param, key);
      }
    });
    return url;
  }
  function focusSpot() {
    const el = document.body.ownerDocument.activeElement;
    const region = el && el.closest ? el.closest("[data-cp-live-region]") : null;
    if (!region) {
      return null;
    }
    const column = el.closest("[data-cp-col-filter]");
    return {
      region: region.getAttribute("data-cp-live-region"),
      column: column ? column.getAttribute("data-cp-col-filter") : "",
      text: (el.textContent || "").trim(),
      tag: el.tagName
    };
  }
  function refocus(spot) {
    if (!spot) {
      return;
    }
    const region = document.querySelector(
      '[data-cp-live-region="' + spot.region + '"]'
    );
    if (!region) {
      return;
    }
    let target = null;
    if (spot.column) {
      target = region.querySelector(
        '[data-cp-col-filter="' + spot.column + '"] button'
      );
    }
    if (!target) {
      target = Array.prototype.find.call(
        region.querySelectorAll(spot.tag),
        function(el) {
          return (el.textContent || "").trim() === spot.text;
        }
      );
    }
    if (!target) {
      target = region.querySelector("a[href], button, input");
    }
    if (target) {
      target.focus();
    }
  }
  const FORMS = '[data-cp-live-form], #cp-ap-context-command-bar form[role="search"]';
  const SYNCED = "[data-cp-live-sync], #cp-ap-context-command-bar .cp-projects-content-search__filters-btn[id]";
  function forms(root) {
    return Array.prototype.filter.call(
      root.querySelectorAll(FORMS),
      function(form) {
        return "get" === (form.getAttribute("method") || "get").toLowerCase();
      }
    );
  }
  function syncForms(doc) {
    const next = forms(doc);
    forms(document).forEach(function(form, index) {
      if (!next[index]) {
        return;
      }
      form.querySelectorAll('input[type="hidden"]').forEach(
        function(input) {
          input.remove();
        }
      );
      form.querySelectorAll(
        'input[type="search"], input[type="text"]'
      ).forEach(function(input) {
        const twin = input.name ? next[index].querySelector(
          '[name="' + input.name + '"]'
        ) : null;
        if (twin && input !== input.ownerDocument.activeElement) {
          input.value = twin.getAttribute("value") || "";
        }
      });
      const first = form.firstChild;
      next[index].querySelectorAll('input[type="hidden"]').forEach(function(input) {
        form.insertBefore(
          document.importNode(input, true),
          first
        );
      });
    });
  }
  function syncKey(el) {
    return el.getAttribute("data-cp-live-sync") || "#" + el.id;
  }
  function syncClasses(doc) {
    const next = {};
    doc.querySelectorAll(SYNCED).forEach(function(el) {
      next[syncKey(el)] = el;
    });
    document.querySelectorAll(SYNCED).forEach(function(el) {
      const twin = next[syncKey(el)];
      if (twin) {
        el.className = twin.className;
        if ("A" === el.tagName && twin.hasAttribute("href")) {
          el.setAttribute("href", twin.getAttribute("href"));
        }
      }
    });
  }
  function busy(on) {
    document.documentElement.classList.toggle("cp-live-loading", on);
    document.querySelectorAll("[data-cp-live-region]").forEach(function(el) {
      if (on) {
        el.setAttribute("aria-busy", "true");
      } else {
        el.removeAttribute("aria-busy");
      }
    });
  }
  function load(href, push) {
    const url = push ? keepTab(new URL(href, window.location.href)) : new URL(href, window.location.href);
    if (url.origin !== window.location.origin) {
      window.location.href = href;
      return;
    }
    if (pending) {
      pending.abort();
    }
    const controller = new window.AbortController();
    pending = controller;
    busy(true);
    window.fetch(url.toString(), {
      credentials: "same-origin",
      signal: controller.signal,
      headers: { "X-Cp-Live": "1" }
    }).then(function(response) {
      if (!response.ok) {
        throw new Error(String(response.status));
      }
      return response.text();
    }).then(function(html) {
      const doc = new window.DOMParser().parseFromString(
        html,
        "text/html"
      );
      const now = map(document, "data-cp-live-region");
      const next = map(doc, "data-cp-live-region");
      const keys = Object.keys(now);
      if (!keys.length || keys.some(function(key) {
        return !next[key];
      })) {
        throw new Error("The page changed shape.");
      }
      const spot = focusSpot();
      keys.forEach(function(key) {
        now[key].replaceWith(
          document.importNode(next[key], true)
        );
      });
      syncClasses(doc);
      syncForms(doc);
      if (push) {
        window.history.pushState(
          { cpLive: true },
          "",
          url.toString()
        );
      }
      pending = null;
      busy(false);
      refocus(spot);
      document.dispatchEvent(
        new CustomEvent("cp:live-swap", {
          detail: { url: url.toString() }
        })
      );
    }).catch(function(err) {
      if (err && "AbortError" === err.name) {
        return;
      }
      window.location.href = url.toString();
    });
  }
  document.addEventListener("click", function(event) {
    if (event.defaultPrevented || 0 !== event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || !live()) {
      return;
    }
    const link = event.target instanceof Element ? event.target.closest("[data-cp-live-links] a[href]") : null;
    if (!link || "_blank" === link.target) {
      return;
    }
    event.preventDefault();
    load(link.href, true);
  });
  document.addEventListener("submit", function(event) {
    const form = event.target;
    if (!(form instanceof window.HTMLFormElement) || !forms(document).includes(form) || !live()) {
      return;
    }
    event.preventDefault();
    const url = new URL(
      form.getAttribute("action") || window.location.href,
      window.location.href
    );
    const fields = new window.FormData(form);
    fields.forEach(function(value, name) {
      url.searchParams.delete(name);
    });
    fields.forEach(function(value, name) {
      url.searchParams.append(name, String(value));
    });
    load(url.toString(), true);
  });
  if (live() && window.history.replaceState) {
    window.history.replaceState(
      { cpLive: true },
      "",
      window.location.href
    );
  }
  window.addEventListener("popstate", function(event) {
    if (event.state && event.state.cpLive && live()) {
      load(window.location.href, false);
    }
  });
})();
