(function() {
  const cfg = window.mankaiPrivateStorageMove || {};
  const panel = document.querySelector(".cp-pm-move");
  if (!panel || !cfg.url || panel.getAttribute("data-pm-ready")) {
    return;
  }
  panel.setAttribute("data-pm-ready", "1");
  let busy = false;
  function send(op) {
    const body = new URLSearchParams();
    body.append("action", "mankai_private_media_move");
    body.append("nonce", cfg.nonce || "");
    body.append("op", op);
    return fetch(cfg.url, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"
      },
      body: body.toString()
    }).then(function(r) {
      return r.json();
    });
  }
  function show(data) {
    if (data && data.success && data.data) {
      panel.innerHTML = data.data.html || "";
      panel.setAttribute("data-active", data.data.active ? "1" : "0");
      return !!data.data.active;
    }
    return false;
  }
  function offer(data) {
    const c = data && data.success && data.data ? data.data.confirm : null;
    if (!c || !window.mankaiPortalDialog || !window.mankaiPortalDialog.confirm) {
      return;
    }
    window.mankaiPortalDialog.confirm({
      title: c.title,
      message: c.message,
      confirmLabel: c.ok,
      cancelLabel: c.cancel
    }).then(function(yes) {
      if (yes && !busy) {
        run("start_anyway");
      }
    });
  }
  function fail() {
    busy = false;
    const note = document.createElement("span");
    note.className = "cp-syshealth-detail-note";
    note.textContent = cfg.error || "";
    panel.appendChild(note);
  }
  function run(op) {
    busy = true;
    send(op).then(function(data) {
      if (show(data)) {
        window.setTimeout(function() {
          run("step");
        }, 500);
        return;
      }
      busy = false;
      offer(data);
    }).catch(fail);
  }
  panel.addEventListener("click", function(event) {
    const btn = event.target.closest("[data-pm-move]");
    if (!btn || busy) {
      return;
    }
    btn.disabled = true;
    run(btn.getAttribute("data-pm-move"));
  });
  if ("1" === panel.getAttribute("data-active")) {
    run("step");
  }
})();
