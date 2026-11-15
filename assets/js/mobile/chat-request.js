(function() {
  "use strict";
  if (window.mankaiMobileChatRequestStarted) {
    return;
  }
  window.mankaiMobileChatRequestStarted = true;
  const cfg = window.mankaiMobileChatRequest || {};
  const text = cfg.strings || {};
  const sheet = document.getElementById(String(cfg.sheetId || ""));
  if (!sheet) {
    return;
  }
  function part(name) {
    return sheet.querySelector("[data-cp-chat-" + name + "]");
  }
  const ui = {
    who: part("who"),
    initial: part("initial"),
    name: part("name"),
    summary: part("summary"),
    clock: part("clock"),
    time: part("time"),
    fill: part("fill"),
    said: part("said"),
    error: part("error"),
    answers: part("answers"),
    after: part("after"),
    open: part("open")
  };
  const done = /* @__PURE__ */ new Set();
  let shown = null;
  let ticker = null;
  function api() {
    return window.mankaiGchatStaffApi || null;
  }
  function openSheet() {
    if (sheet.hidden && window.mankaiAdminPortalSheet) {
      window.mankaiAdminPortalSheet.open(sheet.id);
    }
  }
  function closeSheet() {
    if (!sheet.hidden && window.mankaiAdminPortalSheet) {
      window.mankaiAdminPortalSheet.close(sheet.id);
    }
  }
  function secondsText(seconds) {
    if (seconds === 1) {
      return text.secondsOne || "";
    }
    return String(text.secondsMany || "").replace(
      /%(?:\d+\$)?d/,
      String(seconds)
    );
  }
  function stopClock() {
    if (ticker) {
      window.clearInterval(ticker);
      ticker = null;
    }
  }
  function setBusy(busy) {
    ui.answers.querySelectorAll("button").forEach(function(btn) {
      btn.disabled = busy;
    });
  }
  function dropOpenLink() {
    const link = ui.after.querySelector("a.cpm-action-primary");
    if (link) {
      link.remove();
    }
  }
  function paint() {
    if (!shown || shown.phase === "over") {
      stopClock();
      return;
    }
    const left = Math.max(
      0,
      Math.ceil((shown.endsAt - Date.now()) / 1e3)
    );
    ui.time.textContent = secondsText(left);
    ui.fill.style.width = Math.min(100, left / (shown.total || 1) * 100) + "%";
    if (left <= 0 && shown.phase === "waiting") {
      showOver("ended", null);
    }
  }
  function startClock() {
    paint();
    if (!ticker) {
      ticker = window.setInterval(paint, 1e3);
    }
  }
  function showWaiting(row) {
    if (!shown || shown.id !== row.id) {
      shown = {
        id: String(row.id),
        phase: "waiting",
        endsAt: 0,
        total: 0
      };
      const name = String(row.name || text.visitor || "");
      ui.initial.textContent = name.charAt(0).toUpperCase();
      ui.name.textContent = name;
      ui.summary.textContent = String(row.summary || "");
      ui.summary.hidden = !row.summary;
      ui.who.hidden = false;
      ui.clock.hidden = false;
      ui.said.hidden = true;
      ui.error.hidden = true;
      ui.answers.hidden = false;
      ui.after.hidden = true;
      dropOpenLink();
      setBusy(false);
    }
    const left = parseInt(row.seconds_left, 10) || 0;
    shown.endsAt = Date.now() + left * 1e3;
    shown.total = Math.max(shown.total, left, 1);
    startClock();
    openSheet();
  }
  function showOver(state, row) {
    if (shown) {
      done.add(shown.id);
      shown.phase = "over";
    } else {
      shown = { id: "", phase: "over", endsAt: 0, total: 0 };
    }
    stopClock();
    const words = { taken: text.taken, yours: text.yours };
    ui.said.textContent = words[state] || text.ended || "";
    ui.said.hidden = false;
    ui.who.hidden = !ui.name.textContent;
    ui.clock.hidden = true;
    ui.error.hidden = true;
    ui.answers.hidden = true;
    ui.after.hidden = false;
    dropOpenLink();
    const target = state === "yours" && row && api() ? api().destination(row) : "";
    if (target && ui.open && ui.open.content) {
      const link = ui.open.content.firstElementChild.cloneNode(true);
      link.setAttribute("href", target);
      ui.after.appendChild(link);
    }
    openSheet();
  }
  function failed() {
    if (!shown || shown.phase !== "busy") {
      return;
    }
    shown.phase = "waiting";
    setBusy(false);
    ui.error.textContent = text.error || "";
    ui.error.hidden = false;
  }
  function answer(action) {
    const calls = api();
    if (!shown || shown.phase !== "waiting" || !calls) {
      return;
    }
    const id = shown.id;
    shown.phase = "busy";
    setBusy(true);
    ui.error.hidden = true;
    calls.send(id, action).then(function(result) {
      if (!shown || shown.id !== id) {
        return;
      }
      if (result.ok && action === "accept") {
        if (!result.target) {
          showOver("ended", null);
          return;
        }
        done.add(id);
        stopClock();
        ui.clock.hidden = true;
        ui.answers.hidden = true;
        ui.said.textContent = text.opening || "";
        ui.said.hidden = false;
        window.location.assign(result.target);
        return;
      }
      if (result.ok) {
        done.add(id);
        shown = null;
        stopClock();
        closeSheet();
        return;
      }
      if (result.code === "taken") {
        showOver("taken", null);
        return;
      }
      if (result.code === "gone") {
        showOver("ended", null);
        return;
      }
      failed();
    }, failed);
  }
  function lookGone(id) {
    const calls = api();
    if (!calls) {
      showOver("ended", null);
      return;
    }
    shown.phase = "busy";
    calls.look(id).then(
      function(result) {
        if (!shown || shown.id !== id) {
          return;
        }
        const row = result.request;
        shown.phase = "waiting";
        if (result.ok && row && row.state === "waiting") {
          showWaiting(row);
          return;
        }
        showOver(row ? row.state : "ended", row);
      },
      function() {
        if (shown && shown.id === id) {
          shown.phase = "waiting";
        }
      }
    );
  }
  function sync(rows) {
    if (shown && shown.phase === "busy") {
      return;
    }
    const list = (Array.isArray(rows) ? rows : []).filter(
      function(row) {
        return row && row.id && !done.has(String(row.id));
      }
    );
    if (shown && shown.phase === "waiting") {
      const same = list.find(function(row) {
        return String(row.id) === shown.id;
      });
      if (same) {
        showWaiting(same);
      } else {
        lookGone(shown.id);
      }
      return;
    }
    if (list.length) {
      showWaiting(list[0]);
    }
  }
  function fromLink() {
    const params = new URLSearchParams(window.location.search);
    const id = params.get("gchat_request");
    if (!id) {
      return;
    }
    const accept = params.get("gchat_answer") === "accept" ? String(params.get("gchat_key") || "") : "";
    params.delete("gchat_request");
    params.delete("gchat_answer");
    params.delete("gchat_key");
    const query = params.toString();
    window.history.replaceState(
      window.history.state,
      "",
      window.location.pathname + (query ? "?" + query : "") + window.location.hash
    );
    openFromLink(id, accept);
  }
  function openFromLink(id, accept) {
    const calls = api();
    if (!calls) {
      return;
    }
    calls.look(id, accept).then(function(result) {
      const row = result.request;
      if (!result.ok || !row) {
        return;
      }
      if (row.state !== "waiting") {
        if (shown && shown.phase !== "over") {
          return;
        }
        ui.name.textContent = "";
        shown = {
          id: String(id),
          phase: "over",
          endsAt: 0,
          total: 0
        };
        showOver(row.state, row);
        return;
      }
      showWaiting(row);
      if (result.linkOk) {
        answer("accept");
      }
    });
  }
  sheet.addEventListener("click", function(event) {
    const btn = event.target.closest("[data-cp-chat-answer]");
    if (btn && !btn.disabled) {
      answer(btn.getAttribute("data-cp-chat-answer"));
    }
  });
  new window.MutationObserver(function() {
    if (sheet.hidden && shown && shown.phase !== "busy") {
      done.add(shown.id);
      shown = null;
      stopClock();
    }
  }).observe(sheet, { attributes: true, attributeFilter: ["hidden"] });
  window.mankaiGchatRequestView = { sync };
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", fromLink);
  } else {
    fromLink();
  }
})();
