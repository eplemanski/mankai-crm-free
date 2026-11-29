(function() {
  "use strict";
  const reduce = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  function word(key, fallback) {
    const words = window.mankaiWebsiteNavWords || {};
    return words[key] || fallback;
  }
  function qs(sel, ctx) {
    return (ctx || document).querySelector(sel);
  }
  function qsa(sel, ctx) {
    return Array.prototype.slice.call(
      (ctx || document).querySelectorAll(sel)
    );
  }
  function cookieHas(name) {
    return document.cookie.split(";").some(function(part) {
      return part.trim().indexOf(name + "=") === 0;
    });
  }
  function setCookie(name, days) {
    const max = Math.max(1, parseInt(days, 10) || 14) * 86400;
    document.cookie = name + "=1; Path=/; Max-Age=" + max + "; SameSite=Lax" + ("https:" === window.location.protocol ? "; Secure" : "");
  }
  function initDropdowns() {
    const root = document.querySelector(".mk-header .mk-nav__inline");
    if (!root) {
      return;
    }
    function closeOpen(except) {
      qsa(
        ".mk-header .mk-nav__inline .menu-item-has-children.is-open"
      ).forEach(function(li) {
        if (li !== except) {
          li.classList.remove("is-open");
        }
      });
    }
    root.addEventListener("click", function(e) {
      const link = e.target.closest(".menu-item-has-children > a");
      if (!link || !root.contains(link)) {
        return;
      }
      const coarse = window.matchMedia && window.matchMedia("(hover: none)").matches;
      if (!coarse) {
        return;
      }
      const item = link.parentElement;
      if (!item.classList.contains("is-open")) {
        e.preventDefault();
        closeOpen(item);
        item.classList.add("is-open");
      }
    });
    document.addEventListener("click", function(e) {
      if (!e.target.closest(
        ".mk-header .mk-nav__inline .menu-item-has-children"
      )) {
        closeOpen();
      }
    });
    document.addEventListener("keydown", function(e) {
      if (e.key === "Escape") {
        closeOpen();
      }
    });
  }
  function initFilters() {
    document.addEventListener("click", function(e) {
      const btn = e.target.closest("[data-mk-filter]");
      if (!btn) {
        return;
      }
      const bar = btn.closest(".mk-offering-filters, .mk-portfolio-filters") || btn.parentElement;
      const root = bar && bar.parentElement || document;
      const filter = btn.getAttribute("data-mk-filter") || "all";
      qsa("[data-mk-filter]", bar || root).forEach(function(b) {
        b.classList.toggle("is-active", b === btn);
      });
      qsa(".mk-offering-card, .mk-portfolio-card", root).forEach(
        function(card) {
          const types = (card.getAttribute("data-type") || card.getAttribute("data-mk-type") || "").split(/\s+/);
          const show = filter === "all" || types.indexOf(filter) !== -1;
          card.classList.toggle("is-hidden", !show);
        }
      );
    });
  }
  function initLightbox() {
    const skipSel = ".mk-lightbox, .mk-header, .mk-footer, .mk-identity, .mk-logo, .mk-header__logo,.mk-banner__media, .mk-session-hero__media, .mk-session-hero__collage,.mk-booking-hero__bg, .mk-booking-hero__media, .mk-cta__bg, .mk-card__media,.mk-quote__portrait, .mk-quote__photo, .mk-testimonial-card__avatar,.mk-credential__mark, .mk-credential__seal, .mk-post-nav__thumb,.cp-lb-card, .cp-look, [data-no-lightbox]";
    const layer = document.createElement("div");
    layer.className = "mk-lightbox mk-scope";
    layer.setAttribute("hidden", "");
    layer.setAttribute("role", "dialog");
    layer.setAttribute("aria-modal", "true");
    layer.setAttribute("aria-label", word("photograph", "Photograph"));
    layer.innerHTML = '<button type="button" class="mk-lightbox__close" data-mk-lightbox-close><span class="mk-lightbox__sr">' + word("close", "Close") + '</span><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="1.5"></path></svg></button><button type="button" class="mk-lightbox__nav mk-lightbox__nav--prev" data-mk-lightbox-prev hidden><span class="mk-lightbox__sr">' + word("previous", "Previous") + '</span><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path d="M15 5L8 12l7 7" fill="none" stroke="currentColor" stroke-width="1.5"></path></svg></button><button type="button" class="mk-lightbox__nav mk-lightbox__nav--next" data-mk-lightbox-next hidden><span class="mk-lightbox__sr">' + word("next", "Next") + '</span><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="1.5"></path></svg></button><figure class="mk-lightbox__frame"><img class="mk-lightbox__img" alt="" /><figcaption class="mk-lightbox__caption" hidden></figcaption></figure><p class="mk-lightbox__count" hidden></p>';
    document.body.appendChild(layer);
    const img = qs(".mk-lightbox__img", layer);
    const captionEl = qs(".mk-lightbox__caption", layer);
    const countEl = qs(".mk-lightbox__count", layer);
    const prevBtn = qs("[data-mk-lightbox-prev]", layer);
    const nextBtn = qs("[data-mk-lightbox-next]", layer);
    let openerEl = null;
    let prevOverflow = "";
    let group = [];
    let index = 0;
    let touchX = 0;
    let touchY = 0;
    function isImageHref(href) {
      return /\.(jpe?g|png|gif|webp|avif|bmp)(\?|#|$)/i.test(
        href || ""
      );
    }
    function isDecorative(node) {
      if (!node || !node.closest) {
        return true;
      }
      if (node.closest('[aria-hidden="true"]')) {
        return true;
      }
      if (node.closest(skipSel)) {
        return true;
      }
      if (node.className && /logo/i.test(String(node.className))) {
        return true;
      }
      return false;
    }
    function largestSrc(photo) {
      if (!photo) {
        return "";
      }
      const hinted = photo.getAttribute("data-full") || photo.getAttribute("data-src-full") || "";
      if (hinted) {
        return hinted;
      }
      const set = photo.getAttribute("srcset") || "";
      let best = "";
      let bestW = 0;
      if (set) {
        set.split(",").forEach(function(part) {
          const bits = part.trim().split(/\s+/);
          const url = bits[0] || "";
          const w = parseInt(
            (bits[1] || "").replace("w", ""),
            10
          ) || 0;
          if (url && w >= bestW) {
            best = url;
            bestW = w;
          }
        });
      }
      return best || photo.currentSrc || photo.getAttribute("src") || "";
    }
    function triggerOf(el) {
      if (!el) {
        return null;
      }
      if (el.getAttribute && el.hasAttribute("data-lightbox")) {
        return el;
      }
      return el.closest ? el.closest("[data-lightbox]") : null;
    }
    function photoOf(el) {
      if (!el) {
        return null;
      }
      if (el.tagName === "IMG") {
        return el;
      }
      return el.querySelector ? el.querySelector("img") : null;
    }
    function srcOf(el) {
      const trigger = triggerOf(el) || el;
      const href = trigger.getAttribute && trigger.getAttribute("href") || "";
      if (href && (isImageHref(href) || trigger.hasAttribute("data-lightbox"))) {
        return href;
      }
      return largestSrc(photoOf(el) || photoOf(trigger));
    }
    function captionOf(el) {
      const trigger = triggerOf(el) || el;
      const fromAttr = trigger.getAttribute && trigger.getAttribute("data-lightbox-caption");
      if (fromAttr && fromAttr.trim()) {
        return fromAttr.trim();
      }
      const fig = trigger.closest ? trigger.closest("figure") : null;
      if (fig) {
        const cap = fig.querySelector("figcaption");
        if (cap && cap.textContent && cap.textContent.trim()) {
          return cap.textContent.trim();
        }
      }
      const child = photoOf(trigger);
      return child && child.getAttribute("alt") || "";
    }
    function collectGroup(el) {
      const trigger = triggerOf(el) || el;
      const root = trigger.closest && trigger.closest(
        "[data-lightbox-group], .mk-gallery, .mk-offering-gallery, .mk-portfolio-view__items, section, .mk-scope"
      ) || document;
      const nodes = qsa("[data-lightbox]", root).filter(
        function(node) {
          return !isDecorative(node) && srcOf(node);
        }
      );
      if (trigger && nodes.indexOf(trigger) === -1 && trigger.getAttribute && trigger.hasAttribute("data-lightbox")) {
        nodes.unshift(trigger);
      }
      return nodes.length ? nodes : trigger ? [trigger] : [];
    }
    function enhancePhotos() {
      qsa(".mk-scope img").forEach(function(photo) {
        if (photo.closest(".mk-lightbox") || photo.closest("[data-lightbox]") || isDecorative(photo)) {
          return;
        }
        const srcHint = photo.getAttribute("src") || "";
        if (/\.svg(\?|#|$)/i.test(srcHint)) {
          return;
        }
        const hintW = parseInt(
          photo.getAttribute("width") || "0",
          10
        );
        const hintH = parseInt(
          photo.getAttribute("height") || "0",
          10
        );
        if (hintW > 0 && hintW <= 72 || hintH > 0 && hintH <= 72) {
          return;
        }
        const link = photo.closest("a");
        if (link) {
          if (link.hasAttribute("data-lightbox") || isImageHref(link.getAttribute("href"))) {
            link.setAttribute("data-lightbox", "");
          }
          return;
        }
        const src = largestSrc(photo);
        if (!src) {
          return;
        }
        const wrap = document.createElement("a");
        wrap.href = src;
        wrap.setAttribute("data-lightbox", "");
        if (photo.parentNode) {
          photo.parentNode.insertBefore(wrap, photo);
          wrap.appendChild(photo);
        }
      });
    }
    function focusables() {
      return qsa(
        'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])',
        layer
      ).filter(function(el) {
        return !el.hasAttribute("hidden") && !el.disabled;
      });
    }
    function showFrame(i) {
      if (!group.length || !img) {
        return;
      }
      index = (i + group.length) % group.length;
      const el = group[index];
      const src = srcOf(el);
      var child = photoOf(el);
      var caption = captionOf(el);
      if (!src) {
        return;
      }
      img.classList.remove("is-ready");
      img.onload = function() {
        img.classList.add("is-ready");
      };
      img.src = src;
      img.alt = child && child.getAttribute("alt") || caption || "";
      if (captionEl) {
        captionEl.textContent = caption;
        if (caption) {
          captionEl.removeAttribute("hidden");
        } else {
          captionEl.setAttribute("hidden", "");
        }
      }
      const multi = group.length > 1;
      if (prevBtn) {
        if (multi) {
          prevBtn.removeAttribute("hidden");
        } else {
          prevBtn.setAttribute("hidden", "");
        }
      }
      if (nextBtn) {
        if (multi) {
          nextBtn.removeAttribute("hidden");
        } else {
          nextBtn.setAttribute("hidden", "");
        }
      }
      if (countEl) {
        countEl.textContent = multi ? index + 1 + " / " + group.length : "";
        if (multi) {
          countEl.removeAttribute("hidden");
        } else {
          countEl.setAttribute("hidden", "");
        }
      }
      layer.classList.toggle("is-single", !multi);
      layer.setAttribute(
        "aria-label",
        caption || word("photograph", "Photograph")
      );
    }
    function closeLb() {
      layer.setAttribute("hidden", "");
      layer.classList.remove("is-open");
      document.body.style.overflow = prevOverflow;
      if (img) {
        img.removeAttribute("src");
        img.classList.remove("is-ready");
      }
      if (openerEl && openerEl.focus) {
        openerEl.focus();
      }
      openerEl = null;
      group = [];
      index = 0;
    }
    function openLb(el) {
      const src = srcOf(el);
      if (!src || !img) {
        return;
      }
      openerEl = el;
      prevOverflow = document.body.style.overflow;
      group = collectGroup(el);
      const trigger = triggerOf(el) || el;
      index = group.indexOf(trigger);
      if (index < 0) {
        index = 0;
      }
      showFrame(index);
      layer.removeAttribute("hidden");
      layer.classList.add("is-open");
      document.body.style.overflow = "hidden";
      const closeBtn = qs("[data-mk-lightbox-close]", layer);
      if (closeBtn && closeBtn.focus) {
        closeBtn.focus();
      }
    }
    function step(delta) {
      if (group.length < 2) {
        return;
      }
      showFrame(index + delta);
    }
    enhancePhotos();
    document.addEventListener("click", function(e) {
      let trigger = e.target.closest("[data-lightbox]");
      if (!trigger) {
        const photo = e.target.closest(".mk-scope img");
        if (!photo || isDecorative(photo)) {
          return;
        }
        const parent = photo.closest("a");
        if (parent && !parent.hasAttribute("data-lightbox") && !isImageHref(parent.getAttribute("href"))) {
          return;
        }
        trigger = parent && parent.hasAttribute("data-lightbox") ? parent : photo;
      }
      if (!trigger || trigger.closest(".mk-lightbox")) {
        return;
      }
      e.preventDefault();
      openLb(trigger);
    });
    layer.addEventListener("click", function(e) {
      if (e.target.closest("[data-mk-lightbox-close]")) {
        closeLb();
        return;
      }
      if (e.target.closest("[data-mk-lightbox-prev]")) {
        step(-1);
        return;
      }
      if (e.target.closest("[data-mk-lightbox-next]")) {
        step(1);
        return;
      }
      if (e.target === layer || !e.target.closest(
        ".mk-lightbox__frame, .mk-lightbox__nav, .mk-lightbox__close"
      )) {
        closeLb();
      }
    });
    layer.addEventListener(
      "touchstart",
      function(e) {
        if (!e.changedTouches || !e.changedTouches[0]) {
          return;
        }
        touchX = e.changedTouches[0].clientX;
        touchY = e.changedTouches[0].clientY;
      },
      { passive: true }
    );
    layer.addEventListener(
      "touchend",
      function(e) {
        if (!layer.classList.contains("is-open") || !e.changedTouches || !e.changedTouches[0]) {
          return;
        }
        const dx = e.changedTouches[0].clientX - touchX;
        const dy = e.changedTouches[0].clientY - touchY;
        if (Math.abs(dx) < 48 || Math.abs(dx) < Math.abs(dy)) {
          return;
        }
        step(dx > 0 ? -1 : 1);
      },
      { passive: true }
    );
    document.addEventListener("keydown", function(e) {
      if (!layer.classList.contains("is-open")) {
        return;
      }
      if (e.key === "Escape") {
        closeLb();
        return;
      }
      if (e.key === "ArrowLeft") {
        e.preventDefault();
        step(-1);
        return;
      }
      if (e.key === "ArrowRight") {
        e.preventDefault();
        step(1);
        return;
      }
      if (e.key !== "Tab") {
        return;
      }
      const list = focusables();
      if (!list.length) {
        e.preventDefault();
        return;
      }
      const first = list[0];
      const last = list[list.length - 1];
      if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
      }
    });
  }
  function migrateAnnounceCookie(name, el) {
    const legacy = "mk_announce_dismissed";
    if ("mankai_announce_dismissed" !== name || !cookieHas(legacy)) {
      return;
    }
    if (!cookieHas(name)) {
      setCookie(name, el.getAttribute("data-mk-announce-days"));
    }
    document.cookie = legacy + "=; Path=/; Max-Age=0; SameSite=Lax";
  }
  function initAnnounce() {
    const boxes = qsa(".mk-announce");
    if (!boxes.length) {
      return;
    }
    const editing = document.body.classList.contains(
      "elementor-editor-active"
    );
    boxes.forEach(function(el) {
      const name = el.getAttribute("data-mk-announce-cookie") || "mankai_announce_dismissed";
      if (!editing) {
        migrateAnnounceCookie(name, el);
      }
      if (!editing && cookieHas(name)) {
        return;
      }
      el.removeAttribute("hidden");
      if (el.show && !el.open) {
        el.show();
      }
      const dismiss = qs("[data-mk-announce-dismiss]", el);
      if (!dismiss) {
        return;
      }
      dismiss.addEventListener("click", function() {
        if (el.close) {
          el.close();
        }
        el.setAttribute("hidden", "");
        if (!editing) {
          setCookie(
            name,
            el.getAttribute("data-mk-announce-days")
          );
        }
      });
    });
  }
  function initSliders() {
    qsa(".mk-slider[data-mk-slider]").forEach(bindOneSlider);
  }
  function initFaqs() {
    qsa(".mk-faq details").forEach(function(el) {
      const summary = qs("summary", el);
      if (!summary) {
        return;
      }
      function sync() {
        summary.setAttribute(
          "aria-expanded",
          el.open ? "true" : "false"
        );
      }
      sync();
      el.addEventListener("toggle", sync);
    });
  }
  function bindOneSlider(root) {
    if (root.getAttribute("data-mk-slider-init")) {
      return;
    }
    const track = qs(".mk-slider__track", root);
    const slides = track ? qsa(".mk-slider__slide", track) : [];
    if (!track || slides.length < 2) {
      return;
    }
    root.setAttribute("data-mk-slider-init", "1");
    if (reduce) {
      root.classList.add("is-reduced");
    }
    const prevBtn = qs(".mk-slider__btn--prev", root);
    const nextBtn = qs(".mk-slider__btn--next", root);
    const dotsWrap = qs(".mk-slider__dots", root);
    let live = qs(".mk-slider__live", root);
    let pauseBtn = qs("[data-mk-slider-pause]", root);
    let idx = 0, timer = 0, paused = false;
    const rawSpeed = root.getAttribute("data-autoplay");
    const speed = rawSpeed ? parseInt(rawSpeed, 10) || 0 : 0;
    if (!live) {
      live = document.createElement("div");
      live.className = "mk-slider__live";
      live.setAttribute("aria-live", "polite");
      live.setAttribute("aria-atomic", "true");
      root.insertBefore(live, root.firstChild);
    }
    if (speed > 0 && !pauseBtn) {
      pauseBtn = document.createElement("button");
      pauseBtn.type = "button";
      pauseBtn.className = "mk-slider__pause";
      pauseBtn.setAttribute("data-mk-slider-pause", "");
      pauseBtn.setAttribute("aria-pressed", "false");
      pauseBtn.textContent = word("pause", "Pause");
      root.appendChild(pauseBtn);
    }
    function slideWidth() {
      const s = slides[0], gap = parseFloat(getComputedStyle(track).gap || 0) || 0;
      return s ? s.offsetWidth + gap : root.offsetWidth || 300;
    }
    function maxIdx() {
      const w = slideWidth();
      const view = qs(".mk-slider__viewport", root) || track;
      return Math.max(
        0,
        slides.length - (w > 0 ? Math.max(1, Math.round(view.offsetWidth / w)) : 1)
      );
    }
    function announce() {
      if (!live) {
        return;
      }
      live.textContent = "Slide " + (idx + 1) + " of " + (maxIdx() + 1);
    }
    function go(i) {
      idx = Math.max(0, Math.min(i, maxIdx()));
      if (!reduce) {
        track.style.transform = "translateX(" + -idx * slideWidth() + "px)";
      }
      if (dotsWrap) {
        qsa(".mk-slider__dot", dotsWrap).forEach(function(d, di) {
          d.classList.toggle("mk-slider__dot--active", di === idx);
        });
      }
      announce();
    }
    function step(dir) {
      go(
        dir > 0 && idx >= maxIdx() ? 0 : dir < 0 && idx <= 0 ? maxIdx() : idx + dir
      );
    }
    function arm() {
      if (timer) {
        clearInterval(timer);
      }
      timer = speed > 0 && !reduce && !paused ? setInterval(function() {
        step(1);
      }, speed) : 0;
    }
    if (dotsWrap) {
      dotsWrap.textContent = "";
      for (let d = 0, n = maxIdx() + 1; d < n; d++) {
        const b = document.createElement("button");
        b.type = "button";
        b.className = "mk-slider__dot";
        b.addEventListener("click", function(ev) {
          go(
            [].indexOf.call(dotsWrap.children, ev.currentTarget)
          );
          arm();
        });
        dotsWrap.appendChild(b);
      }
    }
    if (prevBtn) {
      prevBtn.addEventListener("click", function() {
        step(-1);
        arm();
      });
    }
    if (nextBtn) {
      nextBtn.addEventListener("click", function() {
        step(1);
        arm();
      });
    }
    if (pauseBtn) {
      pauseBtn.addEventListener("click", function() {
        paused = !paused;
        pauseBtn.setAttribute(
          "aria-pressed",
          paused ? "true" : "false"
        );
        pauseBtn.textContent = paused ? word("play", "Play") : word("pause", "Pause");
        if (paused && timer) {
          clearInterval(timer);
          timer = 0;
        } else {
          arm();
        }
      });
    }
    root.setAttribute("tabindex", "0");
    root.addEventListener("keydown", function(e) {
      if (e.key === "ArrowLeft") {
        step(-1);
        arm();
        e.preventDefault();
      } else if (e.key === "ArrowRight") {
        step(1);
        arm();
        e.preventDefault();
      }
    });
    go(0);
    arm();
  }
  function initMarquees() {
    qsa("[data-mk-marquee]").forEach(function(root) {
      if (root.getAttribute("data-mk-marquee-init")) {
        return;
      }
      root.setAttribute("data-mk-marquee-init", "1");
      if (reduce) {
        root.classList.add("is-reduced");
        return;
      }
      const pauseBtn = qs("[data-mk-marquee-pause]", root);
      function setPaused(on) {
        if (on) {
          root.classList.add("is-paused");
        } else {
          root.classList.remove("is-paused");
        }
        if (pauseBtn) {
          pauseBtn.setAttribute(
            "aria-pressed",
            on ? "true" : "false"
          );
        }
      }
      root.addEventListener("mouseenter", function() {
        setPaused(true);
      });
      root.addEventListener("mouseleave", function() {
        setPaused(false);
      });
      root.addEventListener("focusin", function() {
        setPaused(true);
      });
      root.addEventListener("focusout", function(e) {
        if (!root.contains(e.relatedTarget)) {
          setPaused(false);
        }
      });
      if (pauseBtn) {
        pauseBtn.addEventListener("click", function() {
          setPaused(!root.classList.contains("is-paused"));
        });
      }
    });
  }
  function copyShareUrl(url, done) {
    if (navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext) {
      navigator.clipboard.writeText(url).then(done).catch(function() {
        copyShareUrlFallback(url, done);
      });
      return;
    }
    copyShareUrlFallback(url, done);
  }
  function copyShareUrlFallback(url, done) {
    const input = document.createElement("input");
    input.value = url;
    input.setAttribute("readonly", "");
    input.style.position = "absolute";
    input.style.left = "-9999px";
    document.body.appendChild(input);
    input.select();
    try {
      if (document.execCommand("copy")) {
        done();
      }
    } catch (err) {
    }
    document.body.removeChild(input);
  }
  function initShareCopy() {
    qsa(".mk-post-share__btn--copy").forEach(function(btn) {
      btn.addEventListener("click", function() {
        const url = btn.getAttribute("data-url") || "";
        const label = btn.querySelector("span");
        const original = label ? label.textContent : word("copyLink", "Copy link");
        if (!url) {
          return;
        }
        copyShareUrl(url, function() {
          if (label) {
            label.textContent = word("copied", "Copied!");
            window.setTimeout(function() {
              label.textContent = original;
            }, 2e3);
          }
        });
      });
    });
  }
  function initHeaderScroll() {
    const header = document.querySelector(".mk-header");
    var root = document.querySelector(".mk-site-header");
    if (!header) {
      return;
    }
    const threshold = 50;
    function announceHeight() {
      const bar = root || header;
      const h = bar.offsetHeight || 0;
      if (h > 0) {
        document.documentElement.style.setProperty(
          "--mk-header-main-h",
          h + "px"
        );
        if (bar.style) {
          bar.style.setProperty("--mk-header-main-h", h + "px");
        }
      }
    }
    function check() {
      const y = window.pageYOffset || document.documentElement.scrollTop;
      if (y > threshold) {
        header.classList.add("is-scrolled");
      } else {
        header.classList.remove("is-scrolled");
      }
      announceHeight();
    }
    window.addEventListener("scroll", check, { passive: true });
    window.addEventListener("resize", announceHeight);
    check();
  }
  function boot() {
    initDropdowns();
    initFilters();
    initLightbox();
    initAnnounce();
    initSliders();
    initFaqs();
    initMarquees();
    initShareCopy();
    initHeaderScroll();
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
