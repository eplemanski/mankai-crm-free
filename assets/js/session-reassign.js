(function() {
  if (window.mankaiSessionReassignReady) {
    return;
  }
  window.mankaiSessionReassignReady = true;
  const DIALOG = "[data-cp-session-reassign]";
  const OPENER = '[data-cp-choice-dialog-open="cp-sv-reassign"]';
  const config = () => window.mankaiSessionReassign || {};
  function loadPicker() {
    if (window.MankaiClientPicker || document.querySelector("script[data-cp-sr-picker]")) {
      return;
    }
    const script = document.createElement("script");
    script.src = config().pickerUrl;
    script.setAttribute("data-cp-sr-picker", "");
    document.head.appendChild(script);
  }
  const dialogOf = (el) => el && el.closest ? el.closest(".cp-choice-dialog" + DIALOG) : null;
  function say(dialog, text) {
    const line = dialog.querySelector("[data-cp-session-reassign-error]");
    if (!line) {
      return;
    }
    line.textContent = text || "";
    line.hidden = !text;
  }
  document.addEventListener("click", (event) => {
    if (event.target.closest && event.target.closest(OPENER)) {
      loadPicker();
    }
  });
  document.addEventListener("cp-client-picker:pick", (event) => {
    const dialog = dialogOf(event.target);
    if (!dialog) {
      return;
    }
    const row = event.detail && event.detail.row;
    const next = dialog.querySelector("[data-cp-session-reassign-next]");
    const to = dialog.querySelector("[data-cp-session-reassign-to]");
    if (next) {
      next.disabled = !row;
    }
    if (to) {
      to.textContent = row ? row.name || row.email || "" : "";
    }
    say(dialog, null);
  });
  document.addEventListener("submit", (event) => {
    const form = event.target;
    const dialog = form && form.matches && form.matches("[data-cp-session-reassign-form]") ? dialogOf(form) : null;
    if (!dialog) {
      return;
    }
    event.preventDefault();
    const picked = form.querySelector(".cp-client-picker__value");
    if (!picked || "" === picked.value) {
      return;
    }
    const go = dialog.querySelector("[data-cp-session-reassign-go]");
    const label = go ? go.querySelector("span") : null;
    const idle = label ? label.textContent : "";
    if (go) {
      go.disabled = true;
      if (label && go.getAttribute("data-cp-session-reassign-busy")) {
        label.textContent = go.getAttribute(
          "data-cp-session-reassign-busy"
        );
      }
    }
    say(dialog, null);
    window.fetch(form.getAttribute("action"), {
      method: "POST",
      body: new window.FormData(form),
      credentials: "same-origin"
    }).then((response) => response.json()).then((reply) => {
      if (reply && reply.success) {
        if (window.mankaiPortalToast && window.mankaiPortalToast.show) {
          window.mankaiPortalToast.show({
            variant: "success",
            title: String(reply.data.message || "")
          });
        }
        window.location.reload();
        return;
      }
      throw new Error(
        reply && reply.data && reply.data.message ? reply.data.message : ""
      );
    }).catch((error) => {
      say(dialog, error.message || config().error);
      if (go) {
        go.disabled = false;
        if (label) {
          label.textContent = idle;
        }
      }
    });
  });
})();
