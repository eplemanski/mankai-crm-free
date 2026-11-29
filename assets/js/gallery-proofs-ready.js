(function() {
  const HANDLE = "mankai-gallery-proofs-ready";
  const parts = window.MankaiGalleryEditorParts = window.MankaiGalleryEditorParts || {};
  if (parts[HANDLE]) {
    return;
  }
  let running = false;
  let cfg = {};
  const offs = [];
  function post(action) {
    const body = new FormData();
    body.append("action", action);
    body.append("nonce", cfg.nonce || "");
    body.append("gallery_id", String(cfg.galleryId || 0));
    return fetch(cfg.ajaxUrl, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then((response) => response.json());
  }
  function replaceLine(html) {
    const line = document.querySelector("[data-cp-proofs]");
    if (!line || "string" !== typeof html) {
      return;
    }
    if ("" === html) {
      line.remove();
      return;
    }
    line.outerHTML = html;
  }
  function watchSwitch() {
    const toggle = document.getElementById("cp-gs-published-toggle");
    const card = document.getElementById("cp-g-vis-card");
    if (!toggle || !card || !window.MutationObserver) {
      return;
    }
    let waiting = false;
    const onChange = () => {
      waiting = true;
    };
    toggle.addEventListener("change", onChange);
    const watch = new window.MutationObserver(() => {
      if (!waiting || card.classList.contains("is-saving")) {
        return;
      }
      waiting = false;
      post("mankai_gallery_proofs_ready_status").then((resp) => {
        if (resp && resp.success && resp.data) {
          replaceLine(resp.data.html);
        }
      }).catch(() => {
      });
    });
    watch.observe(card, {
      attributes: true,
      attributeFilter: ["class"]
    });
    offs.push(() => {
      toggle.removeEventListener("change", onChange);
      watch.disconnect();
    });
  }
  function onLine(event) {
    replaceLine(event.detail ? event.detail.html : null);
  }
  function start() {
    if (running) {
      return;
    }
    running = true;
    cfg = window.mankaiGalleryProofsReady || {};
    document.addEventListener("cp-gallery-proofs-line", onLine);
    offs.push(
      () => document.removeEventListener("cp-gallery-proofs-line", onLine)
    );
    watchSwitch();
  }
  function stop() {
    running = false;
    offs.splice(0).forEach((off) => off());
  }
  parts[HANDLE] = { start, stop, running: () => running };
  start();
})();
