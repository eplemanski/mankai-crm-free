(function() {
  function grid(env) {
    const { byId } = env;
    let list = byId("cp-g-image-grid");
    if (list) {
      return list;
    }
    const panel = byId("cp-g-panel-images");
    if (!panel) {
      return null;
    }
    const empty = panel.querySelector(".cp-g-images-empty");
    if (empty) {
      empty.remove();
    }
    list = document.createElement("ul");
    list.className = "cp-g-grid cp-g-grid--masonry";
    list.id = "cp-g-image-grid";
    panel.appendChild(list);
    return list;
  }
  function addTile(env, data) {
    const list = grid(env);
    if (!list) {
      return;
    }
    if (data.tile_html) {
      list.insertAdjacentHTML("beforeend", String(data.tile_html));
    } else {
      list.appendChild(photoTile(env, data));
    }
    const tile = list.lastElementChild;
    if (tile) {
      tile.draggable = true;
    }
    recount(env);
  }
  function photoTile(env, data) {
    const { cfg, T } = env;
    const image = data.image || {};
    const blobId = parseInt(data.blob_id || image.blob_id || 0, 10) || 0;
    const w = parseInt(data.width || 0, 10) || 0;
    const h = parseInt(data.height || 0, 10) || 0;
    const li = document.createElement("li");
    li.className = "cp-g-thumb";
    li.setAttribute("data-att-id", "0");
    li.setAttribute("data-blob-id", String(blobId));
    li.setAttribute("data-bytes", String(data.bytes || 0));
    li.title = image.filename || "";
    li.style.setProperty(
      "--ar",
      String(
        w > 0 && h > 0 ? Math.round(w / h * 1e4) / 1e4 : 1
      )
    );
    const svg = (path) => '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + path + "</svg>";
    li.innerHTML = '<span class="cp-g-thumb__cover-badge"></span><span class="cp-g-thumb__selected">\u2713</span><div class="cp-g-thumb__media"><img loading="lazy" decoding="async" alt="" /></div><div class="cp-g-thumb__overlay"><div class="cp-g-thumb__tools" role="group"><button type="button" class="cp-g-thumb__tool cp-g-thumb__tool--cover">' + svg(
      '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>'
    ) + '</button><a class="cp-g-thumb__tool cp-g-thumb__tool--view" data-cp-g-view>' + svg(
      '<path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z"/><circle cx="12" cy="12" r="3"/>'
    ) + '</a><button type="button" class="cp-g-thumb__tool cp-g-thumb__tool--danger">' + svg(
      '<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/>'
    ) + "</button></div></div>";
    li.querySelector(".cp-g-thumb__cover-badge").textContent = T.cover || "Cover";
    li.querySelector(".cp-g-thumb__media").style.aspectRatio = "var(--ar,1)";
    const img = li.querySelector("img");
    if (data.preview_srcset) {
      img.sizes = data.preview_sizes || "";
      img.srcset = data.preview_srcset;
    }
    img.src = data.preview_url || "";
    img.alt = image.filename || "";
    li.querySelector(".cp-g-thumb__tools").setAttribute(
      "aria-label",
      T.imageActions || ""
    );
    const cover = li.querySelector(".cp-g-thumb__tool--cover");
    cover.title = T.setCover || "";
    cover.setAttribute("aria-label", T.setCover || "");
    cover.addEventListener(
      "click",
      () => window.mankaiGSetCover && window.mankaiGSetCover(cfg.galleryId, 0, cover, blobId)
    );
    const view = li.querySelector(".cp-g-thumb__tool--view");
    view.href = data.view_url || data.preview_url || "#";
    li.setAttribute("data-view", view.href);
    view.title = T.viewImage || "";
    view.setAttribute("aria-label", T.viewImage || "");
    const remove = li.querySelector(".cp-g-thumb__tool--danger");
    remove.title = T.removeImage || "";
    remove.setAttribute("aria-label", T.removeImage || "");
    remove.addEventListener(
      "click",
      () => window.mankaiGRemoveImage && window.mankaiGRemoveImage(cfg.galleryId, 0, remove, blobId)
    );
    return li;
  }
  function recount(env) {
    const { T, fmt, size } = env;
    const tiles = document.querySelectorAll(
      "#cp-g-image-grid .cp-g-thumb"
    );
    let videos = 0;
    let bytes = 0;
    tiles.forEach((tile) => {
      videos += "video" === tile.getAttribute("data-kind") ? 1 : 0;
      bytes += parseInt(tile.getAttribute("data-bytes") || "0", 10) || 0;
    });
    const photos = tiles.length - videos;
    const photoText = 1 === photos ? T.photoOne : fmt(T.photoMany, photos);
    const videoText = 1 === videos ? T.videoOne : fmt(T.videoMany, videos);
    let text = photoText;
    if (videos) {
      text = photos ? fmt(T.andJoin, photoText, videoText) : videoText;
    }
    const count = document.querySelector(".cp-g-canvas-toolbar__count");
    if (count) {
      count.textContent = text + (bytes > 0 ? " \xB7 " + size(bytes) : "");
    }
    const rail = document.querySelector(
      "#cp-g-rail-images .cp-g-rail-item__count"
    );
    if (rail) {
      rail.textContent = String(tiles.length);
    }
  }
  window.mankaiGalleryUploadTiles = (env) => ({
    addTile: (data) => addTile(env, data),
    recount: () => recount(env)
  });
})();
