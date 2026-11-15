window.mankaiSlotCheck = window.mankaiSlotCheck || {};
window.mankaiSlotCheck.forms = Object.assign(
  window.mankaiSlotCheck.forms || {},
  {
    "#cp-se-panel-addons-form": "panel",
    "#cp-se-panel-reschedule-form": "panel",
    "#cp-se-panel-basics-form": "panel"
  }
);
window.mankaiSlotCheck.kindOf = function(form) {
  if (!form || !form.matches) {
    return "";
  }
  const forms = window.mankaiSlotCheck.forms;
  const hit = Object.keys(forms).find(function(selector) {
    return form.matches(selector);
  });
  return hit ? forms[hit] : "";
};
window.mankaiSlotCheck.ask = function(form, kind) {
  const fd = new FormData(form);
  fd.set("action", "mankai_portal_session_slot_check");
  fd.set("cp_slot_kind", kind);
  return fetch(window.mankaiSlotCheckData.ajaxUrl, {
    method: "POST",
    body: fd,
    credentials: "same-origin"
  }).then(function(r) {
    return r.json();
  }).then(function(resp) {
    const data = resp && !resp.success ? resp.data : null;
    return data && data.code === "slot_conflict" ? data : null;
  }).catch(function() {
    return null;
  });
};
window.mankaiSlotCheck.months = window.mankaiSlotCheck.months || {};
window.mankaiSlotCheck.freeDays = function(ask, month) {
  const key = [month, ask.type, ask.duration, ask.exclude, ask.lead].join(
    "|"
  );
  const kept = window.mankaiSlotCheck.months[key];
  if (kept && Date.now() - kept.at < 6e4) {
    return kept.days;
  }
  const fd = window.mankaiSlotCheck.askForm("mankai_cal_quick_month", ask);
  fd.append("month", month);
  const days = fetch(ask.ajaxUrl, {
    method: "POST",
    body: fd,
    credentials: "same-origin"
  }).then(function(r) {
    return r.json();
  }).then(function(resp) {
    if (resp && resp.success && resp.data && resp.data.days) {
      return resp.data.days;
    }
    throw new Error("mankai_cal_quick_month");
  }).catch(function() {
    delete window.mankaiSlotCheck.months[key];
    return {};
  });
  window.mankaiSlotCheck.months[key] = { at: Date.now(), days };
  return days;
};
window.mankaiSlotCheck.askForm = function(action, ask) {
  const fd = new FormData();
  fd.append("action", action);
  fd.append("nonce", ask.nonce || "");
  fd.append("session_type", ask.type || "");
  fd.append("session_duration", String(ask.duration || 0));
  fd.append("exclude_session_id", String(ask.exclude || 0));
  fd.append("pick_lead_id", String(ask.lead || 0));
  return fd;
};
window.mankaiSlotCheck.grayDays = function(cells, ask, cls, askCls) {
  const byMonth = {};
  Array.prototype.forEach.call(cells, function(cell) {
    const month = (cell.getAttribute("data-date") || "").slice(0, 7);
    if (month) {
      byMonth[month] = (byMonth[month] || []).concat([cell]);
    }
  });
  Object.keys(byMonth).forEach(function(month) {
    window.mankaiSlotCheck.freeDays(ask, month).then(function(days) {
      byMonth[month].forEach(function(cell) {
        const state = days[cell.getAttribute("data-date")];
        if (state === false) {
          cell.classList.add(cls);
          cell.disabled = true;
        } else if (state === "ask" && askCls) {
          cell.classList.add(askCls);
        }
      });
    });
  });
};
window.mankaiSlotCheck.anywayParts = function(words, row) {
  const phone = document.body.classList.contains(
    "cp-admin-portal--mobile-surface"
  );
  const kit = phone ? ["cpm-action-secondary", "cpm-field", "cpm-label", "cpm-input"] : [
    "crm-btn crm-btn--secondary crm-btn--sm",
    "crm-field",
    "crm-field__label",
    "crm-field__input"
  ];
  const make = function(tag, cls, text) {
    const el = document.createElement(tag);
    el.className = cls;
    el.textContent = text || "";
    return el;
  };
  const parts = {
    box: make("div", "cp-slot-anyway"),
    open: make(
      "button",
      (row && !phone ? "cp-slot-anyway__row" : kit[0]) + " cp-slot-anyway__open",
      words.open
    ),
    form: make("div", "cp-slot-anyway__form"),
    field: make("div", kit[1] + " cp-slot-anyway__field"),
    label: make("label", kit[2], words.label),
    input: make("input", kit[3]),
    use: make("button", kit[0] + " cp-slot-anyway__use", words.use),
    hint: make("p", "cp-slot-anyway__hint", words.hint),
    msg: make("p", "cp-slot-anyway__msg")
  };
  parts.open.type = "button";
  parts.use.type = "button";
  parts.input.type = "time";
  parts.input.step = "300";
  parts.input.id = "cp-slot-anyway-" + Date.now();
  parts.label.htmlFor = parts.input.id;
  parts.msg.setAttribute("role", "alert");
  parts.form.hidden = true;
  parts.msg.hidden = true;
  parts.field.appendChild(parts.label);
  parts.field.appendChild(parts.input);
  [parts.field, parts.use, parts.hint, parts.msg].forEach(function(el) {
    parts.form.appendChild(el);
  });
  parts.box.appendChild(parts.open);
  parts.box.appendChild(parts.form);
  return parts;
};
window.mankaiSlotCheck.anywayAsk = function(ask, time) {
  const fd = window.mankaiSlotCheck.askForm("mankai_cal_quick_time", ask);
  fd.append("date", ask.date);
  fd.append("time", time);
  return fetch(ask.ajaxUrl, {
    method: "POST",
    body: fd,
    credentials: "same-origin"
  }).then(function(r) {
    return r.json();
  }).then(function(resp) {
    return {
      ok: !!(resp && resp.success),
      data: resp && resp.data || {}
    };
  }).catch(function() {
    return { ok: false, data: {} };
  });
};
window.mankaiSlotCheck.showInPanel = function(el) {
  for (let box = el.parentElement; box; box = box.parentElement) {
    const style = window.getComputedStyle(box);
    if (/auto|scroll/.test(style.overflowY) && box.scrollHeight > box.clientHeight) {
      const at = el.getBoundingClientRect();
      const within = box.getBoundingClientRect();
      box.scrollTop += at.top + at.height / 2 - (within.top + within.height / 2);
      return;
    }
    if (style.position === "fixed") {
      return;
    }
  }
};
window.mankaiSlotCheck.anyway = function(host, ask, onPick) {
  const words = (window.mankaiSlotCheckData.i18n || {}).anyway || {};
  const parts = window.mankaiSlotCheck.anywayParts(words, ask.row);
  const say = function(text, taken) {
    parts.msg.textContent = text || "";
    parts.msg.hidden = !text;
    if (taken && taken.conflict && taken.conflict.url && taken.dialog) {
      const link = document.createElement("a");
      link.className = "cp-slot-anyway__link";
      link.href = taken.conflict.url;
      link.textContent = taken.dialog.open || "";
      parts.msg.appendChild(document.createTextNode(" "));
      parts.msg.appendChild(link);
    }
    if (text) {
      window.mankaiSlotCheck.showInPanel(parts.msg);
    }
  };
  const use = function() {
    const time = parts.input.value;
    if (!time) {
      say(words.missing);
      return;
    }
    parts.use.disabled = true;
    parts.use.textContent = words.checking;
    say("");
    const asked = window.mankaiSlotCheck.anywayAsk(ask, time).then(function(res) {
      parts.use.disabled = false;
      parts.use.textContent = words.use;
      if (res.ok && res.data.value) {
        parts.form.hidden = true;
        parts.open.hidden = false;
        onPick(res.data);
        return true;
      }
      say(res.data.message || words.failed, res.data);
      return false;
    });
    window.mankaiSlotCheck.checking = asked;
    asked.then(function() {
      if (window.mankaiSlotCheck.checking === asked) {
        window.mankaiSlotCheck.checking = null;
      }
    });
  };
  parts.open.addEventListener("click", function() {
    parts.open.hidden = true;
    parts.form.hidden = false;
    parts.input.focus();
    window.mankaiSlotCheck.showInPanel(parts.form);
  });
  parts.use.addEventListener("click", use);
  parts.input.addEventListener("keydown", function(e) {
    if (e.key === "Enter") {
      e.preventDefault();
      use();
    }
  });
  host.appendChild(parts.box);
  return parts.box;
};
window.mankaiSlotCheck.withSlot = function(day, picked) {
  const slots = (day.slots || []).filter(function(slot) {
    return slot.value !== picked.value;
  }).concat([picked]).sort(function(a, b) {
    return a.value < b.value ? -1 : 1;
  });
  return { slots, note: "", anyway: !!day.anyway };
};
window.mankaiSlotCheck.blockRefused = function(taken) {
  const words = taken.dialog || {};
  return window.mankaiPortalDialog.confirm({
    title: words.title || "",
    message: taken.message || "",
    confirmLabel: words.open || "",
    cancelLabel: words.cancel || ""
  }).then(function(open) {
    if (open && taken.conflict && taken.conflict.url) {
      window.location.href = taken.conflict.url;
    }
  });
};
window.mankaiSlotCheck.dialog = function(taken) {
  window.mankaiSlotCheck.months = {};
  const words = taken.dialog || {};
  const link = document.createElement("a");
  link.href = taken.conflict && taken.conflict.url || "#";
  link.textContent = words.open || "";
  return window.mankaiPortalDialog.confirm({
    title: words.title || "",
    message: taken.message || "",
    detailHtml: link.textContent ? link.outerHTML : "",
    confirmLabel: words.pick || "",
    cancelLabel: words.cancel || ""
  });
};
window.mankaiSlotCheck.send = function(form, submitter) {
  form.setAttribute("data-cp-slot-free", "1");
  if (typeof form.requestSubmit === "function") {
    form.requestSubmit(
      submitter && submitter.form === form ? submitter : void 0
    );
  } else {
    form.submit();
  }
};
window.mankaiSlotCheck.hex = function(text) {
  let out = "";
  for (let i = 0; i < text.length; i++) {
    out += ("0" + text.charCodeAt(i).toString(16)).slice(-2);
  }
  return out;
};
window.mankaiSlotCheck.pickAnotherTime = window.mankaiSlotCheck.pickAnotherTime || function(form, taken) {
  if (form && form.matches("#cp-se-panel-reschedule-form")) {
    return;
  }
  const wrap = document.querySelector(".cp-sv-wrap.cp-sv-view");
  if (!wrap) {
    return;
  }
  const btn = document.createElement("button");
  btn.type = "button";
  btn.hidden = true;
  btn.className = "cp-sv-panel-trigger";
  btn.setAttribute("data-cp-panel", "reschedule");
  if (taken.reason === "addons" && taken.addons_json) {
    btn.setAttribute(
      "data-cp-panel-arg",
      "ao" + window.mankaiSlotCheck.hex(taken.addons_json)
    );
  }
  wrap.appendChild(btn);
  btn.click();
  wrap.removeChild(btn);
};
window.mankaiSlotCheck.ready = window.mankaiSlotCheck.ready || function() {
  return true;
};
window.mankaiSlotCheck.onSubmit = function(e) {
  const form = e.target;
  const kind = window.mankaiSlotCheck.kindOf(form);
  if (!kind || !window.mankaiSlotCheck.ready(form, kind)) {
    return;
  }
  if (form.getAttribute("data-cp-slot-free") === "1") {
    form.removeAttribute("data-cp-slot-free");
    return;
  }
  e.preventDefault();
  e.stopImmediatePropagation();
  const submitter = e.submitter;
  window.mankaiSlotCheck.ask(form, kind).then(function(taken) {
    if (!taken) {
      window.mankaiSlotCheck.send(form, submitter);
      return;
    }
    window.mankaiSlotCheck.dialog(taken).then(function(pick) {
      if (pick) {
        window.mankaiSlotCheck.pickAnotherTime(form, taken);
      }
    });
  });
};
window.mankaiSlotCheck.showRefused = function() {
  const refused = window.mankaiSlotCheckData.refused;
  if (!refused || !refused.message) {
    return;
  }
  if (refused.code === "slot_conflict" && refused.session_id) {
    window.mankaiSlotCheck.dialog(refused).then(function(pick) {
      if (pick) {
        window.mankaiSlotCheck.pickAnotherTime(null, refused);
      }
    });
  } else if (window.mankaiPortalToast) {
    window.mankaiPortalToast.show({
      variant: "error",
      title: window.mankaiSlotCheckData.i18n.notSaved,
      message: refused.message
    });
  }
  if (window.history && window.history.replaceState) {
    const url = new URL(window.location.href);
    url.searchParams.delete("cp_slot_refused");
    window.history.replaceState({}, "", url.toString());
  }
};
if (!window.mankaiSlotCheck.bound) {
  window.mankaiSlotCheck.bound = true;
  document.addEventListener(
    "submit",
    window.mankaiSlotCheck.onSubmit,
    true
  );
  if ("loading" === document.readyState) {
    document.addEventListener(
      "DOMContentLoaded",
      window.mankaiSlotCheck.showRefused
    );
  } else {
    window.mankaiSlotCheck.showRefused();
  }
}
