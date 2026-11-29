(function() {
  "use strict";
  const D = window.mankaiTasksDeck = window.mankaiTasksDeck || {};
  if (D.loaded || !D.parts || !D.parts.kit) {
    return;
  }
  D.loaded = true;
  D.parts = D.parts || {};
  D.parts.main = true;
  const { cfg, t, h, icon, btn, request } = D;
  const overlay = document.getElementById("cp-minibrain-overlay");
  const host = document.querySelector("[data-cp-tasks-deck-host]");
  const phone = !!host;
  const mount = host || overlay && overlay.querySelector("[data-deck-root]");
  function celebrateMode() {
    return D.fx ? D.fx.mode() : "calm";
  }
  const S = D.state = {
    phone,
    open: phone,
    items: [],
    // today's batch, not yet handled: items[0] is the card on top
    batch: 0,
    // how many cards this round loaded (no daily quota)
    doneToday: 0,
    done: 0,
    later: 0,
    streak: 0,
    tally: {},
    total: 0,
    snoozed: 0,
    facts: {},
    prefs: { celebrate: "" },
    handled: new window.Set()
  };
  const ui = {};
  let clearTimer = 0;
  let toastTimer = 0;
  let countTimer = 0;
  const UNDO_MS = 6e3;
  let scanSeq = 0;
  D.ui = ui;
  D.overlay = overlay;
  function buildUi() {
    mount.textContent = "";
    mount.classList.add("cp-tasks-deck");
    mount.dataset.mode = phone ? "phone" : "desk";
    ui.mount = mount;
    ui.phone = phone;
    ui.loading = h("div", "cp-tasks-deck-loading", {
      kids: [
        h("span", "cp-tasks-deck-spinner"),
        h("p", "", { text: t("loading") })
      ]
    });
    ui.progressText = h("span", "cp-tasks-deck-progress__text");
    ui.streak = h("span", "cp-tasks-deck-streak", {
      attrs: { hidden: "" }
    });
    ui.barFill = h("i");
    ui.bar = h("div", "cp-tasks-deck-bar", {
      attrs: {
        role: "progressbar",
        "aria-label": t("progressLbl"),
        "aria-valuemin": "0"
      },
      kids: [ui.barFill]
    });
    ui.progress = h("div", "cp-tasks-deck-progress", {
      attrs: { "aria-live": "polite", hidden: "" },
      kids: [
        h("div", "cp-tasks-deck-progress__line", {
          kids: [ui.progressText, ui.streak]
        }),
        ui.bar
      ]
    });
    ui.stage = h("div", "cp-tasks-deck-stage", {
      attrs: { role: "region", "aria-label": t("stageLabel") }
    });
    ui.hint = h("p", "cp-tasks-deck-hint cp-tasks-deck-hint--keys", {
      kids: [
        hintKey(
          h("kbd", "", { kids: [icon("chevL", 12)] }),
          t("later")
        ),
        hintKey(
          h("kbd", "", { kids: [icon("chevR", 12)] }),
          t("doNow")
        ),
        hintKey(h("kbd", "", { text: t("keyEsc") }), t("back")),
        h("span", "", { text: t("keyDrag") })
      ]
    });
    ui.swipeHint = h("p", "cp-tasks-deck-hint cp-tasks-deck-hint--swipe", {
      text: t("keySwipe")
    });
    ui.main = h("div", "cp-tasks-deck-main", {
      attrs: { hidden: "" },
      kids: [ui.stage, ui.hint, ui.swipeHint]
    });
    ui.clear = h("section", "cp-tasks-deck-clear", {
      attrs: { hidden: "", "aria-live": "polite" }
    });
    ui.toasts = h("div", "cp-tasks-deck-toasts");
    const corner = document.querySelector("[data-deck-progress-slot]");
    (corner || ui.main).prepend(ui.progress);
    mount.append(ui.loading, ui.main, ui.clear, ui.toasts);
    bindEvents();
  }
  function hintKey(kbd, label) {
    return h("span", "", { kids: [kbd, label] });
  }
  function show(which) {
    ui.loading.hidden = which !== "loading";
    ui.main.hidden = which !== "main";
    ui.clear.hidden = which !== "clear";
    ui.progress.hidden = which !== "main";
    mount.dataset.state = which;
  }
  function bindEvents() {
    mount.addEventListener("click", function(e) {
      const el = e.target.closest ? e.target.closest("button, a") : null;
      if (!el || !mount.contains(el)) {
        return;
      }
      if (el.hasAttribute("data-deck-now")) {
        doNow();
      } else if (el.hasAttribute("data-deck-keep")) {
        scan(true);
      } else if (el.hasAttribute("data-deck-leave")) {
        leaveDeck();
      } else if (el.hasAttribute("data-deck-retry")) {
        scan(S.keeping);
      } else if (el.hasAttribute("data-deck-open") && !phone && !(e.ctrlKey || e.metaKey || e.shiftKey || e.button)) {
        closeDeck();
      }
    });
  }
  function current() {
    return S.items[0] || null;
  }
  function flowsFree() {
    return D.flows && !D.flows.isOpen() && ui.main && !ui.main.hidden;
  }
  function doNow() {
    if (current() && flowsFree()) {
      D.flows.openNow(current());
    }
  }
  function askLater() {
    if (current() && flowsFree()) {
      D.flows.openLater(current());
    }
  }
  D.doNow = doNow;
  D.askLater = askLater;
  function setSummary() {
    const el = overlay && overlay.querySelector("[data-minibrain-summary]");
    if (el) {
      el.textContent = S.total === 1 ? t("openOne") : t("openMany", S.total);
      el.hidden = !S.total;
    }
  }
  function updateProgress(bump) {
    const all = S.doneToday + S.total;
    ui.progressText.textContent = phone ? t("progressShort", S.doneToday) : t("progress", S.doneToday);
    ui.barFill.style.width = (all ? S.doneToday / all * 100 : 0) + "%";
    ui.bar.setAttribute("aria-valuenow", String(S.doneToday));
    ui.bar.setAttribute("aria-valuemax", String(all));
    const streak = S.streak >= 3 && celebrateMode() !== "off";
    ui.streak.hidden = !streak;
    ui.streak.textContent = streak ? t("streak", S.streak) : "";
    if (bump && D.fx) {
      D.fx.bump(ui.progressText, ui.streak);
    }
    setSummary();
    updateBadge(S.total);
  }
  function row(label, count) {
    return h("div", "", {
      kids: [
        h("dt", "", { text: label }),
        h("dd", "", { text: String(count) })
      ]
    });
  }
  D.complete = function(item, outcome, info) {
    const at = S.items.findIndex(function(it) {
      return it.id === item.id;
    });
    if (at < 0) {
      return;
    }
    if (D.flows) {
      D.flows.closeAll();
    }
    const before = { streak: S.streak, total: S.total };
    const key = D.plain(info && info.tally || t("otherChanges"));
    S.items.splice(at, 1);
    S.handled.add(item.id);
    S.total = Math.max(0, S.total - 1);
    if (outcome === "done") {
      S.done++;
      S.streak++;
      S.tally[key] = (S.tally[key] || 0) + 1;
      countDone(1);
    } else {
      S.later++;
    }
    D.cards.leave(item.id, outcome === "done" ? 1 : -1);
    D.cards.layout(false);
    updateProgress(outcome === "done");
    settleFocus();
    const record = { item, outcome, key, at, before };
    D.toast(info.message, {
      quiet: outcome !== "done",
      flair: outcome === "done" && D.fx ? D.fx.flair(S) : "",
      undo: info.undo ? undoer(record, info.undo) : null
    });
    if (outcome === "done" && D.fx) {
      D.fx.celebrate(ui.stage);
    }
    if (!S.items.length) {
      clearTimer = window.setTimeout(
        showClear,
        outcome === "done" ? 900 : 450
      );
    }
  };
  function countDone(delta) {
    S.doneToday = Math.max(0, S.doneToday + delta);
    request({
      action: "mankai_minibrain_done",
      delta: String(delta)
    }).then(
      function(answer) {
        const saved = Number(answer && answer.done_today);
        if (Number.isFinite(saved) && saved !== S.doneToday) {
          S.doneToday = saved;
          updateProgress(false);
        }
      },
      function() {
      }
    );
  }
  function undoer(record, run) {
    return function() {
      run().then(
        function() {
          restore(record);
        },
        function(err) {
          D.toast(t("undoFailed", err.message), { error: true });
        }
      );
    };
  }
  function restore(record) {
    window.clearTimeout(clearTimer);
    S.handled.delete(record.item.id);
    S.items.splice(Math.min(record.at, S.items.length), 0, record.item);
    S.total = record.before.total;
    S.streak = record.before.streak;
    if (record.outcome === "done") {
      S.done--;
      S.tally[record.key]--;
      countDone(-1);
    } else {
      S.later--;
    }
    show("main");
    D.cards.layout(true);
    updateProgress(false);
    D.hideToast();
  }
  D.hideToast = function() {
    window.clearTimeout(toastTimer);
    window.clearInterval(countTimer);
    if (ui.toast) {
      ui.toast.remove();
      ui.toast = null;
    }
  };
  D.toast = function(text, o) {
    const message = D.plain(text);
    const opts = o || {};
    D.hideToast();
    let life = opts.error ? 5200 : 3200;
    if (opts.undo) {
      life = UNDO_MS;
    }
    const tick = !opts.quiet && !opts.error && celebrateMode() !== "off";
    ui.toast = h(
      "div",
      "cp-tasks-deck-toast" + (opts.error ? " cp-tasks-deck-toast--error" : ""),
      {
        attrs: { role: opts.error ? "alert" : "status" },
        kids: [
          tick ? h("span", "cp-tasks-deck-toast__tick", {
            kids: [icon("check", 15)]
          }) : null,
          h("span", "cp-tasks-deck-toast__text", {
            kids: [
              message,
              opts.flair ? h("small", "", { text: opts.flair }) : null
            ]
          }),
          opts.undo ? h("span", "cp-tasks-deck-toast__end", {
            kids: [
              h("span", "cp-tasks-deck-toast__count", {
                attrs: { "aria-hidden": "true" }
              }),
              btn(
                "cp-tasks-deck-toast__undo",
                "",
                t("undo")
              )
            ]
          }) : null,
          opts.undo ? h("i", "cp-tasks-deck-toast__time", {
            attrs: { "aria-hidden": "true" }
          }) : null
        ]
      }
    );
    const count = ui.toast.querySelector(".cp-tasks-deck-toast__count");
    if (count) {
      const ends = Date.now() + life;
      const tickDown = function() {
        count.textContent = String(
          Math.max(0, Math.ceil((ends - Date.now()) / 1e3))
        );
      };
      tickDown();
      countTimer = window.setInterval(tickDown, 250);
      ui.toast.querySelector(
        ".cp-tasks-deck-toast__time"
      ).style.animationDuration = life + "ms";
    }
    const undo = ui.toast.querySelector(".cp-tasks-deck-toast__undo");
    if (undo) {
      undo.addEventListener("click", function() {
        undo.disabled = true;
        opts.undo();
      });
    }
    ui.toasts.append(ui.toast);
    toastTimer = window.setTimeout(D.hideToast, life);
  };
  D.snooze = function(item, duration, message) {
    return request({
      action: "mankai_minibrain_snooze",
      item_id: item.id,
      duration
    }).then(function() {
      D.complete(item, "later", { message, undo: unsnooze(item) });
    });
  };
  D.dismiss = function(item) {
    return request({
      action: "mankai_minibrain_dismiss",
      item_id: item.id
    }).then(function() {
      D.complete(item, "later", {
        message: t("toastRemoved"),
        undo: unsnooze(item)
      });
    });
  };
  function unsnooze(item) {
    return function() {
      return request({
        action: "mankai_minibrain_unsnooze",
        item_id: item.id
      });
    };
  }
  D.goTo = function(url) {
    const href = D.safeUrl(url);
    if (!href) {
      return;
    }
    if (phone) {
      window.location.assign(href);
      return;
    }
    closeDeck();
    const link = h("a", "", { attrs: { href, hidden: "" } });
    document.body.append(link);
    link.click();
    link.remove();
  };
  function scan(keeping) {
    const seq = ++scanSeq;
    S.keeping = !!keeping;
    window.clearTimeout(clearTimer);
    show("loading");
    return request({
      action: "mankai_minibrain_scan",
      surface: phone ? "phone" : "desk"
    }).then(
      function(data) {
        if (seq === scanSeq) {
          applyScan(data, keeping);
        }
      },
      function(err) {
        if (seq === scanSeq) {
          showFailure(err);
        }
      }
    );
  }
  function applyScan(data, keeping) {
    S.total = Number(data.total) || 0;
    S.snoozed = Number(data.snoozed_count) || 0;
    S.facts = D.plain(data.later || {});
    S.prefs = data.prefs || { celebrate: "" };
    S.doneToday = Number(data.done_today) || 0;
    S.items = D.plain(data.items || []).filter(function(it) {
      return it && it.id && !S.handled.has(it.id);
    });
    S.batch = S.items.length;
    S.done = 0;
    S.later = 0;
    S.tally = {};
    if (!keeping) {
      S.streak = 0;
    }
    D.cards.clear();
    updateBadge(S.total);
    setSummary();
    if (!S.items.length) {
      showEmpty();
      return;
    }
    show("main");
    D.cards.layout(true);
    updateProgress(false);
    settleFocus();
  }
  function settleFocus() {
    const active = D.active();
    const first = D.cards.top();
    if (first && (!active || active === document.body || ui.stage.contains(active) || overlay && overlay.contains(active) && active.closest(".cp-minibrain-header"))) {
      first.focus({ preventScroll: true });
    }
  }
  function clearScreen(kids) {
    ui.clear.textContent = "";
    ui.clear.append(...kids.filter(Boolean));
    show("clear");
  }
  function bigCheck() {
    return h("span", "cp-tasks-deck-bigcheck", {
      kids: [icon("check", 46)]
    });
  }
  function clearButtons(withKeep) {
    return h("div", "cp-tasks-deck-clear__actions", {
      kids: [
        withKeep ? btn(
          "cp-tasks-deck-btn cp-tasks-deck-btn--primary cp-tasks-deck-btn--lg",
          "",
          t("keepGoing"),
          {
            "data-deck-keep": ""
          }
        ) : null,
        btn(
          "cp-tasks-deck-btn cp-tasks-deck-btn--soft cp-tasks-deck-btn--lg",
          "",
          t("close"),
          { "data-deck-leave": "" }
        )
      ]
    });
  }
  function showClear() {
    const rows = Object.keys(S.tally).filter(function(key) {
      return S.tally[key] > 0;
    }).map(function(key) {
      return row(key, S.tally[key]);
    });
    if (S.later) {
      rows.push(row(t("laterRow"), S.later));
    }
    clearScreen([
      bigCheck(),
      h("h2", "cp-tasks-deck-clear__title", { text: t("allClear") }),
      h("p", "", { text: t("clearSub", S.doneToday) }),
      rows.length ? h("dl", "cp-tasks-deck-summary", { kids: rows }) : null,
      clearButtons(S.total > 0),
      h("p", "cp-tasks-deck-clear__more", {
        text: S.total > 0 ? t("moreWaiting", S.total) : t("nothingMore")
      })
    ]);
    if (D.fx) {
      D.fx.finale();
    }
    const first = ui.clear.querySelector("button");
    if (first && (!D.active() || !ui.clear.contains(D.active()))) {
      first.focus({ preventScroll: true });
    }
  }
  function showEmpty() {
    clearScreen([
      bigCheck(),
      h("h2", "cp-tasks-deck-clear__title", {
        text: t("emptyTitle")
      }),
      h("p", "", {
        text: S.snoozed > 0 ? t("emptyRest") : t("emptyClear")
      }),
      clearButtons(false)
    ]);
  }
  function showFailure(err) {
    clearScreen([
      h("p", "cp-tasks-deck-clear__error", {
        text: t("scanFailed", err.message || t("unknownError")),
        attrs: { role: "alert" }
      }),
      h("div", "cp-tasks-deck-clear__actions", {
        kids: [
          btn(
            "cp-tasks-deck-btn cp-tasks-deck-btn--primary cp-tasks-deck-btn--lg",
            "",
            t("retry"),
            {
              "data-deck-retry": ""
            }
          )
        ]
      })
    ]);
  }
  function openDeck(opener) {
    if (!overlay || S.open) {
      return;
    }
    S.open = true;
    S.opener = opener;
    overlay.classList.add("is-open");
    overlay.setAttribute("aria-hidden", "false");
    overlay.inert = false;
    document.body.style.overflow = "hidden";
    if (window.mankaiShellA11y) {
      window.mankaiShellA11y.activate(overlay, {
        opener,
        onEscape
      });
    }
    scan(false);
  }
  D.trap = {
    off() {
      if (overlay && window.mankaiShellA11y) {
        window.mankaiShellA11y.deactivate(overlay);
      }
    },
    on() {
      if (overlay && S.open && window.mankaiShellA11y) {
        window.mankaiShellA11y.activate(overlay, {
          opener: S.opener,
          onEscape
        });
      }
    }
  };
  function closeDeck() {
    if (!overlay || !S.open) {
      return;
    }
    S.open = false;
    scanSeq++;
    window.clearTimeout(clearTimer);
    D.hideToast();
    if (D.flows) {
      D.flows.closeAll();
    }
    overlay.classList.remove("is-open");
    overlay.setAttribute("aria-hidden", "true");
    overlay.inert = true;
    document.body.style.overflow = "";
    if (window.mankaiShellA11y) {
      window.mankaiShellA11y.deactivate(overlay);
    }
  }
  function onEscape() {
    if (document.querySelector(".cp-portal-dialog-overlay")) {
      return;
    }
    if (D.flows && D.flows.isOpen()) {
      D.flows.back();
    } else {
      closeDeck();
    }
  }
  function leaveDeck() {
    if (!phone) {
      closeDeck();
      return;
    }
    const pill = document.querySelector(".cpm-close-pill[href]");
    if (pill) {
      window.location.assign(pill.href);
    } else {
      window.history.back();
    }
  }
  D.close = closeDeck;
  function updateBadge(count) {
    const trigger = document.getElementById("cp-minibrain-trigger");
    if (trigger && count > 0 && !trigger.querySelector("[data-minibrain-badge]")) {
      trigger.append(
        h("span", "cp-minibrain-trigger__badge", {
          attrs: { "data-minibrain-badge": "" }
        })
      );
    }
    document.querySelectorAll("[data-minibrain-badge]").forEach(function(badge) {
      if (count > 0) {
        badge.textContent = count > 99 ? "99+" : String(count);
        badge.style.display = "";
        badge.classList.remove(
          "cp-minibrain-trigger__badge--loading"
        );
      } else {
        badge.style.display = "none";
      }
    });
  }
  function takeCount(data) {
    if (!S.open || !ui.main || ui.main.hidden) {
      updateBadge(Number(data.count) || 0);
    }
  }
  const COUNT_EVERY_MS = 3e5;
  const COUNT_IDLE_AFTER_MS = 3e5;
  let lastInputAt = Date.now();
  let lastCountAt = Date.now();
  function tabAway() {
    return !!document.hidden || Date.now() - lastInputAt >= COUNT_IDLE_AFTER_MS;
  }
  function countTick() {
    if (!tabAway()) {
      pollCount();
    }
  }
  function countOnReturn() {
    if (Date.now() - lastCountAt > COUNT_EVERY_MS) {
      pollCount();
    }
  }
  ["pointerdown", "keydown", "wheel", "touchstart"].forEach(
    function(name) {
      document.addEventListener(
        name,
        function() {
          const wasAway = tabAway();
          lastInputAt = Date.now();
          if (wasAway && !document.hidden) {
            countOnReturn();
          }
        },
        { passive: true }
      );
    }
  );
  document.addEventListener("visibilitychange", function() {
    if (!document.hidden) {
      lastInputAt = Date.now();
      countOnReturn();
    }
  });
  const COUNT_VISIT_MS = 6e4;
  let writtenTimer = 0;
  document.addEventListener("mankai-app:written", function() {
    window.clearTimeout(writtenTimer);
    writtenTimer = window.setTimeout(pollCount, 600);
  });
  document.addEventListener("mankai-app:visit", function() {
    if (!phone && S.open) {
      closeDeck();
    }
    if (Date.now() - lastCountAt > COUNT_VISIT_MS) {
      pollCount();
    }
  });
  function pollCount() {
    lastCountAt = Date.now();
    request({
      action: "mankai_minibrain_get_count",
      surface: cfg.surface === "phone" || phone ? "phone" : "desk"
    }).then(takeCount, function() {
    });
  }
  document.addEventListener("click", function(e) {
    const opener = e.target.closest ? e.target.closest("[data-minibrain-open]") : null;
    if (opener && overlay) {
      openDeck(opener);
    } else if (overlay && e.target.closest && e.target.closest("[data-minibrain-close]")) {
      closeDeck();
    }
  });
  if (mount) {
    buildUi();
    if (phone) {
      scan(false);
    }
  }
  if (document.querySelector("[data-minibrain-badge]") || document.getElementById("cp-minibrain-trigger")) {
    const printed = typeof cfg.initialCount === "number" || typeof cfg.initialCount === "string" && /^\d+$/.test(cfg.initialCount);
    if (printed) {
      takeCount({ count: Number(cfg.initialCount) });
    } else {
      pollCount();
    }
    window.setInterval(countTick, COUNT_EVERY_MS);
  }
})();
