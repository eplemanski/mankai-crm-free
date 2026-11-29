(function() {
  "use strict";
  const HANDLE = "mankai-portal-gallery-tiles";
  const parts = window.MankaiGalleryEditorParts = window.MankaiGalleryEditorParts || {};
  if (parts[HANDLE]) {
    return;
  }
  let running = false;
  const offs = [];
  const timers = /* @__PURE__ */ new Set();
  const WAITS = [1200, 2500, 6e3];
  const TRIES = "data-cp-tile-tries";
  function isGalleryPicture(el) {
    return !!el && "IMG" === el.tagName && /[?&]cp_gallery_img=1(&|$)/.test(el.getAttribute("src") || "");
  }
  function forTry(url, n) {
    return url.replace(/&cp_try=\d+/, "") + "&cp_try=" + n;
  }
  function askAgain(img, plainSrc, n) {
    const srcset = img.getAttribute("srcset");
    if (!srcset) {
      img.setAttribute("src", forTry(img.getAttribute("src"), n));
      return;
    }
    if (plainSrc) {
      img.removeAttribute("srcset");
      img.removeAttribute("sizes");
      return;
    }
    img.setAttribute(
      "srcset",
      srcset.split(",").map(function(candidate) {
        const bits = candidate.trim().split(/\s+/);
        bits[0] = forTry(bits[0], n);
        return bits.join(" ");
      }).join(", ")
    );
  }
  function failed(img) {
    const tries = parseInt(img.getAttribute(TRIES) || "0", 10);
    if (tries >= WAITS.length) {
      return;
    }
    img.setAttribute(TRIES, String(tries + 1));
    const timer = window.setTimeout(function() {
      timers.delete(timer);
      if (!img.isConnected || !isGalleryPicture(img) || img.complete && img.naturalWidth > 0) {
        return;
      }
      askAgain(img, tries >= 1, tries + 1);
    }, WAITS[tries]);
    timers.add(timer);
  }
  function start() {
    if (running) {
      return;
    }
    running = true;
    const onError = function(event) {
      if (isGalleryPicture(event.target)) {
        failed(event.target);
      }
    };
    document.addEventListener("error", onError, true);
    offs.push(function() {
      document.removeEventListener("error", onError, true);
    });
    Array.prototype.forEach.call(document.images, function(img) {
      if (isGalleryPicture(img) && img.complete && 0 === img.naturalWidth) {
        failed(img);
      }
    });
  }
  function stop() {
    running = false;
    offs.splice(0).forEach(function(off) {
      off();
    });
    timers.forEach(function(timer) {
      window.clearTimeout(timer);
    });
    timers.clear();
  }
  parts[HANDLE] = { start, stop, running: () => running };
  start();
})();
