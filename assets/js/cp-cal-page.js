window.mankaiCalPageBoot = function(host) {
  if (!document.getElementById("cp-cal-app") || !window.mankaiCalPage) {
    return;
  }
  if (!NodeList.prototype.forEach) {
    NodeList.prototype.forEach = Array.prototype.forEach;
  }
  const CFG = window.mankaiCalPage;
  let NONCE = CFG.NONCE;
  host.keep({
    nonce: (fresh) => NONCE = fresh,
    // The month's answer still on its way is dropped (loadEvents() reads only its own sequence).
    stop: () => ++calEventsSeq && calEventsAbort && calEventsAbort.abort()
  });
  const AJAX = CFG.AJAX;
  const IS_PH = CFG.IS_PH;
  const SESSIONS_ON = CFG.SESSIONS_ON;
  const STR_AVAIL_START = CFG.STR_AVAIL_START;
  const STR_AVAIL_END = CFG.STR_AVAIL_END;
  const STR_PLACEHOLDER_DATE = CFG.STR_PLACEHOLDER_DATE;
  const STR_PLACEHOLDER_TIME = CFG.STR_PLACEHOLDER_TIME;
  const STR_PLACEHOLDER_SESSION_TYPE = CFG.STR_PLACEHOLDER_SESSION_TYPE;
  const STR_UNKNOWN_CLIENT = CFG.STR_UNKNOWN_CLIENT;
  const STR_LAYER_LOADING = CFG.STR_LAYER_LOADING;
  const STR_LAYER_ERR = CFG.STR_LAYER_ERR;
  const SHEET_HEAD = CFG.SHEET_HEAD;
  const SHEET_LABELS = CFG.SHEET_LABELS;
  const SHEET_LAYER_TITLES = CFG.SHEET_LAYER_TITLES;
  const SESS_EDIT_TPL = CFG.SESS_EDIT_TPL;
  const SESS_VIEW_TPL = CFG.SESS_VIEW_TPL;
  const LEAD_EDIT_TPL = CFG.LEAD_EDIT_TPL;
  const STR_CONFLICT = CFG.STR_CONFLICT;
  const CONFLICT_LABELS = CFG.CONFLICT_LABELS;
  const STR_CONFLICT_HOW = CFG.STR_CONFLICT_HOW;
  const STR_CONFLICT_STEP_1 = CFG.STR_CONFLICT_STEP_1;
  const STR_CONFLICT_STEP_2 = CFG.STR_CONFLICT_STEP_2;
  const STR_CONFLICT_STEP_3 = CFG.STR_CONFLICT_STEP_3;
  const STR_CONFLICT_OVERLAP = CFG.STR_CONFLICT_OVERLAP;
  const STR_CONFLICT_OVERLAP_NT = CFG.STR_CONFLICT_OVERLAP_NT;
  const STR_CONFLICT_BLOCKED = CFG.STR_CONFLICT_BLOCKED;
  const STR_CONFLICT_BLOCKED_NT = CFG.STR_CONFLICT_BLOCKED_NT;
  const STR_CONFLICT_ALL_DAY = CFG.STR_CONFLICT_ALL_DAY;
  const STR_CONFLICT_ANOTHER = CFG.STR_CONFLICT_ANOTHER;
  const STR_GH_LOADING = CFG.STR_GH_LOADING;
  const STR_SUNRISE = CFG.STR_SUNRISE;
  const STR_SUNSET = CFG.STR_SUNSET;
  const STR_GOLDEN = CFG.STR_GOLDEN;
  const STR_BLUE = CFG.STR_BLUE;
  const STR_GH_OPEN_POPUP = CFG.STR_GH_OPEN_POPUP;
  const STR_GH_INLINE_UNAVAILABLE = CFG.STR_GH_INLINE_UNAVAILABLE;
  const CP_CAL_GH_ILLUST = CFG.CP_CAL_GH_ILLUST;
  const CP_CAL_GH_ILLUST_BLUE = CFG.CP_CAL_GH_ILLUST_BLUE;
  const CP_CAL_ILLUST_ERROR = CFG.CP_CAL_ILLUST_ERROR;
  const CP_CAL_ILLUST_EMPTY = CFG.CP_CAL_ILLUST_EMPTY;
  const CAL_SETTINGS_URL = CFG.CAL_SETTINGS_URL;
  const STR_GH_OPEN_SETTINGS = CFG.STR_GH_OPEN_SETTINGS;
  const STR_GH_INTRO = CFG.STR_GH_INTRO;
  const STR_GH_MORNING = CFG.STR_GH_MORNING;
  const STR_GH_EVENING = CFG.STR_GH_EVENING;
  const HTML_GH_API_NOTE = CFG.HTML_GH_API_NOTE;
  let currentView = CFG.VIEW || "month";
  let viewDate = /* @__PURE__ */ new Date();
  let events = [];
  let availability = [];
  let pdfDownloadUrl = "";
  let sessionTypes = [];
  let searchNeedle = "";
  let calendarFetchError = "";
  let calEventsSeq = 0;
  let calEventsAbort = null;
  const QUICK_PERSONS = CFG.QUICK_PERSONS;
  const STR_QUICK_TYPE_REQUIRED = CFG.STR_QUICK_TYPE_REQUIRED;
  const STR_MINUTES_SHORT = CFG.STR_MINUTES_SHORT;
  const STR_TITLE_SEPARATOR = CFG.STR_TITLE_SEPARATOR;
  const APPOINTMENT_TYPES = CFG.APPOINTMENT_TYPES;
  const HAS_APPOINTMENT_TYPES = CFG.HAS_APPOINTMENT_TYPES;
  const STR_OPEN_CLIENT_PROFILE = CFG.STR_OPEN_CLIENT_PROFILE;
  const STR_OPEN_LEAD = CFG.STR_OPEN_LEAD;
  const STR_EDIT_APPOINTMENT = CFG.STR_EDIT_APPOINTMENT;
  const STR_OPEN_SESSION = CFG.STR_OPEN_SESSION;
  const STR_EDIT_ADD_NOTES = CFG.STR_EDIT_ADD_NOTES;
  const STR_NOTES_SAVED = CFG.STR_NOTES_SAVED;
  const STR_NOTES_EMPTY = CFG.STR_NOTES_EMPTY;
  const STR_RESCHEDULE_SECTION = CFG.STR_RESCHEDULE_SECTION;
  const STR_RESCHEDULED = CFG.STR_RESCHEDULED;
  const STR_CAL_LOAD_FAILED = CFG.STR_CAL_LOAD_FAILED;
  const STR_CAL_NONCE_OR_EXPIRED = CFG.STR_CAL_NONCE_OR_EXPIRED;
  window.mankaiQsStrSelectType = CFG.mankaiQsStrSelectType;
  window.mankaiQsStrNoSlots = CFG.mankaiQsStrNoSlots;
  window.mankaiQsStrPickTime = CFG.mankaiQsStrPickTime;
  window.mankaiQsStrPickSlot = CFG.mankaiQsStrPickSlot;
  window.mankaiQsStrLoadFailed = CFG.mankaiQsStrLoadFailed;
  window.mankaiQsStrNetworkError = CFG.mankaiQsStrNetworkError;
  window.mankaiQsStrPrevMonth = CFG.mankaiQsStrPrevMonth;
  window.mankaiQsStrNextMonth = CFG.mankaiQsStrNextMonth;
  const STR_LIST_TITLE_SUFFIX = CFG.STR_LIST_TITLE_SUFFIX;
  const STR_LIST_TITLE_SUFFIX_COMPACT = CFG.STR_LIST_TITLE_SUFFIX_COMPACT;
  const STR_GOLDEN_HOUR = STR_GOLDEN;
  const GH_SUN_SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4" stroke="currentColor" stroke-width="1.75"/><path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>';
  const STR_N_MORE = CFG.STR_N_MORE;
  const STR_AM = CFG.STR_AM;
  const STR_PM = CFG.STR_PM;
  const STR_BALANCE_DUE = CFG.STR_BALANCE_DUE;
  const STR_TYPE_SESSION = CFG.STR_TYPE_SESSION;
  const STR_TYPE_APPOINTMENT = CFG.STR_TYPE_APPOINTMENT;
  const STR_TYPE_BLOCKED = CFG.STR_TYPE_BLOCKED;
  const STR_NO_EVENTS = CFG.STR_NO_EVENTS;
  const STR_TOAST_ERROR = CFG.STR_TOAST_ERROR;
  const STR_TOAST_REMOVED = CFG.STR_TOAST_REMOVED;
  const STR_TOAST_DONE = CFG.STR_TOAST_DONE;
  const STR_NOTES_SAVE_FAILED = CFG.STR_NOTES_SAVE_FAILED;
  const STR_APPT_FOLLOWUP_HEAD = CFG.STR_APPT_FOLLOWUP_HEAD;
  const STR_APPT_FOLLOWUP_HINT = CFG.STR_APPT_FOLLOWUP_HINT;
  const STR_APPT_OUTCOME_LBL = CFG.STR_APPT_OUTCOME_LBL;
  const STR_APPT_OUTCOME_PH = CFG.STR_APPT_OUTCOME_PH;
  const STR_APPT_REF_LBL = CFG.STR_APPT_REF_LBL;
  const STR_APPT_FOLLOWUP_SAVED = CFG.STR_APPT_FOLLOWUP_SAVED;
  const STR_APPT_FOLLOWUP_FAILED = CFG.STR_APPT_FOLLOWUP_FAILED;
  const STR_BLOCKED_TITLE_FALLBACK = CFG.STR_BLOCKED_TITLE_FALLBACK;
  const STR_BLOCKED_TIME_LABEL = CFG.STR_BLOCKED_TIME_LABEL;
  const STR_LABEL_DATE = CFG.STR_LABEL_DATE;
  const STR_LABEL_TIME = CFG.STR_LABEL_TIME;
  const STR_LABEL_REASON = CFG.STR_LABEL_REASON;
  const STR_LABEL_REPEATS = CFG.STR_LABEL_REPEATS;
  const STR_REPEATS_WEEKLY = CFG.STR_REPEATS_WEEKLY;
  const STR_REPEATS_WEEKLY_UNTIL = CFG.STR_REPEATS_WEEKLY_UNTIL;
  const STR_REPEATS_NEVER = CFG.STR_REPEATS_NEVER;
  const STR_LABEL_TITLE = CFG.STR_LABEL_TITLE;
  const STR_BLOCK_ALL_DAY = CFG.STR_BLOCK_ALL_DAY;
  const STR_BLOCK_NEED_START = CFG.STR_BLOCK_NEED_START;
  const STR_BLOCK_PAST = CFG.STR_BLOCK_PAST;
  const STR_BLOCK_END_BEFORE = CFG.STR_BLOCK_END_BEFORE;
  const STR_DELETE_BLOCK = CFG.STR_DELETE_BLOCK;
  const STR_SAVE = CFG.STR_SAVE;
  const STR_BLOCKED_ADDED = CFG.STR_BLOCKED_ADDED;
  const STR_BLOCKED_ADD_FAILED = CFG.STR_BLOCKED_ADD_FAILED;
  const STR_RESCHEDULE_FAILED = CFG.STR_RESCHEDULE_FAILED;
  const STR_RESCHEDULE_SELECT_DATE = CFG.STR_RESCHEDULE_SELECT_DATE;
  const MONTHS = CFG.MONTHS;
  const MONTHS_SHORT = CFG.MONTHS_SHORT;
  const DAYS = CFG.DAYS;
  const DAYS_TINY = CFG.DAYS_TINY;
  const DAY_FULL = [
    "sunday",
    "monday",
    "tuesday",
    "wednesday",
    "thursday",
    "friday",
    "saturday"
  ];
  window.mankaiCalMonths = MONTHS;
  window.mankaiCalDays = DAYS_TINY;
  window.mankaiCalAfterBlockedDelete = function() {
    cpCalClosePanel(document.getElementById("cp-cal-detail-panel"));
    loadEvents();
  };
  const $body = document.getElementById("cp-cal-body");
  const $title = document.getElementById("cp-cal-title");
  function setCalTitleText(text) {
    const nodes = document.querySelectorAll("#cp-cal-title");
    for (let i = 0; i < nodes.length; i++) {
      nodes[i].textContent = text;
    }
    if (!nodes.length && $title) {
      $title.textContent = text;
    }
  }
  function isCalendarMobileDayRangeHidden() {
    return typeof window !== "undefined" && window.matchMedia && window.matchMedia("(max-width: 900px)").matches;
  }
  function titleCompact() {
    return typeof window !== "undefined" && window.matchMedia && window.matchMedia("(max-width: 560px)").matches;
  }
  function dayLabels() {
    return window.MankaiCalWeekClock.rotate(
      titleCompact() ? DAYS_TINY : DAYS
    );
  }
  function pad(n) {
    return n < 10 ? "0" + n : "" + n;
  }
  function fmtDate(d) {
    return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate());
  }
  function calTodayYmd() {
    if (typeof window.mankaiCalSiteTodayYmd === "string" && /^\d{4}-\d{2}-\d{2}$/.test(window.mankaiCalSiteTodayYmd)) {
      return window.mankaiCalSiteTodayYmd;
    }
    return fmtDate(/* @__PURE__ */ new Date());
  }
  function calDateIsPast(ds) {
    return /^\d{4}-\d{2}-\d{2}$/.test(String(ds || "")) && String(ds) < calTodayYmd();
  }
  function cpCalParseAdminAjaxJson(raw) {
    const t = String(raw || "").trim();
    if (!t) {
      return null;
    }
    try {
      return JSON.parse(t);
    } catch {
    }
    let i = t.indexOf('{"success"');
    if (i >= 0) {
      try {
        return JSON.parse(t.slice(i));
      } catch {
      }
    }
    i = t.lastIndexOf('{"success"');
    if (i >= 0) {
      try {
        return JSON.parse(t.slice(i));
      } catch {
      }
    }
    const j = t.indexOf("{");
    if (j >= 0) {
      try {
        return JSON.parse(t.slice(j));
      } catch {
      }
    }
    return null;
  }
  function getRange() {
    const y = viewDate.getFullYear(), m = viewDate.getMonth();
    if (currentView === "month") {
      const first = new Date(y, m, 1);
      const last = new Date(y, m + 1, 0);
      window.MankaiCalWeekClock.alignToWeek(first, last);
      return { start: fmtDate(first), end: fmtDate(last) };
    }
    if (currentView === "day") {
      return { start: fmtDate(viewDate), end: fmtDate(viewDate) };
    }
    const s = new Date(y, m, 1), e2 = new Date(y, m + 1, 0);
    return { start: fmtDate(s), end: fmtDate(e2) };
  }
  function setCalBusy(busy) {
    if (!$body) {
      return;
    }
    if (busy) {
      $body.setAttribute("aria-busy", "true");
    } else {
      $body.removeAttribute("aria-busy");
    }
  }
  function loadEvents() {
    const pendingAvail = !!window.__mankaiCalAvailSavePending;
    const range = getRange();
    calendarFetchError = "";
    render();
    setCalBusy(true);
    const seq = ++calEventsSeq;
    if (calEventsAbort && typeof calEventsAbort.abort === "function") {
      try {
        calEventsAbort.abort();
      } catch {
      }
    }
    calEventsAbort = typeof AbortController !== "undefined" ? new AbortController() : null;
    const body = new FormData();
    body.append("action", "mankai_cal_get_events");
    body.append("nonce", NONCE);
    body.append("start", range.start);
    body.append("end", range.end);
    const fetchOpts = {
      method: "POST",
      body,
      credentials: "same-origin"
    };
    if (calEventsAbort) {
      fetchOpts.signal = calEventsAbort.signal;
    }
    fetch(AJAX, fetchOpts).then(function(r) {
      const httpStatus = r.status;
      return r.text().then(function(text) {
        const t = String(text || "").trim();
        if (t === "-1" || t === "0") {
          return {
            success: false,
            data: { message: STR_CAL_NONCE_OR_EXPIRED },
            _httpStatus: httpStatus
          };
        }
        if (!t) {
          return {
            success: false,
            data: { message: STR_CAL_LOAD_FAILED },
            _httpStatus: httpStatus
          };
        }
        const parsed = cpCalParseAdminAjaxJson(t);
        if (parsed && typeof parsed === "object") {
          parsed._httpStatus = httpStatus;
          return parsed;
        }
        return {
          success: false,
          data: {
            message: CFG.STR_CAL_LOAD_INVALID
          },
          _httpStatus: httpStatus
        };
      });
    }).then(function(resp) {
      if (seq !== calEventsSeq) {
        return;
      }
      const st = resp && typeof resp._httpStatus !== "undefined" ? resp._httpStatus : 0;
      window.__mankaiCalAvailSavePending = false;
      if (resp.success) {
        events = resp.data.events || [];
        availability = resp.data.availability || [];
        pdfDownloadUrl = resp.data.pdf_download_url || "";
        sessionTypes = resp.data.session_types || [];
        fillQuickTypeSelect();
        setCalBusy(false);
        render();
      } else {
        events = [];
        if (!pendingAvail) {
          availability = [];
        }
        sessionTypes = [];
        let baseMsg = resp.data && resp.data.message ? String(resp.data.message) : STR_CAL_LOAD_FAILED;
        if (st && (st < 200 || st >= 300)) {
          baseMsg += " (HTTP " + st + ")";
        }
        calendarFetchError = baseMsg;
        fillQuickTypeSelect();
        setCalBusy(false);
        render();
      }
    }).catch(function(err) {
      if (err && err.name === "AbortError") {
        return;
      }
      if (seq !== calEventsSeq) {
        return;
      }
      window.__mankaiCalAvailSavePending = false;
      events = [];
      if (!pendingAvail) {
        availability = [];
      }
      sessionTypes = [];
      calendarFetchError = STR_CAL_LOAD_FAILED;
      fillQuickTypeSelect();
      setCalBusy(false);
      render();
    });
  }
  function syncQuickSessionDurationFromType() {
    if (!SESSIONS_ON) {
      return;
    }
    const sel = document.getElementById("cp-cal-quick-type");
    const durEl = document.getElementById("cp-cal-quick-duration");
    if (!sel || !durEl) {
      return;
    }
    const k = sel.value;
    if (!k) {
      return;
    }
    for (let i = 0; i < sessionTypes.length; i++) {
      if (String(sessionTypes[i].key || "") === k) {
        setQuickDurationMinutes(
          parseInt(
            String(sessionTypes[i].default_duration || 60),
            10
          ) || 60
        );
        break;
      }
    }
  }
  function fillQuickTypeSelect() {
    if (SESSIONS_ON) {
      renderQuickTypePicker("");
      return;
    }
    const sel = document.getElementById("cp-cal-quick-type");
    if (!sel) {
      return;
    }
    const v = sel.value;
    sel.innerHTML = '<option value="">' + escHtml(STR_PLACEHOLDER_SESSION_TYPE) + "</option>";
    for (let i = 0; i < sessionTypes.length; i++) {
      const st = sessionTypes[i];
      const o = document.createElement("option");
      o.value = st.key || "";
      o.textContent = st.label || st.key || "";
      sel.appendChild(o);
    }
    if (v) {
      sel.value = v;
    }
  }
  function entityEditUrl(ev) {
    const id = String(ev.id);
    if (ev.type === "lead" && LEAD_EDIT_TPL && LEAD_EDIT_TPL.indexOf("88888888") !== -1) {
      return LEAD_EDIT_TPL.split("88888888").join(id);
    }
    if (SESS_EDIT_TPL && SESS_EDIT_TPL.indexOf("88888888") !== -1) {
      return SESS_EDIT_TPL.split("88888888").join(id);
    }
    return "";
  }
  function sessionViewUrl(ev) {
    const id = String(ev.id);
    if (SESS_VIEW_TPL && SESS_VIEW_TPL.indexOf("88888888") !== -1) {
      return SESS_VIEW_TPL.split("88888888").join(id);
    }
    return entityEditUrl(ev);
  }
  function eventSearchBlob(ev) {
    const parts = [
      String(ev.id || ""),
      ev.title || "",
      ev.client_name || "",
      ev.session_notes || "",
      ev.lead_notes || "",
      ev.appointment_outcome || ""
    ];
    return parts.join("\0").toLowerCase();
  }
  function eventMatchesSearch(ev) {
    if (!searchNeedle) {
      return false;
    }
    return eventSearchBlob(ev).indexOf(searchNeedle) !== -1;
  }
  function clearQuickPersonPick() {
    if (window.MankaiCalQuickContact && window.MankaiCalQuickContact.clearPick) {
      window.MankaiCalQuickContact.clearPick();
      return;
    }
    const pu = document.getElementById("cp-cal-quick-pick-user");
    const pl = document.getElementById("cp-cal-quick-pick-lead");
    if (pu) {
      pu.value = "";
    }
    if (pl) {
      pl.value = "";
    }
    syncQuickContactPanel();
  }
  function syncQuickContactPanel() {
    if (window.MankaiCalQuickContact && window.MankaiCalQuickContact.sync) {
      window.MankaiCalQuickContact.sync();
    }
  }
  function quickIdentityValid() {
    if (window.MankaiCalQuickContact && window.MankaiCalQuickContact.validateIdentity) {
      return window.MankaiCalQuickContact.validateIdentity();
    }
    const pickU = parseInt(
      String(
        (document.getElementById("cp-cal-quick-pick-user") || {}).value || "0"
      ),
      10
    ) || 0;
    const pickL = parseInt(
      String(
        (document.getElementById("cp-cal-quick-pick-lead") || {}).value || "0"
      ),
      10
    ) || 0;
    const emVal = (document.getElementById("cp-cal-quick-email") && document.getElementById("cp-cal-quick-email").value || "").trim();
    return !!(pickU || pickL || emVal && emVal.indexOf("@") !== -1);
  }
  function findCalApptTypeById(id) {
    id = String(id || "").trim();
    if (!id || !APPOINTMENT_TYPES || !APPOINTMENT_TYPES.length) {
      return null;
    }
    for (let i = 0; i < APPOINTMENT_TYPES.length; i++) {
      if (String(APPOINTMENT_TYPES[i].id || "") === id) {
        return APPOINTMENT_TYPES[i];
      }
    }
    return null;
  }
  function syncCalQuickApptPreview() {
    const box = document.getElementById("cp-cal-quick-appt-preview");
    const sel = document.getElementById("cp-cal-quick-appt-type");
    if (!box || !sel) {
      return;
    }
    const tid = sel.value || "";
    if (!tid) {
      box.hidden = true;
      box.innerHTML = "";
      return;
    }
    const t = findCalApptTypeById(tid);
    if (!t) {
      box.hidden = true;
      return;
    }
    const dur = parseInt(String(t.duration_minutes || 60), 10) || 60;
    const ch = !!t.charge;
    const pr = parseFloat(String(t.price || 0)) || 0;
    const subj = String(t.subject || t.label || "").trim();
    const dtInp = document.getElementById("cp-cal-quick-date");
    const dts = dtInp ? String(dtInp.value || "").trim() : "";
    const tmInp = document.getElementById("cp-cal-quick-time");
    const tms = tmInp ? String(tmInp.value || "").trim() : "";
    const billLine = ch ? CFG.STR_BILLABLE + " - " + pr.toFixed(2) : CFG.STR_NO_CHARGE;
    let html = '<div class="cp-cal-quick-appt-preview__inner">';
    html += "<strong>" + escHtml(subj) + "</strong>";
    html += "<div>" + escHtml(CFG.STR_DETAIL_DURATION) + ": " + escHtml(String(dur)) + " " + escHtml(CFG.STR_MINUTES_UNIT) + "</div>";
    const bb = parseInt(String(t.buffer_before_minutes || 0), 10) || 0;
    const ba = parseInt(String(t.buffer_after_minutes || 0), 10) || 0;
    if (bb > 0 || ba > 0) {
      html += "<div>" + escHtml(CFG.STR_BUFFER_BEFORE_AFTER) + ": " + escHtml(String(bb)) + " / " + escHtml(String(ba)) + " " + escHtml(CFG.STR_MINUTES_SHORT) + "</div>";
    }
    if (dts) {
      html += "<div>" + escHtml(CFG.STR_LABEL_DATE) + ": " + escHtml(dts) + "</div>";
    }
    if (tms) {
      html += "<div>" + escHtml(CFG.STR_AVAIL_START) + ": " + escHtml(tms) + "</div>";
    }
    html += "<div>" + escHtml(CFG.STR_BILLING) + ": " + escHtml(billLine) + "</div>";
    html += "</div>";
    box.innerHTML = html;
    box.hidden = false;
  }
  function renderQuickPersonList(filterStr) {
    if (window.MankaiCalQuickContact && window.MankaiCalQuickContact.renderPeople) {
      window.MankaiCalQuickContact.renderPeople(filterStr || "");
    }
  }
  function applyQuickPrefillUser(uid) {
    if (!window.MankaiCalQuickContact || !window.MankaiCalQuickContact.findPerson) {
      return;
    }
    const row = window.MankaiCalQuickContact.findPerson(uid, 0);
    if (!row) {
      return;
    }
    window.MankaiCalQuickContact.setPerson(row);
    window.MankaiCalQuickContact.onPersonSelected();
  }
  function getQuickPersonDisplayName() {
    const picked = window.MankaiCalQuickContact && window.MankaiCalQuickContact.getPerson ? window.MankaiCalQuickContact.getPerson() : null;
    if (picked) {
      return String(picked.name || "").trim();
    }
    const fnEl = document.getElementById("cp-cal-quick-first");
    const lnEl = document.getElementById("cp-cal-quick-last");
    const fn = (fnEl && fnEl.value || "").trim();
    const ln = (lnEl && lnEl.value || "").trim();
    return (fn + " " + ln).trim();
  }
  function getQuickSessionTypeLabel(typeKey) {
    typeKey = String(typeKey || "");
    if (!typeKey) {
      return "";
    }
    for (let i = 0; i < sessionTypes.length; i++) {
      if (String(sessionTypes[i].key || "") === typeKey) {
        return String(sessionTypes[i].label || typeKey);
      }
    }
    return typeKey;
  }
  var sessionTitleTouched = false;
  function syncQuickSessionTitleFromSelection(force) {
    if (sessionTitleTouched && !force) {
      return;
    }
    const titleEl = document.getElementById("cp-cal-quick-session-title");
    if (!titleEl) {
      return;
    }
    const person = getQuickPersonDisplayName();
    const hidden = document.getElementById("cp-cal-quick-type");
    const typeLab = getQuickSessionTypeLabel(hidden ? hidden.value : "");
    if (typeLab && person) {
      titleEl.value = typeLab + STR_TITLE_SEPARATOR + person;
    } else {
      titleEl.value = typeLab || person;
    }
  }
  function renderQuickTypePicker(selectedKey) {
    const list = document.getElementById("cp-cal-quick-type-list");
    const hidden = document.getElementById("cp-cal-quick-type");
    if (!list || !hidden) {
      return;
    }
    selectedKey = String(selectedKey || hidden.value || "");
    list.innerHTML = "";
    const none = document.getElementById("cp-cal-quick-type-none");
    if (none) {
      none.hidden = !!(sessionTypes && sessionTypes.length);
    }
    if (!sessionTypes || !sessionTypes.length) {
      hidden.value = "";
      return;
    }
    let found = "";
    for (let i = 0; i < sessionTypes.length; i++) {
      const st = sessionTypes[i];
      const key = String(st.key || "");
      if (!key) {
        continue;
      }
      const lbl = document.createElement("label");
      lbl.className = "cp-cal-quick-type-opt";
      const inp = document.createElement("input");
      inp.type = "radio";
      inp.className = "cp-cal-quick-type-opt__input";
      inp.name = "cp_cal_quick_session_type";
      inp.value = key;
      if (selectedKey === key) {
        inp.checked = true;
        found = key;
      }
      const body = document.createElement("span");
      body.className = "cp-cal-quick-type-opt__body";
      const title = document.createElement("span");
      title.className = "cp-cal-quick-type-opt__title";
      title.textContent = String(st.label || key);
      const hint = document.createElement("span");
      hint.className = "cp-cal-quick-type-opt__hint";
      hint.textContent = String(st.duration_label || "");
      body.appendChild(title);
      body.appendChild(hint);
      lbl.appendChild(inp);
      lbl.appendChild(body);
      list.appendChild(lbl);
    }
    hidden.value = found;
    if (!list._cpTypeBound) {
      list._cpTypeBound = true;
      list.addEventListener("change", function(ev) {
        const hit = ev.target;
        if (!hit || !hit.classList || !hit.classList.contains("cp-cal-quick-type-opt__input")) {
          return;
        }
        const hid = document.getElementById("cp-cal-quick-type");
        if (!hid) {
          return;
        }
        hid.value = String(hit.value || "");
        syncQuickSessionDurationFromType();
        syncQuickSessionTitleFromSelection();
        const mount = document.getElementById(
          "cp-cal-quick-schedule-mount"
        );
        if (mount && mount._cpQsRefresh) {
          mount._cpQsRefresh();
        }
      });
    }
  }
  function readQuickDurationInt(el, fb) {
    if (!el) {
      return fb;
    }
    const n = parseInt(String(el.value || ""), 10);
    return isNaN(n) ? fb : n;
  }
  function clampQuickDuration(n, lo, hi) {
    return Math.max(lo, Math.min(hi, n));
  }
  function setQuickDurationMinutes(total) {
    total = parseInt(String(total || 60), 10);
    if (isNaN(total) || total < 0) {
      total = 60;
    }
    if (total > 1440) {
      total = 1440;
    }
    const hEl = document.getElementById("cp-cal-quick-duration-hours");
    const mEl = document.getElementById("cp-cal-quick-duration-mins");
    const hidden = document.getElementById("cp-cal-quick-duration");
    let h = Math.floor(total / 60);
    let m = total % 60;
    if (h > 24) {
      h = 24;
      m = 0;
    }
    if (hEl) {
      hEl.value = String(h);
    }
    if (mEl) {
      mEl.value = (m < 10 ? "0" : "") + String(m);
    }
    if (hidden) {
      hidden.value = String(h * 60 + m);
    }
  }
  function writeQuickDurationFromFields() {
    const hEl = document.getElementById("cp-cal-quick-duration-hours");
    const mEl = document.getElementById("cp-cal-quick-duration-mins");
    const hidden = document.getElementById("cp-cal-quick-duration");
    if (!hEl || !mEl || !hidden) {
      return;
    }
    const h = clampQuickDuration(readQuickDurationInt(hEl, 0), 0, 24);
    const m = clampQuickDuration(readQuickDurationInt(mEl, 0), 0, 59);
    hEl.value = String(h);
    mEl.value = (m < 10 ? "0" : "") + String(m);
    let total = h * 60 + m;
    if (total > 0 && total < 15) {
      total = 15;
    }
    hidden.value = String(total);
    hidden.dispatchEvent(new Event("change", { bubbles: true }));
  }
  function initQuickDurationWidget() {
    const root = document.querySelector("[data-cp-cal-quick-duration]");
    const hEl = document.getElementById("cp-cal-quick-duration-hours");
    const mEl = document.getElementById("cp-cal-quick-duration-mins");
    if (!root || !hEl || !mEl || root._cpQuickDurBound) {
      return;
    }
    root._cpQuickDurBound = true;
    function bumpHours(dir) {
      hEl.value = String(
        clampQuickDuration(
          readQuickDurationInt(hEl, 0) + dir,
          0,
          24
        )
      );
      writeQuickDurationFromFields();
    }
    function bumpMins(dir) {
      let h = readQuickDurationInt(hEl, 0);
      let m = readQuickDurationInt(mEl, 0) + dir * 5;
      if (m >= 60) {
        m = 0;
        h = clampQuickDuration(h + 1, 0, 24);
      } else if (m < 0) {
        if (h > 0) {
          h -= 1;
          m = 55;
        } else {
          m = 0;
        }
      }
      hEl.value = String(h);
      mEl.value = (m < 10 ? "0" : "") + String(m);
      writeQuickDurationFromFields();
    }
    hEl.addEventListener("change", writeQuickDurationFromFields);
    hEl.addEventListener("blur", writeQuickDurationFromFields);
    mEl.addEventListener("change", writeQuickDurationFromFields);
    mEl.addEventListener("blur", writeQuickDurationFromFields);
    let hold = null;
    root.querySelectorAll("[data-step]").forEach(function(btn) {
      function run() {
        if (btn.getAttribute("data-step") === "hours") {
          bumpHours(
            parseInt(btn.getAttribute("data-dir"), 10) || 0
          );
        } else {
          bumpMins(
            parseInt(btn.getAttribute("data-dir"), 10) || 0
          );
        }
      }
      function stop() {
        if (hold) {
          clearInterval(hold);
          hold = null;
        }
      }
      btn.addEventListener("pointerdown", function(e) {
        if (e.pointerType === "mouse" && e.button !== 0) {
          return;
        }
        e.preventDefault();
        run();
        hold = host.every(run, 140);
      });
      btn.addEventListener("pointerup", stop);
      btn.addEventListener("pointerleave", stop);
      btn.addEventListener("pointercancel", stop);
    });
  }
  let quickStep = 1;
  const quickStepMax = SESSIONS_ON ? 4 : 2;
  let quickPrefillDate = "";
  let quickPrefillTime = "";
  function setQuickStepIndicators(step) {
    window.MankaiCalQuickWizard.syncStepper(step);
  }
  function showQuickIdentityError() {
    const isNew = window.MankaiCalQuickContact && window.MankaiCalQuickContact.getMode && window.MankaiCalQuickContact.getMode() === "new";
    window.MankaiCalQuickWizard.setError(
      isNew ? "email" : "person",
      isNew ? CFG.STR_ENTER_A_VALID_EMAIL_ADDRESS : CFG.STR_SELECT_A_CLIENT_OR_LEAD_FROM
    );
    const field = document.getElementById(
      isNew ? "cp-cal-quick-email" : "cp-cal-quick-person-filter"
    );
    if (field) {
      field.focus();
    }
  }
  function mountQuickSchedule() {
    const mount = document.getElementById("cp-cal-quick-schedule-mount");
    if (!mount) {
      return;
    }
    if (!window.MankaiCalQuickSchedule || !window.MankaiCalQuickSchedule.mount) {
      return;
    }
    if (window.MankaiCalQuickSchedule.destroy) {
      window.MankaiCalQuickSchedule.destroy(mount);
    }
    mount.innerHTML = "";
    window.MankaiCalQuickSchedule.mount(mount, {
      ajaxUrl: AJAX,
      nonce: NONCE,
      variant: "wizard",
      hiddenDateId: "cp-cal-quick-date",
      hiddenTimeId: "cp-cal-quick-time",
      sessionDurationInputId: "cp-cal-quick-duration",
      getMode() {
        const kd = document.getElementById("cp-cal-quick-kind");
        return kd && kd.value === "lead" ? "appointment" : "session";
      },
      getSessionType() {
        const el = document.getElementById("cp-cal-quick-type");
        return el && el.value ? String(el.value) : "";
      },
      getAppointmentTypeId() {
        const el = document.getElementById("cp-cal-quick-appt-type");
        return el && el.value ? String(el.value) : "";
      },
      getLegacyDuration() {
        const el = document.getElementById("cp-cal-quick-duration");
        const n = el ? parseInt(String(el.value || "60"), 10) : 60;
        return isNaN(n) ? 60 : n;
      },
      getPickLeadId() {
        const el = document.getElementById("cp-cal-quick-pick-lead");
        return el && el.value ? String(el.value) : "0";
      },
      onSlotChange() {
        syncCalQuickApptPreview();
      }
    });
    if (quickPrefillDate && mount._cpQsPickDate) {
      mount._cpQsPickDate(quickPrefillDate, quickPrefillTime);
    } else if (mount._cpQsPickToday) {
      mount._cpQsPickToday();
    }
  }
  function setQuickStep(step) {
    if (step < 1) {
      step = 1;
    }
    if (step > quickStepMax) {
      step = quickStepMax;
    }
    quickStep = step;
    const btnN = document.getElementById("cp-cal-quick-next");
    const btnB = document.getElementById("cp-cal-quick-back");
    const btnS = document.getElementById("cp-cal-quick-save");
    const ft = document.getElementById("cp-cal-quick-footer");
    const modalEl = document.getElementById("cp-cal-quick-modal");
    for (let i = 1; i <= quickStepMax; i++) {
      const pane = document.getElementById("cp-cal-quick-step-" + i);
      if (pane) {
        pane.classList.toggle(
          "cp-cal-quick-step--hidden",
          i !== step
        );
      }
    }
    if (btnN) {
      btnN.style.display = step < quickStepMax ? "inline-flex" : "none";
    }
    if (btnB) {
      btnB.style.display = step > 1 ? "inline-flex" : "none";
    }
    if (btnS) {
      btnS.style.display = step === quickStepMax ? "inline-flex" : "none";
    }
    if (ft) {
      ft.classList.toggle("cp-cal-quick-footer--step1", step === 1);
    }
    if (modalEl) {
      modalEl.classList.toggle(
        "cp-cal-quick-modal--schedule-step",
        SESSIONS_ON && step === quickStepMax
      );
    }
    setQuickStepIndicators(step);
    window.MankaiCalQuickWizard.clearErrors();
    const bodyEl = document.getElementById("cp-cal-quick-body");
    if (bodyEl) {
      bodyEl.scrollTop = 0;
    }
    if (SESSIONS_ON && step === 3) {
      syncQuickSessionTitleFromSelection();
    }
    if (step === quickStepMax) {
      mountQuickSchedule();
    }
  }
  function closeOtherCalOverlays() {
    closeSessionDetailLayer();
    cpCalClosePanel(document.getElementById("cp-cal-detail-panel"));
    cpCalClosePanel(document.getElementById("cp-cal-avail-panel"));
    closeSlotChoice();
    closeBlockModal();
    if (window.mankaiCalCloseNotesModal) {
      window.mankaiCalCloseNotesModal();
    }
    const gh = document.getElementById("cp-cal-golden-hour-modal");
    if (gh && gh.style.display === "flex") {
      gh.style.display = "none";
      gh.setAttribute("aria-hidden", "true");
    }
  }
  function openQuickModal(kind, prefillDate, prefillTime) {
    closeOtherCalOverlays();
    quickPrefillDate = /^\d{4}-\d{2}-\d{2}$/.test(
      String(prefillDate || "")
    ) ? String(prefillDate) : "";
    quickPrefillTime = quickPrefillDate ? String(prefillTime || "") : "";
    const m = document.getElementById("cp-cal-quick-modal");
    const k = document.getElementById("cp-cal-quick-kind");
    if (!m || !k) {
      return;
    }
    const mount = document.getElementById("cp-cal-quick-schedule-mount");
    if (mount && window.MankaiCalQuickSchedule && window.MankaiCalQuickSchedule.destroy) {
      window.MankaiCalQuickSchedule.destroy(mount);
      mount.innerHTML = "";
    }
    k.value = kind === "lead" ? "lead" : "session";
    const title = document.getElementById("cp-cal-quick-title");
    if (title) {
      title.textContent = kind === "lead" ? CFG.STR_QUICK_NEW_APPOINTMENT : CFG.STR_QUICK_NEW_SESSION;
    }
    const tr = document.getElementById("cp-cal-quick-type-row");
    if (tr) {
      tr.style.display = SESSIONS_ON && kind === "session" ? "" : "none";
    }
    var apTypeRow = document.getElementById("cp-cal-quick-appt-type-row");
    var apPrevBox = document.getElementById("cp-cal-quick-appt-preview");
    const dr = document.getElementById("cp-cal-quick-duration-row");
    const sr = document.getElementById("cp-cal-quick-subject-row");
    if (kind === "lead" && !SESSIONS_ON) {
      if (HAS_APPOINTMENT_TYPES) {
        if (sr) {
          sr.style.display = "none";
        }
        if (dr) {
          dr.style.display = "none";
        }
        if (apTypeRow) {
          apTypeRow.style.display = "";
        }
      } else {
        if (sr) {
          sr.style.display = "";
        }
        if (dr) {
          dr.style.display = "";
        }
        if (apTypeRow) {
          apTypeRow.style.display = "none";
        }
        if (apPrevBox) {
          apPrevBox.hidden = true;
          apPrevBox.innerHTML = "";
        }
      }
    } else {
      if (sr) {
        sr.style.display = "none";
      }
      if (dr) {
        dr.style.display = SESSIONS_ON && kind === "session" ? "" : "none";
      }
      if (apTypeRow) {
        apTypeRow.style.display = "none";
      }
      if (apPrevBox) {
        apPrevBox.hidden = true;
        apPrevBox.innerHTML = "";
      }
    }
    const em = document.getElementById("cp-cal-quick-email");
    if (window.MankaiCalQuickContact && window.MankaiCalQuickContact.prepareOpen) {
      window.MankaiCalQuickContact.prepareOpen();
    } else {
      if (em) {
        em.value = "";
      }
      clearQuickPersonPick();
      const qf = document.getElementById("cp-cal-quick-first");
      const ql = document.getElementById("cp-cal-quick-last");
      if (qf) {
        qf.value = "";
      }
      if (ql) {
        ql.value = "";
      }
      syncQuickContactPanel();
    }
    document.getElementById("cp-cal-quick-date").value = quickPrefillDate || fmtDate(viewDate);
    document.getElementById("cp-cal-quick-time").value = quickPrefillTime;
    const apSel = document.getElementById("cp-cal-quick-appt-type");
    if (apSel) {
      apSel.value = "";
    }
    renderQuickPersonList("");
    syncCalQuickApptPreview();
    if (SESSIONS_ON) {
      const qTypeHidden = document.getElementById("cp-cal-quick-type");
      if (qTypeHidden) {
        qTypeHidden.value = "";
      }
      renderQuickTypePicker("");
      setQuickDurationMinutes(60);
      initQuickDurationWidget();
    } else {
      const qdur = document.getElementById("cp-cal-quick-duration");
      if (qdur) {
        qdur.value = "60";
      }
    }
    sessionTitleTouched = false;
    const qsj = document.getElementById("cp-cal-quick-subject");
    const qtit = document.getElementById("cp-cal-quick-session-title");
    const qloc = document.getElementById("cp-cal-quick-session-location");
    if (qsj) {
      qsj.value = "";
    }
    if (qtit) {
      qtit.value = "";
    }
    if (qloc) {
      qloc.value = "";
    }
    setQuickStep(1);
    m.style.display = "flex";
    m.setAttribute("aria-hidden", "false");
  }
  function blockedDayWindow(ev, dateStr) {
    const w = ev && ev.type === "blocked" ? ev.day_windows : null;
    if (!w || typeof w !== "object" || !Object.prototype.hasOwnProperty.call(w, dateStr)) {
      return void 0;
    }
    return w[dateStr];
  }
  function eventsOnDate(dateStr) {
    const result = [];
    for (let i = 0; i < events.length; i++) {
      const ev = events[i];
      const onDate = ev.date === dateStr || ev.type === "blocked" && ev.end_date && ev.end_date >= dateStr && ev.date <= dateStr;
      if (onDate && blockedDayWindow(ev, dateStr) !== null) {
        result.push(ev);
      }
    }
    return result;
  }
  function isAvailableDay(dayName) {
    for (let i = 0; i < availability.length; i++) {
      if (availability[i].day_of_week !== dayName) {
        continue;
      }
      const av = availability[i].is_available;
      if (av === 1 || av === "1" || av === true) {
        return true;
      }
    }
    return false;
  }
  function updateTitle() {
    const Mo = titleCompact() ? MONTHS_SHORT : MONTHS;
    const Dl = titleCompact() ? DAYS_TINY : DAYS;
    const y = viewDate.getFullYear(), m = viewDate.getMonth(), d = viewDate.getDate();
    if (currentView === "month") {
      setCalTitleText(Mo[m] + "\xA0" + y);
    } else if (currentView === "day") {
      if (isCalendarMobileDayRangeHidden()) {
        setCalTitleText("");
      } else {
        setCalTitleText(
          Dl[viewDate.getDay()] + ",\xA0" + Mo[m] + "\xA0" + d + ",\xA0" + y
        );
      }
    } else {
      setCalTitleText(
        Mo[m] + "\xA0" + y + (titleCompact() ? STR_LIST_TITLE_SUFFIX_COMPACT : STR_LIST_TITLE_SUFFIX)
      );
    }
  }
  function eventDisplayTitle(ev) {
    if (ev.type === "session") {
      var stl = (ev.session_type_label || ev.session_type || "").trim();
      const cn = (ev.client_name || "").trim();
      if (stl && cn) {
        return stl + " \xB7 " + cn;
      }
      if (stl) {
        return stl;
      }
      if (cn) {
        return cn;
      }
    }
    return ev.title || "";
  }
  function calFmt(tpl, a, b) {
    let s = String(tpl || "");
    if (a !== null && a !== void 0) {
      s = s.replace("%1$s", a).replace("%s", a);
    }
    if (b !== null && b !== void 0) {
      s = s.replace("%2$s", b);
    }
    return s;
  }
  function conflictWhenLabel(d) {
    if (!d) {
      return "";
    }
    if (d.all_day) {
      return STR_CONFLICT_ALL_DAY;
    }
    if (d.start_time && d.end_time) {
      return fmtTimeShort(d.start_time) + "\u2013" + fmtTimeShort(d.end_time);
    }
    if (d.start_time) {
      return fmtTimeShort(d.start_time);
    }
    return "";
  }
  function buildSessionConflictBlock(ev) {
    const codes = ev.conflict_codes || [];
    if (!codes.length) {
      return "";
    }
    const details = ev.conflict_details || [];
    const facts = [];
    let i;
    if (details.length) {
      for (i = 0; i < details.length; i++) {
        const d = details[i] || {};
        const code = String(d.code || "");
        const title = String(d.title || STR_CONFLICT_ANOTHER).trim() || STR_CONFLICT_ANOTHER;
        const when = conflictWhenLabel(d);
        if (code === "overlap") {
          facts.push(
            when ? calFmt(STR_CONFLICT_OVERLAP, title, when) : calFmt(STR_CONFLICT_OVERLAP_NT, title)
          );
        } else if (code === "blocked") {
          const said = d.when || when;
          facts.push(
            said ? calFmt(STR_CONFLICT_BLOCKED, title, said) : calFmt(STR_CONFLICT_BLOCKED_NT, title)
          );
        }
      }
    }
    if (!facts.length) {
      for (i = 0; i < codes.length; i++) {
        facts.push(CONFLICT_LABELS[codes[i]] || codes[i]);
      }
    }
    return window.MankaiCalDetailPane.conflictCard({
      title: STR_CONFLICT,
      facts,
      how: STR_CONFLICT_HOW,
      steps: [
        calFmt(
          escHtml(STR_CONFLICT_STEP_1),
          "<strong>" + escHtml(STR_OPEN_SESSION) + "</strong>"
        ),
        escHtml(STR_CONFLICT_STEP_2),
        escHtml(STR_CONFLICT_STEP_3)
      ]
    });
  }
  function buildRescheduleSection(ev) {
    let html = '<div class="cp-cal-detail__section cp-cal-detail__resched cp-cal-detail__resched--lite">';
    html += '<h4 class="cp-cal-detail__section-title">' + escHtml(STR_RESCHEDULE_SECTION) + "</h4>";
    html += '<div class="cp-cal-form-row cp-cal-form-row--2" style="margin:0;">';
    html += "<div><label>" + escHtml(STR_LABEL_DATE) + '</label><input type="date" id="cp-cal-resched-date" value="' + escAttr(ev.date) + '" placeholder="' + escAttr(STR_PLACEHOLDER_DATE) + '" /></div>';
    html += "<div><label>" + escHtml(STR_AVAIL_START) + '</label><input type="time" id="cp-cal-resched-time" value="' + escAttr(ev.start_time || "") + '" placeholder="' + escAttr(STR_PLACEHOLDER_TIME) + '" /></div>';
    html += "</div>";
    html += '<button type="button" class="crm-btn crm-btn--primary crm-btn--sm" style="margin-top:10px;" onclick="mankaiCalReschedule(' + ev.id + ')">' + escHtml(STR_SAVE) + "</button>";
    html += "</div>";
    return html;
  }
  function eventHasBalanceDue(ev) {
    if (!ev || ev.type !== "session") {
      return false;
    }
    const total = parseFloat(ev.total) || 0;
    const remaining = parseFloat(ev.remaining) || 0;
    return total > 9e-3 && remaining > 9e-3;
  }
  function eventMonthSliverInner(ev) {
    if (!ev || ev.type === "blocked") {
      return escHtml(eventDisplayTitle(ev));
    }
    let html = "";
    if (ev.start_time) {
      html += '<span class="cp-cal-evt__time">' + escHtml(fmtTime12(ev.start_time)) + "</span>";
    }
    html += '<span class="cp-cal-evt__title">' + escHtml(eventDisplayTitle(ev)) + "</span>";
    if (eventHasBalanceDue(ev)) {
      const cc = (ev.currency || "USD").trim();
      const rem = (parseFloat(ev.remaining) || 0).toFixed(2);
      const tip = cc + " " + rem + " " + STR_BALANCE_DUE.toLowerCase();
      html += '<span class="cp-cal-evt__due" title="' + escAttr(tip) + '" aria-label="' + escAttr(STR_BALANCE_DUE) + '"></span>';
    }
    if (ev.type !== "blocked" && (ev.conflict_codes || []).length) {
      html += '<span class="cp-cal-evt__conflict" title="' + escAttr(STR_CONFLICT) + '" aria-label="' + escAttr(STR_CONFLICT) + '"></span>';
    }
    return html;
  }
  function render() {
    updateTitle();
    if (currentView === "month") {
      renderMonth();
    } else if (currentView === "day") {
      renderDay();
    } else {
      renderList();
    }
  }
  function calFetchErrorBanner() {
    if (!calendarFetchError) {
      return "";
    }
    let h = '<div class="cp-cal-fetch-error" role="alert">';
    if (CP_CAL_ILLUST_ERROR) {
      h += '<img class="cp-illust cp-illust--status" src="' + escAttr(CP_CAL_ILLUST_ERROR) + '" alt="" width="160" height="160" decoding="async" aria-hidden="true">';
    }
    h += escHtml(calendarFetchError) + "</div>";
    return h;
  }
  function renderMonth() {
    $body.innerHTML = calFetchErrorBanner() + window.MankaiCalMonthGrid.html({
      y: viewDate.getFullYear(),
      m: viewDate.getMonth(),
      today: calTodayYmd(),
      heads: dayLabels(),
      dayFull: DAY_FULL,
      fmtDate,
      label: fmtDateShort,
      escHtml,
      escAttr,
      // No hours saved (or not loaded yet): no day is marked "Closed".
      isAvailableDay: availability.length ? isAvailableDay : function() {
        return true;
      },
      eventsOnDate,
      eventInner: eventMonthSliverInner,
      matchesSearch: eventMatchesSearch,
      ghSunSvg: IS_PH ? GH_SUN_SVG : "",
      strings: {
        more: STR_N_MORE,
        closed: CFG.STR_DAY_CLOSED,
        addOn: CFG.STR_ADD_ON_DAY,
        openDay: CFG.STR_OPEN_DAY,
        goldenHour: STR_GOLDEN_HOUR
      }
    });
    bindEventClicks();
  }
  function openDayView(ds) {
    const p = String(ds || "").split("-");
    if (p.length === 3) {
      viewDate = new Date(+p[0], +p[1] - 1, +p[2]);
    }
    currentView = "day";
    document.querySelectorAll(".cp-cal-view-btn").forEach(function(b) {
      b.classList.toggle(
        "is-active",
        b.getAttribute("data-view") === "day"
      );
    });
    loadEvents();
  }
  function renderDay() {
    const ds = fmtDate(viewDate);
    const Mo = titleCompact() ? MONTHS_SHORT : MONTHS;
    const Dl = titleCompact() ? DAYS_TINY : DAYS;
    $body.innerHTML = calFetchErrorBanner() + window.MankaiCalDayGrid.html({
      ds,
      title: Dl[viewDate.getDay()] + ",\xA0" + Mo[viewDate.getMonth()] + "\xA0" + viewDate.getDate(),
      past: calDateIsPast(ds),
      eventsOnDate,
      windowOf: blockedDayWindow,
      eventTitle: eventDisplayTitle,
      fmtTime: fmtTime12,
      escHtml,
      escAttr,
      strings: { am: STR_AM, pm: STR_PM }
    });
    bindEventClicks();
  }
  function renderListItemRow(ev) {
    const Mo = titleCompact() ? MONTHS_SHORT : MONTHS;
    const d = /* @__PURE__ */ new Date(ev.date + "T00:00:00");
    const dateStr = Mo[d.getMonth()] + "\xA0" + d.getDate() + ",\xA0" + d.getFullYear();
    const badge = ev.type === "blocked" ? "background:#525252;color:#fff;" : "background:" + (ev.color || "#0a0a0a") + ";color:#fff;";
    let typeLabel = STR_TYPE_BLOCKED;
    if (ev.type === "session") {
      typeLabel = ev.session_type_label || ev.session_type || STR_TYPE_SESSION;
    } else if (ev.type === "lead") {
      typeLabel = STR_TYPE_APPOINTMENT;
    }
    let licls = "cp-cal-list-item";
    if (ev.type !== "blocked" && eventMatchesSearch(ev)) {
      licls += " cp-cal-evt--search-hit";
    }
    let html = "";
    html += '<div class="' + licls + '" data-event-id="' + ev.id + '" data-event-type="' + ev.type + '">';
    html += '<div class="cp-cal-list-date">' + dateStr + '<br><span class="cp-cal-list-time">' + (ev.type === "blocked" && ev.all_day ? STR_BLOCK_ALL_DAY : fmtTime12(ev.start_time) + " - " + fmtTime12(ev.end_time)) + "</span></div>";
    const listMeta = [];
    if (ev.type === "session") {
      if (ev.session_type_label || ev.session_type) {
        listMeta.push(ev.session_type_label || ev.session_type);
      }
    } else if (ev.client_name) {
      listMeta.push(ev.client_name);
    }
    const stShow = ev.status_label || ev.status;
    if (stShow) {
      listMeta.push(stShow);
    }
    if (ev.type === "lead" && ev.appointment_status_label) {
      listMeta.push(ev.appointment_status_label);
    }
    if ((ev.conflict_codes || []).length) {
      listMeta.push(STR_CONFLICT);
    }
    html += '<div><div class="cp-cal-list-title">' + escHtml(eventDisplayTitle(ev)) + '</div><div class="cp-cal-list-meta">' + escHtml(listMeta.join(" \xB7 ")) + "</div></div>";
    html += '<span class="cp-cal-list-badge" style="' + badge + '">' + escHtml(typeLabel) + "</span>";
    html += "</div>";
    return html;
  }
  function renderList() {
    const range = getRange();
    const sorted = events.filter(function(ev) {
      const d = ev.date || "";
      return d >= range.start && d <= range.end;
    }).sort(function(a, b) {
      return (a.date || "").localeCompare(b.date || "");
    });
    let html = calFetchErrorBanner() + '<div class="cp-cal-list-wrap">';
    if (!sorted.length && calEventsSeq) {
      html += '<div class="cp-cal-list-empty crm-empty crm-empty--ap-list" role="status">';
      if (CP_CAL_ILLUST_EMPTY) {
        html += '<img class="cp-illust cp-illust--empty crm-empty__illust" src="' + escAttr(CP_CAL_ILLUST_EMPTY) + '" alt="" width="200" height="200" decoding="async" aria-hidden="true">';
      }
      html += '<p class="crm-empty__text">' + escHtml(STR_NO_EVENTS) + "</p></div>";
    }
    for (let i = 0; i < sorted.length; i++) {
      html += renderListItemRow(sorted[i]);
    }
    html += "</div>";
    $body.innerHTML = html;
    bindEventClicks();
  }
  function bindEventClicks() {
    const els = $body.querySelectorAll("[data-event-id]");
    for (let i = 0; i < els.length; i++) {
      els[i].onclick = function(e) {
        e.stopPropagation();
        const id = parseInt(this.getAttribute("data-event-id"));
        const type = this.getAttribute("data-event-type");
        openDetail(id, type);
      };
    }
    if (IS_PH) {
      const sunBtns = $body.querySelectorAll(
        ".cp-cal-day__sun[data-gh-date]"
      );
      for (let s = 0; s < sunBtns.length; s++) {
        sunBtns[s].onclick = function(e) {
          e.stopPropagation();
          openGoldenHourForDate(
            this.getAttribute("data-gh-date")
          );
        };
      }
    }
  }
  function fmtTime12(t) {
    if (!t || typeof t !== "string") {
      return "";
    }
    const p = t.split(":");
    const h = parseInt(p[0], 10) || 0;
    let m = (p[1] !== null && p[1] !== void 0 ? String(p[1]) : "00").replace(/\D.*/, "").slice(0, 2);
    if (m.length < 2) {
      m = (m + "0").slice(0, 2);
    }
    return window.MankaiCalWeekClock.time(h, m, STR_AM, STR_PM);
  }
  function fmtTimeShort(t) {
    const full = fmtTime12(t);
    return full ? full.replace(":00\xA0", "\xA0") : "";
  }
  function fmtDateShort(ds) {
    if (!ds || typeof ds !== "string") {
      return "";
    }
    const p = ds.split("-");
    if (p.length !== 3) {
      return ds;
    }
    const y = parseInt(p[0], 10), m = parseInt(p[1], 10) - 1, d = parseInt(p[2], 10);
    if (isNaN(y) || isNaN(m) || isNaN(d)) {
      return ds;
    }
    return (MONTHS_SHORT[m] || p[1]) + "\xA0" + d;
  }
  function setDetailSubLine(text) {
    const line = document.getElementById("cp-cal-detail-sub-line");
    if (line) {
      line.textContent = text || "";
    } else {
      const sub = document.getElementById("cp-cal-detail-sub");
      if (sub) {
        sub.textContent = text || "";
      }
    }
  }
  function escAttr(s) {
    return String(s === null || s === void 0 ? "" : s).replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/'/g, "&#39;").replace(/</g, "&lt;");
  }
  var activeLayerSheet = null;
  function showCalToast(msg, variant) {
    if (window.mankaiPortalToast) {
      let t = STR_TOAST_DONE;
      if (variant === "error") {
        t = STR_TOAST_ERROR;
      } else if (variant === "destructive") {
        t = STR_TOAST_REMOVED;
      }
      window.mankaiPortalToast.show({
        variant: variant || "success",
        title: t,
        message: String(msg || "")
      });
    }
  }
  window.mankaiCalOpenNotesModal = function() {
    const ev = window.mankaiCalDetailEv;
    if (!ev || ev.type !== "lead" && ev.type !== "session") {
      return;
    }
    const ta = document.getElementById("cp-cal-notes-modal-field");
    const m = document.getElementById("cp-cal-notes-modal");
    if (!ta || !m) {
      return;
    }
    ta.value = ev.type === "session" ? ev.session_notes || "" : ev.lead_notes || "";
    const heading = document.getElementById("cp-cal-notes-modal-title");
    if (heading) {
      heading.textContent = CFG.STR_NOTES_TITLES[ev.type];
    }
    m.style.display = "flex";
    m.setAttribute("aria-hidden", "false");
    setTimeout(ta.focus.bind(ta), 80);
  };
  window.mankaiCalCloseNotesModal = function() {
    const m = document.getElementById("cp-cal-notes-modal");
    if (m) {
      m.style.display = "none";
      m.setAttribute("aria-hidden", "true");
    }
  };
  window.mankaiCalSaveNotesModal = function() {
    const ev = window.mankaiCalDetailEv;
    if (!ev || ev.type !== "lead" && ev.type !== "session") {
      return;
    }
    const ta = document.getElementById("cp-cal-notes-modal-field");
    if (!ta) {
      return;
    }
    const body = new FormData();
    body.append("action", "mankai_cal_save_notes");
    body.append("nonce", NONCE);
    body.append("post_id", String(ev.id));
    body.append(
      "entity_type",
      ev.type === "session" ? "session" : "lead"
    );
    body.append("notes", ta.value);
    fetch(AJAX, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      if (resp.success) {
        const txt = ta.value;
        if (ev.type === "session") {
          ev.session_notes = txt;
        } else {
          ev.lead_notes = txt;
        }
        for (let ei = 0; ei < events.length; ei++) {
          if (events[ei].id === ev.id && events[ei].type === ev.type) {
            if (ev.type === "session") {
              events[ei].session_notes = txt;
            } else {
              events[ei].lead_notes = txt;
            }
            break;
          }
        }
        const disp = document.getElementById(
          "cp-cal-notes-display"
        );
        if (disp) {
          const v = String(txt || "").trim();
          disp.innerHTML = v ? escHtml(v) : '<span class="cp-cal-detail__notes-empty-inline">' + escHtml(STR_NOTES_EMPTY) + "</span>";
        }
        window.mankaiCalCloseNotesModal();
        showCalToast(
          resp.data && resp.data.message ? resp.data.message : STR_NOTES_SAVED
        );
      } else {
        showCalToast(
          resp.data && resp.data.message ? resp.data.message : STR_NOTES_SAVE_FAILED,
          "error"
        );
      }
    }).catch(function() {
      showCalToast(STR_NOTES_SAVE_FAILED, "error");
    });
  };
  window.mankaiCalSaveApptFollowup = function(leadId) {
    const ev = window.mankaiCalDetailEv;
    if (!ev || ev.type !== "lead" || parseInt(String(ev.id), 10) !== parseInt(String(leadId), 10)) {
      return;
    }
    const ota = document.getElementById("cp-cal-appt-outcome");
    const uri = document.getElementById("cp-cal-appt-refurl");
    if (!ota || !uri) {
      return;
    }
    const body = new FormData();
    body.append("action", "mankai_cal_save_lead_appointment_followup");
    body.append("nonce", NONCE);
    body.append("lead_id", String(leadId));
    body.append("appointment_outcome", ota.value);
    body.append("appointment_reference_url", uri.value);
    const msg = document.getElementById("cp-cal-appt-followup-msg");
    fetch(AJAX, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      if (resp.success && resp.data) {
        ev.appointment_outcome = resp.data.appointment_outcome !== null && resp.data.appointment_outcome !== void 0 ? String(resp.data.appointment_outcome) : "";
        ev.appointment_reference_url = resp.data.appointment_reference_url !== null && resp.data.appointment_reference_url !== void 0 ? String(resp.data.appointment_reference_url) : "";
        for (let ei = 0; ei < events.length; ei++) {
          if (events[ei].id === ev.id && events[ei].type === "lead") {
            events[ei].appointment_outcome = ev.appointment_outcome;
            events[ei].appointment_reference_url = ev.appointment_reference_url;
            break;
          }
        }
        if (msg) {
          msg.hidden = false;
          msg.textContent = resp.data.message || STR_APPT_FOLLOWUP_SAVED;
          msg.className = "cp-cal-appt-followup-msg cp-cal-appt-followup-msg--ok";
        }
        showCalToast(
          resp.data.message || STR_APPT_FOLLOWUP_SAVED
        );
      } else {
        const errTxt = resp.data && resp.data.message ? resp.data.message : STR_APPT_FOLLOWUP_FAILED;
        if (msg) {
          msg.hidden = false;
          msg.textContent = errTxt;
          msg.className = "cp-cal-appt-followup-msg cp-cal-appt-followup-msg--err";
        }
        showCalToast(errTxt, "error");
      }
    }).catch(function() {
      if (msg) {
        msg.hidden = false;
        msg.textContent = STR_APPT_FOLLOWUP_FAILED;
        msg.className = "cp-cal-appt-followup-msg cp-cal-appt-followup-msg--err";
      }
      showCalToast(STR_APPT_FOLLOWUP_FAILED, "error");
    });
  };
  function ensureSlideoutPayload(ev, cb) {
    cb = typeof cb === "function" ? cb : function() {
    };
    if (ev._slidePayload) {
      cb(true);
      return;
    }
    if (ev._slideFetchPromise) {
      ev._slideFetchPromise.then(function() {
        cb(!!ev._slidePayload);
      });
      return;
    }
    const body = new FormData();
    if (ev.type === "lead") {
      body.append("action", "mankai_cal_lead_slideout");
      body.append("nonce", NONCE);
      body.append("lead_id", String(ev.id));
    } else {
      body.append("action", "mankai_cal_session_slideout");
      body.append("nonce", NONCE);
      body.append("session_id", String(ev.id));
    }
    ev._slideFetchPromise = fetch(AJAX, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      ev._slideFetchPromise = null;
      if (resp.success && resp.data) {
        ev._slidePayload = resp.data;
        cb(true);
      } else {
        ev._slideErr = true;
        cb(false);
      }
    }).catch(function() {
      ev._slideFetchPromise = null;
      ev._slideErr = true;
      cb(false);
    });
  }
  function openSessionDetailLayer(ev, sheetKey) {
    activeLayerSheet = sheetKey;
    const layer = document.getElementById("cp-cal-layer");
    const panel = document.getElementById("cp-cal-layer-panel");
    const b = document.getElementById("cp-cal-layer-body");
    const t = document.getElementById("cp-cal-layer-title");
    const sub = document.getElementById("cp-cal-layer-subtitle");
    const fbRow = ev.forms_billing && ev.forms_billing[sheetKey] ? ev.forms_billing[sheetKey] : null;
    let layerTitle = SHEET_LAYER_TITLES[sheetKey] || SHEET_LABELS[sheetKey] || "";
    if (sheetKey === "q" && fbRow && fbRow.label) {
      const qCount = String(fbRow.label).match(/\((\d+)\)\s*$/);
      if (qCount) {
        layerTitle += " (" + qCount[1] + ")";
      }
    }
    t.textContent = layerTitle;
    const subTxt = paneContextLine(ev);
    if (subTxt) {
      sub.textContent = subTxt;
      sub.removeAttribute("hidden");
      if (panel) {
        panel.setAttribute(
          "aria-describedby",
          "cp-cal-layer-subtitle"
        );
      }
    } else {
      sub.textContent = "";
      sub.setAttribute("hidden", "");
      if (panel) {
        panel.removeAttribute("aria-describedby");
      }
    }
    b.innerHTML = '<p class="cp-cal-layer-empty">' + STR_LAYER_LOADING + "</p>";
    layer.classList.add("is-open");
    layer.setAttribute("aria-hidden", "false");
    function apply() {
      if (activeLayerSheet !== sheetKey) {
        return;
      }
      const p = ev._slidePayload;
      if (!p) {
        b.innerHTML = '<p class="cp-cal-layer-empty">' + STR_LAYER_ERR + "</p>";
        return;
      }
      let html = "";
      if (sheetKey === "q") {
        html = p.questionnaire_html || "";
      } else if (sheetKey === "c") {
        html = p.contract_html || "";
      } else if (sheetKey === "r") {
        html = p.retainer_html || "";
      } else if (sheetKey === "b") {
        html = p.balance_html || "";
      }
      b.innerHTML = html || '<p class="cp-cal-layer-empty">' + STR_LAYER_ERR + "</p>";
    }
    if (ev._slidePayload) {
      apply();
    } else {
      ensureSlideoutPayload(ev, function() {
        if (activeLayerSheet === sheetKey) {
          apply();
        }
      });
    }
  }
  function closeSessionDetailLayer() {
    activeLayerSheet = null;
    const layer = document.getElementById("cp-cal-layer");
    const panel = document.getElementById("cp-cal-layer-panel");
    const sub = document.getElementById("cp-cal-layer-subtitle");
    layer.classList.remove("is-open");
    layer.setAttribute("aria-hidden", "true");
    document.getElementById("cp-cal-layer-body").innerHTML = "";
    if (sub) {
      sub.textContent = "";
      sub.setAttribute("hidden", "");
    }
    if (panel) {
      panel.removeAttribute("aria-describedby");
    }
  }
  function cpCalPanelMotionOk() {
    return document.body && document.body.classList.contains("cp-admin-portal");
  }
  function cpCalOpenPanel(el) {
    if (!el) {
      return;
    }
    el.classList.remove("is-open");
    el.style.display = "flex";
    if (el.id === "cp-cal-detail-panel") {
      el.setAttribute("aria-hidden", "false");
    }
    if (!cpCalPanelMotionOk()) {
      return;
    }
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
      el.classList.add("is-open");
      return;
    }
    void el.offsetHeight;
    window.requestAnimationFrame(function() {
      window.requestAnimationFrame(function() {
        el.classList.add("is-open");
      });
    });
  }
  function cpCalClosePanel(el) {
    if (!el) {
      return;
    }
    el.classList.remove("is-open");
    let finished = false;
    function finish() {
      if (finished) {
        return;
      }
      finished = true;
      el.style.display = "none";
      if (el.id === "cp-cal-detail-panel") {
        el.setAttribute("aria-hidden", "true");
      }
    }
    if (!cpCalPanelMotionOk()) {
      finish();
      return;
    }
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
      finish();
      return;
    }
    const t = window.setTimeout(finish, 340);
    function te(ev) {
      if (ev.target !== el) {
        return;
      }
      if (ev.propertyName !== "transform") {
        return;
      }
      window.clearTimeout(t);
      el.removeEventListener("transitionend", te);
      finish();
    }
    el.addEventListener("transitionend", te);
  }
  function sessionSubLine(ev) {
    const parts = [];
    if (ev.session_type_label || ev.session_type) {
      parts.push(ev.session_type_label || ev.session_type);
    }
    if (ev.date) {
      parts.push(fmtDateShort(ev.date));
    }
    if (ev.start_time && ev.end_time) {
      parts.push(
        fmtTimeShort(ev.start_time) + "\u2013" + fmtTimeShort(ev.end_time)
      );
    } else if (ev.start_time) {
      parts.push(fmtTimeShort(ev.start_time));
    }
    return parts.join(" \xB7 ");
  }
  function paneContextLine(ev) {
    return [
      String(ev.client_name || ev.title || "").trim(),
      ev.date ? fmtDateShort(ev.date) : ""
    ].filter(Boolean).join(" \xB7 ");
  }
  function blockedFacts(ev) {
    const facts = [
      {
        label: STR_LABEL_DATE,
        value: fmtDateShort(ev.date) + (ev.end_date && ev.end_date !== ev.date ? " \u2013 " + fmtDateShort(ev.end_date) : "")
      }
    ];
    if (!ev.all_day) {
      facts.push({
        label: STR_LABEL_TIME,
        value: fmtTimeShort(ev.start_time) + "\u2013" + fmtTimeShort(ev.end_time)
      });
    }
    if (ev.is_recurring) {
      facts.push({
        label: STR_LABEL_REPEATS,
        value: ev.repeat_until ? STR_REPEATS_WEEKLY_UNTIL.replace(
          "%s",
          fmtDateShort(ev.repeat_until)
        ) : STR_REPEATS_WEEKLY
      });
    }
    if (ev.reason) {
      facts.push({ label: STR_LABEL_REASON, value: ev.reason });
    }
    return facts;
  }
  function bindSheetRows(ev, scroll) {
    scroll.querySelectorAll("[data-cal-sheet]").forEach(function(btn) {
      btn.onclick = function() {
        openSessionDetailLayer(
          ev,
          btn.getAttribute("data-cal-sheet")
        );
      };
    });
  }
  const GH_FIT = {
    within: [CFG.STR_GH_WITHIN, "success"],
    partial: [CFG.STR_GH_PARTIAL, "warning"],
    outside: [CFG.STR_GH_OUTSIDE, "neutral"]
  };
  function loadPaneGoldenHour(ev) {
    const card = document.getElementById("cp-cal-detail-gh");
    if (!card) {
      return;
    }
    function show(sub, status, tone) {
      card.hidden = false;
      card.innerHTML = window.MankaiCalDetailPane.ghRow({
        date: ev.date,
        aria: STR_GH_OPEN_POPUP,
        title: STR_GOLDEN,
        sub,
        status,
        tone
      });
    }
    show(STR_GH_LOADING, "", "");
    fetch(
      AJAX + "?action=mankai_cal_golden_hour_session&nonce=" + NONCE + "&session_id=" + encodeURIComponent(String(ev.id)) + "&date=" + encodeURIComponent(ev.date),
      { credentials: "same-origin" }
    ).then(function(r) {
      return r.json();
    }).then(function(resp) {
      if (!card.isConnected) {
        return;
      }
      const d = resp && resp.success ? resp.data : null;
      const fit = d && d.fit ? GH_FIT[d.fit.state] : null;
      if (fit) {
        show(String(d.fit.time || ""), fit[0], fit[1]);
        return;
      }
      show(
        d && d.message ? String(d.message) : STR_GH_INLINE_UNAVAILABLE,
        "",
        ""
      );
    }).catch(function() {
      if (card.isConnected) {
        show(STR_GH_INLINE_UNAVAILABLE, "", "");
      }
    });
  }
  const APPT_STATUS_TONES = {
    scheduled: "info",
    confirmed: "info",
    completed: "success",
    no_show: "danger",
    rescheduled: "warning"
  };
  function leadPaneHtml(ev) {
    const P = window.MankaiCalDetailPane;
    const pills = P.pill(String(ev.status_label || ev.status || "").trim()) + P.pill(
      String(ev.appointment_status_label || "").trim(),
      APPT_STATUS_TONES[ev.appointment_status]
    );
    const codes = ev.conflict_codes || [];
    let h = '<div class="cp-cal-detail cp-cal-detail--dev">';
    if (pills) {
      h += '<div class="cp-cal-detail__pill-row">' + pills + "</div>";
    }
    if (ev.buffer_before > 0 || ev.buffer_after > 0) {
      h += '<p class="cp-cal-detail__buffer-line">' + escHtml(CFG.STR_PREP_BUFFER) + " " + String(ev.buffer_before || 0) + "/" + String(ev.buffer_after || 0) + " " + escHtml(STR_MINUTES_SHORT) + "</p>";
    }
    if (codes.length) {
      h += P.conflictCard({
        title: STR_CONFLICT,
        facts: codes.map(function(c) {
          return CONFLICT_LABELS[c] || c;
        })
      });
    }
    h += P.notesCard({
      title: CFG.STR_NOTES_TITLES.lead,
      text: ev.lead_notes,
      empty: STR_NOTES_EMPTY,
      edit: STR_EDIT_ADD_NOTES
    });
    h += P.paperworkCard(ev.forms_billing, {
      head: SHEET_HEAD,
      labels: SHEET_LABELS
    });
    h += '<section class="cp-cal-detail__section cp-cal-detail__section--followup" id="cp-cal-appt-followup-section"><h4 class="cp-cal-detail__section-title">' + escHtml(STR_APPT_FOLLOWUP_HEAD) + '</h4><p class="cp-cal-detail__followup-hint">' + escHtml(STR_APPT_FOLLOWUP_HINT) + '</p><label class="cp-cal-detail__lbl" for="cp-cal-appt-outcome">' + escHtml(STR_APPT_OUTCOME_LBL) + '</label><textarea id="cp-cal-appt-outcome" class="cp-cal-detail__textarea--followup" rows="4" autocomplete="off" placeholder="' + escAttr(STR_APPT_OUTCOME_PH) + '"></textarea><label class="cp-cal-detail__lbl" for="cp-cal-appt-refurl">' + escHtml(STR_APPT_REF_LBL) + '</label><input type="url" id="cp-cal-appt-refurl" class="cp-cal-detail__input--url" value="" autocomplete="off" placeholder="https://"/><p class="cp-cal-appt-followup-msg" id="cp-cal-appt-followup-msg" hidden></p><button type="button" class="crm-btn crm-btn--primary crm-btn--sm" onclick="mankaiCalSaveApptFollowup(' + String(ev.id) + ')">' + escHtml(STR_SAVE) + "</button></section>";
    return h + buildRescheduleSection(ev) + "</div>";
  }
  function openDetail(id, type) {
    const ev = events.find(function(e) {
      return e.id === id && e.type === type;
    });
    if (!ev) {
      return;
    }
    window.mankaiCalDetailEv = ev;
    const P = window.MankaiCalDetailPane;
    const $panel = document.getElementById("cp-cal-detail-panel");
    const $detailTitle = document.getElementById("cp-cal-detail-title");
    const $scroll = document.getElementById("cp-cal-detail-scroll");
    const $footer = document.getElementById("cp-cal-detail-footer");
    $panel.classList.remove(
      "cp-cal-detail--mode-ph",
      "cp-cal-detail--mode-dev",
      "cp-cal-session-compact"
    );
    if (ev.type === "blocked") {
      $detailTitle.textContent = ev.title || STR_BLOCKED_TITLE_FALLBACK;
      setDetailSubLine(STR_BLOCKED_TIME_LABEL);
      $scroll.innerHTML = '<div class="cp-cal-detail">' + P.factsCard(blockedFacts(ev)) + "</div>";
      $footer.innerHTML = P.footer([
        {
          label: STR_DELETE_BLOCK,
          onclick: "mankaiCalDeleteBlocked(" + ev.id + ")",
          danger: true
        }
      ]);
      cpCalOpenPanel($panel);
      return;
    }
    const editUrl = entityEditUrl(ev);
    ev._slidePayload = null;
    ev._slideErr = false;
    ev._slideFetchPromise = null;
    if (ev.type === "session") {
      $panel.classList.add(
        "cp-cal-detail--mode-ph",
        "cp-cal-session-compact"
      );
      $detailTitle.innerHTML = P.titleHtml(
        String(ev.client_name || "").trim() || String(ev.title || "").trim() || STR_UNKNOWN_CLIENT,
        ev
      );
      setDetailSubLine(sessionSubLine(ev));
      $scroll.innerHTML = '<div class="cp-cal-detail cp-cal-detail--ph"><section class="cp-cal-detail__section cp-cal-detail__gh-crest" id="cp-cal-detail-gh" hidden></section>' + P.notesCard({
        title: CFG.STR_NOTES_TITLES.session,
        text: ev.session_notes,
        empty: STR_NOTES_EMPTY,
        edit: CFG.STR_EDIT
      }) + P.paperworkCard(ev.forms_billing, {
        head: SHEET_HEAD,
        labels: SHEET_LABELS
      }) + buildSessionConflictBlock(ev) + "</div>";
      loadPaneGoldenHour(ev);
      const profUrl = String(ev.client_profile_url || "").trim();
      $footer.innerHTML = P.footer([
        {
          href: sessionViewUrl(ev),
          label: STR_OPEN_SESSION,
          cls: "cp-cal-footer-open-full"
        },
        profUrl && ev.client_id ? { href: profUrl, label: STR_OPEN_CLIENT_PROFILE } : null
      ]);
    } else if (ev.type === "lead") {
      $panel.classList.add("cp-cal-detail--mode-dev");
      $detailTitle.textContent = ev.title || ev.client_name || STR_TYPE_APPOINTMENT;
      setDetailSubLine(
        [ev.client_name || "", sessionSubLine(ev)].filter(Boolean).join(" \xB7 ")
      );
      $scroll.innerHTML = leadPaneHtml(ev);
      const outcome = document.getElementById("cp-cal-appt-outcome");
      const refUrl = document.getElementById("cp-cal-appt-refurl");
      outcome.value = String(ev.appointment_outcome ?? "");
      refUrl.value = String(ev.appointment_reference_url ?? "").trim();
      const clientUrl = String(ev.client_profile_url || "").trim() || String(ev.view_client_url || "").trim() || editUrl;
      $footer.innerHTML = P.footer([
        editUrl ? {
          href: editUrl,
          label: STR_EDIT_APPOINTMENT,
          cls: "cp-cal-footer-edit-appointment"
        } : null,
        clientUrl ? {
          href: clientUrl,
          label: ev.client_id ? STR_OPEN_CLIENT_PROFILE : STR_OPEN_LEAD
        } : null
      ]);
    }
    bindSheetRows(ev, $scroll);
    ensureSlideoutPayload(ev);
    cpCalOpenPanel($panel);
  }
  function infoRow(label, value) {
    return '<div class="cp-cal-info"><div class="cp-cal-info__label">' + label + '</div><div class="cp-cal-info__value">' + value + "</div></div>";
  }
  function escHtml(s) {
    const d = document.createElement("div");
    d.textContent = s || "";
    return d.innerHTML.replace(/"/g, "&quot;").replace(/'/g, "&#39;");
  }
  document.getElementById("cp-cal-detail-close").onclick = function() {
    closeSessionDetailLayer();
    cpCalClosePanel(document.getElementById("cp-cal-detail-panel"));
  };
  document.getElementById("cp-cal-layer-close").onclick = function() {
    closeSessionDetailLayer();
  };
  host.on(document, "keydown", function(e) {
    if (e.key !== "Escape") {
      return;
    }
    const close = document.querySelector(
      '.cp-cal-modal[style*="flex"] .cp-cal-modal__close'
    ) || document.querySelector(
      "#cp-cal-layer.is-open #cp-cal-layer-close"
    ) || document.querySelector(
      '.cp-cal-panel[style*="flex"] .cp-cal-panel__close'
    );
    if (close) {
      close.click();
    }
  });
  document.querySelectorAll(".cp-cal-modal__overlay,.cp-cal-modal__close").forEach(function(el) {
    el.addEventListener("click", function() {
      const mod = el.closest(".cp-cal-modal");
      if (mod) {
        mod.style.display = "none";
        mod.setAttribute("aria-hidden", "true");
      }
    });
  });
  function ghModalLine(label, value, mod) {
    if (!value) {
      return "";
    }
    return '<div class="cp-cal-gh-modal__line' + (mod ? " " + mod : "") + '"><span class="cp-cal-gh-modal__line-label">' + escHtml(label) + '</span><span class="cp-cal-gh-modal__line-value">' + escHtml(value) + "</span></div>";
  }
  function ghModalBlock(title, goldenVal, blueVal, mod) {
    if (!goldenVal && !blueVal) {
      return "";
    }
    let h = '<section class="cp-cal-gh-modal__block cp-cal-gh-modal__block--' + mod + '">';
    h += '<h4 class="cp-cal-gh-modal__block-title">' + escHtml(title) + "</h4>";
    h += ghModalLine(
      STR_GOLDEN,
      goldenVal,
      "cp-cal-gh-modal__line--golden"
    );
    h += ghModalLine(STR_BLUE, blueVal, "cp-cal-gh-modal__line--blue");
    h += "</section>";
    return h;
  }
  function ghModalCrest(dateLabel, intro) {
    let h = '<div class="cp-cal-gh-modal__crest">';
    h += '<div class="cp-cal-gh-modal__crest-copy">';
    if (dateLabel) {
      h += '<p class="cp-cal-gh-modal__date">' + escHtml(dateLabel) + "</p>";
    }
    if (intro) {
      h += '<p class="cp-cal-gh-modal__intro">' + escHtml(intro) + "</p>";
    }
    h += "</div>";
    let crestSrc = CP_CAL_GH_ILLUST;
    if ((/* @__PURE__ */ new Date()).getHours() >= 17 && CP_CAL_GH_ILLUST_BLUE) {
      crestSrc = CP_CAL_GH_ILLUST_BLUE;
    }
    if (crestSrc) {
      h += '<img class="cp-cal-gh-modal__crest-art" src="' + escAttr(crestSrc) + '" alt="" width="272" height="272" decoding="async">';
    }
    h += "</div>";
    return h;
  }
  function buildGoldenHourModalHtml(d) {
    if (!d) {
      return '<p class="cp-cal-golden-hour__err">' + escHtml(STR_LAYER_ERR) + "</p>";
    }
    if (d.ok === false && d.error) {
      let h = '<div class="cp-cal-gh-modal">';
      h += ghModalCrest(d.date_label || d.date || "", "");
      h += '<p class="cp-cal-golden-hour__err">' + escHtml(d.message || "") + "</p>";
      h += '<p class="cp-cal-golden-hour__settings"><a class="crm-link-action" href="' + escAttr(CAL_SETTINGS_URL) + '" target="_blank" rel="noopener noreferrer">' + escHtml(STR_GH_OPEN_SETTINGS) + "</a></p>";
      h += "</div>";
      return h;
    }
    if (!d.ok) {
      return '<p class="cp-cal-golden-hour__err">' + escHtml(d.message || STR_LAYER_ERR) + "</p>";
    }
    const g = d.golden || {};
    let inner = '<div class="cp-cal-gh-modal">';
    inner += ghModalCrest(d.date_label || d.date, STR_GH_INTRO);
    inner += '<div class="cp-cal-gh-modal__daylight">';
    inner += '<div class="cp-cal-gh-modal__stat"><span class="cp-cal-gh-modal__stat-label">' + escHtml(STR_SUNRISE) + '</span><span class="cp-cal-gh-modal__stat-value">' + escHtml(g.sunrise || "-") + "</span></div>";
    inner += '<div class="cp-cal-gh-modal__stat"><span class="cp-cal-gh-modal__stat-label">' + escHtml(STR_SUNSET) + '</span><span class="cp-cal-gh-modal__stat-value">' + escHtml(g.sunset || "-") + "</span></div>";
    inner += "</div>";
    inner += '<div class="cp-cal-gh-modal__sections">';
    inner += ghModalBlock(
      STR_GH_MORNING,
      g.golden_hour_morning || "",
      g.blue_hour_morning || "",
      "morning"
    );
    inner += ghModalBlock(
      STR_GH_EVENING,
      g.golden_hour_evening || "",
      g.blue_hour_evening || "",
      "evening"
    );
    inner += "</div>";
    inner += '<p class="cp-cal-gh-modal__note">' + HTML_GH_API_NOTE + "</p>";
    inner += "</div>";
    return inner;
  }
  function openGoldenHourForDate(dateStr) {
    const modal = document.getElementById("cp-cal-golden-hour-modal");
    const bodyEl = document.getElementById("cp-cal-golden-hour-body");
    if (!modal || !bodyEl) {
      return;
    }
    modal.style.display = "flex";
    modal.setAttribute("aria-hidden", "false");
    bodyEl.innerHTML = '<p class="cp-cal-golden-hour__loading">' + escHtml(STR_GH_LOADING) + "</p>";
    const fd = new FormData();
    fd.append("action", "mankai_cal_golden_hour");
    fd.append("nonce", NONCE);
    fd.append("date", dateStr);
    fetch(AJAX, { method: "POST", body: fd, credentials: "same-origin" }).then(function(r) {
      return r.text().then(function(t) {
        return cpCalParseAdminAjaxJson(t);
      });
    }).then(function(resp) {
      if (resp && resp.success && resp.data) {
        bodyEl.innerHTML = buildGoldenHourModalHtml(resp.data);
        return;
      }
      const msg = resp && resp.data && resp.data.message ? String(resp.data.message) : STR_LAYER_ERR;
      bodyEl.innerHTML = '<p class="cp-cal-golden-hour__err">' + escHtml(msg) + "</p>";
    }).catch(function() {
      bodyEl.innerHTML = '<p class="cp-cal-golden-hour__err">' + escHtml(STR_LAYER_ERR) + "</p>";
    });
  }
  const cpCalDetailPanel = document.getElementById("cp-cal-detail-panel");
  if (cpCalDetailPanel) {
    cpCalDetailPanel.addEventListener("click", function(e) {
      const gh = e.target.closest && e.target.closest(".cp-cal-detail__gh-sun-btn");
      if (gh) {
        e.preventDefault();
        if (!IS_PH) {
          return;
        }
        const ds = gh.getAttribute("data-gh-date");
        if (ds) {
          openGoldenHourForDate(ds);
        }
      }
    });
  }
  (function() {
    const nCancel = document.getElementById("cp-cal-notes-modal-cancel");
    const nSave = document.getElementById("cp-cal-notes-modal-save");
    const nClose = document.getElementById("cp-cal-notes-modal-close");
    if (nCancel) {
      nCancel.addEventListener(
        "click",
        window.mankaiCalCloseNotesModal
      );
    }
    if (nSave) {
      nSave.addEventListener("click", window.mankaiCalSaveNotesModal);
    }
    if (nClose) {
      nClose.addEventListener("click", window.mankaiCalCloseNotesModal);
    }
  })();
  function cpCalBindNavClick(id, fn) {
    const el = document.getElementById(id);
    if (el) {
      el.onclick = fn;
    }
  }
  const cpCalNavPrev = function() {
    if (currentView === "month" || currentView === "list") {
      viewDate.setMonth(viewDate.getMonth() - 1);
    } else {
      viewDate.setDate(viewDate.getDate() - 1);
    }
    loadEvents();
  };
  const cpCalNavNext = function() {
    if (currentView === "month" || currentView === "list") {
      viewDate.setMonth(viewDate.getMonth() + 1);
    } else {
      viewDate.setDate(viewDate.getDate() + 1);
    }
    loadEvents();
  };
  const cpCalNavToday = function() {
    viewDate = /* @__PURE__ */ new Date();
    loadEvents();
  };
  cpCalBindNavClick("cp-cal-prev", cpCalNavPrev);
  cpCalBindNavClick("cp-cal-next", cpCalNavNext);
  cpCalBindNavClick("cp-cal-today", cpCalNavToday);
  const viewBtns = document.querySelectorAll(".cp-cal-view-btn");
  for (let vi = 0; vi < viewBtns.length; vi++) {
    viewBtns[vi].onclick = function() {
      const nextView = this.getAttribute("data-view") || "month";
      for (let j = 0; j < viewBtns.length; j++) {
        viewBtns[j].classList.toggle(
          "is-active",
          viewBtns[j].getAttribute("data-view") === nextView
        );
      }
      currentView = nextView;
      loadEvents();
    };
  }
  document.getElementById("cp-cal-avail-close").onclick = function() {
    cpCalClosePanel(document.getElementById("cp-cal-avail-panel"));
  };
  const availCancel = document.getElementById("cp-cal-avail-cancel");
  if (availCancel) {
    availCancel.onclick = function() {
      cpCalClosePanel(document.getElementById("cp-cal-avail-panel"));
    };
  }
  function syncAvailRowState(row) {
    if (!row) {
      return;
    }
    const cb = row.querySelector('input[type="checkbox"][data-day]');
    const inputs = row.querySelectorAll('input[type="time"]');
    const on = !!(cb && cb.checked);
    row.classList.toggle("cp-cal-avail-row--on", on);
    row.classList.toggle("cp-cal-avail-row--off", !on);
    for (let i = 0; i < inputs.length; i++) {
      inputs[i].disabled = !on;
    }
  }
  function bindAvailRowHandlers() {
    const rows = document.querySelectorAll(
      "#cp-cal-avail-body .cp-cal-avail-row"
    );
    for (let i = 0; i < rows.length; i++) {
      (function(row) {
        syncAvailRowState(row);
        const cb = row.querySelector(
          'input[type="checkbox"][data-day]'
        );
        if (cb) {
          cb.addEventListener("change", function() {
            syncAvailRowState(row);
          });
        }
      })(rows[i]);
    }
  }
  const availBtn = document.getElementById("cp-cal-btn-avail");
  if (availBtn) {
    availBtn.onclick = function() {
      const $panel = document.getElementById("cp-cal-avail-panel");
      const dayNames = [
        "Monday",
        "Tuesday",
        "Wednesday",
        "Thursday",
        "Friday",
        "Saturday",
        "Sunday"
      ];
      const dayKeys = [
        "monday",
        "tuesday",
        "wednesday",
        "thursday",
        "friday",
        "saturday",
        "sunday"
      ];
      let html = '<div class="cp-cal-avail-form"><div class="cp-cal-avail-days">';
      for (let i = 0; i < 7; i++) {
        let row = null;
        for (let j = 0; j < availability.length; j++) {
          if (availability[j].day_of_week === dayKeys[i]) {
            row = availability[j];
            break;
          }
        }
        const checked = row && (row.is_available === 1 || row.is_available === "1" || row.is_available === true);
        const st = row ? row.start_time : "09:00";
        const et = row ? row.end_time : "17:00";
        html += '<div class="cp-cal-avail-row' + (checked ? " cp-cal-avail-row--on" : " cp-cal-avail-row--off") + '">';
        html += '<label class="cp-cal-avail-row__day" for="cp-cal-avail-cb-' + i + '">' + dayNames[i] + "</label>";
        html += '<div class="cp-cal-avail-row__times">';
        html += '<div class="cp-cal-time-shell"><input type="time" id="cp-cal-avail-st-' + i + '" data-day="' + dayKeys[i] + '" data-field="start" value="' + escAttr(st) + '" aria-label="' + escAttr(dayNames[i] + " " + STR_AVAIL_START) + '"' + (checked ? "" : " disabled") + " /></div>";
        html += '<span class="cp-cal-avail-row__sep" aria-hidden="true">\u2013</span>';
        html += '<div class="cp-cal-time-shell"><input type="time" id="cp-cal-avail-et-' + i + '" data-day="' + dayKeys[i] + '" data-field="end" value="' + escAttr(et) + '" aria-label="' + escAttr(dayNames[i] + " " + STR_AVAIL_END) + '"' + (checked ? "" : " disabled") + " /></div>";
        html += "</div>";
        html += '<label class="cp-cal-avail-toggle" for="cp-cal-avail-cb-' + i + '">';
        html += '<input type="checkbox" id="cp-cal-avail-cb-' + i + '" data-day="' + dayKeys[i] + '"' + (checked ? " checked" : "") + " />";
        html += '<span class="cp-cal-avail-toggle__track" aria-hidden="true"></span>';
        html += "</label>";
        html += "</div>";
      }
      html += "</div></div>";
      document.getElementById("cp-cal-avail-body").innerHTML = html;
      bindAvailRowHandlers();
      cpCalOpenPanel($panel);
      if ($panel) {
        $panel.setAttribute("aria-hidden", "false");
      }
    };
  }
  document.getElementById("cp-cal-avail-save").onclick = function() {
    const dayKeys = [
      "monday",
      "tuesday",
      "wednesday",
      "thursday",
      "friday",
      "saturday",
      "sunday"
    ];
    const days = [];
    for (let i = 0; i < dayKeys.length; i++) {
      const cb = document.querySelector(
        '.cp-cal-avail-row input[type="checkbox"][data-day="' + dayKeys[i] + '"]'
      );
      const st = document.querySelector(
        '.cp-cal-avail-row input[data-day="' + dayKeys[i] + '"][data-field="start"]'
      );
      const et = document.querySelector(
        '.cp-cal-avail-row input[data-day="' + dayKeys[i] + '"][data-field="end"]'
      );
      days.push({
        day_of_week: dayKeys[i],
        start_time: st ? st.value : "09:00",
        end_time: et ? et.value : "17:00",
        is_available: cb && cb.checked ? 1 : 0
      });
    }
    const body = new FormData();
    body.append("action", "mankai_cal_save_availability");
    body.append("nonce", NONCE);
    body.append("days", JSON.stringify(days));
    fetch(AJAX, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then(function(r) {
      const httpStatus = r.status;
      return r.text().then(function(text) {
        const p = cpCalParseAdminAjaxJson(text);
        if (p && typeof p === "object") {
          p._httpStatus = httpStatus;
          return p;
        }
        return {
          success: false,
          data: { message: STR_CAL_LOAD_FAILED },
          _httpStatus: httpStatus
        };
      });
    }).then(function(resp) {
      if (resp.success) {
        if (resp.data && resp.data.availability && resp.data.availability.length) {
          availability = resp.data.availability;
        }
        cpCalClosePanel(
          document.getElementById("cp-cal-avail-panel")
        );
        if (resp.data && resp.data.message) {
          showCalToast(resp.data.message);
        }
        window.__mankaiCalAvailSavePending = true;
        loadEvents();
      } else {
        let msg = resp.data && resp.data.message ? String(resp.data.message) : STR_CAL_LOAD_FAILED;
        if (resp.data && resp.data.detail) {
          msg = String(resp.data.detail) + " - " + msg;
        }
        if (resp._httpStatus && (resp._httpStatus < 200 || resp._httpStatus >= 300)) {
          msg += " (HTTP " + resp._httpStatus + ")";
        }
        showCalToast(msg, "error");
      }
    }).catch(function() {
      showCalToast(STR_CAL_LOAD_FAILED, "error");
    });
  };
  function syncBlockTimeFieldsVisibility() {
    const allDay = document.getElementById("cp-cal-block-allday");
    const times = document.getElementById("cp-cal-block-times");
    if (!allDay || !times) {
      return;
    }
    const hide = !!allDay.checked;
    times.classList.toggle("cp-cal-block-times--hidden", hide);
    times.style.display = hide ? "none" : "";
  }
  const BLOCK_STEP_MAX = 3;
  let blockStep = 1;
  function setBlockStepIndicators(step) {
    const stepper = document.getElementById("cp-cal-block-stepper");
    if (stepper) {
      stepper.classList.toggle(
        "cp-cal-block-stepper--on-step2",
        step >= 2
      );
      stepper.classList.toggle(
        "cp-cal-block-stepper--on-step3",
        step >= 3
      );
    }
    const dots = document.querySelectorAll(
      "#cp-cal-block-stepper .cp-cal-quick-stepper__step"
    );
    for (let i = 0; i < dots.length; i++) {
      var s = parseInt(dots[i].getAttribute("data-cp-bs-step"), 10);
      dots[i].classList.toggle("is-active", s === step);
      dots[i].classList.toggle("is-complete", s < step);
    }
  }
  function setBlockStep(step) {
    blockStep = step;
    for (let i = 1; i <= BLOCK_STEP_MAX; i++) {
      const pane = document.getElementById("cp-cal-block-step-" + i);
      if (pane) {
        pane.classList.toggle(
          "cp-cal-block-step--hidden",
          i !== step
        );
      }
    }
    const btnN = document.getElementById("cp-cal-block-next");
    const btnB = document.getElementById("cp-cal-block-back");
    const btnS = document.getElementById("cp-cal-block-save");
    const ft = document.getElementById("cp-cal-block-footer");
    if (btnN) {
      btnN.style.display = step < BLOCK_STEP_MAX ? "inline-flex" : "none";
    }
    if (btnB) {
      btnB.style.display = step > 1 ? "inline-flex" : "none";
    }
    if (btnS) {
      btnS.style.display = step === BLOCK_STEP_MAX ? "inline-flex" : "none";
    }
    if (ft) {
      ft.classList.toggle("cp-cal-block-footer--step1", step === 1);
    }
    setBlockStepIndicators(step);
    const bodyEl = document.querySelector(
      "#cp-cal-block-modal .cp-cal-modal__body"
    );
    if (bodyEl) {
      bodyEl.scrollTop = 0;
    }
    if (step === BLOCK_STEP_MAX) {
      renderBlockReview();
    }
  }
  function blockFieldValue(id) {
    const el = document.getElementById(id);
    return el ? String(el.value || "").trim() : "";
  }
  function blockFieldChecked(id) {
    const el = document.getElementById(id);
    return !!(el && el.checked);
  }
  function blockDatesProblem() {
    const start = blockFieldValue("cp-cal-block-start");
    if ("" === start) {
      return STR_BLOCK_NEED_START;
    }
    if (calDateIsPast(start)) {
      return STR_BLOCK_PAST;
    }
    const end = blockFieldValue("cp-cal-block-end");
    const spans = !blockFieldChecked("cp-cal-block-repeat");
    return spans && end && end < start ? STR_BLOCK_END_BEFORE : "";
  }
  function fmtBlockDate(ds) {
    if (!ds || typeof ds !== "string") {
      return "";
    }
    const p = ds.split("-");
    if (p.length !== 3) {
      return ds;
    }
    const y = parseInt(p[0], 10), m = parseInt(p[1], 10) - 1, d = parseInt(p[2], 10);
    if (isNaN(y) || isNaN(m) || isNaN(d)) {
      return ds;
    }
    return (MONTHS_SHORT[m] || p[1]) + " " + d + ", " + y;
  }
  function renderBlockReview() {
    const box = document.getElementById("cp-cal-block-review");
    if (!box) {
      return;
    }
    const startDate = blockFieldValue("cp-cal-block-start");
    const endDate = blockFieldValue("cp-cal-block-end");
    const repeats = blockFieldChecked("cp-cal-block-repeat");
    const until = blockFieldValue("cp-cal-block-repeat-until");
    const reason = blockFieldValue("cp-cal-block-reason");
    let dateLine = fmtBlockDate(startDate);
    if (!repeats && endDate && endDate !== startDate) {
      dateLine += " \u2013 " + fmtBlockDate(endDate);
    }
    let repeatLine = STR_REPEATS_NEVER;
    if (repeats) {
      repeatLine = until ? STR_REPEATS_WEEKLY_UNTIL.replace(
        "%s",
        fmtBlockDate(until)
      ) : STR_REPEATS_WEEKLY;
    }
    const timeLine = blockFieldChecked("cp-cal-block-allday") ? STR_BLOCK_ALL_DAY : fmtTime12(blockFieldValue("cp-cal-block-stime")) + " \u2013 " + fmtTime12(blockFieldValue("cp-cal-block-etime"));
    let h = "";
    h += infoRow(
      escHtml(STR_LABEL_TITLE),
      escHtml(
        blockFieldValue("cp-cal-block-title") || STR_BLOCKED_TITLE_FALLBACK
      )
    );
    h += infoRow(escHtml(STR_LABEL_DATE), escHtml(dateLine));
    h += infoRow(escHtml(STR_LABEL_REPEATS), escHtml(repeatLine));
    h += infoRow(escHtml(STR_LABEL_TIME), escHtml(timeLine));
    if (reason) {
      h += infoRow(escHtml(STR_LABEL_REASON), escHtml(reason));
    }
    box.innerHTML = h;
  }
  function addHourToTime(t) {
    const p = String(t || "").split(":");
    const h = parseInt(p[0], 10);
    if (isNaN(h)) {
      return "10:00";
    }
    let m = (p[1] !== null && p[1] !== void 0 ? String(p[1]) : "00").replace(/\D.*/, "").slice(0, 2);
    if (m.length < 2) {
      m = (m + "0").slice(0, 2);
    }
    return pad(Math.min(23, h + 1)) + ":" + m;
  }
  function prefillBlockFromSlot(dateStr, timeStr) {
    const start = document.getElementById("cp-cal-block-start");
    const end = document.getElementById("cp-cal-block-end");
    const allDay = document.getElementById("cp-cal-block-allday");
    const stime = document.getElementById("cp-cal-block-stime");
    const etime = document.getElementById("cp-cal-block-etime");
    const ds = /^\d{4}-\d{2}-\d{2}$/.test(String(dateStr || "")) ? String(dateStr) : fmtDate(viewDate);
    if (start) {
      start.value = ds;
    }
    if (end) {
      end.value = ds;
    }
    const hasTime = /^\d{1,2}:\d{2}/.test(String(timeStr || ""));
    if (allDay) {
      allDay.checked = !hasTime;
    }
    if (hasTime) {
      let t = String(timeStr);
      if (t.length === 4) {
        t = "0" + t;
      }
      if (stime) {
        stime.value = t;
      }
      if (etime) {
        etime.value = addHourToTime(t);
      }
    }
    syncBlockTimeFieldsVisibility();
    syncBlockRepeatFieldsVisibility();
  }
  function openBlockModal() {
    const bm = document.getElementById("cp-cal-block-modal");
    if (!bm) {
      return;
    }
    const min = calTodayYmd();
    const startEl = document.getElementById("cp-cal-block-start");
    const endEl = document.getElementById("cp-cal-block-end");
    if (startEl) {
      startEl.setAttribute("min", min);
      if (calDateIsPast(startEl.value)) {
        startEl.value = min;
      }
    }
    if (endEl) {
      endEl.setAttribute("min", min);
      if (calDateIsPast(endEl.value)) {
        endEl.value = startEl ? startEl.value : min;
      }
    }
    bm.style.display = "flex";
    bm.setAttribute("aria-hidden", "false");
    syncBlockRepeatFieldsVisibility();
    setBlockStep(1);
    const titleEl = document.getElementById("cp-cal-block-title");
    if (titleEl) {
      try {
        titleEl.focus();
      } catch {
      }
    }
  }
  function closeBlockModal() {
    const bm = document.getElementById("cp-cal-block-modal");
    if (!bm) {
      return;
    }
    bm.style.display = "none";
    bm.setAttribute("aria-hidden", "true");
  }
  function syncBlockRepeatFieldsVisibility() {
    const repeat = document.getElementById("cp-cal-block-repeat");
    const row = document.getElementById("cp-cal-block-repeat-row");
    if (!repeat || !row) {
      return;
    }
    const on = !!repeat.checked;
    row.style.display = on ? "" : "none";
    const endDate = document.getElementById("cp-cal-block-end");
    if (endDate) {
      endDate.disabled = on;
      if (on) {
        const startEl = document.getElementById("cp-cal-block-start");
        endDate.value = startEl ? startEl.value : "";
      }
    }
  }
  const blockAllDay = document.getElementById("cp-cal-block-allday");
  if (blockAllDay) {
    blockAllDay.onchange = syncBlockTimeFieldsVisibility;
  }
  syncBlockTimeFieldsVisibility();
  const blockRepeat = document.getElementById("cp-cal-block-repeat");
  if (blockRepeat) {
    blockRepeat.onchange = syncBlockRepeatFieldsVisibility;
  }
  const blockStartDate = document.getElementById("cp-cal-block-start");
  if (blockStartDate) {
    blockStartDate.onchange = syncBlockRepeatFieldsVisibility;
  }
  syncBlockRepeatFieldsVisibility();
  setBlockStep(1);
  document.getElementById("cp-cal-block-save").onclick = function() {
    if (blockStep !== BLOCK_STEP_MAX) {
      setBlockStep(BLOCK_STEP_MAX);
      return;
    }
    const datesProblem = blockDatesProblem();
    if (datesProblem) {
      setBlockStep(2);
      showCalToast(datesProblem, "error");
      return;
    }
    const repeats = blockFieldChecked("cp-cal-block-repeat");
    const data = {
      title: document.getElementById("cp-cal-block-title").value,
      start_date: document.getElementById("cp-cal-block-start").value,
      end_date: document.getElementById("cp-cal-block-end").value,
      all_day: document.getElementById("cp-cal-block-allday").checked ? 1 : 0,
      start_time: document.getElementById("cp-cal-block-stime").value,
      end_time: document.getElementById("cp-cal-block-etime").value,
      is_recurring: repeats ? 1 : 0,
      repeat_until: repeats ? document.getElementById("cp-cal-block-repeat-until").value : "",
      reason: document.getElementById("cp-cal-block-reason").value
    };
    const body = new FormData();
    body.append("action", "mankai_cal_add_blocked");
    body.append("nonce", NONCE);
    body.append("data", JSON.stringify(data));
    fetch(AJAX, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      if (resp.success) {
        closeBlockModal();
        showCalToast(STR_BLOCKED_ADDED);
        loadEvents();
      } else if (resp.data && resp.data.code === "slot_conflict" && window.mankaiSlotCheck) {
        window.mankaiSlotCheck.blockRefused(resp.data);
      } else {
        showCalToast(
          resp.data && resp.data.message ? resp.data.message : STR_BLOCKED_ADD_FAILED,
          "error"
        );
      }
    }).catch(function() {
      showCalToast(STR_BLOCKED_ADD_FAILED, "error");
    });
  };
  window.mankaiCalReschedule = function(postId) {
    const newDate = document.getElementById("cp-cal-resched-date").value;
    const newTime = document.getElementById("cp-cal-resched-time").value;
    if (!newDate) {
      showCalToast(STR_RESCHEDULE_SELECT_DATE, "error");
      return;
    }
    const body = new FormData();
    body.append("action", "mankai_cal_reschedule");
    body.append("nonce", NONCE);
    body.append("post_id", postId);
    body.append("new_date", newDate);
    body.append("new_time", newTime);
    fetch(AJAX, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      if (resp.success) {
        const okMsg = resp.data && resp.data.message ? resp.data.message : STR_RESCHEDULED;
        showCalToast(okMsg);
        cpCalClosePanel(
          document.getElementById("cp-cal-detail-panel")
        );
        loadEvents();
      } else {
        showCalToast(
          resp.data && resp.data.message ? resp.data.message : STR_RESCHEDULE_FAILED,
          "error"
        );
      }
    }).catch(function() {
      showCalToast(STR_RESCHEDULE_FAILED, "error");
    });
  };
  let resizeTimer;
  host.on(window, "resize", function() {
    clearTimeout(resizeTimer);
    resizeTimer = host.later(function() {
      updateTitle();
      if (currentView === "month") {
        renderMonth();
      } else if (currentView === "day") {
        renderDay();
      } else {
        renderList();
      }
    }, 120);
  });
  function runPdfDownload() {
    if (!pdfDownloadUrl) {
      showCalToast(CFG.STR_CALENDAR_IS_STILL_LOADING, "error");
      return;
    }
    const pdfUrl = String(pdfDownloadUrl).replace(/&amp;/g, "&").replace(/&#038;/g, "&");
    let frame = document.getElementById("cp-cal-pdf-frame");
    if (!frame) {
      frame = document.createElement("iframe");
      frame.id = "cp-cal-pdf-frame";
      frame.setAttribute("hidden", "hidden");
      frame.setAttribute("aria-hidden", "true");
      frame.style.cssText = "position:absolute;width:0;height:0;border:0;visibility:hidden";
      document.body.appendChild(frame);
    }
    frame.src = pdfUrl;
  }
  const printBtn = document.getElementById("cp-cal-btn-print");
  if (printBtn) {
    printBtn.onclick = function(e) {
      e.stopPropagation();
      runPdfDownload();
    };
  }
  let searchT = null;
  const searchInput = document.getElementById("cp-cal-search");
  if (searchInput) {
    searchInput.addEventListener("input", function() {
      clearTimeout(searchT);
      const el = this;
      searchT = host.later(function() {
        searchNeedle = (el.value || "").trim().toLowerCase();
        render();
      }, 200);
    });
    searchInput.addEventListener("keydown", function(e) {
      if (e.key !== "Enter") {
        return;
      }
      const q = (this.value || "").trim().toLowerCase();
      if (!q) {
        return;
      }
      searchNeedle = q;
      for (let i = 0; i < events.length; i++) {
        const ev = events[i];
        if (ev.type !== "session" && ev.type !== "lead") {
          continue;
        }
        if (eventSearchBlob(ev).indexOf(q) === -1) {
          continue;
        }
        openDayView(ev.date);
        e.preventDefault();
        return;
      }
    });
  }
  const searchIconHit = document.getElementById("cp-cal-search-icon-hit");
  if (searchIconHit && searchInput) {
    searchIconHit.addEventListener("click", function() {
      try {
        searchInput.focus();
      } catch {
      }
    });
  }
  function cpCalBindPrimaryNew(btn) {
    if (!btn) {
      return;
    }
    btn.addEventListener("click", function(e) {
      e.stopPropagation();
      openQuickModal(SESSIONS_ON ? "session" : "lead");
    });
  }
  const slotChoicePrefill = { date: "", time: "" };
  function closeSlotChoice() {
    if (window.mankaiChoiceDialog) {
      window.mankaiChoiceDialog.close("cp-cal-slot-choice");
    }
  }
  function openSlotChoice(prefillDate, prefillTime) {
    if (calDateIsPast(prefillDate)) {
      return;
    }
    const m = document.getElementById("cp-cal-slot-choice");
    if (!m || !window.mankaiChoiceDialog) {
      openQuickModal(
        SESSIONS_ON ? "session" : "lead",
        prefillDate,
        prefillTime
      );
      return;
    }
    closeOtherCalOverlays();
    slotChoicePrefill.date = /^\d{4}-\d{2}-\d{2}$/.test(
      String(prefillDate || "")
    ) ? String(prefillDate) : "";
    slotChoicePrefill.time = slotChoicePrefill.date ? String(prefillTime || "") : "";
    const sub = document.getElementById("cp-cal-slot-choice-sub");
    if (sub) {
      let line = "";
      if (slotChoicePrefill.date) {
        line = fmtBlockDate(slotChoicePrefill.date);
        if (slotChoicePrefill.time) {
          line += " \xB7 " + fmtTime12(slotChoicePrefill.time);
        }
      }
      sub.textContent = line || sub.getAttribute("data-default") || "";
    }
    window.mankaiChoiceDialog.open(
      "cp-cal-slot-choice",
      m.ownerDocument.activeElement
    );
  }
  function chooseSlotChoice(kind) {
    const date = slotChoicePrefill.date;
    const time = slotChoicePrefill.time;
    closeSlotChoice();
    if (kind === "block") {
      closeOtherCalOverlays();
      prefillBlockFromSlot(date, time);
      openBlockModal();
      return;
    }
    openQuickModal(SESSIONS_ON ? "session" : "lead", date, time);
  }
  (function bindSlotChoice() {
    const m = document.getElementById("cp-cal-slot-choice");
    if (!m) {
      return;
    }
    m.addEventListener("click", function(e) {
      const card = e.target && e.target.closest ? e.target.closest("[data-cp-cal-slot-choice]") : null;
      if (card) {
        e.preventDefault();
        chooseSlotChoice(
          card.getAttribute("data-cp-cal-slot-choice")
        );
      }
    });
  })();
  cpCalBindPrimaryNew(document.getElementById("cp-cal-primary-new"));
  cpCalBindPrimaryNew(
    document.getElementById("cp-cal-action-sheet-primary-new")
  );
  if ($body) {
    $body.addEventListener("click", function(e) {
      const t = e.target;
      if (!t || !t.closest) {
        return;
      }
      const dayLink = t.closest("[data-cal-open-day]");
      if (dayLink) {
        openDayView(dayLink.getAttribute("data-cal-open-day"));
        return;
      }
      const addDay = t.closest("[data-cal-add-day]");
      if (addDay) {
        openSlotChoice(addDay.getAttribute("data-cal-add-day"), "");
        return;
      }
      if (t.closest("[data-event-id]") || t.closest("button") || t.closest("a")) {
        return;
      }
      const slot = t.closest(".cp-cal-timeline-hour[data-hour]");
      if (slot) {
        if (calDateIsPast(slot.getAttribute("data-date"))) {
          return;
        }
        openSlotChoice(
          slot.getAttribute("data-date"),
          slot.getAttribute("data-hour")
        );
        return;
      }
      const cell = t.closest(".cp-cal-day[data-date]");
      if (cell) {
        if (calDateIsPast(cell.getAttribute("data-date"))) {
          return;
        }
        openSlotChoice(cell.getAttribute("data-date"), "");
      }
    });
  }
  const fabBlock = document.getElementById("cp-cal-fab-block");
  if (fabBlock) {
    fabBlock.onclick = function() {
      let ds = fmtDate(viewDate);
      if (calDateIsPast(ds)) {
        ds = calTodayYmd();
      }
      document.getElementById("cp-cal-block-start").value = ds;
      document.getElementById("cp-cal-block-end").value = ds;
      openBlockModal();
    };
  }
  if (window.MankaiCalQuickContact) {
    if (window.MankaiCalQuickContact.setPeople) {
      window.MankaiCalQuickContact.setPeople(QUICK_PERSONS);
    }
    if (window.MankaiCalQuickContact.onPick) {
      window.MankaiCalQuickContact.onPick(function() {
        if (SESSIONS_ON) {
          syncQuickSessionTitleFromSelection();
        }
      });
    }
    if (window.MankaiCalQuickContact.init) {
      window.MankaiCalQuickContact.init();
    }
  }
  var qSessionTitle = document.getElementById("cp-cal-quick-session-title");
  if (qSessionTitle) {
    qSessionTitle.addEventListener("input", function() {
      sessionTitleTouched = true;
    });
  }
  const apT = document.getElementById("cp-cal-quick-appt-type");
  if (apT) {
    apT.addEventListener("change", syncCalQuickApptPreview);
  }
  const qmQuick = document.getElementById("cp-cal-quick-modal");
  if (qmQuick) {
    qmQuick.addEventListener("change", function(ev) {
      const id = ev.target && ev.target.id;
      if (id === "cp-cal-quick-type" || id === "cp-cal-quick-appt-type" || id === "cp-cal-quick-duration") {
        if (typeof syncCalQuickApptPreview === "function") {
          syncCalQuickApptPreview();
        }
        if (id === "cp-cal-quick-type") {
          syncQuickSessionDurationFromType();
        }
        const mount = document.getElementById(
          "cp-cal-quick-schedule-mount"
        );
        if (mount && mount._cpQsRefresh) {
          mount._cpQsRefresh();
        }
      }
    });
  }
  const qCancel = document.getElementById("cp-cal-quick-cancel");
  if (qCancel) {
    qCancel.addEventListener("click", function() {
      const qm = document.getElementById("cp-cal-quick-modal");
      if (qm) {
        const mount = document.getElementById(
          "cp-cal-quick-schedule-mount"
        );
        if (mount && window.MankaiCalQuickSchedule && window.MankaiCalQuickSchedule.destroy) {
          window.MankaiCalQuickSchedule.destroy(mount);
          mount.innerHTML = "";
        }
        qm.style.display = "none";
        qm.setAttribute("aria-hidden", "true");
      }
    });
  }
  const qNext = document.getElementById("cp-cal-quick-next");
  if (qNext) {
    qNext.addEventListener("click", function() {
      if (quickStep === 1) {
        if (!quickIdentityValid()) {
          showQuickIdentityError();
          return;
        }
        setQuickStep(2);
        return;
      }
      if (SESSIONS_ON && quickStep === 2) {
        const typeEl = document.getElementById("cp-cal-quick-type");
        if (sessionTypes && sessionTypes.length && (!typeEl || !String(typeEl.value || "").trim())) {
          window.MankaiCalQuickWizard.setError(
            "type",
            STR_QUICK_TYPE_REQUIRED
          );
          return;
        }
        syncQuickSessionDurationFromType();
        setQuickStep(3);
        return;
      }
      setQuickStep(quickStep + 1);
    });
  }
  const qBack = document.getElementById("cp-cal-quick-back");
  if (qBack) {
    qBack.addEventListener("click", function() {
      if (quickStep > 1) {
        setQuickStep(quickStep - 1);
      }
    });
  }
  const blockDismiss = document.getElementById("cp-cal-block-dismiss");
  if (blockDismiss) {
    blockDismiss.addEventListener("click", closeBlockModal);
  }
  document.querySelectorAll("#cp-cal-block-modal [data-cp-block-dismiss]").forEach(function(el) {
    el.addEventListener("click", closeBlockModal);
  });
  const blockNext = document.getElementById("cp-cal-block-next");
  if (blockNext) {
    blockNext.addEventListener("click", function() {
      if (blockStep === 1) {
        setBlockStep(2);
        return;
      }
      if (blockStep === 2) {
        const datesProblem = blockDatesProblem();
        if (datesProblem) {
          showCalToast(datesProblem, "error");
          return;
        }
        setBlockStep(3);
      }
    });
  }
  const blockBack = document.getElementById("cp-cal-block-back");
  if (blockBack) {
    blockBack.addEventListener("click", function() {
      if (blockStep > 1) {
        setBlockStep(blockStep - 1);
      }
    });
  }
  const qSave = document.getElementById("cp-cal-quick-save");
  if (qSave) {
    qSave.onclick = function() {
      if (quickStep !== quickStepMax) {
        setQuickStep(quickStepMax);
        return;
      }
      const kind = document.getElementById("cp-cal-quick-kind").value;
      if (!quickIdentityValid()) {
        setQuickStep(1);
        showQuickIdentityError();
        return;
      }
      const pickU = parseInt(
        String(
          (document.getElementById(
            "cp-cal-quick-pick-user"
          ) || {}).value || "0"
        ),
        10
      ) || 0;
      const pickL = parseInt(
        String(
          (document.getElementById(
            "cp-cal-quick-pick-lead"
          ) || {}).value || "0"
        ),
        10
      ) || 0;
      const tmVal = String(
        (document.getElementById("cp-cal-quick-time") || {}).value || ""
      ).trim();
      if (!tmVal || !/^\d{1,2}:\d{2}$/.test(tmVal)) {
        window.MankaiCalQuickWizard.setError(
          "slot",
          window.mankaiQsStrPickSlot || CFG.STR_CHOOSE_A_TIME_SLOT
        );
        return;
      }
      const body = new FormData();
      body.append("nonce", NONCE);
      body.append(
        "date",
        document.getElementById("cp-cal-quick-date").value
      );
      body.append(
        "time",
        document.getElementById("cp-cal-quick-time").value
      );
      const fnEl = document.getElementById("cp-cal-quick-first");
      const lnEl = document.getElementById("cp-cal-quick-last");
      const fn = (fnEl && fnEl.value || "").trim();
      const ln = (lnEl && lnEl.value || "").trim();
      body.append("client_first_name", fn);
      body.append("client_last_name", ln);
      const emVal = (document.getElementById("cp-cal-quick-email") && document.getElementById("cp-cal-quick-email").value || "").trim();
      body.append("client_email", emVal);
      if (pickU) {
        body.append("pick_user_id", String(pickU));
      }
      if (pickL) {
        body.append("pick_lead_id", String(pickL));
      }
      if (kind === "lead") {
        body.append("action", "mankai_cal_quick_lead");
        if (HAS_APPOINTMENT_TYPES) {
          const atEl = document.getElementById(
            "cp-cal-quick-appt-type"
          );
          const atId = atEl && atEl.value ? String(atEl.value).trim() : "";
          if (!atId) {
            showCalToast(
              CFG.STR_SELECT_AN_APPOINTMENT_TYPE,
              "error"
            );
            return;
          }
          body.append("appointment_type_id", atId);
        } else {
          body.append(
            "appointment_subject",
            (document.getElementById(
              "cp-cal-quick-subject"
            ) && document.getElementById(
              "cp-cal-quick-subject"
            ).value || "").trim()
          );
          const durEl = document.getElementById(
            "cp-cal-quick-duration"
          );
          let durRaw = durEl ? parseInt(String(durEl.value || "60"), 10) : 60;
          if (isNaN(durRaw) || durRaw < 15) {
            durRaw = 60;
          }
          if (durRaw > 1440) {
            durRaw = 1440;
          }
          body.append("appointment_duration", String(durRaw));
        }
      } else {
        body.append("action", "mankai_cal_quick_session");
        body.append(
          "session_type",
          document.getElementById("cp-cal-quick-type").value
        );
        var durQs = document.getElementById("cp-cal-quick-duration");
        let durR = durQs ? parseInt(String(durQs.value || "60"), 10) : 60;
        if (isNaN(durR) || durR < 15) {
          durR = 15;
        }
        if (durR > 1440) {
          durR = 1440;
        }
        body.append("session_duration", String(durR));
        const stTit = document.getElementById(
          "cp-cal-quick-session-title"
        );
        const stLoc = document.getElementById(
          "cp-cal-quick-session-location"
        );
        body.append(
          "session_title",
          stTit ? (stTit.value || "").trim() : ""
        );
        body.append(
          "session_location",
          stLoc ? (stLoc.value || "").trim() : ""
        );
        const sendConfirm = document.getElementById(
          "cp-cal-quick-send-booking-confirm"
        );
        body.append(
          "send_booking_confirmation",
          sendConfirm && sendConfirm.checked ? "1" : "0"
        );
      }
      window.MankaiCalQuickWizard.submit({
        url: AJAX,
        body,
        button: qSave,
        redirect(resp) {
          return kind === "lead" ? resp.data.view_client_url || resp.data.edit_url : resp.data.edit_url;
        },
        onConflict: window.MankaiCalQuickWizard.showConflict
      });
    };
  }
  render();
  loadEvents();
  (function() {
    try {
      const qs = new URLSearchParams(window.location.search || "");
      if (/^\d{4}-\d{2}-\d{2}$/.test(qs.get("cp_cal_day") || "")) {
        openDayView(qs.get("cp_cal_day"));
      }
      if (qs.get("cp_cal_quick") === "appointment" && !SESSIONS_ON && typeof openQuickModal === "function") {
        host.later(function() {
          openQuickModal("lead");
          const puid = parseInt(
            String(qs.get("cp_prefill_user_id") || "0"),
            10
          ) || 0;
          if (puid) {
            applyQuickPrefillUser(puid);
          }
          if (window.history && window.history.replaceState) {
            const u = new URL(window.location.href);
            u.searchParams.delete("cp_cal_quick");
            u.searchParams.delete("cp_prefill_user_id");
            const next = u.pathname + (u.search ? u.search : "") + (u.hash || "");
            host.replaceAddress(next);
          }
        }, 120);
      }
    } catch {
    }
  })();
};
window.MankaiCalPageHost?.auto();
