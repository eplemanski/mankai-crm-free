(function() {
  function placeSingle(img, pos) {
    img.className = "cps-wm-studio__mark cps-wm-studio__mark--" + pos;
    img.style.left = "";
    img.style.right = "";
    img.style.top = "";
    img.style.bottom = "";
    img.style.transform = "";
  }
  function renderTiles(layer, stage, src, sizePct, spacingPct, angle, opacity) {
    layer.innerHTML = "";
    const wrap = document.createElement("div");
    wrap.className = "cps-wm-studio__tile-grid";
    wrap.style.opacity = String(
      Math.max(0, Math.min(100, opacity)) / 100
    );
    wrap.style.transform = "rotate(" + angle + "deg)";
    const w = stage.clientWidth || 480;
    const h = stage.clientHeight || 270;
    const markW = Math.max(24, w * sizePct / 100);
    const gap = Math.max(8, w * spacingPct / 100);
    const probe = new Image();
    probe.onload = function() {
      const ratio = probe.naturalHeight && probe.naturalWidth ? probe.naturalHeight / probe.naturalWidth : 0.45;
      const markH = markW * ratio;
      const stepX = markW + gap;
      const stepY = markH + gap;
      const overshoot = Math.max(markW, markH) * 1.4;
      for (let x = -overshoot; x < w + overshoot; x += stepX) {
        for (let y = -overshoot; y < h + overshoot; y += stepY) {
          const tile = document.createElement("img");
          tile.src = src;
          tile.alt = "";
          tile.className = "cps-wm-studio__tile";
          tile.style.width = markW + "px";
          tile.style.left = x + "px";
          tile.style.top = y + "px";
          wrap.appendChild(tile);
        }
      }
    };
    probe.src = src;
    layer.appendChild(wrap);
  }
  function showValues(opacity, sizePct, angle, spacing) {
    const opacityVal = document.getElementById("cps-wm-opacity-val");
    const sizeVal = document.getElementById("cps-wm-size-val");
    const angleVal = document.getElementById("cps-wm-tile-angle-val");
    const spacingVal = document.getElementById("cps-wm-tile-spacing-val");
    if (opacityVal) {
      opacityVal.textContent = opacity + "%";
    }
    if (sizeVal) {
      sizeVal.textContent = sizePct + "%";
    }
    if (angleVal) {
      angleVal.textContent = angle + "\xB0";
    }
    if (spacingVal) {
      spacingVal.textContent = spacing + "%";
    }
  }
  function renderSingle(layer, src, sizePct, opacity, pos) {
    layer.innerHTML = "";
    const img = document.createElement("img");
    img.src = src;
    img.alt = "";
    img.style.width = sizePct + "%";
    img.style.opacity = String(
      Math.max(0, Math.min(100, opacity)) / 100
    );
    placeSingle(img, pos);
    layer.appendChild(img);
  }
  function start() {
    const studio = document.getElementById("cps-wm-studio");
    const stage = document.getElementById("cps-wm-live-stage");
    const layer = document.getElementById("cps-wm-live-layer");
    const opacityEl = document.getElementById("cps-wm-opacity");
    const sizeEl = document.getElementById("cps-wm-size");
    if (!studio || !stage || !layer || !opacityEl || !sizeEl) {
      return null;
    }
    const emptyEl = document.getElementById("cps-wm-live-empty");
    const opts = document.getElementById("cps-wm-tile-opts");
    const angleEl = document.getElementById("cps-wm-tile-angle");
    const spacingEl = document.getElementById("cps-wm-tile-spacing");
    function currentPos() {
      const checked = studio.querySelector(
        "input[data-cps-wm-pos]:checked"
      );
      return checked ? checked.value : "center";
    }
    function markUrl() {
      var custom = (studio.getAttribute("data-wm-mark") || "").trim();
      if (custom) {
        return custom;
      }
      return (studio.getAttribute("data-wm-fallback") || "").trim();
    }
    function hasCustomMark() {
      return !!(studio.getAttribute("data-wm-mark") || "").trim();
    }
    function syncPosUi(pos) {
      if (opts) {
        opts.hidden = pos !== "tiled";
      }
    }
    function syncLivePreview() {
      const pos = currentPos();
      const opacity = parseInt(opacityEl.value, 10) || 0;
      const sizePct = parseInt(sizeEl.value, 10) || 40;
      const angle = angleEl ? parseInt(angleEl.value, 10) || 0 : 0;
      const spacing = spacingEl ? parseInt(spacingEl.value, 10) || 15 : 15;
      const src = markUrl();
      showValues(opacity, sizePct, angle, spacing);
      syncPosUi(pos);
      if (emptyEl) {
        emptyEl.hidden = hasCustomMark();
      }
      stage.classList.toggle(
        "cps-wm-studio__stage--fallback",
        !hasCustomMark()
      );
      if (!src) {
        layer.innerHTML = "";
        return;
      }
      if (pos === "tiled") {
        renderTiles(
          layer,
          stage,
          src,
          sizePct,
          spacing,
          angle,
          opacity
        );
        return;
      }
      renderSingle(layer, src, sizePct, opacity, pos);
    }
    studio.querySelectorAll("input[data-cps-wm-pos]").forEach(function(input) {
      input.addEventListener("change", syncLivePreview);
    });
    studio.querySelectorAll("[data-cps-wm-live]").forEach(function(input) {
      input.addEventListener("input", syncLivePreview);
      input.addEventListener("change", syncLivePreview);
    });
    window.mankaiSettingsSetWmMarkUrl = function(url) {
      studio.setAttribute("data-wm-mark", url || "");
      syncLivePreview();
    };
    const watch = window.ResizeObserver ? new ResizeObserver(syncLivePreview) : null;
    if (watch) {
      watch.observe(stage);
    }
    syncLivePreview();
    return function stop() {
      if (watch) {
        watch.disconnect();
      }
    };
  }
  (window.mankaiPageScripts = window.mankaiPageScripts || {}).settingsWatermark = start;
  if (!window.mankaiSettingsWatermarkBooted && window.mankaiSettingsWatermark) {
    window.mankaiSettingsWatermarkBooted = true;
    start();
  }
})();
