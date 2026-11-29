if (!window.mankaiQuickSessionHubBooted) {
  window.mankaiQuickSessionHubBooted = true;
  (function() {
    const W = window.MankaiCalQuickWizard;
    const AJAX = window.mankaiQuickSessionHub.ajaxUrl;
    const NONCE = window.mankaiQuickSessionHub.nonce;
    const TODAY_YMD = window.mankaiQuickSessionHub.todayYmd;
    const sessionTypes = window.mankaiQuickSessionHub.sessionTypes;
    const QUICK_PERSONS = window.mankaiQuickSessionHub.quickPersons;
    const STR_QUICK_PERSON_EMPTY = window.mankaiQuickSessionHub.i18n.personEmpty;
    const STR_QUICK_PERSON_NO_MATCH = window.mankaiQuickSessionHub.i18n.personNoMatch;
    const STR_QUICK_PERSON_MORE = window.mankaiQuickSessionHub.i18n.personMore;
    const STR_QUICK_PERSON_CLEAR = window.mankaiQuickSessionHub.i18n.personClear;
    const QS_TITLE = window.mankaiQuickSessionHub.i18n.title;
    const STR_CUSTOM_SESSION = window.mankaiQuickSessionHub.i18n.customSession;
    const STR_CUSTOM_SESSION_HINT = window.mankaiQuickSessionHub.i18n.customSessionHint;
    const STR_TITLE_SEPARATOR = window.mankaiQuickSessionHub.i18n.titleSeparator;
    const CUSTOM_SESSION_TYPE_KEY = "custom";
    window.mankaiQsStrSelectType = window.mankaiQuickSessionHub.i18n.qsSelectType;
    window.mankaiQsStrNoSlots = window.mankaiQuickSessionHub.i18n.qsNoSlots;
    window.mankaiQsStrPickTime = window.mankaiQuickSessionHub.i18n.qsPickTime;
    window.mankaiQsStrPickSlot = window.mankaiQuickSessionHub.i18n.qsPickSlot;
    window.mankaiQsStrLoadFailed = window.mankaiQuickSessionHub.i18n.qsLoadFailed;
    window.mankaiQsStrPrevMonth = window.mankaiQuickSessionHub.i18n.qsPrevMonth;
    window.mankaiQsStrNextMonth = window.mankaiQuickSessionHub.i18n.qsNextMonth;
    function clearQuickPersonPick() {
      if (window.MankaiCalQuickContact && window.MankaiCalQuickContact.clearPick) {
        window.MankaiCalQuickContact.clearPick();
        return;
      }
      const pu = document.getElementById("cp-cal-quick-pick-user");
      const pl = document.getElementById("cp-cal-quick-pick-lead");
      if (pu) pu.value = "";
      if (pl) pl.value = "";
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
      const emVal = (document.getElementById("cp-cal-quick-email") && document.getElementById("cp-cal-quick-email").value || "").trim();
      return !!(pickU || pickL || emVal && emVal.indexOf("@") !== -1);
    }
    function renderQuickPersonList(filterStr) {
      if (window.MankaiCalQuickContact && window.MankaiCalQuickContact.renderPeople) {
        window.MankaiCalQuickContact.renderPeople(filterStr || "");
      }
    }
    function applyQuickPrefillUser(uid) {
      if (!window.MankaiCalQuickContact || !window.MankaiCalQuickContact.findPerson)
        return;
      applyQuickPrefillPerson(
        window.MankaiCalQuickContact.findPerson(uid, 0)
      );
    }
    function applyQuickPrefillLead(lid) {
      if (!window.MankaiCalQuickContact || !window.MankaiCalQuickContact.findPerson)
        return;
      applyQuickPrefillPerson(
        window.MankaiCalQuickContact.findPerson(0, lid)
      );
    }
    function getQuickPersonDisplayName() {
      const picked = window.MankaiCalQuickContact && window.MankaiCalQuickContact.getPerson ? window.MankaiCalQuickContact.getPerson() : null;
      if (picked) return String(picked.name || "").trim();
      const fn = (document.getElementById("cp-cal-quick-first") && document.getElementById("cp-cal-quick-first").value || "").trim();
      const ln = (document.getElementById("cp-cal-quick-last") && document.getElementById("cp-cal-quick-last").value || "").trim();
      return (fn + " " + ln).trim();
    }
    function getQuickSessionTypeLabel(typeKey) {
      typeKey = String(typeKey || "");
      if (!typeKey || typeKey === CUSTOM_SESSION_TYPE_KEY) return "";
      for (let i = 0; i < sessionTypes.length; i++) {
        if (String(sessionTypes[i].key || "") === typeKey) {
          return String(sessionTypes[i].label || typeKey);
        }
      }
      return typeKey;
    }
    let sessionTitleTouched = false;
    function buildQuickSessionTitleSuggestion() {
      const person = getQuickPersonDisplayName();
      const hidden = document.getElementById("cp-cal-quick-type");
      const typeKey = hidden ? String(hidden.value || "") : "";
      if (typeKey === CUSTOM_SESSION_TYPE_KEY) {
        return person || "";
      }
      const typeLab = getQuickSessionTypeLabel(typeKey);
      if (typeLab && person)
        return typeLab + STR_TITLE_SEPARATOR + person;
      if (typeLab) return typeLab;
      return person;
    }
    function syncQuickSessionTitleFromSelection(force) {
      if (sessionTitleTouched && !force) return;
      const titleEl = document.getElementById(
        "cp-cal-quick-session-title"
      );
      if (!titleEl) return;
      titleEl.value = buildQuickSessionTitleSuggestion();
    }
    function appendQuickTypeOption(list, key, label, hint, selectedKey, extraClass) {
      const lbl = document.createElement("label");
      lbl.className = "cp-cal-quick-type-opt" + (extraClass ? " " + extraClass : "");
      const inp = document.createElement("input");
      inp.type = "radio";
      inp.className = "cp-cal-quick-type-opt__input";
      inp.name = "cp_cal_quick_session_type";
      inp.value = key;
      if (selectedKey === key) inp.checked = true;
      const body = document.createElement("span");
      body.className = "cp-cal-quick-type-opt__body";
      const title = document.createElement("span");
      title.className = "cp-cal-quick-type-opt__title";
      title.textContent = label;
      const hintEl = document.createElement("span");
      hintEl.className = "cp-cal-quick-type-opt__hint";
      hintEl.textContent = hint;
      body.appendChild(title);
      body.appendChild(hintEl);
      lbl.appendChild(inp);
      lbl.appendChild(body);
      list.appendChild(lbl);
    }
    function applyQuickPrefillPerson(row) {
      if (!row || !window.MankaiCalQuickContact || !window.MankaiCalQuickContact.setPerson)
        return;
      window.MankaiCalQuickContact.setPerson(row);
      window.MankaiCalQuickContact.onPersonSelected();
      syncQuickSessionTitleFromSelection();
    }
    function renderQuickTypePicker(selectedKey) {
      const list = document.getElementById("cp-cal-quick-type-list");
      const hidden = document.getElementById("cp-cal-quick-type");
      if (!list || !hidden) return;
      const none = document.getElementById("cp-cal-quick-type-none");
      selectedKey = String(selectedKey || hidden.value || "");
      list.innerHTML = "";
      if (none) none.hidden = true;
      if (!sessionTypes || !sessionTypes.length) {
        appendQuickTypeOption(
          list,
          CUSTOM_SESSION_TYPE_KEY,
          STR_CUSTOM_SESSION,
          STR_CUSTOM_SESSION_HINT,
          CUSTOM_SESSION_TYPE_KEY,
          "cp-cal-quick-type-opt--custom"
        );
        hidden.value = CUSTOM_SESSION_TYPE_KEY;
        return;
      }
      let found = "";
      for (let i = 0; i < sessionTypes.length; i++) {
        const st = sessionTypes[i];
        const key = String(st.key || "");
        if (!key) continue;
        const dur = parseInt(String(st.default_duration || 60), 10) || 60;
        if (selectedKey === key) found = key;
        appendQuickTypeOption(
          list,
          key,
          String(st.label || key),
          st.duration_label || dur + " min",
          selectedKey,
          ""
        );
      }
      appendQuickTypeOption(
        list,
        CUSTOM_SESSION_TYPE_KEY,
        STR_CUSTOM_SESSION,
        STR_CUSTOM_SESSION_HINT,
        selectedKey,
        "cp-cal-quick-type-opt--custom"
      );
      if (selectedKey === CUSTOM_SESSION_TYPE_KEY)
        found = CUSTOM_SESSION_TYPE_KEY;
      hidden.value = found;
      if (!list._cpTypeBound) {
        list._cpTypeBound = true;
        list.addEventListener("change", function(ev) {
          const hit = ev.target;
          if (!hit || !hit.classList || !hit.classList.contains(
            "cp-cal-quick-type-opt__input"
          ))
            return;
          const hid = document.getElementById("cp-cal-quick-type");
          if (!hid) return;
          hid.value = String(hit.value || "");
          syncQuickSessionDurationFromType();
          syncQuickSessionTitleFromSelection();
          const mount = document.getElementById(
            "cp-cal-quick-schedule-mount"
          );
          if (mount && mount._cpQsRefresh) mount._cpQsRefresh();
        });
      }
    }
    function syncQuickSessionDurationFromType() {
      const hidden = document.getElementById("cp-cal-quick-type");
      if (!hidden) return;
      const k = hidden.value;
      if (!k || k === CUSTOM_SESSION_TYPE_KEY) {
        setQuickDurationMinutes(60);
        return;
      }
      for (let i = 0; i < sessionTypes.length; i++) {
        if (String(sessionTypes[i].key || "") === k) {
          const d = parseInt(
            String(sessionTypes[i].default_duration || 60),
            10
          ) || 60;
          setQuickDurationMinutes(d);
          break;
        }
      }
    }
    function readQuickDurationInt(el, fb) {
      if (!el) return fb;
      const n = parseInt(String(el.value || ""), 10);
      return isNaN(n) ? fb : n;
    }
    function clampQuickDuration(n, lo, hi) {
      return Math.max(lo, Math.min(hi, n));
    }
    function setQuickDurationMinutes(total) {
      total = parseInt(String(total || 60), 10);
      if (isNaN(total) || total < 0) total = 60;
      if (total > 1440) total = 1440;
      const hEl = document.getElementById(
        "cp-cal-quick-duration-hours"
      );
      const mEl = document.getElementById("cp-cal-quick-duration-mins");
      const hidden = document.getElementById("cp-cal-quick-duration");
      let h = Math.floor(total / 60);
      let m = total % 60;
      if (h > 24) {
        h = 24;
        m = 0;
      }
      if (hEl) hEl.value = String(h);
      if (mEl) mEl.value = (m < 10 ? "0" : "") + String(m);
      if (hidden) hidden.value = String(h * 60 + m);
    }
    function writeQuickDurationFromFields() {
      const hEl = document.getElementById(
        "cp-cal-quick-duration-hours"
      );
      const mEl = document.getElementById("cp-cal-quick-duration-mins");
      const hidden = document.getElementById("cp-cal-quick-duration");
      if (!hEl || !mEl || !hidden) return;
      const h = clampQuickDuration(
        readQuickDurationInt(hEl, 0),
        0,
        24
      );
      const m = clampQuickDuration(
        readQuickDurationInt(mEl, 0),
        0,
        59
      );
      hEl.value = String(h);
      mEl.value = (m < 10 ? "0" : "") + String(m);
      let total = h * 60 + m;
      if (total > 0 && total < 15) total = 15;
      hidden.value = String(total);
      hidden.dispatchEvent(new Event("change", { bubbles: true }));
    }
    function initQuickDurationWidget() {
      const root = document.querySelector(
        "[data-cp-cal-quick-duration]"
      );
      const hEl = document.getElementById(
        "cp-cal-quick-duration-hours"
      );
      const mEl = document.getElementById("cp-cal-quick-duration-mins");
      if (!root || !hEl || !mEl || root._cpQuickDurBound) return;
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
          if (btn.getAttribute("data-step") === "hours")
            bumpHours(
              parseInt(btn.getAttribute("data-dir"), 10) || 0
            );
          else
            bumpMins(
              parseInt(btn.getAttribute("data-dir"), 10) || 0
            );
        }
        function stop() {
          if (hold) {
            clearInterval(hold);
            hold = null;
          }
        }
        btn.addEventListener("pointerdown", function(e) {
          if (e.pointerType === "mouse" && e.button !== 0) return;
          e.preventDefault();
          run();
          hold = setInterval(run, 140);
        });
        btn.addEventListener("pointerup", stop);
        btn.addEventListener("pointerleave", stop);
        btn.addEventListener("pointercancel", stop);
      });
    }
    let quickStep = 1;
    const quickStepMax = 4;
    function mountQuickSchedule() {
      const mount = document.getElementById(
        "cp-cal-quick-schedule-mount"
      );
      if (!mount || !window.MankaiCalQuickSchedule || !window.MankaiCalQuickSchedule.mount) {
        return;
      }
      if (window.MankaiCalQuickSchedule.destroy)
        window.MankaiCalQuickSchedule.destroy(mount);
      mount.innerHTML = "";
      window.MankaiCalQuickSchedule.mount(mount, {
        ajaxUrl: AJAX,
        nonce: NONCE,
        variant: "wizard",
        hiddenDateId: "cp-cal-quick-date",
        hiddenTimeId: "cp-cal-quick-time",
        sessionDurationInputId: "cp-cal-quick-duration",
        getMode() {
          return "session";
        },
        getSessionType() {
          const el = document.getElementById("cp-cal-quick-type");
          const val = el && el.value ? String(el.value) : "";
          return val === CUSTOM_SESSION_TYPE_KEY ? "" : val;
        },
        getAppointmentTypeId() {
          return "";
        },
        getLegacyDuration() {
          const el = document.getElementById(
            "cp-cal-quick-duration"
          );
          const n = el ? parseInt(String(el.value || "60"), 10) : 60;
          return isNaN(n) ? 60 : n;
        },
        getPickLeadId() {
          const el = document.getElementById(
            "cp-cal-quick-pick-lead"
          );
          return el && el.value ? String(el.value) : "0";
        },
        onSlotChange() {
        }
      });
      if (mount._cpQsPickToday) mount._cpQsPickToday();
    }
    function resetQuickModalBodyScroll() {
      const bodyEl = document.getElementById("cp-cal-quick-body");
      if (bodyEl) bodyEl.scrollTop = 0;
    }
    function setQuickStep(step) {
      quickStep = step;
      const btnN = document.getElementById("cp-cal-quick-next");
      const btnB = document.getElementById("cp-cal-quick-back");
      const btnS = document.getElementById("cp-cal-quick-save");
      for (let i = 1; i <= quickStepMax; i++) {
        const pane = document.getElementById(
          "cp-cal-quick-step-" + i
        );
        if (pane)
          pane.classList.toggle(
            "cp-cal-quick-step--hidden",
            i !== step
          );
      }
      if (btnN)
        btnN.style.display = step < quickStepMax ? "inline-flex" : "none";
      if (btnB) btnB.style.display = step > 1 ? "inline-flex" : "none";
      if (btnS)
        btnS.style.display = step === quickStepMax ? "inline-flex" : "none";
      W.syncStepper(step);
      W.clearErrors();
      resetQuickModalBodyScroll();
      if (step === 3) syncQuickSessionTitleFromSelection();
      if (step === quickStepMax) mountQuickSchedule();
    }
    function openQuickSessionModal() {
      const m = document.getElementById("cp-cal-quick-modal");
      const k = document.getElementById("cp-cal-quick-kind");
      if (!m || !k) return;
      const title = document.getElementById("cp-cal-quick-title");
      const mount = document.getElementById(
        "cp-cal-quick-schedule-mount"
      );
      if (mount && window.MankaiCalQuickSchedule && window.MankaiCalQuickSchedule.destroy) {
        window.MankaiCalQuickSchedule.destroy(mount);
        mount.innerHTML = "";
      }
      k.value = "session";
      if (title) title.textContent = QS_TITLE;
      if (window.MankaiCalQuickContact && window.MankaiCalQuickContact.prepareOpen) {
        window.MankaiCalQuickContact.prepareOpen();
      } else {
        const em = document.getElementById("cp-cal-quick-email");
        if (em) em.value = "";
        clearQuickPersonPick();
        const qf = document.getElementById("cp-cal-quick-first");
        const ql = document.getElementById("cp-cal-quick-last");
        if (qf) qf.value = "";
        if (ql) ql.value = "";
        syncQuickContactPanel();
      }
      const hD = document.getElementById("cp-cal-quick-date");
      const hT = document.getElementById("cp-cal-quick-time");
      if (hD) hD.value = TODAY_YMD;
      if (hT) hT.value = "";
      renderQuickPersonList("");
      setQuickDurationMinutes(60);
      const qtitle = document.getElementById(
        "cp-cal-quick-session-title"
      );
      const qloc = document.getElementById(
        "cp-cal-quick-session-location"
      );
      sessionTitleTouched = false;
      if (qtitle) qtitle.value = "";
      if (qloc) qloc.value = "";
      const qTypeHidden = document.getElementById("cp-cal-quick-type");
      if (qTypeHidden) qTypeHidden.value = "";
      renderQuickTypePicker("");
      setQuickStep(1);
      m.style.display = "flex";
      m.setAttribute("aria-hidden", "false");
      if (window.MankaiCalQuickContact && window.MankaiCalQuickContact.init) {
        window.MankaiCalQuickContact.init();
      }
      initQuickDurationWidget();
    }
    function closeQuickModal() {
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
    }
    if (window.MankaiCalQuickContact) {
      if (window.MankaiCalQuickContact.setPeople)
        window.MankaiCalQuickContact.setPeople(QUICK_PERSONS);
      if (window.MankaiCalQuickContact.setStrings)
        window.MankaiCalQuickContact.setStrings({
          empty: STR_QUICK_PERSON_EMPTY,
          noMatch: STR_QUICK_PERSON_NO_MATCH,
          more: STR_QUICK_PERSON_MORE,
          clear: STR_QUICK_PERSON_CLEAR,
          change: window.mankaiQuickSessionHub.i18n.personChange
        });
      if (window.MankaiCalQuickContact.onPick)
        window.MankaiCalQuickContact.onPick(function() {
          syncQuickSessionTitleFromSelection();
        });
      if (window.MankaiCalQuickContact.init)
        window.MankaiCalQuickContact.init();
    }
    initQuickDurationWidget();
    const qSessionTitle = document.getElementById(
      "cp-cal-quick-session-title"
    );
    if (qSessionTitle) {
      qSessionTitle.addEventListener("input", function() {
        sessionTitleTouched = true;
      });
    }
    const qmQuick = document.getElementById("cp-cal-quick-modal");
    if (qmQuick) {
      qmQuick.addEventListener("change", function(ev) {
        const id = ev.target && ev.target.id;
        if (id === "cp-cal-quick-duration") {
          const mount = document.getElementById(
            "cp-cal-quick-schedule-mount"
          );
          if (mount && mount._cpQsRefresh) mount._cpQsRefresh();
        }
      });
    }
    renderQuickTypePicker("");
    const qCancel = document.getElementById("cp-cal-quick-cancel");
    if (qCancel) qCancel.addEventListener("click", closeQuickModal);
    function showIdentityError() {
      const isNew = window.MankaiCalQuickContact && window.MankaiCalQuickContact.getMode && window.MankaiCalQuickContact.getMode() === "new";
      const i18n = window.mankaiQuickSessionHub.i18n;
      W.setError(
        isNew ? "email" : "person",
        isNew ? i18n.validEmail : i18n.pickPerson
      );
      const field = document.getElementById(
        isNew ? "cp-cal-quick-email" : "cp-cal-quick-person-filter"
      );
      if (field) field.focus();
    }
    const qNext = document.getElementById("cp-cal-quick-next");
    if (qNext)
      qNext.addEventListener("click", function() {
        W.clearErrors();
        if (quickStep === 1) {
          if (!quickIdentityValid()) {
            showIdentityError();
            return;
          }
          setQuickStep(2);
          return;
        }
        if (quickStep === 2) {
          const typeEl = document.getElementById("cp-cal-quick-type");
          if (!typeEl || !String(typeEl.value || "").trim()) {
            W.setError(
              "type",
              window.mankaiQuickSessionHub.i18n.pickType
            );
            return;
          }
          syncQuickSessionDurationFromType();
          setQuickStep(3);
          return;
        }
        if (quickStep === 3) {
          setQuickStep(4);
        }
      });
    const qBack = document.getElementById("cp-cal-quick-back");
    if (qBack)
      qBack.addEventListener("click", function() {
        if (quickStep > 1) setQuickStep(quickStep - 1);
      });
    function quickSessionBody() {
      const val = function(id) {
        const node = document.getElementById(id);
        return node && node.value ? String(node.value).trim() : "";
      };
      const typeRaw = val("cp-cal-quick-type");
      let dur = parseInt(val("cp-cal-quick-duration") || "60", 10);
      if (isNaN(dur) || dur < 15) dur = 15;
      if (dur > 1440) dur = 1440;
      const pickU = parseInt(val("cp-cal-quick-pick-user") || "0", 10) || 0;
      const pickL = parseInt(val("cp-cal-quick-pick-lead") || "0", 10) || 0;
      const sendConfirm = document.getElementById(
        "cp-cal-quick-send-booking-confirm"
      );
      const body = new FormData();
      body.append("action", "mankai_cal_quick_session");
      body.append("nonce", NONCE);
      body.append("date", val("cp-cal-quick-date"));
      body.append("time", val("cp-cal-quick-time"));
      body.append("client_first_name", val("cp-cal-quick-first"));
      body.append("client_last_name", val("cp-cal-quick-last"));
      body.append("client_email", val("cp-cal-quick-email"));
      if (pickU) body.append("pick_user_id", String(pickU));
      if (pickL) body.append("pick_lead_id", String(pickL));
      body.append(
        "session_type",
        typeRaw === CUSTOM_SESSION_TYPE_KEY ? "" : typeRaw
      );
      body.append("session_duration", String(dur));
      body.append("session_title", val("cp-cal-quick-session-title"));
      body.append(
        "session_location",
        val("cp-cal-quick-session-location")
      );
      body.append(
        "send_booking_confirmation",
        sendConfirm && sendConfirm.checked ? "1" : "0"
      );
      return body;
    }
    const qSave = document.getElementById("cp-cal-quick-save");
    if (qSave)
      qSave.onclick = function() {
        if (quickStep !== quickStepMax) {
          setQuickStep(quickStepMax);
          return;
        }
        if (!quickIdentityValid()) {
          setQuickStep(1);
          showIdentityError();
          return;
        }
        const tmVal = String(
          (document.getElementById("cp-cal-quick-time") || {}).value || ""
        ).trim();
        if (!tmVal || !/^\d{1,2}:\d{2}$/.test(tmVal)) {
          W.setError(
            "slot",
            window.mankaiQsStrPickSlot || window.mankaiQuickSessionHub.i18n.pickSlot
          );
          return;
        }
        W.submit({
          url: AJAX,
          body: quickSessionBody(),
          button: qSave,
          redirect(resp) {
            return resp.data.edit_url;
          },
          onConflict: W.showConflict
        });
      };
    function closeOverlaysBeforeQuickSession() {
      const sheet = document.getElementById("cp-ap-action-sheet");
      if (sheet && !sheet.hasAttribute("hidden")) {
        sheet.classList.remove("is-open");
        sheet.setAttribute("hidden", "");
        sheet.setAttribute("aria-hidden", "true");
        document.querySelectorAll(
          ".cp-ap-action-sheet__open, .cp-ws-action-sheet__open"
        ).forEach(function(b) {
          b.setAttribute("aria-expanded", "false");
        });
        document.body.style.overflow = "";
      }
      const side = document.getElementById("cp-sv-side-panel");
      if (side && side.classList.contains("is-open")) {
        side.classList.remove("is-open");
        side.setAttribute("aria-hidden", "true");
        const bd = document.getElementById(
          "cp-sv-side-panel-backdrop"
        );
        if (bd) {
          bd.classList.remove("is-visible");
          bd.hidden = true;
        }
        document.body.style.overflow = "";
      }
      const panel = document.querySelector("[data-ap-new-menu-panel]");
      if (panel) panel.hidden = true;
      const tog = document.querySelector("[data-ap-new-menu-toggle]");
      if (tog) tog.setAttribute("aria-expanded", "false");
    }
    document.addEventListener("click", function(e) {
      const t = e.target.closest ? e.target.closest("[data-cp-open-quick-session]") : null;
      if (!t || !document.querySelector(".cp-cal-quick-modal--sessions-hub"))
        return;
      e.preventDefault();
      closeOverlaysBeforeQuickSession();
      openQuickSessionModal();
      const puid = parseInt(
        String(t.getAttribute("data-cp-user-id") || "0"),
        10
      ) || 0;
      const plid = parseInt(
        String(t.getAttribute("data-cp-lead-id") || "0"),
        10
      ) || 0;
      if (puid) applyQuickPrefillUser(puid);
      else if (plid) applyQuickPrefillLead(plid);
    });
    try {
      const qs = new URLSearchParams(window.location.search || "");
      if (qs.get("cp_quick_session") === "1" || qs.get("cp_add_session") === "1") {
        window.setTimeout(function() {
          openQuickSessionModal();
          const puid = parseInt(
            String(qs.get("cp_user_id") || "0"),
            10
          ) || 0;
          const plid = parseInt(
            String(qs.get("cp_lead_id") || "0"),
            10
          ) || 0;
          if (puid) applyQuickPrefillUser(puid);
          else if (plid) applyQuickPrefillLead(plid);
          if (window.history && window.history.replaceState) {
            const u = new URL(window.location.href);
            u.searchParams.delete("cp_quick_session");
            u.searchParams.delete("cp_add_session");
            u.searchParams.delete("cp_user_id");
            u.searchParams.delete("cp_lead_id");
            const next = u.pathname + (u.search ? u.search : "") + (u.hash || "");
            window.history.replaceState({}, "", next);
          }
        }, 120);
      }
    } catch {
    }
  })();
}
