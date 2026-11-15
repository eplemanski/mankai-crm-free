(function() {
  const C = window.CP_BF;
  if (!C) return;
  if (window.CP_BF_STRIPE_NOTICE && window.CP_BF_STRIPE_NOTICE.message) {
    const _nw = document.getElementById("cp-bf-root") || document.querySelector(".cp-bf-wrap");
    if (_nw) {
      const _al = document.createElement("div");
      _al.setAttribute("role", "alert");
      _al.style.cssText = "margin:0 0 16px;padding:12px 16px;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;color:#991b1b;font-size:14px;line-height:1.45;";
      _al.textContent = window.CP_BF_STRIPE_NOTICE.message;
      _nw.insertBefore(_al, _nw.firstChild);
    }
  }
  if (!C.steps) C.steps = [];
  if (!C.settings) C.settings = {};
  if (!/^(https?:\/\/|\/(?!\/))/i.test(C.settings.redirect_url || "/")) {
    C.settings.redirect_url = "";
  }
  const CSYM = window.CP_BF_CURR_SYM || "$";
  const bfMoney = (amount) => CSYM + window.cpBfMoney(amount);
  const I18N = C.i18n && typeof C.i18n === "object" ? C.i18n : {};
  function bfT(key, fallback) {
    return I18N[key] ? String(I18N[key]) : fallback;
  }
  let bfReturnMode = false;
  let bfSelectBookingSlot = null;
  let bfRerenderBooking = null;
  let bfRerenderAppt = null;
  let _bfPayErrShown = false;
  const _bfLoadedAt = Date.now();
  let _bfLastFresh = Date.now();
  C._clockAt = Date.now();
  function bfParseReply(text, status) {
    var t = String(text == null ? "" : text).replace(/^\s+|\s+$/g, "");
    let j = null;
    if (t) {
      try {
        j = JSON.parse(t);
      } catch (e) {
        const p = t.indexOf('{"success":');
        if (p > 0) {
          try {
            j = JSON.parse(t.slice(p));
          } catch (e2) {
            j = null;
          }
        }
      }
    }
    if (j === -1) {
      return {
        success: false,
        data: {
          code: "cp_bf_nonce",
          message: bfT(
            "stale",
            "This page was open for a while. Please try again."
          )
        }
      };
    }
    if (j && typeof j === "object" && typeof j.success !== "undefined") {
      if (!j.success && typeof j.data === "string")
        j.data = { message: j.data };
      if (!j.success && !j.data) j.data = {};
      return (window.mankaiBfClaimOffer || Object)(j);
    }
    return {
      success: false,
      data: {
        code: "cp_bf_server_error",
        status: status || 0,
        message: bfT(
          "server",
          "The website didn\u2019t respond properly. Please try again in a moment."
        )
      }
    };
  }
  function bfNetworkReply() {
    return {
      success: false,
      data: {
        code: "cp_bf_network",
        message: bfT(
          "network",
          "We couldn\u2019t reach the website. Check your internet connection and try again."
        )
      }
    };
  }
  function bfSetNonceFields(fd) {
    const keys = ["nonce", "_nonce"];
    for (let i = 0; i < keys.length; i++) {
      try {
        if (fd.has(keys[i])) fd.set(keys[i], C.nonce);
      } catch (e) {
      }
    }
  }
  function bfPost(fd, retried) {
    return fetch(C.ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(
      function(r) {
        return r.text().then(
          function(t) {
            return bfParseReply(t, r.status);
          },
          function() {
            return bfParseReply("", r.status);
          }
        );
      },
      function() {
        return bfNetworkReply();
      }
    ).then(function(resp) {
      const d = resp && resp.data;
      if (!retried && d && d.code === "cp_bf_nonce") {
        const next = d.nonce ? Promise.resolve(d.nonce) : bfRefreshSession(false).then(function() {
          return C.nonce;
        });
        return next.then(function(n) {
          if (n) C.nonce = n;
          bfSetNonceFields(fd);
          return bfPost(fd, true);
        });
      }
      return resp;
    });
  }
  function bfRefreshSession(withCalendar) {
    const fd = new FormData();
    fd.append("action", "mankai_bf_session");
    fd.append("session_type_key", C.sessionTypeKey || "");
    fd.append("hold_owner", bfHoldOwner());
    if (withCalendar) fd.append("calendar", "1");
    return fetch(C.ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.text();
    }).then(function(t) {
      const resp = bfParseReply(t, 200);
      if (!resp.success || !resp.data) return null;
      const d = resp.data;
      if (d.nonce) C.nonce = d.nonce;
      if (d.uploadNonce) C.uploadNonce = d.uploadNonce;
      if (d.siteToday) C.siteToday = d.siteToday;
      if (typeof d.siteNowMinutes === "number") {
        C.siteNowMinutes = d.siteNowMinutes;
        C._clockAt = Date.now();
      }
      if (d.calendar) {
        C.bookedData = d.calendar.bookedData;
        C.blockedDates = d.calendar.blockedDates;
        C.blockedIntervals = d.calendar.blockedIntervals || [];
        C.calendarAvailability = d.calendar.calendarAvailability;
      }
      _bfLastFresh = Date.now();
      return d;
    }).catch(function() {
      return null;
    });
  }
  function bfEnsureFresh() {
    if (Date.now() - _bfLastFresh < 20 * 60 * 1e3)
      return Promise.resolve(null);
    return bfRefreshSession(false);
  }
  function bfYmd(d) {
    return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
  }
  function bfSiteClock() {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(C.siteToday || ""));
    if (!m) {
      const now = /* @__PURE__ */ new Date();
      const t = new Date(
        now.getFullYear(),
        now.getMonth(),
        now.getDate()
      );
      return {
        today: t,
        todayStr: bfYmd(t),
        minutes: now.getHours() * 60 + now.getMinutes()
      };
    }
    const mins = (parseInt(C.siteNowMinutes, 10) || 0) + Math.floor(
      (Date.now() - (C._clockAt || _bfLoadedAt)) / 6e4
    );
    const shift = Math.floor(mins / 1440);
    const day = new Date(
      parseInt(m[1], 10),
      parseInt(m[2], 10) - 1,
      parseInt(m[3], 10) + shift
    );
    return {
      today: day,
      todayStr: bfYmd(day),
      minutes: mins - shift * 1440
    };
  }
  function bfRandomId(n) {
    const chars = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789";
    let out = "";
    let arr = null;
    try {
      if (window.crypto && window.crypto.getRandomValues) {
        arr = new Uint32Array(n);
        window.crypto.getRandomValues(arr);
      }
    } catch (e) {
      arr = null;
    }
    for (let i = 0; i < n; i++) {
      const r = arr ? arr[i] : Math.floor(Math.random() * 4294967296);
      out += chars.charAt(r % chars.length);
    }
    return out;
  }
  function bfHoldOwner() {
    if (C._holdOwner) return C._holdOwner;
    const key = "mk_bf_hold_owner:" + (C.draft && C.draft.key || C.formId || "bf");
    let v = "";
    try {
      v = window.sessionStorage.getItem(key) || "";
    } catch (e) {
      v = "";
    }
    if (!/^[A-Za-z0-9]{24,64}$/.test(v)) {
      v = bfRandomId(32);
      try {
        window.sessionStorage.setItem(key, v);
      } catch (e) {
      }
    }
    C._holdOwner = v;
    return v;
  }
  function bfReleaseHold() {
    const date = (document.getElementById("cp-bf-book-date") || {}).value || (document.getElementById("cp-bf-appt-date") || {}).value || "";
    const time = (document.getElementById("cp-bf-book-time") || {}).value || (document.getElementById("cp-bf-appt-slot") || {}).value || "";
    if (!date || !time) return;
    const fd = new FormData();
    fd.append("action", "mankai_bf_release_hold");
    fd.append("nonce", C.nonce);
    fd.append("hold_owner", bfHoldOwner());
    fd.append("date", date);
    fd.append("time", time);
    bfPost(fd);
  }
  function bfUploadRoot(fid) {
    if (!$root) return null;
    return $root.querySelector(
      '[data-mk-upload][data-field="' + String(fid).replace(/[^A-Za-z0-9_\-]/g, "") + '"]'
    );
  }
  function bfUploadsBusy() {
    if (!$root || !window.mankaiFileUpload) return false;
    const ups = $root.querySelectorAll("[data-mk-upload]");
    for (let i = 0; i < ups.length; i++) {
      if (window.mankaiFileUpload.busy(ups[i]) > 0) return true;
    }
    return false;
  }
  function bfMountUploads() {
    if (!$root || !window.mankaiFileUpload) return;
    const ups = $root.querySelectorAll("[data-mk-upload]");
    for (let i = 0; i < ups.length; i++) {
      window.mankaiFileUpload.mount(ups[i], {
        ajaxUrl: C.ajaxUrl,
        getNonce: function() {
          return C.uploadNonce || "";
        },
        setNonce: function(n) {
          C.uploadNonce = n;
        },
        context: {
          context: "booking",
          session_type_key: C.sessionTypeKey || "",
          form_post_id: C.formPostId || 0
        },
        onChange: function() {
          collectValues();
          evaluateConditions();
          bfDraftSave(false);
        }
      });
    }
  }
  if (typeof C.appointmentStepActive === "undefined") {
    C.appointmentStepActive = !!(C.settings && C.settings.appointment_enabled);
  }
  function qsa(sel) {
    return Array.prototype.slice.call(document.querySelectorAll(sel));
  }
  var currentStep = "ident";
  const stepOrder = ["ident"];
  var fieldValues = {};
  let paymentComplete = false;
  let selectedDate = null;
  let selectedSlot = null;
  const viewMonth = /* @__PURE__ */ new Date();
  viewMonth.setDate(1);
  const DAY_NAMES = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];
  const MONTH_NAMES = [
    "January",
    "February",
    "March",
    "April",
    "May",
    "June",
    "July",
    "August",
    "September",
    "October",
    "November",
    "December"
  ];
  const _bfHasAddonCatalog = !!(C.addonItems && C.addonItems.length);
  if (_bfHasAddonCatalog) stepOrder.push("addons");
  if (C.sessionType) stepOrder.push("booking");
  for (let _si = 0; _si < C.steps.length; _si++)
    if ((C.steps[_si].fields || []).length)
      stepOrder.push("q_" + _si);
  if (C.appointmentStepActive) stepOrder.push("appointment");
  if (C.contractAtCheckout) stepOrder.push("contract");
  if (C.bookingPaymentMode) {
    C.settings.booking_payment_mode = C.bookingPaymentMode;
  }
  const _bfBpm = C.settings.booking_payment_mode || "retainer";
  const _bfSbp = parseFloat(
    C.sessionBasePrice != null ? C.sessionBasePrice : C.settings.session_base_price != null ? C.settings.session_base_price : 0
  ) || 0;
  const bfPayStepNeeded = C.settings.payment_enabled && ("pay_in_full" === _bfBpm ? _bfSbp > 0 || C.addonPaymentEligible : parseFloat(C.settings.payment_amount || 0) > 0 || C.addonPaymentEligible);
  if (bfPayStepNeeded) stepOrder.push("payment");
  stepOrder.push("done");
  var $root = document.getElementById("cp-bf-root");
  let cpBfRefreshBookingDurationView = function() {
  };
  function bfAddonQtyFor(id, maxQ) {
    id = String(id || "");
    maxQ = parseInt(maxQ, 10) || 1;
    if (maxQ < 1) maxQ = 1;
    if (maxQ <= 1) {
      const cb = document.querySelector(
        '.cp-bf-addon-cb[data-addon-id="' + id + '"]'
      );
      return cb && cb.checked ? 1 : 0;
    }
    const num = document.querySelector(
      '.cp-bf-addon-num[data-addon-id="' + id + '"]'
    );
    return num ? Math.min(maxQ, Math.max(0, parseInt(num.value, 10) || 0)) : 0;
  }
  function bfEffectiveDurationMinutes() {
    const st = C.sessionType || {};
    const base = parseInt(st.default_duration, 10) || 0;
    const slot = parseInt(st.slot_duration, 10) || 0;
    const mins = slot > 0 ? slot : base > 0 ? base : 60;
    let extra = 0;
    if (C.addonItems && C.addonItems.length) {
      for (let ei = 0; ei < C.addonItems.length; ei++) {
        const a = C.addonItems[ei];
        if (String(a.effect || "") !== "extra_time") continue;
        const qty = bfAddonQtyFor(a.id, a.max_qty);
        if (qty < 1) continue;
        extra += (parseInt(a.extra_minutes, 10) || 0) * qty;
      }
    }
    if (extra > 0) return (base > 0 ? base : mins) + extra;
    return mins;
  }
  function bfStepLabel(sid) {
    return "ident" === sid ? "Your Info" : "booking" === sid ? "Date & Time" : sid.indexOf("q_") === 0 ? (C.steps[parseInt(sid.split("_")[1], 10)] || {}).label || "Details" : "addons" === sid ? "Add-ons" : "appointment" === sid ? "Schedule" : "contract" === sid ? "Contract" : "payment" === sid ? "Payment" : sid;
  }
  function bfVisibleSteps() {
    const out = [];
    for (let i = 0; i < stepOrder.length; i++) {
      if (stepOrder[i] !== "done") out.push(stepOrder[i]);
    }
    return out;
  }
  const _bfStepCheckSvg = '<svg class="cp-bf-stepper__check" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true" style="width:14px!important;height:14px!important;max-width:14px!important;max-height:14px!important;flex:none"><polyline points="20 6 9 17 4 12" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"></polyline></svg>';
  function buildStepPills() {
    const $wrap = document.getElementById("cp-bf-step-pills");
    if (!$wrap) return;
    const steps = bfVisibleSteps();
    const compact = steps.length > 5;
    $wrap.className = "cp-bf-stepper" + (compact ? " cp-bf-stepper--compact" : "");
    $wrap.setAttribute("data-step-count", String(steps.length));
    let html = '<ol class="cp-bf-stepper__track" aria-label="' + esc("Booking steps") + '">';
    for (let i = 0; i < steps.length; i++) {
      html += '<li class="cp-bf-stepper__node" data-step="' + esc(steps[i]) + '"><span class="cp-bf-stepper__dot"><span class="cp-bf-stepper__num">' + (i + 1) + "</span>" + _bfStepCheckSvg + '</span><span class="cp-bf-stepper__label">' + esc(bfStepLabel(steps[i])) + "</span></li>";
      if (i < steps.length - 1) {
        html += '<li class="cp-bf-stepper__sep" aria-hidden="true"><span class="cp-bf-stepper__sep-fill"></span></li>';
      }
    }
    html += "</ol>";
    $wrap.innerHTML = html;
    updatePills();
  }
  function updatePills() {
    const steps = bfVisibleSteps();
    const done = currentStep === "done";
    const ci = steps.indexOf(currentStep);
    const activeIdx = done ? steps.length : ci < 0 ? 0 : ci;
    const nodes = qsa(".cp-bf-stepper__node");
    for (let pi = 0; pi < nodes.length; pi++) {
      const si = steps.indexOf(nodes[pi].getAttribute("data-step"));
      let cls = "cp-bf-stepper__node";
      if (si < activeIdx) cls += " is-done";
      else if (si === activeIdx) cls += " is-active";
      nodes[pi].className = cls;
      if (si === activeIdx)
        nodes[pi].setAttribute("aria-current", "step");
      else nodes[pi].removeAttribute("aria-current");
    }
    const seps = qsa(".cp-bf-stepper__sep");
    for (let s = 0; s < seps.length; s++) {
      seps[s].className = "cp-bf-stepper__sep" + (s < activeIdx ? " is-filled" : "");
    }
  }
  function updateProgress() {
    const ci = stepOrder.indexOf(currentStep);
    const total = stepOrder.length - 1;
    const pct = total > 0 ? Math.round(ci / total * 100) : 0;
    const bar = document.getElementById("cp-bf-progress-bar");
    if (bar) bar.style.width = pct + "%";
  }
  function fillBookingContractClientMacros() {
    if (window.cpBfContract && currentStep === "contract")
      window.cpBfContract.fill();
  }
  function showStep(stepId) {
    currentStep = stepId;
    const allSteps = qsa(".cp-bf-step");
    for (let si = 0; si < allSteps.length; si++)
      allSteps[si].style.display = "none";
    const target = document.getElementById("cp-bf-step-" + stepId);
    if (target) target.style.display = "";
    updatePills();
    updateProgress();
    if (stepId === "booking" && typeof cpBfRefreshBookingDurationView === "function")
      cpBfRefreshBookingDurationView();
    if (stepId === "contract") fillBookingContractClientMacros();
    bfDraftSave(false);
  }
  function nextStep() {
    const ci = stepOrder.indexOf(currentStep);
    if (ci < stepOrder.length - 1) showStep(stepOrder[ci + 1]);
  }
  function prevStep() {
    const ci = stepOrder.indexOf(currentStep);
    if (ci > 0) showStep(stepOrder[ci - 1]);
  }
  var bfPlugins = window.CP_BF_FIELD_PLUGINS || [];
  function bfFieldPlugin(type) {
    for (let i = 0; i < bfPlugins.length; i++) {
      if (bfPlugins[i] && bfPlugins[i].type === type)
        return bfPlugins[i];
    }
    return null;
  }
  function bfPluginCollectMode(f) {
    const plug = bfFieldPlugin(f.type);
    if (!plug || !plug.collectAs) return "";
    if (plug.collectAs === "checkbox" || plug.collectAs === "radio")
      return plug.collectAs;
    if (plug.collectAs === "auto") {
      const n = "cp_bf_f_" + f.id;
      return document.querySelectorAll('input[name="' + n + '[]"]').length ? "checkbox" : "radio";
    }
    return "";
  }
  function buildQuestionnaireSteps() {
    const $container = document.getElementById("cp-bf-dynamic-steps");
    if (!$container) return;
    for (let si = 0; si < C.steps.length; si++) {
      const step = C.steps[si];
      const stepDiv = document.createElement("div");
      stepDiv.className = "cp-bf-step";
      stepDiv.id = "cp-bf-step-q_" + si;
      stepDiv.setAttribute("data-step", "q_" + si);
      stepDiv.style.display = "none";
      const h3 = document.createElement("h3");
      h3.className = "cp-bf-step__title";
      h3.textContent = step.label || "Details";
      stepDiv.appendChild(h3);
      const fieldsWrap = document.createElement("fieldset");
      fieldsWrap.className = "cp-bf-fields mk-fieldgrid";
      const qLegend = document.createElement("legend");
      qLegend.className = "mk-eyebrow";
      qLegend.textContent = step.label || "Details";
      fieldsWrap.appendChild(qLegend);
      const fields = step.fields || [];
      const knownTypes = C.knownFieldTypes;
      for (let fi = 0; fi < fields.length; fi++) {
        const field = fields[fi];
        if (knownTypes && knownTypes.length && knownTypes.indexOf(field.type) < 0) {
          continue;
        }
        const fWrap = document.createElement("div");
        const fwPlug = bfFieldPlugin(field.type);
        let wClass = "";
        if (!(fwPlug && fwPlug.forceFullWidth)) {
          wClass = field.width === "half" ? " cp-bf-field--half" : field.width === "third" ? " cp-bf-field--third" : "";
        }
        fWrap.className = "cp-bf-field" + wClass;
        fWrap.setAttribute("data-field-id", field.id);
        fWrap.setAttribute("data-field-type", field.type);
        if (field.conditions && field.conditions.rules && field.conditions.rules.length) {
          fWrap.setAttribute("data-has-conditions", "1");
        }
        fWrap.innerHTML = buildFieldHTML(field);
        fieldsWrap.appendChild(fWrap);
      }
      stepDiv.appendChild(fieldsWrap);
      const nav = document.createElement("div");
      nav.className = "cp-bf-nav";
      nav.innerHTML = '<button type="button" class="cp-bf-btn cp-bf-btn--ghost cp-bf-prev">&larr; Back</button><button type="button" class="cp-bf-btn cp-bf-btn--primary cp-bf-next" data-validate="q_' + si + '">Continue &rarr;</button>';
      stepDiv.appendChild(nav);
      $container.appendChild(stepDiv);
    }
  }
  function buildFieldHTML(f) {
    if (f.type === "divider")
      return '<hr style="border:none;border-top:1px solid #e5e5e5;margin:4px 0;" />';
    if (f.type === "heading")
      return '<h4 style="font-size:15px;font-weight:700;margin:8px 0 4px;">' + esc(f.content || f.label || "") + "</h4>";
    if (f.type === "paragraph")
      return '<p style="font-size:13px;color:#525252;margin:0;">' + (f.content || f.label || "") + "</p>";
    if (f.type === "hidden")
      return '<input type="hidden" name="cp_bf_f_' + esc(f.id) + '" value="' + esc(f["default"] || "") + '" />';
    let html = "";
    const name = "cp_bf_f_" + esc(f.id);
    const inputId = "cp-bf-fld-" + String(f.id || "").replace(/[^a-zA-Z0-9_-]/g, "");
    const fieldLabel = f.label || f.placeholder || "Field";
    if (f.label) {
      html += '<label class="cp-bf-label" for="' + inputId + '">' + esc(f.label) + (f.required ? ' <span class="cp-bf-req">*</span>' : "") + "</label>";
    }
    const bfPlug = bfFieldPlugin(f.type);
    if (bfPlug && typeof bfPlug.buildHTML === "function") {
      html += bfPlug.buildHTML(f, esc, name, inputId);
      if (f.help_text)
        html += '<div class="cp-bf-help">' + esc(f.help_text) + "</div>";
      html += '<div class="cp-bf-error-msg"></div>';
      return html;
    }
    switch (f.type) {
      case "textarea":
        html += '<textarea class="cp-bf-textarea" id="' + inputId + '" name="' + name + '" placeholder="' + esc(f.placeholder || "") + '">' + esc(f["default"] || "") + "</textarea>";
        break;
      case "select":
        html += '<select class="cp-bf-select" id="' + inputId + '" name="' + name + '">';
        html += '<option value="">' + esc(f.placeholder || "Select...") + "</option>";
        (f.options || []).forEach(function(o) {
          html += '<option value="' + esc(o.value || o.label) + '">' + esc(o.label) + "</option>";
        });
        html += "</select>";
        break;
      case "radio":
        html += '<div class="cp-bf-choice" role="group" aria-labelledby="' + inputId + '">';
        (f.options || []).forEach(function(o, oi) {
          const chk = f["default"] && (o.value || o.label) === f["default"] ? " checked" : "";
          html += '<label><input type="radio" name="' + name + '" value="' + esc(o.value || o.label) + '"' + chk + " />" + esc(o.label) + "</label>";
        });
        html += "</div>";
        break;
      case "checkbox":
        html += '<div class="cp-bf-choice" role="group" aria-labelledby="' + inputId + '">';
        (f.options || []).forEach(function(o) {
          html += '<label><input type="checkbox" name="' + name + '[]" value="' + esc(o.value || o.label) + '" />' + esc(o.label) + "</label>";
        });
        html += "</div>";
        break;
      case "file_upload":
        html += C.uploadFields && C.uploadFields[f.id] ? String(C.uploadFields[f.id]) : '<p class="cp-bf-help">' + esc(
          bfT(
            "fileNote",
            "You can share files with the studio after you book."
          )
        ) + "</p>";
        break;
      default:
        if ([
          "text",
          "email",
          "phone",
          "number",
          "url",
          "date",
          "time",
          "datetime"
        ].indexOf(f.type) >= 0) {
          const inputType = f.type === "email" ? "email" : f.type === "phone" ? "tel" : f.type === "number" ? "number" : f.type === "url" ? "url" : f.type === "date" ? "date" : f.type === "time" ? "time" : f.type === "datetime" ? "datetime-local" : "text";
          html += '<input class="cp-bf-input" type="' + inputType + '" id="' + inputId + '" name="' + name + '" placeholder="' + esc(f.placeholder || "") + '" value="' + esc(f["default"] || "") + '" ' + (f.min !== void 0 && f.min !== "" ? 'min="' + esc(f.min) + '"' : "") + " " + (f.max !== void 0 && f.max !== "" ? 'max="' + esc(f.max) + '"' : "") + (f.label ? "" : ' aria-label="' + esc(fieldLabel) + '"') + " />";
        }
    }
    if (f.help_text)
      html += '<div class="cp-bf-help">' + esc(f.help_text) + "</div>";
    html += '<div class="cp-bf-error-msg"></div>';
    return html;
  }
  function esc(s) {
    const d = document.createElement("div");
    d.textContent = s;
    return d.innerHTML.replace(/"/g, "&quot;").replace(/'/g, "&#39;");
  }
  function evaluateConditions() {
    collectValues();
    for (let si = 0; si < C.steps.length; si++) {
      const fields = C.steps[si].fields || [];
      for (let fi = 0; fi < fields.length; fi++) {
        const field = fields[fi];
        if (!field || !field.id) continue;
        const wrap = document.querySelector(
          '[data-field-id="' + field.id + '"]'
        );
        if (!wrap) continue;
        if (!field.conditions || !field.conditions.rules || !field.conditions.rules.length) {
          wrap.style.display = "";
          continue;
        }
        const show = evalConds(field.conditions);
        wrap.style.display = show ? "" : "none";
      }
    }
  }
  function evalConds(conds) {
    if (!conds.rules || !conds.rules.length) return true;
    const mt = conds.match_type || "all";
    const results = conds.rules.map(function(r) {
      const val = fieldValues[r.field_id] || "";
      var valStr = Array.isArray(val) ? val.join(",") : String(val);
      const exp = String(r.value || "");
      switch (r.operator) {
        case "equals":
          return valStr === exp;
        case "not_equals":
          return valStr !== exp;
        case "contains":
          return valStr.toLowerCase().indexOf(exp.toLowerCase()) >= 0;
        case "not_empty":
          return valStr.trim() !== "";
        case "empty":
          return valStr.trim() === "";
        case "gt":
          return parseFloat(valStr) > parseFloat(exp);
        case "lt":
          return parseFloat(valStr) < parseFloat(exp);
        case "in":
          return exp.split(",").map(function(s) {
            return s.trim();
          }).indexOf(valStr) >= 0;
        default:
          return true;
      }
    });
    return mt === "any" ? results.indexOf(true) >= 0 : results.indexOf(false) < 0;
  }
  function collectValues() {
    fieldValues = {};
    for (let si = 0; si < C.steps.length; si++) {
      const fields = C.steps[si].fields || [];
      for (let fi = 0; fi < fields.length; fi++) {
        const f = fields[fi];
        if (!f || !f.id) continue;
        const name = "cp_bf_f_" + f.id;
        const collectMode = bfPluginCollectMode(f);
        if (f.type === "checkbox" || collectMode === "checkbox") {
          const checked = [];
          const cbs = document.querySelectorAll(
            'input[name="' + name + '[]"]:checked'
          );
          for (let ci = 0; ci < cbs.length; ci++)
            checked.push(cbs[ci].value);
          fieldValues[f.id] = checked;
        } else if (f.type === "radio" || collectMode === "radio") {
          const sel = document.querySelector(
            'input[name="' + name + '"]:checked'
          );
          fieldValues[f.id] = sel ? sel.value : "";
        } else if (f.type === "file_upload") {
          const upRoot = bfUploadRoot(f.id);
          fieldValues[f.id] = upRoot && window.mankaiFileUpload ? window.mankaiFileUpload.refs(upRoot) : [];
        } else {
          var el = document.querySelector('[name="' + name + '"]');
          fieldValues[f.id] = el ? el.value : "";
        }
      }
    }
  }
  function validateStep(stepId) {
    if (stepId === "ident") {
      if (C.loggedIn) return true;
      var ok = true;
      const ids = ["cp-bf-fname", "cp-bf-lname", "cp-bf-email"];
      for (let vi = 0; vi < ids.length; vi++) {
        const inp = document.getElementById(ids[vi]);
        if (!inp) continue;
        var wrap = inp.closest(".cp-bf-field");
        const errMsg = wrap ? wrap.querySelector(".cp-bf-error-msg") : null;
        if (!inp.value.trim()) {
          if (wrap) wrap.classList.add("has-error");
          if (errMsg)
            errMsg.textContent = "This field is required.";
          ok = false;
        } else {
          if (wrap) wrap.classList.remove("has-error");
          if (errMsg) errMsg.textContent = "";
        }
      }
      const emailInput = document.getElementById("cp-bf-email");
      if (emailInput && emailInput.value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailInput.value)) {
        const eWrap = emailInput.closest(".cp-bf-field");
        const eErr = eWrap ? eWrap.querySelector(".cp-bf-error-msg") : null;
        if (eWrap) eWrap.classList.add("has-error");
        if (eErr) eErr.textContent = "Please enter a valid email.";
        ok = false;
      }
      return ok;
    }
    if (stepId === "booking") {
      return !!document.getElementById("cp-bf-book-date").value && !!document.getElementById("cp-bf-book-time").value;
    }
    if (stepId === "contract") {
      const sig = document.getElementById("cp-bf-signature");
      const agree = document.getElementById("cp-bf-agree");
      return sig && sig.value.trim().length > 1 && agree && agree.checked && !!window.cpBfContract && window.cpBfContract.ready();
    }
    if (stepId === "appointment") {
      return !!document.getElementById("cp-bf-appt-slot").value;
    }
    if (stepId === "addons") {
      return true;
    }
    if (stepId.indexOf("q_") === 0) {
      const si = parseInt(stepId.split("_")[1], 10);
      const step = C.steps[si];
      if (!step) return true;
      const fields = step.fields || [];
      if (!fields.length) return true;
      var ok = true;
      for (let fi = 0; fi < fields.length; fi++) {
        const f = fields[fi];
        if (!f || !f.id) continue;
        var wrap = document.querySelector(
          '[data-field-id="' + f.id + '"]'
        );
        if (!wrap || wrap.style.display === "none") continue;
        if (["heading", "paragraph", "divider", "hidden"].indexOf(
          f.type
        ) >= 0)
          continue;
        const val = fieldValues[f.id];
        const empty = Array.isArray(val) ? val.length === 0 : !String(val || "").trim();
        const errEl = wrap.querySelector(".cp-bf-error-msg");
        let problem = "";
        if (f.type === "file_upload") {
          const upBusyRoot = bfUploadRoot(f.id);
          if (upBusyRoot && window.mankaiFileUpload && window.mankaiFileUpload.busy(upBusyRoot) > 0)
            problem = bfT(
              "uploadWait",
              "Please wait for your files to finish uploading."
            );
        }
        if (!problem && f.required && empty) {
          problem = f.type === "file_upload" ? bfT("uploadRequired", "Please add a file.") : (f.label || "This field") + " is required.";
        }
        if (!problem && !empty && !Array.isArray(val)) {
          const sval = String(val).trim();
          if (f.type === "email" && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(sval))
            problem = bfT(
              "invalidEmail",
              "Please enter a valid email address."
            );
          if (f.type === "url" && !/^[a-z][a-z0-9+.\-]*:\/\/\S+$/i.test(sval))
            problem = bfT(
              "invalidUrl",
              "Please enter a full web address, starting with https://"
            );
          if (f.type === "number") {
            const num = parseFloat(sval);
            if (isNaN(num))
              problem = bfT(
                "invalidNumber",
                "Please enter a number."
              );
            else if (f.min !== void 0 && f.min !== null && f.min !== "" && num < parseFloat(f.min))
              problem = bfT(
                "numberMin",
                "Please enter %s or more."
              ).replace("%s", f.min);
            else if (f.max !== void 0 && f.max !== null && f.max !== "" && num > parseFloat(f.max))
              problem = bfT(
                "numberMax",
                "Please enter %s or less."
              ).replace("%s", f.max);
          }
        }
        if (problem) {
          wrap.classList.add("has-error");
          if (errEl) errEl.textContent = problem;
          ok = false;
        } else {
          wrap.classList.remove("has-error");
          if (errEl) errEl.textContent = "";
        }
      }
      return ok;
    }
    return true;
  }
  function wireButtons() {
    const allNext = document.querySelectorAll("#cp-bf-root .cp-bf-next");
    for (let i = 0; i < allNext.length; i++) {
      (function(btn) {
        btn.onclick = function() {
          if (btn.disabled) return false;
          const vt = btn.getAttribute("data-validate") || "";
          collectValues();
          evaluateConditions();
          if (vt && !validateStep(vt)) return false;
          const ci = stepOrder.indexOf(currentStep);
          const nxt = ci < stepOrder.length - 1 ? stepOrder[ci + 1] : null;
          if (nxt === "done") {
            const _npBpm = C.settings.booking_payment_mode || "retainer";
            const _npSbp = parseFloat(
              C.sessionBasePrice != null ? C.sessionBasePrice : C.settings.session_base_price || 0
            ) || 0;
            const needPay = C.settings.payment_enabled && ("pay_in_full" === _npBpm ? _npSbp > 0 || C.addonPaymentEligible : parseFloat(C.settings.payment_amount || 0) > 0 || C.addonPaymentEligible);
            if (needPay && !paymentComplete && stepOrder.indexOf("payment") >= 0) {
              nextStep();
              return false;
            }
            submitForm();
            return false;
          }
          nextStep();
          return false;
        };
      })(allNext[i]);
    }
    const allPrev = document.querySelectorAll("#cp-bf-root .cp-bf-prev");
    for (let j = 0; j < allPrev.length; j++) {
      (function(btn) {
        btn.onclick = function() {
          prevStep();
          return false;
        };
      })(allPrev[j]);
    }
  }
  if (C.sessionType) {
    let bfApplyBookingDurationStep2 = function() {
      slotMins = bfEffectiveDurationMinutes();
      slotStep = slotMins + bufferBefore + bufferAfter;
      if (!(slotStep > 0)) slotStep = slotMins > 0 ? slotMins : 60;
      const note = document.getElementById("cp-bf-book-duration-note");
      const base = parseInt(st.default_duration, 10) || parseInt(st.slot_duration, 10) || 60;
      if (note) {
        if (slotMins > base) {
          note.textContent = "Your add-ons changed the session length";
          note.hidden = false;
        } else {
          note.textContent = "";
          note.hidden = true;
        }
      }
      if ($root)
        $root.setAttribute(
          "data-bf-duration-mins",
          String(slotMins)
        );
    }, asList2 = function(raw) {
      if (Object.prototype.toString.call(raw) === "[object Array]")
        return raw;
      if (Object.prototype.toString.call(raw) === "[object Object]") {
        const out = [];
        for (const k in raw) {
          if (Object.prototype.hasOwnProperty.call(raw, k))
            out.push(raw[k]);
        }
        return out;
      }
      return [];
    }, studioBookedSlots2 = function() {
      const d = C.bookedData || {};
      return asList2(d.slots);
    }, typeBookedDates2 = function() {
      const d = C.bookedData || {};
      return asList2(d.dates);
    }, blockedAllDayDates2 = function() {
      return asList2(C.blockedDates);
    }, blockedTimedIntervals2 = function() {
      return asList2(C.blockedIntervals);
    }, minBookMonth2 = function() {
      const now = new Date(bfSiteClock().today.getTime());
      now.setDate(1);
      now.setHours(0, 0, 0, 0);
      if (offerStart) {
        const p = offerStart.split("-");
        const os = new Date(
          parseInt(p[0], 10),
          parseInt(p[1], 10) - 1,
          1
        );
        if (os > now) return os;
      }
      return now;
    }, maxBookMonth2 = function() {
      let end = offerEnd;
      if (C.horizonEnd && (!end || C.horizonEnd < end))
        end = C.horizonEnd;
      if (!end) return null;
      const p = end.split("-");
      return new Date(
        parseInt(p[0], 10),
        parseInt(p[1], 10) - 1,
        1
      );
    }, countBookingsOnDate2 = function(dateStr) {
      const bookedDates = typeBookedDates2();
      let c = 0;
      for (let i = 0; i < bookedDates.length; i++) {
        if (bookedDates[i] === dateStr) c++;
      }
      return c;
    }, isSlotBooked2 = function(dateStr, slotStartMins) {
      const bookedSlots = studioBookedSlots2();
      for (let i = 0; i < bookedSlots.length; i++) {
        const bs = bookedSlots[i];
        if (bs.date !== dateStr) continue;
        const tp = (bs.time || "").split(":");
        const bStart = parseInt(tp[0], 10) * 60 + parseInt(tp[1] || 0, 10);
        const bEnd = bStart + (parseInt(bs.duration, 10) || 60);
        const sEnd = slotStartMins + slotMins;
        if (slotStartMins - bufferBefore < bEnd + bufferAfter && sEnd + bufferAfter > bStart - bufferBefore)
          return true;
      }
      const intervals = blockedTimedIntervals2();
      const sEndBusy = slotStartMins + slotMins;
      for (let j = 0; j < intervals.length; j++) {
        const iv = intervals[j];
        if (!iv || iv.date !== dateStr) continue;
        if (slotStartMins - bufferBefore < iv.end && sEndBusy + bufferAfter > iv.start)
          return true;
      }
      return false;
    }, isDateAvailable2 = function(dateObj) {
      const today = new Date(bfSiteClock().today.getTime());
      const minDate = new Date(today);
      minDate.setDate(minDate.getDate() + leadDays);
      if (dateObj < minDate) return false;
      const dayName = dayMap[dateObj.getDay()];
      const ds = dateObj.getFullYear() + "-" + String(dateObj.getMonth() + 1).padStart(2, "0") + "-" + String(dateObj.getDate()).padStart(2, "0");
      if (C.horizonEnd && ds > C.horizonEnd) return false;
      if (availExt ? !availExt.dayOffered(ds, dayName) : availDays.indexOf(dayName) < 0) {
        return false;
      }
      const blockedDates = blockedAllDayDates2();
      for (let bi = 0; bi < blockedDates.length; bi++) {
        if (blockedDates[bi] === ds) return false;
      }
      if (maxPerDay > 0) {
        if (countBookingsOnDate2(ds) >= maxPerDay) return false;
      }
      const dayHours = hoursForDate2(ds, dayName);
      const sTime = dayHours.start;
      const eTime = dayHours.end;
      const sp = sTime.split(":");
      const ep = eTime.split(":");
      var sMins = parseInt(sp[0], 10) * 60 + parseInt(sp[1], 10);
      var eMins = parseInt(ep[0], 10) * 60 + parseInt(ep[1], 10);
      let hasOpenSlot = false;
      const dClock = bfSiteClock();
      const dPastUntil = ds === dClock.todayStr ? dClock.minutes : -1;
      for (let m = sMins; m + slotMins <= eMins; m += slotStep) {
        if (m <= dPastUntil) continue;
        if (!isSlotBooked2(ds, m)) {
          hasOpenSlot = true;
          break;
        }
      }
      if (!hasOpenSlot) return false;
      return true;
    }, hoursForDate2 = function(dateStr, dayName) {
      if (availExt) return availExt.hoursForDate(dateStr, dayName);
      const fallback = nativeAvailMap[dayName] || {
        start: "09:00",
        end: "17:00"
      };
      return {
        start: fallback.start || "09:00",
        end: fallback.end || "17:00"
      };
    }, generateSlots2 = function(dateStr) {
      const d = /* @__PURE__ */ new Date(dateStr + "T00:00:00");
      const dayName = dayMap[d.getDay()];
      const dayHours = hoursForDate2(dateStr, dayName);
      const sTime = dayHours.start;
      const eTime = dayHours.end;
      const parts = sTime.split(":");
      const startMins = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
      const eParts = eTime.split(":");
      const endMins = parseInt(eParts[0], 10) * 60 + parseInt(eParts[1], 10);
      const slots = [];
      const gClock = bfSiteClock();
      var gPastUntil = dateStr === gClock.todayStr ? gClock.minutes : -1;
      for (let m = startMins; m + slotMins <= endMins; m += slotStep) {
        if (m <= gPastUntil) continue;
        if (isSlotBooked2(dateStr, m)) continue;
        const h = Math.floor(m / 60);
        const mi = m % 60;
        const h12 = h > 12 ? h - 12 : h === 0 ? 12 : h;
        const ampm = h >= 12 ? "PM" : "AM";
        const label = h12 + ":" + String(mi).padStart(2, "0") + " " + ampm;
        const endM = m + slotMins;
        const eh = Math.floor(endM / 60);
        const emi = endM % 60;
        const eh12 = eh > 12 ? eh - 12 : eh === 0 ? 12 : eh;
        const eampm = eh >= 12 ? "PM" : "AM";
        const endLabel = eh12 + ":" + String(emi).padStart(2, "0") + " " + eampm;
        slots.push({
          value: String(h).padStart(2, "0") + ":" + String(mi).padStart(2, "0"),
          end: String(eh).padStart(2, "0") + ":" + String(emi).padStart(2, "0"),
          label: label + " - " + endLabel
        });
      }
      return slots;
    }, renderBookingCalendar2 = function() {
      const grid = document.getElementById("cp-bf-book-grid");
      const monthLabel = document.getElementById("cp-bf-book-month");
      if (!grid || !monthLabel) return;
      grid.innerHTML = "";
      const selDate = document.getElementById("cp-bf-book-date");
      const selTime = document.getElementById("cp-bf-book-time");
      if (selDate) selDate.value = "";
      if (selTime) selTime.value = "";
      if ($root) $root.setAttribute("data-bf-slot-golden", "");
      const slotsWrap = document.getElementById("cp-bf-book-slots");
      if (slotsWrap) slotsWrap.style.display = "none";
      const bookNext = document.querySelector(
        "#cp-bf-step-booking .cp-bf-next"
      );
      if (bookNext) bookNext.disabled = true;
      const y = bookMonth.getFullYear();
      const m = bookMonth.getMonth();
      monthLabel.textContent = monthNames[m] + " " + y;
      for (let di = 0; di < dayLabels.length; di++) {
        const hd = document.createElement("div");
        hd.className = "cp-bf-cal-head";
        hd.textContent = dayLabels[di];
        grid.appendChild(hd);
      }
      const firstDay = new Date(y, m, 1).getDay();
      const daysInMonth = new Date(y, m + 1, 0).getDate();
      const bookTodayStr = bfSiteClock().todayStr;
      for (let e = 0; e < firstDay; e++) {
        const emp = document.createElement("div");
        emp.className = "cp-bf-cal-day empty";
        grid.appendChild(emp);
      }
      for (let d = 1; d <= daysInMonth; d++) {
        const dateObj = new Date(y, m, d);
        const ds = y + "-" + String(m + 1).padStart(2, "0") + "-" + String(d).padStart(2, "0");
        const dayEl = document.createElement("div");
        dayEl.className = "cp-bf-cal-day" + (ds === bookTodayStr ? " today" : "");
        const inner = document.createElement("div");
        inner.className = "cp-bf-cal-day-inner";
        const num = document.createElement("span");
        num.className = "cp-bf-cal-day__num";
        num.textContent = d;
        inner.appendChild(num);
        dayEl.appendChild(inner);
        if (!isDateAvailable2(dateObj)) {
          dayEl.classList.add("disabled");
        } else {
          dayEl.setAttribute("data-date", ds);
          (function(dateStr, el) {
            el.onclick = function(ev) {
              const prev = grid.querySelector(
                ".cp-bf-cal-day.selected"
              );
              if (prev) prev.classList.remove("selected");
              el.classList.add("selected");
              selectedSlot = null;
              document.getElementById("cp-bf-book-date").value = dateStr;
              document.getElementById("cp-bf-book-time").value = "";
              showBookingSlots2(dateStr);
              const nextBtn = document.querySelector(
                "#cp-bf-step-booking .cp-bf-next"
              );
              if (nextBtn) nextBtn.disabled = true;
              if (typeof fillBookingContractClientMacros === "function")
                fillBookingContractClientMacros();
            };
          })(ds, dayEl);
        }
        grid.appendChild(dayEl);
      }
      const emptyEl = document.getElementById("cp-bf-book-empty");
      if (emptyEl) {
        const todayStr = bfSiteClock().todayStr;
        const anyOpen = !!grid.querySelector(
          ".cp-bf-cal-day[data-date]"
        );
        if (offerEnd && offerEnd < todayStr) {
          emptyEl.textContent = "This session group is no longer available.";
          emptyEl.hidden = false;
        } else if (!anyOpen) {
          emptyEl.textContent = "No dates are available this month.";
          emptyEl.hidden = false;
        } else {
          emptyEl.textContent = "";
          emptyEl.hidden = true;
        }
      }
      if (prevBtn) prevBtn.disabled = bookMonth <= minBookMonth2();
      const maxM = maxBookMonth2();
      if (nextMonBtn)
        nextMonBtn.disabled = !!(maxM && bookMonth >= maxM);
    }, bfGhWindowsFor2 = function(dateStr) {
      if (bfGhCache[dateStr]) return bfGhCache[dateStr];
      const fd = new FormData();
      fd.append("action", "mankai_bf_golden_hour");
      fd.append("nonce", C.nonce);
      fd.append("date", dateStr);
      bfGhCache[dateStr] = bfPost(fd).then(function(resp) {
        const w = resp && resp.success && resp.data && resp.data.windows ? resp.data.windows : [];
        return Object.prototype.toString.call(w) === "[object Array]" ? w : [];
      }).catch(function() {
        return [];
      });
      return bfGhCache[dateStr];
    }, bfGhMinutes2 = function(hhmm) {
      const p = /^(\d{1,2}):(\d{2})/.exec(String(hhmm || ""));
      return p ? parseInt(p[1], 10) * 60 + parseInt(p[2], 10) : -1;
    }, bfGhPublishSelected2 = function() {
      if (!$root) return;
      const sel = document.querySelector(
        "#cp-bf-book-slot-list .cp-bf-slot.selected"
      );
      $root.setAttribute(
        "data-bf-slot-golden",
        sel && sel.getAttribute("data-golden") === "1" ? "1" : ""
      );
    }, bfGhTagSlots2 = function(dateStr, listEl, seq) {
      bfGhWindowsFor2(dateStr).then(function(windows) {
        if (seq !== bfGhSeq || !windows.length) return;
        const GH = C.goldenHourStrings || {};
        const label = GH.modalTitle || "Golden hour";
        var btns = listEl.querySelectorAll(".cp-bf-slot[data-time]");
        for (let i = 0; i < btns.length; i++) {
          const mins = bfGhMinutes2(
            btns[i].getAttribute("data-time")
          );
          if (mins < 0 || btns[i].querySelector(".cp-bf-slot__gh"))
            continue;
          let golden = false;
          for (let w = 0; w < windows.length; w++) {
            const s = parseInt(windows[w].start, 10);
            const e = parseInt(windows[w].end, 10);
            if (isNaN(s) || isNaN(e)) continue;
            if (mins >= s && mins <= e) {
              golden = true;
              break;
            }
          }
          if (!golden) continue;
          btns[i].setAttribute("data-golden", "1");
          const tag = document.createElement("span");
          tag.className = "cp-bf-slot__gh";
          tag.innerHTML = ghSunSvg + "<span>" + esc(label) + "</span>";
          btns[i].appendChild(tag);
        }
        bfGhPublishSelected2();
      });
    }, showBookingSlots2 = function(dateStr) {
      const slotsDiv = document.getElementById("cp-bf-book-slots");
      const slotList = document.getElementById("cp-bf-book-slot-list");
      var dateLabel = document.getElementById("cp-bf-book-date-label");
      if (!slotsDiv || !slotList) return;
      const d = /* @__PURE__ */ new Date(dateStr + "T00:00:00");
      const options = { weekday: "long", month: "long", day: "numeric" };
      if (dateLabel)
        dateLabel.textContent = d.toLocaleDateString(
          "en-US",
          options
        );
      const slots = generateSlots2(dateStr);
      slotList.innerHTML = "";
      bfGhSeq++;
      if (!slots.length) {
        slotList.innerHTML = '<p style="color:#525252;font-size:13px;">No time slots available for this date.</p>';
        slotsDiv.style.display = "";
        return;
      }
      for (let i = 0; i < slots.length; i++) {
        (function(slot) {
          const btn = document.createElement("button");
          btn.type = "button";
          btn.className = "cp-bf-slot";
          btn.setAttribute("data-time", slot.value);
          const lab = document.createElement("span");
          lab.className = "cp-bf-slot__t";
          lab.textContent = slot.label;
          btn.appendChild(lab);
          btn.onclick = function() {
            const prevSel = slotList.querySelectorAll(
              ".cp-bf-slot.selected"
            );
            for (let j = 0; j < prevSel.length; j++)
              prevSel[j].classList.remove("selected");
            btn.classList.add("selected");
            selectedSlot = {
              start: slot.value,
              end: slot.end || "",
              label: slot.label
            };
            document.getElementById("cp-bf-book-time").value = slot.value;
            const nextBtn = document.querySelector(
              "#cp-bf-step-booking .cp-bf-next"
            );
            if (nextBtn) nextBtn.disabled = false;
            bfGhPublishSelected2();
            if (typeof fillBookingContractClientMacros === "function")
              fillBookingContractClientMacros();
          };
          slotList.appendChild(btn);
        })(slots[i]);
      }
      slotsDiv.style.display = "";
      bfGhPublishSelected2();
      if (ghOn) bfGhTagSlots2(dateStr, slotList, bfGhSeq);
    };
    var bfApplyBookingDurationStep = bfApplyBookingDurationStep2, asList = asList2, studioBookedSlots = studioBookedSlots2, typeBookedDates = typeBookedDates2, blockedAllDayDates = blockedAllDayDates2, blockedTimedIntervals = blockedTimedIntervals2, minBookMonth = minBookMonth2, maxBookMonth = maxBookMonth2, countBookingsOnDate = countBookingsOnDate2, isSlotBooked = isSlotBooked2, isDateAvailable = isDateAvailable2, hoursForDate = hoursForDate2, generateSlots = generateSlots2, renderBookingCalendar = renderBookingCalendar2, bfGhWindowsFor = bfGhWindowsFor2, bfGhMinutes = bfGhMinutes2, bfGhPublishSelected = bfGhPublishSelected2, bfGhTagSlots = bfGhTagSlots2, showBookingSlots = showBookingSlots2;
    const st = C.sessionType;
    let calAvail = C.calendarAvailability;
    if (Object.prototype.toString.call(calAvail) !== "[object Array]")
      calAvail = [];
    const leadDays = parseInt(st.booking_notice_days, 10) || 0;
    let slotMins = bfEffectiveDurationMinutes();
    const bufferBefore = parseInt(st.buffer_before, 10) || 0;
    const bufferAfter = parseInt(st.buffer_after, 10) || 0;
    let slotStep = slotMins + bufferBefore + bufferAfter;
    if (!(slotStep > 0)) slotStep = slotMins > 0 ? slotMins : 60;
    const maxPerDay = parseInt(st.max_bookings_per_day, 10) || 0;
    const nativeAvailMap = {};
    const availDays = [];
    if (calAvail.length > 0) {
      for (let ai = 0; ai < calAvail.length; ai++) {
        const ar = calAvail[ai];
        if (String(ar.is_available) === "1") {
          nativeAvailMap[ar.day_of_week] = {
            start: ar.start_time || "09:00",
            end: ar.end_time || "17:00"
          };
        }
      }
      for (const gk in nativeAvailMap) availDays.push(gk);
    } else {
      ["monday", "tuesday", "wednesday", "thursday", "friday"].forEach(
        function(dn) {
          availDays.push(dn);
          nativeAvailMap[dn] = { start: "09:00", end: "17:00" };
        }
      );
    }
    const availExt = window.cpBfAvailability ? window.cpBfAvailability.forType(st, {
      calAvail,
      availDays,
      nativeAvailMap
    }) : null;
    const offerStart = availExt ? availExt.offerStart : "";
    const offerEnd = availExt ? availExt.offerEnd : "";
    let bookMonth = /* @__PURE__ */ new Date();
    bookMonth.setDate(1);
    bookMonth.setHours(0, 0, 0, 0);
    (function jumpToOfferMonth() {
      const todayStr = bfSiteClock().todayStr;
      if (offerEnd && offerEnd < todayStr) return;
      const minM = minBookMonth2();
      if (bookMonth < minM) bookMonth = minM;
      const maxM = maxBookMonth2();
      if (maxM && bookMonth > maxM) bookMonth = maxM;
    })();
    const dayMap = [
      "sunday",
      "monday",
      "tuesday",
      "wednesday",
      "thursday",
      "friday",
      "saturday"
    ];
    const monthNames = [
      "January",
      "February",
      "March",
      "April",
      "May",
      "June",
      "July",
      "August",
      "September",
      "October",
      "November",
      "December"
    ];
    const dayLabels = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];
    const ghSunSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4" stroke="currentColor" stroke-width="1.75"/><path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>';
    const ghOn = !!(C.goldenHourHelper && C.goldenHourStrings);
    var bfGhCache = {};
    var bfGhSeq = 0;
    var prevBtn = document.getElementById("cp-bf-book-prev");
    var nextMonBtn = document.getElementById("cp-bf-book-next");
    if (prevBtn)
      prevBtn.onclick = function() {
        bookMonth.setMonth(bookMonth.getMonth() - 1);
        const minM = minBookMonth2();
        if (bookMonth < minM) bookMonth = minM;
        renderBookingCalendar2();
      };
    if (nextMonBtn)
      nextMonBtn.onclick = function() {
        bookMonth.setMonth(bookMonth.getMonth() + 1);
        const maxM = maxBookMonth2();
        if (maxM && bookMonth > maxM) bookMonth = maxM;
        renderBookingCalendar2();
      };
    cpBfRefreshBookingDurationView = function() {
      const prev = slotMins;
      bfApplyBookingDurationStep2();
      if (prev !== slotMins) renderBookingCalendar2();
    };
    bfApplyBookingDurationStep2();
    renderBookingCalendar2();
    bfRerenderBooking = function() {
      bfApplyBookingDurationStep2();
      renderBookingCalendar2();
    };
    bfSelectBookingSlot = function(dateStr, timeStr) {
      const p = String(dateStr || "").split("-");
      if (p.length !== 3) return false;
      const target = new Date(
        parseInt(p[0], 10),
        parseInt(p[1], 10) - 1,
        1
      );
      const minM = minBookMonth2();
      const maxM = maxBookMonth2();
      if (target < minM || maxM && target > maxM) return false;
      bookMonth = target;
      bfApplyBookingDurationStep2();
      renderBookingCalendar2();
      const dayEl = document.querySelector(
        '#cp-bf-book-grid .cp-bf-cal-day[data-date="' + dateStr + '"]'
      );
      if (!dayEl) return false;
      dayEl.click();
      if (!timeStr) return false;
      const slotBtn = document.querySelector(
        '#cp-bf-book-slot-list .cp-bf-slot[data-time="' + String(timeStr).replace(/[^0-9:]/g, "") + '"]'
      );
      if (!slotBtn) return false;
      slotBtn.click();
      return true;
    };
  }
  const startBtn = document.getElementById("cp-bf-start-btn");
  if (!C.loggedIn && startBtn) {
    const _idFields = document.querySelectorAll(
      "#cp-bf-step-ident .cp-bf-input[required]"
    );
    const _checkIdent = function() {
      let ok = true;
      for (let i = 0; i < _idFields.length; i++) {
        if (!_idFields[i].value.trim()) ok = false;
      }
      startBtn.disabled = !ok;
    };
    for (let k = 0; k < _idFields.length; k++) {
      _idFields[k].addEventListener("input", _checkIdent);
      _idFields[k].addEventListener("change", _checkIdent);
      _idFields[k].addEventListener("blur", _checkIdent);
      _idFields[k].addEventListener("keyup", _checkIdent);
    }
    _checkIdent();
    setTimeout(_checkIdent, 600);
    setTimeout(_checkIdent, 2e3);
  }
  if (C.contractAtCheckout) {
    const sigEl = document.getElementById("cp-bf-signature");
    const agreeEl = document.getElementById("cp-bf-agree");
    const contNextBtn = document.querySelector(
      "#cp-bf-step-contract .cp-bf-next"
    );
    if (sigEl && agreeEl && contNextBtn) {
      let checkContract2 = function() {
        contNextBtn.disabled = !(sigEl.value.trim().length > 1 && agreeEl.checked && !!window.cpBfContract && window.cpBfContract.ready());
      };
      var checkContract = checkContract2;
      sigEl.addEventListener("input", checkContract2);
      agreeEl.addEventListener("change", checkContract2);
      document.addEventListener("cp-bf-contract-ready", checkContract2);
    }
    const _ccIds = [
      "cp-bf-fname",
      "cp-bf-lname",
      "cp-bf-email",
      "cp-bf-phone"
    ];
    for (let cc = 0; cc < _ccIds.length; cc++) {
      const _ccEl = document.getElementById(_ccIds[cc]);
      if (_ccEl) {
        _ccEl.addEventListener("input", function() {
          if (typeof currentStep !== "undefined" && currentStep === "contract")
            fillBookingContractClientMacros();
        });
      }
    }
  }
  if ($root) {
    $root.addEventListener("input", function() {
      evaluateConditions();
    });
    $root.addEventListener("change", function() {
      evaluateConditions();
    });
  }
  if (C.appointmentStepActive) {
    let apptBlockedDates2 = function() {
      const raw = C.blockedDates || [];
      if (Object.prototype.toString.call(raw) === "[object Object]") {
        const out = [];
        for (const k in raw) {
          if (Object.prototype.hasOwnProperty.call(raw, k))
            out.push(raw[k]);
        }
        return out;
      }
      return raw;
    }, apptStudioSlots2 = function() {
      const d = C.bookedData || { dates: [], slots: [] };
      return d.slots || [];
    }, apptIsDateAvailable2 = function(dateObj) {
      const today = new Date(bfSiteClock().today.getTime());
      if (dateObj < today) return false;
      const dn = apptDayMap[dateObj.getDay()];
      if (apptAvailDays.indexOf(dn) < 0) return false;
      const ds = dateObj.getFullYear() + "-" + String(dateObj.getMonth() + 1).padStart(2, "0") + "-" + String(dateObj.getDate()).padStart(2, "0");
      const apptBlocked = apptBlockedDates2();
      for (let bi = 0; bi < apptBlocked.length; bi++) {
        if (apptBlocked[bi] === ds) return false;
      }
      return true;
    }, renderCalendar2 = function() {
      const $grid = document.getElementById("cp-bf-cal-grid");
      const $month = document.getElementById("cp-bf-cal-month");
      if (!$grid || !$month) return;
      $grid.innerHTML = "";
      $month.textContent = MONTH_NAMES[viewMonth.getMonth()] + " " + viewMonth.getFullYear();
      DAY_NAMES.forEach(function(d) {
        const h = document.createElement("div");
        h.className = "cp-bf-cal-head";
        h.textContent = d;
        $grid.appendChild(h);
      });
      const y = viewMonth.getFullYear();
      const m = viewMonth.getMonth();
      const firstDay = new Date(y, m, 1).getDay();
      const daysInMonth = new Date(y, m + 1, 0).getDate();
      const today = new Date(bfSiteClock().today.getTime());
      for (let i = 0; i < firstDay; i++) {
        const empty = document.createElement("div");
        empty.className = "cp-bf-cal-day empty";
        $grid.appendChild(empty);
      }
      for (let d = 1; d <= daysInMonth; d++) {
        const dayEl = document.createElement("div");
        dayEl.className = "cp-bf-cal-day";
        dayEl.textContent = d;
        const dateObj = new Date(y, m, d);
        if (!apptIsDateAvailable2(dateObj)) {
          dayEl.classList.add("disabled");
        } else {
          dayEl.dataset.date = y + "-" + String(m + 1).padStart(2, "0") + "-" + String(d).padStart(2, "0");
          dayEl.addEventListener("click", function() {
            $grid.querySelectorAll(".cp-bf-cal-day.selected").forEach(function(el) {
              el.classList.remove("selected");
            });
            this.classList.add("selected");
            selectedDate = this.dataset.date;
            document.getElementById("cp-bf-appt-date").value = selectedDate;
            apptClearSlot2();
            renderTimeSlots2();
          });
        }
        if (dateObj.getTime() === today.getTime())
          dayEl.classList.add("today");
        $grid.appendChild(dayEl);
      }
    }, renderTimeSlots2 = function() {
      const $slots = document.getElementById("cp-bf-timeslots");
      $slots.innerHTML = "";
      if (!selectedDate) {
        $slots.innerHTML = '<p class="cp-bf-timeslots__hint">Select a date to see available times</p>';
        return;
      }
      const dateObj = /* @__PURE__ */ new Date(selectedDate + "T00:00:00");
      const dn = apptDayMap[dateObj.getDay()];
      const dayAvail = apptAvailMap[dn] || {
        start: "09:00",
        end: "17:00"
      };
      const slots = generateTimeSlots2(
        dayAvail.start,
        dayAvail.end,
        apptSlotMins
      );
      if (!slots.length) {
        $slots.innerHTML = '<p class="cp-bf-timeslots__hint">No available times for this date</p>';
        return;
      }
      slots.forEach(function(slot) {
        let isBooked = false;
        const slotStartMins = parseInt(slot.start.split(":")[0], 10) * 60 + parseInt(slot.start.split(":")[1], 10);
        const bookedSlots = apptStudioSlots2();
        for (let si = 0; si < bookedSlots.length; si++) {
          const bs = bookedSlots[si];
          if (bs.date !== selectedDate) continue;
          const tp = (bs.time || "").split(":");
          const bStart = parseInt(tp[0], 10) * 60 + parseInt(tp[1] || 0, 10);
          const bEnd = bStart + (parseInt(bs.duration, 10) || 60);
          const sEnd = slotStartMins + apptSlotMins;
          if (slotStartMins - apptBufBefore < bEnd + apptBufAfter && sEnd + apptBufAfter > bStart - apptBufBefore) {
            isBooked = true;
            break;
          }
        }
        if (!isBooked) {
          const apptIvs = C.blockedIntervals || [];
          const sEndBusy = slotStartMins + apptSlotMins;
          for (let aj = 0; aj < apptIvs.length; aj++) {
            const aiv = apptIvs[aj];
            if (!aiv || aiv.date !== selectedDate) continue;
            if (slotStartMins - apptBufBefore < aiv.end && sEndBusy + apptBufAfter > aiv.start) {
              isBooked = true;
              break;
            }
          }
        }
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = "cp-bf-slot" + (isBooked ? " taken" : "");
        btn.textContent = slot.label;
        btn.dataset.start = slot.start;
        btn.dataset.end = slot.end;
        if (!isBooked) {
          btn.addEventListener("click", function() {
            $slots.querySelectorAll(".cp-bf-slot.selected").forEach(function(el) {
              el.classList.remove("selected");
            });
            btn.classList.add("selected");
            selectedSlot = slot;
            document.getElementById("cp-bf-appt-slot").value = slot.start;
            document.getElementById("cp-bf-appt-slot-end").value = slot.end;
            const nextBtn = document.querySelector(
              "#cp-bf-step-appointment .cp-bf-next"
            );
            if (nextBtn) nextBtn.disabled = false;
            if (typeof fillBookingContractClientMacros === "function")
              fillBookingContractClientMacros();
          });
        }
        $slots.appendChild(btn);
      });
    }, generateTimeSlots2 = function(startTime, endTime, slotMins) {
      const sp = startTime.split(":"), ep = endTime.split(":");
      const startMins = parseInt(sp[0], 10) * 60 + parseInt(sp[1] || 0, 10);
      const endMins = parseInt(ep[0], 10) * 60 + parseInt(ep[1] || 0, 10);
      const slots = [];
      for (let m = startMins; m + slotMins <= endMins; m += apptSlotStep) {
        const sh = Math.floor(m / 60), sm = m % 60;
        const eh = Math.floor((m + slotMins) / 60), em = (m + slotMins) % 60;
        const startStr = String(sh).padStart(2, "0") + ":" + String(sm).padStart(2, "0");
        const endStr = String(eh).padStart(2, "0") + ":" + String(em).padStart(2, "0");
        slots.push({
          label: formatTime2(sh, sm) + " - " + formatTime2(eh, em),
          start: startStr,
          end: endStr
        });
      }
      return slots;
    }, formatTime2 = function(h, m) {
      const ampm = h >= 12 ? "PM" : "AM";
      const h12 = h % 12 || 12;
      return h12 + ":" + String(m).padStart(2, "0") + " " + ampm;
    }, apptClearSlot2 = function() {
      selectedSlot = null;
      const s1 = document.getElementById("cp-bf-appt-slot");
      const s2 = document.getElementById("cp-bf-appt-slot-end");
      if (s1) s1.value = "";
      if (s2) s2.value = "";
      const nb = document.querySelector(
        "#cp-bf-step-appointment .cp-bf-next"
      );
      if (nb) nb.disabled = true;
    }, apptChangeMonth2 = function(delta) {
      viewMonth.setMonth(viewMonth.getMonth() + delta);
      selectedDate = null;
      const d1 = document.getElementById("cp-bf-appt-date");
      if (d1) d1.value = "";
      apptClearSlot2();
      const ts = document.getElementById("cp-bf-timeslots");
      if (ts) renderTimeSlots2();
      refreshCalendarData(function() {
        renderCalendar2();
      });
    };
    var apptBlockedDates = apptBlockedDates2, apptStudioSlots = apptStudioSlots2, apptIsDateAvailable = apptIsDateAvailable2, renderCalendar = renderCalendar2, renderTimeSlots = renderTimeSlots2, generateTimeSlots = generateTimeSlots2, formatTime = formatTime2, apptClearSlot = apptClearSlot2, apptChangeMonth = apptChangeMonth2;
    let apptAvail = C.calendarAvailability;
    if (Object.prototype.toString.call(apptAvail) !== "[object Array]")
      apptAvail = [];
    const apptSlotMins = parseInt(C.settings.slot_duration, 10) || 60;
    const apptBufBefore = parseInt(C.settings.buffer_before, 10) || 0;
    const apptBufAfter = parseInt(C.settings.buffer_after, 10) || 0;
    let apptSlotStep = apptSlotMins + apptBufBefore + apptBufAfter;
    if (!(apptSlotStep > 0))
      apptSlotStep = apptSlotMins > 0 ? apptSlotMins : 60;
    const apptAvailMap = {};
    let apptAvailDays = [];
    if (apptAvail.length > 0) {
      for (let _ai = 0; _ai < apptAvail.length; _ai++) {
        const _ar = apptAvail[_ai];
        if (String(_ar.is_available) === "1") {
          apptAvailMap[_ar.day_of_week] = {
            start: _ar.start_time || "09:00",
            end: _ar.end_time || "17:00"
          };
          apptAvailDays.push(_ar.day_of_week);
        }
      }
    }
    if (apptAvailDays.length === 0) {
      apptAvailDays = [
        "monday",
        "tuesday",
        "wednesday",
        "thursday",
        "friday"
      ];
      for (let _di = 0; _di < apptAvailDays.length; _di++) {
        apptAvailMap[apptAvailDays[_di]] = {
          start: "09:00",
          end: "17:00"
        };
      }
    }
    const apptDayMap = [
      "sunday",
      "monday",
      "tuesday",
      "wednesday",
      "thursday",
      "friday",
      "saturday"
    ];
    document.getElementById("cp-bf-cal-prev").addEventListener("click", function() {
      apptChangeMonth2(-1);
    });
    document.getElementById("cp-bf-cal-next").addEventListener("click", function() {
      apptChangeMonth2(1);
    });
    renderCalendar2();
    bfRerenderAppt = function(slotLost) {
      if (!selectedDate) renderCalendar2();
      else if (slotLost) {
        apptClearSlot2();
        renderTimeSlots2();
      }
    };
  }
  if (C.bookingPaymentMode) {
    C.settings.booking_payment_mode = C.bookingPaymentMode;
  }
  if (C.bookingUsdOnly) {
    C.settings.payment_currency = "USD";
  }
  var sessionBaseJs = parseFloat(
    C.sessionBasePrice != null ? C.sessionBasePrice : C.settings.session_base_price
  ) || 0;
  let retainerOnlyJs = parseFloat(
    C.settings.retainer_checkout_amount != null ? C.settings.retainer_checkout_amount : C.settings.payment_amount
  ) || 0;
  let retainerBase = parseFloat(C.settings.payment_amount) || 0;
  let cpnOriginalAmt = retainerBase;
  let cpnCurrency = C.bookingUsdOnly ? "USD" : C.settings.payment_currency || "USD";
  function bfAddonLines() {
    const out = [];
    (C.addonItems || []).forEach(function(a) {
      const qty = bfAddonQtyFor(a.id, a.max_qty);
      if (qty > 0) out.push(qty * (parseFloat(a.price) || 0));
    });
    return out;
  }
  function bfGetAddonSum() {
    const sum = bfAddonLines().reduce(function(t, v) {
      return t + v;
    }, 0);
    return Math.round(Math.max(0, sum) * 100) / 100;
  }
  function bfSyncBookingAddonsJson() {
    const hid = document.getElementById("cp-bf-booking-addons-json");
    if (!hid) return;
    const sel = [];
    (C.addonItems || []).forEach(function(a) {
      const qty = bfAddonQtyFor(a.id, a.max_qty);
      if (qty > 0) sel.push({ id: String(a.id || ""), qty });
    });
    hid.value = JSON.stringify(sel);
  }
  function bfPaySummary() {
    const rco = parseFloat(C.settings.retainer_checkout_amount);
    return window.cpBfPaySummary({
      mode: C.settings.booking_payment_mode || "retainer",
      base: sessionBaseJs,
      addons: bfAddonLines(),
      retainer: isNaN(rco) ? retainerOnlyJs : rco,
      rate: C.bookingSessionTaxesEnabled ? C.bookingSalesTaxRatePercent : 0,
      pct: cpnAppliedPct,
      applies: cpnAppliedApplies
    });
  }
  function bfSyncPaymentBaseFromAddons() {
    const sum = bfPaySummary();
    cpnOriginalAmt = sum.original;
    C.settings.payment_amount = cpnOriginalAmt;
    const origEl = document.getElementById("cp-bf-original-amount");
    if (origEl) origEl.textContent = bfMoney(sum.today_pre);
    const taxRow = document.getElementById("cp-bf-row-tax");
    const taxEl = document.getElementById("cp-bf-tax-amount");
    if (taxRow && taxEl) {
      taxRow.style.display = sum.today_tax > 0 ? "" : "none";
      taxEl.textContent = bfMoney(sum.today_tax);
    }
    if (typeof updatePaymentSummary === "function")
      updatePaymentSummary();
  }
  function bfOnAddonFieldsChanged() {
    if (window.cpBfAddonPicker)
      window.cpBfAddonPicker.refresh(bfGetAddonSum());
    bfSyncBookingAddonsJson();
    bfSyncPaymentBaseFromAddons();
    if (typeof cpBfRefreshBookingDurationView === "function")
      cpBfRefreshBookingDurationView();
  }
  function bfBuildAddonFields() {
    const wrap = document.getElementById("cp-bf-addon-fields");
    if (!wrap || !C.addonItems || !C.addonItems.length) {
      if (C.mode === "photographer") {
        bfSyncPaymentBaseFromAddons();
      }
      return;
    }
    if (!window.cpBfAddonPicker) return;
    window.cpBfAddonPicker.build(wrap, C.addonItems, {
      sym: CSYM,
      esc,
      onChange: bfOnAddonFieldsChanged
    });
    bfOnAddonFieldsChanged();
  }
  var cpnAppliedPct = 0;
  var cpnAppliedApplies = "";
  var gcAppliedId = "";
  var gcAppliedBalance = 0;
  var gcAppliedCode = "";
  function calcEffective() {
    let afterCoupon = cpnOriginalAmt;
    const bpm = C.settings.booking_payment_mode || "retainer";
    const cpnHit = cpnAppliedPct > 0 && (cpnAppliedApplies === "both" || cpnAppliedApplies === "retainer" && bpm !== "pay_in_full" || cpnAppliedApplies === "session" && bpm === "pay_in_full");
    if (cpnHit) {
      afterCoupon = cpnOriginalAmt * (1 - cpnAppliedPct / 100);
      if (bpm === "pay_in_full")
        afterCoupon = bfPaySummary().session_total;
    }
    afterCoupon = Math.round(Math.max(0, afterCoupon) * 100) / 100;
    let gcDeduct = 0;
    if (gcAppliedId && gcAppliedBalance > 0) {
      gcDeduct = Math.min(gcAppliedBalance, afterCoupon);
    }
    const finalAmt = Math.round(Math.max(0, afterCoupon - gcDeduct) * 100) / 100;
    return {
      afterCoupon,
      gcDeduct,
      final: finalAmt
    };
  }
  function bfRemainingBeforeSession() {
    return C.mode === "photographer" ? bfPaySummary().balance : 0;
  }
  function updatePaymentSummary() {
    const e = calcEffective();
    const rowDisc = document.getElementById("cp-bf-row-discount");
    const rowTotal = document.getElementById("cp-bf-row-total");
    const discAmt = document.getElementById("cp-bf-discount-amount");
    const discLabel = document.getElementById("cp-bf-discount-label");
    const finalEl = document.getElementById("cp-bf-final-amount");
    const origEl = document.getElementById("cp-bf-original-amount");
    if (!rowDisc || !rowTotal || !discAmt || !discLabel || !finalEl || !origEl)
      return;
    const couponDisc = cpnOriginalAmt - e.afterCoupon;
    if (cpnAppliedPct > 0 && couponDisc > 0) {
      rowDisc.style.display = "";
      discLabel.textContent = "Coupon (" + cpnAppliedPct + "% off)";
      discAmt.textContent = "-" + bfMoney(couponDisc);
    } else {
      rowDisc.style.display = "none";
    }
    let gcRow = document.getElementById("cp-bf-row-gc");
    if (!gcRow) {
      gcRow = document.createElement("div");
      gcRow.id = "cp-bf-row-gc";
      gcRow.className = "cp-bf-payment-row cp-bf-coupon-row";
      gcRow.innerHTML = '<span id="cp-bf-gc-label">Gift card</span><strong id="cp-bf-gc-amount" style="color:#7c3aed">-' + CSYM + "0.00</strong>";
      rowTotal.parentNode.insertBefore(gcRow, rowTotal);
    }
    if (e.gcDeduct > 0) {
      gcRow.style.display = "";
      document.getElementById("cp-bf-gc-label").textContent = "Gift card (" + gcAppliedCode + ")";
      document.getElementById("cp-bf-gc-amount").textContent = "-" + bfMoney(e.gcDeduct);
    } else {
      gcRow.style.display = "none";
    }
    rowTotal.style.display = "";
    finalEl.textContent = bfMoney(e.final) + " " + cpnCurrency;
    const heroEl = document.getElementById("cp-bf-panel-amount");
    if (heroEl) heroEl.textContent = finalEl.textContent;
    const mountAmt = document.getElementById("cp-bf-pay-mount-amount");
    if (mountAmt) mountAmt.textContent = bfMoney(e.final);
    const nothingDue = !(e.final > 9e-3);
    const gwHead = document.getElementById("cp-bf-panel-gw");
    if (gwHead) gwHead.style.display = nothingDue ? "none" : "";
    const secureLine = document.getElementById("cp-bf-panel-secure");
    if (secureLine) secureLine.style.display = nothingDue ? "none" : "";
    const remain = bfRemainingBeforeSession();
    const remainRow = document.getElementById("cp-bf-row-remaining");
    const remainAmt = document.getElementById("cp-bf-remaining-amount");
    const remainHint = document.getElementById("cp-bf-remaining-hint");
    const heroNote = document.getElementById("cp-bf-panel-note");
    if (remainRow && remainAmt) {
      if (remain > 9e-3) {
        remainRow.style.display = "";
        remainAmt.textContent = bfMoney(remain);
        if (remainHint) remainHint.style.display = "";
        if (heroNote) heroNote.style.display = "";
      } else {
        remainRow.style.display = "none";
        if (remainHint) remainHint.style.display = "none";
        if (heroNote) heroNote.style.display = "none";
      }
    }
    const gcDeductEl = document.getElementById("cp-bf-gc-deduct");
    if (gcDeductEl) gcDeductEl.value = e.gcDeduct.toFixed(2);
    renderPaymentButton();
  }
  const cpnApplyBtn = document.getElementById("cp-bf-coupon-apply-btn");
  const cpnInput = document.getElementById("cp-bf-coupon-code");
  const cpnMsg = document.getElementById("cp-bf-coupon-msg");
  const cpnAppliedBox = document.getElementById("cp-bf-coupon-applied");
  var cpnAppliedText = document.getElementById("cp-bf-coupon-applied-text");
  const cpnInputWrap = document.getElementById("cp-bf-coupon-input-wrap");
  const cpnRemoveBtn = document.getElementById("cp-bf-coupon-remove");
  if (cpnApplyBtn) {
    cpnApplyBtn.onclick = function() {
      const code = (cpnInput.value || "").trim().toUpperCase();
      if (!code) {
        cpnMsg.style.display = "";
        cpnMsg.style.color = "#dc2626";
        cpnMsg.textContent = "Please enter a coupon code.";
        return;
      }
      cpnApplyBtn.disabled = true;
      cpnApplyBtn.textContent = "Checking...";
      const body = new FormData();
      body.append("action", "mankai_coupon_validate");
      body.append("nonce", C.nonce);
      body.append("coupon_code", code);
      bfPost(body).then(function(resp) {
        cpnApplyBtn.disabled = false;
        cpnApplyBtn.textContent = "Apply";
        if (resp.success) {
          const d = resp.data;
          cpnAppliedPct = parseFloat(d.discount_pct);
          cpnAppliedApplies = d.applies_to;
          document.getElementById("cp-bf-coupon-id").value = d.coupon_id;
          document.getElementById("cp-bf-coupon-pct").value = d.discount_pct;
          document.getElementById(
            "cp-bf-coupon-applies"
          ).value = d.applies_to;
          cpnMsg.style.display = "none";
          cpnInputWrap.style.display = "none";
          cpnAppliedBox.style.display = "";
          cpnAppliedText.textContent = d.code + " applied: " + d.discount_pct + "% off" + (d.applies_to === "both" ? " (retainer + session)" : d.applies_to === "session" ? " (session price)" : " (retainer)");
          updatePaymentSummary();
        } else {
          cpnMsg.style.display = "";
          cpnMsg.style.color = "#dc2626";
          cpnMsg.textContent = resp.data && resp.data.message || "Invalid coupon.";
        }
      }).catch(function() {
        cpnApplyBtn.disabled = false;
        cpnApplyBtn.textContent = "Apply";
        cpnMsg.style.display = "";
        cpnMsg.style.color = "#dc2626";
        cpnMsg.textContent = bfT(
          "server",
          "Something went wrong. Please try again."
        );
      });
    };
  }
  if (cpnRemoveBtn) {
    cpnRemoveBtn.onclick = function() {
      cpnAppliedPct = 0;
      cpnAppliedApplies = "";
      document.getElementById("cp-bf-coupon-id").value = "";
      document.getElementById("cp-bf-coupon-pct").value = "0";
      document.getElementById("cp-bf-coupon-applies").value = "";
      cpnInputWrap.style.display = "";
      cpnAppliedBox.style.display = "none";
      cpnInput.value = "";
      cpnMsg.style.display = "none";
      updatePaymentSummary();
    };
  }
  const gcApplyBtn = document.getElementById("cp-bf-gc-apply-btn");
  const gcInput = document.getElementById("cp-bf-gc-code");
  const gcMsg = document.getElementById("cp-bf-gc-msg");
  const gcAppliedBox = document.getElementById("cp-bf-gc-applied");
  const gcAppliedText = document.getElementById("cp-bf-gc-applied-text");
  const gcInputWrap = document.getElementById("cp-bf-gc-input-wrap");
  const gcRemoveBtn = document.getElementById("cp-bf-gc-remove");
  if (gcApplyBtn) {
    gcApplyBtn.onclick = function() {
      const code = (gcInput.value || "").trim().toUpperCase();
      if (!code) {
        gcMsg.style.display = "";
        gcMsg.style.color = "#dc2626";
        gcMsg.textContent = "Please enter a gift card code.";
        return;
      }
      gcApplyBtn.disabled = true;
      gcApplyBtn.textContent = "Checking...";
      const body = new FormData();
      body.append("action", "mankai_gc_validate");
      body.append("nonce", C.nonce);
      body.append("gc_code", code);
      body.append(
        "expected_currency",
        C.settings && C.settings.payment_currency ? String(C.settings.payment_currency) : "USD"
      );
      bfPost(body).then(function(resp) {
        gcApplyBtn.disabled = false;
        gcApplyBtn.textContent = "Apply";
        if (resp.success) {
          const d = resp.data;
          gcAppliedId = d.card_id;
          const hasGcBalance = typeof d.balance === "number" && !isNaN(d.balance);
          gcAppliedBalance = hasGcBalance ? parseFloat(d.balance) : 0;
          gcAppliedCode = d.code;
          document.getElementById("cp-bf-gc-id").value = d.card_id;
          document.getElementById("cp-bf-gc-balance").value = hasGcBalance ? String(d.balance) : "0";
          gcMsg.style.display = "none";
          gcInputWrap.style.display = "none";
          gcAppliedBox.style.display = "";
          const gcSym = typeof window.CP_BF_CURR_SYM === "string" && window.CP_BF_CURR_SYM ? window.CP_BF_CURR_SYM : "$";
          gcAppliedText.textContent = d.code + (hasGcBalance ? " applied (balance: " + gcSym + window.cpBfMoney(gcAppliedBalance) + ")" : " applied");
          updatePaymentSummary();
        } else {
          gcMsg.style.display = "";
          gcMsg.style.color = "#dc2626";
          gcMsg.textContent = resp.data && resp.data.message || "Invalid gift card.";
        }
      }).catch(function() {
        gcApplyBtn.disabled = false;
        gcApplyBtn.textContent = "Apply";
        gcMsg.style.display = "";
        gcMsg.style.color = "#dc2626";
        gcMsg.textContent = bfT(
          "server",
          "Something went wrong. Please try again."
        );
      });
    };
  }
  if (gcRemoveBtn) {
    gcRemoveBtn.onclick = function() {
      gcAppliedId = "";
      gcAppliedBalance = 0;
      gcAppliedCode = "";
      document.getElementById("cp-bf-gc-id").value = "";
      document.getElementById("cp-bf-gc-balance").value = "0";
      document.getElementById("cp-bf-gc-deduct").value = "0";
      gcInputWrap.style.display = "";
      gcAppliedBox.style.display = "none";
      gcInput.value = "";
      gcMsg.style.display = "none";
      updatePaymentSummary();
    };
  }
  var ppButtonContainer = document.getElementById("cp-bf-paypal-container");
  var activeGateway = C.activeGateway || "paypal";
  var _cpBfPpPollId = null;
  var _bfRefreshDone = false;
  var _bfRenderGen = 0;
  var _bfRenderQueued = false;
  var _bfPpButtons = null;
  function renderPaymentButton() {
    if (_bfRenderQueued) return;
    _bfRenderQueued = true;
    setTimeout(function() {
      _bfRenderQueued = false;
      bfRenderPaymentNow();
    }, 0);
  }
  function bfSetPayMountMode(sdk) {
    const mount = document.getElementById("cp-bf-pay-mount");
    if (mount) mount.classList.toggle("is-sdk", !!sdk);
  }
  function bfDestroyPayPalButtons() {
    if (_cpBfPpPollId !== null) {
      clearInterval(_cpBfPpPollId);
      _cpBfPpPollId = null;
    }
    if (_bfPpButtons) {
      try {
        if (typeof _bfPpButtons.close === "function") {
          _bfPpButtons.close();
        }
      } catch (e) {
      }
      _bfPpButtons = null;
    }
  }
  function bfRenderPaymentNow() {
    const gen = ++_bfRenderGen;
    if (!_bfRefreshDone && C.mode === "photographer" && C.sessionTypeKey) {
      _bfRefreshDone = true;
      const fd = new FormData();
      fd.append("action", "mankai_bf_refresh_payment_config");
      fd.append("_cp_bf_nonce", C.nonce);
      fd.append("mode", C.mode);
      fd.append("session_type_key", C.sessionTypeKey);
      bfPost(fd).then(function(resp) {
        if (resp.success && resp.data && resp.data.changed) {
          const d = resp.data;
          if (C.bookingUsdOnly) {
            d.payment_currency = "USD";
          }
          C.settings.booking_payment_mode = d.booking_payment_mode;
          C.bookingPaymentMode = d.booking_payment_mode;
          C.settings.payment_amount = d.payment_amount;
          C.settings.payment_label = d.payment_label;
          C.settings.payment_enabled = d.payment_enabled;
          C.settings.payment_currency = d.payment_currency;
          C.settings.retainer_checkout_amount = d.retainer_checkout_amount;
          C.settings.session_base_price = d.session_base_price;
          C.sessionBasePrice = d.session_base_price;
          sessionBaseJs = parseFloat(d.session_base_price) || 0;
          retainerOnlyJs = parseFloat(
            d.retainer_checkout_amount != null ? d.retainer_checkout_amount : d.payment_amount
          ) || 0;
          retainerBase = parseFloat(d.payment_amount) || 0;
          cpnOriginalAmt = retainerBase;
          cpnCurrency = C.bookingUsdOnly ? "USD" : d.payment_currency || cpnCurrency;
          if (C.bookingUsdOnly) {
            C.settings.payment_currency = "USD";
          }
          bfSyncPaymentBaseFromAddons();
          const lbl = document.getElementById(
            "cp-bf-payment-label"
          );
          if (lbl) lbl.textContent = d.payment_label;
        }
        renderPaymentButton();
      }).catch(function() {
        renderPaymentButton();
      });
      return;
    }
    if (!C.settings.payment_enabled || cpnOriginalAmt <= 0) return;
    bfDestroyPayPalButtons();
    const e = calcEffective();
    if (e.final <= 0) {
      bfSetPayMountMode(false);
      if (ppButtonContainer) {
        ppButtonContainer.innerHTML = '<button type="button" id="cp-bf-free-submit" class="cp-bf-pay-cta" style="width:100%;padding:14px;background:var(--bf-accent,#16a34a);color:#fff;border:none;border-radius:8px;font-size:15px;font-weight:600;cursor:pointer;margin-top:8px">Submit (No Payment Required)</button>';
        document.getElementById("cp-bf-free-submit").onclick = function() {
          document.getElementById("cp-bf-payment-txn").value = e.gcDeduct > 0 ? "GC_COVERED" : "COUPON_100PCT";
          document.getElementById(
            "cp-bf-payment-status"
          ).value = "completed";
          paymentComplete = true;
          submitForm();
        };
      }
      return;
    }
    const gatewayReady = activeGateway === "stripe" ? C.stripeReady : !!C.paypalClientId;
    if (!gatewayReady) {
      bfSetPayMountMode(false);
      const gwName = activeGateway === "stripe" ? "Stripe" : "PayPal";
      if (ppButtonContainer)
        ppButtonContainer.innerHTML = '<div class="cp-bf-pay-notice" style="padding:16px;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;text-align:center;font-size:13px;font-weight:600;color:#991b1b;">' + gwName + " is not configured. Please contact the site administrator.</div>";
      return;
    }
    if (ppButtonContainer) ppButtonContainer.innerHTML = "";
    if (activeGateway === "stripe") {
      renderStripeButton();
    } else {
      renderPayPalButton(gen);
    }
  }
  function renderStripeButton() {
    if (!ppButtonContainer) return;
    bfSetPayMountMode(false);
    const eff = calcEffective();
    ppButtonContainer.innerHTML = '<button type="button" id="cp-bf-stripe-pay" class="cp-bf-pay-cta" style="width:100%;padding:14px;background:#635bff;color:#fff;border:none;border-radius:8px;font-size:15px;font-weight:700;cursor:pointer;margin-top:8px;display:inline-flex;align-items:center;justify-content:center;gap:8px;transition:background .15s;"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg> Pay ' + bfMoney(eff.final) + " with Card</button>";
    const stripeBtn = document.getElementById("cp-bf-stripe-pay");
    stripeBtn.onmouseenter = function() {
      this.style.background = "#4f46e5";
    };
    stripeBtn.onmouseleave = function() {
      this.style.background = "#635bff";
    };
    stripeBtn.onclick = function() {
      stripeBtn.disabled = true;
      stripeBtn.textContent = "Redirecting to Stripe\u2026";
      collectValues();
      if (typeof bfSyncBookingAddonsJson === "function")
        bfSyncBookingAddonsJson();
      const fd = new FormData();
      fd.append("action", "mankai_portal_stripe_booking_checkout");
      fd.append("_nonce", C.nonce);
      fd.append("hold_owner", bfHoldOwner());
      fd.append(
        "return_page",
        String(window.location.href).split("#")[0]
      );
      fd.append("amount", eff.final.toFixed(2));
      fd.append("currency", cpnCurrency);
      fd.append(
        "description",
        C.settings.payment_label || "Booking Payment"
      );
      fd.append("form_id", C.formId);
      fd.append("mode", C.mode);
      fd.append("session_type_key", C.sessionTypeKey);
      fd.append("form_post_id", C.formPostId);
      fd.append("field_values", JSON.stringify(fieldValues));
      if (!C.loggedIn) {
        fd.append(
          "client_fname",
          (document.getElementById("cp-bf-fname") || {}).value || ""
        );
        fd.append(
          "client_lname",
          (document.getElementById("cp-bf-lname") || {}).value || ""
        );
        fd.append(
          "client_email",
          (document.getElementById("cp-bf-email") || {}).value || ""
        );
        fd.append(
          "client_phone",
          (document.getElementById("cp-bf-phone") || {}).value || ""
        );
      }
      if (C.sessionType) {
        fd.append(
          "_cp_bf_book_date",
          (document.getElementById("cp-bf-book-date") || {}).value || ""
        );
        fd.append(
          "_cp_bf_book_time",
          (document.getElementById("cp-bf-book-time") || {}).value || ""
        );
        fd.append(
          "booking_addons",
          (document.getElementById(
            "cp-bf-booking-addons-json"
          ) || {}).value || "[]"
        );
      }
      if (C.appointmentStepActive) {
        fd.append(
          "appt_date",
          (document.getElementById("cp-bf-appt-date") || {}).value || ""
        );
        fd.append(
          "appt_slot",
          (document.getElementById("cp-bf-appt-slot") || {}).value || ""
        );
        fd.append(
          "appt_slot_end",
          (document.getElementById("cp-bf-appt-slot-end") || {}).value || ""
        );
      }
      if (C.contractAtCheckout && window.cpBfContract)
        window.cpBfContract.appendTo(fd);
      const _cpnId = (document.getElementById("cp-bf-coupon-id") || {}).value || "";
      if (_cpnId) {
        fd.append("coupon_id", _cpnId);
        fd.append(
          "coupon_code",
          (document.getElementById("cp-bf-coupon-code") || {}).value || ""
        );
        fd.append(
          "coupon_pct",
          (document.getElementById("cp-bf-coupon-pct") || {}).value || "0"
        );
        fd.append(
          "coupon_applies",
          (document.getElementById("cp-bf-coupon-applies") || {}).value || ""
        );
      }
      const _gcId = (document.getElementById("cp-bf-gc-id") || {}).value || "";
      if (_gcId) {
        fd.append("gc_id", _gcId);
        fd.append(
          "gc_balance",
          (document.getElementById("cp-bf-gc-balance") || {}).value || "0"
        );
        fd.append(
          "gc_deduct",
          (document.getElementById("cp-bf-gc-deduct") || {}).value || "0"
        );
      }
      bfDraftSave(true);
      bfEnsureFresh().then(function() {
        fd.set("_nonce", C.nonce);
        return bfPost(fd);
      }).then(function(resp) {
        if (resp.success && resp.data && resp.data.checkout_url) {
          window.location.href = resp.data.checkout_url;
        } else {
          stripeBtn.disabled = false;
          stripeBtn.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg> Pay ' + bfMoney(eff.final) + " with Card";
          const el = document.getElementById(
            "cp-bf-payment-error"
          );
          if (el) {
            el.style.display = "";
            el.textContent = resp.data && typeof resp.data === "string" ? resp.data : resp.data && resp.data.message ? resp.data.message : "Could not create checkout. Please try again.";
          }
        }
      }).catch(function() {
        stripeBtn.disabled = false;
        stripeBtn.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg> Pay ' + bfMoney(eff.final) + " with Card";
        const el = document.getElementById("cp-bf-payment-error");
        if (el) {
          el.style.display = "";
          el.textContent = bfT(
            "server",
            "Something went wrong. Please try again."
          );
        }
      });
    };
  }
  function bfCreateServerPayPalOrder() {
    collectValues();
    if (typeof bfSyncBookingAddonsJson === "function")
      bfSyncBookingAddonsJson();
    const fd = new FormData();
    fd.append("action", "mankai_bf_pp_create_order");
    fd.append("nonce", C.nonce);
    fd.append("mode", C.mode);
    fd.append("session_type_key", C.sessionTypeKey);
    fd.append("form_post_id", C.formPostId);
    if (!C.loggedIn) {
      fd.append(
        "client_email",
        (document.getElementById("cp-bf-email") || {}).value || ""
      );
    }
    fd.append("hold_owner", bfHoldOwner());
    const hp = document.getElementById("cp-bf-website-field");
    if (hp) {
      fd.append("cp_bf_hp", hp.value || "");
    }
    if (C.sessionType) {
      fd.append(
        "_cp_bf_book_date",
        (document.getElementById("cp-bf-book-date") || {}).value || ""
      );
      fd.append(
        "_cp_bf_book_time",
        (document.getElementById("cp-bf-book-time") || {}).value || ""
      );
      fd.append(
        "booking_addons",
        (document.getElementById("cp-bf-booking-addons-json") || {}).value || "[]"
      );
    }
    if (C.appointmentStepActive) {
      fd.append(
        "appt_date",
        (document.getElementById("cp-bf-appt-date") || {}).value || ""
      );
      fd.append(
        "appt_slot",
        (document.getElementById("cp-bf-appt-slot") || {}).value || ""
      );
      fd.append(
        "appt_slot_end",
        (document.getElementById("cp-bf-appt-slot-end") || {}).value || ""
      );
    }
    if (!C.loggedIn) {
      fd.append(
        "client_fname",
        (document.getElementById("cp-bf-fname") || {}).value || ""
      );
      fd.append(
        "client_lname",
        (document.getElementById("cp-bf-lname") || {}).value || ""
      );
      fd.append(
        "client_phone",
        (document.getElementById("cp-bf-phone") || {}).value || ""
      );
    }
    fd.append("form_id", C.formId);
    fd.append("field_values", JSON.stringify(fieldValues));
    if (C.contractAtCheckout && window.cpBfContract)
      window.cpBfContract.appendTo(fd);
    const cpnId = (document.getElementById("cp-bf-coupon-id") || {}).value || "";
    if (cpnId) {
      fd.append(
        "coupon_code",
        (document.getElementById("cp-bf-coupon-code") || {}).value || ""
      );
    }
    const gcId = (document.getElementById("cp-bf-gc-id") || {}).value || "";
    if (gcId) {
      fd.append("gc_id", gcId);
    }
    _bfPayErrShown = false;
    bfDraftSave(true);
    return bfEnsureFresh().then(function() {
      fd.set("nonce", C.nonce);
      return bfPost(fd);
    }).then(function(resp) {
      if (resp && resp.success && resp.data && resp.data.order_id) {
        return resp.data.order_id;
      }
      const msg = resp && resp.data && resp.data.message ? resp.data.message : "Could not start the payment. Please try again.";
      const el = document.getElementById("cp-bf-payment-error");
      if (el) {
        el.style.display = "";
        el.textContent = msg;
      }
      _bfPayErrShown = true;
      throw new Error(msg);
    });
  }
  function renderPayPalButton(gen) {
    if (!ppButtonContainer) return;
    bfSetPayMountMode(true);
    const ppStarted = Date.now();
    _cpBfPpPollId = setInterval(function() {
      if (gen !== _bfRenderGen) {
        clearInterval(_cpBfPpPollId);
        _cpBfPpPollId = null;
        return;
      }
      if ((typeof cpBfPayPal === "undefined" || !cpBfPayPal.Buttons) && Date.now() - ppStarted > 15e3) {
        clearInterval(_cpBfPpPollId);
        _cpBfPpPollId = null;
        const ppErr = document.getElementById("cp-bf-payment-error");
        if (ppErr) {
          ppErr.style.display = "";
          ppErr.textContent = bfT(
            "paypalLoad",
            "PayPal couldn\u2019t load. Check your connection or turn off content blockers, then refresh the page."
          );
        }
        return;
      }
      if (typeof cpBfPayPal !== "undefined" && cpBfPayPal.Buttons) {
        clearInterval(_cpBfPpPollId);
        _cpBfPpPollId = null;
        const btns = cpBfPayPal.Buttons({
          // Pill + 48px matches the app's own buttons, and the tagline is
          // dropped so the SDK's own "Powered by PayPal" strapline does not
          // land under the plate.
          style: {
            layout: "vertical",
            color: "blue",
            shape: "pill",
            height: 48,
            tagline: false,
            label: "pay"
          },
          createOrder: function() {
            return bfCreateServerPayPalOrder();
          },
          onApprove: function(data) {
            document.getElementById("cp-bf-payment-txn").value = data.orderID;
            document.getElementById(
              "cp-bf-payment-status"
            ).value = "pending_capture";
            paymentComplete = true;
            submitForm();
          },
          onError: function() {
            const el = document.getElementById(
              "cp-bf-payment-error"
            );
            if (el && !_bfPayErrShown) {
              el.style.display = "";
              el.textContent = bfT(
                "payFailed",
                "The payment didn\u2019t go through. Please try again or use a different payment method."
              );
            }
            _bfPayErrShown = false;
            bfReleaseHold();
          },
          onCancel: function() {
            const el = document.getElementById(
              "cp-bf-payment-error"
            );
            if (el) {
              el.style.display = "";
              el.textContent = bfT(
                "payCancelled",
                "Payment was cancelled. Your booking has not been submitted yet."
              );
            }
            bfReleaseHold();
          }
        });
        _bfPpButtons = btns;
        const rendered = btns.render("#cp-bf-paypal-container");
        if (rendered && typeof rendered.catch === "function") {
          rendered.catch(function() {
            if (_bfPpButtons === btns) {
              _bfPpButtons = null;
            }
          });
        }
      }
    }, 200);
  }
  renderPaymentButton();
  (function() {
    const urlParams = new URLSearchParams(window.location.search);
    const stripeToken = urlParams.get("cp_stripe_token");
    const stripeSuccess = urlParams.get("cp_stripe_booking_success");
    if (stripeSuccess && stripeToken && window.CP_BF_STRIPE_POST_DATA) {
      bfReturnMode = true;
      const $loading = document.getElementById("cp-bf-loading");
      if ($loading) $loading.style.display = "flex";
      document.querySelectorAll(".cp-bf-step").forEach(function(s) {
        s.style.display = "none";
      });
      const savedPost = window.CP_BF_STRIPE_POST_DATA;
      const body = new FormData();
      body.append("action", "mankai_bf_submit_form");
      body.append("nonce", C.nonce);
      for (const k in savedPost) {
        if (Object.prototype.hasOwnProperty.call(savedPost, k)) {
          body.append(k, savedPost[k]);
        }
      }
      body.append("payment_txn", "STRIPE_" + stripeToken);
      body.append("payment_status", "completed");
      const showReturnResult = function(ok, msg) {
        const host = document.getElementById("cp-bf-root") || document.querySelector(".cp-bf-wrap");
        if (!host) return;
        const box = document.createElement("div");
        box.setAttribute("role", ok ? "status" : "alert");
        box.style.cssText = "text-align:center;padding:48px 24px;";
        const h = document.createElement("h2");
        h.style.cssText = "margin:0 0 8px;font-size:20px;font-weight:700;";
        const p = document.createElement("p");
        p.style.cssText = "color:#525252;font-size:14px;";
        h.textContent = ok ? "Booking confirmed" : "Your payment went through";
        p.textContent = ok ? "Your payment was successful and your booking has been submitted." : msg;
        box.appendChild(h);
        box.appendChild(p);
        if (!ok) {
          const ref = document.createElement("p");
          ref.style.cssText = "color:#525252;font-size:13px;margin-top:12px;";
          ref.textContent = "Reference: " + stripeToken;
          box.appendChild(ref);
        }
        host.innerHTML = "";
        host.appendChild(box);
      };
      let returnAttempts = 0;
      const runReturnSubmit = function() {
        bfPost(body).then(function(resp) {
          const code = resp && resp.data && resp.data.code;
          if (!resp.success && (code === "cp_bf_busy" || code === "cp_bf_slot_busy") && returnAttempts < 4) {
            returnAttempts++;
            setTimeout(runReturnSubmit, 2500);
            return;
          }
          if ($loading) $loading.style.display = "none";
          if (resp.success) {
            bfDraftFinish();
            if (C.settings && C.settings.redirect_url) {
              window.location.href = C.settings.redirect_url;
              return;
            }
            const $done = document.getElementById("cp-bf-step-done");
            if ($done) {
              $done.style.display = "";
              currentStep = "done";
              updatePills();
              updateProgress();
            } else {
              showReturnResult(true, "");
            }
            return;
          }
          const msg = resp.data && resp.data.message ? resp.data.message : "The booking could not be completed.";
          showReturnResult(
            false,
            "We could not finalize your booking yet: " + msg + " Please contact the studio with the reference below. You will not be charged twice."
          );
        });
      };
      runReturnSubmit();
    }
  })();
  var _calLastRefresh = Date.now();
  function refreshCalendarData(cb, force) {
    if (!force && Date.now() - _calLastRefresh < 3e4) {
      if (cb) cb();
      return;
    }
    bfRefreshSession(true).then(function(d) {
      if (d && d.calendar) _calLastRefresh = Date.now();
      if (cb) cb();
    });
  }
  var _bfSubmitting = false;
  var _bfBusyRetries = 0;
  function bfSlotRefused() {
    C._draftPending = {
      step: C.sessionType ? "booking" : "appointment",
      book: {
        date: bfVal("cp-bf-book-date"),
        time: bfVal("cp-bf-book-time")
      }
    };
    refreshCalendarData(function() {
      bfDraftResumePosition();
      if (typeof bfRerenderAppt === "function") bfRerenderAppt(true);
    }, true);
  }
  function bfShowSubmitError(resp) {
    const d = resp && resp.data || {};
    let msg = d.message || "Submission failed. Please try again.";
    if (d.errors && typeof d.errors === "object") {
      const firstStep = window.cpBfFieldErrors(d.errors, stepOrder);
      if (firstStep) {
        showStep(firstStep);
        msg = bfT(
          "fixFields",
          "Please check the highlighted answers."
        );
      }
    }
    if (d.code === "cp_bf_server_error" || d.code === "cp_bf_network") {
      msg += " " + bfT(
        "submitUnsure",
        "If you receive a confirmation email, your booking already went through."
      );
    }
    if (d.code === "cp_bf_slot_unavailable" || d.code === "cp_bf_slot_held")
      bfSlotRefused();
    const $err = document.getElementById("cp-bf-submit-error");
    if (!$err) return;
    $err.textContent = msg;
    if (paymentComplete) {
      const retry = document.createElement("button");
      retry.type = "button";
      retry.className = "cp-bf-btn cp-bf-btn--primary cp-bf-retry";
      retry.style.marginLeft = "8px";
      retry.textContent = bfT("tryAgain", "Try again");
      retry.onclick = function() {
        submitForm();
      };
      $err.appendChild(document.createTextNode(" "));
      $err.appendChild(retry);
    }
    $err.style.display = "block";
    $err.scrollIntoView({ behavior: "smooth", block: "center" });
  }
  function submitForm() {
    if (_bfSubmitting) return;
    if (bfUploadsBusy()) {
      const $ub = document.getElementById("cp-bf-submit-error");
      if ($ub) {
        $ub.textContent = bfT(
          "uploadWait",
          "Please wait for your files to finish uploading."
        );
        $ub.style.display = "block";
      }
      return;
    }
    _bfSubmitting = true;
    const $loading = document.getElementById("cp-bf-loading");
    const $err = document.getElementById("cp-bf-submit-error");
    if ($err) {
      $err.style.display = "none";
      $err.textContent = "";
    }
    if ($loading) $loading.style.display = "flex";
    collectValues();
    bfDraftSave(true);
    const body = new FormData();
    body.append("action", "mankai_bf_submit_form");
    body.append("nonce", C.nonce);
    body.append("form_id", C.formId);
    body.append("mode", C.mode);
    body.append("session_type_key", C.sessionTypeKey);
    body.append("form_post_id", C.formPostId);
    body.append("hold_owner", bfHoldOwner());
    if (!C.loggedIn) {
      body.append(
        "client_fname",
        (document.getElementById("cp-bf-fname") || {}).value || ""
      );
      body.append(
        "client_lname",
        (document.getElementById("cp-bf-lname") || {}).value || ""
      );
      body.append(
        "client_email",
        (document.getElementById("cp-bf-email") || {}).value || ""
      );
      body.append(
        "client_phone",
        (document.getElementById("cp-bf-phone") || {}).value || ""
      );
    }
    body.append("field_values", JSON.stringify(fieldValues));
    if (C.sessionType) {
      body.append(
        "_cp_bf_book_date",
        (document.getElementById("cp-bf-book-date") || {}).value || ""
      );
      body.append(
        "_cp_bf_book_time",
        (document.getElementById("cp-bf-book-time") || {}).value || ""
      );
      const _addonsJson = (document.getElementById("cp-bf-booking-addons-json") || {}).value || "[]";
      body.append("booking_addons", _addonsJson);
    }
    if (C.appointmentStepActive) {
      body.append(
        "appt_date",
        (document.getElementById("cp-bf-appt-date") || {}).value || ""
      );
      body.append(
        "appt_slot",
        (document.getElementById("cp-bf-appt-slot") || {}).value || ""
      );
      body.append(
        "appt_slot_end",
        (document.getElementById("cp-bf-appt-slot-end") || {}).value || ""
      );
    }
    if (C.contractAtCheckout && window.cpBfContract)
      window.cpBfContract.appendTo(body);
    if (paymentComplete) {
      body.append(
        "payment_txn",
        (document.getElementById("cp-bf-payment-txn") || {}).value || ""
      );
      body.append(
        "payment_status",
        (document.getElementById("cp-bf-payment-status") || {}).value || "pending_capture"
      );
    }
    const _cpnId = (document.getElementById("cp-bf-coupon-id") || {}).value || "";
    if (_cpnId) {
      body.append("coupon_id", _cpnId);
      body.append(
        "coupon_code",
        (document.getElementById("cp-bf-coupon-code") || {}).value || ""
      );
      body.append(
        "coupon_pct",
        (document.getElementById("cp-bf-coupon-pct") || {}).value || "0"
      );
      body.append(
        "coupon_applies",
        (document.getElementById("cp-bf-coupon-applies") || {}).value || ""
      );
    }
    const _gcId = (document.getElementById("cp-bf-gc-id") || {}).value || "";
    if (_gcId) {
      body.append("gc_id", _gcId);
      body.append(
        "gc_code",
        (document.getElementById("cp-bf-gc-code") || {}).value || ""
      );
      body.append(
        "gc_deduct",
        (document.getElementById("cp-bf-gc-deduct") || {}).value || "0"
      );
    }
    bfEnsureFresh().then(function() {
      body.set("nonce", C.nonce);
      return bfPost(body);
    }).then(function(resp) {
      _bfSubmitting = false;
      const code = resp && resp.data && resp.data.code;
      if (!resp.success && (code === "cp_bf_busy" || code === "cp_bf_slot_busy") && _bfBusyRetries < 3) {
        _bfBusyRetries++;
        setTimeout(submitForm, 2500);
        return;
      }
      _bfBusyRetries = 0;
      if ($loading) $loading.style.display = "none";
      if (resp.success) {
        bfDraftFinish();
        if (C.settings.redirect_url) {
          window.location.href = C.settings.redirect_url;
        } else {
          showStep("done");
        }
        return;
      }
      bfShowSubmitError(resp);
    }).catch(function() {
      _bfSubmitting = false;
      if ($loading) $loading.style.display = "none";
      bfShowSubmitError(bfNetworkReply());
    });
  }
  var BF_DRAFT_KEY = C.draft && C.draft.key ? String(C.draft.key) : "";
  var BF_DRAFT_TTL = (C.draft && parseInt(C.draft.ttlDays, 10) || 7) * 864e5;
  var _bfDraftRestoring = false;
  var _bfDraftOff = false;
  var _bfDraftTimer = null;
  function bfDraftStore() {
    try {
      return window.localStorage || null;
    } catch (e) {
      return null;
    }
  }
  function bfVal(id) {
    const el = document.getElementById(id);
    return el ? el.value || "" : "";
  }
  function bfDraftUploads() {
    const out = {};
    if (!$root || !window.mankaiFileUpload) return out;
    const ups = $root.querySelectorAll("[data-mk-upload]");
    for (let i = 0; i < ups.length; i++) {
      const list = window.mankaiFileUpload.items(ups[i]);
      if (list.length)
        out[ups[i].getAttribute("data-field")] = list;
    }
    return out;
  }
  function bfDraftCollect() {
    collectValues();
    const values = {};
    for (let si = 0; si < C.steps.length; si++) {
      const fs = C.steps[si].fields || [];
      for (let fi = 0; fi < fs.length; fi++) {
        const f = fs[fi];
        if (!f || !f.id) continue;
        if ([
          "heading",
          "paragraph",
          "divider",
          "hidden",
          "file_upload"
        ].indexOf(f.type) >= 0)
          continue;
        const v = fieldValues[f.id];
        if (Array.isArray(v) ? v.length : String(v == null ? "" : v) !== "")
          values[f.id] = v;
      }
    }
    return {
      v: 1,
      savedAt: Date.now(),
      expiresAt: Date.now() + BF_DRAFT_TTL,
      step: currentStep,
      ident: C.loggedIn ? {} : {
        fname: bfVal("cp-bf-fname"),
        lname: bfVal("cp-bf-lname"),
        email: bfVal("cp-bf-email"),
        phone: bfVal("cp-bf-phone")
      },
      values,
      uploads: bfDraftUploads(),
      addons: bfVal("cp-bf-booking-addons-json"),
      book: {
        date: bfVal("cp-bf-book-date"),
        time: bfVal("cp-bf-book-time")
      },
      signature: bfVal("cp-bf-signature"),
      coupon: bfVal("cp-bf-coupon-code")
    };
  }
  function bfDraftHasContent(d) {
    if (!d) return false;
    const id = d.ident || {};
    if (id.fname || id.lname || id.email || id.phone) return true;
    for (const k in d.values || {}) {
      if (Object.prototype.hasOwnProperty.call(d.values, k))
        return true;
    }
    for (const uk in d.uploads || {}) {
      if (Object.prototype.hasOwnProperty.call(d.uploads, uk) && d.uploads[uk] && d.uploads[uk].length)
        return true;
    }
    return !!(d.book && d.book.date || d.signature);
  }
  function bfDraftSave(now) {
    if (!BF_DRAFT_KEY || _bfDraftOff || _bfDraftRestoring || bfReturnMode || currentStep === "done")
      return;
    if (_bfDraftTimer) {
      clearTimeout(_bfDraftTimer);
      _bfDraftTimer = null;
    }
    const run = function() {
      _bfDraftTimer = null;
      if (_bfDraftOff) return;
      const st = bfDraftStore();
      if (!st) return;
      const d = bfDraftCollect();
      if (!bfDraftHasContent(d)) return;
      try {
        st.setItem(BF_DRAFT_KEY, JSON.stringify(d));
      } catch (e) {
      }
    };
    if (now) run();
    else _bfDraftTimer = setTimeout(run, 600);
  }
  function bfDraftClear() {
    if (_bfDraftTimer) {
      clearTimeout(_bfDraftTimer);
      _bfDraftTimer = null;
    }
    const st = bfDraftStore();
    if (!st || !BF_DRAFT_KEY) return;
    try {
      st.removeItem(BF_DRAFT_KEY);
    } catch (e) {
    }
  }
  function bfDraftFinish() {
    _bfDraftOff = true;
    bfDraftClear();
  }
  function bfDraftLoad() {
    const st = bfDraftStore();
    if (!st || !BF_DRAFT_KEY) return null;
    let raw = null;
    try {
      raw = st.getItem(BF_DRAFT_KEY);
    } catch (e) {
      return null;
    }
    if (!raw) return null;
    let d = null;
    try {
      d = JSON.parse(raw);
    } catch (e) {
      d = null;
    }
    if (!d || d.v !== 1 || !(d.expiresAt > Date.now())) {
      bfDraftClear();
      return null;
    }
    return d;
  }
  function bfDraftPurgeExpired() {
    const st = bfDraftStore();
    if (!st) return;
    try {
      const drop = [];
      for (let i = 0; i < st.length; i++) {
        const key = st.key(i);
        if (key && key.indexOf("mk_form_draft:v1:") === 0) {
          let d = null;
          try {
            d = JSON.parse(st.getItem(key));
          } catch (e) {
            d = null;
          }
          if (!d || !(d.expiresAt > Date.now()))
            drop.push(key);
        }
      }
      for (let j = 0; j < drop.length; j++) st.removeItem(drop[j]);
    } catch (e) {
    }
  }
  function bfSetFieldValue(f, v) {
    const name = "cp_bf_f_" + f.id;
    const collectMode = bfPluginCollectMode(f);
    if (f.type === "checkbox" || collectMode === "checkbox") {
      const want = Array.isArray(v) ? v.map(String) : [String(v)];
      const boxes = document.querySelectorAll(
        'input[name="' + name + '[]"]'
      );
      for (let i = 0; i < boxes.length; i++)
        boxes[i].checked = want.indexOf(boxes[i].value) >= 0;
      return;
    }
    if (f.type === "radio" || collectMode === "radio") {
      const radios = document.querySelectorAll(
        'input[name="' + name + '"]'
      );
      for (let r = 0; r < radios.length; r++)
        radios[r].checked = radios[r].value === String(v);
      return;
    }
    const el = document.querySelector('[name="' + name + '"]');
    if (!el || el.type === "file" || el.type === "hidden") return;
    if (el.tagName === "SELECT") {
      let exists = false;
      for (let o = 0; o < el.options.length; o++) {
        if (el.options[o].value === String(v)) exists = true;
      }
      if (!exists) return;
    }
    el.value = String(v);
  }
  function bfDraftNotice(d) {
    if (!$root) return;
    const bar = document.createElement("div");
    bar.className = "cp-bf-draft-note";
    bar.setAttribute("role", "status");
    bar.style.cssText = "display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px 12px;margin:0 0 16px;padding:10px 14px;border:1px solid rgba(0,0,0,.12);border-radius:var(--bf-radius,8px);font-size:14px;line-height:1.4;background:rgba(0,0,0,.03);";
    const txt = document.createElement("span");
    let when = "";
    try {
      when = new Date(d.savedAt).toLocaleString(void 0, {
        weekday: "short",
        hour: "numeric",
        minute: "2-digit"
      });
    } catch (e) {
      when = "";
    }
    txt.textContent = bfT(
      "draftRestored",
      "We restored the answers you started earlier on this device."
    ) + (when ? " (" + when + ")" : "");
    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "cp-bf-btn cp-bf-btn--ghost";
    btn.textContent = bfT("startOver", "Start over");
    btn.onclick = function() {
      bfDraftFinish();
      window.location.reload();
    };
    bar.appendChild(txt);
    bar.appendChild(btn);
    $root.insertBefore(bar, $root.firstChild);
  }
  function bfDraftNote(text) {
    const $err = document.getElementById("cp-bf-submit-error");
    if (!$err || !text) return;
    $err.textContent = text;
    $err.style.display = "block";
  }
  function bfDraftRestore() {
    const d = bfDraftLoad();
    if (!d || !bfDraftHasContent(d)) return false;
    _bfDraftRestoring = true;
    try {
      const id = d.ident || {};
      const map = {
        "cp-bf-fname": id.fname,
        "cp-bf-lname": id.lname,
        "cp-bf-email": id.email,
        "cp-bf-phone": id.phone
      };
      for (const mk in map) {
        if (!Object.prototype.hasOwnProperty.call(map, mk) || !map[mk])
          continue;
        const inp = document.getElementById(mk);
        if (inp && !inp.value) inp.value = map[mk];
      }
      const fnameEl = document.getElementById("cp-bf-fname");
      if (fnameEl) {
        try {
          fnameEl.dispatchEvent(
            new Event("input", { bubbles: true })
          );
        } catch (e) {
        }
      }
      const vals = d.values || {};
      for (let si = 0; si < C.steps.length; si++) {
        const fs = C.steps[si].fields || [];
        for (let fi = 0; fi < fs.length; fi++) {
          const f = fs[fi];
          if (f && f.id && Object.prototype.hasOwnProperty.call(vals, f.id))
            bfSetFieldValue(f, vals[f.id]);
        }
      }
      if (d.uploads && window.mankaiFileUpload) {
        for (const ufid in d.uploads) {
          if (!Object.prototype.hasOwnProperty.call(
            d.uploads,
            ufid
          ))
            continue;
          const u = bfUploadRoot(ufid);
          if (u)
            window.mankaiFileUpload.restore(u, d.uploads[ufid]);
        }
      }
      if (d.addons && C.addonItems && C.addonItems.length) {
        let sel = [];
        try {
          sel = JSON.parse(d.addons) || [];
        } catch (e) {
          sel = [];
        }
        for (let ai = 0; ai < sel.length; ai++) {
          const aid = String(
            sel[ai] && sel[ai].id || ""
          ).replace(/"/g, "");
          const qty = parseInt(sel[ai] && sel[ai].qty, 10) || 0;
          const cb = document.querySelector(
            '.cp-bf-addon-cb[data-addon-id="' + aid + '"]'
          );
          if (cb) cb.checked = qty > 0;
          const num = document.querySelector(
            '.cp-bf-addon-num[data-addon-id="' + aid + '"]'
          );
          if (num) num.value = String(qty);
        }
        bfOnAddonFieldsChanged();
      }
      const sig = document.getElementById("cp-bf-signature");
      if (sig && d.signature) sig.value = d.signature;
      const cpn = document.getElementById("cp-bf-coupon-code");
      if (cpn && d.coupon) cpn.value = d.coupon;
      evaluateConditions();
    } finally {
      _bfDraftRestoring = false;
    }
    C._draftPending = d;
    bfDraftNotice(d);
    return true;
  }
  function bfDraftResumePosition() {
    const d = C._draftPending;
    C._draftPending = null;
    if (!d) return;
    _bfDraftRestoring = true;
    let slotOk = true;
    if (d.book && d.book.date && typeof bfSelectBookingSlot === "function") {
      slotOk = bfSelectBookingSlot(d.book.date, d.book.time);
    }
    collectValues();
    evaluateConditions();
    const target = d.step && d.step !== "done" && stepOrder.indexOf(d.step) >= 0 ? d.step : "ident";
    let go = "ident";
    for (let i = 0; i < stepOrder.length; i++) {
      const sid = stepOrder[i];
      go = sid;
      if (sid === target || sid === "payment" || sid === "done") break;
      if (!validateStep(sid)) break;
    }
    if (go === "done") go = target;
    const errs = document.querySelectorAll("#cp-bf-root .has-error");
    for (let e = 0; e < errs.length; e++) {
      errs[e].classList.remove("has-error");
      const em = errs[e].querySelector(".cp-bf-error-msg");
      if (em) em.textContent = "";
    }
    _bfDraftRestoring = false;
    if (go !== "ident") showStep(go);
    if (!slotOk && d.book && d.book.date)
      bfDraftNote(
        bfT(
          "slotGone",
          "The time you picked earlier is no longer available. Please choose another time."
        )
      );
  }
  buildQuestionnaireSteps();
  bfMountUploads();
  bfBuildAddonFields();
  wireButtons();
  buildStepPills();
  bfDraftPurgeExpired();
  const _bfRestored = !bfReturnMode && bfDraftRestore();
  if (!bfReturnMode) showStep("ident");
  evaluateConditions();
  bfRefreshSession(!!(C.sessionType || C.appointmentStepActive)).then(
    function() {
      if (bfReturnMode) return;
      const pickedDate = bfVal("cp-bf-book-date");
      if (typeof bfRerenderBooking === "function" && !pickedDate)
        bfRerenderBooking();
      if (typeof bfRerenderAppt === "function") bfRerenderAppt();
      if (_bfRestored) bfDraftResumePosition();
    }
  );
  if ($root) {
    $root.addEventListener("input", function() {
      bfDraftSave(false);
    });
    $root.addEventListener("change", function() {
      bfDraftSave(false);
    });
    $root.addEventListener("click", function() {
      bfDraftSave(false);
    });
  }
  window.addEventListener("pagehide", function() {
    bfDraftSave(true);
  });
  window.addEventListener("pageshow", function(ev) {
    if (!ev || !ev.persisted) return;
    const $l = document.getElementById("cp-bf-loading");
    if ($l) $l.style.display = "none";
    _bfSubmitting = false;
    if (currentStep === "payment") renderPaymentButton();
    bfRefreshSession(false);
  });
  document.addEventListener("visibilitychange", function() {
    if (document.visibilityState === "visible" && Date.now() - _bfLastFresh > 20 * 60 * 1e3)
      bfRefreshSession(false);
  });
})();
