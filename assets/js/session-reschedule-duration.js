(function() {
  const root = document.querySelector("[data-cp-se-duration]");
  if (!root || root.getAttribute("data-cp-bound") === "1") {
    return;
  }
  root.setAttribute("data-cp-bound", "1");
  const MAX_MINUTES = 24 * 60 + 59;
  const total = document.getElementById("cp-se-duration");
  const hoursEl = document.getElementById("cp-se-duration-hours");
  const minsEl = document.getElementById("cp-se-duration-mins");
  const custom = root.querySelector(".cp-se-duration__custom");
  const customPill = root.querySelector("[data-custom]");
  const presetPills = root.querySelectorAll("[data-minutes]");
  let settle = 0;
  function readInt(el) {
    const n = parseInt(String(el.value || ""), 10);
    return isNaN(n) ? 0 : n;
  }
  function clamp(n, lo, hi) {
    return Math.max(lo, Math.min(hi, n));
  }
  function setPressed(pill, on) {
    pill.classList.toggle("is-selected", on);
    pill.setAttribute("aria-pressed", on ? "true" : "false");
  }
  function showPressed(minutes) {
    const open = !custom.hidden;
    presetPills.forEach(function(pill) {
      const same = Number(pill.getAttribute("data-minutes")) === minutes;
      setPressed(pill, !open && same);
    });
    setPressed(customPill, open);
  }
  function setMinutes(minutes, delay) {
    const mins = clamp(minutes, 0, MAX_MINUTES);
    total.value = String(mins);
    hoursEl.value = String(Math.floor(mins / 60));
    minsEl.value = String(mins % 60).padStart(2, "0");
    showPressed(mins);
    window.clearTimeout(settle);
    settle = window.setTimeout(function() {
      total.dispatchEvent(new Event("change", { bubbles: true }));
    }, delay);
  }
  function fromFields() {
    const hours = clamp(readInt(hoursEl), 0, 24);
    const mins = clamp(readInt(minsEl), 0, 59);
    setMinutes(hours * 60 + mins, 0);
  }
  function step(part, dir) {
    const unit = part === "hours" ? 60 : 5;
    setMinutes(readInt(total) + dir * unit, 220);
  }
  function bindStep(btn) {
    const part = btn.getAttribute("data-step");
    const dir = parseInt(btn.getAttribute("data-dir"), 10) || 0;
    let wait = 0;
    let hold = 0;
    function stop() {
      window.clearTimeout(wait);
      window.clearInterval(hold);
    }
    btn.addEventListener("pointerdown", function(e) {
      if (e.pointerType === "mouse" && e.button !== 0) {
        return;
      }
      e.preventDefault();
      step(part, dir);
      wait = window.setTimeout(function() {
        hold = window.setInterval(function() {
          step(part, dir);
        }, 120);
      }, 380);
    });
    ["pointerup", "pointerleave", "pointercancel"].forEach(
      function(name) {
        btn.addEventListener(name, stop);
      }
    );
    btn.addEventListener("click", function(e) {
      if (e.detail === 0) {
        step(part, dir);
      }
    });
  }
  presetPills.forEach(function(pill) {
    pill.addEventListener("click", function() {
      custom.hidden = true;
      setMinutes(Number(pill.getAttribute("data-minutes")), 0);
    });
  });
  customPill.addEventListener("click", function() {
    custom.hidden = false;
    showPressed(readInt(total));
  });
  root.querySelectorAll(".cp-se-duration__step").forEach(bindStep);
  hoursEl.addEventListener("change", fromFields);
  minsEl.addEventListener("change", fromFields);
  showPressed(readInt(total));
})();
