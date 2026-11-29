(function() {
  if (window.mankaiQuotePortalBound) {
    return;
  }
  window.mankaiQuotePortalBound = true;
  const data = window.mankaiQuotePortal || {};
  const i18n = data.i18n || {};
  const page = document.querySelector(
    ".cp-quote-view-page[data-cp-quote-id]"
  );
  if (!page || !data.ajaxUrl) {
    return;
  }
  const quoteId = page.getAttribute("data-cp-quote-id");
  const quoteVersion = page.getAttribute("data-cpq-version") || "";
  const byId = (id) => document.getElementById(id);
  function post(action, fields) {
    const body = new FormData();
    body.append("action", action);
    body.append("_ajax_nonce", data.nonce || "");
    body.append("quote_id", quoteId);
    Object.keys(fields || {}).forEach((key) => {
      const value = fields[key];
      if (Array.isArray(value)) {
        value.forEach((item) => body.append(key + "[]", item));
      } else {
        body.append(key, value);
      }
    });
    return fetch(data.ajaxUrl, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then((response) => response.json());
  }
  function reasonOf(reply, fallback) {
    const detail = reply && reply.data;
    if (typeof detail === "string" && detail) {
      return detail;
    }
    return detail && detail.message || fallback || "";
  }
  const options = Array.prototype.slice.call(
    page.querySelectorAll("input[data-cpq-option]:not(:disabled)")
  );
  const totals = page.querySelector("[data-cpq-totals]");
  const status = page.querySelector("[data-cpq-options-status]");
  const group = page.querySelector(".cpq-options__list");
  const approve = byId("cpq-approve");
  let choosing = false;
  function setChoosing(busy) {
    choosing = busy;
    if (group) {
      group.setAttribute("aria-busy", busy ? "true" : "false");
    }
    [approve, byId("cpq-confirm-yes")].forEach((button) => {
      if (button) {
        button.disabled = busy;
      }
    });
  }
  function sayChoice(text) {
    if (status) {
      status.textContent = text || "";
    }
  }
  options.forEach((box) => {
    box.addEventListener("click", (event) => {
      if (choosing) {
        event.preventDefault();
      }
    });
    box.addEventListener("change", () => {
      const picked = options.filter((item) => item.checked).map((item) => item.value);
      setChoosing(true);
      sayChoice(i18n.updating);
      post("mankai_quote_portal_choose", { choices: picked }).then((reply) => {
        if (!reply || !reply.success) {
          box.checked = !box.checked;
          sayChoice(reasonOf(reply, i18n.chooseFailed));
          return;
        }
        if (totals && reply.data && "string" === typeof reply.data.totals_html) {
          totals.innerHTML = reply.data.totals_html;
        }
        const sheetPage = window.mankaiPortalSheetPage;
        if (sheetPage && reply.data) {
          sheetPage.setSheet(reply.data.sheet_html);
          sheetPage.setBar(reply.data.total_text);
        }
        sayChoice(
          (i18n.updated || "").replace(
            "%s",
            reply.data && reply.data.total_text || ""
          )
        );
      }).catch(() => {
        box.checked = !box.checked;
        sayChoice(i18n.chooseFailed);
      }).finally(() => setChoosing(false));
    });
  });
  const msg = byId("cpq-msg");
  const buttons = byId("cpq-action-buttons");
  if (!msg || !buttons) {
    return;
  }
  const panels = {
    confirm: byId("cpq-confirm-box"),
    changes: byId("cpq-changes-box"),
    decline: byId("cpq-decline-box")
  };
  const firstField = {
    confirm: "cpq-confirm-title",
    changes: "cpq-changes-msg",
    decline: "cpq-decline-msg"
  };
  const toggles = {
    confirm: "cpq-approve",
    changes: "cpq-changes-toggle",
    decline: "cpq-decline-toggle"
  };
  let opened = "";
  function say(text, tone) {
    msg.textContent = text || "";
    msg.classList.toggle(
      "cp-quote-view-msg--success",
      "success" === tone
    );
    msg.classList.toggle("cp-quote-view-msg--danger", "danger" === tone);
  }
  function show(name, quiet) {
    if (name !== opened && !quiet) {
      say("", "");
      const note = byId("cpq-changes-msg");
      if (note) {
        note.removeAttribute("aria-invalid");
      }
    }
    Object.keys(panels).forEach((key) => {
      if (panels[key]) {
        panels[key].classList.toggle("is-visible", key === name);
      }
      const toggle = byId(toggles[key]);
      if (toggle) {
        toggle.setAttribute("aria-expanded", String(key === name));
      }
    });
    buttons.classList.toggle("is-hidden", "" !== name);
    const target = byId(
      "" !== name ? firstField[name] : toggles[opened]
    );
    opened = name;
    if (target && !quiet) {
      target.focus();
    }
  }
  function onClick(id, handler) {
    const el = byId(id);
    if (el) {
      el.addEventListener("click", handler);
    }
  }
  function answer(button, action, fields, words, wait) {
    setChoosing(true);
    button.disabled = true;
    button.textContent = words.busy || "";
    post(action, fields).then((reply) => {
      if (reply && reply.success) {
        say(words.done, "success");
        show("", true);
        buttons.classList.add("is-hidden");
        const to = reply.data && reply.data.redirect;
        window.setTimeout(() => {
          if (to) {
            window.location.href = to;
          } else {
            window.location.reload();
          }
        }, wait);
        return;
      }
      say(reasonOf(reply, words.failed), "danger");
      setChoosing(false);
      button.disabled = false;
      button.textContent = words.idle || "";
    }).catch(() => {
      setChoosing(false);
      button.disabled = false;
      button.textContent = words.idle || "";
      show("");
      say(i18n.genericError, "danger");
    });
  }
  onClick("cpq-approve", () => show("confirm"));
  onClick("cpq-confirm-cancel", () => show(""));
  onClick("cpq-changes-toggle", () => show("changes"));
  onClick("cpq-changes-cancel", () => show(""));
  onClick("cpq-decline-toggle", () => show("decline"));
  onClick("cpq-decline-cancel", () => show(""));
  onClick("cpq-confirm-yes", (event) => {
    if (choosing) {
      return;
    }
    answer(
      event.currentTarget,
      "mankai_quote_portal_approve",
      options.length ? {
        version: quoteVersion,
        choices_sent: "1",
        choices: options.filter((item) => item.checked).map((item) => item.value)
      } : { version: quoteVersion },
      {
        busy: i18n.accepting,
        done: i18n.accepted,
        failed: i18n.acceptFailed,
        idle: i18n.yesAccept
      },
      1e3
    );
  });
  onClick("cpq-changes-submit", (event) => {
    const note = byId("cpq-changes-msg");
    const optional = panels.changes && panels.changes.hasAttribute("data-cpq-note-optional");
    let text = note ? note.value.trim() : "";
    if (!text && optional) {
      text = i18n.updateNote || "";
    }
    if (!text) {
      say(i18n.describe, "danger");
      if (note) {
        note.setAttribute("aria-invalid", "true");
        note.focus();
      }
      return;
    }
    if (note) {
      note.removeAttribute("aria-invalid");
    }
    say("", "");
    answer(
      event.currentTarget,
      "mankai_quote_portal_request_changes",
      { message: text },
      {
        busy: i18n.submitting,
        done: i18n.requestSent,
        failed: i18n.requestFailed,
        idle: i18n.submitRequest
      },
      1500
    );
  });
  onClick("cpq-decline-submit", (event) => {
    const note = byId("cpq-decline-msg");
    answer(
      event.currentTarget,
      "mankai_quote_portal_decline",
      { message: note ? note.value.trim() : "" },
      {
        busy: i18n.submitting,
        done: i18n.declined,
        failed: i18n.declineFailed,
        idle: i18n.yesDecline
      },
      1200
    );
  });
})();
