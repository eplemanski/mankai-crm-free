(function() {
  const data = window.mankaiMobileAvailability;
  const form = document.getElementById(data.formId);
  if (!form) {
    return;
  }
  const fb = document.getElementById("cpm-avail-feedback");
  const btn = form.querySelector('[type="submit"]');
  const btnLabel = btn ? btn.querySelector(".cpm-action__label") : null;
  const dayKeys = [
    "monday",
    "tuesday",
    "wednesday",
    "thursday",
    "friday",
    "saturday",
    "sunday"
  ];
  form.addEventListener("change", function(e) {
    const box = e.target;
    if (box.type !== "checkbox" || !box.hasAttribute("data-day")) {
      return;
    }
    const times = form.querySelector(
      '[data-times="' + box.getAttribute("data-day") + '"]'
    );
    if (times) {
      times.hidden = !box.checked;
    }
  });
  function show(text, ok) {
    fb.classList.toggle("is-ok", !!ok);
    fb.textContent = text;
    fb.hidden = !text;
    if (text) {
      fb.scrollIntoView({ block: "nearest" });
    }
  }
  function setBusy(busy) {
    if (btn) {
      btn.disabled = busy;
    }
    if (btnLabel) {
      btnLabel.textContent = busy ? data.i18n.saving : data.i18n.save;
    }
  }
  function done(message) {
    if (window.mankaiAdminPortalSheet) {
      window.mankaiAdminPortalSheet.close(data.sheetId);
    }
    if (window.mankaiPortalToast) {
      window.mankaiPortalToast.show({
        variant: "success",
        title: data.i18n.doneTitle,
        message
      });
    }
    if (window.mankaiMobileCal && window.mankaiMobileCal.refresh) {
      window.mankaiMobileCal.refresh();
    } else {
      window.location.reload();
    }
  }
  form.addEventListener("submit", function(e) {
    e.preventDefault();
    show("");
    const days = [];
    for (let i = 0; i < dayKeys.length; i++) {
      const dk = dayKeys[i];
      const cb = form.querySelector(
        'input[type="checkbox"][data-day="' + dk + '"]'
      );
      const st = form.querySelector(
        'input[type="time"][data-day="' + dk + '"][data-field="start"]'
      );
      const et = form.querySelector(
        'input[type="time"][data-day="' + dk + '"][data-field="end"]'
      );
      days.push({
        day_of_week: dk,
        start_time: st ? st.value : "09:00",
        end_time: et ? et.value : "17:00",
        is_available: cb && cb.checked ? 1 : 0
      });
    }
    const fd = new FormData();
    fd.append("action", "mankai_cal_save_availability");
    fd.append("nonce", data.nonce);
    fd.append("days", JSON.stringify(days));
    setBusy(true);
    fetch(data.ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      setBusy(false);
      if (resp && resp.success) {
        done(
          resp.data && resp.data.message ? String(resp.data.message) : data.i18n.saved
        );
        return;
      }
      let err = data.i18n.failed;
      if (resp && resp.data) {
        if (typeof resp.data === "string") {
          err = resp.data;
        } else if (resp.data.message) {
          err = String(resp.data.message);
        }
      }
      show(err, false);
    }).catch(function() {
      setBusy(false);
      show(data.i18n.network, false);
    });
  });
})();
