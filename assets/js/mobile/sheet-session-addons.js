(function() {
  const form = document.getElementById(
    window.mankaiMobileSessionAddons.formId
  );
  if (!form) {
    return;
  }
  form.addEventListener(
    "click",
    function(e) {
      if (e.target && e.target.closest && e.target.closest(".cpm-input--qty")) {
        e.stopPropagation();
      }
    },
    true
  );
})();
