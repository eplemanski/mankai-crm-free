(function(window2, document2) {
  "use strict";
  const CFG = window2.mankaiBlogEditor || {};
  const I18N = CFG.i18n || {};
  const GALLERY_COLS = parseInt(CFG.galleryColumns, 10) || 3;
  let bound = false;
  function t(key, fallback) {
    return I18N[key] || fallback || key;
  }
  function tipTapRoot() {
    return document2.querySelector(
      ".mk-blog-editor-page [data-cp-tiptap-root], [data-cp-tiptap-root]"
    );
  }
  function tipTapApi() {
    return window2.MankaiDocTiptap || null;
  }
  function insertImages(items) {
    const api = tipTapApi();
    if (!api || typeof api.insertImages !== "function") {
      return;
    }
    api.insertImages(
      (items || []).map(function(item) {
        return {
          id: item.id || 0,
          url: item.url || "",
          alt: item.title || item.filename || ""
        };
      }),
      tipTapRoot()
    );
  }
  function insertGallery(items) {
    const api = tipTapApi();
    if (!api || typeof api.insertGallery !== "function") {
      return;
    }
    api.insertGallery(items || [], {
      cols: GALLERY_COLS,
      root: tipTapRoot()
    });
  }
  const mediaFrames = {};
  function pickerTitleFor(mode) {
    return mode === "gallery" ? t("galleryTitle", "Select images for the gallery") : t("pickerTitle", "Select images");
  }
  function deliver(mode, items) {
    if (mode === "gallery") {
      insertGallery(items || []);
    } else {
      insertImages(items || []);
    }
  }
  function attachmentToItem(att) {
    att = att || {};
    const sizes = att.sizes || {};
    const pick = sizes.large || sizes.medium_large || sizes.medium || null;
    return {
      id: parseInt(att.id, 10) || 0,
      url: pick && pick.url ? pick.url : att.url || "",
      title: att.title || att.alt || "",
      filename: att.filename || ""
    };
  }
  function openNativeMedia(mode) {
    if (typeof window2.wp === "undefined" || !window2.wp.media) {
      return false;
    }
    let frame = mediaFrames[mode];
    if (!frame) {
      frame = window2.wp.media({
        title: pickerTitleFor(mode),
        button: { text: t("insert", "Insert") },
        multiple: true,
        library: { type: "image" }
      });
      frame.on("select", function() {
        const items = [];
        frame.state().get("selection").each(function(model) {
          items.push(attachmentToItem(model.toJSON()));
        });
        deliver(mode, items);
      });
      mediaFrames[mode] = frame;
    }
    frame.open();
    return true;
  }
  function openPicker(mode) {
    if (window2.mankaiMediaPicker && typeof window2.mankaiMediaPicker.open === "function") {
      const opened = window2.mankaiMediaPicker.open({
        title: pickerTitleFor(mode),
        multiple: true,
        type: "image",
        buttonText: t("insert", "Insert"),
        selectText: t("insert", "Insert"),
        onSelect(items) {
          deliver(mode, items);
        }
      });
      if (opened) {
        return;
      }
    }
    if (openNativeMedia(mode)) {
      return;
    }
    let tries = 0;
    var iv = window2.setInterval(function() {
      tries++;
      if (openNativeMedia(mode) || tries > 20) {
        window2.clearInterval(iv);
        if (tries > 20 && window2.console && window2.console.warn) {
          window2.console.warn(
            "mk-blog-editor: no media picker available"
          );
        }
      }
    }, 100);
  }
  function bindTriggerButtons() {
    if (bound) {
      return;
    }
    const imgTrigger = document2.getElementById(
      "mk-blog-filebase-trigger"
    );
    const galTrigger = document2.getElementById("mk-blog-gallery-trigger");
    if (!imgTrigger && !galTrigger) {
      return;
    }
    bound = true;
    if (imgTrigger) {
      imgTrigger.addEventListener("click", function(event) {
        event.preventDefault();
        openPicker("image");
      });
    }
    if (galTrigger) {
      galTrigger.addEventListener("click", function(event) {
        event.preventDefault();
        openPicker("gallery");
      });
    }
  }
  function init() {
    bindTriggerButtons();
  }
  if (document2.readyState === "loading") {
    document2.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
  window2.addEventListener("load", function() {
    window2.setTimeout(init, 100);
  });
})(window, document);
