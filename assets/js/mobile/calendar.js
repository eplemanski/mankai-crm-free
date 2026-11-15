(function() {
  const page = document.querySelector(".cpm-calendar-page");
  if (!page || page.hasAttribute("data-cpm-cal-ready")) {
    return;
  }
  page.setAttribute("data-cpm-cal-ready", "1");
  const dayModule = document.getElementById("cpm-cal-day-module");
  const moduleBody = document.getElementById("cpm-cal-day-module-body");
  const moduleTitle = document.getElementById("cpm-cal-day-module-title");
  const moduleGh = document.getElementById("cpm-cal-module-gh");
  const text = window.mankaiMobileCalendar.i18n;
  const emptyHtml = window.mankaiMobileCalendar.emptyHtml;
  const isPhoto = window.mankaiMobileCalendar.isPhoto;
  const ajaxUrl = window.mankaiMobileCalendar.ajaxUrl;
  const calNonce = window.mankaiMobileCalendar.calNonce;
  const ghCache = {};
  let moduleOpen = false;
  let openDate = "";
  window.mankaiMobileCal = window.mankaiMobileCal || {};
  window.mankaiMobileCal.dayEventData = window.mankaiMobileCalendar.dayEvents;
  window.mankaiMobileCal.dayLabels = window.mankaiMobileCalendar.dayLabels;
  window.mankaiMobileCal.dateLabels = window.mankaiMobileCalendar.dateLabels;
  function toast(variant, title, message) {
    if (window.mankaiPortalToast) {
      window.mankaiPortalToast.show({ variant, title, message });
    }
  }
  function syncDock() {
    const dock = document.querySelector(".cp-admin-portal-dock");
    const height = dock ? Math.round(dock.getBoundingClientRect().height) : 0;
    if (height > 0) {
      document.body.style.setProperty(
        "--cpm-cal-dock-h",
        height + "px"
      );
    }
  }
  function fitTile(tile) {
    const marks = tile.querySelector(".cpm-cal-grid__marks");
    const more = marks ? marks.querySelector(".cpm-cal-grid__more") : null;
    if (!more || tile.classList.contains("cpm-cal-grid__day--other-month")) {
      return;
    }
    const chips = Array.from(marks.querySelectorAll(".cpm-cal-chip"));
    const total = Number(marks.getAttribute("data-total")) || chips.length;
    chips.forEach(function(chip) {
      chip.hidden = false;
    });
    more.hidden = true;
    if (!chips.length) {
      return;
    }
    const gap = parseFloat(window.getComputedStyle(marks).rowGap) || 0;
    const slots = Math.floor(
      (marks.clientHeight + gap) / (chips[0].offsetHeight + gap)
    );
    if (total <= slots) {
      return;
    }
    const shown = Math.min(chips.length, Math.max(0, slots - 1));
    chips.forEach(function(chip, i) {
      chip.hidden = i >= shown;
    });
    more.textContent = "+" + (total - shown);
    more.hidden = false;
  }
  function fitTiles(root) {
    (root && root.querySelectorAll ? root : page).querySelectorAll(".cpm-cal-grid__day").forEach(fitTile);
  }
  window.mankaiMobileCal.fitTiles = fitTiles;
  function buildDayEvents(date) {
    const events = (window.mankaiMobileCal.dayEventData || {})[date] || [];
    if (events.length === 0) {
      return emptyHtml;
    }
    return '<div class="cpm-dash-row-list cpm-cal-day-module__list" role="list">' + events.join("") + "</div>";
  }
  function selectGridDay(date) {
    page.querySelectorAll(".cpm-cal-grid__day").forEach(function(d) {
      d.classList.toggle(
        "cpm-cal-grid__day--selected",
        d.getAttribute("data-date") === date
      );
    });
  }
  function populateModule(date) {
    if (moduleTitle) {
      moduleTitle.textContent = (window.mankaiMobileCal.dayLabels || {})[date] || (window.mankaiMobileCal.dateLabels || {})[date] || date;
    }
    if (moduleBody) {
      moduleBody.innerHTML = buildDayEvents(date);
    }
    if (moduleGh) {
      moduleGh.setAttribute("data-gh-date", date);
    }
    selectGridDay(date);
  }
  function swipeToClose() {
    const sheets = window.mankaiAdminPortalSheet;
    if (!sheets || !sheets.swipe) {
      return;
    }
    sheets.swipe({
      panel: dayModule.querySelector(".cpm-cal-day-module__panel"),
      header: dayModule.querySelector(".cpm-cal-day-module__header"),
      scrim: dayModule.querySelector(".cpm-cal-day-module__scrim"),
      closer: dayModule.querySelector(".cpm-sheet__close"),
      isOpen() {
        return moduleOpen;
      }
    });
  }
  function openDayModule(date) {
    if (!dayModule || !date) {
      return;
    }
    swipeToClose();
    openDate = date;
    populateModule(date);
    dayModule.hidden = false;
    dayModule.setAttribute("aria-hidden", "false");
    dayModule.getBoundingClientRect();
    dayModule.classList.add("cpm-cal-day-module--visible");
    document.body.classList.add("cpm-cal-day-module-open");
    moduleOpen = true;
  }
  function closeDayModule() {
    if (!dayModule || !moduleOpen) {
      return;
    }
    dayModule.classList.remove("cpm-cal-day-module--visible");
    moduleOpen = false;
    document.body.classList.remove("cpm-cal-day-module-open");
    selectGridDay("");
    window.setTimeout(function() {
      if (!moduleOpen) {
        dayModule.hidden = true;
        dayModule.setAttribute("aria-hidden", "true");
      }
    }, 260);
  }
  function refresh() {
    const months = window.mankaiMobileCal.months;
    if (!months) {
      window.location.reload();
      return Promise.resolve();
    }
    return months.refresh().then(function() {
      if (moduleOpen) {
        populateModule(openDate);
      }
    });
  }
  window.mankaiMobileCal.refresh = refresh;
  function removeBlock(btn) {
    const label = btn.querySelector(".cpm-action__label");
    const idle = label ? label.textContent : "";
    btn.disabled = true;
    if (label) {
      label.textContent = text.deleting;
    }
    const fd = new FormData();
    fd.append("action", "mankai_cal_delete_blocked");
    fd.append("nonce", calNonce);
    fd.append("id", btn.getAttribute("data-cal-block-delete"));
    fetch(ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      if (!resp || !resp.success) {
        throw new Error("refused");
      }
      toast("destructive", text.removedTitle, text.removed);
      return refresh();
    }).catch(function() {
      btn.disabled = false;
      if (label) {
        label.textContent = idle;
      }
      toast("error", text.errorTitle, text.removeFailed);
    });
  }
  function askToRemoveBlock(btn) {
    const dialog = window.mankaiPortalDialog;
    if (!dialog || !dialog.confirm) {
      return;
    }
    dialog.confirm({
      title: btn.getAttribute("data-cp-confirm-title") || "",
      message: btn.getAttribute("data-cp-confirm") || "",
      confirmLabel: btn.getAttribute("data-cp-confirm-ok") || "",
      cancelLabel: text.cancel,
      danger: true
    }).then(function(ok) {
      if (ok) {
        removeBlock(btn);
      }
    });
  }
  function tileIsOpenable(tile) {
    const pane = tile.closest(".cpm-cal-pane");
    const months = window.mankaiMobileCal.months;
    return !!pane && pane.classList.contains("is-current") && !pane.classList.contains("is-pending") && !(months && months.moving());
  }
  page.querySelectorAll("[data-cal-day-close]").forEach(function(el) {
    el.addEventListener("click", closeDayModule);
  });
  document.addEventListener("keydown", function(e) {
    if (e.key === "Escape" && moduleOpen) {
      e.preventDefault();
      closeDayModule();
    }
  });
  page.addEventListener("click", function(e) {
    const target = e.target.closest ? e.target : null;
    const deleteBtn = target ? target.closest("[data-cal-block-delete]") : null;
    if (deleteBtn && page.contains(deleteBtn)) {
      askToRemoveBlock(deleteBtn);
      return;
    }
    const dayEl = target ? target.closest(".cpm-cal-grid__day") : null;
    if (!dayEl || !page.contains(dayEl)) {
      return;
    }
    if (!tileIsOpenable(dayEl)) {
      return;
    }
    const date = dayEl.getAttribute("data-date");
    if (date) {
      openDayModule(date);
    }
  });
  page.addEventListener("keydown", function(e) {
    const tile = e.target.closest ? e.target.closest(".cpm-cal-grid__day") : null;
    if (tile && (e.key === "Enter" || e.key === " ")) {
      e.preventDefault();
      if (!tileIsOpenable(tile)) {
        return;
      }
      openDayModule(tile.getAttribute("data-date"));
    }
  });
  const linkedDay = new URLSearchParams(window.location.search).get("cp_cal_day") || "";
  if (/^\d{4}-\d{2}-\d{2}$/.test(linkedDay)) {
    window.addEventListener("load", function() {
      if (page.querySelector('[data-date="' + linkedDay + '"]')) {
        openDayModule(linkedDay);
      }
    });
  }
  syncDock();
  window.addEventListener("load", syncDock);
  window.addEventListener("resize", syncDock);
  const dockEl = document.querySelector(".cp-admin-portal-dock");
  if (dockEl && window.ResizeObserver) {
    new window.ResizeObserver(syncDock).observe(dockEl);
  }
  fitTiles();
  const viewport = page.querySelector(".cpm-cal-viewport");
  if (viewport && window.ResizeObserver) {
    new window.ResizeObserver(fitTiles).observe(viewport);
  }
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(fitTiles);
  }
  if (isPhoto) {
    const ghLabels = window.mankaiMobileCalendar.ghLabels;
    const ghIcons = window.mankaiMobileCalendar.ghIcons;
    const ghRows = [
      ["sunrise", ""],
      ["sunset", ""],
      ["golden_hour_morning", "warm"],
      ["golden_hour_evening", "warm"],
      ["blue_hour_morning", "cool"],
      ["blue_hour_evening", "cool"]
    ];
    const ghEl = function(tag, className, content) {
      const node = document.createElement(tag);
      node.className = className;
      if (void 0 !== content) {
        node.textContent = content;
      }
      return node;
    };
    const ghError = function(content) {
      const node = ghEl("p", "cpm-form-msg", content);
      node.setAttribute("role", "alert");
      return node;
    };
    const showGhNode = function(body, node) {
      body.textContent = "";
      body.appendChild(node);
    };
    const renderGhSheet = function(body, data) {
      const g = data.golden || {};
      const sheet = ghEl("div", "cpm-gh-sheet");
      sheet.appendChild(
        ghEl(
          "p",
          "cpm-gh-sheet__date",
          data.date_label || data.date || ""
        )
      );
      if (data.location_label) {
        sheet.appendChild(
          ghEl("p", "cpm-gh-sheet__loc", data.location_label)
        );
      }
      const grid = ghEl("div", "cpm-gh-sheet__grid");
      ghRows.forEach(function(row) {
        if (!g[row[0]]) {
          return;
        }
        const item = ghEl(
          "div",
          "cpm-gh-sheet__item" + (row[1] ? " cpm-gh-sheet__item--" + row[1] : "")
        );
        const icon = ghEl("span", "cpm-gh-sheet__icon");
        icon.innerHTML = ghIcons[row[0]] || "";
        item.appendChild(icon);
        item.appendChild(
          ghEl("span", "cpm-gh-sheet__label", ghLabels[row[0]])
        );
        item.appendChild(
          ghEl("span", "cpm-gh-sheet__val", String(g[row[0]]))
        );
        grid.appendChild(item);
      });
      sheet.appendChild(grid);
      showGhNode(body, sheet);
    };
    document.addEventListener(
      "click",
      function(e) {
        const btn = e.target.closest ? e.target.closest(".cpm-cal-day-module__gh") : null;
        if (!btn) {
          return;
        }
        const date = btn.getAttribute("data-gh-date");
        const body = document.getElementById(
          "cpm-sheet-golden-hour-body"
        );
        if (!date || !body) {
          return;
        }
        if (ghCache[date]) {
          renderGhSheet(body, ghCache[date]);
          return;
        }
        showGhNode(body, ghEl("p", "cpm-form-intro", text.loading));
        const fd = new FormData();
        fd.append("action", "mankai_cal_golden_hour");
        fd.append("nonce", calNonce);
        fd.append("date", date);
        fetch(ajaxUrl, {
          method: "POST",
          body: fd,
          credentials: "same-origin"
        }).then(function(r) {
          return r.json();
        }).then(function(resp) {
          if (resp && resp.success && resp.data && resp.data.ok) {
            ghCache[date] = resp.data;
            renderGhSheet(body, resp.data);
            return;
          }
          const msg = resp && resp.data && resp.data.message ? resp.data.message : text.notAvailable;
          showGhNode(body, ghError(msg));
        }).catch(function() {
          showGhNode(body, ghError(text.loadFailed));
        });
      },
      true
    );
  }
})();
