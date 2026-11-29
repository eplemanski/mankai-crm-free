(function() {
  "use strict";
  if (window.mankaiServicesApplyScheme) {
    window.mankaiServicesApplyScheme();
    return;
  }
  function parse(color) {
    const match = /rgba?\(([^)]+)\)/.exec(color || "");
    if (!match) {
      return null;
    }
    const parts = match[1].split(",");
    const alpha = parts.length > 3 ? parseFloat(parts[3]) : 1;
    return alpha === 0 ? null : [
      parseFloat(parts[0]),
      parseFloat(parts[1]),
      parseFloat(parts[2])
    ];
  }
  function behind(element) {
    for (let node = element; node && node.nodeType === 1; node = node.parentElement) {
      const color = parse(
        window.getComputedStyle(node).backgroundColor
      );
      if (color) {
        return color;
      }
    }
    return null;
  }
  function luminance(color) {
    const v = [0, 1, 2].map(function(i) {
      const x = color[i] / 255;
      return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2];
  }
  window.mankaiServicesApplyScheme = function() {
    const el = document.querySelector(".mk-services");
    if (!el) {
      return;
    }
    const color = behind(el) || behind(document.body) || behind(document.documentElement) || [255, 255, 255];
    const dark = luminance(color) < 0.5;
    el.classList.toggle("mk-services--dark", dark);
    el.classList.toggle("mk-services--light", !dark);
  };
  window.mankaiServicesApplyScheme();
})();
