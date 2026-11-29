(function() {
  const dayKeys = [
    "monday",
    "tuesday",
    "wednesday",
    "thursday",
    "friday",
    "saturday",
    "sunday"
  ];
  function readDays(form) {
    return dayKeys.map(function(dow) {
      const row = form.querySelector(
        '[data-cps-cal-avail-row="' + dow + '"]'
      );
      function val(field, fallback) {
        const el = row ? row.querySelector(
          '[data-cps-cal-avail-field="' + field + '"]'
        ) : null;
        return el && el.value ? String(el.value) : fallback;
      }
      const on = row ? row.querySelector('[data-cps-cal-avail-field="on"]') : null;
      return {
        day_of_week: dow,
        start_time: val("start", "09:00"),
        end_time: val("end", "17:00"),
        is_available: on && on.checked ? 1 : 0
      };
    });
  }
  function bindSave(form, data) {
    const note = document.getElementById("cps-cal-avail-feedback");
    const noteText = note ? note.querySelector(".cps-notice__text") : null;
    let busy = false;
    function say(msg, ok) {
      const toast = window.mankaiPortalToast;
      if (toast && typeof toast.show === "function") {
        toast.show({
          variant: ok ? "success" : "error",
          title: ok ? data.savedTitle : "",
          message: msg
        });
      }
      if (!note || !noteText) {
        return;
      }
      if (!ok) {
        noteText.textContent = msg;
      }
      note.classList.toggle("cps-notice--danger", !ok);
      note.hidden = ok;
    }
    form.addEventListener("submit", function(e) {
      e.preventDefault();
      if (busy) {
        return;
      }
      busy = true;
      if (note) {
        note.hidden = true;
      }
      const body = new FormData();
      body.append("action", "mankai_cal_save_availability");
      body.append("nonce", data.nonce);
      body.append("days", JSON.stringify(readDays(form)));
      fetch(data.ajaxUrl, {
        method: "POST",
        body,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(resp) {
        busy = false;
        if (resp && resp.success) {
          window.mankaiPortalUnsavedGuard.saved(form);
          say(data.saved, true);
        } else {
          let msg = data.failed;
          if (resp && resp.data) {
            if (typeof resp.data === "string") {
              msg = resp.data;
            } else if (resp.data.message) {
              msg = String(resp.data.message);
            }
          }
          say(msg, false);
        }
      }).catch(function() {
        busy = false;
        say(data.failed, false);
      });
    });
  }
  function start(save) {
    const form = document.getElementById(
      "cp-portal-settings-cal-availability-form"
    );
    if (!form || form.getAttribute("data-cps-cal-avail-ready") === "1") {
      return null;
    }
    form.setAttribute("data-cps-cal-avail-ready", "1");
    function onChange(e) {
      const cb = e.target.closest('[data-cps-cal-avail-field="on"]');
      const row = cb ? cb.closest("[data-cps-cal-avail-row]") : null;
      if (row) {
        row.classList.toggle("is-open", cb.checked);
      }
    }
    form.addEventListener("change", onChange);
    if (save && window.mankaiSettingsAvailability) {
      bindSave(form, window.mankaiSettingsAvailability);
    }
    return function stop() {
      form.removeEventListener("change", onChange);
      form.removeAttribute("data-cps-cal-avail-ready");
    };
  }
  (window.mankaiPageScripts = window.mankaiPageScripts || {}).settingsAvailability = function() {
    return start(false);
  };
  start(true);
})();
