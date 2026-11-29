(function() {
  if (window.mankaiWebsiteCardMediaReady) {
    return;
  }
  window.mankaiWebsiteCardMediaReady = true;
  function useTile(img) {
    const media = img.closest(".mk-theme-cpt-card__media");
    const link = img.parentElement;
    if (!media || !link || "A" !== link.tagName) {
      return;
    }
    media.classList.add("mk-theme-cpt-card__media--empty");
    link.classList.add("mk-theme-cpt-card__media-ph");
    link.setAttribute(
      "aria-label",
      media.getAttribute("data-cp-media-ph-label") || ""
    );
    img.remove();
  }
  document.addEventListener(
    "error",
    function(e) {
      if (e.target && "IMG" === e.target.tagName) {
        useTile(e.target);
      }
    },
    true
  );
  document.querySelectorAll(".mk-theme-cpt-card__media img").forEach(function(img) {
    if (img.complete && 0 === img.naturalWidth && img.currentSrc) {
      useTile(img);
    }
  });
})();
