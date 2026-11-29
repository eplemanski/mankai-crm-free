(function() {
  document.addEventListener("DOMContentLoaded", function() {
    const w = document.querySelector(".cp-ls-wrap");
    if (!w) {
      return;
    }
    w.querySelectorAll(
      ".notice,.updated,.error,.update-nag,[class*=elementor-message],[class*=e-notice]"
    ).forEach(function(n) {
      if (!n.classList.contains("cp-ls-notice")) {
        n.remove();
      }
    });
  });
  function bindTabs($) {
    $(".cp-ls-tab").on("click", function(e) {
      e.preventDefault();
      $(".cp-ls-tab").removeClass("is-active");
      $(this).addClass("is-active");
      $(".cp-ls-panel").removeClass("is-active");
      $(
        '.cp-ls-panel[data-panel="' + $(this).data("tab") + '"]'
      ).addClass("is-active");
      const t = $(this).data("tab");
      $("#cp-ls-tab-input").val(t);
      const url = new URL(window.location);
      url.searchParams.set("cp_ls_tab", t);
      window.history.replaceState(null, "", url);
    });
  }
  function bindEnableBar($) {
    $("#cp-ls-enable-cb").on("change", function() {
      const bar = $("#cp-ls-enable-bar");
      const words = window.mankaiLoginCustomizerWords || {};
      if (this.checked) {
        bar.removeClass("is-off").addClass("is-on");
        bar.find(".cp-ls-enable__label").text(
          words.active || "Custom Login Page is Active"
        );
      } else {
        bar.removeClass("is-on").addClass("is-off");
        bar.find(".cp-ls-enable__label").text(
          words.disabled || "Custom Login Page is Disabled"
        );
      }
    });
  }
  function bindLogoPicker($) {
    $("#cp-ls-logo-choose").on("click", function(e) {
      e.preventDefault();
      const frame = wp.media({
        title: "Select Logo",
        library: { type: "image" },
        multiple: false
      });
      frame.on("select", function() {
        const att = frame.state().get("selection").first().toJSON();
        $("#cp-ls-logo-url").val(att.url);
        $("#cp-ls-logo-id").val(att.id);
        const prev = $("#cp-ls-logo-preview");
        if (prev.is("img")) {
          prev.attr("src", att.url);
        } else {
          prev.replaceWith(
            '<img src="' + att.url + '" id="cp-ls-logo-preview">'
          );
        }
        $("#cp-ls-logo-remove").prop("hidden", false);
      });
      frame.open();
    });
    $("#cp-ls-logo-remove").on("click", function(e) {
      e.preventDefault();
      $("#cp-ls-logo-url").val("");
      $("#cp-ls-logo-id").val(0);
      const prev = $("#cp-ls-logo-preview");
      if (prev.is("img")) {
        prev.replaceWith(
          '<div class="cp-ls-media__empty" id="cp-ls-logo-preview">+</div>'
        );
      }
      $(this).prop("hidden", true);
    });
  }
  jQuery(function($) {
    bindTabs($);
    bindEnableBar($);
    if ($.fn.wpColorPicker) {
      $(".cp-ls-color").wpColorPicker();
    }
    bindLogoPicker($);
    $(
      "#wpbody-content > .notice, #wpbody-content > .updated, #wpbody-content > .error, div.update-nag"
    ).remove();
  });
})();
