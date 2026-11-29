(function() {
  const HANDLE = "mankai-gallery-editor-cover";
  const parts = window.MankaiGalleryEditorParts = window.MankaiGalleryEditorParts || {};
  if (parts[HANDLE]) {
    return;
  }
  let running = false;
  let cfg = {};
  let T = {};
  let overlay = null;
  let grid = null;
  let box = null;
  const offs = [];
  const on = (target, type, handler, options) => {
    target.addEventListener(type, handler, options);
    offs.push(() => target.removeEventListener(type, handler, options));
  };
  function close() {
    overlay.hidden = true;
    grid.textContent = "";
    document.removeEventListener("keydown", onKey, true);
    box.focus();
  }
  function onKey(event) {
    if ("Escape" === event.key) {
      event.preventDefault();
      event.stopPropagation();
      close();
    }
  }
  function choice(tile) {
    const picture = tile.querySelector("img");
    if (!picture || !picture.getAttribute("src")) {
      return null;
    }
    const name = tile.getAttribute("title") || "";
    const item = document.createElement("li");
    const button = document.createElement("button");
    const img = document.createElement("img");
    button.type = "button";
    button.className = "cp-g-cover-picker__item";
    button.setAttribute(
      "aria-label",
      (T.use || "%s").replace("%s", name)
    );
    button.title = name;
    img.src = picture.getAttribute("src");
    img.alt = "";
    img.loading = "lazy";
    img.decoding = "async";
    button.appendChild(img);
    if (tile.classList.contains("is-cover")) {
      const mark = document.createElement("span");
      mark.className = "cp-g-cover-picker__current";
      mark.textContent = T.current || "";
      button.classList.add("is-current");
      button.setAttribute("aria-pressed", "true");
      button.appendChild(mark);
    }
    button.addEventListener("click", () => {
      const star = tile.querySelector(".cp-g-thumb__tool--cover") || tile;
      close();
      if (window.mankaiGSetCover) {
        window.mankaiGSetCover(
          cfg.galleryId,
          parseInt(tile.getAttribute("data-att-id") || "0", 10) || 0,
          star,
          parseInt(
            tile.getAttribute("data-blob-id") || "0",
            10
          ) || 0
        );
      }
    });
    item.appendChild(button);
    return item;
  }
  function open() {
    const tiles = document.querySelectorAll(
      "#cp-g-image-grid .cp-g-thumb"
    );
    grid.textContent = "";
    tiles.forEach((tile) => {
      const item = choice(tile);
      if (item) {
        grid.appendChild(item);
      }
    });
    if (!grid.children.length) {
      if (window.mankaiPortalToast && window.mankaiPortalToast.show) {
        window.mankaiPortalToast.show({
          variant: "error",
          title: T.error || "",
          message: T.noPhotos || ""
        });
      }
      return;
    }
    overlay.hidden = false;
    document.addEventListener("keydown", onKey, true);
    (grid.querySelector(".is-current") || grid.querySelector("button")).focus();
  }
  function start() {
    if (running) {
      return;
    }
    cfg = window.mankaiGalleryEditorCover || {};
    T = cfg.i18n || {};
    overlay = document.getElementById("cp-g-cover-picker");
    grid = document.getElementById("cp-g-cover-picker-grid");
    box = document.getElementById("cp-gs-cover-preview");
    if (!overlay || !grid || !box) {
      return;
    }
    running = true;
    (document.getElementById("cp-portal-dialog-host") || document.body).appendChild(overlay);
    on(box, "click", (event) => {
      if (!event.target.closest("button, a")) {
        open();
      }
    });
    on(box, "keydown", (event) => {
      if ("Enter" === event.key || " " === event.key) {
        event.preventDefault();
        open();
      }
    });
    on(overlay, "click", (event) => {
      if (event.target === overlay || event.target.closest("[data-cp-g-cover-close]")) {
        close();
      }
    });
  }
  function stop() {
    if (!running) {
      return;
    }
    running = false;
    offs.splice(0).forEach((off) => off());
    document.removeEventListener("keydown", onKey, true);
    overlay.remove();
    overlay = grid = box = null;
  }
  parts[HANDLE] = { start, stop, running: () => running };
  start();
})();
