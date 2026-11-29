(function() {
  "use strict";
  const cfg = window.mankaiClientPrivacy || {};
  const i18n = cfg.i18n || {};
  let foot = null;
  let bodyEl = null;
  if (!cfg.ajaxUrl || window.mankaiClientPrivacyReady) {
    return;
  }
  window.mankaiClientPrivacyReady = true;
  const ICON = {
    chevron: '<svg class="cp-bar-icon cp-more-menu__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>',
    export: '<svg class="cp-bar-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>',
    erase: '<svg class="cp-bar-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 011-1h4a1 1 0 011 1v2"/></svg>'
  };
  let person = null;
  let ready = null;
  let busy = false;
  function esc(str) {
    return String(void 0 === str || null === str ? "" : str).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
  }
  function fmt(text, first, second) {
    return String(text).replace("%1$s", () => first).replace("%2$s", () => second).replace("%s", () => first);
  }
  function post(action, fields) {
    const fd = new window.FormData();
    fd.append("action", action);
    fd.append("nonce", cfg.nonce || "");
    Object.keys(fields || {}).forEach(function(key) {
      fd.append(key, fields[key]);
    });
    return window.fetch(cfg.ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(res) {
      return res.json();
    });
  }
  function messageOf(res) {
    const data = res && res.data;
    if (data && typeof data === "object" && data.message) {
      return String(data.message);
    }
    return typeof data === "string" && data ? data : i18n.failed;
  }
  function toast(message) {
    if (window.mankaiPortalToast) {
      window.mankaiPortalToast.show({ variant: "success", message });
    }
  }
  function fail(message) {
    return window.mankaiPortalDialog.alert({
      title: "",
      message: message || i18n.failed,
      variant: "error",
      okLabel: i18n.close
    });
  }
  function isOpen(who) {
    return !!person && person.kind === who.kind && person.id === who.id;
  }
  function menuHtml(can) {
    let items = "";
    if (can.export) {
      items += '<button type="button" class="cp-more-menu__item" data-cp-pv-item="export">' + ICON.export + "<span>" + esc(i18n.exportItem) + "</span></button>";
    }
    if (can.export && can.erase) {
      items += '<div class="cp-more-menu__sep" role="separator"></div>';
    }
    if (can.erase) {
      items += '<button type="button" class="cp-more-menu__item cp-more-menu__item--danger" data-cp-pv-item="erase">' + ICON.erase + "<span>" + esc(i18n.eraseItem) + "</span></button>";
    }
    return '<summary class="crm-btn crm-btn--secondary cp-more-menu__toggle"><span>' + esc(i18n.actions) + "</span>" + ICON.chevron + '</summary><div class="cp-more-menu__panel">' + items + "</div>";
  }
  function mountMenu(can) {
    const old = foot.querySelector(".cp-more-menu");
    if (old) {
      old.remove();
    }
    const edit = foot.querySelector("#cp-cl-open-edit");
    if (!edit || !can.export && !can.erase) {
      return;
    }
    let right = foot.querySelector(".cp-cl-pane__foot-right");
    if (!right) {
      right = document.createElement("div");
      right.className = "cp-cl-pane__foot-right";
      edit.parentNode.insertBefore(right, edit);
      right.appendChild(edit);
    }
    const menu = document.createElement("details");
    menu.className = "cp-more-menu cp-more-menu--up";
    menu.setAttribute("data-cp-more-menu", "");
    menu.innerHTML = menuHtml(can);
    right.insertBefore(menu, edit);
  }
  function rowHtml(type, status, can) {
    const name = "export" === type ? i18n.exportName : i18n.eraseName;
    const label = status.next_label;
    const button = label && can[type] ? '<button type="button" class="cp-cl-status-go' + ("erase" === status.next ? " is-danger" : "") + '" data-cp-pv-act="' + esc(status.next) + '" data-cp-pv-type="' + type + '">' + esc(label) + "</button>" : "";
    return '<div class="cp-cl-link cp-cl-link--action" data-cp-pv-row="' + type + '"><div class="cp-cl-link__text"><strong>' + esc(name) + "</strong><span data-cp-pv-line>" + esc(status.line) + "</span></div>" + button + "</div>";
  }
  function sectionHtml(data) {
    return "<h3>" + esc(i18n.section) + '</h3><div class="cp-cl-box">' + rowHtml("export", data.status.export, data.can) + rowHtml("erase", data.status.erase, data.can) + '</div><p class="cp-cl-tools"><a class="cp-cl-tools__link" href="' + esc(data.tools.export) + '" target="_blank" rel="noopener noreferrer">' + esc(i18n.toolsLink) + "</a></p>";
  }
  function sectionEl() {
    let section = bodyEl.querySelector(".cp-cl-sec--privacy");
    if (!section) {
      section = document.createElement("section");
      section.className = "cp-cl-sec cp-cl-sec--privacy";
      bodyEl.appendChild(section);
    }
    return section;
  }
  function drawSection(inner) {
    sectionEl().innerHTML = inner;
  }
  function setLine(type, text) {
    const line = bodyEl.querySelector(
      '[data-cp-pv-row="' + type + '"] [data-cp-pv-line]'
    );
    if (line) {
      line.textContent = text;
    }
  }
  function setButtons(disabled) {
    bodyEl.querySelectorAll(".cp-cl-sec--privacy [data-cp-pv-act]").forEach(function(btn) {
      btn.disabled = disabled;
    });
  }
  function apply(data) {
    ready = Promise.resolve(data);
    drawSection(sectionHtml(data));
    mountMenu(data.can);
  }
  function load(who) {
    ready = post("mankai_privacy_client_status", who).then(function(res) {
      if (!isOpen(who)) {
        return null;
      }
      if (!res.success || !res.data.privacy) {
        mountMenu({});
        drawSection(
          "<h3>" + esc(i18n.section) + '</h3><p class="cp-cl-empty">' + esc(
            res.success ? res.data.message || i18n.unavailable : messageOf(res)
          ) + "</p>"
        );
        return null;
      }
      apply(res.data.privacy);
      return res.data.privacy;
    }).catch(function() {
      return null;
    });
    return ready;
  }
  function onPane(event) {
    foot = document.getElementById("cp-cl-foot");
    bodyEl = document.getElementById("cp-cl-drawer-body");
    if (!foot || !bodyEl) {
      return;
    }
    const pane = event.detail || {};
    person = { kind: pane.kind, id: pane.id };
    const who = person;
    drawSection(
      "<h3>" + esc(i18n.section) + '</h3><p class="cp-cl-empty">' + esc(i18n.checking) + "</p>"
    );
    mountMenu({ export: true, erase: true });
    load(who);
  }
  function targetOf(data) {
    return { kind: data.kind, id: data.id };
  }
  function sendRequest(type, next, data) {
    const fields = Object.assign({ type }, targetOf(data));
    return post("mankai_privacy_client_" + next, fields).then(
      function(res) {
        if (!res.success) {
          return fail(messageOf(res));
        }
        toast(
          fmt(
            "request" === next ? i18n.requested : i18n.resent,
            data.email
          )
        );
        if (isOpen(targetOf(data)) && res.data.privacy) {
          apply(res.data.privacy);
        }
      }
    );
  }
  function eraseDetail(steps) {
    const byLabel = {};
    const order = [];
    steps.forEach(function(step) {
      if (!byLabel[step.label]) {
        byLabel[step.label] = {
          removed: false,
          retained: false,
          messages: []
        };
        order.push(step.label);
      }
      const unit = byLabel[step.label];
      unit.removed = unit.removed || step.removed;
      unit.retained = unit.retained || step.retained;
      (step.messages || []).forEach(function(text) {
        if (unit.messages.indexOf(text) < 0) {
          unit.messages.push(text);
        }
      });
    });
    return order.filter(function(label) {
      const unit = byLabel[label];
      return unit.removed || unit.retained || unit.messages.length;
    }).map(function(label) {
      const unit = byLabel[label];
      const tags = [];
      if (unit.removed) {
        tags.push(i18n.removed);
      }
      if (unit.retained) {
        tags.push(i18n.kept);
      }
      return "<p><strong>" + esc(label) + "</strong>" + (tags.length ? " (" + esc(tags.join(", ")) + ")" : "") + (unit.messages.length ? "<br>" + esc(unit.messages.join(" ")) : "") + "</p>";
    }).join("");
  }
  function finishWalk(type, data, steps) {
    const last = steps[steps.length - 1];
    if ("export" === type) {
      toast(fmt(i18n.downloadSent, data.email));
      return Promise.resolve();
    }
    return window.mankaiPortalDialog.alert({
      title: i18n.erasedTitle,
      message: fmt(
        last.notified ? i18n.erasedSent : i18n.erasedNoMail,
        data.email
      ),
      detailHtml: '<div class="cp-pv-result">' + eraseDetail(steps) + "</div>",
      okLabel: i18n.close
    }).then(function() {
      if ("lead" !== data.kind) {
        window.location.reload();
        return;
      }
      const url = new window.URL(window.location.href);
      url.searchParams.delete("cp_view_lead");
      window.location.assign(url.toString());
    });
  }
  function walk(type, data) {
    const status = data.status[type];
    const steps = [];
    const action = "mankai_privacy_client_" + ("export" === type ? "export" : "erase") + "_step";
    const progress = "export" === type ? i18n.gathering : i18n.erasing;
    busy = true;
    setButtons(true);
    function step(index, page) {
      const fields = Object.assign(
        { type, request: status.request, index, page },
        targetOf(data)
      );
      return post(action, fields).then(function(res) {
        if (!res.success) {
          throw new Error(messageOf(res));
        }
        steps.push(res.data);
        if (res.data.finished) {
          return res.data;
        }
        setLine(
          type,
          fmt(progress, res.data.index, res.data.total)
        );
        return step(res.data.next_index, res.data.next_page);
      });
    }
    return step(1, 1).then(function(last) {
      if (isOpen(targetOf(data))) {
        if (last.privacy) {
          apply(last.privacy);
        } else {
          load(targetOf(data));
        }
      }
      return finishWalk(type, data, steps);
    }).catch(function(error) {
      return fail(error && error.message).then(function() {
        return load(targetOf(data));
      });
    }).then(function() {
      busy = false;
      setButtons(false);
    });
  }
  function perform(type, data) {
    const next = data.status[type].next;
    if ("send" === next || "erase" === next) {
      return walk(type, data);
    }
    return sendRequest(type, next, data);
  }
  function start(type) {
    if (busy || !ready) {
      return;
    }
    ready.then(function(data) {
      if (!data || !data.can[type]) {
        fail(i18n.unavailable);
        return;
      }
      const copy = data.status[type].confirm;
      window.mankaiPortalDialog.confirm({
        title: copy.title,
        message: copy.message,
        detailHtml: copy.detail,
        confirmLabel: copy.ok,
        cancelLabel: i18n.cancel,
        danger: !!copy.danger
      }).then(function(yes) {
        if (yes && !busy) {
          perform(type, data);
        }
      });
    });
  }
  document.addEventListener("mankai:client-pane", onPane);
  document.addEventListener("click", function(event) {
    const item = event.target.closest("[data-cp-pv-item]");
    const act = event.target.closest("[data-cp-pv-act]");
    if (item) {
      const menu = item.closest("details");
      if (menu) {
        menu.open = false;
      }
      start(item.getAttribute("data-cp-pv-item"));
    } else if (act) {
      start(act.getAttribute("data-cp-pv-type"));
    }
  });
})();
