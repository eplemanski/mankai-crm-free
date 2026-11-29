(function() {
  "use strict";
  const HANDLE = "mankai-gallery-editor-lightbox";
  const parts = window.MankaiGalleryEditorParts = window.MankaiGalleryEditorParts || {};
  if (parts[HANDLE]) {
    return;
  }
  let running = false;
  let data = {};
  let T = {};
  const ARROW = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M15 18l-6-6 6-6"/></svg>';
  let ui = null;
  let items = [];
  let at = -1;
  let opener = null;
  function fmt(pattern, ...args) {
    let i = 0;
    return String(pattern || "").replace(
      /%(?:(\d)\$)?d/g,
      (m, n) => String(args[n ? parseInt(n, 10) - 1 : i++])
    );
  }
  function itemOf(tile) {
    const video = "video" === tile.getAttribute("data-kind");
    const img = tile.querySelector(".cp-g-thumb__media img");
    const view = tile.getAttribute("data-view") || (img ? img.src : "");
    return {
      tile,
      video,
      src: video ? tile.getAttribute("data-stream") || "" : view,
      poster: view,
      name: tile.getAttribute("title") || ""
    };
  }
  function build() {
    if (ui) {
      return ui;
    }
    const root = document.createElement("div");
    root.className = "cp-g-lightbox";
    root.hidden = true;
    root.innerHTML = '<div class="cp-g-lightbox__sheet" role="dialog" aria-modal="true" aria-labelledby="cp-g-lightbox-title"><div class="cp-g-lightbox__head"><h2 class="cp-g-lightbox__title" id="cp-g-lightbox-title"></h2><span class="cp-g-lightbox__count" aria-live="polite"></span><button type="button" class="cp-g-lightbox__close" data-lb-close><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M18 6L6 18M6 6l12 12"/></svg></button></div><div class="cp-g-lightbox__stage"><img class="cp-g-lightbox__img" alt="" /><video class="cp-g-lightbox__video" controls playsinline preload="metadata" hidden></video><button type="button" class="cp-g-lightbox__nav cp-g-lightbox__nav--prev" data-lb-step="-1">' + ARROW + '</button><button type="button" class="cp-g-lightbox__nav cp-g-lightbox__nav--next" data-lb-step="1">' + ARROW + "</button></div></div>";
    document.body.appendChild(root);
    ui = {
      root,
      title: root.querySelector(".cp-g-lightbox__title"),
      count: root.querySelector(".cp-g-lightbox__count"),
      close: root.querySelector(".cp-g-lightbox__close"),
      img: root.querySelector(".cp-g-lightbox__img"),
      video: root.querySelector(".cp-g-lightbox__video"),
      prev: root.querySelector(".cp-g-lightbox__nav--prev"),
      next: root.querySelector(".cp-g-lightbox__nav--next")
    };
    ui.close.setAttribute("aria-label", T.close || "Close");
    ui.prev.setAttribute("aria-label", T.prev || "Previous");
    ui.next.setAttribute("aria-label", T.next || "Next");
    root.addEventListener("click", (e) => {
      const stepBtn = e.target.closest("[data-lb-step]");
      if (stepBtn) {
        step(parseInt(stepBtn.getAttribute("data-lb-step"), 10));
      } else if (e.target === root || e.target.closest("[data-lb-close]")) {
        close();
      }
    });
    return ui;
  }
  function onKey(e) {
    if ("Tab" === e.key) {
      trap(e);
      return;
    }
    if ("Escape" === e.key) {
      e.preventDefault();
      e.stopPropagation();
      close();
      return;
    }
    if (e.target && "VIDEO" === e.target.tagName) {
      return;
    }
    if ("ArrowLeft" === e.key || "ArrowRight" === e.key) {
      e.preventDefault();
      step("ArrowLeft" === e.key ? -1 : 1);
    }
  }
  function trap(e) {
    const stops = Array.from(
      ui.root.querySelectorAll("button, video[controls]")
    ).filter((el) => !el.hidden && null !== el.offsetParent);
    if (!stops.length) {
      return;
    }
    const first = stops[0];
    const last = stops[stops.length - 1];
    const active = ui.root.ownerDocument.activeElement;
    if (!ui.root.contains(active)) {
      e.preventDefault();
      (e.shiftKey ? last : first).focus();
    } else if (e.shiftKey && active === first) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && active === last) {
      e.preventDefault();
      first.focus();
    }
  }
  function stopVideo() {
    if (!ui) {
      return;
    }
    ui.video.pause();
    ui.video.removeAttribute("src");
    ui.video.removeAttribute("poster");
    ui.video.load();
    ui.video.hidden = true;
  }
  function show(index, play) {
    const n = items.length;
    at = (index % n + n) % n;
    const item = items[at];
    stopVideo();
    ui.title.textContent = item.name;
    ui.count.textContent = fmt(T.of || "%1$d / %2$d", at + 1, n);
    ui.prev.hidden = n < 2;
    ui.next.hidden = n < 2;
    if (item.video) {
      ui.img.hidden = true;
      ui.img.removeAttribute("src");
      ui.video.hidden = false;
      ui.video.poster = item.poster;
      ui.video.src = item.src;
      if (play) {
        const playing = ui.video.play();
        if (playing && playing.catch) {
          playing.catch(() => {
          });
        }
      }
    } else {
      ui.img.hidden = false;
      ui.img.alt = item.name;
      ui.img.src = item.src;
    }
    [at + 1, at - 1].forEach((k) => {
      const near = items[(k + n) % n];
      if (near && !near.video && near.src) {
        new window.Image().src = near.src;
      }
    });
  }
  function step(delta) {
    if (items.length > 1) {
      show(at + delta, false);
    }
  }
  function open(tile, opts) {
    const options = opts || {};
    items = Array.from(
      document.querySelectorAll("#cp-g-image-grid .cp-g-thumb")
    ).map(itemOf).filter((item) => item.src);
    const index = items.findIndex((item) => item.tile === tile);
    if (index < 0) {
      return;
    }
    build();
    opener = options.opener || tile;
    ui.root.hidden = false;
    document.documentElement.classList.add("cp-g-lightbox-open");
    show(index, !!options.play);
    document.addEventListener("keydown", onKey, true);
    ui.close.focus();
  }
  function close() {
    if (!ui || ui.root.hidden) {
      return;
    }
    stopVideo();
    ui.img.removeAttribute("src");
    ui.root.hidden = true;
    document.documentElement.classList.remove("cp-g-lightbox-open");
    if (opener && opener.focus) {
      opener.focus();
    }
    opener = null;
    document.removeEventListener("keydown", onKey, true);
  }
  function onClick(e) {
    const target = e.target;
    if (!target || !target.closest) {
      return;
    }
    const tool = target.closest("[data-cp-g-view]");
    const tile = target.closest("#cp-g-image-grid .cp-g-thumb");
    if (!tile || !tool && target.closest("button, a, input")) {
      return;
    }
    e.preventDefault();
    open(tile, {
      play: "video" === tile.getAttribute("data-kind"),
      // A tile can't take focus; its View tool can (it shows the tools while focused).
      opener: tool || tile.querySelector("[data-cp-g-view]") || tile
    });
  }
  function start() {
    if (running) {
      return;
    }
    running = true;
    data = window.mankaiGalleryLightbox || {};
    T = data.i18n || {};
    document.addEventListener("click", onClick);
    window.mankaiGalleryLightbox = Object.assign(data, { open, close });
  }
  function stop() {
    if (!running) {
      return;
    }
    running = false;
    close();
    document.removeEventListener("click", onClick);
    document.removeEventListener("keydown", onKey, true);
    if (ui) {
      ui.root.remove();
      ui = null;
    }
    items = [];
    at = -1;
    if (window.mankaiGalleryLightbox === data) {
      delete data.open;
      delete data.close;
    }
  }
  parts[HANDLE] = { start, stop, running: () => running };
  start();
})();
