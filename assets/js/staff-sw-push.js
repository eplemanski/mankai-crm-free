function mankaiStaffPushText(value, fallback) {
  if (typeof value === "string" && value) {
    return value;
  }
  return fallback;
}
function mankaiStaffPushButtons(actions) {
  const buttons = [];
  const answers = {};
  if (!Array.isArray(actions)) {
    return { buttons, answers };
  }
  actions.forEach(function(item) {
    if (buttons.length < 2 && item && typeof item.action === "string" && item.action && typeof item.title === "string" && item.title) {
      buttons.push({ action: item.action, title: item.title });
      answers[item.action] = typeof item.url === "string" ? item.url : "";
    }
  });
  return { buttons, answers };
}
function mankaiStaffPushOptions(note, config) {
  const title = mankaiStaffPushText(
    note.title,
    mankaiStaffPushText(config.pushTitle, "Mankai")
  );
  const options = {
    body: mankaiStaffPushText(
      note.body,
      mankaiStaffPushText(config.pushBody, "You have a new update.")
    ),
    data: {
      url: mankaiStaffPushText(note.url, config.startUrl || ""),
      refresh: note.refresh
    },
    icon: config.iconUrl || ""
  };
  if (typeof note.tag === "string" && note.tag) {
    options.tag = note.tag;
  }
  const buttons = mankaiStaffPushButtons(note.actions);
  if (buttons.buttons.length) {
    options.actions = buttons.buttons;
    options.data.answers = buttons.answers;
  }
  return { title, options };
}
function mankaiStaffPushApplyBadge(badge) {
  if (typeof badge !== "number" || !self.navigator || typeof self.navigator.setAppBadge !== "function") {
    return Promise.resolve();
  }
  return Promise.resolve(self.navigator.setAppBadge(badge)).catch(
    function() {
      return null;
    }
  );
}
function mankaiStaffPushShow(payload) {
  const note = payload && typeof payload === "object" ? payload : {};
  const config = self.mankaiStaffSw || {};
  const built = mankaiStaffPushOptions(note, config);
  return self.registration.showNotification(built.title, built.options);
}
self.mankaiStaffPush = {
  show(payload) {
    return mankaiStaffPushShow(payload);
  }
};
function mankaiStaffPushClickUrl(data) {
  const config = self.mankaiStaffSw || {};
  const start = typeof config.startUrl === "string" ? config.startUrl : "";
  const raw = data && typeof data.url === "string" ? data.url : "";
  if (!raw) {
    return start;
  }
  let parsed;
  try {
    parsed = new URL(raw, self.location.origin);
  } catch {
    return start;
  }
  const admin = typeof config.adminPhpPath === "string" ? config.adminPhpPath : "";
  if (parsed.origin !== self.location.origin || parsed.pathname !== admin) {
    return start;
  }
  return parsed.href;
}
function mankaiStaffPushFocus(client, url) {
  if (!client.navigate) {
    return self.clients.openWindow(url);
  }
  return client.navigate(url).then(function(next) {
    const focused = next || client;
    if (focused && focused.focus) {
      return focused.focus();
    }
    return focused;
  }).catch(function() {
    return self.clients.openWindow(url);
  });
}
function mankaiStaffPushOpen(url) {
  return self.clients.matchAll({
    type: "window",
    includeUncontrolled: true
  }).then(function(clientList) {
    const scope = self.registration.scope;
    for (let i = 0; i < clientList.length; i++) {
      const client = clientList[i];
      if (client.url && client.url.indexOf(scope) === 0) {
        return mankaiStaffPushFocus(client, url);
      }
    }
    return self.clients.openWindow(url);
  });
}
function mankaiStaffPushSavedSuffix(config) {
  return mankaiStaffPushText(
    config && config.savedOffline,
    "Saved for offline."
  );
}
function mankaiStaffPushWarm(payload) {
  const refresh = payload && payload.refresh;
  if (!Array.isArray(refresh) || !refresh.length) {
    return Promise.resolve();
  }
  if (!self.mankaiSwOffline || typeof self.mankaiSwOffline.warm !== "function") {
    return Promise.resolve();
  }
  const note = payload && typeof payload === "object" ? payload : {};
  const config = self.mankaiStaffSw || {};
  const built = mankaiStaffPushOptions(note, config);
  return Promise.resolve().then(function() {
    return self.mankaiSwOffline.warm(refresh);
  }).then(function(result) {
    const saved = result && typeof result.saved === "number" ? result.saved : 0;
    const total = result && typeof result.total === "number" ? result.total : 0;
    if (total < 1 || saved !== total || total !== refresh.length) {
      return null;
    }
    const options = {};
    Object.keys(built.options).forEach(function(key) {
      options[key] = built.options[key];
    });
    const body = typeof built.options.body === "string" ? built.options.body : "";
    options.body = (body + " " + mankaiStaffPushSavedSuffix(config)).trim();
    options.silent = true;
    return self.registration.showNotification(built.title, options);
  }).catch(function() {
    return null;
  });
}
self.addEventListener("push", function(event) {
  let payload = null;
  if (event.data) {
    try {
      payload = event.data.json();
    } catch {
      payload = null;
    }
  }
  const shown = self.mankaiStaffPush.show(payload);
  const badge = payload && typeof payload.badge === "number" ? payload.badge : null;
  event.waitUntil(
    shown.then(function() {
      if (null === badge) {
        return null;
      }
      return mankaiStaffPushApplyBadge(badge);
    }).then(function() {
      return mankaiStaffPushWarm(payload);
    })
  );
});
function mankaiStaffPushClickTarget(data, action) {
  const answers = data && data.answers ? data.answers : null;
  if (!action || !answers || !(action in answers)) {
    return mankaiStaffPushClickUrl(data);
  }
  const url = answers[action];
  if (typeof url !== "string" || !url) {
    return null;
  }
  return mankaiStaffPushClickUrl({ url });
}
self.addEventListener("notificationclick", function(event) {
  event.notification.close();
  const target = mankaiStaffPushClickTarget(
    event.notification.data,
    event.action || ""
  );
  if (null === target) {
    return;
  }
  event.waitUntil(mankaiStaffPushOpen(target));
});
