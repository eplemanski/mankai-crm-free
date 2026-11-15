(function() {
  const data = window.mankaiMobileBlockTime;
  const form = document.getElementById(data.formId);
  if (!form) {
    return;
  }
  const fb = document.getElementById("cpm-block-feedback");
  const title = document.getElementById("cpm-block-title");
  const date = document.getElementById("cpm-block-date");
  const allDay = document.getElementById("cpm-block-allday");
  const allDayHint = document.getElementById("cpm-block-allday-hint");
  const timesRow = document.getElementById("cpm-block-times");
  const start = document.getElementById("cpm-block-start");
  const end = document.getElementById("cpm-block-end");
  const reason = document.getElementById("cpm-block-reason");
  const btn = form.querySelector('[type="submit"]');
  const btnLabel = btn ? btn.querySelector(".cpm-action__label") : null;
  function show(text, ok) {
    fb.classList.toggle("is-ok", !!ok);
    fb.textContent = text;
    fb.hidden = !text;
    if (text) {
      fb.scrollIntoView({ block: "nearest" });
    }
  }
  function fieldError(input, text) {
    const line = document.getElementById(input.id + "-error");
    if (line) {
      line.textContent = text;
      line.hidden = !text;
    }
    if (text) {
      input.setAttribute("aria-invalid", "true");
    } else {
      input.removeAttribute("aria-invalid");
    }
  }
  function setBusy(busy) {
    if (btn) {
      btn.disabled = busy;
    }
    if (btnLabel) {
      btnLabel.textContent = busy ? data.i18n.blocking : data.i18n.block;
    }
  }
  function validate() {
    let first = null;
    function fail(input, text) {
      fieldError(input, text);
      first = first || input;
    }
    [title, date, end].forEach(function(input) {
      fieldError(input, "");
    });
    if (!title.value.trim()) {
      fail(title, data.i18n.needTitle);
    }
    if (!date.value) {
      fail(date, data.i18n.needDate);
    } else if (date.min && date.value < date.min) {
      fail(date, data.i18n.pastDate);
    }
    if (!allDay.checked && !(start.value && end.value > start.value)) {
      fail(end, data.i18n.endBefore);
    }
    if (first) {
      first.focus();
    }
    return !first;
  }
  function syncAllDay() {
    timesRow.hidden = allDay.checked;
    if (allDayHint) {
      allDayHint.textContent = allDay.checked ? data.i18n.allDayOn : data.i18n.allDayOff;
    }
  }
  allDay.addEventListener("change", function() {
    syncAllDay();
    fieldError(end, "");
  });
  [title, date, end].forEach(function(input) {
    input.addEventListener("input", function() {
      fieldError(input, "");
    });
  });
  start.addEventListener("input", function() {
    fieldError(end, "");
  });
  function done() {
    form.reset();
    syncAllDay();
    if (window.mankaiAdminPortalSheet) {
      window.mankaiAdminPortalSheet.close(data.sheetId);
    }
    if (window.mankaiPortalToast) {
      window.mankaiPortalToast.show({
        variant: "success",
        title: data.i18n.doneTitle,
        message: data.i18n.blocked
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
    if (!validate()) {
      return;
    }
    const block = {
      title: title.value,
      start_date: date.value,
      end_date: date.value,
      all_day: allDay.checked ? 1 : 0
    };
    if (!block.all_day) {
      block.start_time = start.value;
      block.end_time = end.value;
    }
    if (reason.value) {
      block.reason = reason.value;
    }
    const fd = new FormData();
    fd.append("action", "mankai_cal_add_blocked");
    fd.append("nonce", data.nonce);
    fd.append("data", JSON.stringify(block));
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
        done();
        return;
      }
      if (resp && resp.data && resp.data.code === "slot_conflict" && window.mankaiSlotCheck) {
        window.mankaiSlotCheck.blockRefused(resp.data);
      }
      let msg = data.i18n.failed;
      if (resp && resp.data && typeof resp.data === "string") {
        msg = resp.data;
      } else if (resp && resp.data && resp.data.message) {
        msg = resp.data.message;
      }
      show(msg, false);
    }).catch(function() {
      setBusy(false);
      show(data.i18n.network, false);
    });
  });
})();
