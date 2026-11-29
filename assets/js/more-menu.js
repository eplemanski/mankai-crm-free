(function() {
  if (window.mankaiMoreMenuReady) {
    return;
  }
  window.mankaiMoreMenuReady = true;
  const MENU = "details[data-cp-more-menu]";
  function closeAll(except) {
    document.querySelectorAll(MENU + "[open]").forEach(function(menu) {
      if (menu !== except) {
        menu.open = false;
      }
    });
  }
  document.addEventListener(
    "toggle",
    function(event) {
      const menu = event.target;
      if (menu instanceof window.HTMLDetailsElement && menu.matches(MENU) && menu.open) {
        closeAll(menu);
      }
    },
    true
  );
  document.addEventListener("click", function(event) {
    closeAll(
      event.target instanceof Element ? event.target.closest(MENU) : null
    );
  });
  document.addEventListener("focusout", function(event) {
    const menu = event.target instanceof Element ? event.target.closest(MENU) : null;
    if (menu && menu.open && !(event.relatedTarget && menu.contains(event.relatedTarget))) {
      menu.open = false;
    }
  });
  document.addEventListener("keydown", function(event) {
    if ("Escape" !== event.key) {
      return;
    }
    const menu = document.querySelector(MENU + "[open]");
    if (menu) {
      menu.open = false;
      const pill = menu.querySelector("summary");
      if (pill) {
        pill.focus();
      }
    }
  });
})();
