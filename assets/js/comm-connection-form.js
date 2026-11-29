(function() {
  const i18n = window.mankaiCommSettings.i18n;
  function start() {
    const form = document.getElementById("cp-cs-form");
    const ajaxUrlEl = document.getElementById("cp-cs-ajax-url");
    const nonceEl = document.getElementById("cp_comm_settings_nonce");
    const btn = document.getElementById("cp-cs-send-test-btn");
    const result = document.getElementById("cp-cs-send-result");
    if (!form || !ajaxUrlEl || !nonceEl || !btn || !result || btn.dataset.cpBound) {
      return null;
    }
    btn.dataset.cpBound = "1";
    function showResult(text, ok) {
      result.textContent = text;
      result.classList.toggle("is-ok", ok);
      result.classList.toggle("is-error", !ok);
    }
    function onClick() {
      const fd = new FormData();
      fd.set("action", "mankai_comm_send_test_email");
      fd.set("cp_comm_settings_nonce", nonceEl.value);
      btn.disabled = true;
      btn.textContent = i18n.sendingTest;
      result.textContent = "";
      fetch(ajaxUrlEl.value, {
        method: "POST",
        body: fd,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(d) {
        showResult(
          d.success ? String(d.data) : d.data || i18n.testFailed,
          !!d.success
        );
      }).catch(function() {
        showResult(i18n.testFailed, false);
      }).finally(function() {
        btn.disabled = false;
        btn.textContent = i18n.sendTest;
      });
    }
    btn.addEventListener("click", onClick);
    return function stop() {
      btn.removeEventListener("click", onClick);
      delete btn.dataset.cpBound;
    };
  }
  (window.mankaiPageScripts = window.mankaiPageScripts || {}).commConnection = start;
  start();
})();
