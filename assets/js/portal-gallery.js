(function() {
  if (window.mankaiGallery || !window.mankaiPortalGallery) {
    return;
  }
  const C = window.mankaiPortalGallery;
  const T = C.i18n || {};
  const images = C.images || [];
  const viewSrc = (img) => window.mankaiGalleryViewSize(img, C.fitWidths);
  const byId = (id) => document.getElementById(id);
  const fmt = (text, ...values) => {
    let n = 0;
    return String(text || "").replace(/%(\d\$)?[sd]/g, (m, pos) => {
      const at = pos ? parseInt(pos, 10) - 1 : n++;
      return values[at] === void 0 ? "" : String(values[at]);
    });
  };
  const HEART = '<svg class="cp-gv__heart-ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21.2l8.8-8.8a5.5 5.5 0 0 0 0-7.8z"/></svg>';
  const state = {
    selected: images.filter((i) => i.picked).length,
    lb: -1,
    opener: null
  };
  function money(amount) {
    try {
      return new Intl.NumberFormat(
        document.documentElement.lang || void 0,
        { style: "currency", currency: C.currency || "USD" }
      ).format(amount);
    } catch {
      return (C.currencySymbol || "$") + Number(amount).toFixed(2);
    }
  }
  function toast(message) {
    if (!message) {
      return;
    }
    if (window.mankaiPortalToast && !document.querySelector(".cp-gv-locked")) {
      window.mankaiPortalToast.show({ variant: "success", message });
      return;
    }
    let bar = byId("cp-ug-share-toast");
    if (!bar) {
      bar = document.createElement("div");
      bar.id = "cp-ug-share-toast";
      bar.className = "cp-ug-share-toast";
      bar.setAttribute("role", "status");
      document.body.appendChild(bar);
    }
    bar.textContent = message;
    bar.classList.add("is-visible");
    clearTimeout(bar.cpTimer);
    bar.cpTimer = setTimeout(
      () => bar.classList.remove("is-visible"),
      2600
    );
  }
  function post(action, fields) {
    const body = new FormData();
    body.append("action", action);
    body.append("nonce", C.nonce);
    body.append("gallery_id", C.galleryId);
    Object.keys(fields || {}).forEach(
      (key) => body.append(key, fields[key])
    );
    return fetch(C.ajaxUrl, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then((r) => r.text()).then((text) => {
      try {
        return JSON.parse(text);
      } catch {
        return { success: false };
      }
    }).catch(() => ({ success: false }));
  }
  function replyError(reply) {
    const data = reply && reply.data;
    if (typeof data === "string" && data) {
      return data;
    }
    return data && data.message || T.failed;
  }
  const layers = [];
  function pushLayer(close) {
    layers.push(close);
    window.history.pushState({ cpGalleryLayer: layers.length }, "");
    document.documentElement.classList.add("cp-gv-locked");
  }
  function popLayer() {
    if (layers.length) {
      window.history.back();
    }
  }
  window.addEventListener("popstate", () => {
    const close = layers.pop();
    if (close) {
      close();
    }
    if (!layers.length) {
      document.documentElement.classList.remove("cp-gv-locked");
    }
  });
  function viewerCovered() {
    return layers.length > (state.lb >= 0 ? 1 : 0);
  }
  let saving = Promise.resolve();
  function savePick(index, picked, note) {
    const img = images[index];
    if (picked && !img.picked && C.extrasCapMode === "hard" && C.included > 0 && state.selected + 1 > C.included + C.extrasMax) {
      toast(fmt(T.capHard, C.extrasMax, C.included + C.extrasMax));
      return Promise.resolve(false);
    }
    const fields = {
      attachment_id: img.att || 0,
      selected: picked ? "1" : "0",
      notes: note || ""
    };
    if (img.blob) {
      fields.blob_id = img.blob;
    }
    const send = () => post("mankai_gallery_toggle_select", fields).then((reply) => {
      if (!reply.success) {
        toast(replyError(reply));
        return false;
      }
      img.picked = !!reply.data.selected;
      img.note = note || "";
      state.selected = typeof reply.data.selection_count === "number" ? reply.data.selection_count : state.selected;
      paintPick(index);
      updateSelBar();
      return true;
    });
    saving = saving.then(send, send).catch(() => false);
    return saving;
  }
  function paintPick(index) {
    const picked = images[index].picked;
    document.querySelectorAll('.cp-ug-item[data-index="' + index + '"]').forEach((tile) => {
      tile.classList.toggle("is-selected", picked);
      tile.setAttribute("data-selected", picked ? "1" : "0");
      tile.querySelectorAll("[data-heart]").forEach((btn) => {
        btn.classList.toggle("is-selected", picked);
        btn.setAttribute(
          "aria-pressed",
          picked ? "true" : "false"
        );
      });
    });
    const thumb = document.querySelector(
      '.cp-gv__thumb[data-index="' + index + '"]'
    );
    if (thumb) {
      thumb.classList.toggle("is-picked", picked);
    }
    if (index === state.lb) {
      paintViewerActions();
    }
  }
  function extras() {
    const count = C.included > 0 && state.selected > C.included ? state.selected - C.included : 0;
    const cost = C.included > 0 && C.extraRate > 0 ? Math.round(count * C.extraRate * 100) / 100 : 0;
    const overCap = (C.extrasCapMode === "warn" || C.extrasCapMode === "hard") && C.extrasMax > 0 && count > C.extrasMax;
    return { count, cost, overCap };
  }
  function updateSelBar() {
    const count = byId("cp-gv-sel-count");
    if (count && !C.locked) {
      count.textContent = String(state.selected);
    }
    const info = extras();
    const notice = byId("cp-gv-extras-notice");
    if (notice) {
      notice.hidden = info.count <= 0;
      const n = byId("cp-gv-extras-count");
      const total = byId("cp-gv-extras-total");
      if (n) {
        n.textContent = String(info.count);
      }
      if (total) {
        total.textContent = money(info.cost);
      }
    }
    const warn = byId("cp-gv-extras-cap-warn");
    if (warn) {
      warn.hidden = !(C.extrasCapMode === "warn" && info.overCap);
    }
    const btn = byId("cp-gv-submit-btn");
    if (btn && !btn.disabled) {
      const pay = info.cost > 0 && !C.billLater;
      btn.classList.toggle(
        "cp-gv-submit-btn--stripe",
        pay && C.gateway === "stripe"
      );
      btn.classList.toggle(
        "cp-gv-submit-btn--paypal",
        pay && C.gateway !== "stripe"
      );
      btn.textContent = pay ? T.submitPay + " " + money(info.cost) : T.submit;
    }
    offer("picks", info);
  }
  function offer(name, arg) {
    const hooks = window.mankaiGallery && window.mankaiGallery.offer;
    return hooks ? hooks[name](arg) : void 0;
  }
  function openSendDialog() {
    const picked = images.filter((img) => img.picked);
    if (!picked.length) {
      toast(T.pickOne);
      return;
    }
    const dialog = byId("cp-send");
    if (!dialog) {
      return;
    }
    const info = extras();
    byId("cp-send-title").textContent = picked.length === 1 ? T.sendTitleOne : fmt(T.sendTitle, picked.length);
    const thumbs = byId("cp-send-thumbs");
    thumbs.textContent = "";
    picked.slice(0, 8).forEach((img) => {
      const el = document.createElement("img");
      el.src = img.thumb;
      el.alt = "";
      thumbs.appendChild(el);
    });
    if (picked.length > 8) {
      const more = document.createElement("span");
      more.className = "cp-send__more";
      more.textContent = "+" + (picked.length - 8);
      thumbs.appendChild(more);
    }
    const cost = byId("cp-send-cost");
    const words = 1 === info.count ? T.extraCostOne : T.extraCost;
    cost.hidden = info.cost <= 0;
    cost.textContent = info.cost > 0 ? fmt(words, info.count, money(info.cost), C.studio) : "";
    const go = byId("cp-send-go");
    go.disabled = false;
    sendLabel(go, info, picked.length);
    offer("send", info);
    dialog.hidden = false;
    pushLayer(() => {
      dialog.hidden = true;
    });
    go.focus();
  }
  function sendPicks() {
    const info = extras();
    const whole = "whole_gallery" === offer("mode");
    if (!whole && C.extrasCapMode === "hard" && info.overCap) {
      toast(fmt(T.capHard, C.extrasMax, C.included + C.extrasMax));
      return;
    }
    const go = byId("cp-send-go");
    go.disabled = true;
    go.textContent = T.sending;
    const fields = {
      upsell_mode: whole ? "whole_gallery" : "per_photo"
    };
    post("mankai_gallery_submit_selections", fields).then((reply) => {
      if (reply.success && reply.data && reply.data.payment_url) {
        window.location.href = reply.data.payment_url;
        return;
      }
      if (reply.success) {
        window.location.reload();
        return;
      }
      go.disabled = false;
      toast(replyError(reply));
      sendLabel(go, info, state.selected);
    });
  }
  function sendLabel(go, info, count) {
    if (offer("label", go)) {
      return;
    }
    if (info.cost > 0 && !C.billLater) {
      go.textContent = fmt(T.sendPay, money(info.cost));
    } else {
      go.textContent = count === 1 ? T.sendOne : fmt(T.send, count);
    }
  }
  const lb = {
    root: byId("cp-lb"),
    img: byId("cp-gv-img"),
    count: byId("cp-gv-count"),
    strip: byId("cp-gv-strip"),
    heart: byId("cp-gv-heart"),
    picked: byId("cp-gv-picked"),
    noteBtn: byId("cp-gv-note-btn"),
    note: byId("cp-gv-note"),
    noteText: byId("cp-gv-note-text"),
    noteRo: byId("cp-gv-note-ro"),
    dl: byId("cp-gv-dl")
  };
  function buildStrip() {
    if (!lb.strip || lb.strip.childElementCount) {
      return;
    }
    images.forEach((img, index) => {
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className = "cp-gv__thumb" + (img.picked ? " is-picked" : "") + ("video" === img.kind ? " is-video" : "");
      btn.setAttribute("data-index", String(index));
      btn.setAttribute(
        "aria-label",
        fmt(T.photoOf, index + 1, images.length)
      );
      const pic = document.createElement("img");
      pic.src = img.thumb;
      pic.alt = "";
      pic.loading = "lazy";
      pic.draggable = false;
      btn.appendChild(pic);
      const badge = document.createElement("span");
      badge.className = "cp-gv__thumb-heart";
      badge.innerHTML = HEART;
      btn.appendChild(badge);
      lb.strip.appendChild(btn);
    });
  }
  function paintViewerActions() {
    const img = images[state.lb];
    if (!img) {
      return;
    }
    const still = "video" !== img.kind;
    if (byId("cp-gv-buy")) {
      byId("cp-gv-buy").hidden = !still;
    }
    if (lb.heart) {
      lb.heart.hidden = !still;
      lb.heart.classList.toggle("is-selected", img.picked);
      lb.heart.setAttribute(
        "aria-pressed",
        img.picked ? "true" : "false"
      );
      lb.heart.querySelector(".cp-gv__act-label").textContent = img.picked ? T.favorited : T.favorite;
    }
    if (lb.picked) {
      lb.picked.hidden = !img.picked;
    }
    if (lb.noteBtn) {
      lb.noteBtn.classList.toggle("has-note", "" !== img.note);
      lb.noteBtn.hidden = !still || !!lb.noteRo && "" === img.note;
    }
    if (lb.dl) {
      lb.dl.hidden = !img.dl;
      lb.dl.href = img.dl || "#";
      lb.dl.setAttribute("download", img.fn || "");
    }
  }
  function showPhoto(index) {
    const count = images.length;
    state.lb = (index % count + count) % count;
    const img = images[state.lb];
    closeNote();
    const media = window.mankaiGallery && window.mankaiGallery.media;
    const played = !!(media && media.show(img, lb));
    lb.root.classList.toggle("is-media", played);
    if (!played) {
      lb.img.classList.add("is-loading");
      lb.img.onload = () => lb.img.classList.remove("is-loading");
      lb.img.src = viewSrc(img);
    }
    lb.img.alt = fmt(T.photoOf, state.lb + 1, count);
    lb.count.textContent = fmt(T.photoOf, state.lb + 1, count);
    lb.strip.querySelectorAll(".cp-gv__thumb").forEach((btn) => {
      const on = parseInt(btn.getAttribute("data-index"), 10) === state.lb;
      btn.classList.toggle("is-active", on);
      btn.setAttribute("aria-current", on ? "true" : "false");
      if (on) {
        btn.scrollIntoView({ inline: "center", block: "nearest" });
      }
    });
    paintViewerActions();
    [state.lb + 1, state.lb - 1].forEach((n) => {
      const near = images[(n + count) % count];
      if (near && near.view) {
        new window.Image().src = viewSrc(near);
      }
    });
  }
  function openViewer(index, opener) {
    if (!lb.root || !images.length) {
      return;
    }
    buildStrip();
    state.opener = opener || null;
    lb.root.hidden = false;
    showPhoto(index);
    pushLayer(hideViewer);
    byId("cp-gv-close").focus();
  }
  function hideViewer() {
    closeNote();
    if (window.mankaiGallery.media) {
      window.mankaiGallery.media.hide();
    }
    lb.root.hidden = true;
    state.lb = -1;
    if (state.opener && state.opener.focus) {
      state.opener.focus();
    }
  }
  function openNote() {
    const img = images[state.lb];
    if (!lb.note || !img) {
      return;
    }
    lb.note.hidden = false;
    lb.noteBtn.setAttribute("aria-expanded", "true");
    if (lb.noteRo) {
      lb.noteRo.textContent = img.note || T.noNote;
      return;
    }
    lb.noteText.value = img.draft === void 0 ? img.note : img.draft;
    lb.noteText.focus();
  }
  function closeNote() {
    if (lb.note && !lb.note.hidden) {
      lb.note.hidden = true;
      lb.noteBtn.setAttribute("aria-expanded", "false");
      if (lb.noteText && images[state.lb]) {
        images[state.lb].draft = lb.noteText.value;
      }
    }
  }
  function saveNote() {
    const index = state.lb;
    const save = byId("cp-gv-note-save");
    save.disabled = true;
    savePick(
      index,
      images[index].picked,
      lb.noteText.value.trim()
    ).then((ok) => {
      save.disabled = false;
      if (ok) {
        closeNote();
        delete images[index].draft;
        paintViewerActions();
        toast(T.noteSaved);
      }
    });
  }
  function bindViewer() {
    if (!lb.root) {
      return;
    }
    byId("cp-gv-close").addEventListener("click", popLayer);
    byId("cp-gv-prev").addEventListener(
      "click",
      () => showPhoto(state.lb - 1)
    );
    byId("cp-gv-next").addEventListener(
      "click",
      () => showPhoto(state.lb + 1)
    );
    lb.strip.addEventListener("click", (e) => {
      const btn = e.target.closest(".cp-gv__thumb");
      if (btn) {
        showPhoto(parseInt(btn.getAttribute("data-index"), 10));
      }
    });
    if (lb.heart) {
      lb.heart.addEventListener(
        "click",
        () => savePick(
          state.lb,
          !images[state.lb].picked,
          images[state.lb].note
        )
      );
    }
    if (lb.noteBtn) {
      lb.noteBtn.addEventListener(
        "click",
        () => lb.note.hidden ? openNote() : closeNote()
      );
    }
    if (byId("cp-gv-note-save")) {
      byId("cp-gv-note-save").addEventListener("click", saveNote);
      byId("cp-gv-note-cancel").addEventListener("click", closeNote);
    }
    document.addEventListener("keydown", onViewerKey);
    bindSwipe();
  }
  function onViewerKey(e) {
    if (!layers.length) {
      return;
    }
    const onTop = state.lb >= 0 && !viewerCovered();
    const typing = e.target && /^(TEXTAREA|INPUT|SELECT|VIDEO)$/.test(e.target.tagName);
    if (e.key === "Escape") {
      e.preventDefault();
      if (onTop && lb.note && !lb.note.hidden) {
        closeNote();
      } else {
        popLayer();
      }
    } else if (onTop && !typing && e.key === "ArrowLeft") {
      showPhoto(state.lb - 1);
    } else if (onTop && !typing && e.key === "ArrowRight") {
      showPhoto(state.lb + 1);
    }
  }
  function bindSwipe() {
    const stage = byId("cp-gv-stage");
    let start = null;
    stage.addEventListener(
      "touchstart",
      (e) => {
        const t = e.touches[0];
        start = e.touches.length === 1 && !e.target.closest(".cp-gv__note, video") ? { x: t.clientX, y: t.clientY } : null;
      },
      { passive: true }
    );
    stage.addEventListener(
      "touchend",
      (e) => {
        if (!start || viewerCovered()) {
          return;
        }
        const t = e.changedTouches[0];
        const dx = t.clientX - start.x;
        if (Math.abs(dx) > 50 && Math.abs(t.clientY - start.y) < 80) {
          showPhoto(state.lb + (dx < 0 ? 1 : -1));
        }
        start = null;
      },
      { passive: true }
    );
  }
  function share(raw) {
    const card = byId("cp-sharecard");
    const url = (raw || "").trim() || (C.publicAccess ? window.location.href.split("#")[0] : "");
    if (!card || !url || !card.hidden) {
      return;
    }
    const field = byId("cp-sharecard-url");
    const copy = byId("cp-sharecard-copy");
    field.value = url;
    copy.textContent = T.copy;
    copy.classList.remove("is-done");
    byId("cp-sharecard-native").hidden = !navigator.share;
    card.hidden = false;
    pushLayer(() => {
      card.hidden = true;
    });
    field.focus();
    field.select();
  }
  function copyLink() {
    const field = byId("cp-sharecard-url");
    const copy = byId("cp-sharecard-copy");
    const done = () => {
      copy.textContent = T.copiedShort;
      copy.classList.add("is-done");
    };
    const fallback = () => {
      field.focus();
      field.select();
      let ok = false;
      try {
        ok = document.execCommand("copy");
      } catch {
        ok = false;
      }
      if (ok) {
        done();
      } else {
        toast(T.copyFailed);
      }
    };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(field.value).then(done, fallback);
    } else {
      fallback();
    }
  }
  function bindChrome() {
    const open = byId("cp-ug-hero-open");
    const bar = byId("cp-ug-gallery-main");
    if (open && bar) {
      open.addEventListener(
        "click",
        () => bar.scrollIntoView({ behavior: "smooth", block: "start" })
      );
    }
    const header = document.querySelector(".cp-app-header");
    if (header && bar) {
      const onScroll = () => {
        header.style.transition = "transform .25s ease";
        header.style.transform = bar.getBoundingClientRect().top <= 0 ? "translateY(-100%)" : "";
      };
      window.addEventListener("scroll", onScroll, { passive: true });
      onScroll();
    }
  }
  function onPageClick(e) {
    const target = e.target;
    const shareBtn = target.closest(".cp-ug-cmdbar__share");
    if (shareBtn) {
      e.preventDefault();
      share(shareBtn.getAttribute("data-share-url"));
      return;
    }
    const heart = target.closest("[data-heart]");
    if (heart) {
      e.preventDefault();
      e.stopPropagation();
      const index = parseInt(heart.getAttribute("data-heart"), 10);
      if (!C.locked && images[index]) {
        savePick(
          index,
          !images[index].picked,
          images[index].note
        );
      }
      return;
    }
    const printBtn = target.closest("[data-print]");
    if (printBtn && window.mankaiGallery.openShop) {
      e.preventDefault();
      e.stopPropagation();
      window.mankaiGallery.openShop(
        parseInt(printBtn.getAttribute("data-print"), 10)
      );
      return;
    }
    const tile = target.closest("[data-open]");
    if (tile && !target.closest("a[download]")) {
      openViewer(
        parseInt(tile.getAttribute("data-open"), 10),
        tile
      );
      return;
    }
    if (target.closest("[data-send-close], [data-share-close]")) {
      popLayer();
    } else if (target.closest("#cp-sharecard-copy")) {
      copyLink();
    } else if (target.closest("#cp-sharecard-native")) {
      navigator.share({
        url: byId("cp-sharecard-url").value,
        title: document.title
      }).catch(() => {
      });
    }
  }
  function init() {
    [
      "cp-lb",
      "cp-shop",
      "cp-send",
      "cp-sharecard",
      "cp-ug-cart-drawer",
      "cp-ug-cart-backdrop",
      "cp-ug-cart-fab"
    ].forEach((id) => {
      const el = byId(id);
      if (el && el.parentNode !== document.body) {
        document.body.appendChild(el);
      }
    });
    document.addEventListener("click", onPageClick);
    const submit = byId("cp-gv-submit-btn");
    if (submit) {
      submit.addEventListener(
        "click",
        () => !C.locked && saving.then(openSendDialog)
      );
    }
    if (byId("cp-send-go")) {
      byId("cp-send-go").addEventListener("click", sendPicks);
    }
    const buy = byId("cp-gv-buy");
    if (buy) {
      buy.addEventListener(
        "click",
        () => window.mankaiGallery.openShop && window.mankaiGallery.openShop(state.lb)
      );
    }
    bindViewer();
    bindChrome();
    updateSelBar();
    if ("loading" === document.readyState) {
      document.addEventListener("DOMContentLoaded", openFromLink);
    } else {
      window.setTimeout(openFromLink, 0);
    }
  }
  function openFromLink() {
    const m = /^#cp-item-([ab])(\d+)$/.exec(window.location.hash || "");
    const key = m && "b" === m[1] ? "blob" : "att";
    const index = m ? images.findIndex((i) => String(i[key]) === m[2]) : -1;
    if (index >= 0) {
      window.history.replaceState(
        null,
        "",
        window.location.pathname + window.location.search
      );
      openViewer(index, null);
    }
  }
  window.mankaiGallery = {
    config: C,
    i18n: T,
    images,
    fmt,
    money,
    toast,
    post,
    replyError,
    pushLayer,
    popLayer,
    openShop: null,
    byId,
    // For the whole-gallery offer (portal-gallery-offer.js).
    extras,
    openSend: () => saving.then(openSendDialog),
    relabel: () => sendLabel(
      byId("cp-send-go"),
      extras(),
      images.filter((img) => img.picked).length
    ),
    offer: null,
    // { show( img, viewer ) => true when it shows the item, hide() }.
    media: null
  };
  init();
})();
