(function() {
  const f = document.getElementById("cp-qf-form");
  if (!f) {
    return;
  }
  const steps = Array.prototype.slice.call(
    f.querySelectorAll("[data-qf-step]")
  );
  const total = steps.length;
  let idx = 0;
  const back = document.getElementById("cp-qf-back"), next = document.getElementById("cp-qf-next");
  const btn = document.getElementById("cp-qf-submit"), err = document.getElementById("cp-qf-error"), ok = document.getElementById("cp-qf-success");
  const progress = document.getElementById("cp-qf-progress");
  const uploads = Array.prototype.slice.call(
    f.querySelectorAll("[data-mk-upload]")
  );
  const DRAFT_PREFIX = "mk_form_draft:v1:";
  const DRAFT_TTL = 6048e5;
  const DRAFT_SKIP = {
    nonce: 1,
    action: 1,
    post_id: 1,
    cp_questionnaire_token: 1
  };
  const draftKey = DRAFT_PREFIX + "questionnaire:" + (f.getAttribute("data-post-id") || "0") + ":" + (f.getAttribute("data-draft-owner") || "guest");
  let draftStore = null;
  let draftOn = false;
  let draftDone = false;
  let draftTimer = null;
  let draftNotice = null;
  function upMount() {
    if (!window.mankaiFileUpload) {
      return;
    }
    uploads.forEach(function(u) {
      window.mankaiFileUpload.mount(u, {
        ajaxUrl: f.dataset.ajaxUrl,
        getNonce() {
          return f.getAttribute("data-upload-nonce") || "";
        },
        setNonce(n) {
          f.setAttribute("data-upload-nonce", n);
        },
        context: {
          context: "questionnaire",
          post_id: f.dataset.postId || "",
          cp_questionnaire_token: f.dataset.token || ""
        },
        onChange() {
          if (draftOn) {
            draftQueue();
          }
        }
      });
    });
  }
  function upCollect() {
    const out = {};
    if (!window.mankaiFileUpload) {
      return out;
    }
    uploads.forEach(function(u) {
      const list = window.mankaiFileUpload.items(u);
      if (list.length) {
        out[u.getAttribute("data-field")] = list;
      }
    });
    return out;
  }
  function upAny(m) {
    if (!m) {
      return false;
    }
    for (const k in m) {
      if (Object.prototype.hasOwnProperty.call(m, k)) {
        if (m[k]) {
          if (m[k].length) {
            return true;
          }
        }
      }
    }
    return false;
  }
  function upRestore(m) {
    if (!m) {
      return;
    }
    if (!window.mankaiFileUpload) {
      return;
    }
    uploads.forEach(function(u) {
      const k = u.getAttribute("data-field");
      if (Object.prototype.hasOwnProperty.call(m, k)) {
        window.mankaiFileUpload.restore(u, m[k]);
      }
    });
  }
  function upClearAll() {
    if (!window.mankaiFileUpload) {
      return;
    }
    uploads.forEach(function(u) {
      window.mankaiFileUpload.clear(u);
    });
  }
  upMount();
  const ruled = Array.prototype.slice.call(f.querySelectorAll("[data-qf-conds]")).map(function(box) {
    let conds = null;
    try {
      conds = JSON.parse(box.getAttribute("data-qf-conds") || "");
    } catch {
      conds = null;
    }
    return { box, conds: conds || { rules: [] } };
  });
  function ruleAnswer(fid) {
    const out = [];
    f.querySelectorAll(
      '[name="' + fid + '"],[name="' + fid + '[]"]'
    ).forEach(function(el) {
      const t = String(el.type || "").toLowerCase();
      const pick = t !== "checkbox" && t !== "radio";
      if (!el.disabled && (pick || el.checked)) {
        out.push(String(el.value));
      }
    });
    return out;
  }
  function ruleMatch(r) {
    const got = ruleAnswer(r.field_id);
    const val = got.join(",");
    const exp = String(r.value === void 0 ? "" : r.value);
    switch (r.operator) {
      case "equals":
        return val === exp;
      case "not_equals":
        return val !== exp;
      case "contains":
        return val.toLowerCase().indexOf(exp.toLowerCase()) > -1;
      case "not_empty":
        return val.trim() !== "";
      case "empty":
        return val.trim() === "";
      case "gt":
        return (parseFloat(val) || 0) > (parseFloat(exp) || 0);
      case "lt":
        return (parseFloat(val) || 0) < (parseFloat(exp) || 0);
      case "in": {
        const list = exp.split(",").map(function(s) {
          return s.trim();
        });
        return got.some(function(v) {
          return list.indexOf(v) > -1;
        });
      }
      default:
        return true;
    }
  }
  function applyRules() {
    ruled.forEach(function(q) {
      const rules = Array.isArray(q.conds.rules) ? q.conds.rules : [];
      const res = rules.map(ruleMatch);
      const on = !rules.length || (q.conds.match_type === "any" ? res.indexOf(true) > -1 : res.indexOf(false) < 0);
      q.box.hidden = !on;
      q.box.querySelectorAll("input,textarea,select").forEach(function(el) {
        el.disabled = !on;
      });
    });
  }
  f.addEventListener("input", applyRules);
  f.addEventListener("change", applyRules);
  f.addEventListener("reset", function() {
    setTimeout(applyRules, 0);
  });
  applyRules();
  function invalidIn(step) {
    if (!step) {
      return null;
    }
    const nodes = step.querySelectorAll("input,textarea,select");
    for (let i = 0; i < nodes.length; i++) {
      const el = nodes[i];
      if (el.disabled || el.type === "hidden") {
        continue;
      }
      if (!el.checkValidity()) {
        return el;
      }
    }
    return null;
  }
  function paintNav() {
    if (!progress) {
      return;
    }
    const nodes = progress.querySelectorAll("[data-qf-goto]");
    for (let n = 0; n < nodes.length; n++) {
      const el = nodes[n];
      const item = el.closest(".cp-qf-steps__item") || el;
      item.classList.toggle("is-current", n === idx);
      item.classList.toggle("is-done", n < idx);
      if (n === idx) {
        el.setAttribute("aria-current", "step");
      } else {
        el.removeAttribute("aria-current");
      }
      el.disabled = n > idx;
    }
  }
  function show(i) {
    idx = Math.max(0, Math.min(total - 1, i));
    steps.forEach(function(s, n) {
      if (n === idx) {
        s.removeAttribute("hidden");
        s.setAttribute("aria-current", "step");
      } else {
        s.setAttribute("hidden", "");
        s.removeAttribute("aria-current");
      }
    });
    paintNav();
    if (back) {
      back.hidden = idx === 0;
    }
    const last = idx === total - 1;
    if (next) {
      next.hidden = last;
    }
    if (btn) {
      btn.hidden = !last;
    }
    if (err) {
      err.classList.remove("is-visible");
    }
    if (draftOn) {
      draftSaveNow();
    }
  }
  function goNext() {
    const bad = invalidIn(steps[idx]);
    if (bad) {
      if (bad.reportValidity) {
        bad.reportValidity();
      }
      return false;
    }
    if (idx < total - 1) {
      show(idx + 1);
      window.scrollTo(0, 0);
      return true;
    }
    return false;
  }
  if (total > 1) {
    if (back) {
      back.addEventListener("click", function() {
        show(idx - 1);
        window.scrollTo(0, 0);
      });
    }
    if (next) {
      next.addEventListener("click", function() {
        goNext();
      });
    }
    if (progress) {
      progress.addEventListener("click", function(e) {
        const t = e.target.closest("[data-qf-goto]");
        if (!t || t.disabled) {
          return;
        }
        const go = parseInt(t.getAttribute("data-qf-goto"), 10);
        if (!isNaN(go)) {
          if (go < idx) {
            show(go);
            window.scrollTo(0, 0);
          }
        }
      });
    }
    f.addEventListener("keydown", function(e) {
      if (e.key !== "Enter") {
        return;
      }
      if (e.target ? e.target.tagName === "TEXTAREA" : false) {
        return;
      }
      if (idx < total - 1) {
        e.preventDefault();
        goNext();
      }
    });
    show(0);
  }
  try {
    const probe = "mk_form_draft_probe";
    window.localStorage.setItem(probe, "1");
    window.localStorage.removeItem(probe);
    draftStore = window.localStorage;
  } catch {
    draftStore = null;
  }
  function draftOwn(o, k) {
    return Object.prototype.hasOwnProperty.call(o, k);
  }
  function draftSkip(el) {
    if (!el.name) {
      return true;
    }
    if (el.disabled) {
      return true;
    }
    if (draftOwn(DRAFT_SKIP, el.name)) {
      return true;
    }
    const t = String(el.type || "").toLowerCase();
    if (t === "file" || t === "password" || t === "hidden" || t === "submit" || t === "button" || t === "reset" || t === "image") {
      return true;
    }
    const tag = el.tagName;
    return tag === "BUTTON" || tag === "FIELDSET" || tag === "OUTPUT" || tag === "OBJECT";
  }
  function draftCollect() {
    const out = {};
    const els = f.elements;
    let i, j, el, t, arr;
    for (i = 0; i < els.length; i++) {
      el = els[i];
      if (draftSkip(el)) {
        continue;
      }
      t = String(el.type || "").toLowerCase();
      if (t === "checkbox") {
        if (!Array.isArray(out[el.name])) {
          out[el.name] = [];
        }
        if (el.checked) {
          out[el.name].push(el.value);
        }
      } else if (t === "radio") {
        if (!draftOwn(out, el.name)) {
          out[el.name] = "";
        }
        if (el.checked) {
          out[el.name] = el.value;
        }
      } else if (t === "select-multiple") {
        arr = [];
        for (j = 0; j < el.options.length; j++) {
          if (el.options[j].selected) {
            arr.push(el.options[j].value);
          }
        }
        out[el.name] = arr;
      } else {
        out[el.name] = el.value;
      }
    }
    return out;
  }
  function draftHasValue(fields) {
    for (const k in fields) {
      if (!draftOwn(fields, k)) {
        continue;
      }
      const v = fields[k];
      if (Array.isArray(v)) {
        if (v.length > 0) {
          return true;
        }
      } else if (v !== null && v !== void 0) {
        if (String(v).trim() !== "") {
          return true;
        }
      }
    }
    return false;
  }
  function draftClear() {
    if (!draftStore) {
      return;
    }
    try {
      draftStore.removeItem(draftKey);
    } catch {
    }
  }
  function draftSaveNow() {
    if (draftTimer) {
      clearTimeout(draftTimer);
      draftTimer = null;
    }
    if (!draftStore) {
      return false;
    }
    if (draftDone) {
      return false;
    }
    const fields = draftCollect(), ups = upCollect();
    if (!draftHasValue(fields)) {
      if (!upAny(ups)) {
        draftClear();
        return false;
      }
    }
    const now = Date.now();
    try {
      draftStore.setItem(
        draftKey,
        JSON.stringify({
          v: 1,
          savedAt: now,
          expiresAt: now + DRAFT_TTL,
          step: idx,
          fields,
          uploads: ups
        })
      );
      return true;
    } catch {
      return false;
    }
  }
  function draftQueue() {
    if (!draftOn) {
      return;
    }
    if (draftTimer) {
      clearTimeout(draftTimer);
    }
    draftTimer = setTimeout(draftSaveNow, 500);
  }
  function draftValid(d) {
    if (!d) {
      return false;
    }
    if (typeof d !== "object") {
      return false;
    }
    if (d.v !== 1) {
      return false;
    }
    if (typeof d.savedAt !== "number") {
      return false;
    }
    if (typeof d.expiresAt !== "number") {
      return false;
    }
    if (!d.fields) {
      return false;
    }
    if (typeof d.fields !== "object") {
      return false;
    }
    return !Array.isArray(d.fields);
  }
  function draftRead() {
    let raw = null, d = null;
    try {
      raw = draftStore.getItem(draftKey);
    } catch {
      return null;
    }
    if (!raw) {
      return null;
    }
    try {
      d = JSON.parse(raw);
    } catch {
      d = null;
    }
    if (!draftValid(d)) {
      draftClear();
      return null;
    }
    if (d.expiresAt <= Date.now()) {
      draftClear();
      return null;
    }
    return draftHasValue(d.fields) || upAny(d.uploads) ? d : null;
  }
  function draftSweep() {
    if (!draftStore) {
      return;
    }
    const keys = [];
    let i, k, d;
    try {
      for (i = 0; i < draftStore.length; i++) {
        k = draftStore.key(i);
        if (k) {
          if (k.indexOf(DRAFT_PREFIX) === 0) {
            keys.push(k);
          }
        }
      }
    } catch {
      return;
    }
    const now = Date.now();
    for (i = 0; i < keys.length; i++) {
      try {
        d = JSON.parse(draftStore.getItem(keys[i]));
        if (d) {
          if (typeof d.expiresAt === "number") {
            if (d.expiresAt <= now) {
              draftStore.removeItem(keys[i]);
            }
          }
        }
      } catch {
      }
    }
  }
  function draftFire(el, type) {
    let ev;
    try {
      ev = new Event(type, { bubbles: true });
    } catch {
      ev = document.createEvent("Event");
      ev.initEvent(type, true, true);
    }
    el.dispatchEvent(ev);
  }
  function draftIn(list, val) {
    for (let i = 0; i < list.length; i++) {
      if (String(list[i]) === val) {
        return true;
      }
    }
    return false;
  }
  function draftApply(fields) {
    const els = f.elements;
    let i, j, el, t, v, list, was;
    for (i = 0; i < els.length; i++) {
      el = els[i];
      if (draftSkip(el)) {
        continue;
      }
      if (!draftOwn(fields, el.name)) {
        continue;
      }
      t = String(el.type || "").toLowerCase();
      v = fields[el.name];
      list = Array.isArray(v) ? v : [v];
      try {
        if (t === "checkbox" || t === "radio") {
          was = el.checked;
          el.checked = draftIn(list, el.value);
          if (was !== el.checked) {
            draftFire(el, "change");
          }
        } else if (t === "select-multiple") {
          for (j = 0; j < el.options.length; j++) {
            el.options[j].selected = draftIn(
              list,
              el.options[j].value
            );
          }
          draftFire(el, "change");
        } else if (t === "select-one") {
          v = list.length ? String(list[0]) : "";
          for (j = 0; j < el.options.length; j++) {
            if (el.options[j].value === v) {
              el.value = v;
              draftFire(el, "change");
              break;
            }
          }
        } else if (!Array.isArray(v)) {
          el.value = v === null || v === void 0 ? "" : String(v);
          draftFire(el, "input");
          draftFire(el, "change");
        }
      } catch {
      }
    }
  }
  function draftWhen(ms) {
    const dt = new Date(ms), lang = document.documentElement.getAttribute("lang") || void 0;
    try {
      return dt.toLocaleString(lang, {
        dateStyle: "medium",
        timeStyle: "short"
      });
    } catch {
    }
    try {
      return dt.toLocaleString();
    } catch {
    }
    return "";
  }
  function draftHideNotice() {
    if (draftNotice) {
      if (draftNotice.parentNode) {
        draftNotice.parentNode.removeChild(draftNotice);
      }
    }
    draftNotice = null;
  }
  function draftShowNotice(savedAt) {
    draftHideNotice();
    const when = draftWhen(savedAt), box = document.createElement("div"), msg = document.createElement("p"), reset = document.createElement("button"), text = (f.getAttribute("data-draft-restored") || "We restored your answers from %s.").replace("%s", function() {
      return when;
    });
    box.className = "cp-alert cp-qf-draft-notice";
    box.setAttribute("role", "status");
    box.style.display = "flex";
    box.style.flexWrap = "wrap";
    box.style.alignItems = "center";
    box.style.justifyContent = "space-between";
    box.style.gap = "8px 16px";
    box.style.margin = "0 0 20px";
    msg.className = "cp-qf-draft-notice__text";
    msg.style.margin = "0";
    reset.type = "button";
    reset.className = "cp-btn cp-btn--secondary cp-btn--sm cp-qf-draft-reset";
    reset.textContent = f.getAttribute("data-draft-reset") || "Start over";
    reset.addEventListener("click", draftStartOver);
    box.appendChild(msg);
    box.appendChild(reset);
    f.insertBefore(box, f.firstChild);
    draftNotice = box;
    setTimeout(function() {
      msg.textContent = text;
    }, 60);
  }
  function draftStartOver() {
    if (draftTimer) {
      clearTimeout(draftTimer);
      draftTimer = null;
    }
    draftClear();
    f.reset();
    upClearAll();
    draftHideNotice();
    if (err) {
      err.classList.remove("is-visible");
    }
    if (ok) {
      ok.classList.remove("is-visible");
    }
    if (total > 1) {
      show(0);
    }
    window.scrollTo(0, 0);
    const first = steps[0] ? steps[0].querySelector(
      "input:not([type=hidden]):not([disabled]),textarea:not([disabled]),select:not([disabled])"
    ) : null;
    if (first) {
      try {
        first.focus();
      } catch {
      }
    }
  }
  function draftRestore() {
    const d = draftRead();
    if (!d) {
      return;
    }
    draftApply(d.fields);
    upRestore(d.uploads);
    let want = parseInt(d.step, 10), s = 0;
    if (isNaN(want)) {
      want = 0;
    }
    if (want > total - 1) {
      want = total - 1;
    }
    while (s < want) {
      if (invalidIn(steps[s])) {
        break;
      }
      s++;
    }
    if (total > 1) {
      if (s > 0) {
        show(s);
      }
    }
    draftShowNotice(d.savedAt);
  }
  if (draftStore) {
    draftSweep();
    draftRestore();
    draftOn = true;
    f.addEventListener("input", draftQueue);
    f.addEventListener("change", draftQueue);
    window.addEventListener("pagehide", function() {
      if (draftTimer) {
        draftSaveNow();
      }
    });
  }
  f.addEventListener("submit", function(e) {
    e.preventDefault();
    for (let i = 0; i < steps.length; i++) {
      const bad = invalidIn(steps[i]);
      if (bad) {
        if (i !== idx) {
          show(i);
        }
        if (bad.reportValidity) {
          bad.reportValidity();
        }
        return;
      }
    }
    err.classList.remove("is-visible");
    ok.classList.remove("is-visible");
    const idle = btn.getAttribute("data-label-idle") || "Submit questionnaire";
    const busy = btn.getAttribute("data-label-busy") || "Submitting\u2026";
    const done = btn.getAttribute("data-label-done") || "Submitted";
    btn.disabled = true;
    btn.textContent = busy;
    const kept = draftSaveNow();
    function fail(msg) {
      err.textContent = msg;
      err.classList.add("is-visible");
      btn.disabled = false;
      btn.textContent = idle;
    }
    function unsent(fallback) {
      return kept ? f.getAttribute("data-msg-kept") || "Your answers could not be sent. They are saved on this device, so refresh the page and try again." : fallback;
    }
    const fd = new FormData(f);
    fd.append("action", "mankai_portal_submit_questionnaire");
    fd.append("nonce", f.dataset.nonce);
    fd.append("post_id", f.dataset.postId);
    if (f.dataset.token) {
      fd.append("cp_questionnaire_token", f.dataset.token);
    }
    fetch(f.dataset.ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.text();
    }).then(function(body) {
      let resp = null;
      try {
        resp = JSON.parse(body);
      } catch {
        resp = null;
      }
      if (!resp || typeof resp !== "object") {
        fail(
          unsent(
            f.getAttribute("data-msg-fail") || "Submission failed. Please try again."
          )
        );
        return;
      }
      if (resp.success) {
        draftDone = true;
        draftClear();
        draftHideNotice();
        ok.textContent = f.getAttribute("data-msg-ok") || "Questionnaire submitted.";
        ok.classList.add("is-visible");
        btn.textContent = done;
        setTimeout(function() {
          const rd = resp.data ? resp.data.redirect : "";
          if (rd) {
            window.location.href = rd;
          }
        }, 1200);
      } else {
        const m = resp.data ? resp.data.message : "";
        fail(
          m ? m : f.getAttribute("data-msg-fail") || "Submission failed. Please try again."
        );
      }
    }).catch(function() {
      fail(
        unsent(
          f.getAttribute("data-msg-net") || "Network error. Please try again."
        )
      );
    });
  });
})();
