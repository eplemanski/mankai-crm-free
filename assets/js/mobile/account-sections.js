(function() {
  const page = document.querySelector(".cpm-acct");
  if (!page || page.dataset.cpmSectionsBound === "1") {
    return;
  }
  page.dataset.cpmSectionsBound = "1";
  page.addEventListener(
    "toggle",
    function(event) {
      const opened = event.target;
      if (!(opened instanceof HTMLElement) || !opened.classList.contains("cpm-acct__sec") || !opened.open) {
        return;
      }
      page.querySelectorAll(".cpm-acct__sec[open]").forEach(
        function(other) {
          if (other !== opened) {
            other.open = false;
          }
        }
      );
      opened.scrollIntoView({ block: "nearest" });
    },
    true
  );
})();
