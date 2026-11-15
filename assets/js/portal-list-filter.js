(function() {
  function bindList(p) {
    const root = document.querySelector("[data-cp-" + p + "-list]");
    if (!root || root.getAttribute("data-ready")) {
      return;
    }
    root.setAttribute("data-ready", "1");
    const bucketAttr = "data-cp-" + p + "-bucket";
    const filterAttr = "data-cp-" + p + "-filter";
    const rows = Array.from(
      root.querySelectorAll("[" + bucketAttr + "]")
    );
    const empty = root.querySelector("[data-cp-" + p + "-empty]");
    function paint(filter) {
      let shown = 0;
      let first = null;
      rows.forEach(function(row) {
        const show = filter === "all" || row.getAttribute(bucketAttr) === filter;
        row.hidden = !show;
        row.classList.remove("is-lead");
        if (show) {
          shown += 1;
          first = first || row;
        }
      });
      if (first) {
        first.classList.add("is-lead");
      }
      if (empty) {
        empty.hidden = shown > 0;
      }
      root.querySelectorAll("[" + filterAttr + "]").forEach(
        function(btn) {
          const on = btn.getAttribute(filterAttr) === filter;
          btn.classList.toggle("is-on", on);
          btn.setAttribute("aria-pressed", on ? "true" : "false");
        }
      );
    }
    root.addEventListener("click", function(e) {
      const btn = e.target.closest("[" + filterAttr + "]");
      if (btn && root.contains(btn)) {
        paint(btn.getAttribute(filterAttr));
      }
    });
    paint("all");
  }
  ["sess", "inv"].forEach(bindList);
})();
