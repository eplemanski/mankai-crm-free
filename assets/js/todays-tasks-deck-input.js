(function() {
  "use strict";
  const D = window.mankaiTasksDeck = window.mankaiTasksDeck || {};
  D.parts = D.parts || {};
  if (D.parts.input || !D.parts.main || !D.ui.stage) {
    return;
  }
  D.parts.input = true;
  const S = D.state;
  const ui = D.ui;
  const phone = ui.phone;
  const COMMIT_PX = 110;
  let drag = null;
  function onDown(e) {
    const el = e.target.closest ? e.target.closest(".cp-tasks-deck-card") : null;
    if (!el || el.dataset.d !== "0" || D.flows && D.flows.isOpen() || e.pointerType === "mouse" && e.button !== 0 || e.target.closest("a, button, input, textarea, select")) {
      return;
    }
    drag = {
      el,
      id: e.pointerId,
      x0: e.clientX,
      y0: e.clientY,
      dx: 0,
      on: false
    };
  }
  function onMove(e) {
    if (!drag || e.pointerId !== drag.id) {
      return;
    }
    const dx = e.clientX - drag.x0;
    if (!drag.on) {
      if (Math.abs(dx) < 6) {
        return;
      }
      if (Math.abs(e.clientY - drag.y0) > Math.abs(dx)) {
        drag = null;
        return;
      }
      drag.on = true;
      try {
        drag.el.setPointerCapture(e.pointerId);
      } catch {
      }
      ui.stage.classList.add("is-dragging");
    }
    drag.dx = dx;
    const style = drag.el.style;
    style.transform = "translate3d(" + dx + "px, -6px, 0) rotate(" + dx * 0.035 + "deg)";
    style.setProperty(
      "--do",
      Math.max(0, Math.min(1, dx / COMMIT_PX))
    );
    style.setProperty(
      "--lt",
      Math.max(0, Math.min(1, -dx / COMMIT_PX))
    );
    ui.stage.style.setProperty(
      "--p",
      Math.min(1, Math.abs(dx) / (ui.stage.offsetWidth * 0.45))
    );
  }
  function onUp(e) {
    if (!drag || e.pointerId !== drag.id) {
      return;
    }
    const { el, dx, on } = drag;
    drag = null;
    if (!on) {
      return;
    }
    ui.stage.classList.remove("is-dragging");
    ui.stage.style.removeProperty("--p");
    el.style.transform = "";
    el.style.removeProperty("--do");
    el.style.removeProperty("--lt");
    if (e.type === "pointercancel") {
      return;
    }
    if (dx > COMMIT_PX) {
      D.doNow();
    } else if (dx < -COMMIT_PX) {
      D.askLater();
    }
  }
  function inField(target) {
    return !!target && !!target.closest && !!target.closest(
      'input, textarea, select, [contenteditable="true"]'
    );
  }
  function onKey(e) {
    if (!S.open || document.querySelector(".cp-portal-dialog-overlay")) {
      return;
    }
    if ((e.ctrlKey || e.metaKey) && !e.altKey && String(e.key).toLowerCase() === "s") {
      e.preventDefault();
      return;
    }
    if (e.key === "Escape" && phone) {
      return;
    }
    if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.altKey || inField(e.target)) {
      return;
    }
    if (e.key === "ArrowRight") {
      e.preventDefault();
      D.doNow();
    } else if (e.key === "ArrowLeft") {
      e.preventDefault();
      D.askLater();
    }
  }
  ui.stage.addEventListener("pointerdown", onDown);
  ui.stage.addEventListener("pointermove", onMove);
  ui.stage.addEventListener("pointerup", onUp);
  ui.stage.addEventListener("pointercancel", onUp);
  document.addEventListener("keydown", onKey);
})();
