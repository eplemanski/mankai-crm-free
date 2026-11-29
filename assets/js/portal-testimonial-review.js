(function() {
  if (window.mankaiTmReviewBound) {
    return;
  }
  window.mankaiTmReviewBound = true;
  const BODY_OPEN = "cp-tm-module-open";
  let lastFocus = null;
  let parked = null;
  function moduleOf(el) {
    return el && el.closest ? el.closest(".cp-tm-module") : null;
  }
  function closeMod(mod) {
    if (!mod) {
      document.querySelectorAll(".cp-tm-module.is-open").forEach(closeMod);
      return;
    }
    mod.hidden = true;
    mod.classList.remove("is-open");
    document.body.classList.remove(BODY_OPEN);
    document.querySelectorAll("[data-cp-tm-open]").forEach(function(btn) {
      if (btn.getAttribute("data-cp-tm-open") === mod.id) {
        btn.setAttribute("aria-expanded", "false");
      }
    });
    if (parked && parked.el === mod && parked.home && parked.home.isConnected) {
      parked.home.appendChild(mod);
    }
    parked = null;
    if (lastFocus && lastFocus.focus) {
      try {
        lastFocus.focus();
      } catch {
      }
    }
    lastFocus = null;
  }
  function openMod(id, trigger) {
    const mod = document.getElementById(id);
    if (!mod || !mod.classList.contains("cp-tm-module")) {
      return;
    }
    closeMod(null);
    lastFocus = trigger || mod.ownerDocument.activeElement;
    const host = document.querySelector(".cp-portal") || document.body;
    if (mod.parentNode !== host) {
      parked = { el: mod, home: mod.parentNode };
      host.appendChild(mod);
    }
    mod.hidden = false;
    mod.classList.add("is-open");
    document.body.classList.add(BODY_OPEN);
    if (trigger) {
      trigger.setAttribute("aria-expanded", "true");
    }
    const panel = mod.querySelector(".cp-tm-module__panel");
    const closeBtn = mod.querySelector(
      ".cp-tm-module__exit, .cp-tm-module__x"
    );
    if (panel && panel.focus) {
      panel.focus();
    } else if (closeBtn) {
      closeBtn.focus();
    }
  }
  function markHubReviewed(modId) {
    document.querySelectorAll('[data-cp-tm-open="' + modId + '"]').forEach(function(btn) {
      const strong = btn.querySelector("strong");
      const small = btn.querySelector("small");
      const go = btn.querySelector(".cp-hub-go");
      const mark = btn.querySelector(".cp-hub-mark");
      if (strong) {
        strong.textContent = window.mankaiTmReview.i18n.reviewed;
      }
      if (small) {
        small.textContent = window.mankaiTmReview.i18n.thanksForSharing;
      }
      if (go) {
        go.textContent = window.mankaiTmReview.i18n.view;
      }
      if (mark) {
        mark.className = mark.className.replace(
          /cp-hub-mark--\w+/,
          "cp-hub-mark--ok"
        );
      }
      const spans = btn.classList.contains("cp-svp-tm-open") ? btn.querySelectorAll("span") : [];
      if (spans.length > 1) {
        spans[0].textContent = window.mankaiTmReview.i18n.reviewed;
        spans[1].textContent = window.mankaiTmReview.i18n.view;
      }
    });
  }
  function showThanks(mod, html) {
    if (!mod || !html) {
      window.location.reload();
      return;
    }
    const body = mod.querySelector(".cp-tm-module__body");
    if (!body) {
      window.location.reload();
      return;
    }
    body.innerHTML = html;
    mod.classList.add("is-thanks");
    const h2 = mod.querySelector(".cp-tm-module__head h2");
    if (h2) {
      h2.textContent = window.mankaiTmReview.i18n.thankYou;
    }
    markHubReviewed(mod.id);
    const done = mod.querySelector(".cp-tm-thanks [data-cp-tm-close]");
    if (done && done.focus) {
      try {
        done.focus();
      } catch {
      }
    }
  }
  document.addEventListener("click", function(e) {
    const t = e.target;
    if (!t || !t.closest) {
      return;
    }
    const openBtn = t.closest("[data-cp-tm-open]");
    if (openBtn) {
      e.preventDefault();
      openMod(openBtn.getAttribute("data-cp-tm-open") || "", openBtn);
      return;
    }
    const closeBtn = t.closest("[data-cp-tm-close]");
    if (closeBtn) {
      e.preventDefault();
      closeMod(moduleOf(closeBtn));
    }
  });
  document.addEventListener("keydown", function(e) {
    if (e.key !== "Escape") {
      return;
    }
    const open = document.querySelector(".cp-tm-module.is-open");
    if (!open) {
      return;
    }
    e.preventDefault();
    closeMod(open);
  });
  function openFromLink() {
    const mod = document.querySelector("[data-cp-tm-autoopen]");
    if (mod && mod.id) {
      openMod(
        mod.id,
        document.querySelector('[data-cp-tm-open="' + mod.id + '"]')
      );
    }
    const params = new URLSearchParams(window.location.search);
    if (params.get("review") !== "1") {
      return;
    }
    params.delete("review");
    const query = params.toString();
    try {
      window.history.replaceState(
        window.history.state,
        "",
        window.location.pathname + (query ? "?" + query : "") + window.location.hash
      );
    } catch {
    }
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", openFromLink);
  } else {
    openFromLink();
  }
  document.addEventListener("submit", function(e) {
    const form = e.target && e.target.closest ? e.target.closest("[data-cp-tm-submit]") : null;
    if (!form) {
      return;
    }
    e.preventDefault();
    const ajax = form.getAttribute("data-cp-tm-ajax") || "";
    const btn = form.querySelector('button[type="submit"]');
    const err = form.querySelector(".cp-svp-testimonial__err");
    const label = btn ? btn.textContent : "";
    if (btn) {
      btn.disabled = true;
      btn.textContent = window.mankaiTmReview.i18n.sending;
    }
    if (err) {
      err.hidden = true;
      err.textContent = "";
    }
    const fd = new FormData(form);
    fetch(ajax, { method: "POST", body: fd, credentials: "same-origin" }).then(function(r) {
      return r.json();
    }).then(function(json) {
      if (!json || !json.success) {
        const msg = json && json.data && json.data.message ? json.data.message : window.mankaiTmReview.i18n.failed;
        if (err) {
          err.hidden = false;
          err.textContent = msg;
        }
        if (btn) {
          btn.disabled = false;
          btn.textContent = label || window.mankaiTmReview.i18n.submit;
        }
        return;
      }
      if (window.mankaiPortalUnsavedGuard) {
        window.mankaiPortalUnsavedGuard.saved(form);
      }
      showThanks(
        moduleOf(form),
        json.data && json.data.html ? json.data.html : ""
      );
    }).catch(function() {
      if (err) {
        err.hidden = false;
        err.textContent = window.mankaiTmReview.i18n.failed;
      }
      if (btn) {
        btn.disabled = false;
        btn.textContent = label || window.mankaiTmReview.i18n.submit;
      }
    });
  });
})();
