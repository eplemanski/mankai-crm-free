(function() {
  const C = window.MANKAI_BF;
  if (!C || !C.contractAtCheckout) {
    return;
  }
  const I18N = C.i18n || {};
  let shown = "";
  let loaded = false;
  let seq = 0;
  const byId = (id) => document.getElementById(id);
  const value = (id) => (byId(id) || {}).value || "";
  const esc = (s) => {
    const d = document.createElement("div");
    d.textContent = String(s);
    return d.innerHTML.replace(/"/g, "&quot;").replace(/'/g, "&#39;");
  };
  const changed = () => document.dispatchEvent(new CustomEvent("cp-bf-contract-ready"));
  function request() {
    const fd = new FormData();
    fd.append("action", "mankai_bf_contract_preview");
    fd.append("nonce", C.nonce);
    fd.append("mode", C.mode || "");
    fd.append("form_id", C.formId || "");
    fd.append("session_type_key", C.sessionTypeKey || "");
    fd.append("form_post_id", C.formPostId || 0);
    ["fname", "lname", "email", "phone"].forEach(
      (k) => fd.append("client_" + k, value("cp-bf-" + k))
    );
    fd.append("_cp_bf_book_date", value("cp-bf-book-date"));
    fd.append("_cp_bf_book_time", value("cp-bf-book-time"));
    fd.append("appt_date", value("cp-bf-appt-date"));
    fd.append("appt_slot", value("cp-bf-appt-slot"));
    fd.append(
      "booking_addons",
      value("cp-bf-booking-addons-json") || "[]"
    );
    return fd;
  }
  function post(fd, retried) {
    return fetch(C.ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then((r) => r.json()).then((resp) => {
      const d = resp && resp.data;
      if (!retried && d && d.code === "cp_bf_nonce" && d.nonce) {
        C.nonce = d.nonce;
        fd.set("nonce", d.nonce);
        return post(fd, true);
      }
      return resp;
    });
  }
  function failed(el) {
    el.innerHTML = "<p>" + esc(
      I18N.contractFailed || "We couldn\u2019t load the agreement. Please try again."
    ) + "</p>";
    const again = document.createElement("button");
    again.type = "button";
    again.className = "cp-bf-btn cp-bf-btn--primary";
    again.textContent = I18N.tryAgain || "Try again";
    again.addEventListener("click", fill);
    el.appendChild(again);
  }
  function fill() {
    const el = byId("cp-bf-contract-text");
    if (!el) {
      return;
    }
    const mine = ++seq;
    shown = "";
    loaded = false;
    el.setAttribute("aria-busy", "true");
    el.innerHTML = "<p>" + esc(I18N.contractLoading || "Loading the agreement\u2026") + "</p>";
    changed();
    post(request(), false).then((resp) => {
      if (mine !== seq) {
        return;
      }
      el.removeAttribute("aria-busy");
      if (!resp || !resp.success || !resp.data) {
        failed(el);
        return;
      }
      const d = resp.data;
      const html = String(d.html || "");
      const opening = html.replace(/<[^>]+>/g, " ").slice(0, 240);
      const heading = d.title && opening.indexOf(d.title) === -1 ? '<h4 class="cp-bf-contract-title">' + esc(d.title) + "</h4>" : "";
      el.innerHTML = heading + html;
      shown = String(d.shown || "");
      loaded = true;
      changed();
    }).catch(() => {
      if (mine === seq) {
        el.removeAttribute("aria-busy");
        failed(el);
      }
    });
  }
  window.mankaiBfContract = {
    fill,
    ready: () => loaded,
    // The signature, the "I agree" tick and the fingerprint of the text they were given.
    appendTo(fd) {
      fd.append("signature", value("cp-bf-signature"));
      fd.append(
        "contract_agree",
        (byId("cp-bf-agree") || {}).checked ? "1" : ""
      );
      fd.append("contract_shown", shown);
    }
  };
})();
