(function() {
  "use strict";
  if (window.mankaiGalleryPace) {
    return;
  }
  const AT_ONCE = 4;
  const NEAR = "800px 0px";
  const SLOT_MS = 15e3;
  const WAITING = "img[data-cp-src]";
  const near = /* @__PURE__ */ new Set();
  let busy = 0;
  function show(img) {
    const sizes = img.getAttribute("data-cp-sizes");
    const srcset = img.getAttribute("data-cp-srcset");
    const src = img.getAttribute("data-cp-src");
    img.removeAttribute("data-cp-sizes");
    img.removeAttribute("data-cp-srcset");
    img.removeAttribute("data-cp-src");
    if (sizes) {
      img.setAttribute("sizes", sizes);
    }
    if (srcset) {
      img.setAttribute("srcset", srcset);
    }
    if (src) {
      img.setAttribute("src", src);
    }
  }
  function give(img) {
    busy++;
    let freed = false;
    let timer = 0;
    const free = function() {
      if (freed) {
        return;
      }
      freed = true;
      busy--;
      window.clearTimeout(timer);
      img.removeEventListener("load", free);
      img.removeEventListener("error", free);
      pump();
    };
    timer = window.setTimeout(free, SLOT_MS);
    img.addEventListener("load", free);
    img.addEventListener("error", free);
    show(img);
  }
  function nearest() {
    const view = window.innerHeight || 800;
    let best = null;
    let bestGap = Infinity;
    near.forEach(function(img) {
      const box = img.getBoundingClientRect();
      let gap = 0;
      if (box.top > view) {
        gap = box.top - view;
      } else if (box.bottom < 0) {
        gap = -box.bottom;
      }
      if (gap < bestGap) {
        best = img;
        bestGap = gap;
      }
    });
    return best;
  }
  function pump() {
    while (busy < AT_ONCE && near.size) {
      const img = nearest();
      near.delete(img);
      watcher.unobserve(img);
      if (img.isConnected && img.hasAttribute("data-cp-src")) {
        give(img);
      }
    }
  }
  const watcher = "IntersectionObserver" in window ? new window.IntersectionObserver(
    function(entries) {
      entries.forEach(function(entry) {
        if (entry.isIntersecting) {
          near.add(entry.target);
        } else {
          near.delete(entry.target);
        }
      });
      pump();
    },
    { rootMargin: NEAR }
  ) : null;
  function watch(root) {
    const found = [];
    if (root.matches && root.matches(WAITING)) {
      found.push(root);
    }
    if (root.querySelectorAll) {
      Array.prototype.push.apply(
        found,
        root.querySelectorAll(WAITING)
      );
    }
    found.forEach(function(img) {
      if (watcher) {
        watcher.observe(img);
      } else {
        show(img);
      }
    });
  }
  watch(document);
  if (document.body && "MutationObserver" in window) {
    new window.MutationObserver(function(changes) {
      changes.forEach(function(change) {
        change.addedNodes.forEach(function(node) {
          if (1 === node.nodeType) {
            watch(node);
          }
        });
      });
    }).observe(document.body, { childList: true, subtree: true });
  }
  window.mankaiGalleryPace = {
    waiting: () => near.size,
    busy: () => busy
  };
})();
