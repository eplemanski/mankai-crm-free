(function() {
  const form = document.getElementById("cp-contact-form");
  const D = window.mankaiContactForm;
  if (!form || !D) {
    return;
  }
  const errEl = document.getElementById("cp-cf-error");
  const successEl = document.getElementById("cp-cf-success");
  const btn = document.getElementById("cp-cf-submit");
  const draftKey = "mk_form_draft:v1:contact:" + D.draftScope;
  let draftOff = false;
  let draftTimer = null;
  function draftStore() {
    try {
      return window.localStorage || null;
    } catch {
      return null;
    }
  }
  function draftFields() {
    const out = [];
    const els = form.querySelectorAll("input,textarea,select");
    for (let i = 0; els.length > i; i++) {
      const nm = els[i].getAttribute("name") || "";
      if (nm.indexOf("fields[") === 0) {
        out.push(els[i]);
      }
    }
    return out;
  }
  function saveDraft() {
    if (draftOff) {
      return;
    }
    const st = draftStore();
    if (!st) {
      return;
    }
    const vals = {};
    let any = false;
    const els = draftFields();
    for (let i = 0; els.length > i; i++) {
      if (els[i].value) {
        vals[els[i].name] = els[i].value;
        any = true;
      }
    }
    try {
      if (any) {
        st.setItem(
          draftKey,
          JSON.stringify({
            v: 1,
            savedAt: Date.now(),
            expiresAt: Date.now() + 6048e5,
            fields: vals
          })
        );
      } else {
        st.removeItem(draftKey);
      }
    } catch {
    }
  }
  function clearDraft() {
    draftOff = true;
    const st = draftStore();
    if (st) {
      try {
        st.removeItem(draftKey);
      } catch {
      }
    }
  }
  function queueSave() {
    if (draftTimer) {
      clearTimeout(draftTimer);
    }
    draftTimer = setTimeout(saveDraft, 500);
  }
  (function restoreDraft() {
    const st = draftStore();
    if (!st) {
      return;
    }
    let raw = null;
    try {
      raw = st.getItem(draftKey);
    } catch {
      raw = null;
    }
    if (!raw) {
      return;
    }
    let d = null;
    try {
      d = JSON.parse(raw);
    } catch {
      d = null;
    }
    if (!d) {
      return;
    }
    if (!(d.expiresAt > Date.now())) {
      try {
        st.removeItem(draftKey);
      } catch {
      }
      return;
    }
    const els = draftFields();
    let restored = false;
    for (let i = 0; els.length > i; i++) {
      const v = d.fields ? d.fields[els[i].name] : "";
      if (v) {
        if (!els[i].value) {
          els[i].value = v;
          restored = true;
        }
      }
    }
    if (!restored) {
      return;
    }
    const note = document.createElement("div");
    note.setAttribute("role", "status");
    note.className = "cp-cf-draft-note";
    note.style.cssText = "display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px 12px;margin:0 0 12px;padding:10px 14px;border:1px solid rgba(0,0,0,.12);border-radius:var(--cp-cf-radius,8px);font-size:14px;line-height:1.4;";
    const txt = document.createElement("span");
    txt.textContent = D.i18n.restored;
    const reset = document.createElement("button");
    reset.type = "button";
    reset.className = "cp-cf-draft-reset";
    reset.textContent = D.i18n.startOver;
    reset.onclick = function() {
      clearDraft();
      draftOff = false;
      form.reset();
      if (note.parentNode) {
        note.parentNode.removeChild(note);
      }
    };
    note.appendChild(txt);
    note.appendChild(reset);
    form.parentNode.insertBefore(note, form);
  })();
  form.addEventListener("input", queueSave);
  form.addEventListener("change", queueSave);
  function parseReply(text) {
    const t = String(text || "").replace(/^\s+|\s+$/g, "");
    let j = null;
    try {
      j = JSON.parse(t);
    } catch {
      const p = t.indexOf('{"success":');
      if (p > 0) {
        try {
          j = JSON.parse(t.slice(p));
        } catch {
          j = null;
        }
      }
    }
    if (!j) {
      return null;
    }
    if (typeof j !== "object") {
      return null;
    }
    return j;
  }
  function send(fd, retried) {
    return fetch(D.ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(
      function(r) {
        return r.text();
      },
      function() {
        return null;
      }
    ).then(function(text) {
      if (text === null) {
        return { success: false, network: true };
      }
      const res = parseReply(text);
      if (!res) {
        return { success: false, bad: true };
      }
      const code = res.data ? res.data.code : "";
      if (code === "cp_cf_nonce") {
        if (!retried) {
          if (res.data.nonce) {
            fd.set("nonce", res.data.nonce);
            const hid = form.querySelector(
              'input[name="nonce"]'
            );
            if (hid) {
              hid.value = res.data.nonce;
            }
            return send(fd, true);
          }
        }
      }
      return res;
    });
  }
  form.addEventListener("submit", function(e) {
    e.preventDefault();
    errEl.style.display = "none";
    const req = form.querySelectorAll("[required]");
    for (let i = 0; req.length > i; i++) {
      if (!req[i].value.trim()) {
        errEl.textContent = D.i18n.required || "Please fill in all required fields.";
        errEl.style.display = "block";
        req[i].focus();
        return;
      }
    }
    saveDraft();
    btn.disabled = true;
    btn.textContent = D.i18n.sending || "Sending...";
    const fd = new FormData(form);
    send(fd, false).then(function(res) {
      if (res.network) {
        res.data = { message: D.i18n.network };
      }
      if (res.bad) {
        res.data = { message: D.i18n.badReply };
      }
      if (res.success) {
        clearDraft();
        form.style.display = "none";
        errEl.style.display = "none";
        successEl.style.display = "block";
        const cid = res.data && res.data.conversation_id || 0;
        if (cid) {
          if (typeof window.mankaiConvWidgetOpen === "function") {
            window.mankaiConvWidgetOpen();
          } else {
            window.mankaiConvWidgetPendingOpen = true;
            window.dispatchEvent(
              new Event("cp-conv-widget-open")
            );
          }
        }
      } else {
        const msg = res.data && res.data.message || "";
        errEl.textContent = msg ? msg : "Something went wrong. Please try again.";
        errEl.style.display = "block";
        btn.disabled = false;
        btn.textContent = D.buttonText;
      }
    }).catch(function() {
      errEl.textContent = D.i18n.failed;
      errEl.style.display = "block";
      btn.disabled = false;
      btn.textContent = D.buttonText;
    });
  });
})();
