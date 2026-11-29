(function() {
  "use strict";
  if (window.__mankaiBuilderPreviewListening) {
    return;
  }
  window.__mankaiBuilderPreviewListening = true;
  function firstHeading() {
    return document.querySelector(
      "main h1, article h1, .entry-title, h1"
    );
  }
  function applyLiveField(field, value) {
    if ("title" === field) {
      const heading = firstHeading();
      if (heading) {
        heading.textContent = value;
      }
      return;
    }
    const node = document.querySelector('[data-mk-live="' + field + '"]');
    if (!node) {
      return;
    }
    node.textContent = value;
  }
  window.addEventListener(
    "message",
    function(event) {
      if (event.origin !== window.location.origin) {
        return;
      }
      const data = event.data;
      if (!data || "object" !== typeof data || "mk-live" !== data.type) {
        return;
      }
      if ("string" !== typeof data.field) {
        return;
      }
      applyLiveField(
        data.field,
        "string" === typeof data.value ? data.value : ""
      );
    },
    false
  );
})();
