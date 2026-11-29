(function() {
  "use strict";
  const CFG = window.mankaiOnboarding || {};
  const root = document.getElementById("cp-ob-root");
  if (!root || root.getAttribute("data-cp-ob-bound")) {
    return;
  }
  root.setAttribute("data-cp-ob-bound", "1");
  const i18n = CFG.i18n || {};
  const fab = document.getElementById("cp-ob-fab");
  const card = document.getElementById("cp-ob-card");
  const doneCard = document.getElementById("cp-ob-done");
  const panel = document.getElementById("cp-ob-panel");
  const backdrop = document.getElementById("cp-ob-backdrop");
  let synced = false;
  const COLLAPSED_KEY = "mankai_onboarding_collapsed";
  try {
    const legacy = window.localStorage.getItem("cpObCollapsed");
    if (legacy !== null) {
      if (window.localStorage.getItem(COLLAPSED_KEY) === null) {
        window.localStorage.setItem(COLLAPSED_KEY, legacy);
      }
      window.localStorage.removeItem("cpObCollapsed");
    }
    if (window.localStorage.getItem(COLLAPSED_KEY) === "1") {
      root.classList.add("is-collapsed");
    }
  } catch {
  }
  requestAnimationFrame(function() {
    root.classList.add("is-ready");
  });
  function post(action, data) {
    const fd = new FormData();
    fd.append("action", action);
    fd.append("nonce", CFG.nonce);
    Object.keys(data || {}).forEach(function(k) {
      fd.append(k, data[k]);
    });
    return fetch(CFG.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body: fd
    }).then(function(r) {
      return r.json();
    });
  }
  function setCollapsed(on) {
    root.classList.toggle("is-collapsed", on);
    try {
      window.localStorage.setItem(COLLAPSED_KEY, on ? "1" : "0");
    } catch {
    }
  }
  function openPanel() {
    panel.classList.add("is-open");
    panel.setAttribute("aria-hidden", "false");
    backdrop.classList.add("is-visible");
    if (window.matchMedia && !window.matchMedia("(min-width: 1025px)").matches) {
      document.body.style.overflow = "hidden";
    }
    if (!synced) {
      synced = true;
      post("mankai_portal_onboarding_sync", {}).then(function(d) {
        if (d && d.success && d.data) {
          patch(d.data);
        }
      }).catch(function() {
      });
    }
  }
  function closePanel() {
    panel.classList.remove("is-open");
    panel.setAttribute("aria-hidden", "true");
    backdrop.classList.remove("is-visible");
    document.body.style.overflow = "";
  }
  function setRings(pct) {
    root.querySelectorAll(".cp-ob-ring__fill").forEach(function(c) {
      c.style.strokeDashoffset = String(100 - pct);
    });
    root.querySelectorAll("[data-cp-ob-ring-pct]").forEach(
      function(n) {
        n.textContent = pct + "%";
      }
    );
  }
  function patch(payload) {
    const p = payload.progress || {};
    root.querySelectorAll("[data-cp-ob-done]").forEach(function(n) {
      n.textContent = String(p.done);
    });
    root.querySelectorAll("[data-cp-ob-total]").forEach(function(n) {
      n.textContent = String(p.total);
    });
    root.querySelectorAll("[data-cp-ob-pct]").forEach(function(n) {
      n.textContent = String(p.pct);
    });
    const bar = root.querySelector("[data-cp-ob-bar]");
    if (bar) {
      bar.style.width = p.pct + "%";
    }
    setRings(p.pct || 0);
    (payload.groups || []).forEach(function(g) {
      const det = root.querySelector(
        '.cp-ob-group[data-group="' + g.id + '"]'
      );
      if (det) {
        const c = det.querySelector("[data-cp-ob-group-count]");
        if (c) {
          c.textContent = g.done + "/" + g.total;
        }
      }
      (g.tasks || []).forEach(function(t) {
        const row = root.querySelector(
          '.cp-ob-task[data-task="' + t.id + '"]'
        );
        if (!row) {
          return;
        }
        const wasDone = row.classList.contains("is-done");
        row.classList.toggle("is-done", !!t.done);
        row.classList.toggle("is-skipped", !!t.skipped);
        if (!wasDone && t.done) {
          row.classList.add("is-just-done");
        }
        const sk = row.querySelector("[data-cp-ob-skip]");
        if (sk) {
          sk.setAttribute("data-skipped", t.skipped ? "1" : "0");
          sk.textContent = t.skipped ? i18n.undo : i18n.skip;
        }
      });
    });
    if (p.all_done && !root.classList.contains("is-alldone")) {
      root.classList.add("is-alldone");
      celebrateAll();
    }
  }
  function celebrateAll() {
    if (CFG.celebrated) {
      return;
    }
    CFG.celebrated = true;
    root.classList.remove("is-collapsed");
    doneCard.classList.add("is-burst");
    if (window.mankaiPortalToast) {
      window.mankaiPortalToast.show({
        variant: "success",
        title: "\u{1F389} " + i18n.ready,
        message: i18n.readyMsg
      });
    }
    post("mankai_portal_onboarding_celebrated", {}).catch(
      function() {
      }
    );
  }
  if (Array.isArray(CFG.newly) && CFG.newly.length && window.mankaiPortalToast) {
    CFG.newly.slice(0, 2).forEach(function(t, i) {
      window.setTimeout(
        function() {
          window.mankaiPortalToast.show({
            variant: "success",
            title: i18n.taskDone,
            message: "\u2713 " + t.title
          });
        },
        600 + i * 900
      );
    });
    card.classList.add("is-pulse");
    window.setTimeout(function() {
      card.classList.remove("is-pulse");
    }, 2400);
  }
  if (CFG.allDone && !CFG.celebrated) {
    window.setTimeout(celebrateAll, 800);
  }
  fab.addEventListener("click", function() {
    setCollapsed(false);
    openPanel();
  });
  document.getElementById("cp-ob-open").addEventListener("click", openPanel);
  document.getElementById("cp-ob-collapse").addEventListener("click", function() {
    setCollapsed(true);
  });
  document.getElementById("cp-ob-close").addEventListener("click", closePanel);
  backdrop.addEventListener("click", closePanel);
  document.addEventListener("keydown", function(e) {
    if (e.key === "Escape" && panel.classList.contains("is-open")) {
      closePanel();
    }
  });
  panel.addEventListener("click", function(e) {
    const btn = e.target.closest("[data-cp-ob-skip]");
    if (!btn) {
      return;
    }
    e.preventDefault();
    btn.disabled = true;
    const undo = btn.getAttribute("data-skipped") === "1";
    post("mankai_portal_onboarding_skip", {
      task: btn.getAttribute("data-cp-ob-skip"),
      undo: undo ? "1" : ""
    }).then(function(d) {
      if (d && d.success && d.data) {
        patch(d.data);
      }
    }).catch(function() {
    }).finally(function() {
      btn.disabled = false;
    });
  });
  function dismissForever() {
    post("mankai_portal_onboarding_dismiss", {}).then(function() {
      closePanel();
      root.remove();
    }).catch(function() {
    });
  }
  document.getElementById("cp-ob-dismiss-done").addEventListener("click", dismissForever);
  document.getElementById("cp-ob-hide").addEventListener("click", function() {
    if (window.mankaiPortalDialog && window.mankaiPortalDialog.confirm) {
      window.mankaiPortalDialog.confirm({
        title: i18n.hideTitle,
        message: i18n.hideMsg,
        confirmLabel: i18n.hideOk,
        cancelLabel: i18n.cancel,
        danger: true
      }).then(function(ok) {
        if (ok) {
          dismissForever();
        }
      });
    } else if (window.confirm(i18n.hideMsg)) {
      dismissForever();
    }
  });
})();
