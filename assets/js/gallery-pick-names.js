(function() {
  const HANDLE = "mankai-gallery-pick-names";
  const parts = window.MankaiGalleryEditorParts = window.MankaiGalleryEditorParts || {};
  if (parts[HANDLE]) {
    return;
  }
  const STORE_KEY = "cpGalleryPickNamesEditor";
  const COPIED_MS = 2e3;
  let running = false;
  const offs = [];
  const timers = /* @__PURE__ */ new Set();
  function later(run, ms) {
    const id = window.setTimeout(() => {
      timers.delete(id);
      run();
    }, ms);
    timers.add(id);
    return id;
  }
  function pane() {
    return document.getElementById("cp-g-insp-picknames");
  }
  function showEditor(editor) {
    const root = pane();
    if (!root) {
      return false;
    }
    const blocks = root.querySelectorAll("[data-cp-g-names-editor]");
    let found = false;
    blocks.forEach((block) => {
      if (block.getAttribute("data-cp-g-names-editor") === editor) {
        found = true;
      }
    });
    if (!found) {
      return false;
    }
    blocks.forEach((block) => {
      block.hidden = block.getAttribute("data-cp-g-names-editor") !== editor;
    });
    return true;
  }
  function remember(editor) {
    try {
      window.localStorage.setItem(STORE_KEY, editor);
    } catch {
    }
  }
  function recalled() {
    try {
      return window.localStorage.getItem(STORE_KEY) || "";
    } catch {
      return "";
    }
  }
  function announce(text) {
    const root = pane();
    const status = root && root.querySelector("[data-cp-g-names-status]");
    if (status) {
      status.textContent = "";
      later(() => {
        status.textContent = text;
      }, 50);
    }
  }
  function flash(button, text) {
    if (!button.dataset.label) {
      button.dataset.label = button.textContent;
    }
    button.textContent = text;
    button.classList.add("is-copied");
    announce(text);
    const earlier = Number(button.dataset.timer || 0);
    window.clearTimeout(earlier);
    timers.delete(earlier);
    button.dataset.timer = String(
      later(() => {
        button.textContent = button.dataset.label;
        button.classList.remove("is-copied");
      }, COPIED_MS)
    );
  }
  function copySelected(field) {
    field.focus();
    field.select();
    field.setSelectionRange(0, field.value.length);
    try {
      return document.execCommand("copy");
    } catch {
      return false;
    }
  }
  function copy(button) {
    const field = document.getElementById(
      button.getAttribute("data-cp-g-names-copy") || ""
    );
    if (!field) {
      return;
    }
    const done = () => flash(button, button.getAttribute("data-copied") || "");
    const manual = () => {
      field.focus();
      field.select();
      announce(button.getAttribute("data-manual") || "");
    };
    if (window.isSecureContext && navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(field.value).then(
        done,
        () => copySelected(field) ? done() : manual()
      );
      return;
    }
    if (copySelected(field)) {
      done();
    } else {
      manual();
    }
  }
  function onChange(event) {
    const select = event.target;
    if (!select || !select.matches || !select.matches("[data-cp-g-names-select]")) {
      return;
    }
    if (showEditor(select.value)) {
      remember(select.value);
    }
  }
  function onClick(event) {
    const button = event.target && event.target.closest ? event.target.closest("[data-cp-g-names-copy]") : null;
    if (button) {
      event.preventDefault();
      copy(button);
    }
  }
  function restore() {
    const saved = recalled();
    const root = pane();
    const select = root && root.querySelector("[data-cp-g-names-select]");
    if (saved && select && showEditor(saved)) {
      select.value = saved;
    }
  }
  function start() {
    if (running) {
      return;
    }
    running = true;
    document.addEventListener("change", onChange);
    document.addEventListener("click", onClick);
    offs.push(
      () => document.removeEventListener("change", onChange),
      () => document.removeEventListener("click", onClick)
    );
    if ("loading" === document.readyState) {
      document.addEventListener("DOMContentLoaded", restore);
      offs.push(
        () => document.removeEventListener("DOMContentLoaded", restore)
      );
    } else {
      restore();
    }
  }
  function stop() {
    running = false;
    offs.splice(0).forEach((off) => off());
    timers.forEach((id) => window.clearTimeout(id));
    timers.clear();
  }
  parts[HANDLE] = { start, stop, running: () => running };
  start();
})();
