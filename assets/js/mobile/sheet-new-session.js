(function() {
  const form = document.getElementById(
    window.mankaiMobileNewSession.formId
  );
  if (!form || form.getAttribute("data-ns-bound") === "1") {
    return;
  }
  form.setAttribute("data-ns-bound", "1");
  const ajaxUrl = window.mankaiMobileNewSession.ajaxUrl;
  const calNonce = window.mankaiMobileNewSession.calNonce;
  const addNonce = window.mankaiMobileNewSession.addNonce;
  const hasTypes = window.mankaiMobileNewSession.hasTypes;
  const i18n = window.mankaiMobileNewSession.i18n;
  const DAY_NAMES = i18n.dayNames || "Sun,Mon,Tue,Wed,Thu,Fri,Sat".split(",");
  const MONTH_NAMES = i18n.monthNames || "Jan,Feb,Mar,Apr,May,Jun,Jul,Aug,Sep,Oct,Nov,Dec".split(",");
  let step = 1;
  let activeDuration = 60;
  let slotLabel = "";
  let creatingClient = false;
  let selected = null;
  let slotCache = {};
  const typeKeyIn = document.getElementById("cpm-ns-type-key");
  const titleIn = document.getElementById("cpm-ns-title");
  const titleEdit = document.getElementById("cpm-ns-title-input");
  const clientIn = document.getElementById("cpm-ns-client");
  const dateIn = document.getElementById("cpm-ns-date");
  const timeIn = document.getElementById("cpm-ns-time");
  const errorEl = form.querySelector("[data-ns-error]");
  const panesEl = form.querySelector(".cpm-ns-wizard__panes");
  const cancelBtn = form.querySelector("[data-ns-cancel]");
  const backBtn = form.querySelector("[data-ns-back]");
  const nextBtn = form.querySelector("[data-ns-next]");
  const createBtn = form.querySelector("[data-ns-create]");
  const newWrap = form.querySelector("[data-ns-new-client]");
  const monthEl = form.querySelector("[data-ns-month]");
  const daysEl = form.querySelector("[data-ns-days]");
  const slotsEl = form.querySelector("[data-ns-slots]");
  function selectedTypeRadio() {
    return form.querySelector('input[name="cpm_ns_type_pick"]:checked');
  }
  function selectedClientRadio() {
    return form.querySelector('input[name="cpm_ns_client_pick"]:checked');
  }
  function getTypeKey() {
    if (!hasTypes) {
      return "";
    }
    const r = selectedTypeRadio();
    return r ? r.value : "";
  }
  function showError(msg) {
    if (!errorEl) {
      return;
    }
    if (!msg) {
      errorEl.hidden = true;
      errorEl.textContent = "";
      return;
    }
    errorEl.textContent = msg;
    errorEl.hidden = false;
  }
  function setNext(busy) {
    if (nextBtn) {
      nextBtn.disabled = busy;
      (nextBtn.querySelector(".cpm-action__label") || nextBtn).textContent = busy ? i18n.creating : i18n.next;
    }
  }
  function syncTypeHidden() {
    const r = selectedTypeRadio();
    if (r) {
      if (typeKeyIn) {
        typeKeyIn.value = r.value || "";
      }
      if (titleIn) {
        titleIn.value = r.getAttribute("data-label") || "";
      }
      activeDuration = parseInt(r.getAttribute("data-duration"), 10) || 60;
      return;
    }
    if (titleEdit) {
      if (titleIn) {
        titleIn.value = titleEdit.value.trim();
      }
    }
  }
  function syncClientHidden() {
    const r = selectedClientRadio();
    if (!r) {
      if (clientIn) {
        clientIn.value = "";
      }
      if (newWrap) {
        newWrap.hidden = true;
      }
      return;
    }
    if (r.value === "__new__") {
      if (newWrap) {
        newWrap.hidden = false;
        newWrap.scrollIntoView({ block: "nearest" });
      }
      return;
    }
    if (clientIn) {
      clientIn.value = r.value;
    }
    if (newWrap) {
      newWrap.hidden = true;
    }
  }
  function setStep(n) {
    n = Math.max(1, Math.min(4, n));
    step = n;
    showError("");
    const panes = form.querySelectorAll("[data-ns-pane]");
    for (let i = 0; i < panes.length; i++) {
      panes[i].hidden = String(panes[i].getAttribute("data-ns-pane")) !== String(n);
    }
    const dots = form.querySelectorAll("[data-ns-goto]");
    for (let d = 0; d < dots.length; d++) {
      const sn = parseInt(dots[d].getAttribute("data-ns-goto"), 10);
      dots[d].classList.toggle("is-current", sn === n);
      dots[d].classList.toggle("is-done", sn < n);
    }
    if (cancelBtn) {
      cancelBtn.hidden = n !== 1;
    }
    if (backBtn) {
      backBtn.hidden = n === 1;
    }
    if (nextBtn) {
      nextBtn.hidden = n === 4;
    }
    if (createBtn) {
      createBtn.hidden = n !== 4;
    }
    if (panesEl) {
      panesEl.scrollTop = 0;
    }
    if (n === 2 && selectedClientRadio()) {
      selectedClientRadio().closest(".cpm-check").scrollIntoView({ block: "center" });
    }
    if (n === 3) {
      renderWeek();
    }
    if (n === 3 && selected) {
      loadSlots(ymdStr(selected));
    }
    if (n === 4) {
      fillReview();
    }
  }
  function formatDuration(mins) {
    mins = parseInt(mins, 10) || 60;
    return window.mankaiDurationWords ? window.mankaiDurationWords(mins) : mins + " min";
  }
  function setTxt(sel, val, hideEmpty) {
    const el = form.querySelector(sel);
    if (!el) {
      return;
    }
    el.textContent = val || "";
    if (hideEmpty) {
      el.hidden = !val;
    }
  }
  function formatClock(raw) {
    if (!raw) {
      return "";
    }
    if (/[ap]m/i.test(raw)) {
      return raw;
    }
    const m = String(raw).match(/^(\d{1,2}):(\d{2})/);
    if (!m) {
      return raw;
    }
    const h = parseInt(m[1], 10);
    const mins = m[2];
    if (i18n.clock24) {
      return (h < 10 ? "0" : "") + h + ":" + mins;
    }
    const ap = h >= 12 ? "PM" : "AM";
    let h12 = h % 12;
    if (!h12) {
      h12 = 12;
    }
    return h12 + ":" + mins + " " + ap;
  }
  function fillReviewCard(imgUrl, wash, typeName) {
    const card = form.querySelector("[data-ns-review-card]");
    const hero = form.querySelector("[data-ns-rev-hero]");
    const img = form.querySelector("[data-ns-rev-img]");
    if (card) {
      card.classList.toggle("has-image", !!imgUrl);
      card.classList.toggle(
        "has-placeholder",
        !!imgUrl && imgUrl.indexOf("session-cover-placeholder") !== -1
      );
      if (wash) {
        card.style.setProperty("--cpm-ns-wash", wash);
      } else {
        card.style.removeProperty("--cpm-ns-wash");
      }
    }
    if (hero && img) {
      if (imgUrl) {
        img.src = imgUrl;
        img.alt = typeName || "";
        hero.hidden = false;
      } else {
        img.removeAttribute("src");
        img.alt = "";
        hero.hidden = true;
      }
    }
  }
  function fillReview() {
    syncTypeHidden();
    const typeR = selectedTypeRadio();
    const typeName = typeR ? typeR.getAttribute("data-label") || typeR.value : titleEdit && titleEdit.value.trim() || titleIn && titleIn.value || "";
    const typeMeta = [];
    if (typeR) {
      typeMeta.push(
        formatDuration(typeR.getAttribute("data-duration"))
      );
      const price = typeR.getAttribute("data-price") || "";
      if (price) {
        typeMeta.push(price);
      }
    } else {
      typeMeta.push(formatDuration(activeDuration));
    }
    const blurb = typeR ? typeR.getAttribute("data-blurb") || "" : "";
    const clientR = selectedClientRadio();
    let cName = "";
    let cEmail = "";
    if (clientR && clientR.value === "__new__") {
      const nf = document.getElementById("cpm-ns-new-first");
      const nl = document.getElementById("cpm-ns-new-last");
      const ne = document.getElementById("cpm-ns-new-email");
      cName = ((nf && nf.value.trim()) + " " + (nl && nl.value.trim())).trim();
      cEmail = ne ? ne.value.trim() : "";
    } else if (clientR) {
      cName = clientR.getAttribute("data-name") || "";
      cEmail = clientR.getAttribute("data-email") || "";
    }
    const dateStr = dateIn ? dateIn.value : "";
    let dateLbl = "";
    if (dateStr) {
      const dt = /* @__PURE__ */ new Date(dateStr + "T12:00:00");
      dateLbl = DAY_NAMES[dt.getDay()] + ", " + MONTH_NAMES[dt.getMonth()] + " " + dt.getDate();
    }
    const imgUrl = typeR ? typeR.getAttribute("data-image") || "" : "";
    const wash = typeR ? typeR.getAttribute("data-color") || "" : "";
    const chipTxt = typeMeta.join(" \xB7 ");
    setTxt("[data-ns-rev-type]", typeName);
    setTxt("[data-ns-rev-type-meta]", imgUrl ? "" : chipTxt, true);
    setTxt("[data-ns-rev-chip]", chipTxt, true);
    setTxt("[data-ns-rev-blurb]", blurb, true);
    setTxt("[data-ns-rev-client]", cName);
    setTxt("[data-ns-rev-client-meta]", cEmail, true);
    setTxt("[data-ns-rev-date]", dateLbl);
    setTxt(
      "[data-ns-rev-time]",
      slotLabel || formatClock(timeIn ? timeIn.value : "")
    );
    fillReviewCard(imgUrl, wash, typeName);
  }
  function adoptCreatedClient(userId, name, email) {
    const list = form.querySelector("[data-ns-client-list]");
    if (!list) {
      return;
    }
    let existing = list.querySelector(
      'input[name="cpm_ns_client_pick"][value="' + String(userId) + '"]'
    );
    if (!existing) {
      const lbl = document.createElement("label");
      lbl.className = "cpm-check";
      lbl.setAttribute(
        "data-search",
        (name + " " + email).toLowerCase()
      );
      lbl.innerHTML = '<input class="cpm-check__input" type="radio" name="cpm_ns_client_pick" value="' + String(userId) + '" data-name="" data-email="" /><span class="cpm-check__mark" aria-hidden="true"></span><span class="cpm-check__body"><span class="cpm-check__title"></span><span class="cpm-check__hint"></span></span>';
      const inp = lbl.querySelector("input");
      inp.setAttribute("data-name", name);
      inp.setAttribute("data-email", email);
      lbl.querySelector(".cpm-check__title").textContent = name;
      const hint = lbl.querySelector(".cpm-check__hint");
      if (email) {
        hint.textContent = email;
      } else {
        hint.remove();
      }
      const action = list.querySelector("[data-ns-new-option]");
      if (action) {
        list.insertBefore(lbl, action);
      } else {
        list.appendChild(lbl);
      }
      existing = inp;
    }
    existing.checked = true;
    if (clientIn) {
      clientIn.value = String(userId);
    }
    if (newWrap) {
      newWrap.hidden = true;
    }
  }
  function createClientThen(nextFn) {
    let first = (document.getElementById("cpm-ns-new-first") || {}).value || "";
    let last = (document.getElementById("cpm-ns-new-last") || {}).value || "";
    let email = (document.getElementById("cpm-ns-new-email") || {}).value || "";
    let phone = (document.getElementById("cpm-ns-new-phone") || {}).value || "";
    first = first.trim();
    last = last.trim();
    email = email.trim();
    phone = phone.trim();
    if (!first) {
      showError(i18n.needFirst);
      return;
    }
    if (!email || email.indexOf("@") < 1) {
      showError(i18n.needEmail);
      return;
    }
    if (creatingClient) {
      return;
    }
    creatingClient = true;
    setNext(true);
    const fd = new FormData();
    fd.append("action", "mankai_portal_add_client");
    fd.append("nonce", addNonce);
    fd.append("cp_client_first", first);
    fd.append("cp_client_last", last);
    fd.append("cp_client_email", email);
    fd.append("cp_client_phone", phone);
    fetch(ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      creatingClient = false;
      setNext(false);
      if (resp && resp.success && resp.data && resp.data.user_id) {
        adoptCreatedClient(
          resp.data.user_id,
          (first + " " + last).trim(),
          email
        );
        nextFn();
        return;
      }
      const msg = resp && resp.data && resp.data.message ? resp.data.message : i18n.createFail;
      if (errorEl) {
        errorEl.innerHTML = msg;
        errorEl.hidden = false;
      }
    }).catch(function() {
      creatingClient = false;
      setNext(false);
      showError(i18n.netErr);
    });
  }
  function canLeaveStep(from) {
    if (from === 1) {
      if (hasTypes) {
        if (!getTypeKey()) {
          showError(i18n.pickType);
          return false;
        }
        syncTypeHidden();
        return true;
      }
      const t = titleEdit ? titleEdit.value.trim() : "";
      if (!t) {
        showError(i18n.nameSession);
        return false;
      }
      if (titleIn) {
        titleIn.value = t;
      }
      return true;
    }
    if (from === 2) {
      const r = selectedClientRadio();
      if (!r) {
        showError(i18n.pickClient);
        return false;
      }
      if (r.value === "__new__") {
        return "create";
      }
      syncClientHidden();
      if (!clientIn || !clientIn.value) {
        showError(i18n.pickClient);
        return false;
      }
      return true;
    }
    if (from === 3) {
      if (!dateIn || !dateIn.value || !timeIn || !timeIn.value) {
        showError(i18n.pickWhen);
        return false;
      }
      return true;
    }
    return true;
  }
  function goNext() {
    const gate = canLeaveStep(step);
    if (!gate) {
      return;
    }
    if (gate === "create") {
      createClientThen(function() {
        setStep(step + 1);
      });
      return;
    }
    setStep(step + 1);
  }
  form.addEventListener("change", function(e) {
    const t = e.target;
    if (!t) {
      return;
    }
    if (t.name === "cpm_ns_type_pick") {
      syncTypeHidden();
      slotCache = {};
      if (selected && step >= 3) {
        loadSlots(ymdStr(selected));
      }
    }
    if (t.name === "cpm_ns_client_pick") {
      syncClientHidden();
    }
  });
  const clientFilter = form.querySelector("[data-ns-client-filter]");
  function applyClientFilter() {
    if (!clientFilter) {
      return;
    }
    const q = clientFilter.value.trim().toLowerCase();
    clientFilter.parentNode.classList.toggle(
      "has-text",
      "" !== clientFilter.value
    );
    const opts = form.querySelectorAll(
      "[data-ns-client-list] .cpm-check"
    );
    for (let i = 0; i < opts.length; i++) {
      const hay = opts[i].getAttribute("data-search") || "";
      const isAction = opts[i].hasAttribute("data-ns-new-option");
      opts[i].hidden = !isAction && !!(q && hay.indexOf(q) === -1);
    }
  }
  if (clientFilter) {
    clientFilter.addEventListener("input", applyClientFilter);
  }
  const clientClear = form.querySelector("[data-ns-client-clear]");
  if (clientClear && clientFilter) {
    clientClear.addEventListener("click", function() {
      clientFilter.value = "";
      applyClientFilter();
      clientFilter.focus();
    });
  }
  if (nextBtn) {
    nextBtn.addEventListener("click", function() {
      goNext();
    });
  }
  if (backBtn) {
    backBtn.addEventListener("click", function(e) {
      if (step > 1) {
        e.preventDefault();
        e.stopPropagation();
        setStep(step - 1);
      }
    });
  }
  form.addEventListener("click", function(e) {
    const go = e.target.closest ? e.target.closest("[data-ns-goto]") : null;
    if (go) {
      const dest = parseInt(go.getAttribute("data-ns-goto"), 10) || 1;
      if (dest < step) {
        setStep(dest);
        return;
      }
      if (dest === step) {
        return;
      }
      if (dest === step + 1) {
        goNext();
      }
    }
  });
  form.addEventListener("submit", function(e) {
    if (step !== 4) {
      e.preventDefault();
      goNext();
      return;
    }
    syncTypeHidden();
    if (hasTypes && typeKeyIn && !typeKeyIn.value) {
      e.preventDefault();
      setStep(1);
      showError(i18n.pickType);
      return;
    }
    if (titleIn && !titleIn.value.trim()) {
      e.preventDefault();
      setStep(1);
      showError(i18n.nameSession);
      return;
    }
    if (clientIn && !clientIn.value) {
      e.preventDefault();
      setStep(2);
      showError(i18n.pickClient);
      return;
    }
    if (!dateIn.value || !timeIn.value) {
      e.preventDefault();
      setStep(3);
      showError(i18n.pickWhen);
    }
  });
  function pad(n) {
    return n < 10 ? "0" + n : "" + n;
  }
  function ymdStr(d) {
    return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate());
  }
  function addDays(d, n) {
    const r = new Date(d);
    r.setDate(r.getDate() + n);
    return r;
  }
  function startOfWeek(d) {
    const r = new Date(d);
    r.setDate(
      r.getDate() - (r.getDay() - (i18n.weekStart || 0) + 7) % 7
    );
    return r;
  }
  const today = /* @__PURE__ */ new Date();
  today.setHours(0, 0, 0, 0);
  let weekStart = startOfWeek(today);
  function renderWeek() {
    daysEl.innerHTML = "";
    const endDay = addDays(weekStart, 6);
    monthEl.textContent = MONTH_NAMES[weekStart.getMonth()] + " " + weekStart.getFullYear() + (endDay.getMonth() !== weekStart.getMonth() ? " \u2013 " + MONTH_NAMES[endDay.getMonth()] + " " + endDay.getFullYear() : "");
    for (let d = 0; d < 7; d++) {
      const dt = addDays(weekStart, d);
      const isToday = ymdStr(dt) === ymdStr(today);
      const isPast = dt < today;
      const isSel = selected && ymdStr(dt) === ymdStr(selected);
      const cell = document.createElement("button");
      cell.type = "button";
      cell.className = "cpm-resched__day" + (isToday ? " is-today" : "") + (isPast ? " is-past" : "") + (isSel ? " is-selected" : "");
      cell.disabled = isPast;
      cell.setAttribute("data-date", ymdStr(dt));
      cell.innerHTML = '<span class="cpm-resched__day-name">' + DAY_NAMES[dt.getDay()] + '</span><span class="cpm-resched__day-num">' + dt.getDate() + "</span>";
      daysEl.appendChild(cell);
    }
    grayFullDays();
  }
  function sessionAsk() {
    if (!window.mankaiSlotCheck || hasTypes && !getTypeKey()) {
      return null;
    }
    return {
      ajaxUrl,
      nonce: calNonce,
      type: getTypeKey(),
      duration: activeDuration
    };
  }
  function grayFullDays() {
    const ask = sessionAsk();
    if (ask && window.mankaiSlotCheck.grayDays) {
      window.mankaiSlotCheck.grayDays(
        daysEl.querySelectorAll("[data-date]"),
        ask,
        "is-past",
        "is-closed"
      );
    }
  }
  function offerAnyway(day, dateStr) {
    const ask = sessionAsk();
    if (!day.anyway || !ask || !window.mankaiSlotCheck.anyway) {
      return;
    }
    ask.date = dateStr;
    window.mankaiSlotCheck.anyway(slotsEl, ask, function(picked) {
      renderSlots(
        window.mankaiSlotCheck.withSlot(day, picked),
        dateStr
      );
      selectSlot(
        slotsEl.querySelector(
          '[data-slot-value="' + picked.value + '"]'
        )
      );
    });
  }
  function loadSlots(dateStr) {
    const typeKey = getTypeKey();
    if (hasTypes && !typeKey) {
      slotsEl.innerHTML = '<p class="cpm-resched__slots-empty">' + i18n.pickTypeFirst + "</p>";
      return;
    }
    slotsEl.innerHTML = '<p class="cpm-resched__slots-loading">' + i18n.loading + "</p>";
    dateIn.value = dateStr;
    timeIn.value = "";
    slotLabel = "";
    const dur = activeDuration;
    const cacheKey = dateStr + "-s-" + typeKey + "-" + dur;
    if (slotCache[cacheKey]) {
      renderSlots(slotCache[cacheKey], dateStr);
      return;
    }
    const fd = new FormData();
    fd.append("action", "mankai_cal_quick_slots");
    fd.append("nonce", calNonce);
    fd.append("date", dateStr);
    fd.append("mode", "session");
    if (typeKey) {
      fd.append("session_type", typeKey);
    }
    fd.append("session_duration", String(dur));
    fetch(ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      const data = resp && resp.success && resp.data ? resp.data : {};
      const day = {
        slots: data.slots || [],
        note: data.note || "",
        anyway: !!data.anyway
      };
      slotCache[cacheKey] = day;
      if (selected && ymdStr(selected) === dateStr) {
        renderSlots(day, dateStr);
      }
    }).catch(function() {
      slotsEl.innerHTML = '<p class="cpm-resched__slots-empty">' + i18n.slotFail + "</p>";
    });
  }
  function splitSlotRange(lbl) {
    if (!lbl) {
      return { start: "", end: "" };
    }
    const m = lbl.match(/^(.+?)\s*[\u2013\u2014\-]\s*(.+)$/);
    if (m) {
      return { start: m[1].trim(), end: m[2].trim() };
    }
    return { start: lbl.trim(), end: "" };
  }
  function renderSlots(day, dateStr) {
    const slots = day.slots;
    slotsEl.innerHTML = "";
    if (!slots.length) {
      const none = document.createElement("p");
      none.className = "cpm-resched__slots-empty";
      none.textContent = day.note || i18n.noSlots;
      slotsEl.appendChild(none);
      offerAnyway(day, dateStr);
      return;
    }
    const grid = document.createElement("div");
    grid.className = "cpm-resched__slot-grid";
    for (let s = 0; s < slots.length; s++) {
      const b = document.createElement("button");
      b.type = "button";
      b.className = "cpm-resched__slot";
      b.setAttribute("data-slot-value", slots[s].value);
      b.setAttribute("data-slot-date", dateStr);
      b.setAttribute("data-slot-full", slots[s].label);
      const parts = splitSlotRange(slots[s].label);
      const inner = document.createElement("span");
      inner.className = "cpm-resched__slot-inner";
      const st2 = document.createElement("span");
      st2.className = "cpm-resched__slot-start";
      st2.textContent = parts.start;
      inner.appendChild(st2);
      if (parts.end) {
        const en = document.createElement("span");
        en.className = "cpm-resched__slot-end";
        en.textContent = parts.end;
        inner.appendChild(en);
      }
      b.appendChild(inner);
      grid.appendChild(b);
    }
    slotsEl.appendChild(grid);
    offerAnyway(day, dateStr);
  }
  function selectSlot(slotBtn) {
    const prev = slotsEl.querySelectorAll(
      ".cpm-resched__slot.is-selected"
    );
    for (let p = 0; p < prev.length; p++) {
      prev[p].classList.remove("is-selected");
    }
    slotBtn.classList.add("is-selected");
    dateIn.value = slotBtn.getAttribute("data-slot-date");
    timeIn.value = slotBtn.getAttribute("data-slot-value");
    slotLabel = slotBtn.getAttribute("data-slot-full") || timeIn.value;
  }
  form.addEventListener("click", function(e) {
    const dayBtn = e.target.closest ? e.target.closest("[data-date]") : null;
    if (dayBtn && !dayBtn.disabled) {
      selected = /* @__PURE__ */ new Date(
        dayBtn.getAttribute("data-date") + "T12:00:00"
      );
      renderWeek();
      loadSlots(dayBtn.getAttribute("data-date"));
      return;
    }
    const slotBtn = e.target.closest ? e.target.closest("[data-slot-value]") : null;
    if (slotBtn) {
      selectSlot(slotBtn);
      return;
    }
    if (e.target.closest && e.target.closest("[data-ns-week-prev]")) {
      weekStart = addDays(weekStart, -7);
      selected = null;
      dateIn.value = "";
      timeIn.value = "";
      slotLabel = "";
      renderWeek();
      slotsEl.innerHTML = '<p class="cpm-resched__slots-empty">' + i18n.pickDay + "</p>";
      return;
    }
    if (e.target.closest && e.target.closest("[data-ns-week-next]")) {
      weekStart = addDays(weekStart, 7);
      selected = null;
      dateIn.value = "";
      timeIn.value = "";
      slotLabel = "";
      renderWeek();
      slotsEl.innerHTML = '<p class="cpm-resched__slots-empty">' + i18n.pickDay + "</p>";
    }
  });
  form.addEventListener("mankai-slot-taken", function() {
    slotCache = {};
    setStep(3);
  });
  if (selectedClientRadio()) {
    syncClientHidden();
  }
  renderWeek();
  setStep(1);
})();
