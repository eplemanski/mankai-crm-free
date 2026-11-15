(function() {
  const root = document.querySelector(".cp-home");
  if (!root) {
    return;
  }
  const ajax = root.getAttribute("data-cp-hub-ajax") || "";
  const nonce = root.getAttribute("data-cp-hub-nonce") || "";
  let busy = false;
  function canvas() {
    return root.querySelector(".cp-home-canvas");
  }
  function surface() {
    try {
      return new URL(window.location.href).searchParams.get(
        "mankai_portal_surface"
      ) || "";
    } catch {
      return "";
    }
  }
  function markBill(box) {
    if (!box) {
      return;
    }
    if (box.querySelector(".cp-hub-bill")) {
      box.classList.add("cp-home-canvas--bill");
    } else {
      box.classList.remove("cp-home-canvas--bill");
    }
  }
  function centerDot() {
    const bar = root.querySelector(".cp-hub-pager");
    if (!bar) {
      return;
    }
    const on = bar.querySelector(".cp-hub-pager__dot.is-on");
    const strip = bar.querySelector(".cp-hub-pager__dots");
    if (on && strip && strip.scrollWidth > strip.clientWidth) {
      strip.scrollLeft = on.offsetLeft - strip.clientWidth / 2 + on.offsetWidth / 2;
    }
  }
  function currentIndex() {
    const on = root.querySelector(".cp-hub-pager__dot.is-on");
    if (!on) {
      return 0;
    }
    const n = parseInt(on.getAttribute("data-index") || "0", 10);
    return isNaN(n) ? 0 : n;
  }
  function step(delta) {
    const bar = root.querySelector(".cp-hub-pager");
    if (!bar || busy) {
      return;
    }
    const next = currentIndex() + (delta > 0 ? 1 : -1);
    const a = bar.querySelector('a[data-index="' + next + '"]');
    if (!a) {
      return;
    }
    const href = a.getAttribute("href");
    if (!href) {
      return;
    }
    go(href, String(next));
  }
  function typing() {
    const t = document.activeElement;
    return !!(t && t.closest && t.closest("input,textarea,select,[contenteditable=true]"));
  }
  function overlayOpen() {
    return !!document.querySelector(
      ".cp-mobile-menu.is-open,.cp-conv-drawer.is-open,.cp-tm-module.is-open,[aria-modal=true]:not([hidden])"
    );
  }
  function go(href, index) {
    if (busy) {
      return;
    }
    if (!ajax || !nonce || typeof window.fetch !== "function") {
      if (href && window.location) {
        window.location.assign(href);
      }
      return;
    }
    busy = true;
    const box = canvas();
    if (box) {
      box.classList.add("is-loading");
    }
    const body = new URLSearchParams();
    body.set("action", "mankai_portal_hub_slide");
    body.set("_ajax_nonce", nonce);
    if (index !== "" && index != null) {
      body.set("index", String(index));
    }
    const surf = surface();
    if (surf) {
      body.set("mankai_portal_surface", surf);
    }
    window.fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"
      },
      body: body.toString()
    }).then(function(r) {
      return r.json();
    }).then(function(json) {
      const data = json && json.data ? json.data : {};
      if (!json || !json.success || !data.hero) {
        throw new Error("bad");
      }
      const box2 = canvas();
      if (box2) {
        box2.innerHTML = data.hero;
        box2.classList.remove("is-loading");
        box2.scrollTop = 0;
        markBill(box2);
        box2.querySelectorAll(
          ".cp-home-work[hidden],.cp-hub-session[hidden]"
        ).forEach(function(el) {
          el.removeAttribute("hidden");
          el.hidden = false;
        });
      }
      const bar = root.querySelector(".cp-hub-pager");
      if (bar) {
        if (data.pager) {
          bar.outerHTML = data.pager;
        } else {
          bar.remove();
        }
      } else if (data.pager) {
        root.insertAdjacentHTML("beforeend", data.pager);
      }
      if (data.url && window.history && history.replaceState) {
        try {
          const next = new URL(data.url, window.location.href);
          history.replaceState(
            {},
            "",
            next.pathname + next.search + next.hash
          );
        } catch {
        }
      }
      centerDot();
    }).catch(function() {
      const box2 = canvas();
      if (box2) {
        box2.classList.remove("is-loading");
      }
      if (href && window.location) {
        window.location.assign(href);
      }
    }).then(function() {
      busy = false;
    });
  }
  root.addEventListener("click", function(e) {
    const t = e.target;
    if (!t || !t.closest) {
      return;
    }
    const a = t.closest("a[href]");
    if (!a || !root.contains(a) || !a.closest(".cp-hub-pager")) {
      return;
    }
    e.preventDefault();
    go(a.getAttribute("href"), a.getAttribute("data-index"));
  });
  document.addEventListener("keydown", function(e) {
    if (e.defaultPrevented) {
      return;
    }
    if (e.key !== "ArrowLeft" && e.key !== "ArrowRight") {
      return;
    }
    if (e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) {
      return;
    }
    if (typing() || overlayOpen()) {
      return;
    }
    if (!root.querySelector(".cp-hub-pager")) {
      return;
    }
    e.preventDefault();
    step(e.key === "ArrowRight" ? 1 : -1);
  });
  let sx = 0, sy = 0, swiping = false, swiped = false;
  root.addEventListener(
    "touchstart",
    function(e) {
      if (!e.touches || e.touches.length !== 1) {
        return;
      }
      const t = e.target;
      if (!t || !t.closest || !t.closest(".cp-home-canvas") || !root.contains(t)) {
        return;
      }
      if (t.closest(".cp-hub-pager")) {
        return;
      }
      sx = e.touches[0].clientX;
      sy = e.touches[0].clientY;
      swiping = true;
      swiped = false;
    },
    { passive: true }
  );
  root.addEventListener(
    "touchend",
    function(e) {
      if (!swiping) {
        return;
      }
      swiping = false;
      if (!e.changedTouches || !e.changedTouches.length) {
        return;
      }
      const dx = e.changedTouches[0].clientX - sx;
      const dy = e.changedTouches[0].clientY - sy;
      if (Math.abs(dy) > Math.abs(dx)) {
        return;
      }
      if (Math.abs(dx) < 48) {
        return;
      }
      if (overlayOpen()) {
        return;
      }
      swiped = true;
      step(dx < 0 ? 1 : -1);
    },
    { passive: true }
  );
  root.addEventListener(
    "click",
    function(e) {
      if (!swiped) {
        return;
      }
      swiped = false;
      if (e.target && e.target.closest && e.target.closest(".cp-home-canvas")) {
        e.preventDefault();
        e.stopPropagation();
      }
    },
    true
  );
  markBill(canvas());
  centerDot();
})();
