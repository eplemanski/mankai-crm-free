(function() {
  "use strict";
  const STATUS_TONES = {
    payment_pending: "warning",
    booked: "info",
    confirmed: "info",
    shoot_completed: "success",
    completed: "success",
    editing: "info",
    culling: "info",
    awaiting_gallery: "warning",
    delivered: "success",
    cancelled: "danger",
    canceled: "danger",
    no_show: "warning"
  };
  const ICONS = {
    q: "clipboard",
    c: "portfolio",
    r: "lock",
    b: "money-alt",
    gh: "lightbulb",
    alert: "warning"
  };
  function esc(s) {
    return String(s === null || s === void 0 ? "" : s).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
  }
  function pill(label, tone, small) {
    if (!label) {
      return "";
    }
    return '<span class="cp-admin-status cp-admin-status--' + esc(tone || "neutral") + (small ? " cp-admin-status--sm" : "") + '">' + esc(label) + "</span>";
  }
  function row(r) {
    const tag = r.opens ? "button" : "div";
    const title = '<span class="cp-cal-detail__row-title">' + esc(r.title) + "</span>";
    let h = "<" + tag + (r.opens ? ' type="button"' : "") + ' class="cp-cal-detail__row' + (r.opens ? "" : " cp-cal-detail__row--static") + (r.inline ? " cp-cal-detail__row--inline" : "") + (r.cls ? " " + r.cls : "") + '"' + (r.attrs || "") + '><span class="cp-cal-detail__row-icon cp-cal-detail__row-icon--' + r.icon + '" aria-hidden="true"><span class="dashicons dashicons-' + ICONS[r.icon] + '"></span></span><span class="cp-cal-detail__row-main">' + (r.inline ? '<span class="cp-cal-detail__row-head">' + title + pill(r.status, r.tone, true) + "</span>" : title);
    if (r.sub) {
      h += '<span class="cp-cal-detail__row-sub">' + esc(r.sub) + "</span>";
    }
    h += "</span>";
    if (!r.inline && (r.value || r.status)) {
      h += '<span class="cp-cal-detail__row-aside">' + (r.value ? '<span class="cp-cal-detail__row-value">' + esc(r.value) + "</span>" : "") + pill(r.status, r.tone) + "</span>";
    }
    if (r.opens) {
      h += '<span class="cp-cal-detail__row-chev" aria-hidden="true">\u203A</span>';
    }
    return h + "</" + tag + ">";
  }
  function titleHtml(name, ev) {
    return '<span class="cp-cal-detail-head__name">' + esc(name) + "</span>" + pill(
      ev.status_label || "",
      STATUS_TONES[ev.status] || "neutral"
    );
  }
  function ghRow(o) {
    return row({
      icon: "gh",
      title: o.title,
      sub: o.sub,
      status: o.status,
      tone: o.tone,
      inline: true,
      opens: true,
      cls: "cp-cal-detail__gh-sun-btn",
      attrs: ' data-gh-date="' + esc(o.date) + '" aria-label="' + esc(o.aria) + '"'
    });
  }
  function notesCard(o) {
    const text = o.text ? String(o.text).trim() : "";
    return '<section class="cp-cal-detail__section cp-cal-detail__notes-card" id="cp-cal-notes-section"><div class="cp-cal-detail__section-head"><h4 class="cp-cal-detail__section-title">' + esc(o.title) + '</h4><button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-cal-detail__notes-edit-btn" onclick="mankaiCalOpenNotesModal()">' + esc(o.edit) + '</button></div><div class="cp-cal-detail__notes" id="cp-cal-notes-display">' + (text ? esc(text) : '<span class="cp-cal-detail__notes-empty-inline">' + esc(o.empty) + "</span>") + "</div></section>";
  }
  function paperworkCard(fb, o) {
    let rows = "";
    ["q", "c", "r", "b"].forEach(function(k) {
      if (fb && k === "b" && !("b" in fb)) {
        return;
      }
      const r = fb && fb[k] || {};
      const opens = r.open === void 0 ? true : !!r.open;
      rows += row({
        icon: k,
        title: r.title || o.labels[k] || k,
        sub: r.title ? "" : r.label || "",
        value: r.value || "",
        status: r.status || "",
        tone: r.tone || "neutral",
        opens,
        attrs: opens ? ' data-cal-sheet="' + k + '"' : ""
      });
    });
    return '<section class="cp-cal-detail__section cp-cal-detail__quick-sheets"><h4 class="cp-cal-detail__section-title">' + esc(o.head) + '</h4><div class="cp-cal-detail__sheet-grid" role="group" aria-label="' + esc(o.head) + '">' + rows + "</div></section>";
  }
  function overlapLinks(ev) {
    let h = "";
    (ev && ev.conflict_details || []).forEach(function(d) {
      if (d && d.code === "overlap" && d.url && d.open) {
        h += '<p class="cp-cal-detail__conflicts-v"><a href="' + esc(d.url) + '">' + esc(d.open) + "</a></p>";
      }
    });
    return h;
  }
  function conflictCard(o) {
    let h = '<section class="cp-cal-detail__section cp-cal-detail__conflicts" role="note"><div class="cp-cal-detail__conflicts-head"><span class="cp-cal-detail__row-icon cp-cal-detail__row-icon--alert" aria-hidden="true"><span class="dashicons dashicons-' + ICONS.alert + '"></span></span><h4 class="cp-cal-detail__section-title">' + esc(o.title) + "</h4></div>";
    (o.facts || []).forEach(function(f) {
      h += '<p class="cp-cal-detail__conflicts-v">' + esc(f) + "</p>";
    });
    h += overlapLinks(window.mankaiCalDetailEv);
    if (o.steps && o.steps.length) {
      h += '<p class="cp-cal-detail__conflicts-fix">' + esc(o.how) + '</p><ol class="cp-cal-detail__conflicts-steps">';
      o.steps.forEach(function(s) {
        h += '<li class="cp-cal-detail__conflicts-step"><span class="cp-cal-detail__conflicts-step-text">' + s + "</span></li>";
      });
      h += "</ol>";
    }
    return h + "</section>";
  }
  function factsCard(rows) {
    let h = '<section class="cp-cal-detail__section cp-cal-detail__facts"><div class="cp-cal-layer-list">';
    rows.forEach(function(r) {
      h += '<div class="cp-cal-layer-row"><span class="cp-cal-layer-row__k">' + esc(r.label) + '</span><span class="cp-cal-layer-row__v">' + esc(r.value) + "</span></div>";
    });
    return h + "</div></section>";
  }
  function footer(items) {
    let h = '<div class="cp-cal-detail__footer-inner">';
    items.filter(Boolean).forEach(function(b, i) {
      let cls = "crm-btn crm-btn--secondary";
      if (b.danger) {
        cls = "crm-btn crm-btn--danger";
      } else if (i === 0) {
        cls = "crm-btn crm-btn--primary";
      }
      cls += b.cls ? " " + b.cls : "";
      h += b.href ? '<a href="' + esc(b.href) + '" class="' + cls + '">' + esc(b.label) + "</a>" : '<button type="button" class="' + cls + '" onclick="' + esc(b.onclick) + '">' + esc(b.label) + "</button>";
    });
    return h + "</div>";
  }
  window.MankaiCalDetailPane = {
    pill,
    titleHtml,
    ghRow,
    notesCard,
    paperworkCard,
    conflictCard,
    factsCard,
    footer
  };
})();
