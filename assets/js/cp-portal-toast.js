(function() {
  "use strict";
  const VARIANTS = {
    success: { icon: "\u2713", cls: "cp-portal-toast--success" },
    destructive: { icon: "\u2716", cls: "cp-portal-toast--destructive" },
    error: { icon: "\u26A0", cls: "cp-portal-toast--error" }
  };
  const L = window.mankaiToastLabels || {};
  const DEFAULT_DURATION = 4500;
  let host = null;
  let undoHost = null;
  let escapeToastHandler = null;
  let escapeToastEl = null;
  const DURATION_KEY = "mankai_toast_duration_ms";
  function migrateDurationKey() {
    const legacy = window.localStorage.getItem("cp_toast_duration_ms");
    if (legacy === null) {
      return;
    }
    if (window.localStorage.getItem(DURATION_KEY) === null) {
      window.localStorage.setItem(DURATION_KEY, legacy);
    }
    window.localStorage.removeItem("cp_toast_duration_ms");
  }
  function preferredDuration() {
    try {
      migrateDurationKey();
      const stored = window.localStorage.getItem(DURATION_KEY);
      if (stored !== null && stored !== "") {
        const n = parseInt(stored, 10);
        if (!isNaN(n) && n >= 0) {
          return n;
        }
      }
    } catch (e) {
    }
    return DEFAULT_DURATION;
  }
  function detachEscapeToast() {
    if (escapeToastHandler) {
      document.removeEventListener("keydown", escapeToastHandler, true);
      escapeToastHandler = null;
      escapeToastEl = null;
    }
  }
  function getBottomHost() {
    if (undoHost && undoHost.parentNode) {
      return undoHost;
    }
    undoHost = document.getElementById("cp-portal-toast-host-bottom");
    if (!undoHost) {
      undoHost = document.createElement("div");
      undoHost.id = "cp-portal-toast-host-bottom";
      undoHost.className = "cp-portal-toast-host cp-portal-toast-host--bottom";
      document.body.insertBefore(undoHost, document.body.firstChild);
    }
    return undoHost;
  }
  function getHost() {
    if (host && host.parentNode) {
      return host;
    }
    host = document.getElementById("cp-portal-toast-host");
    if (!host) {
      host = document.createElement("div");
      host.id = "cp-portal-toast-host";
      host.className = "cp-portal-toast-host";
      const target = document.querySelector(".cp-admin-portal-content") || document.getElementById("wpbody-content") || document.body;
      if (target.firstChild) {
        target.insertBefore(host, target.firstChild);
      } else {
        target.appendChild(host);
      }
    }
    return host;
  }
  function dismiss(el) {
    if (el) {
      el.dispatchEvent(new window.CustomEvent("cp:toast-stop"));
    }
    if (!el || el === escapeToastEl) {
      detachEscapeToast();
    }
    if (!el || !el.parentNode) {
      return;
    }
    el.classList.remove("is-visible");
    setTimeout(function() {
      if (el.parentNode) {
        el.parentNode.removeChild(el);
      }
    }, 300);
  }
  function showCount(count, ms) {
    if (count) {
      count.textContent = String(Math.max(1, Math.ceil(ms / 1e3)));
    }
  }
  function runAutoDismiss(el, duration) {
    const count = el.querySelector(".cp-portal-toast__count");
    const exact = el.classList.contains("cp-portal-toast--has-action");
    let remaining = duration;
    let startedAt = 0;
    let timer = 0;
    const startTimer = function() {
      if (el.classList.contains("is-done")) {
        return;
      }
      startedAt = Date.now();
      el.classList.remove("is-paused");
      clearTimeout(timer);
      timer = setTimeout(function() {
        dismiss(el);
      }, remaining);
    };
    const pauseTimer = function() {
      clearTimeout(timer);
      el.classList.add("is-paused");
      remaining = Math.max(
        exact ? 0 : 1500,
        remaining - (Date.now() - startedAt)
      );
      showCount(count, remaining);
    };
    el.addEventListener("mouseenter", pauseTimer);
    el.addEventListener("focusin", pauseTimer);
    el.addEventListener("mouseleave", startTimer);
    el.addEventListener("focusout", startTimer);
    el.addEventListener("cp:toast-stop", function() {
      clearTimeout(timer);
    });
    if (count) {
      const tick = setInterval(function() {
        if (!el.parentNode) {
          clearInterval(tick);
        } else if (!el.classList.contains("is-paused")) {
          showCount(count, remaining - (Date.now() - startedAt));
        }
      }, 250);
      el.addEventListener("cp:toast-stop", function() {
        clearInterval(tick);
      });
      showCount(count, duration);
    }
    startTimer();
  }
  function actionRow(el, opts, duration) {
    const row = document.createElement("span");
    row.className = "cp-portal-toast__actions";
    const action = document.createElement("button");
    action.type = "button";
    action.className = "cp-portal-toast__action";
    action.textContent = opts.actionLabel;
    action.addEventListener("click", function() {
      el.dispatchEvent(new window.CustomEvent("cp:toast-stop"));
      el.classList.add("is-paused", "is-done");
      action.disabled = true;
      opts.onAction(el);
    });
    row.appendChild(action);
    if (duration > 0) {
      const count = document.createElement("span");
      count.className = "cp-portal-toast__count";
      count.setAttribute("aria-hidden", "true");
      row.appendChild(count);
      const bar = document.createElement("span");
      bar.className = "cp-portal-toast__bar";
      bar.setAttribute("aria-hidden", "true");
      bar.style.animationDuration = duration + "ms";
      el.appendChild(bar);
    }
    return row;
  }
  function show(opts) {
    if (!opts) {
      opts = {};
    }
    const variantKey = opts.variant;
    const variant = VARIANTS[variantKey] || VARIANTS.success;
    const title = opts.title || "";
    const message = opts.message || "";
    const suggestion = opts.suggestion || "";
    const assertive = variantKey === "error" || variantKey === "destructive";
    const duration = typeof opts.durationMs === "number" ? opts.durationMs : variantKey === "error" ? 0 : preferredDuration();
    const dismissible = opts.dismissible !== false;
    const placement = opts.placement || (opts.actionLabel ? "bottom" : "top");
    const container = "bottom" === placement ? getBottomHost() : getHost();
    const existing = container.querySelector(
      ".cp-portal-toast.is-visible"
    );
    if (existing) {
      dismiss(existing);
    }
    detachEscapeToast();
    const el = document.createElement("div");
    el.className = "cp-portal-toast " + variant.cls;
    el.setAttribute("role", assertive ? "alert" : "status");
    el.setAttribute("aria-live", assertive ? "assertive" : "polite");
    el.setAttribute("aria-atomic", "true");
    const iconSpan = document.createElement("span");
    iconSpan.className = "cp-portal-toast__icon";
    iconSpan.textContent = variant.icon;
    iconSpan.setAttribute("aria-hidden", "true");
    el.appendChild(iconSpan);
    const body = document.createElement("div");
    body.className = "cp-portal-toast__body";
    if (title) {
      const t = document.createElement("strong");
      t.className = "cp-portal-toast__title";
      t.textContent = title;
      body.appendChild(t);
    }
    if (message) {
      const m = document.createElement("span");
      m.className = "cp-portal-toast__message";
      m.textContent = message;
      body.appendChild(m);
    }
    if (suggestion) {
      const s = document.createElement("span");
      s.className = "cp-portal-toast__suggestion";
      s.textContent = suggestion;
      body.appendChild(s);
    }
    el.appendChild(body);
    if (dismissible) {
      const btn = document.createElement("button");
      btn.className = "cp-portal-toast__close";
      btn.type = "button";
      btn.setAttribute("aria-label", L.dismiss || "Dismiss");
      btn.innerHTML = "&times;";
      btn.addEventListener("click", function() {
        dismiss(el);
      });
      el.appendChild(btn);
    }
    if (opts.actionLabel && typeof opts.onAction === "function") {
      el.classList.add("cp-portal-toast--has-action");
      body.appendChild(actionRow(el, opts, duration));
    }
    container.appendChild(el);
    void el.offsetWidth;
    el.classList.add("is-visible");
    escapeToastEl = el;
    escapeToastHandler = function(e) {
      if (e.key !== "Escape" || !el.parentNode) {
        return;
      }
      e.preventDefault();
      dismiss(el);
    };
    document.addEventListener("keydown", escapeToastHandler, true);
    if (duration > 0) {
      runAutoDismiss(el, duration);
    }
    return el;
  }
  const LEGACY_MAP = {
    cp_session_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.sessionSavedSuccessfully || "Session saved successfully."
    },
    cp_settings_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.settingsSaved || "Settings saved."
    },
    cp_portal_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.integrationsSaved || "Integrations saved."
    },
    cp_st_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.sessionTypeSaved || "Session type saved."
    },
    cp_appt_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.appointmentSaved || "Appointment saved."
    },
    cp_payment_plan_presets_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.paymentPlanPresetsSaved || "Payment plan presets saved."
    },
    cp_cal_home_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.homeLocationSaved || "Home location saved."
    },
    cp_cal_settings_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.homeLocationSaved || "Home location saved."
    },
    cp_cal_ics_regen: {
      variant: "success",
      title: L.done || "Done",
      message: L.newCalendarLinkMadeGive || "New calendar link made. Give it to your calendar app."
    },
    cp_ex_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.expenseSaved || "Expense saved."
    },
    cp_email_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.emailEventSettingsSaved || "Email event settings saved."
    },
    cp_portal_doc_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.documentTemplateSaved || "Document template saved."
    },
    cp_wf_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.workflowSaved || "Workflow saved."
    },
    cp_payment_added: {
      variant: "success",
      title: L.done || "Done",
      message: L.paymentRecorded || "Payment recorded."
    },
    cp_gallery_created: {
      variant: "success",
      title: L.done || "Done",
      message: L.galleryCreated || "Gallery created."
    },
    cp_gallery_delivered: {
      variant: "success",
      title: L.done || "Done",
      message: L.gallerySelectionsDelivered || "Gallery selections delivered."
    },
    ec_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.emailTemplateSaved || "Email template saved."
    },
    saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.preferencesSaved || "Preferences saved."
    },
    settings_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.settingsSaved || "Settings saved."
    },
    cp_comm_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.communicationSettingsSaved || "Communication settings saved."
    },
    cp_conv_saved: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.chatSettingsSaved || "Chat settings saved."
    },
    cp_deleted: {
      variant: "destructive",
      title: L.deleted || "Deleted",
      message: L.itemMovedToTrash || "Item moved to trash."
    },
    cp_ex_deleted: {
      variant: "destructive",
      title: L.deleted || "Deleted",
      message: L.expenseMovedToTrash || "Expense moved to trash."
    },
    cp_portal_doc_deleted: {
      variant: "destructive",
      title: L.deleted || "Deleted",
      message: L.documentTemplateDeleted || "Document template deleted."
    },
    cp_wf_deleted: {
      variant: "destructive",
      title: L.deleted || "Deleted",
      message: L.workflowDeleted || "Workflow deleted."
    },
    ec_deleted: {
      variant: "destructive",
      title: L.deleted || "Deleted",
      message: L.emailTemplateDeleted || "Email template deleted."
    },
    cp_form_deleted: {
      variant: "destructive",
      title: L.deleted || "Deleted",
      message: L.formDeleted || "Form deleted."
    }
  };
  const NATIVE_MAP = {
    payment_added: {
      variant: "success",
      title: L.done || "Done",
      message: L.paymentRecorded || "Payment recorded."
    },
    payment_added_amount_clamped: {
      variant: "success",
      title: L.done || "Done",
      message: L.paymentRecorded || "Payment recorded.",
      suggestion: L.theAmountWasReducedTo || "The amount was reduced to the remaining balance because it exceeded what was owed."
    },
    payment_error_invalid_project: {
      variant: "error",
      title: L.error || "Error",
      message: L.invalidRecordForPayment || "Invalid record for payment.",
      suggestion: L.checkTheRecordAndTry || "Check the record and try again."
    },
    payment_error_invalid_amount: {
      variant: "error",
      title: L.error || "Error",
      message: L.invalidPaymentAmount || "Invalid payment amount.",
      suggestion: L.enterAValidAmount || "Enter a valid amount."
    },
    payment_error_create_failed: {
      variant: "error",
      title: L.error || "Error",
      message: L.couldNotCreatePaymentRecord || "Could not create payment record.",
      suggestion: L.tryAgainOrContactSupport || "Try again or contact support."
    },
    update_error: {
      variant: "error",
      title: L.error || "Error",
      message: L.couldNotPostUpdate || "Could not post update.",
      suggestion: L.pleaseTryAgain || "Please try again."
    },
    session_update_added: {
      variant: "success",
      title: L.done || "Done",
      message: L.sessionUpdatePosted || "Session update posted."
    },
    session_meta_updated: {
      variant: "success",
      title: L.saved || "Saved",
      message: L.sessionDetailsUpdated || "Session details updated."
    },
    session_update_error_empty: {
      variant: "error",
      title: L.error || "Error",
      message: L.updateCannotBeEmpty || "Update cannot be empty.",
      suggestion: L.writeAMessageAndTry || "Write a message and try again."
    },
    session_update_error_invalid_session: {
      variant: "error",
      title: L.error || "Error",
      message: L.invalidSession || "Invalid session.",
      suggestion: L.goBackAndTryAgain || "Go back and try again."
    }
  };
  const WORDS = window.mankaiToastWords || {};
  const REDIRECT_TOASTS = WORDS.redirect || [];
  const REDIRECT_FALLBACK = {
    success: { title: L.done || "Done", message: "" },
    destructive: { title: L.deleted || "Deleted", message: "" },
    error: {
      title: L.error || "Error",
      message: WORDS.plainError || "Something went wrong. Please try again."
    }
  };
  function redirectToast(variant, title, message) {
    const v = VARIANTS[variant] ? variant : "success";
    for (let i = 0; i < REDIRECT_TOASTS.length; i++) {
      const t = REDIRECT_TOASTS[i];
      if (t[0] === v && t[1] === title && t[2] === message) {
        return { variant: v, title: t[1], message: t[2] };
      }
    }
    return {
      variant: v,
      title: REDIRECT_FALLBACK[v].title,
      message: REDIRECT_FALLBACK[v].message
    };
  }
  function handleSpecialParams(params) {
    const val = params.get("cp_st_saved");
    if (val === "deleted") {
      return {
        variant: "destructive",
        title: L.deleted || "Deleted",
        message: L.sessionTypeDeleted || "Session type deleted."
      };
    }
    const native = params.get("cp_native_notice");
    if (native && NATIVE_MAP[native]) {
      return NATIVE_MAP[native];
    }
    return null;
  }
  function readUrlParams() {
    const params = new URLSearchParams(window.location.search);
    let toastData = null;
    const keysToStrip = [];
    if (params.has("cp_toast")) {
      const v = params.get("cp_toast");
      toastData = redirectToast(
        v,
        params.get("cp_toast_title") || "",
        params.get("cp_toast_msg") || ""
      );
      keysToStrip.push(
        "cp_toast",
        "cp_toast_title",
        "cp_toast_msg",
        "cp_toast_suggestion"
      );
    }
    if (!toastData) {
      toastData = handleSpecialParams(params);
      if (toastData) {
        if (params.has("cp_st_saved")) {
          keysToStrip.push("cp_st_saved");
        }
        if (params.has("cp_native_notice")) {
          keysToStrip.push("cp_native_notice");
        }
      }
    }
    if (!toastData) {
      const keys = Object.keys(LEGACY_MAP);
      for (let i = 0; i < keys.length; i++) {
        const k = keys[i];
        if (params.has(k) && params.get(k) === "1") {
          toastData = LEGACY_MAP[k];
          keysToStrip.push(k);
          break;
        }
      }
    }
    if (params.has("cp_appt_err")) {
      let apptErr = params.get("cp_appt_err") || "";
      try {
        apptErr = decodeURIComponent(apptErr);
      } catch {
        apptErr = "";
      }
      toastData = {
        variant: "error",
        title: L.appointmentError || "Appointment error",
        message: (WORDS.apptErrors || []).indexOf(apptErr) !== -1 ? apptErr : WORDS.apptPlain || "Could not create appointment.",
        suggestion: L.checkTheFieldsAndTry || "Check the fields and try again."
      };
      keysToStrip.push("cp_appt_err");
    }
    if (params.has("cp_appt_notify") && params.get("cp_appt_notify") === "1") {
      keysToStrip.push("cp_appt_notify");
      if (!toastData) {
        toastData = {
          variant: "success",
          title: L.done || "Done",
          message: L.appointmentBookedAndNotificationSent || "Appointment booked and notification sent."
        };
      }
    }
    if (params.has("cp_ex_err") && params.get("cp_ex_err") === "1") {
      toastData = {
        variant: "error",
        title: L.error || "Error",
        message: L.couldNotSaveExpense || "Could not save expense.",
        suggestion: L.pleaseTryAgain || "Please try again."
      };
      keysToStrip.push("cp_ex_err");
    }
    if (params.has("cp_payment_error") && params.get("cp_payment_error") === "1") {
      toastData = {
        variant: "error",
        title: L.paymentError || "Payment error",
        message: L.couldNotRecordPayment || "Could not record payment.",
        suggestion: L.pleaseTryAgainOrContact || "Please try again or contact support."
      };
      keysToStrip.push("cp_payment_error");
    }
    if (toastData && keysToStrip.length) {
      show(toastData);
      keysToStrip.forEach(function(k) {
        params.delete(k);
      });
      const qs = params.toString();
      const clean = window.location.pathname + (qs ? "?" + qs : "") + window.location.hash;
      try {
        window.history.replaceState(null, "", clean);
      } catch (e) {
      }
      suppressLegacyNotices();
    }
  }
  function suppressLegacyNotices() {
    const selectors = [
      ".updated.cp-pe-notice",
      ".updated.cp-se-notice",
      ".cp-appt-types-notice",
      ".cp-pf-notice",
      ".cp-doc-toast",
      ".cp-ls-toast",
      ".cp-wf-notice",
      ".cp-wfb-notice",
      ".cps-save-notice",
      ".cp-ec-save-notice"
    ];
    const app = function(el) {
      return null !== el.closest("[data-mankai-app]");
    };
    selectors.forEach(function(sel) {
      document.querySelectorAll(sel).forEach(function(el) {
        if (!app(el)) {
          el.style.display = "none";
        }
      });
    });
    document.querySelectorAll(".cps-section").forEach(function(el) {
      if (app(el)) {
        return;
      }
      const bg = (el.style.background || "") + " " + (el.style.backgroundColor || "");
      if (bg.indexOf("f0fdf4") !== -1 || bg.indexOf("240, 253, 244") !== -1) {
        el.style.display = "none";
      }
    });
  }
  document.documentElement.classList.add("cp-has-toast");
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", readUrlParams);
  } else {
    readUrlParams();
  }
  const ERROR_TAXONOMY = {
    nonce: {
      title: L.sessionExpired || "Session expired",
      message: L.thisPageWasOpenToo || "This page was open too long, so it needs a reload.",
      suggestion: L.reloadThePageAndTry || "Reload the page and try again."
    },
    login: {
      title: L.notLoggedIn || "Not logged in",
      message: L.yourSessionMayHaveEnded || "Your session may have ended.",
      suggestion: L.logInAgainAndRetry || "Log in again and retry."
    },
    permission: {
      title: L.permissionDenied || "Permission denied",
      message: L.youDoNotHaveAccess || "You do not have access to this action.",
      suggestion: L.contactAnAdministrator || "Contact an administrator."
    },
    network: {
      title: L.networkError || "Network error",
      message: L.couldNotReachTheServer || "Could not reach the server.",
      suggestion: L.checkYourInternetConnectionAnd || "Check your internet connection and try again."
    },
    server: {
      title: L.serverError || "Server error",
      message: L.somethingWentWrongOnThe || "Something went wrong on the server.",
      suggestion: L.tryAgainInAMoment || "Try again in a moment or contact support."
    },
    timeout: {
      title: L.requestTimedOut || "Request timed out",
      message: L.theServerTookTooLong || "The server took too long to respond.",
      suggestion: L.tryAgainOrContactSupport || "Try again or contact support."
    },
    validation: {
      title: L.checkYourInput || "Check your input",
      message: L.someFieldsNeedCorrectingBefore || "Some fields need correcting before saving.",
      suggestion: L.reviewTheHighlightedFieldsAnd || "Review the highlighted fields and try again."
    },
    not_found: {
      title: L.notFound || "Not found",
      message: L.theRequestedItemCouldNot || "The requested item could not be found.",
      suggestion: L.itMayHaveBeenDeleted || "It may have been deleted. Refresh the page."
    },
    generic: {
      title: L.error || "Error",
      message: L.somethingWentWrong || "Something went wrong.",
      suggestion: L.tryAgainOrContactSupport || "Try again or contact support."
    }
  };
  function expiredNonceBody(responseData) {
    if (responseData === -1 || responseData === 0) {
      return true;
    }
    if (typeof responseData !== "string") {
      return false;
    }
    const body = responseData.trim();
    return body === "-1" || body === "0";
  }
  function classifyError(status, responseData) {
    if (status === 0 || status === void 0) {
      return "network";
    }
    if (status === 403 && expiredNonceBody(responseData)) {
      return "nonce";
    }
    if (status === 401 || status === 403) {
      return "permission";
    }
    if (status === 404) {
      return "not_found";
    }
    if (status === 408) {
      return "timeout";
    }
    if (status === 422) {
      return "validation";
    }
    if (status >= 500) {
      return "server";
    }
    if (responseData && typeof responseData === "string") {
      const d = responseData.toLowerCase();
      if (d.indexOf("nonce") !== -1 || d === "-1" || d === "0") {
        return "nonce";
      }
      if (d.indexOf("not logged") !== -1 || d.indexOf("log in") !== -1) {
        return "login";
      }
      if (d.indexOf("permission") !== -1 || d.indexOf("not allowed") !== -1) {
        return "permission";
      }
    }
    return "generic";
  }
  function showError(status, responseData, customMessage) {
    const code = classifyError(status, responseData);
    const entry = ERROR_TAXONOMY[code] || ERROR_TAXONOMY.generic;
    const ref = Date.now().toString(36);
    show({
      variant: "error",
      title: entry.title,
      message: customMessage || entry.message,
      suggestion: entry.suggestion + " " + (L.ref || "(Ref: %s)").replace("%s", ref),
      durationMs: 0
    });
    return ref;
  }
  function setDefaultDuration(ms) {
    const n = parseInt(ms, 10);
    if (isNaN(n) || n < 0) {
      return;
    }
    try {
      window.localStorage.setItem(DURATION_KEY, String(n));
    } catch (e) {
    }
  }
  window.mankaiPortalToast = {
    show,
    dismiss,
    showError,
    setDefaultDuration,
    ERROR_TAXONOMY,
    classifyError
  };
})();
