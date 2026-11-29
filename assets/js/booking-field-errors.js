(function() {
  if (typeof window.mankaiBfFieldErrors === "function") {
    return;
  }
  window.mankaiBfFieldErrors = function(errors, stepOrder) {
    let first = null;
    for (const fid in errors) {
      if (!Object.prototype.hasOwnProperty.call(errors, fid)) {
        continue;
      }
      const wrap = document.querySelector(
        '[data-field-id="' + String(fid).replace(/"/g, "") + '"]'
      );
      if (!wrap) {
        continue;
      }
      wrap.classList.add("has-error");
      const em = wrap.querySelector(".cp-bf-error-msg");
      if (em) {
        em.textContent = String(errors[fid]);
      }
      const stepEl = wrap.closest ? wrap.closest(".cp-bf-step") : null;
      const sid = stepEl ? stepEl.getAttribute("data-step") : "";
      if (sid && (first === null || stepOrder.indexOf(sid) < stepOrder.indexOf(first))) {
        first = sid;
      }
    }
    return first;
  };
})();
