(function() {
  const C = window.mankaiGalleryProtect;
  if (!C || window.mankaiGalleryProtectReady) {
    return;
  }
  window.mankaiGalleryProtectReady = true;
  const T = C.i18n || {};
  const staff = "staff" === C.mode;
  const CONTROLS = 'a, button, input, textarea, select, label, [role="button"]';
  const SHIELD = '<svg class="cp-protect-note__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><rect x="9" y="10.5" width="6" height="5" rx="1"/><path d="M10.5 10.5V9a1.5 1.5 0 0 1 3 0v1.5"/></svg>';
  const CLOSE = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>';
  let hideTimer = 0;
  let veilTimer = 0;
  let staffNoted = false;
  function onPhoto(target) {
    const el = target && 1 === target.nodeType ? target : target && target.parentElement;
    const zone = el && el.closest("[data-cp-protect]");
    if (!zone) {
      return false;
    }
    const control = el.closest(CONTROLS);
    return "IMG" === el.tagName || !control || !zone.contains(control);
  }
  function noticeEl() {
    let el = document.getElementById("cp-protect-note");
    if (el) {
      return el;
    }
    el = document.createElement("div");
    el.id = "cp-protect-note";
    el.className = "cp-protect-note";
    el.setAttribute("role", "status");
    el.setAttribute("aria-live", "polite");
    el.innerHTML = SHIELD + '<div class="cp-protect-note__body"><strong class="cp-protect-note__title"></strong><span class="cp-protect-note__text"></span></div><button type="button" class="cp-protect-note__x">' + CLOSE + "</button>";
    const close = el.querySelector(".cp-protect-note__x");
    close.setAttribute("aria-label", T.close || "");
    close.addEventListener("click", hideNotice);
    document.body.appendChild(el);
    return el;
  }
  function notice(reason) {
    const words = {
      save: [T.saveTitle, C.download ? T.downloadText : T.saveText],
      shot: [T.shotTitle, C.download ? T.downloadText : T.shotText],
      inspect: [T.inspectTitle, T.inspectText],
      print: [T.printTitle, T.printText],
      staff: [T.staffTitle, T.staffText]
    }[reason];
    if (!words) {
      return;
    }
    const el = noticeEl();
    el.querySelector(".cp-protect-note__title").textContent = words[0] || "";
    el.querySelector(".cp-protect-note__text").textContent = words[1] || "";
    window.requestAnimationFrame(() => el.classList.add("is-visible"));
    clearTimeout(hideTimer);
    hideTimer = setTimeout(hideNotice, "staff" === reason ? 7e3 : 5e3);
  }
  function hideNotice() {
    const el = document.getElementById("cp-protect-note");
    if (el) {
      el.classList.remove("is-visible");
    }
  }
  function guard(e) {
    if (!onPhoto(e.target)) {
      return;
    }
    if (staff) {
      if (!staffNoted && "contextmenu" === e.type) {
        staffNoted = true;
        notice("staff");
      }
      return;
    }
    e.preventDefault();
    if ("contextmenu" === e.type) {
      notice("save");
    }
  }
  function screenshot() {
    document.documentElement.classList.add("cp-protect-veil");
    clearTimeout(veilTimer);
    veilTimer = setTimeout(
      () => document.documentElement.classList.remove("cp-protect-veil"),
      1600
    );
    try {
      navigator.clipboard.writeText("").catch(() => {
      });
    } catch {
    }
    notice("shot");
  }
  function letterOf(e) {
    if (/^[a-z]$/i.test(e.key || "")) {
      return e.key.toLowerCase();
    }
    return /^Key[A-Z]$/.test(e.code || "") ? e.code.slice(3).toLowerCase() : "";
  }
  function onKeyDown(e) {
    const letter = letterOf(e);
    const mod = e.ctrlKey || e.metaKey;
    if (mod && "p" === letter && !e.shiftKey && !e.altKey) {
      e.preventDefault();
      notice("print");
      return;
    }
    if (!C.inspect) {
      return;
    }
    const devtools = "F12" === e.key || mod && e.shiftKey && /^[ijck]$/.test(letter) || e.metaKey && e.altKey && /^[ijcu]$/.test(letter);
    const savePage = mod && !e.shiftKey && !e.altKey && /^[su]$/.test(letter);
    if (devtools || savePage) {
      e.preventDefault();
      e.stopPropagation();
      notice("inspect");
    } else if (e.metaKey && e.shiftKey && /^Digit[345]$/.test(e.code || "")) {
      screenshot();
    }
  }
  function onKeyUp(e) {
    if (C.inspect && ("PrintScreen" === e.key || "PrintScreen" === e.code)) {
      screenshot();
    }
  }
  document.addEventListener("contextmenu", guard, true);
  document.addEventListener("dragstart", guard, true);
  if (!staff && C.keys) {
    document.addEventListener("keydown", onKeyDown, true);
    document.addEventListener("keyup", onKeyUp, true);
    window.addEventListener("beforeprint", () => notice("print"));
  }
})();
