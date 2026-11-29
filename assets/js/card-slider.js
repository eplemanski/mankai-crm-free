(function() {
  if (window.mankaiCardSlider) {
    window.mankaiCardSlider.scan(document);
    return;
  }
  const reduce = window.matchMedia("(prefers-reduced-motion: reduce)");
  function slides(s) {
    return Array.prototype.filter.call(s.track.children, function(el) {
      return el.classList.contains("cp-card-slider__slide");
    });
  }
  function measure(s) {
    const list = slides(s);
    if (!list.length || !s.track.clientWidth) {
      return false;
    }
    const gap = parseFloat(window.getComputedStyle(s.track).columnGap) || 0;
    const step = list[0].offsetWidth + gap;
    const room = list[0].offsetWidth * list.length + gap * (list.length - 1);
    const view = Math.min(room, s.track.clientWidth);
    const max = s.track.scrollWidth - s.track.clientWidth;
    s.perView = Math.max(1, Math.round((view + gap) / step));
    s.lefts = [];
    list.forEach(function(slide, i) {
      const starts = i % s.perView === 0;
      slide.toggleAttribute("data-snap", starts);
      if (starts) {
        s.lefts.push(
          Math.min(max, slide.offsetLeft - list[0].offsetLeft)
        );
      }
    });
    s.root.classList.add("is-measured");
    return true;
  }
  function nearest(s, left) {
    let best = 0;
    s.lefts.forEach(function(at, i) {
      if (Math.abs(at - left) < Math.abs(s.lefts[best] - left)) {
        best = i;
      }
    });
    return best;
  }
  function paintDots(s) {
    const pages = s.lefts.length;
    const label = s.root.getAttribute("data-page-label") || "%1$s / %2$s";
    if (s.dots.children.length !== pages) {
      s.dots.textContent = "";
      for (let i = 0; i < pages; i++) {
        const dot = document.createElement("button");
        dot.type = "button";
        dot.className = "cp-card-slider__dot";
        dot.setAttribute("data-cp-card-slider-dot", String(i));
        s.dots.appendChild(dot);
      }
    }
    Array.prototype.forEach.call(s.dots.children, function(dot, i) {
      dot.setAttribute(
        "aria-label",
        label.replace("%1$s", String(i + 1)).replace("%2$s", String(pages))
      );
      if (i === s.page) {
        dot.setAttribute("aria-current", "true");
      } else {
        dot.removeAttribute("aria-current");
      }
      dot.tabIndex = i === s.page ? 0 : -1;
    });
    s.prev.disabled = s.page <= 0;
    s.next.disabled = s.page >= pages - 1;
    s.nav.hidden = pages < 2;
    s.root.classList.toggle("is-paged", pages > 1);
  }
  function sync(s) {
    if (s.drag || s.root.classList.contains("is-gliding")) {
      return;
    }
    s.page = nearest(s, s.track.scrollLeft);
    paintDots(s);
  }
  function release(s) {
    window.clearTimeout(s.settle);
    s.root.classList.remove("is-gliding");
    sync(s);
  }
  function go(s, page, instant) {
    s.page = Math.max(0, Math.min(s.lefts.length - 1, page));
    paintDots(s);
    const left = s.lefts[s.page];
    if (Math.abs(s.track.scrollLeft - left) < 1) {
      release(s);
      return;
    }
    if (instant || reduce.matches) {
      s.track.scrollLeft = left;
      release(s);
      return;
    }
    s.root.classList.add("is-gliding");
    s.track.scrollTo({ left, behavior: "smooth" });
    s.settle = window.setTimeout(function() {
      release(s);
    }, 700);
  }
  function relayout(s) {
    const page = s.page;
    if (!measure(s)) {
      return;
    }
    if (s.shown) {
      go(s, Math.min(page, s.lefts.length - 1), true);
      return;
    }
    s.shown = true;
    const current = slides(s).findIndex(function(slide) {
      return slide.hasAttribute("data-cp-slide-current") || !!slide.querySelector("input:checked");
    });
    go(s, current > 0 ? Math.floor(current / s.perView) : 0, true);
  }
  function settleDrag(s, drag) {
    const moved = s.track.scrollLeft - drag.left;
    const flick = Math.abs(drag.speed) > 0.35 && Math.sign(-drag.speed) === Math.sign(moved);
    let page = nearest(s, s.track.scrollLeft);
    if (Math.abs(moved) > s.track.clientWidth * 0.12 || flick) {
      page = moved > 0 ? Math.max(page, drag.page + 1) : Math.min(page, drag.page - 1);
    }
    s.root.classList.remove("is-dragging");
    s.root.classList.add("is-gliding");
    s.swallowClick = true;
    window.setTimeout(function() {
      s.swallowClick = false;
    }, 0);
    go(s, page);
  }
  function onPointerMove(s, event) {
    const drag = s.drag;
    if (!drag || event.pointerId !== drag.id) {
      return;
    }
    const dx = event.clientX - drag.x;
    if (!drag.moved) {
      if (Math.abs(dx) < 6) {
        return;
      }
      drag.moved = true;
      s.root.classList.add("is-dragging");
      s.track.setPointerCapture(event.pointerId);
    }
    const dt = event.timeStamp - drag.lastT;
    if (dt > 0) {
      drag.speed = (event.clientX - drag.lastX) / dt;
    }
    drag.lastX = event.clientX;
    drag.lastT = event.timeStamp;
    s.track.scrollLeft = drag.left - dx;
  }
  function bindDrag(s) {
    s.track.addEventListener("mousedown", function(event) {
      const field = event.target.closest("input, textarea, select");
      if (0 === event.button && s.lefts.length > 1 && !field) {
        event.preventDefault();
      }
    });
    s.track.addEventListener("pointerdown", function(event) {
      if ("mouse" !== event.pointerType || 0 !== event.button || s.lefts.length < 2) {
        return;
      }
      release(s);
      const at = {
        x: event.clientX,
        left: s.track.scrollLeft,
        page: s.page
      };
      s.drag = Object.assign(at, {
        id: event.pointerId,
        moved: false,
        lastX: event.clientX,
        lastT: event.timeStamp,
        speed: 0
      });
    });
    s.track.addEventListener("pointermove", function(event) {
      onPointerMove(s, event);
    });
    function end(event) {
      const drag = s.drag;
      if (drag && event.pointerId === drag.id) {
        s.drag = null;
        if (drag.moved) {
          settleDrag(s, drag);
        }
      }
    }
    s.track.addEventListener("pointerup", end);
    s.track.addEventListener("pointercancel", end);
    s.track.addEventListener("dragstart", function(event) {
      event.preventDefault();
    });
    s.root.addEventListener(
      "click",
      function(event) {
        if (s.swallowClick) {
          s.swallowClick = false;
          event.preventDefault();
          event.stopPropagation();
        }
      },
      true
    );
  }
  function bindNav(s) {
    s.prev.addEventListener("click", function() {
      go(s, s.page - 1);
    });
    s.next.addEventListener("click", function() {
      go(s, s.page + 1);
    });
    s.dots.addEventListener("click", function(event) {
      const dot = event.target.closest("[data-cp-card-slider-dot]");
      if (dot) {
        go(
          s,
          Number(dot.getAttribute("data-cp-card-slider-dot"))
        );
      }
    });
    s.nav.addEventListener("keydown", function(event) {
      const last = s.lefts.length - 1;
      const moves = {
        ArrowLeft: s.page - 1,
        ArrowRight: s.page + 1,
        Home: 0,
        End: last
      };
      if (!(event.key in moves)) {
        return;
      }
      event.preventDefault();
      go(s, moves[event.key]);
      if (event.target.closest("[data-cp-card-slider-dot]")) {
        s.dots.children[s.page].focus();
      }
    });
  }
  function bindTrack(s) {
    s.track.addEventListener(
      "scroll",
      function() {
        window.requestAnimationFrame(function() {
          sync(s);
        });
      },
      { passive: true }
    );
    s.track.addEventListener("scrollend", function() {
      if (!s.drag && s.root.classList.contains("is-gliding")) {
        release(s);
      }
    });
    s.track.addEventListener("focusin", function(event) {
      const index = slides(s).indexOf(
        event.target.closest(".cp-card-slider__slide")
      );
      if (index < 0 || s.drag) {
        return;
      }
      const page = Math.min(
        s.lefts.length - 1,
        Math.floor(index / s.perView)
      );
      if (Math.abs(s.track.scrollLeft - s.lefts[page]) > 1) {
        go(s, page);
      }
    });
  }
  function setup(root) {
    const s = {
      root,
      track: root.querySelector("[data-cp-card-slider-track]"),
      nav: root.querySelector("[data-cp-card-slider-nav]"),
      dots: root.querySelector("[data-cp-card-slider-dots]"),
      prev: root.querySelector("[data-cp-card-slider-prev]"),
      next: root.querySelector("[data-cp-card-slider-next]"),
      lefts: [0],
      perView: 1,
      page: 0,
      drag: null,
      settle: 0,
      shown: false,
      swallowClick: false
    };
    if (root.mankaiCardSlider || !s.track || !s.nav || !s.dots || !s.prev || !s.next) {
      return;
    }
    root.mankaiCardSlider = s;
    bindDrag(s);
    bindNav(s);
    bindTrack(s);
    if ("ResizeObserver" in window) {
      new window.ResizeObserver(function() {
        relayout(s);
      }).observe(s.track);
    } else {
      window.addEventListener("resize", function() {
        relayout(s);
      });
    }
    relayout(s);
  }
  function scan(scope) {
    (scope || document).querySelectorAll("[data-cp-card-slider]").forEach(setup);
  }
  window.mankaiCardSlider = { scan };
  if ("loading" === document.readyState) {
    document.addEventListener("DOMContentLoaded", function() {
      scan(document);
    });
  } else {
    scan(document);
  }
})();
