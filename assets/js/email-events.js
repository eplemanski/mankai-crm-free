(function() {
  const ajaxUrl = window.mankaiEmailEvents.ajaxUrl;
  const previewNonce = window.mankaiEmailEvents.previewNonce;
  const debounceTimers = {};
  const tabs = document.querySelectorAll("[data-cp-ee-tab]");
  const panels = document.querySelectorAll("[data-cp-ee-panel]");
  const scopeInput = document.getElementById("cp-ee-scope-input");
  for (let ti = 0; ti < tabs.length; ti++) {
    (function(tab) {
      tab.addEventListener("click", function(e) {
        e.preventDefault();
        const key = tab.getAttribute("data-cp-ee-tab");
        for (let i = 0; i < tabs.length; i++) {
          tabs[i].classList.remove("is-active");
          tabs[i].setAttribute("aria-selected", "false");
        }
        for (let i = 0; i < panels.length; i++) {
          panels[i].classList.remove("cp-ee-panel--active");
          panels[i].setAttribute("hidden", "hidden");
        }
        tab.classList.add("is-active");
        tab.setAttribute("aria-selected", "true");
        const target = document.querySelector(
          '[data-cp-ee-panel="' + key + '"]'
        );
        if (target) {
          target.classList.add("cp-ee-panel--active");
          target.removeAttribute("hidden");
        }
        if (scopeInput) {
          scopeInput.value = key;
        }
      });
    })(tabs[ti]);
  }
  const hdrs = document.querySelectorAll(".cp-ee-accordion__header");
  for (let hi = 0; hi < hdrs.length; hi++) {
    (function(hdr) {
      function eeToggleAccordion() {
        const acc = hdr.parentElement;
        acc.classList.toggle("is-open");
        const open = acc.classList.contains("is-open");
        hdr.setAttribute("aria-expanded", open ? "true" : "false");
        if (open) {
          const key = acc.getAttribute("data-ee-key");
          if (key) {
            updatePreview(key);
          }
        }
      }
      hdr.addEventListener("click", eeToggleAccordion);
      hdr.addEventListener("keydown", function(e) {
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          eeToggleAccordion();
        }
      });
    })(hdrs[hi]);
  }
  const colorPicker = document.getElementById("cp-email-accent-color");
  const hexInput = document.getElementById("cp-email-accent-hex");
  if (colorPicker && hexInput) {
    colorPicker.addEventListener("input", function() {
      hexInput.value = colorPicker.value;
    });
    hexInput.addEventListener("input", function() {
      const v = hexInput.value.trim();
      if (/^#[0-9a-fA-F]{6}$/.test(v)) {
        colorPicker.value = v;
      }
    });
  }
  function gatherEventCfg(key) {
    return typeof window.mankaiEmailEvents.gatherCfg === "function" ? window.mankaiEmailEvents.gatherCfg(key) : null;
  }
  function updatePreview(key) {
    const iframe = document.getElementById("ee-preview-" + key);
    if (!iframe) {
      return;
    }
    const cfg = gatherEventCfg(key);
    const fd = new FormData();
    fd.append("action", "mankai_portal_email_preview");
    fd.append("nonce", previewNonce);
    fd.append("event_key", key);
    for (const k in cfg) {
      if (cfg.hasOwnProperty(k)) {
        fd.append("event_cfg[" + k + "]", cfg[k]);
      }
    }
    const xhr = new XMLHttpRequest();
    xhr.open("POST", ajaxUrl, true);
    xhr.onreadystatechange = function() {
      if (xhr.readyState === 4 && xhr.status === 200) {
        try {
          const res = JSON.parse(xhr.responseText);
          if (res.success && res.data && res.data.html) {
            iframe.srcdoc = res.data.html;
          }
        } catch {
        }
      }
    };
    xhr.send(fd);
  }
  function schedulePreview(key) {
    if (debounceTimers[key]) {
      clearTimeout(debounceTimers[key]);
    }
    debounceTimers[key] = setTimeout(function() {
      updatePreview(key);
    }, 600);
  }
  window.mankaiEmailEvents.schedulePreview = schedulePreview;
  const triggers = document.querySelectorAll(".cp-ee-preview-trigger");
  for (let pi = 0; pi < triggers.length; pi++) {
    (function(el) {
      el.addEventListener("input", function() {
        const acc = el.closest(".cp-ee-accordion");
        if (acc) {
          schedulePreview(acc.getAttribute("data-ee-key"));
        }
      });
      el.addEventListener("change", function() {
        const acc = el.closest(".cp-ee-accordion");
        if (acc) {
          schedulePreview(acc.getAttribute("data-ee-key"));
        }
      });
    })(triggers[pi]);
  }
  const globalInputs = document.querySelectorAll(
    ".cp-ee-global-fields input, .cp-ee-global-fields textarea"
  );
  for (let gi = 0; gi < globalInputs.length; gi++) {
    (function(el) {
      el.addEventListener("input", function() {
        const openAccs = document.querySelectorAll(
          ".cp-ee-accordion.is-open"
        );
        for (let oi = 0; oi < openAccs.length; oi++) {
          schedulePreview(
            openAccs[oi].getAttribute("data-ee-key")
          );
        }
      });
    })(globalInputs[gi]);
  }
})();
