window.mankaiSlotCheck = window.mankaiSlotCheck || {};
window.mankaiSlotCheck.forms = Object.assign(
  window.mankaiSlotCheck.forms || {},
  {
    "#cpm-session-addons-form": "addons",
    "#cpm-sheet-edit form": "quick",
    "#cpm-new-session-form": "new"
  }
);
window.mankaiSlotCheck.ready = function(form, kind) {
  if (kind !== "new") {
    return true;
  }
  const create = form.querySelector("[data-ns-create]");
  return !!create && !create.hidden;
};
window.mankaiSlotCheck.carryAddons = function(rs, taken) {
  const label = rs.querySelector(".cpm-resched__duration");
  if (!rs.hasAttribute("data-resched-own-duration")) {
    rs.setAttribute(
      "data-resched-own-duration",
      rs.getAttribute("data-slot-duration") || ""
    );
    rs.setAttribute(
      "data-resched-own-label",
      label ? label.textContent : ""
    );
  }
  rs.setAttribute("data-slot-duration", String(taken.duration));
  rs.setAttribute("data-resched-addons", taken.addons_json);
  if (label && taken.duration_label) {
    label.textContent = taken.duration_label;
  }
  rs.dispatchEvent(new CustomEvent("mankai-resched-length"));
};
window.mankaiSlotCheck.dropAddons = function(rs) {
  if (!rs.hasAttribute("data-resched-own-duration")) {
    return;
  }
  const label = rs.querySelector(".cpm-resched__duration");
  rs.setAttribute(
    "data-slot-duration",
    rs.getAttribute("data-resched-own-duration")
  );
  if (label) {
    label.textContent = rs.getAttribute("data-resched-own-label");
  }
  rs.removeAttribute("data-resched-addons");
  rs.removeAttribute("data-resched-own-duration");
  rs.removeAttribute("data-resched-own-label");
  rs.dispatchEvent(new CustomEvent("mankai-resched-length"));
};
window.mankaiSlotCheck.pickAnotherTime = function(form, taken) {
  if (form && form.matches("#cpm-new-session-form")) {
    form.dispatchEvent(new CustomEvent("mankai-slot-taken"));
    return;
  }
  const rs = document.getElementById("cpm-sheet-reschedule");
  if (!rs || !window.mankaiAdminPortalSheet) {
    return;
  }
  if (taken.reason === "addons" && taken.addons_json) {
    window.mankaiSlotCheck.carryAddons(rs, taken);
  }
  window.mankaiAdminPortalSheet.open("cpm-sheet-reschedule");
};
window.mankaiSlotCheck.watchReschedule = function() {
  const rs = document.getElementById("cpm-sheet-reschedule");
  if (!rs || rs.getAttribute("data-cp-slot-watch") === "1") {
    return;
  }
  rs.setAttribute("data-cp-slot-watch", "1");
  new MutationObserver(function() {
    if (rs.hidden) {
      window.mankaiSlotCheck.dropAddons(rs);
    }
  }).observe(rs, { attributes: true, attributeFilter: ["hidden"] });
};
if ("loading" === document.readyState) {
  document.addEventListener(
    "DOMContentLoaded",
    window.mankaiSlotCheck.watchReschedule
  );
} else {
  window.mankaiSlotCheck.watchReschedule();
}
