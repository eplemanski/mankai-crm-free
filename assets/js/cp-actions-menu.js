(function() {
  if (window.mankaiActionsMenuReady) {
    return;
  }
  window.mankaiActionsMenuReady = true;
  const MENU = "details.cp-ws-menupop";
  function mine(menu) {
    return !menu.closest("#cp-ws");
  }
  function openMenus() {
    return Array.prototype.slice.call(document.querySelectorAll(MENU + "[open]")).filter(mine);
  }
  function closeAll(except) {
    openMenus().forEach(function(menu) {
      if (menu !== except) {
        menu.removeAttribute("open");
      }
    });
  }
  document.addEventListener(
    "toggle",
    function(event) {
      const menu = event.target;
      if (menu instanceof Element && menu.matches(MENU) && mine(menu) && menu.open) {
        closeAll(menu);
      }
    },
    true
  );
  document.addEventListener("click", function(event) {
    const target = event.target instanceof Element ? event.target : null;
    const inside = target ? target.closest(MENU) : null;
    if (inside && !mine(inside)) {
      return;
    }
    if (!inside) {
      closeAll(null);
      return;
    }
    if (target.closest(".cp-ws-menupop__item")) {
      inside.removeAttribute("open");
    }
  });
  document.addEventListener(
    "keydown",
    function(event) {
      const open = openMenus();
      if ("Escape" !== event.key || !open.length) {
        return;
      }
      event.preventDefault();
      event.stopPropagation();
      closeAll(null);
      const summary = open[0].querySelector("summary");
      if (summary) {
        summary.focus();
      }
    },
    true
  );
})();
