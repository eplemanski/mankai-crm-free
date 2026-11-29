(function($) {
  let tries = 0;
  const maxTries = 100;
  function boot() {
    const $thumbs = $("#mk-gallery-thumbs"), $input = $("#mk_gallery_images");
    if (!$thumbs.length || !$input.length) {
      if (tries++ < maxTries) {
        setTimeout(boot, 50);
      }
      return;
    }
    function syncIds() {
      const ids = [];
      $thumbs.find(".mk-gallery-thumb").each(function() {
        ids.push($(this).data("id"));
      });
      $input.val(ids.join(","));
      const $card = $thumbs.closest(
        ".mk-session-rail-gallery, [data-mk-portfolio-gallery-card], .mk-portfolio-editor-gallery"
      );
      if ($card.length) {
        $card.toggleClass("is-empty", ids.length === 0);
      }
      $("#mk-gallery-clear").prop("hidden", ids.length === 0);
    }
    function getIds() {
      const ids = [];
      $thumbs.find(".mk-gallery-thumb").each(function() {
        ids.push(String($(this).data("id")));
      });
      return ids;
    }
    function hydrateThumbAr(node) {
      if (!node) {
        return;
      }
      const img = node.querySelector("img");
      if (!img) {
        return;
      }
      function apply() {
        const w = img.naturalWidth || 0;
        const h = img.naturalHeight || 0;
        if (w > 0 && h > 0) {
          node.style.setProperty(
            "--ar",
            String(Math.round(w / h * 1e4) / 1e4)
          );
        }
      }
      if (img.complete && img.naturalWidth) {
        apply();
      } else {
        img.addEventListener("load", apply, { once: true });
      }
    }
    function hydrateAllAr() {
      $thumbs.find(".mk-gallery-thumb").each(function() {
        hydrateThumbAr(this);
      });
    }
    hydrateAllAr();
    const inEditor = $thumbs.closest(
      ".mk-portfolio-editor-gallery, [data-mk-portfolio-gallery-card], .mk-session-rail-gallery"
    ).length > 0;
    if (inEditor) {
      let enableDrag2 = function(li) {
        if (!li || li.nodeType !== 1) {
          return;
        }
        li.setAttribute("draggable", "true");
      };
      var enableDrag = enableDrag2;
      if ($.fn.sortable && $thumbs.hasClass("ui-sortable")) {
        try {
          $thumbs.sortable("destroy");
        } catch {
        }
      }
      let dragging = null;
      $thumbs.find(".mk-gallery-thumb").each(function() {
        enableDrag2(this);
      });
      $thumbs.on("dragstart", ".mk-gallery-thumb", function(e) {
        if ($(e.target).closest(".mk-gallery-remove").length) {
          e.preventDefault();
          return;
        }
        dragging = this;
        this.classList.add("is-dragging");
        try {
          e.originalEvent.dataTransfer.effectAllowed = "move";
          e.originalEvent.dataTransfer.setData(
            "text/plain",
            String(this.getAttribute("data-id") || "")
          );
          const rect = this.getBoundingClientRect();
          if (e.originalEvent.dataTransfer.setDragImage) {
            e.originalEvent.dataTransfer.setDragImage(
              this,
              Math.min(
                Math.max(
                  e.originalEvent.clientX - rect.left,
                  12
                ),
                Math.max(rect.width - 12, 12)
              ),
              Math.min(
                Math.max(
                  e.originalEvent.clientY - rect.top,
                  12
                ),
                Math.max(rect.height - 12, 12)
              )
            );
          }
        } catch {
        }
      });
      $thumbs.on("dragover", ".mk-gallery-thumb", function(e) {
        if (!dragging || dragging === this) {
          return;
        }
        e.preventDefault();
        try {
          e.originalEvent.dataTransfer.dropEffect = "move";
        } catch {
        }
        const rect = this.getBoundingClientRect();
        const ev = e.originalEvent;
        const isGrid = $thumbs.hasClass("mk-gallery-thumbs--grid");
        const before = isGrid ? ev.clientX - rect.left < rect.width / 2 : ev.clientY < rect.top + rect.height / 2;
        if (before) {
          $thumbs[0].insertBefore(dragging, this);
        } else {
          $thumbs[0].insertBefore(dragging, this.nextSibling);
        }
      });
      $thumbs.on("dragover", function(e) {
        if (!dragging) {
          return;
        }
        e.preventDefault();
      });
      $thumbs.on("drop", function(e) {
        e.preventDefault();
        syncIds();
      });
      $thumbs.on("dragend", ".mk-gallery-thumb", function() {
        if (dragging) {
          dragging.classList.remove("is-dragging");
        }
        dragging = null;
        syncIds();
      });
      if (window.MutationObserver) {
        new MutationObserver(function(muts) {
          muts.forEach(function(m) {
            (m.addedNodes || []).forEach(function(n) {
              if (n.nodeType === 1 && n.classList && n.classList.contains("mk-gallery-thumb")) {
                enableDrag2(n);
                hydrateThumbAr(n);
              }
            });
          });
        }).observe($thumbs[0], { childList: true });
      }
    } else if ($.fn.sortable) {
      $thumbs.sortable({
        tolerance: "pointer",
        cursor: "grabbing",
        items: "> .mk-gallery-thumb",
        placeholder: "mk-gallery-thumb mk-gallery-thumb--placeholder",
        helper(e, item) {
          const $item = $(item);
          const w = $item.outerWidth();
          const h = $item.outerHeight();
          const $helper = $item.clone();
          $helper.addClass("mk-gallery-thumb--drag-helper");
          $helper.css({
            width: w,
            height: h,
            maxWidth: w,
            boxSizing: "border-box",
            zIndex: 1e5
          });
          $helper.find("img").css({
            width: "100%",
            height: "100%",
            objectFit: "cover"
          });
          return $helper;
        },
        start(e, ui) {
          ui.placeholder.width(ui.item.outerWidth());
          ui.placeholder.height(ui.item.outerHeight());
          ui.helper.width(ui.item.outerWidth());
          ui.helper.height(ui.item.outerHeight());
        },
        update() {
          syncIds();
        }
      });
    }
    $thumbs.on("sortupdate sortstop drop dragend", function() {
      syncIds();
    });
    const $form = $input.closest("form");
    if ($form.length) {
      $form.on("submit", function() {
        syncIds();
      });
    }
    $thumbs.on("click", ".mk-gallery-remove", function(e) {
      e.preventDefault();
      e.stopPropagation();
      $(this).closest(".mk-gallery-thumb").remove();
      syncIds();
    });
    function thumbHtml(id, url, ar) {
      if (inEditor) {
        const editorAr = typeof ar === "number" && ar > 0 ? ar : 1;
        return '<li class="mk-gallery-thumb" data-id="' + id + '" style="--ar:' + editorAr + '" draggable="true"><img src="' + url + '" alt="" loading="lazy" decoding="async" draggable="false" /><button type="button" class="mk-gallery-remove mk-session-rail-icon-btn" draggable="false" title="' + window.mankaiPortfolioGallery.i18n.remove + '" aria-label="' + window.mankaiPortfolioGallery.i18n.removeImage + '"><svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3.53 2.47 8 6.94l4.47-4.47 1.06 1.06L9.06 8l4.47 4.47-1.06 1.06L8 9.06l-4.47 4.47-1.06-1.06L6.94 8 2.47 3.53z"/></svg></button></li>';
      }
      const ratio = typeof ar === "number" && ar > 0 ? ar : 1;
      return '<li class="mk-gallery-thumb" data-id="' + id + '" style="--ar:' + ratio + '" draggable="true"><div class="mk-gallery-thumb__media"><img src="' + url + '" alt="" /></div><button type="button" class="mk-gallery-remove" title="Remove from gallery"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></li>';
    }
    let frame;
    $("#mk-gallery-add").on("click", function(e) {
      e.preventDefault();
      if (typeof wp === "undefined" || typeof wp.media === "undefined") {
        return;
      }
      if (frame) {
        frame.open();
        return;
      }
      frame = wp.media({
        title: window.mankaiPortfolioGallery.i18n.pickTitle,
        button: { text: window.mankaiPortfolioGallery.i18n.pickButton },
        multiple: true,
        library: { type: "image" }
      });
      frame.on("select", function() {
        const selection = frame.state().get("selection");
        const existing = getIds();
        selection.each(function(att) {
          const id = att.id;
          if (existing.indexOf(String(id)) !== -1) {
            return;
          }
          const sizes = att.attributes.sizes || {};
          let url = att.attributes.url;
          if (sizes.medium && sizes.medium.url) {
            url = sizes.medium.url;
          } else if (sizes.large && sizes.large.url) {
            url = sizes.large.url;
          }
          const w = parseInt(att.attributes.width, 10) || 0;
          const h = parseInt(att.attributes.height, 10) || 0;
          const ar = w > 0 && h > 0 ? Math.round(w / h * 1e4) / 1e4 : 1;
          const $li = $(thumbHtml(id, url, ar));
          $thumbs.append($li);
          hydrateThumbAr($li[0]);
        });
        syncIds();
      });
      frame.open();
    });
    $("#mk-gallery-clear").on("click", function(e) {
      e.preventDefault();
      $thumbs.empty();
      syncIds();
    });
    $(document).on(
      "click",
      "[data-mk-gallery-empty-trigger]",
      function(e) {
        e.preventDefault();
        $("#mk-gallery-add").trigger("click");
      }
    );
    syncIds();
  }
  $(function() {
    boot();
  });
})(jQuery);
