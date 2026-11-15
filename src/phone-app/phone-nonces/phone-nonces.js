(function() {
  const cfg = window.mankaiPhoneNonces;
  if (window.mankaiPhoneNonceKeeper || !cfg || !cfg.ajaxUrl || !window.fetch) {
    return;
  }
  const MINUTE = 60 * 1e3;
  const HOUR = 60 * MINUTE;
  const REFRESH_LIMIT = 8 * 1e3;
  const nativeFetch = window.fetch.bind(window);
  const state = {
    // Action -> { value, sig }: the nonces this page may ask for again.
    entries: {},
    // Every value this page has held that is no longer live -> its action.
    old: {},
    // Failures a refresh did not cure, so a request that keeps failing is not sent three times each time.
    hopeless: {},
    // When the page's nonces were last known good.
    at: Date.now(),
    loaded: false,
    pending: null,
    hiddenAt: 0,
    leaving: false
  };
  const waiting = new window.WeakSet();
  const passing = new window.WeakSet();
  const ownXhr = new window.WeakSet();
  function addBook(book) {
    if (!book || !Array.isArray(book.n)) {
      return;
    }
    book.n.forEach(function(row) {
      if (!Array.isArray(row) || !row[0] || !row[1] || !row[2]) {
        return;
      }
      const action = String(row[0]);
      const value = String(row[1]);
      const entry = state.entries[action];
      if (entry && entry.value !== value) {
        state.old[entry.value] = action;
      }
      delete state.old[value];
      state.entries[action] = { value, sig: String(row[2]) };
    });
  }
  function loadBook() {
    if (state.loaded) {
      return;
    }
    const node = document.getElementById("cp-phone-nonce-book");
    if (!node) {
      return;
    }
    state.loaded = true;
    let book = null;
    try {
      book = JSON.parse(node.textContent || "null");
    } catch {
      book = null;
    }
    addBook(book);
    if (book && book.at) {
      state.at = Number(book.at) * 1e3;
    }
  }
  function sameOrigin(href) {
    try {
      return new URL(String(href), window.location.href).origin === window.location.origin;
    } catch {
      return false;
    }
  }
  function live(value) {
    const action = state.old[value];
    return action && state.entries[action] ? state.entries[action].value : value;
  }
  function swapText(text) {
    let out = String(text);
    Object.keys(state.old).forEach(function(value) {
      const now = live(value);
      if (now !== value && out.indexOf(value) !== -1) {
        out = out.split(value).join(now);
      }
    });
    return out;
  }
  function swapBody(body) {
    if (!Object.keys(state.old).length) {
      return body;
    }
    if (typeof body === "string") {
      return swapText(body);
    }
    if (body instanceof window.URLSearchParams) {
      return new window.URLSearchParams(swapText(body.toString()));
    }
    if (body instanceof window.FormData) {
      const next = new window.FormData();
      body.forEach(function(value, key) {
        if (typeof value === "string") {
          next.append(key, live(value));
        } else if (value && value.name) {
          next.append(key, value, value.name);
        } else {
          next.append(key, value);
        }
      });
      return next;
    }
    return body;
  }
  function headersFor(given) {
    const headers = new window.Headers(given || {});
    const swaps = [];
    headers.forEach(function(value, name) {
      if (live(value) !== value) {
        swaps.push(name);
      }
    });
    swaps.forEach(function(name) {
      headers.set(name, live(headers.get(name)));
    });
    headers.set("X-CP-Phone", "1");
    return headers;
  }
  function noteStale(header) {
    String(header || "").split(",").forEach(function(part) {
      const bits = part.trim().split(" ");
      let action = "";
      try {
        action = decodeURIComponent(bits[0] || "");
      } catch {
        action = "";
      }
      const entry = state.entries[action];
      const sent = bits[1] || "";
      if (entry && sent && sent !== entry.value && !state.old[sent]) {
        state.old[sent] = action;
      }
    });
  }
  function patchDom() {
    if (!Object.keys(state.old).length) {
      return;
    }
    document.querySelectorAll('input[type="hidden"]').forEach(function(input) {
      const now = live(input.value);
      if (now !== input.value) {
        input.value = now;
      }
    });
    document.querySelectorAll('a[href*="nonce="], form[action*="nonce="]').forEach(function(el) {
      const attr = "A" === el.tagName ? "href" : "action";
      const raw = el.getAttribute(attr) || "";
      const now = swapText(raw);
      if (now !== raw) {
        el.setAttribute(attr, now);
      }
    });
  }
  function take(nonces) {
    Object.keys(nonces || {}).forEach(function(action) {
      const entry = state.entries[action];
      const value = String(nonces[action] || "");
      if (!entry || !value || entry.value === value) {
        return;
      }
      state.old[entry.value] = action;
      entry.value = value;
      delete state.old[value];
    });
    state.at = Date.now();
    patchDom();
  }
  function signIn() {
    if (state.leaving || !cfg.loginUrl) {
      return;
    }
    state.leaving = true;
    const here = new URL(window.location.href);
    here.searchParams.set("cp_surface", "mobile");
    const login = new URL(cfg.loginUrl, window.location.href);
    login.searchParams.set("redirect_to", here.toString());
    window.location.assign(login.toString());
  }
  function reloadOnce() {
    const key = "mankaiPhoneNonceReload";
    try {
      const last = Number(window.sessionStorage.getItem(key)) || 0;
      if (Date.now() - last < 5 * MINUTE) {
        return;
      }
      window.sessionStorage.setItem(key, String(Date.now()));
    } catch {
      return;
    }
    state.leaving = true;
    window.location.reload();
  }
  function settleRefresh(status, json) {
    const data = json && json.data ? json.data : {};
    if (401 === status || data.signedOut) {
      signIn();
      return false;
    }
    if (data.reload) {
      reloadOnce();
      return false;
    }
    if (!json || !json.success || !data.nonces) {
      return false;
    }
    take(data.nonces);
    return true;
  }
  function refresh() {
    loadBook();
    if (state.pending) {
      return state.pending;
    }
    if (state.leaving || false === navigator.onLine) {
      return Promise.resolve(false);
    }
    const body = new window.URLSearchParams();
    body.append("action", "mankai_phone_nonces");
    Object.keys(state.entries).forEach(function(action) {
      body.append("a[]", action);
      body.append("s[]", state.entries[action].sig);
    });
    const limit = window.AbortController ? new window.AbortController() : null;
    const timer = window.setTimeout(function() {
      if (limit) {
        limit.abort();
      }
    }, REFRESH_LIMIT);
    state.pending = nativeFetch(cfg.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded",
        "X-CP-Phone-Nonces": "1"
      },
      body: body.toString(),
      signal: limit ? limit.signal : void 0
    }).then(function(response) {
      return response.json().then(
        function(json) {
          return settleRefresh(response.status, json);
        },
        function() {
          return false;
        }
      );
    }).catch(function() {
      return false;
    }).then(function(ok) {
      window.clearTimeout(timer);
      state.pending = null;
      return ok;
    });
    return state.pending;
  }
  function outcome(response) {
    return response.clone().text().then(
      function(text) {
        const raw = text.trim();
        if ("0" === raw) {
          return "zero";
        }
        if (response.status >= 400 || "-1" === raw) {
          return "refused";
        }
        try {
          const json = JSON.parse(raw);
          return json && false === json.success ? "refused" : "ok";
        } catch {
          return "ok";
        }
      },
      function() {
        return response.status >= 400 ? "refused" : "ok";
      }
    );
  }
  function readBook(response) {
    response.clone().json().then(function(json) {
      addBook(json && json.data ? json.data.nonceBook : null);
    }).catch(function() {
    });
  }
  function settle(response, again) {
    if (response.headers.get("X-CP-Nonce-Book")) {
      readBook(response);
    }
    const stale = response.headers.get("X-CP-Nonce-Stale");
    const bare = 400 === response.status && response.url.indexOf("admin-ajax.php") !== -1;
    if (!stale && !bare) {
      return Promise.resolve(response);
    }
    return outcome(response).then(function(kind) {
      if (stale && "ok" !== kind && !state.hopeless[stale]) {
        noteStale(stale);
        return refresh().then(function(ok) {
          if (!ok) {
            return response;
          }
          return again().then(
            function(second) {
              if (second.headers.get("X-CP-Nonce-Stale") === stale) {
                state.hopeless[stale] = true;
              }
              return second;
            },
            function() {
              return response;
            }
          );
        });
      }
      if ("zero" === kind) {
        refresh();
      }
      return response;
    });
  }
  window.fetch = function(input, init) {
    const simple = typeof input === "string" || input instanceof URL;
    const url = simple ? String(input) : "";
    if (!simple || !sameOrigin(url)) {
      return nativeFetch(input, init);
    }
    const send = function() {
      const next = Object.assign({}, init || {});
      next.headers = headersFor(next.headers);
      if (next.body) {
        next.body = swapBody(next.body);
      }
      return nativeFetch(swapText(url), next);
    };
    try {
      loadBook();
      const first = state.pending ? state.pending.then(send, send) : send();
      return first.then(function(response) {
        return Promise.resolve().then(function() {
          return settle(response, send);
        }).catch(function() {
          return response;
        });
      });
    } catch {
      return nativeFetch(input, init);
    }
  };
  function wrapXhr() {
    const proto = window.XMLHttpRequest && window.XMLHttpRequest.prototype;
    if (!proto || !proto.open || !proto.send) {
      return;
    }
    const open = proto.open;
    const send = proto.send;
    const setHeader = proto.setRequestHeader;
    proto.open = function(method, url) {
      const args = Array.prototype.slice.call(arguments);
      if (sameOrigin(url)) {
        ownXhr.add(this);
        args[1] = swapText(String(url));
        this.addEventListener("loadend", function() {
          let stale = "";
          try {
            stale = this.getResponseHeader("X-CP-Nonce-Stale") || "";
          } catch {
            stale = "";
          }
          if (stale) {
            noteStale(stale);
            refresh();
          }
        });
      } else {
        ownXhr.delete(this);
      }
      return open.apply(this, args);
    };
    proto.setRequestHeader = function(name, value) {
      const next = ownXhr.has(this) ? live(String(value)) : value;
      return setHeader.call(this, name, next);
    };
    proto.send = function(body) {
      if (!ownXhr.has(this)) {
        return send.call(this, body);
      }
      loadBook();
      try {
        setHeader.call(this, "X-CP-Phone", "1");
      } catch {
      }
      return send.call(this, swapBody(body));
    };
  }
  function older(limit) {
    return Date.now() - state.at > limit;
  }
  function check(limit) {
    loadBook();
    if (!document.hidden && false !== navigator.onLine && older(limit)) {
      refresh();
    }
  }
  function carriesNonce(form) {
    const known = {};
    Object.keys(state.entries).forEach(function(action) {
      known[state.entries[action].value] = true;
    });
    return Array.prototype.some.call(
      form.querySelectorAll('input[type="hidden"]'),
      function(input) {
        return !!known[input.value] || !!state.old[input.value];
      }
    );
  }
  function postAgain(form, submitter) {
    waiting.delete(form);
    if (state.leaving) {
      return;
    }
    passing.add(form);
    try {
      form.requestSubmit(submitter || void 0);
    } catch {
      passing.delete(form);
      window.HTMLFormElement.prototype.submit.call(form);
    }
  }
  function onSubmit(event) {
    const form = event.target;
    if (!form || "FORM" !== form.tagName || event.defaultPrevented) {
      return;
    }
    if (waiting.has(form)) {
      event.preventDefault();
      return;
    }
    if (passing.has(form)) {
      passing.delete(form);
      return;
    }
    loadBook();
    if (false === navigator.onLine || !(state.pending || older(2 * MINUTE)) || !carriesNonce(form)) {
      return;
    }
    event.preventDefault();
    waiting.add(form);
    const submitter = event.submitter || null;
    refresh().then(function() {
      postAgain(form, submitter);
    });
  }
  function linkCarriesNonce(href) {
    const values = Object.keys(state.old);
    Object.keys(state.entries).forEach(function(action) {
      values.push(state.entries[action].value);
    });
    return values.some(function(value) {
      return href.indexOf("=" + value) !== -1;
    });
  }
  function onClick(event) {
    const link = event.target && event.target.closest ? event.target.closest("a[href]") : null;
    if (link && passing.has(link)) {
      passing.delete(link);
      return;
    }
    const plain = link && 0 === event.button && !(event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) && !link.hasAttribute("download") && ["", "_self"].indexOf(link.getAttribute("target") || "") !== -1;
    if (!plain) {
      return;
    }
    loadBook();
    if (false === navigator.onLine || !(state.pending || older(2 * MINUTE)) || !sameOrigin(link.href) || !linkCarriesNonce(link.href)) {
      return;
    }
    event.preventDefault();
    event.stopImmediatePropagation();
    if (waiting.has(link)) {
      return;
    }
    waiting.add(link);
    refresh().then(function() {
      waiting.delete(link);
      if (!state.leaving) {
        passing.add(link);
        link.click();
      }
    });
  }
  function flash() {
    let url;
    try {
      url = new URL(window.location.href);
    } catch {
      return;
    }
    if ("1" !== url.searchParams.get("cp_stale")) {
      return;
    }
    url.searchParams.delete("cp_stale");
    if (window.history && window.history.replaceState) {
      window.history.replaceState(
        window.history.state,
        "",
        url.toString()
      );
    }
    const strings = cfg.strings || {};
    if (window.mankaiPortalToast && strings.stale) {
      window.mankaiPortalToast.show({
        variant: "error",
        title: strings.staleTitle || "",
        message: strings.stale
      });
    }
  }
  function unmark() {
    const clean = function(raw) {
      let out = String(raw);
      let before;
      do {
        before = out;
        out = out.replace(
          /([?&])cp_stale=[^&#]*(&?)/,
          function(all, lead, tail) {
            return tail ? lead : "";
          }
        );
      } while (out !== before);
      return out;
    };
    document.querySelectorAll('input[type="hidden"]').forEach(function(input) {
      if (input.value.indexOf("cp_stale=") !== -1) {
        input.value = clean(input.value);
      }
    });
    document.querySelectorAll(
      'a[href*="cp_stale="], form[action*="cp_stale="]'
    ).forEach(function(el) {
      const attr = "A" === el.tagName ? "href" : "action";
      el.setAttribute(attr, clean(el.getAttribute(attr) || ""));
    });
  }
  function onReady() {
    check(2 * MINUTE);
    flash();
    unmark();
  }
  window.mankaiPhoneNonceKeeper = { refresh };
  wrapXhr();
  window.addEventListener("submit", onSubmit);
  window.addEventListener("click", onClick, true);
  document.addEventListener("visibilitychange", function() {
    if (document.hidden) {
      state.hiddenAt = Date.now();
      return;
    }
    if (state.hiddenAt && Date.now() - state.hiddenAt > 5 * MINUTE) {
      state.hiddenAt = 0;
      refresh();
      return;
    }
    check(HOUR);
  });
  window.addEventListener("pageshow", function(event) {
    if (event.persisted) {
      refresh();
    }
  });
  window.addEventListener("online", function() {
    check(2 * MINUTE);
  });
  window.addEventListener("focus", function() {
    check(HOUR);
  });
  window.setInterval(function() {
    check(HOUR);
  }, 10 * MINUTE);
  if ("loading" === document.readyState) {
    document.addEventListener("DOMContentLoaded", onReady);
  } else {
    onReady();
  }
})();
