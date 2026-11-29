(function() {
  const cfg = window.mankaiSysHealthConn || {};
  const btns = document.querySelectorAll(".cp-syshealth-test-btn");
  if (!btns.length || !cfg.url) {
    return;
  }
  function setResult(slot, ok, message) {
    if (!slot) {
      return;
    }
    const pill = ok ? "cp-admin-status cp-admin-status--success cp-admin-status--solid" : "cp-admin-status cp-admin-status--danger cp-admin-status--solid";
    const label = ok ? cfg.ok || "OK" : cfg.fail || "Fail";
    slot.innerHTML = "";
    const span = document.createElement("span");
    span.className = pill;
    span.textContent = label;
    slot.appendChild(span);
    if (message) {
      const note = document.createElement("span");
      note.className = "description";
      note.textContent = message;
      slot.appendChild(note);
    }
  }
  btns.forEach(function(btn) {
    btn.addEventListener("click", function() {
      const which = btn.getAttribute("data-cp-conn-test");
      const slot = document.querySelector(
        '.cp-syshealth-test-result[data-for="' + which + '"]'
      );
      const orig = btn.textContent;
      btn.disabled = true;
      btn.textContent = btn.getAttribute("data-busy-label") || "Testing\u2026";
      if (slot) {
        slot.innerHTML = "";
      }
      const body = new URLSearchParams();
      body.append("action", "mankai_portal_health_test_connection");
      body.append("_nonce", cfg.nonce || "");
      body.append("which", which || "");
      fetch(cfg.url, {
        method: "POST",
        credentials: "same-origin",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"
        },
        body: body.toString()
      }).then(function(r) {
        return r.json();
      }).then(function(json) {
        if (json && json.success && json.data) {
          setResult(
            slot,
            !!json.data.ok,
            json.data.message || ""
          );
        } else {
          const msg = json && json.data && json.data.message ? json.data.message : cfg.requestFailed || "Request failed.";
          setResult(slot, false, msg);
        }
      }).catch(function() {
        setResult(
          slot,
          false,
          cfg.networkError || "Network error."
        );
      }).finally(function() {
        btn.disabled = false;
        btn.textContent = orig;
      });
    });
  });
})();
(function() {
  const btn = document.getElementById("cp-syshealth-copy");
  const ta = document.getElementById("cp-syshealth-report");
  if (!btn || !ta) {
    return;
  }
  btn.addEventListener("click", function() {
    const text = ta.value;
    const label = btn.querySelector(".cp-ap-context-command-bar__label");
    const done = function() {
      const copied = btn.getAttribute("data-copied-label") || "Copied!";
      if (label) {
        const orig = label.textContent;
        label.textContent = copied;
        setTimeout(function() {
          label.textContent = orig;
        }, 1600);
        return;
      }
      const origBtn = btn.textContent;
      btn.textContent = copied;
      setTimeout(function() {
        btn.textContent = origBtn;
      }, 1600);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function() {
        ta.classList.add("is-copy-fallback");
        ta.removeAttribute("aria-hidden");
        ta.focus();
        ta.select();
        done();
      });
    } else {
      ta.classList.add("is-copy-fallback");
      ta.removeAttribute("aria-hidden");
      ta.focus();
      ta.select();
      try {
        document.execCommand("copy");
      } catch {
      }
      done();
    }
  });
})();
