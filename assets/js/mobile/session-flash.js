(function() {
  function run() {
    const flash = window.mankaiMobileSessionFlash;
    const toast = window.mankaiPortalToast;
    flash.toasts.forEach(function(t) {
      if (toast) {
        toast.show({
          variant: t.variant,
          title: t.title,
          message: t.message
        });
      }
      if (t.sheet) {
        setTimeout(function() {
          if (window.mankaiAdminPortalSheet) {
            window.mankaiAdminPortalSheet.open(t.sheet);
          }
        }, 500);
      }
    });
    if (window.history && window.history.replaceState) {
      const url = new URL(window.location.href);
      flash.strip.forEach(function(param) {
        url.searchParams.delete(param);
      });
      window.history.replaceState({}, "", url.toString());
    }
  }
  if ("loading" === document.readyState) {
    document.addEventListener("DOMContentLoaded", run);
  } else {
    run();
  }
})();
