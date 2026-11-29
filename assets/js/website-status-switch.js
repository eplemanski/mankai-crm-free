(function() {
  if (window.mankaiBindWebsiteStatusSwitch) {
    return;
  }
  window.mankaiBindWebsiteStatusSwitch = 1;
  document.addEventListener("change", function(e) {
    const sw = e.target;
    if (!sw || !sw.getAttribute || !sw.getAttribute("data-mk-status-switch")) {
      return;
    }
    const hid = document.getElementById(
      sw.getAttribute("data-mk-status-switch")
    );
    const pill = document.getElementById(
      sw.getAttribute("data-mk-status-pill")
    );
    const off = hid ? hid.getAttribute("data-mk-status-off") || "draft" : "draft";
    if (hid) {
      hid.value = sw.checked ? "publish" : off;
      try {
        hid.dispatchEvent(new Event("change", { bubbles: true }));
      } catch {
      }
    }
    if (pill) {
      pill.classList.toggle("is-on", !!sw.checked);
      pill.textContent = sw.checked ? sw.getAttribute("data-mk-status-on-label") || "Published" : sw.getAttribute("data-mk-status-off-label") || "Unpublished";
    }
  });
})();
