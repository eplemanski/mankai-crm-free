(function() {
  const months = window.mankaiMobileCal ? window.mankaiMobileCal.months : null;
  const kit = months ? months.kit : null;
  if (!kit || kit.viewport.hasAttribute("data-cpm-cal-swipe")) {
    return;
  }
  kit.viewport.setAttribute("data-cpm-cal-swipe", "1");
  const { viewport, track } = kit;
  const EDGE_PX = 16;
  const SLOP_PX = 10;
  const AXIS_RATIO = 1.8;
  const COMMIT_FRACTION = 0.25;
  const FLICK_SPEED = 0.5;
  const FLICK_MIN_PX = 20;
  const pointers = /* @__PURE__ */ new Set();
  let gesture = null;
  let suppressUntil = 0;
  function sample(g, e) {
    g.samples.push({ x: e.clientX, t: e.timeStamp });
    while (g.samples.length > 2 && e.timeStamp - g.samples[0].t > 120) {
      g.samples.shift();
    }
  }
  function speedOf(g, e) {
    const first = g.samples[0];
    const last = g.samples[g.samples.length - 1];
    if (e.timeStamp - last.t > 80) {
      return 0;
    }
    return (last.x - first.x) / Math.max(last.t - first.t, 16);
  }
  function snapBack(g, speed) {
    kit.slide(g.offset - g.width, -g.width, speed);
  }
  function release(g, e) {
    const speed = speedOf(g, e);
    const off = g.offset;
    const far = Math.abs(off) >= g.width * COMMIT_FRACTION;
    const fast = Math.abs(speed) >= FLICK_SPEED;
    const flick = fast && Math.abs(off) >= FLICK_MIN_PX && speed * off > 0;
    const calledOff = fast && speed * off < 0;
    if ((far || flick) && !calledOff) {
      kit.commit(off < 0 ? 1 : -1, off, Math.abs(speed));
      return;
    }
    snapBack(g, Math.abs(speed));
  }
  function startDrag(g, dx, e) {
    g.mode = "drag";
    g.dx0 = dx;
    g.width = viewport.getBoundingClientRect().width;
    months.dragging = true;
    track.style.transition = "none";
    try {
      viewport.setPointerCapture(e.pointerId);
    } catch {
    }
  }
  function decide(g, e) {
    const dx = e.clientX - g.x0;
    const across = Math.abs(dx);
    const down = Math.abs(e.clientY - g.y0);
    const farthest = Math.max(across, down);
    if (farthest < SLOP_PX) {
      return;
    }
    if (across >= AXIS_RATIO * down) {
      startDrag(g, dx, e);
    } else if (farthest >= SLOP_PX * 2.5) {
      g.mode = "ignore";
    }
  }
  function follow(g, dx) {
    g.offset = Math.max(-g.width, Math.min(g.width, dx - g.dx0));
    track.style.transform = "translate3d(" + (g.offset - g.width) + "px, 0, 0)";
  }
  function onDown(e) {
    if (e.pointerType === "mouse" && e.button !== 0) {
      return;
    }
    if (e.isPrimary) {
      if (gesture && gesture.mode === "drag") {
        months.dragging = false;
        snapBack(gesture, 0);
      }
      pointers.clear();
    }
    pointers.add(e.pointerId);
    if (pointers.size > 1) {
      if (gesture && gesture.mode === "drag") {
        months.dragging = false;
        snapBack(gesture, 0);
      }
      gesture = { mode: "ignore", id: -1 };
      return;
    }
    const sliding = kit.sliding();
    kit.finishSlide();
    const edge = document.documentElement.clientWidth - EDGE_PX;
    const blocked = kit.overlayOpen() || e.clientX < EDGE_PX || e.clientX > edge;
    gesture = {
      id: e.pointerId,
      x0: e.clientX,
      y0: e.clientY,
      mode: blocked ? "ignore" : "wait",
      samples: [{ x: e.clientX, t: e.timeStamp }],
      offset: 0,
      sliding
    };
    suppressUntil = sliding ? Infinity : 0;
  }
  function onMove(e) {
    if (!gesture || e.pointerId !== gesture.id) {
      return;
    }
    if (gesture.mode === "wait") {
      decide(gesture, e);
    }
    if (gesture.mode === "drag") {
      sample(gesture, e);
      follow(gesture, e.clientX - gesture.x0);
    }
  }
  function onUp(e) {
    pointers.delete(e.pointerId);
    const g = gesture;
    if (!g || e.pointerId !== g.id) {
      if (!pointers.size) {
        gesture = null;
      }
      return;
    }
    gesture = null;
    const later = window.performance.now() + 400;
    if (g.mode !== "drag") {
      suppressUntil = g.sliding ? later : 0;
      return;
    }
    months.dragging = false;
    suppressUntil = later;
    sample(g, e);
    if (e.type === "pointercancel") {
      snapBack(g, 0);
    } else {
      release(g, e);
    }
  }
  function onClick(e) {
    if (window.performance.now() < suppressUntil) {
      e.stopPropagation();
      e.preventDefault();
    }
  }
  viewport.addEventListener("pointerdown", onDown);
  viewport.addEventListener("pointermove", onMove);
  viewport.addEventListener("pointerup", onUp);
  viewport.addEventListener("pointercancel", onUp);
  viewport.addEventListener("click", onClick, true);
})();
