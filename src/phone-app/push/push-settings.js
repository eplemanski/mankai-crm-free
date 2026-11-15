const MANKAI_PUSH_POST_MAX_AGE = 7 * 24 * 60 * 60 * 1e3;
const MANKAI_PUSH_READY_WAIT = 8e3;
const MANKAI_PUSH_SAVED_SHOWN = 2500;
function mankaiPushDeviceEncodeKey(buffer) {
  const bytes = new Uint8Array(buffer);
  let binary = "";
  for (let i = 0; i < bytes.length; i++) {
    binary += String.fromCharCode(bytes[i]);
  }
  return btoa(binary).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/g, "");
}
function mankaiPushDeviceVapidBytes(encoded) {
  const text = String(encoded || "");
  const padded = text + "=".repeat((4 - text.length % 4) % 4);
  const b64 = padded.replace(/-/g, "+").replace(/_/g, "/");
  const binary = atob(b64);
  const out = new Uint8Array(binary.length);
  for (let i = 0; i < binary.length; i++) {
    out[i] = binary.charCodeAt(i);
  }
  return out;
}
function mankaiPushDevicePost(data, fields) {
  const body = new URLSearchParams();
  Object.keys(fields).forEach(function(key) {
    const value = fields[key];
    body.set(
      key,
      value === void 0 || value === null ? "" : String(value)
    );
  });
  return fetch(data.ajaxUrl, {
    method: "POST",
    credentials: "same-origin",
    headers: {
      "Content-Type": "application/x-www-form-urlencoded"
    },
    body: body.toString()
  }).then(function(response) {
    return response.json();
  });
}
function mankaiPushDeviceRemember(endpoint, user) {
  localStorage.setItem("mankaiPushEndpoint", endpoint);
  localStorage.setItem("mankaiPushPostedAt", String(Date.now()));
  if (user) {
    localStorage.setItem("mankaiPushUser", user);
  }
}
function mankaiPushDeviceOtherUser(data) {
  const owner = localStorage.getItem("mankaiPushUser");
  return !!(owner && data.user && owner !== data.user);
}
function mankaiPushDeviceDrop(subscription, data) {
  return subscription.unsubscribe().catch(function() {
    return false;
  }).then(function() {
    localStorage.removeItem("mankaiPushEndpoint");
    localStorage.removeItem("mankaiPushPostedAt");
    localStorage.setItem("mankaiPushUser", data.user || "");
  });
}
function mankaiPushDeviceNeedsPost(endpoint) {
  const raw = localStorage.getItem("mankaiPushPostedAt");
  const posted = raw && /^\d+$/.test(raw) ? parseInt(raw, 10) : 0;
  if (endpoint !== localStorage.getItem("mankaiPushEndpoint")) {
    return true;
  }
  if (!posted) {
    return true;
  }
  return Date.now() - posted > MANKAI_PUSH_POST_MAX_AGE;
}
function mankaiPushDevicePostedLabel(data) {
  const agent = navigator.userAgent || "";
  if (agent.indexOf("iPad") !== -1) {
    return "iPad";
  }
  if (agent.indexOf("iPhone") !== -1) {
    return "iPhone";
  }
  if (agent.indexOf("Android") !== -1) {
    return "Android";
  }
  if ((navigator.maxTouchPoints || 0) > 1 && agent.indexOf("Macintosh") !== -1) {
    return "iPad";
  }
  return data.label || "This computer";
}
function mankaiPushDeviceSubscribeFields(data, subscription) {
  const fields = {
    action: "mankai_push_subscribe",
    nonce: data.nonce,
    endpoint: subscription.endpoint,
    label: mankaiPushDevicePostedLabel(data)
  };
  const p256 = subscription.getKey("p256dh");
  const auth = subscription.getKey("auth");
  if (p256) {
    fields["keys[p256dh]"] = mankaiPushDeviceEncodeKey(p256);
  }
  if (auth) {
    fields["keys[auth]"] = mankaiPushDeviceEncodeKey(auth);
  }
  return fields;
}
function mankaiPushDeviceDesktop(data) {
  return !!(data && data.surface === "desktop");
}
function mankaiPushDeviceHomeScreen() {
  if (navigator.standalone) {
    return true;
  }
  return !!(window.matchMedia && window.matchMedia("(display-mode: standalone)").matches);
}
function mankaiPushDeviceBrowser() {
  if (mankaiPushDeviceHomeScreen()) {
    return "app";
  }
  const agent = navigator.userAgent || "";
  if (/Firefox\/|FxiOS\//.test(agent)) {
    return "firefox";
  }
  if (/Edg\/|OPR\/|Chrome\/|Chromium\/|CriOS\//.test(agent)) {
    return "chrome";
  }
  return /Safari\//.test(agent) ? "safari" : "other";
}
function mankaiPushDevicePlatform(data) {
  if (mankaiPushDeviceDesktop(data)) {
    return mankaiPushDeviceBrowser();
  }
  const label = mankaiPushDevicePostedLabel({ label: "" });
  if (label === "iPhone" || label === "iPad") {
    return "ios";
  }
  return label === "Android" ? "android" : "other";
}
function mankaiPushDeviceUnsupportedMode(data) {
  if (window.isSecureContext === false) {
    return "insecure";
  }
  if (mankaiPushDevicePlatform(data) !== "ios") {
    return "unsupported";
  }
  return mankaiPushDeviceHomeScreen() ? "ios-old" : "ios";
}
function mankaiPushDeviceCanPush() {
  return "serviceWorker" in navigator && "PushManager" in window && typeof Notification !== "undefined";
}
function mankaiPushDeviceWorker() {
  return Promise.race([
    navigator.serviceWorker.ready,
    new Promise(function(resolve, reject) {
      window.setTimeout(reject, MANKAI_PUSH_READY_WAIT);
    })
  ]);
}
function mankaiPushDeviceRead(data) {
  if (!mankaiPushDeviceCanPush()) {
    return Promise.resolve({
      mode: mankaiPushDeviceUnsupportedMode(data)
    });
  }
  if (Notification.permission === "denied") {
    return Promise.resolve({ mode: "denied" });
  }
  return mankaiPushDeviceWorker().then(function(reg) {
    return reg.pushManager.getSubscription();
  }).then(function(subscription) {
    if (subscription && mankaiPushDeviceOtherUser(data)) {
      return mankaiPushDeviceDrop(subscription, data).then(
        function() {
          return { mode: "off" };
        }
      );
    }
    if (subscription) {
      return { mode: "on", subscription };
    }
    return { mode: "off" };
  }).catch(function() {
    return { mode: "unsupported" };
  });
}
function mankaiPushDeviceEach(nodes, callback) {
  Array.prototype.forEach.call(nodes, callback);
}
function mankaiPushDeviceShow(node, text, ok) {
  if (!node) {
    return;
  }
  node.textContent = text;
  node.classList.toggle("is-ok", !!ok);
  node.setAttribute("role", ok ? "status" : "alert");
  node.hidden = !text;
}
function mankaiPushDevicePaint(ui, state) {
  ui.state = state;
  ui.root.setAttribute("data-cp-push-mode", state.mode);
  const printed = ui.root.querySelector(
    '[data-cp-push-state="' + state.mode + '"]'
  );
  const shown = printed ? state.mode : "unsupported";
  mankaiPushDeviceEach(ui.states, function(node) {
    node.hidden = node.getAttribute("data-cp-push-state") !== shown;
  });
  const platform = mankaiPushDevicePlatform(ui.data);
  const steps = ui.root.querySelectorAll("[data-cp-push-for]");
  const known = Array.prototype.some.call(steps, function(node) {
    return node.getAttribute("data-cp-push-for") === platform;
  });
  mankaiPushDeviceEach(steps, function(node) {
    node.hidden = node.getAttribute("data-cp-push-for") !== (known ? platform : "other");
  });
  ui.kinds.hidden = state.mode !== "on" && state.mode !== "off";
}
function mankaiPushDeviceConfirmKey(data, subscription) {
  return data.login && subscription && subscription.endpoint ? data.login + "|" + subscription.endpoint : "";
}
function mankaiPushDeviceConfirm(ui, state) {
  const key = state.mode === "on" ? mankaiPushDeviceConfirmKey(ui.data, state.subscription) : "";
  if (!key || localStorage.getItem("mankaiPushConfirmed") === key || mankaiPushDeviceNeedsPost(state.subscription.endpoint)) {
    return Promise.resolve();
  }
  return mankaiPushDevicePost(ui.data, {
    action: "mankai_push_known",
    nonce: ui.data.nonce,
    endpoint: state.subscription.endpoint
  }).then(function(json) {
    const known = json && json.success && json.data ? json.data.known : null;
    if (known === true) {
      localStorage.setItem("mankaiPushConfirmed", key);
      return null;
    }
    if (known !== false) {
      return null;
    }
    return mankaiPushDeviceDrop(state.subscription, ui.data).then(
      function() {
        mankaiPushDevicePaint(ui, { mode: "off" });
      }
    );
  }).catch(function() {
  });
}
function mankaiPushDeviceRefresh(ui) {
  return mankaiPushDeviceRead(ui.data).then(function(state) {
    mankaiPushDevicePaint(ui, state);
    return mankaiPushDeviceConfirm(ui, state);
  });
}
function mankaiPushDeviceBusy(button, text) {
  const label = button.querySelector(
    ".cpm-action__label, .cpm-push__label"
  );
  const before = label ? label.textContent : "";
  button.disabled = true;
  button.setAttribute("aria-busy", "true");
  if (label) {
    label.textContent = text;
  }
  return function() {
    button.disabled = false;
    button.removeAttribute("aria-busy");
    if (label) {
      label.textContent = before;
    }
  };
}
function mankaiPushDeviceAsk() {
  return new Promise(function(resolve) {
    const asked = Notification.requestPermission(resolve);
    if (asked && asked.then) {
      asked.then(resolve);
    }
  });
}
function mankaiPushDeviceSubscribe(data) {
  return navigator.serviceWorker.ready.then(function(reg) {
    return reg.pushManager.subscribe({
      userVisibleOnly: true,
      applicationServerKey: mankaiPushDeviceVapidBytes(data.vapid)
    });
  });
}
function mankaiPushDeviceRegister(data, subscription) {
  return mankaiPushDevicePost(
    data,
    mankaiPushDeviceSubscribeFields(data, subscription)
  ).then(function(json) {
    if (json && json.success) {
      mankaiPushDeviceRemember(subscription.endpoint, data.user);
      localStorage.setItem(
        "mankaiPushConfirmed",
        mankaiPushDeviceConfirmKey(data, subscription)
      );
      return true;
    }
    return false;
  }).catch(function() {
    return false;
  }).then(function(ok) {
    if (ok || !subscription.unsubscribe) {
      return ok;
    }
    return subscription.unsubscribe().then(
      function() {
        return false;
      },
      function() {
        return false;
      }
    );
  });
}
function mankaiPushDeviceTurnOn(ui, button) {
  const strings = ui.data.strings;
  const done = mankaiPushDeviceBusy(button, strings.turningOn);
  let problem = "";
  mankaiPushDeviceShow(ui.msg, "", false);
  mankaiPushDeviceAsk().then(function(permission) {
    if (permission !== "granted") {
      problem = permission === "denied" ? "" : strings.turnOnLater;
      return null;
    }
    return mankaiPushDeviceSubscribe(ui.data);
  }).then(function(subscription) {
    if (!subscription) {
      return true;
    }
    return mankaiPushDeviceRegister(ui.data, subscription);
  }).then(function(registered) {
    problem = registered ? problem : strings.turnOnFailed;
  }).catch(function() {
    problem = strings.turnOnFailed;
  }).then(function() {
    done();
    return mankaiPushDeviceRefresh(ui);
  }).then(function() {
    mankaiPushDeviceShow(
      ui.msg,
      ui.state.mode === "on" ? "" : problem,
      false
    );
  });
}
function mankaiPushDeviceTurnOff(ui, button) {
  const subscription = ui.state.subscription;
  const endpoint = subscription && subscription.endpoint ? subscription.endpoint : "";
  const done = mankaiPushDeviceBusy(button, ui.data.strings.turningOff);
  mankaiPushDeviceShow(ui.msg, "", false);
  const pending = subscription && subscription.unsubscribe ? subscription.unsubscribe() : Promise.resolve();
  pending.then(function() {
    if (!endpoint) {
      return null;
    }
    return mankaiPushDevicePost(ui.data, {
      action: "mankai_push_unsubscribe",
      nonce: ui.data.nonce,
      endpoint
    });
  }).catch(function() {
    return null;
  }).then(function() {
    localStorage.removeItem("mankaiPushEndpoint");
    localStorage.removeItem("mankaiPushPostedAt");
    localStorage.removeItem("mankaiPushUser");
    done();
    return mankaiPushDeviceRefresh(ui);
  });
}
function mankaiPushDeviceTestResult(ui, json) {
  const strings = ui.data.strings;
  if (!json || !json.success) {
    mankaiPushDeviceShow(ui.msg, strings.testFailed, false);
    return;
  }
  const info = json.data || {};
  if (info.throttled) {
    mankaiPushDeviceShow(ui.msg, strings.testWait, false);
  } else if (info.queued === 0) {
    mankaiPushDeviceShow(ui.msg, strings.testNone, false);
  } else {
    mankaiPushDeviceShow(ui.msg, strings.testSent, true);
  }
}
function mankaiPushDeviceTest(ui, button) {
  const done = mankaiPushDeviceBusy(button, ui.data.strings.sending);
  mankaiPushDeviceShow(ui.msg, "", false);
  mankaiPushDevicePost(ui.data, {
    action: "mankai_push_test",
    nonce: ui.data.nonce
  }).then(function(json) {
    done();
    mankaiPushDeviceTestResult(ui, json);
  }).catch(function() {
    done();
    mankaiPushDeviceShow(ui.msg, ui.data.strings.testFailed, false);
  });
}
function mankaiPushDeviceCollect(root) {
  const fields = {};
  mankaiPushDeviceEach(
    root.querySelectorAll("[data-cp-push-pref]"),
    function(node) {
      const key = node.getAttribute("data-cp-push-pref");
      if (!key) {
        return;
      }
      if (node.type === "checkbox") {
        fields[key] = node.checked ? "1" : "0";
      } else {
        fields[key] = node.value;
      }
    }
  );
  return fields;
}
function mankaiPushDeviceSnapshot(root) {
  const prefs = {};
  mankaiPushDeviceEach(
    root.querySelectorAll("[data-cp-push-pref]"),
    function(node) {
      const key = node.getAttribute("data-cp-push-pref");
      prefs[key] = node.type === "checkbox" ? node.checked : Number(node.value);
    }
  );
  return prefs;
}
function mankaiPushDeviceSyncHours(ui) {
  const box = ui.root.querySelector(
    '[data-cp-push-pref="reminders_before"]'
  );
  if (ui.hours && box) {
    ui.hours.hidden = !box.checked;
  }
}
function mankaiPushDeviceRestore(ui) {
  mankaiPushDeviceEach(
    ui.root.querySelectorAll("[data-cp-push-pref]"),
    function(node) {
      const key = node.getAttribute("data-cp-push-pref");
      if (!Object.prototype.hasOwnProperty.call(ui.saved, key)) {
        return;
      }
      if (node.type === "checkbox") {
        node.checked = !!ui.saved[key];
      } else {
        node.value = String(ui.saved[key]);
      }
    }
  );
  mankaiPushDeviceSyncHours(ui);
}
function mankaiPushDeviceFlashSaved(ui) {
  window.clearTimeout(ui.savedTimer);
  mankaiPushDeviceShow(ui.savedMsg, ui.data.strings.saved, true);
  ui.savedTimer = window.setTimeout(function() {
    mankaiPushDeviceShow(ui.savedMsg, "", true);
  }, MANKAI_PUSH_SAVED_SHOWN);
}
function mankaiPushDeviceSavePrefs(ui) {
  if (ui.saving) {
    ui.dirty = true;
    return;
  }
  ui.saving = true;
  ui.dirty = false;
  const fields = mankaiPushDeviceCollect(ui.root);
  const snapshot = mankaiPushDeviceSnapshot(ui.root);
  fields.action = "mankai_push_prefs_save";
  fields.nonce = ui.data.nonce;
  window.clearTimeout(ui.savedTimer);
  mankaiPushDeviceShow(ui.savedMsg, "", true);
  mankaiPushDevicePost(ui.data, fields).then(function(json) {
    return !!(json && json.success);
  }).catch(function() {
    return false;
  }).then(function(ok) {
    ui.saving = false;
    if (ok) {
      ui.saved = snapshot;
    }
    if (ui.dirty) {
      mankaiPushDeviceSavePrefs(ui);
    } else if (ok) {
      mankaiPushDeviceFlashSaved(ui);
    } else {
      mankaiPushDeviceRestore(ui);
      mankaiPushDeviceShow(
        ui.savedMsg,
        ui.data.strings.saveFailed,
        false
      );
    }
  });
}
function mankaiPushDeviceBind(ui) {
  ui.root.addEventListener("change", function(event) {
    const target = event.target;
    if (!target || !target.getAttribute || !target.getAttribute("data-cp-push-pref")) {
      return;
    }
    mankaiPushDeviceSyncHours(ui);
    mankaiPushDeviceSavePrefs(ui);
  });
  ui.root.addEventListener("click", function(event) {
    const button = event.target && event.target.closest ? event.target.closest("[data-cp-push-action]") : null;
    if (!button || button.disabled) {
      return;
    }
    const action = button.getAttribute("data-cp-push-action");
    if (action === "on") {
      mankaiPushDeviceTurnOn(ui, button);
    } else if (action === "off") {
      mankaiPushDeviceTurnOff(ui, button);
    } else if (action === "test") {
      mankaiPushDeviceTest(ui, button);
    }
  });
}
function mankaiPushDeviceWatch(ui) {
  function again() {
    mankaiPushDeviceRefresh(ui);
  }
  document.addEventListener("visibilitychange", function() {
    if (document.visibilityState === "visible") {
      again();
    }
  });
  if (navigator.permissions && navigator.permissions.query) {
    navigator.permissions.query({ name: "notifications" }).then(function(status) {
      status.addEventListener("change", again);
    }).catch(function() {
    });
  }
}
function mankaiPushDeviceResync(data) {
  if (typeof Notification === "undefined" || Notification.permission !== "granted") {
    return;
  }
  if (!("serviceWorker" in navigator)) {
    return;
  }
  navigator.serviceWorker.ready.then(function(reg) {
    if (!reg.pushManager) {
      return null;
    }
    return reg.pushManager.getSubscription();
  }).then(function(subscription) {
    if (!subscription || !subscription.endpoint) {
      return null;
    }
    if (mankaiPushDeviceOtherUser(data)) {
      return mankaiPushDeviceDrop(subscription, data);
    }
    if (!localStorage.getItem("mankaiPushUser") && data.user) {
      localStorage.setItem("mankaiPushUser", data.user);
    }
    if (!mankaiPushDeviceNeedsPost(subscription.endpoint)) {
      return null;
    }
    return mankaiPushDevicePost(
      data,
      mankaiPushDeviceSubscribeFields(data, subscription)
    ).then(function(json) {
      if (json && json.success) {
        mankaiPushDeviceRemember(
          subscription.endpoint,
          data.user
        );
      }
    });
  }).catch(function() {
  });
}
(function() {
  const data = window.mankaiPushDevice;
  if (!data || !data.strings) {
    return;
  }
  const root = document.querySelector("[data-cp-push-device]");
  if (!root || root.getAttribute("data-cp-push-bound") === "1") {
    return;
  }
  root.setAttribute("data-cp-push-bound", "1");
  const ui = {
    root,
    data,
    states: root.querySelectorAll("[data-cp-push-state]"),
    kinds: root.querySelector("[data-cp-push-kinds]"),
    msg: root.querySelector("[data-cp-push-msg]"),
    savedMsg: root.querySelector("[data-cp-push-saved]"),
    hours: root.querySelector("[data-cp-push-hours]"),
    state: { mode: "" },
    saved: Object.assign({}, data.prefs),
    saving: false,
    dirty: false,
    savedTimer: 0
  };
  mankaiPushDeviceBind(ui);
  mankaiPushDeviceWatch(ui);
  mankaiPushDeviceRefresh(ui);
  mankaiPushDeviceResync(data);
})();
