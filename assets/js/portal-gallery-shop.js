(function() {
  const G = window.mankaiGallery;
  if (!G || !G.config.printOn || G.shopReady) {
    return;
  }
  G.shopReady = true;
  const C = G.config;
  const T = G.i18n;
  const byId = G.byId;
  const catalog = C.catalog || {};
  const shops = catalog.shops || [];
  const el = {
    root: byId("cp-shop"),
    list: byId("cp-shop-list"),
    detail: byId("cp-shop-detail"),
    stage: byId("cp-shop-stage"),
    views: byId("cp-shop-views"),
    back: byId("cp-shop-back")
  };
  const pick = {
    index: -1,
    shop: null,
    size: null,
    finish: "",
    frame: "",
    qty: 1,
    cropX: 0.5,
    cropY: 0.5,
    view: "product",
    filter: "all",
    open: false
  };
  function make(tag, cls, text) {
    const node = document.createElement(tag);
    if (cls) {
      node.className = cls;
    }
    if (text !== void 0) {
      node.textContent = text;
    }
    return node;
  }
  function unitPrice(shop, sizeId, finish, frame) {
    const p = (catalog.prices || {})[shop.id] || {};
    let n = (parseFloat((p.sizes || {})[sizeId]) || 0) + (parseFloat(p.base) || 0);
    if (finish) {
      n += parseFloat((p.finishes || {})[finish]) || 0;
    }
    if (frame) {
      n += parseFloat((p.frames || {})[frame]) || 0;
    }
    return Math.round(n * 100) / 100;
  }
  function defaults(shop) {
    const finish = (shop.finishes || [])[0];
    const frame = shop.kind === "framed" ? (shop.frames || [])[0] : null;
    return {
      finish: finish ? finish.id : "",
      frame: frame ? frame.id : ""
    };
  }
  function photoSize(img) {
    return { w: img.w || img.natW || 3, h: img.h || img.natH || 2 };
  }
  function orient(size, img) {
    const p = photoSize(img);
    const landscape = p.w > p.h * 1.02;
    const portrait = p.h > p.w * 1.02;
    const long = Math.max(size.w, size.h);
    const short = Math.min(size.w, size.h);
    let w = size.w;
    let h = size.h;
    if (landscape) {
      w = long;
      h = short;
    } else if (portrait) {
      w = short;
      h = long;
    }
    const photoRatio = p.w / p.h;
    const printRatio = w / h;
    const fits = Math.min(photoRatio, printRatio) / Math.max(photoRatio, printRatio) >= 0.4;
    let orientation = "";
    if (landscape) {
      orientation = "landscape";
    } else if (portrait) {
      orientation = "portrait";
    }
    return { w, h, orientation, fits };
  }
  function mouldingIn(frame) {
    return frame ? 0.5 + Math.min(20, parseInt(frame.width, 10) || 8) * 0.075 : 0;
  }
  function currentFrame() {
    return pick.shop && pick.frame && (pick.shop.frames || []).find(
      (f) => f.id === pick.frame
    ) || null;
  }
  function mockup(opts) {
    const framed = !!opts.frame;
    const node = make(
      "div",
      "mk mk--" + (framed ? "framed" : opts.kind)
    );
    const photo = make("div", "mk__photo");
    photo.style.width = Math.round(opts.w * opts.ppi) + "px";
    photo.style.height = Math.round(opts.h * opts.ppi) + "px";
    photo.style.backgroundImage = 'url("' + String(opts.img.view || opts.img.thumb).replace(/"/g, "%22") + '")';
    photo.style.backgroundPosition = opts.cropX * 100 + "% " + opts.cropY * 100 + "%";
    if (framed) {
      const mat = make("div", "mk__mat");
      mat.style.padding = opts.kind === "framed" ? Math.round(2 * opts.ppi) + "px" : "0";
      mat.appendChild(photo);
      node.style.padding = Math.round(mouldingIn(opts.frame) * opts.ppi) + "px";
      node.style.background = opts.frame.color || "#1a1a1a";
      node.appendChild(mat);
    } else if (opts.kind === "canvas") {
      const edge = make("div", "mk__edge");
      edge.style.width = Math.max(6, Math.round(1.5 * opts.ppi)) + "px";
      edge.style.backgroundImage = photo.style.backgroundImage;
      node.appendChild(photo);
      node.appendChild(edge);
    } else {
      node.appendChild(photo);
    }
    return { node, photo };
  }
  function faceInches(opts) {
    const add = opts.frame ? 2 * mouldingIn(opts.frame) + (opts.kind === "framed" ? 4 : 0) : 0;
    return { w: opts.w + add, h: opts.h + add };
  }
  function outerInches(opts) {
    const face = faceInches(opts);
    const edge = !opts.frame && opts.kind === "canvas" ? 1.5 : 0;
    return { w: face.w + edge, h: face.h };
  }
  function currentOpts() {
    const img = G.images[pick.index];
    if (!pick.shop || !pick.size) {
      const p = photoSize(img);
      return {
        kind: "print",
        frame: null,
        w: 8 * (p.w / Math.max(p.w, p.h)),
        h: 8 * (p.h / Math.max(p.w, p.h)),
        img,
        cropX: 0.5,
        cropY: 0.5
      };
    }
    const o = orient(pick.size, img);
    return {
      kind: pick.shop.kind || "print",
      frame: currentFrame(),
      w: o.w,
      h: o.h,
      img,
      cropX: pick.cropX,
      cropY: pick.cropY
    };
  }
  function renderStage() {
    const opts = currentOpts();
    const room = pick.size && G.rooms ? G.rooms[pick.view] : null;
    el.stage.textContent = "";
    el.stage.classList.toggle("is-room", !!room);
    if (room) {
      renderRoom(room, opts);
    } else {
      renderCloseUp(opts);
    }
  }
  function renderCloseUp(opts) {
    const box = el.stage.getBoundingClientRect();
    const outer = outerInches(opts);
    const margin = pick.size ? 64 : 0;
    opts.ppi = Math.max(
      1,
      Math.min(
        (box.width - margin * 1.6) * 0.9 / outer.w,
        (box.height - margin) * 0.9 / outer.h
      )
    );
    const hold = make("div", "mk-hold");
    hold.classList.toggle("mk-compact", box.width < 480);
    const drawn = mockup(opts);
    hold.appendChild(drawn.node);
    el.stage.appendChild(hold);
    if (!pick.size) {
      return;
    }
    const seen = drawn.node.getBoundingClientRect();
    const origin = hold.getBoundingClientRect();
    G.measure.around(
      hold,
      {
        x: seen.left - origin.left,
        y: seen.top - origin.top,
        w: seen.width,
        h: seen.height
      },
      faceInches(opts),
      14
    );
    bindCropDrag(drawn.photo, opts);
  }
  function renderRoom(room, opts) {
    const scene = make("div", "mk-room");
    scene.innerHTML = room.svg;
    const box = el.stage.getBoundingClientRect();
    const face = faceInches(opts);
    const top = Math.max(
      room.floor - 90,
      Math.min(
        room.floor - 57 - face.h / 2,
        room.top - room.gap - face.h
      )
    );
    let extra = 0;
    let width = 0;
    for (let i = 0; i < 3; i++) {
      width = Math.max(
        200,
        Math.min(
          box.width,
          box.height * room.width / (room.height + extra)
        )
      );
      extra = Math.min(
        40,
        Math.max(0, 30 * room.width / width - top)
      );
    }
    const ppi = width / room.width;
    const y = (n) => (n + extra) * ppi;
    scene.style.width = width + "px";
    scene.style.height = y(room.height) + "px";
    scene.firstChild.setAttribute(
      "viewBox",
      "0 " + -extra + " " + room.width + " " + (room.height + extra)
    );
    scene.classList.toggle("mk-compact", width < 420);
    el.stage.appendChild(scene);
    opts.ppi = ppi;
    const ref = room.ref;
    G.measure.line(
      scene,
      "w",
      { x: ref.x * ppi, y: y(ref.y), len: ref.w * ppi },
      G.fmt(T[ref.label], ref.w)
    ).classList.add("mk-dim--ref");
    const drawn = mockup(opts);
    const at = {
      x: (room.width - face.w) / 2 * ppi,
      y: y(top),
      w: face.w * ppi,
      h: face.h * ppi
    };
    const px = (n) => Math.max(1, Math.round(n * ppi)) + "px";
    drawn.node.classList.add("mk--on-wall");
    drawn.node.style.left = Math.round(at.x) + "px";
    drawn.node.style.top = Math.round(at.y) + "px";
    drawn.node.style.boxShadow = "0 " + px(0.2) + " " + px(0.5) + " rgba(0,0,0,.32), 0 " + px(1.2) + " " + px(2.6) + " rgba(0,0,0,.2)";
    scene.appendChild(drawn.node);
    G.measure.around(scene, at, face, 12, scene);
  }
  function bindCropDrag(photo, opts) {
    const p = photoSize(opts.img);
    const boxW = opts.w * opts.ppi;
    const boxH = opts.h * opts.ppi;
    const scale = Math.max(boxW / p.w, boxH / p.h);
    const overX = p.w * scale - boxW;
    const overY = p.h * scale - boxH;
    if (overX < 1 && overY < 1) {
      return;
    }
    photo.classList.add("is-draggable");
    photo.title = T.dragHint;
    photo.addEventListener("pointerdown", (e) => {
      e.preventDefault();
      photo.setPointerCapture(e.pointerId);
      const start = {
        x: e.clientX,
        y: e.clientY,
        cx: pick.cropX,
        cy: pick.cropY
      };
      const move = (ev) => {
        if (overX >= 1) {
          pick.cropX = Math.min(
            1,
            Math.max(
              0,
              start.cx - (ev.clientX - start.x) / overX
            )
          );
        }
        if (overY >= 1) {
          pick.cropY = Math.min(
            1,
            Math.max(
              0,
              start.cy - (ev.clientY - start.y) / overY
            )
          );
        }
        photo.style.backgroundPosition = pick.cropX * 100 + "% " + pick.cropY * 100 + "%";
      };
      const end = () => {
        photo.removeEventListener("pointermove", move);
        photo.removeEventListener("pointerup", end);
        photo.removeEventListener("pointercancel", end);
      };
      photo.addEventListener("pointermove", move);
      photo.addEventListener("pointerup", end);
      photo.addEventListener("pointercancel", end);
    });
  }
  function rowThumb(shop, size, img) {
    const o = orient(size, img);
    const d = defaults(shop);
    const frame = d.frame ? (shop.frames || []).find((f) => f.id === d.frame) : null;
    const opts = {
      kind: shop.kind || "print",
      frame,
      w: o.w,
      h: o.h,
      img,
      cropX: 0.5,
      cropY: 0.5
    };
    const outer = outerInches(opts);
    opts.ppi = 40 / Math.max(outer.w, outer.h);
    const box = make("span", "cp-shop__thumb");
    box.appendChild(mockup(opts).node);
    return box;
  }
  function renderList() {
    const img = G.images[pick.index];
    el.list.textContent = "";
    if (shops.length > 1) {
      const filters = make("div", "cp-shop__filters");
      [{ id: "all", name: T.all }].concat(shops).forEach((s) => {
        const btn = make(
          "button",
          "cp-shop__filter" + (pick.filter === s.id ? " is-active" : ""),
          s.name
        );
        btn.type = "button";
        btn.setAttribute("data-filter", s.id);
        btn.setAttribute(
          "aria-pressed",
          pick.filter === s.id ? "true" : "false"
        );
        filters.appendChild(btn);
      });
      el.list.appendChild(filters);
    }
    shops.filter((s) => pick.filter === "all" || pick.filter === s.id).forEach((shop) => {
      const group = make("section", "cp-shop__group");
      const head = make("h3", "cp-shop__group-title", shop.name);
      if (shop.eta) {
        head.appendChild(
          make("span", "cp-shop__eta", shop.eta)
        );
      }
      group.appendChild(head);
      (shop.sizes || []).forEach(
        (size) => group.appendChild(listRow(shop, size, img))
      );
      el.list.appendChild(group);
    });
  }
  function listRow(shop, size, img) {
    const o = orient(size, img);
    const d = defaults(shop);
    const row = make("button", "cp-shop__row");
    row.type = "button";
    row.setAttribute("data-shop", shop.id);
    row.setAttribute("data-size", size.id);
    row.disabled = !o.fits;
    row.appendChild(rowThumb(shop, size, img));
    const name = make(
      "span",
      "cp-shop__row-name",
      G.fmt(T.inches, o.w, o.h)
    );
    if (!o.fits) {
      name.appendChild(make("span", "cp-shop__row-note", T.notFit));
    }
    row.appendChild(name);
    row.appendChild(
      make(
        "span",
        "cp-shop__row-price",
        G.money(unitPrice(shop, size.id, d.finish, d.frame))
      )
    );
    row.appendChild(make("span", "cp-shop__chevron"));
    return row;
  }
  function chips(label, items, kind, value) {
    const group = make("div", "cp-shop__opt");
    group.appendChild(make("p", "cp-shop__opt-label", label));
    const row = make("div", "cp-shop__chips");
    items.forEach((item) => {
      const btn = make(
        "button",
        "cp-shop__chip" + (value === item.id ? " is-active" : "")
      );
      btn.type = "button";
      btn.setAttribute("data-" + kind, item.id);
      btn.setAttribute(
        "aria-pressed",
        value === item.id ? "true" : "false"
      );
      if (item.color) {
        const swatch = make("span", "cp-shop__swatch");
        swatch.style.background = item.color;
        btn.appendChild(swatch);
      }
      btn.appendChild(document.createTextNode(item.name));
      row.appendChild(btn);
    });
    group.appendChild(row);
    return group;
  }
  function renderDetail() {
    const shop = pick.shop;
    const o = orient(pick.size, G.images[pick.index]);
    el.detail.textContent = "";
    const head = make("div", "cp-shop__product");
    head.appendChild(make("p", "cp-shop__kicker", shop.name));
    head.appendChild(
      make("h3", "cp-shop__name", G.fmt(T.inches, o.w, o.h))
    );
    if (currentFrame()) {
      const face = faceInches(currentOpts());
      head.appendChild(
        make(
          "p",
          "cp-shop__spec",
          G.fmt(
            T.withFrame,
            G.measure.num(face.w),
            G.measure.num(face.h)
          )
        )
      );
    }
    el.detail.appendChild(head);
    if ((shop.finishes || []).length) {
      el.detail.appendChild(
        chips(T.finish, shop.finishes, "finish", pick.finish)
      );
    }
    if ((shop.frames || []).length) {
      const frames = shop.kind === "framed" ? shop.frames : [{ id: "", name: T.noFrame }].concat(shop.frames);
      el.detail.appendChild(
        chips(T.frame, frames, "frame", pick.frame)
      );
    }
    const qty = make("div", "cp-shop__opt cp-shop__opt--row");
    qty.appendChild(make("p", "cp-shop__opt-label", T.quantity));
    const stepper = make("div", "cp-shop__qty");
    stepper.innerHTML = '<button type="button" data-qty="-1"></button><span id="cp-shop-qty"></span><button type="button" data-qty="1">+</button>';
    stepper.firstChild.textContent = "\u2212";
    stepper.firstChild.setAttribute("aria-label", T.less);
    stepper.lastChild.setAttribute("aria-label", T.more);
    qty.appendChild(stepper);
    el.detail.appendChild(qty);
    const total = make("div", "cp-shop__total");
    total.appendChild(make("span", "", T.total));
    total.appendChild(make("strong", "", "")).id = "cp-shop-total";
    el.detail.appendChild(total);
    const add = make(
      "button",
      "cp-gv-btn cp-gv-btn--primary cp-shop__add",
      T.addToCart
    );
    add.type = "button";
    add.id = "cp-shop-add";
    el.detail.appendChild(add);
    el.detail.appendChild(addedPanel());
    paintTotal();
  }
  function addedPanel() {
    const panel = make("div", "cp-shop__added");
    panel.id = "cp-shop-added";
    panel.hidden = true;
    panel.appendChild(make("p", "cp-shop__added-title", T.added));
    const row = make("div", "cp-shop__added-actions");
    const view = make(
      "button",
      "cp-gv-btn cp-gv-btn--primary",
      T.viewCart
    );
    view.type = "button";
    view.setAttribute("data-shop-cart", "1");
    const keep = make("button", "cp-gv-btn", T.keepShopping);
    keep.type = "button";
    keep.setAttribute("data-shop-list", "1");
    row.appendChild(keep);
    row.appendChild(view);
    panel.appendChild(row);
    return panel;
  }
  function paintTotal() {
    const unit = unitPrice(
      pick.shop,
      pick.size.id,
      pick.finish,
      pick.frame
    );
    byId("cp-shop-qty").textContent = String(pick.qty);
    byId("cp-shop-total").textContent = G.money(
      Math.round(unit * pick.qty * 100) / 100
    );
  }
  function showPanel(detail) {
    el.list.hidden = detail;
    el.detail.hidden = !detail;
    el.back.hidden = !detail;
    el.views.hidden = !detail;
    if (detail) {
      el.views.textContent = "";
      [
        ["product", T[pick.shop.kind] || T.print],
        ["living", T.livingRoom],
        ["bedroom", T.bedroom]
      ].filter(
        (v) => v[0] === "product" || G.rooms && G.rooms[v[0]]
      ).forEach((v) => {
        const tab = make(
          "button",
          "cp-shop__view" + (pick.view === v[0] ? " is-active" : ""),
          v[1]
        );
        tab.type = "button";
        tab.setAttribute("role", "tab");
        tab.setAttribute(
          "aria-selected",
          pick.view === v[0] ? "true" : "false"
        );
        tab.setAttribute("data-view", v[0]);
        el.views.appendChild(tab);
      });
      renderDetail();
    } else {
      renderList();
    }
    renderStage();
  }
  function openShop(index) {
    if (!el.root || !G.images[index]) {
      return;
    }
    pick.index = index;
    pick.shop = null;
    pick.size = null;
    pick.view = "product";
    const img = G.images[index];
    if (!img.w || !img.h) {
      const probe = new window.Image();
      probe.onload = () => {
        img.natW = probe.naturalWidth;
        img.natH = probe.naturalHeight;
        if (pick.open) {
          showPanel(!!pick.size);
        }
      };
      probe.src = img.view || img.thumb;
    }
    el.root.hidden = false;
    pick.open = true;
    G.pushLayer(() => {
      el.root.hidden = true;
      pick.open = false;
    });
    showPanel(false);
  }
  function choose(shopId, sizeId) {
    pick.shop = shops.find((s) => s.id === shopId) || null;
    pick.size = pick.shop ? (pick.shop.sizes || []).find((s) => s.id === sizeId) : null;
    if (!pick.size) {
      return;
    }
    const d = defaults(pick.shop);
    pick.finish = d.finish;
    pick.frame = d.frame;
    pick.qty = 1;
    pick.cropX = 0.5;
    pick.cropY = 0.5;
    showPanel(true);
  }
  function addToCart() {
    if (C.staffPreview) {
      G.toast(T.staffCart);
      return;
    }
    const img = G.images[pick.index];
    const add = byId("cp-shop-add");
    const o = orient(pick.size, img);
    add.disabled = true;
    add.textContent = T.adding;
    const fields = {
      attachment_id: img.att || 0,
      shop_id: pick.shop.id,
      size_key: pick.size.id,
      "variations[finish]": pick.finish,
      "variations[frame_type]": pick.frame,
      qty: String(pick.qty),
      crop_x: String(pick.cropX),
      crop_y: String(pick.cropY),
      orientation: o.orientation
    };
    if (img.blob) {
      fields.blob_id = img.blob;
    }
    G.post("mankai_unified_cart_add", fields).then((reply) => {
      add.disabled = false;
      add.textContent = T.addToCart;
      if (!reply.success) {
        G.toast(G.replyError(reply));
        return;
      }
      if (G.cart) {
        G.cart.add(reply.data.item);
      }
      add.hidden = true;
      byId("cp-shop-added").hidden = false;
    });
  }
  function onShopClick(e) {
    const t = e.target;
    const row = t.closest(".cp-shop__row");
    const filter = t.closest("[data-filter]");
    const view = t.closest("[data-view]");
    const finish = t.closest("[data-finish]");
    const frame = t.closest("[data-frame]");
    const step = t.closest("[data-qty]");
    if (t.closest("[data-shop-close]")) {
      G.popLayer();
    } else if (row && !row.disabled) {
      choose(
        row.getAttribute("data-shop"),
        row.getAttribute("data-size")
      );
    } else if (filter) {
      pick.filter = filter.getAttribute("data-filter");
      renderList();
    } else if (view) {
      pick.view = view.getAttribute("data-view");
      showPanel(true);
    } else if (finish || frame) {
      pick[finish ? "finish" : "frame"] = (finish || frame).getAttribute(finish ? "data-finish" : "data-frame");
      showPanel(true);
    } else if (step) {
      pick.qty = Math.max(
        1,
        Math.min(
          99,
          pick.qty + parseInt(step.getAttribute("data-qty"), 10)
        )
      );
      paintTotal();
    } else if (t.closest("#cp-shop-add")) {
      addToCart();
    } else if (t.closest("[data-shop-list]") || t.closest("#cp-shop-back")) {
      pick.size = null;
      showPanel(false);
    } else if (t.closest("[data-shop-cart]") || t.closest("#cp-shop-cart")) {
      G.cart.open();
    }
  }
  if (el.root) {
    el.root.addEventListener("click", onShopClick);
    window.addEventListener("resize", () => pick.open && renderStage());
  }
  G.openShop = openShop;
})();
