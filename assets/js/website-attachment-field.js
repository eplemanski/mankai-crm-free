(function() {
  function bindAttachmentField(cfg) {
    (function($) {
      var frame;
      var inputId = cfg.inputId;
      var previewId = cfg.previewId;
      var setId = cfg.setId;
      var removeId = cfg.removeId;
      var cardSel = cfg.cardSel;
      var ctaSel = cfg.ctaSel;
      var $input = $("#" + inputId);
      var $prev = $("#" + previewId);
      var $set = $("#" + setId);
      var $remove = $("#" + removeId);
      var $card = $(cardSel);
      var $cta = $(ctaSel);
      var imgCls = $prev.data("mk-featured-img-class") || "";
      var imgAttr = imgCls ? ' class="' + imgCls + '"' : "";
      var labelEmpty = cfg.labelEmpty;
      var labelChange = cfg.labelChange;
      var emptyHtml = cfg.emptyHtml;
      function setFilled(url) {
        if (imgCls) {
          $prev.html(
            '<img src="' + url + '" alt=""' + imgAttr + " />"
          );
        } else {
          $prev.html(
            '<img src="' + url + '" alt="" style="max-width:240px;height:auto;border-radius:8px;border:1px solid var(--cp-sv-border-strong, var(--cpa-card-border, #e5e5e5));display:block;" />'
          );
        }
        if ($card.length) {
          $card.removeClass("is-empty");
          $cta.text(labelChange);
          $set.attr("aria-label", labelChange);
          $remove.prop("hidden", false).show();
        } else {
          $remove.show();
        }
      }
      function setEmpty() {
        $input.val("");
        if ($card.length) {
          $prev.html(emptyHtml);
          $card.addClass("is-empty");
          $cta.text(labelEmpty);
          $set.attr("aria-label", labelEmpty);
          $remove.prop("hidden", true).hide();
        } else {
          $prev.empty();
          $remove.hide();
        }
      }
      $set.on("click", function(e) {
        e.preventDefault();
        if (typeof wp === "undefined" || !wp.media) return;
        if (frame) {
          frame.open();
          return;
        }
        frame = wp.media({
          title: cfg.mediaTitle,
          button: { text: cfg.mediaButton },
          multiple: false
        });
        frame.on("select", function() {
          var att = frame.state().get("selection").first().toJSON();
          $input.val(att.id);
          var url = att.sizes && att.sizes.medium ? att.sizes.medium.url : att.url;
          setFilled(url);
        });
        frame.open();
      });
      $remove.on("click", function(e) {
        e.preventDefault();
        e.stopPropagation();
        setEmpty();
      });
    })(jQuery);
  }
  var queued = window.mankaiWebsiteAttachmentFields || [];
  window.mankaiWebsiteAttachmentFields = { push: bindAttachmentField };
  queued.forEach(bindAttachmentField);
})();
