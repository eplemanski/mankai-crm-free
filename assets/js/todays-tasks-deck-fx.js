(function() {
  "use strict";
  const D = window.mankaiTasksDeck = window.mankaiTasksDeck || {};
  D.parts = D.parts || {};
  if (D.parts.fx || !D.parts.main) {
    return;
  }
  D.parts.fx = true;
  const { t, list, h, icon } = D;
  const ui = D.ui;
  const S = D.state;
  const F = D.fx = {};
  const COLORS = [
    "#1d4ed8",
    "#059669",
    "#d97706",
    "#6d28d9",
    "#dc2626",
    "#0369a1",
    "#be185d"
  ];
  const MODES = ["full", "calm", "off"];
  const STREAK_MARKS = [3, 5, 8, 10];
  let last = "";
  let fxHost = null;
  const pick = (items) => items[Math.floor(Math.random() * items.length)];
  F.mode = function() {
    const chosen = S.prefs && S.prefs.celebrate;
    if (MODES.indexOf(chosen) !== -1) {
      return chosen;
    }
    return D.reduced() ? "calm" : "full";
  };
  F.flair = function(state) {
    if (F.mode() !== "full") {
      return "";
    }
    const handled = state.done + state.later;
    if (state.batch >= 4 && handled === Math.floor(state.batch / 2)) {
      return t("halfway");
    }
    if (STREAK_MARKS.indexOf(state.streak) !== -1) {
      return t("streak", state.streak);
    }
    return Math.random() < 0.45 ? pick(list("flair")) : "";
  };
  F.bump = function(count, streak) {
    if (F.mode() !== "full" || D.reduced()) {
      return;
    }
    [count, streak.hidden ? null : streak].forEach(function(el) {
      if (el && el.animate) {
        el.animate(
          [
            { transform: "scale(1)" },
            {
              transform: "scale(1.22)",
              color: "#059669",
              offset: 0.35
            },
            { transform: "scale(1)" }
          ],
          { duration: 560, easing: "ease-out" }
        );
      }
    });
  };
  function layer() {
    if (!fxHost || !fxHost.isConnected) {
      fxHost = h("div", "cp-tasks-deck-fx", {
        attrs: { "aria-hidden": "true" }
      });
      ui.mount.append(fxHost);
    }
    return fxHost;
  }
  function origin(stage) {
    const r = (stage || ui.stage).getBoundingClientRect();
    return { x: r.left + r.width / 2, y: r.top + r.height * 0.5, r };
  }
  function confetti(stage, count) {
    const dpr = window.devicePixelRatio || 1;
    const W = window.innerWidth;
    const H = window.innerHeight;
    const cv = document.createElement("canvas");
    cv.width = W * dpr;
    cv.height = H * dpr;
    cv.className = "cp-tasks-deck-fx__canvas";
    layer().append(cv);
    const g = cv.getContext("2d");
    g.scale(dpr, dpr);
    const o = origin(stage);
    const bits = Array.from({ length: count }, function() {
      const a = -Math.PI / 2 + (Math.random() - 0.5) * Math.PI * 1.15;
      const s = 7 + Math.random() * 10;
      return {
        x: o.x,
        y: o.y,
        vx: Math.cos(a) * s,
        vy: Math.sin(a) * s,
        w: 6 + Math.random() * 6,
        hgt: 4 + Math.random() * 5,
        r: Math.random() * 6,
        vr: (Math.random() - 0.5) * 0.35,
        c: pick(COLORS),
        round: Math.random() < 0.3
      };
    });
    const t0 = window.performance.now();
    (function frame(now) {
      const e = now - t0;
      g.clearRect(0, 0, W, H);
      bits.forEach(function(p) {
        p.vy += 0.28;
        p.vx *= 0.985;
        p.vy *= 0.99;
        p.x += p.vx;
        p.y += p.vy;
        p.r += p.vr;
        g.globalAlpha = Math.max(0, 1 - e / 1500);
        g.fillStyle = p.c;
        g.save();
        g.translate(p.x, p.y);
        g.rotate(p.r);
        if (p.round) {
          g.beginPath();
          g.arc(0, 0, p.w / 2.4, 0, 6.3);
          g.fill();
        } else {
          g.fillRect(-p.w / 2, -p.hgt / 2, p.w, p.hgt);
        }
        g.restore();
      });
      if (e < 1500) {
        window.requestAnimationFrame(frame);
      } else {
        cv.remove();
      }
    })(t0);
  }
  function checkPop(stage) {
    const o = origin(stage);
    const pop = h("div", "cp-tasks-deck-pop", {
      kids: [icon("check", 54)]
    });
    pop.style.left = o.x + "px";
    pop.style.top = o.y + "px";
    layer().append(pop);
    pop.animate(
      [
        {
          transform: "translate(-50%, -50%) scale(0.3)",
          opacity: 0,
          easing: "cubic-bezier(0.2, 1.3, 0.4, 1)"
        },
        {
          transform: "translate(-50%, -50%) scale(1.12)",
          opacity: 1,
          offset: 0.35
        },
        {
          transform: "translate(-50%, -50%) scale(1)",
          opacity: 1,
          offset: 0.7
        },
        { transform: "translate(-50%, -50%) scale(1)", opacity: 0 }
      ],
      { duration: 850 }
    ).onfinish = () => pop.remove();
  }
  function sparkle() {
    const r = ui.progressText.getBoundingClientRect();
    const cx = r.left + r.width / 2;
    const cy = r.top + r.height / 2;
    for (let i = 0; i < 12; i++) {
      const a = i / 12 * 6.283 + Math.random() * 0.4;
      const d = 36 + Math.random() * 46;
      const star = h("span", "cp-tasks-deck-spark");
      star.style.left = cx - 10 + "px";
      star.style.top = cy - 10 + "px";
      star.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" fill="' + pick(["#d97706", "#1d4ed8", "#059669", "#6d28d9"]) + '"><path d="M12 2l2.4 7.6L22 12l-7.6 2.4L12 22l-2.4-7.6L2 12l7.6-2.4z"/></svg>';
      layer().append(star);
      star.animate(
        [
          {
            transform: "translate(0, 0) scale(0.4) rotate(0deg)",
            opacity: 1
          },
          {
            transform: "translate(" + Math.cos(a) * d + "px, " + Math.sin(a) * d + "px) scale(1.1) rotate(80deg)",
            opacity: 0
          }
        ],
        { duration: 800, easing: "ease-out" }
      ).onfinish = () => star.remove();
    }
  }
  function rise(stage) {
    const o = origin(stage);
    for (let i = 0; i < 9; i++) {
      const mark = h("span", "cp-tasks-deck-rise", {
        kids: [icon("check", 14)]
      });
      mark.style.left = o.r.left + 40 + Math.random() * (o.r.width - 80) + "px";
      mark.style.top = o.r.bottom - 30 + "px";
      mark.style.background = pick(COLORS);
      layer().append(mark);
      const dx = (Math.random() - 0.5) * 60;
      mark.animate(
        [
          { transform: "translate(0, 0) scale(0.5)", opacity: 0 },
          {
            transform: "translate(" + dx * 0.15 + "px, -30px) scale(0.9)",
            opacity: 1,
            offset: 0.15
          },
          {
            transform: "translate(" + dx + "px, -200px) scale(1)",
            opacity: 0
          }
        ],
        {
          duration: 1150,
          delay: i * 70,
          easing: "ease-out",
          fill: "backwards"
        }
      ).onfinish = () => mark.remove();
    }
  }
  const EFFECTS = {
    confetti: (stage) => confetti(stage, 56),
    checkPop,
    sparkle,
    rise
  };
  F.celebrate = function(stage) {
    if (F.mode() !== "full") {
      return;
    }
    const names = Object.keys(EFFECTS).filter(
      (name) => name !== last
    );
    last = pick(names);
    EFFECTS[last](stage);
  };
  F.finale = function() {
    if (F.mode() === "full") {
      confetti(ui.clear, 120);
    }
  };
})();
