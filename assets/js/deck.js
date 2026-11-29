(function() {
  if (window.mankaiDeckReady) {
    return;
  }
  window.mankaiDeckReady = true;
  const root = document.querySelector(".cp-deck");
  if (!root) {
    return;
  }
  const slides = root.querySelector("[data-deck-slides]");
  const seg = root.querySelector(".cp-deck-seg");
  const reduce = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  const locale = document.documentElement.lang || void 0;
  const cfg = {
    ajax: root.getAttribute("data-deck-ajax") || "",
    action: root.getAttribute("data-deck-action") || "",
    nonce: root.getAttribute("data-deck-nonce") || "",
    failed: root.getAttribute("data-deck-failed") || ""
  };
  let observer = null;
  let request = 0;
  function formatter(el, decimals) {
    const currency = el.getAttribute("data-count-currency");
    const options = {
      minimumFractionDigits: decimals,
      maximumFractionDigits: decimals
    };
    if (currency) {
      options.style = "currency";
      options.currency = currency;
    }
    try {
      return new Intl.NumberFormat(locale, options);
    } catch {
      return new Intl.NumberFormat(locale);
    }
  }
  function countUp(el) {
    const raw = el.getAttribute("data-count") || "";
    const target = parseFloat(raw);
    if (reduce || !isFinite(target) || target <= 0) {
      return;
    }
    const decimals = (raw.split(".")[1] || "").length;
    const format = formatter(el, decimals);
    const done = el.textContent;
    const start = window.performance.now();
    const length = 900;
    function tick(now) {
      const t = Math.min(1, (now - start) / length);
      const eased = 1 - Math.pow(1 - t, 3);
      el.textContent = t < 1 ? format.format(target * eased) : done;
      if (t < 1) {
        window.requestAnimationFrame(tick);
      }
    }
    el.textContent = format.format(0);
    window.requestAnimationFrame(tick);
  }
  function stagger(slide, selector, step, most) {
    slide.querySelectorAll(selector).forEach(function(el, i) {
      el.style.transitionDelay = Math.min(i * step, most) + "ms";
    });
  }
  function show(slide) {
    stagger(slide, ".cp-deck-chart__col", 16, 480);
    stagger(slide, ".cp-deck-track__fill", 70, 420);
    stagger(slide, ".cp-deck-flow__step, .cp-deck-flow__arrow", 70, 560);
    slide.querySelectorAll(".cp-deck-bar").forEach(function(bar) {
      bar.style.transitionDelay = bar.parentNode.style.transitionDelay;
    });
    slide.classList.add("is-in");
    slide.querySelectorAll("[data-count]").forEach(countUp);
  }
  function reveal() {
    if (!slides) {
      return;
    }
    const items = slides.querySelectorAll(
      ".cp-deck-slide, .cp-deck-finale"
    );
    if (observer) {
      observer.disconnect();
    }
    if (reduce || !("IntersectionObserver" in window)) {
      items.forEach(function(item) {
        item.classList.add("is-in");
      });
      return;
    }
    observer = new window.IntersectionObserver(
      function(entries) {
        entries.forEach(function(entry) {
          if (entry.isIntersecting) {
            observer.unobserve(entry.target);
            show(entry.target);
          }
        });
      },
      { threshold: 0.12 }
    );
    items.forEach(function(item) {
      observer.observe(item);
    });
  }
  function follow(select) {
    const param = select.getAttribute("data-deck-param") || "";
    const ids = (select.getAttribute("data-deck-pick") || "").split(/\s+/).filter(Boolean);
    ids.forEach(function(id) {
      const link = document.getElementById(id);
      if (!link || !param) {
        return;
      }
      try {
        const url = new window.URL(link.href, window.location.href);
        url.searchParams.set(param, select.value);
        link.href = url.toString();
      } catch {
      }
    });
  }
  root.addEventListener("change", function(event) {
    if (event.target.matches("select[data-deck-pick]")) {
      follow(event.target);
    }
  });
  const thumb = document.createElement("span");
  thumb.className = "cp-deck-seg__thumb";
  thumb.setAttribute("aria-hidden", "true");
  function place(link) {
    if (!link) {
      return;
    }
    thumb.style.width = link.offsetWidth + "px";
    thumb.style.transform = "translateX(" + link.offsetLeft + "px)";
  }
  function mark(link) {
    seg.querySelectorAll(".cp-deck-seg__link").forEach(function(a) {
      const on = a === link;
      a.classList.toggle("is-on", on);
      if (on) {
        a.setAttribute("aria-current", "true");
      } else {
        a.removeAttribute("aria-current");
      }
    });
    place(link);
  }
  function flash(text) {
    let note = root.querySelector(".cp-deck-flash");
    if (!note) {
      note = document.createElement("p");
      note.className = "cp-deck-flash";
      note.setAttribute("role", "status");
      seg.insertAdjacentElement("beforebegin", note);
    }
    note.textContent = text;
    note.hidden = false;
    window.setTimeout(function() {
      note.hidden = true;
    }, 4e3);
  }
  function apply(data, link) {
    slides.innerHTML = data.html;
    root.setAttribute("data-days", String(data.days));
    const eyebrow = root.querySelector("[data-deck-eyebrow]");
    if (eyebrow && data.eyebrow) {
      eyebrow.textContent = data.eyebrow;
    }
    const source = root.querySelector("[data-deck-source]");
    if (source && data.source) {
      source.innerHTML = data.source;
    }
    const downloads = root.querySelector("[data-deck-downloads]");
    if (downloads) {
      downloads.hidden = !data.has;
    }
    Object.keys(data.links || {}).forEach(function(key) {
      root.querySelectorAll('[data-deck-link="' + key + '"]').forEach(
        function(a) {
          a.setAttribute("href", data.links[key]);
        }
      );
    });
    if (window.history && window.history.replaceState) {
      window.history.replaceState(null, "", link.href);
    }
    slides.classList.remove("is-leaving");
    reveal();
  }
  function pick(link) {
    const previous = seg.querySelector(".cp-deck-seg__link.is-on");
    const mine = ++request;
    const started = Date.now();
    mark(link);
    slides.classList.add("is-leaving");
    root.setAttribute("aria-busy", "true");
    const body = new window.FormData();
    body.append("action", cfg.action);
    body.append("nonce", cfg.nonce);
    body.append("days", link.getAttribute("data-days") || "30");
    window.fetch(cfg.ajax, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then(function(response) {
      return response.json();
    }).then(function(json) {
      if (mine !== request) {
        return;
      }
      if (!json || !json.success) {
        throw new Error("failed");
      }
      const wait = Math.max(0, 220 - (Date.now() - started));
      window.setTimeout(function() {
        if (mine === request) {
          apply(json.data, link);
        }
      }, wait);
    }).catch(function() {
      if (mine !== request) {
        return;
      }
      mark(previous);
      slides.classList.remove("is-leaving");
      flash(cfg.failed);
    }).finally(function() {
      if (mine === request) {
        root.removeAttribute("aria-busy");
      }
    });
  }
  if (seg && slides && cfg.ajax && cfg.action) {
    seg.appendChild(thumb);
    place(seg.querySelector(".cp-deck-seg__link.is-on"));
    window.requestAnimationFrame(function() {
      seg.classList.add("has-thumb");
    });
    seg.addEventListener("click", function(event) {
      const link = event.target.closest(".cp-deck-seg__link");
      if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.button > 0) {
        return;
      }
      event.preventDefault();
      if (!link.classList.contains("is-on")) {
        pick(link);
      }
    });
    const replace = function() {
      place(seg.querySelector(".cp-deck-seg__link.is-on"));
    };
    if ("ResizeObserver" in window) {
      new window.ResizeObserver(replace).observe(seg);
    } else {
      window.addEventListener("resize", replace);
    }
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(replace);
    }
  }
  root.classList.add("is-ready");
  reveal();
})();
