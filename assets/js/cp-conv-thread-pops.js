(function() {
  if (window.MankaiConvThreadPops) {
    return;
  }
  let ctxPopBound = false;
  let ctxPopOpenBtn = null;
  const globalOffs = [];
  function onGlobal(target, type, handler, options) {
    target.addEventListener(type, handler, options);
    globalOffs.push(function() {
      target.removeEventListener(type, handler, options);
    });
  }
  function ctxPopEl() {
    let pop = document.getElementById("cp-conv-ctx-pop");
    if (pop) {
      return pop;
    }
    pop = document.createElement("div");
    pop.id = "cp-conv-ctx-pop";
    pop.className = "cp-conv-ctx-pop";
    pop.hidden = true;
    pop.setAttribute("role", "dialog");
    pop.setAttribute("aria-label", "Message context");
    pop.innerHTML = '<p class="cp-conv-ctx-pop__blurb"></p><p class="cp-conv-ctx-pop__page" hidden></p><a class="cp-conv-ctx-pop__open" hidden></a>';
    document.body.appendChild(pop);
    return pop;
  }
  function closeCtxPop() {
    const pop = document.getElementById("cp-conv-ctx-pop");
    if (pop) {
      pop.hidden = true;
    }
    if (ctxPopOpenBtn) {
      ctxPopOpenBtn.setAttribute("aria-expanded", "false");
      ctxPopOpenBtn = null;
    }
  }
  function openCtxPop(btn) {
    const pop = ctxPopEl();
    const blurb = pop.querySelector(".cp-conv-ctx-pop__blurb");
    const page = pop.querySelector(".cp-conv-ctx-pop__page");
    const open = pop.querySelector(".cp-conv-ctx-pop__open");
    if (blurb) {
      blurb.textContent = String(
        btn.getAttribute("data-blurb") || ""
      );
    }
    if (page) {
      const pageTxt = String(btn.getAttribute("data-page") || "");
      page.textContent = pageTxt;
      page.hidden = !pageTxt;
    }
    if (open) {
      const url = String(btn.getAttribute("data-url") || "");
      const label = String(btn.getAttribute("data-label") || "");
      if (url) {
        open.href = url;
        open.textContent = label ? "Open " + label : "Open this page";
        open.hidden = false;
      } else {
        open.removeAttribute("href");
        open.hidden = true;
      }
    }
    if (ctxPopOpenBtn && ctxPopOpenBtn !== btn) {
      ctxPopOpenBtn.setAttribute("aria-expanded", "false");
    }
    ctxPopOpenBtn = btn;
    btn.setAttribute("aria-expanded", "true");
    pop.hidden = false;
    const rect = btn.getBoundingClientRect();
    const pad = 8;
    const w = pop.offsetWidth || 240;
    const h = pop.offsetHeight || 80;
    let left = rect.left;
    if (left + w > window.innerWidth - pad) {
      left = window.innerWidth - w - pad;
    }
    let top = rect.bottom + 6;
    if (top + h > window.innerHeight - pad) {
      top = rect.top - h - 6;
    }
    pop.style.left = Math.max(pad, left) + "px";
    pop.style.top = Math.max(pad, top) + "px";
  }
  function bindContextPops() {
    if (ctxPopBound) {
      return;
    }
    ctxPopBound = true;
    onGlobal(document, "click", function(ev) {
      const btn = ev.target && ev.target.closest ? ev.target.closest("[data-cp-conv-ctx]") : null;
      if (btn) {
        ev.preventDefault();
        if (ctxPopOpenBtn === btn) {
          closeCtxPop();
        } else {
          openCtxPop(btn);
        }
        return;
      }
      const pop = document.getElementById("cp-conv-ctx-pop");
      if (pop && !pop.hidden && pop.contains(ev.target)) {
        return;
      }
      closeCtxPop();
    });
    onGlobal(document, "keydown", function(ev) {
      if (ev.key === "Escape") {
        closeCtxPop();
      }
    });
    onGlobal(window, "scroll", closeCtxPop, true);
    onGlobal(window, "resize", closeCtxPop);
  }
  let lbEl = null;
  let lbShot = null;
  let lbPrev = null;
  let lbNext = null;
  let lbItems = [];
  let lbIndex = 0;
  let lbTrigger = null;
  function lightboxEl() {
    if (lbEl) {
      return lbEl;
    }
    lbEl = document.createElement("div");
    lbEl.className = "cp-conv-lightbox";
    lbEl.hidden = true;
    lbEl.innerHTML = '<div class="cp-conv-lightbox__backdrop" data-cp-conv-lb-close="1"></div><div class="cp-conv-lightbox__frame" role="dialog" aria-modal="true" aria-label="Image"><button type="button" class="cp-conv-lightbox__close" data-cp-conv-lb-close="1" aria-label="Close">&times;</button><button type="button" class="cp-conv-lightbox__nav cp-conv-lightbox__nav--prev" data-cp-conv-lb-nav="prev" aria-label="Previous"></button><img class="cp-conv-lightbox__shot" alt="" /><button type="button" class="cp-conv-lightbox__nav cp-conv-lightbox__nav--next" data-cp-conv-lb-nav="next" aria-label="Next"></button></div>';
    document.body.appendChild(lbEl);
    lbShot = lbEl.querySelector(".cp-conv-lightbox__shot");
    lbPrev = lbEl.querySelector('[data-cp-conv-lb-nav="prev"]');
    lbNext = lbEl.querySelector('[data-cp-conv-lb-nav="next"]');
    return lbEl;
  }
  function lightboxSrc(node) {
    if (!node) {
      return "";
    }
    const img = node.querySelector ? node.querySelector(".cp-conv-msg__shot") : null;
    if (!img) {
      return "";
    }
    return String(img.currentSrc || img.src || "");
  }
  function paintLightbox() {
    const src = lightboxSrc(lbItems[lbIndex]);
    if (lbShot) {
      lbShot.src = src;
      lbShot.alt = "";
    }
    const many = lbItems.length > 1;
    if (lbPrev) {
      lbPrev.hidden = !many;
    }
    if (lbNext) {
      lbNext.hidden = !many;
    }
  }
  function closeLightbox() {
    if (!lbEl || lbEl.hidden) {
      return;
    }
    lbEl.hidden = true;
    if (lbShot) {
      lbShot.removeAttribute("src");
    }
    document.documentElement.style.overflow = "";
    if (lbTrigger && typeof lbTrigger.focus === "function") {
      lbTrigger.focus();
    }
    lbTrigger = null;
    lbItems = [];
  }
  function openLightbox(trigger) {
    const list = trigger.closest ? trigger.closest(".cp-conv-msg__attachments") : null;
    const nodes = list ? list.querySelectorAll("[data-cp-conv-lightbox]") : [trigger];
    lbItems = [];
    let i;
    for (i = 0; i < nodes.length; i++) {
      if (lightboxSrc(nodes[i])) {
        lbItems.push(nodes[i]);
      }
    }
    if (!lbItems.length) {
      return;
    }
    lbIndex = lbItems.indexOf(trigger);
    if (lbIndex < 0) {
      lbIndex = 0;
    }
    lbTrigger = trigger;
    lightboxEl();
    paintLightbox();
    lbEl.hidden = false;
    document.documentElement.style.overflow = "hidden";
    const closeBtn = lbEl.querySelector(".cp-conv-lightbox__close");
    if (closeBtn && typeof closeBtn.focus === "function") {
      closeBtn.focus();
    }
  }
  function stepLightbox(dir) {
    if (lbItems.length < 2) {
      return;
    }
    lbIndex = (lbIndex + dir + lbItems.length) % lbItems.length;
    paintLightbox();
  }
  function bindImageLightbox() {
    if (document.documentElement.getAttribute("data-cp-conv-lb") === "1") {
      return;
    }
    document.documentElement.setAttribute("data-cp-conv-lb", "1");
    onGlobal(document, "click", function(ev) {
      const closeHit = ev.target && ev.target.closest ? ev.target.closest("[data-cp-conv-lb-close]") : null;
      if (closeHit) {
        ev.preventDefault();
        closeLightbox();
        return;
      }
      const nav = ev.target && ev.target.closest ? ev.target.closest("[data-cp-conv-lb-nav]") : null;
      if (nav) {
        ev.preventDefault();
        stepLightbox(
          nav.getAttribute("data-cp-conv-lb-nav") === "prev" ? -1 : 1
        );
        return;
      }
      const trigger = ev.target && ev.target.closest ? ev.target.closest("[data-cp-conv-lightbox]") : null;
      if (!trigger) {
        return;
      }
      ev.preventDefault();
      ev.stopPropagation();
      openLightbox(trigger);
    });
    onGlobal(document, "keydown", function(ev) {
      if (!lbEl || lbEl.hidden) {
        return;
      }
      if (ev.key === "Escape") {
        ev.preventDefault();
        closeLightbox();
        return;
      }
      if (ev.key === "ArrowLeft") {
        ev.preventDefault();
        stepLightbox(-1);
      }
      if (ev.key === "ArrowRight") {
        ev.preventDefault();
        stepLightbox(1);
      }
    });
  }
  window.MankaiConvThreadPops = {
    bind() {
      bindImageLightbox();
      bindContextPops();
      closeCtxPop();
    },
    release() {
      globalOffs.splice(0).forEach(function(off) {
        off();
      });
      closeLightbox();
      closeCtxPop();
      [lbEl, document.getElementById("cp-conv-ctx-pop")].forEach(
        function(el) {
          if (el) {
            el.remove();
          }
        }
      );
      lbEl = null;
      ctxPopBound = false;
      document.documentElement.removeAttribute("data-cp-conv-lb");
    }
  };
})();
