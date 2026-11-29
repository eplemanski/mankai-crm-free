(function($) {
  let idx = window.mankaiSessionPackages.rowCount;
  const mkCrmStOptions = window.mankaiSessionPackages.options;
  const MK_ST_PKG_MAX = window.mankaiSessionPackages.max;
  function mkStPkgCount() {
    return $("#mk-packages-wrap .mk-package-row").length;
  }
  function mkIsRailPackages() {
    return $("[data-mk-session-packages]").length > 0;
  }
  function mkSyncAddPackageBtn() {
    const count = mkStPkgCount();
    const can = mkCrmStOptions.length && count < MK_ST_PKG_MAX;
    const atMax = mkCrmStOptions.length && count >= MK_ST_PKG_MAX;
    $("#mk-add-package").prop("disabled", !can).prop("hidden", atMax);
    $("#mk-add-package-max").prop("hidden", !atMax);
    $("#mk-packages-empty-add").prop("disabled", !can);
    $("[data-mk-session-packages]").toggleClass(
      "is-empty",
      count === 0
    );
  }
  function mkBuildStPackageRow(pre, rowIdx) {
    let opts = "";
    const rowId = "mk-st-pkg-" + rowIdx;
    for (let i = 0; i < mkCrmStOptions.length; i++) {
      const o = mkCrmStOptions[i];
      opts += '<option value="' + String(o.key).replace(/"/g, "&quot;") + '">' + $("<div/>").text(o.label).html() + "</option>";
    }
    if (mkIsRailPackages()) {
      const hlId = "mk-st-pkg-hl-" + rowIdx;
      const closeIcon = '<svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3.53 2.47 8 6.94l4.47-4.47 1.06 1.06L9.06 8l4.47 4.47-1.06 1.06L8 9.06l-4.47 4.47-1.06-1.06L6.94 8 2.47 3.53z"/></svg>';
      return '<div class="mk-package-row mk-package-row--crm mk-st-package-row mk-session-rail-pkg"><div class="mk-session-rail-pkg__field"><select name="' + pre + '[session_type_key]" id="' + rowId + '" class="cp-doc-editor-rail__control mk-st-package__select" title="' + window.mankaiSessionPackages.i18n.sessionType + '"><option value="">' + window.mankaiSessionPackages.i18n.selectSessionType + "</option>" + opts + '</select><button type="button" class="mk-remove-package mk-st-package__remove mk-session-rail-pkg__remove mk-session-rail-icon-btn" aria-label="' + window.mankaiSessionPackages.i18n.removePackage + '" title="' + window.mankaiSessionPackages.i18n.remove + '">' + closeIcon + '</button></div><div class="mk-session-rail-pkg__highlight"><input type="hidden" name="' + pre + '[highlight]" value="0" /><div class="mk-session-switch-row mk-session-switch-row--compact"><label class="mk-session-switch-row__title" for="' + hlId + '">' + window.mankaiSessionPackages.i18n.highlight + '</label><label class="mk-session-switch"><input type="checkbox" class="mk-session-switch__input" name="' + pre + '[highlight]" value="1" id="' + hlId + '" role="switch" /><span class="mk-session-switch__track" aria-hidden="true"></span></label></div></div></div>';
    }
    return '<div class="mk-package-row mk-package-row--crm mk-st-package-row"><div class="mk-st-package__head"><label class="mk-st-package__label" for="' + rowId + '">' + window.mankaiSessionPackages.i18n.crmSessionType + '</label><div class="mk-st-package__actions"><label class="mk-st-package__toggle"><span class="mk-st-package__toggle-text">' + window.mankaiSessionPackages.i18n.highlight + '</span><input type="hidden" name="' + pre + '[highlight]" value="0" /><input type="checkbox" name="' + pre + '[highlight]" value="1" class="mk-st-package__toggle-input" role="switch" /><span class="mk-st-package__toggle-track" aria-hidden="true"><span class="mk-st-package__toggle-thumb"></span></span></label><button type="button" class="mk-remove-package mk-st-package__remove" aria-label="' + window.mankaiSessionPackages.i18n.removePackage + '" title="' + window.mankaiSessionPackages.i18n.remove + '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></div></div><div class="mk-st-package__select-wrap"><select name="' + pre + '[session_type_key]" id="' + rowId + '" class="mk-st-package__select widefat"><option value="">' + window.mankaiSessionPackages.i18n.selectPlaceholder + "</option>" + opts + "</select></div></div>";
  }
  function mkAddPackageRow() {
    if (!mkCrmStOptions.length) {
      return;
    }
    if (mkStPkgCount() >= MK_ST_PKG_MAX) {
      return;
    }
    const pre = "_mankai_st_packages[" + idx + "]";
    $("#mk-packages-wrap").append(mkBuildStPackageRow(pre, idx));
    idx++;
    mkSyncAddPackageBtn();
  }
  $("#mk-add-package, #mk-packages-empty-add").on("click", function(e) {
    e.preventDefault();
    mkAddPackageRow();
  });
  $(document).on("click", ".mk-remove-package", function(e) {
    e.preventDefault();
    $(this).closest(".mk-package-row").remove();
    mkSyncAddPackageBtn();
  });
  mkSyncAddPackageBtn();
  let galleryFrame;
  function mkGalleryThumbHtml(id, thumb) {
    return '<div class="mk-gallery-thumb" data-id="' + id + '" draggable="true"><img src="' + thumb + '" alt="" loading="lazy" decoding="async" draggable="false" /><button type="button" class="mk-gallery-remove mk-session-rail-icon-btn" draggable="false" title="' + window.mankaiSessionPackages.i18n.remove + '" aria-label="' + window.mankaiSessionPackages.i18n.removeImage + '"><svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3.53 2.47 8 6.94l4.47-4.47 1.06 1.06L9.06 8l4.47 4.47-1.06 1.06L8 9.06l-4.47 4.47-1.06-1.06L6.94 8 2.47 3.53z"/></svg></button></div>';
  }
  function mkBindGallerySort() {
    const $box = $("#mk-gallery-preview");
    if (!$box.length || $box.data("mkSortBound")) {
      return;
    }
    $box.data("mkSortBound", 1);
    let dragEl = null;
    $box.on("dragstart", ".mk-gallery-thumb", function(e) {
      if ($(e.target).closest(".mk-gallery-remove").length) {
        e.preventDefault();
        return;
      }
      dragEl = this;
      $(this).addClass("is-dragging");
      if (e.originalEvent && e.originalEvent.dataTransfer) {
        e.originalEvent.dataTransfer.effectAllowed = "move";
        e.originalEvent.dataTransfer.setData(
          "text/plain",
          String($(this).data("id") || "")
        );
      }
    });
    $box.on("dragover", function(e) {
      e.preventDefault();
      if (e.originalEvent && e.originalEvent.dataTransfer) {
        e.originalEvent.dataTransfer.dropEffect = "move";
      }
    });
    $box.on("dragover", ".mk-gallery-thumb", function(e) {
      e.preventDefault();
      if (!dragEl || dragEl === this) {
        return;
      }
      const rect = this.getBoundingClientRect();
      const ev = e.originalEvent;
      const before = ev.clientX - rect.left < rect.width / 2;
      if (before) {
        $(this).before(dragEl);
      } else {
        $(this).after(dragEl);
      }
    });
    $box.on("drop", function(e) {
      e.preventDefault();
      mkUpdateGalleryInput();
    });
    $box.on("dragend", ".mk-gallery-thumb", function() {
      $(this).removeClass("is-dragging");
      dragEl = null;
      mkUpdateGalleryInput();
    });
  }
  function mkUpdateGalleryInput() {
    const ids = [];
    $("#mk-gallery-preview .mk-gallery-thumb").each(function() {
      ids.push($(this).data("id"));
    });
    $("#mk_session_gallery").val(ids.join(","));
    $("#mk-gallery-clear").prop("hidden", ids.length === 0);
    $("[data-mk-session-gallery-card]").toggleClass(
      "is-empty",
      ids.length === 0
    );
  }
  function mkOpenGalleryFrame() {
    if (typeof wp === "undefined" || typeof wp.media === "undefined") {
      return;
    }
    if (galleryFrame) {
      galleryFrame.open();
      return;
    }
    galleryFrame = wp.media({
      title: window.mankaiSessionPackages.i18n.pickTitle,
      button: { text: window.mankaiSessionPackages.i18n.pickButton },
      library: { type: "image" },
      multiple: true
    });
    galleryFrame.on("select", function() {
      const selection = galleryFrame.state().get("selection");
      selection.each(function(att) {
        const data = att.toJSON();
        const thumb = data.sizes && data.sizes.thumbnail ? data.sizes.thumbnail.url : data.url;
        $("#mk-gallery-preview").append(
          mkGalleryThumbHtml(data.id, thumb)
        );
      });
      mkUpdateGalleryInput();
    });
    galleryFrame.open();
  }
  $("#mk-gallery-select").on("click", function(e) {
    e.preventDefault();
    mkOpenGalleryFrame();
  });
  $(document).on(
    "click",
    "[data-mk-gallery-empty-trigger]",
    function(e) {
      e.preventDefault();
      mkOpenGalleryFrame();
    }
  );
  $(document).on("click", ".mk-gallery-remove", function(e) {
    e.preventDefault();
    $(this).closest(".mk-gallery-thumb").remove();
    mkUpdateGalleryInput();
  });
  $("#mk-gallery-clear").on("click", function(e) {
    e.preventDefault();
    $("#mk-gallery-preview").empty();
    mkUpdateGalleryInput();
  });
  mkBindGallerySort();
  mkUpdateGalleryInput();
})(jQuery);
