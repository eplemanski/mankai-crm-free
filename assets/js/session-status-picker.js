(function() {
  if (window.mankaiSessionStatusPickerLoaded) {
    return;
  }
  window.mankaiSessionStatusPickerLoaded = true;
  function toast(variant, title, message) {
    if (window.mankaiPortalToast && window.mankaiPortalToast.show) {
      window.mankaiPortalToast.show({
        variant,
        title,
        message: message || ""
      });
    }
  }
  function word(key, fallback) {
    const words = window.mankaiSessionStatusWords || {};
    return words[key] || fallback;
  }
  function ajaxUrl() {
    const boot = window.mankaiWorkspaceBoot || {};
    return boot.ajaxUrl || window.ajaxurl || "";
  }
  function pillClass(root, status) {
    const opt = root.querySelector(
      '.cp-sv-status-picker__opt[data-status="' + status + '"]'
    );
    const pill = opt ? opt.querySelector(".cp-admin-status") : null;
    return pill ? pill.className : "cp-admin-status";
  }
  function show(root, status, label) {
    const cls = pillClass(root, status);
    root.setAttribute("data-status", status);
    const pill = root.querySelector(
      ".cp-sv-status-picker__current .cp-admin-status"
    );
    if (pill) {
      pill.className = cls;
      pill.textContent = label;
    }
    root.querySelectorAll(".cp-sv-status-picker__opt").forEach(
      function(opt) {
        opt.setAttribute(
          "aria-selected",
          opt.getAttribute("data-status") === status ? "true" : "false"
        );
      }
    );
    const wrap = document.querySelector(
      ".cp-sv-wrap[data-cp-session-status]"
    );
    if (wrap) {
      wrap.setAttribute("data-cp-session-status", status);
      wrap.setAttribute("data-cp-session-status-label", label);
    }
    const head = document.getElementById("cp-sv-chrome-status");
    if (head) {
      head.className = cls;
      head.textContent = label;
      head.removeAttribute("hidden");
    }
  }
  function send(root, status, confirmed) {
    const body = new FormData();
    body.append("action", "mankai_portal_session_quick_status");
    body.append("session_id", root.getAttribute("data-session-id"));
    body.append("status", status);
    body.append("nonce", root.getAttribute("data-nonce"));
    if (confirmed) {
      body.append("confirmed", "1");
    }
    root.setAttribute("data-busy", "1");
    return fetch(ajaxUrl(), {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).catch(function() {
      return null;
    }).then(function(json) {
      root.removeAttribute("data-busy");
      const data = json && json.data ? json.data : {};
      if (json && json.success && data.confirm) {
        return ask(root, status, data.confirm);
      }
      if (!json || !json.success || !data.status) {
        toast(
          "error",
          word("failed", "Could not update status"),
          data.message
        );
        return null;
      }
      show(root, data.status, data.label);
      toast(
        "success",
        word("updated", "Status updated"),
        data.label
      );
      return null;
    });
  }
  function ask(root, status, words) {
    const dialog = window.mankaiPortalDialog;
    if (!dialog || !dialog.confirm) {
      toast("error", word("failed", "Could not update status"), "");
      return null;
    }
    return dialog.confirm({
      title: words.title,
      message: words.message,
      confirmLabel: words.ok,
      cancelLabel: words.cancel,
      danger: !!words.danger
    }).then(function(ok) {
      return ok ? send(root, status, true) : null;
    });
  }
  document.addEventListener("click", function(e) {
    const btn = e.target.closest(
      "[data-cp-session-status-picker] .cp-sv-status-picker__opt"
    );
    if (!btn) {
      return;
    }
    e.preventDefault();
    const root = btn.closest("[data-cp-session-status-picker]");
    const status = btn.getAttribute("data-status") || "";
    if (!root || root.getAttribute("data-busy") === "1") {
      return;
    }
    const details = root.querySelector("details");
    if (details) {
      details.open = false;
    }
    if (!status || !root.getAttribute("data-session-id") || !root.getAttribute("data-nonce") || root.getAttribute("data-status") === status) {
      return;
    }
    send(root, status, false);
  });
})();
