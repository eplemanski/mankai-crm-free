(function() {
  function start() {
    const radios = document.querySelectorAll("[data-cps-tm-reward]");
    if (!radios.length) {
      return null;
    }
    const credit = document.getElementById("cps-tm-inc-credit-fields");
    const photos = document.getElementById("cps-tm-inc-photos-field");
    const sync = function() {
      let picked = "gift_card";
      radios.forEach(function(el) {
        if (el.checked) {
          picked = el.value;
        }
      });
      if (credit) {
        credit.hidden = picked !== "gift_card";
      }
      if (photos) {
        photos.hidden = picked !== "extra_photos";
      }
    };
    radios.forEach(function(el) {
      el.addEventListener("change", sync);
    });
    sync();
    return function stop() {
    };
  }
  (window.mankaiPageScripts = window.mankaiPageScripts || {}).testimonialReward = start;
  if (!window.mankaiTestimonialRewardBooted) {
    window.mankaiTestimonialRewardBooted = true;
    start();
  }
})();
