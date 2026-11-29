(function() {
  if (window.mankaiFilesThumbsReady) {
    return;
  }
  window.mankaiFilesThumbsReady = true;
  const cfg = window.mankaiFilesThumbs || {};
  if (!cfg.ajaxUrl || !window.fetch) {
    return;
  }
  const KEY = "cpFilesThumb:";
  const waiting = /* @__PURE__ */ new Map();
  let timer = 0;
  function kept(id) {
    try {
      return window.sessionStorage.getItem(KEY + id) || "";
    } catch {
      return "";
    }
  }
  function keep(id, uri) {
    try {
      window.sessionStorage.setItem(KEY + id, uri);
    } catch {
    }
  }
  function forget(id) {
    try {
      window.sessionStorage.removeItem(KEY + id);
    } catch {
    }
  }
  function show(frame, uri) {
    if (!uri || frame.querySelector("img")) {
      return;
    }
    const img = document.createElement("img");
    img.alt = "";
    img.decoding = "async";
    const drop = function() {
      img.remove();
      frame.classList.remove("has-picture");
      forget(frame.getAttribute("data-cp-files-thumb"));
    };
    img.addEventListener("error", drop);
    img.addEventListener("load", function() {
      if (Math.min(img.naturalWidth, img.naturalHeight) < 24) {
        drop();
      }
    });
    img.src = uri;
    frame.appendChild(img);
    frame.classList.add("has-picture");
  }
  function fetchBatch() {
    timer = 0;
    const ids = Array.from(waiting.keys()).slice(
      0,
      Number(cfg.batch) || 60
    );
    if (!ids.length) {
      return;
    }
    const frames = ids.map(function(id) {
      const list = waiting.get(id);
      waiting.delete(id);
      return [id, list];
    });
    const body = new URLSearchParams();
    body.append("action", cfg.action);
    body.append("nonce", cfg.nonce);
    ids.forEach(function(id) {
      body.append("ids[]", id);
    });
    window.fetch(cfg.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then(function(response) {
      return response.json();
    }).then(function(json) {
      const thumbs = json && json.success && json.data && json.data.thumbs || {};
      frames.forEach(function(pair) {
        const uri = thumbs[pair[0]];
        if (uri) {
          keep(pair[0], uri);
          pair[1].forEach(function(frame) {
            show(frame, uri);
          });
        }
      });
    }).catch(function() {
    }).finally(function() {
      if (waiting.size) {
        later();
      }
    });
  }
  function later() {
    if (!timer) {
      timer = window.setTimeout(fetchBatch, 60);
    }
  }
  function want(frame) {
    const id = frame.getAttribute("data-cp-files-thumb");
    if (!id || frame.querySelector("img")) {
      return;
    }
    const uri = kept(id);
    if (uri) {
      show(frame, uri);
      return;
    }
    if (!waiting.has(id)) {
      waiting.set(id, []);
    }
    waiting.get(id).push(frame);
    later();
  }
  const seen = "IntersectionObserver" in window ? new window.IntersectionObserver(
    function(entries) {
      entries.forEach(function(entry) {
        if (entry.isIntersecting) {
          seen.unobserve(entry.target);
          want(entry.target);
        }
      });
    },
    { rootMargin: "240px" }
  ) : null;
  function scan(root) {
    (root || document).querySelectorAll("[data-cp-files-thumb]").forEach(function(frame) {
      if (seen) {
        seen.observe(frame);
      } else {
        want(frame);
      }
    });
  }
  window.mankaiFilesThumbsScan = scan;
  scan(document);
  document.addEventListener("cp:live-swap", function() {
    scan(document);
  });
})();
