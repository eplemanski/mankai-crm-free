(function() {
  window.mankaiGalleryViewSize = function(img, widths) {
    const full = img.view || img.thumb;
    if (!img.fit || !Array.isArray(widths) || !widths.length) {
      return full;
    }
    const ratio = img.w > 0 && img.h > 0 ? img.w / img.h : 0;
    const shown = ratio ? Math.min(window.innerWidth, window.innerHeight * ratio) : window.innerWidth;
    const need = Math.ceil(
      shown * Math.min(window.devicePixelRatio || 1, 3)
    );
    const width = widths.find((w) => w >= need);
    if (!width) {
      return full;
    }
    const url = new window.URL(img.fit, window.location.href);
    url.searchParams.set("w", String(width));
    return url.toString();
  };
})();
