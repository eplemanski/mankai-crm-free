function mankaiOtherDevicesShow(node, text, ok) {
  if (!node) {
    return;
  }
  node.textContent = text;
  node.classList.toggle("is-ok", !!ok);
  node.setAttribute("role", ok ? "status" : "alert");
  node.hidden = !text;
}
function mankaiOtherDevicesAsk(strings) {
  const dialog = window.mankaiPortalDialog;
  if (!dialog || typeof dialog.confirm !== "function") {
    return null;
  }
  return dialog.confirm({
    title: strings.confirmTitle,
    message: strings.confirmMessage,
    confirmLabel: strings.confirmOk,
    cancelLabel: strings.cancel,
    danger: true
  });
}
function mankaiOtherDevicesBusy(button, text) {
  const label = button.querySelector(
    ".cpm-action__label, .cpm-others__label"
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
function mankaiOtherDevicesOwnAddress() {
  if (!("serviceWorker" in navigator) || !("PushManager" in window)) {
    return Promise.resolve("");
  }
  const read = Promise.resolve().then(function() {
    return navigator.serviceWorker.getRegistration();
  }).then(function(reg) {
    return reg && reg.pushManager ? reg.pushManager.getSubscription() : null;
  }).then(function(subscription) {
    return subscription && subscription.endpoint ? String(subscription.endpoint) : "";
  });
  const late = new Promise(function(resolve) {
    window.setTimeout(resolve, 5e3, null);
  });
  return Promise.race([read, late]).catch(function() {
    return null;
  });
}
function mankaiOtherDevicesPost(data, address) {
  return fetch(data.ajaxUrl, {
    method: "POST",
    credentials: "same-origin",
    headers: {
      "Content-Type": "application/x-www-form-urlencoded"
    },
    body: new URLSearchParams({
      action: data.action,
      nonce: data.nonce,
      endpoint: address
    }).toString()
  }).then(function(response) {
    return response.json();
  });
}
function mankaiOtherDevicesRun(ui) {
  const done = mankaiOtherDevicesBusy(ui.button, ui.data.strings.working);
  mankaiOtherDevicesShow(ui.msg, "", false);
  mankaiOtherDevicesOwnAddress().then(function(address) {
    if (address === null) {
      mankaiOtherDevicesShow(
        ui.msg,
        ui.data.strings.noAddress,
        false
      );
      return null;
    }
    return mankaiOtherDevicesPost(ui.data, address).then(
      function(json) {
        const info = json && json.data ? json.data : {};
        mankaiOtherDevicesShow(
          ui.msg,
          info.message || ui.data.strings.failed,
          !!(json && json.success)
        );
      }
    );
  }).catch(function() {
    mankaiOtherDevicesShow(ui.msg, ui.data.strings.failed, false);
  }).then(done);
}
function mankaiOtherDevicesClick(ui) {
  const asked = mankaiOtherDevicesAsk(ui.data.strings);
  if (!asked) {
    mankaiOtherDevicesShow(ui.msg, ui.data.strings.noDialog, false);
    return;
  }
  asked.then(function(yes) {
    if (yes) {
      mankaiOtherDevicesRun(ui);
    }
  });
}
(function() {
  const data = window.mankaiOtherDevices;
  if (!data || !data.strings) {
    return;
  }
  const root = document.querySelector("[data-cp-other-devices]");
  if (!root || root.getAttribute("data-cp-other-devices-bound") === "1") {
    return;
  }
  root.setAttribute("data-cp-other-devices-bound", "1");
  const ui = {
    data,
    button: root.querySelector("[data-cp-other-devices-action]"),
    msg: root.querySelector("[data-cp-other-devices-msg]")
  };
  if (!ui.button) {
    return;
  }
  ui.button.addEventListener("click", function() {
    if (!ui.button.disabled) {
      mankaiOtherDevicesClick(ui);
    }
  });
})();
