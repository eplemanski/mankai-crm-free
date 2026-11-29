(function() {
  const CC = window.MankaiCalQuickContact = window.MankaiCalQuickContact || {};
  if (CC.cpCalQuickContactLoaded) {
    return;
  }
  CC.cpCalQuickContactLoaded = true;
  let currentMode = "search";
  let suppressDepth = 0;
  let inited = null;
  let people = [];
  let person = null;
  let pickHandler = null;
  function el(id) {
    return document.getElementById(id);
  }
  function picker() {
    return window.MankaiClientPicker || null;
  }
  function pickerRoot() {
    const pane = el("cp-cal-quick-contact-search");
    return pane ? pane.querySelector("[data-cp-client-picker]") : null;
  }
  function pickedUserId() {
    return parseInt(
      String((el("cp-cal-quick-pick-user") || {}).value || "0"),
      10
    ) || 0;
  }
  function pickedLeadId() {
    return parseInt(
      String((el("cp-cal-quick-pick-lead") || {}).value || "0"),
      10
    ) || 0;
  }
  function modalEl() {
    return el("cp-cal-quick-modal");
  }
  function rootEl() {
    return el("cp-cal-quick-contact");
  }
  function switchEl() {
    const modal = modalEl();
    if (modal) {
      return modal.querySelector(".cp-cal-quick-contact-switch");
    }
    const root = rootEl();
    return root ? root.querySelector(".cp-cal-quick-contact-switch") : null;
  }
  function isSuppressed() {
    return suppressDepth > 0;
  }
  function runSuppressed(fn) {
    suppressDepth += 1;
    try {
      fn();
    } finally {
      suppressDepth -= 1;
    }
  }
  function setFieldValue(id, value) {
    const node = el(id);
    if (node) {
      node.value = value === null || value === void 0 ? "" : String(value);
    }
  }
  function tabButtons() {
    const modal = modalEl();
    if (modal) {
      return modal.querySelectorAll(
        ".cp-cal-quick-contact-switch__btn[data-cp-contact-mode]"
      );
    }
    const root = rootEl();
    if (!root) {
      return [];
    }
    return root.querySelectorAll(
      ".cp-cal-quick-contact-switch__btn[data-cp-contact-mode]"
    );
  }
  function syncSwitcherThumb() {
    const sw = switchEl();
    if (!sw) {
      return;
    }
    const thumb = sw.querySelector(".cp-cal-quick-contact-switch__thumb");
    const active = sw.querySelector(
      ".cp-cal-quick-contact-switch__btn.is-active"
    );
    if (!thumb || !active) {
      if (thumb) {
        thumb.style.opacity = "0";
      }
      return;
    }
    const track = sw.getBoundingClientRect();
    const tab = active.getBoundingClientRect();
    thumb.style.opacity = "1";
    thumb.style.width = Math.round(tab.width) + "px";
    thumb.style.height = Math.round(tab.height) + "px";
    thumb.style.transform = "translate3d(" + Math.round(tab.left - track.left) + "px," + Math.round(tab.top - track.top) + "px,0)";
  }
  function updateTabUI(mode) {
    const tabs = tabButtons();
    for (let i = 0; i < tabs.length; i++) {
      const tab = tabs[i];
      const active = tab.getAttribute("data-cp-contact-mode") === mode;
      tab.classList.toggle("is-active", active);
      tab.setAttribute("aria-selected", active ? "true" : "false");
      tab.tabIndex = active ? 0 : -1;
    }
    requestAnimationFrame(syncSwitcherThumb);
  }
  function updatePaneUI(mode) {
    const searchPane = el("cp-cal-quick-contact-search");
    const newPane = el("cp-cal-quick-contact-new");
    const isSearch = mode === "search";
    if (searchPane) {
      searchPane.hidden = !isSearch;
      searchPane.classList.toggle("is-active", isSearch);
      if (searchPane.inert !== void 0) {
        searchPane.inert = !isSearch;
      }
    }
    if (newPane) {
      newPane.hidden = isSearch;
      newPane.classList.toggle("is-active", !isSearch);
      if (newPane.inert !== void 0) {
        newPane.inert = isSearch;
      }
    }
  }
  CC.getMode = function() {
    return currentMode;
  };
  CC.setPeople = function(rows) {
    people = rows && rows.length ? rows : [];
    const root = pickerRoot();
    if (root && picker()) {
      picker().setPeople(root, people);
    }
  };
  CC.setStrings = function(next) {
    const root = pickerRoot();
    if (!next || !root || !picker()) {
      return;
    }
    const words = {};
    ["empty", "noMatch", "more", "clear", "change"].forEach(
      function(key) {
        if (next[key]) {
          words[key] = String(next[key]);
        }
      }
    );
    picker().setStrings(root, words);
  };
  CC.onPick = function(fn) {
    pickHandler = typeof fn === "function" ? fn : null;
  };
  CC.getPerson = function() {
    return person;
  };
  CC.findPerson = function(userId, leadId) {
    const uid = parseInt(String(userId || 0), 10) || 0;
    const lid = parseInt(String(leadId || 0), 10) || 0;
    let i;
    for (i = 0; i < people.length; i++) {
      const row = people[i];
      if (uid && (parseInt(String(row.user_id || 0), 10) || 0) === uid) {
        return row;
      }
      if (lid && (parseInt(String(row.lead_id || 0), 10) || 0) === lid) {
        return row;
      }
    }
    return null;
  };
  CC.findByEmail = function(email) {
    const want = String(email || "").trim().toLowerCase();
    for (let i = 0; want && i < people.length; i++) {
      if (String(people[i].email || "").trim().toLowerCase() === want) {
        return people[i];
      }
    }
    return null;
  };
  CC.useExisting = function(row) {
    CC.setPerson(row);
    CC.onPersonSelected();
  };
  CC.renderPeople = function(filterStr) {
    const root = pickerRoot();
    if (root && picker()) {
      picker().render(root, null === filterStr ? void 0 : filterStr);
    }
  };
  CC.setPerson = function(row) {
    person = row || null;
    const uid = person ? parseInt(String(person.user_id || 0), 10) || 0 : 0;
    const lid = person ? parseInt(String(person.lead_id || 0), 10) || 0 : 0;
    const pu = el("cp-cal-quick-pick-user");
    const pl = el("cp-cal-quick-pick-lead");
    if (pu) {
      pu.value = uid ? String(uid) : "";
    }
    if (pl) {
      pl.value = !uid && lid ? String(lid) : "";
    }
    runSuppressed(function() {
      const parts = person ? String(person.name || "").trim().split(/\s+/) : [];
      setFieldValue(
        "cp-cal-quick-email",
        person ? String(person.email || "").trim() : ""
      );
      setFieldValue("cp-cal-quick-first", parts[0] || "");
      setFieldValue(
        "cp-cal-quick-last",
        parts.length > 1 ? parts.slice(1).join(" ") : ""
      );
    });
    const root = pickerRoot();
    if (root && picker()) {
      if (person) {
        picker().pick(root, person, { silent: true });
      } else {
        picker().clear(root, { silent: true });
      }
    }
    if (pickHandler) {
      pickHandler(person);
    }
  };
  CC.clearPick = function(opts) {
    opts = opts || {};
    person = null;
    const pu = el("cp-cal-quick-pick-user");
    const pl = el("cp-cal-quick-pick-lead");
    if (pu) {
      pu.value = "";
    }
    if (pl) {
      pl.value = "";
    }
    const root = pickerRoot();
    if (root && picker()) {
      picker().pick(root, null, { silent: true });
    }
    if (!opts.skipSync) {
      CC.sync();
    }
  };
  CC.sync = function() {
    if (person && !pickedUserId() && !pickedLeadId()) {
      CC.clearPick({ skipSync: true });
    }
  };
  CC.setMode = function(mode, opts) {
    opts = opts || {};
    mode = mode === "new" ? "new" : "search";
    const prevMode = currentMode;
    currentMode = mode;
    updateTabUI(mode);
    updatePaneUI(mode);
    if (mode === "new") {
      if (!opts.keepPick) {
        runSuppressed(function() {
          CC.clearPick({ skipSync: true });
          setFieldValue("cp-cal-quick-person-filter", "");
        });
        CC.renderPeople("");
      }
    } else if (opts.clearNewFields || prevMode === "new") {
      runSuppressed(function() {
        setFieldValue("cp-cal-quick-email", "");
        setFieldValue("cp-cal-quick-first", "");
        setFieldValue("cp-cal-quick-last", "");
      });
    }
    CC.sync();
    const activeTab = el(
      mode === "new" ? "cp-cal-quick-contact-tab-new" : "cp-cal-quick-contact-tab-search"
    );
    if (activeTab && typeof activeTab.focus === "function") {
      try {
        activeTab.focus({ preventScroll: true });
      } catch {
        activeTab.focus();
      }
    }
  };
  CC.reset = function() {
    CC.setMode("search");
  };
  CC.prepareOpen = function() {
    CC.setPerson(null);
    CC.setMode("search");
  };
  CC.onPersonSelected = function() {
    CC.setMode("search", { keepPick: true });
    CC.sync();
  };
  CC.validateIdentity = function() {
    const pickU = pickedUserId();
    const pickL = pickedLeadId();
    if (pickU || pickL) {
      return true;
    }
    if (currentMode === "new") {
      const emVal = String(
        (el("cp-cal-quick-email") || {}).value || ""
      ).trim();
      return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emVal);
    }
    return false;
  };
  function onTabActivate(btn) {
    if (!btn) {
      return;
    }
    const mode = btn.getAttribute("data-cp-contact-mode");
    if (!mode) {
      return;
    }
    CC.setMode(mode, { clearNewFields: mode === "search" });
  }
  function onTabListKeydown(e) {
    const tabs = tabButtons();
    if (!tabs.length) {
      return;
    }
    let idx = -1;
    for (let i = 0; i < tabs.length; i++) {
      if (tabs[i] === tabs[i].ownerDocument.activeElement) {
        idx = i;
        break;
      }
    }
    if (idx < 0) {
      return;
    }
    let nextIdx = idx;
    if (e.key === "ArrowRight" || e.key === "ArrowDown") {
      nextIdx = (idx + 1) % tabs.length;
    } else if (e.key === "ArrowLeft" || e.key === "ArrowUp") {
      nextIdx = (idx - 1 + tabs.length) % tabs.length;
    } else if (e.key === "Home") {
      nextIdx = 0;
    } else if (e.key === "End") {
      nextIdx = tabs.length - 1;
    } else {
      return;
    }
    e.preventDefault();
    onTabActivate(tabs[nextIdx]);
  }
  function bindNewFieldHandlers() {
    const ids = [
      "cp-cal-quick-email",
      "cp-cal-quick-first",
      "cp-cal-quick-last"
    ];
    for (let i = 0; i < ids.length; i++) {
      (function(fieldId) {
        const node = el(fieldId);
        if (!node || node._cpContactFieldBound) {
          return;
        }
        node._cpContactFieldBound = true;
        node.addEventListener("input", function() {
          if (isSuppressed()) {
            return;
          }
          if (currentMode !== "new") {
            return;
          }
          if (pickedUserId() || pickedLeadId()) {
            CC.clearPick();
          }
        });
      })(ids[i]);
    }
  }
  document.addEventListener("cp-client-picker:pick", function(e) {
    const root = pickerRoot();
    if (!root || e.target !== root) {
      return;
    }
    const row = e.detail ? e.detail.row : null;
    CC.setPerson(row);
    if (!row) {
      CC.sync();
    }
  });
  CC.init = function() {
    const at = switchEl() || rootEl();
    if (inited && inited === at) {
      syncSwitcherThumb();
      return;
    }
    if (!at) {
      return;
    }
    if (!inited) {
      window.addEventListener("resize", syncSwitcherThumb);
    }
    inited = at;
    const tabs = tabButtons();
    for (let i = 0; i < tabs.length; i++) {
      (function(tab) {
        if (tab._cpContactTabBound) {
          return;
        }
        tab._cpContactTabBound = true;
        tab.addEventListener("click", function(e) {
          e.preventDefault();
          e.stopPropagation();
          onTabActivate(tab);
        });
      })(tabs[i]);
    }
    const tablist = switchEl();
    if (tablist && !tablist._cpContactKeyBound) {
      tablist._cpContactKeyBound = true;
      tablist.addEventListener("keydown", onTabListKeydown);
    }
    bindNewFieldHandlers();
    CC.setMode("search");
    CC.renderPeople("");
  };
})();
