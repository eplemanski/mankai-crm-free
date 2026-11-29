(function() {
  "use strict";
  const FORM = "[data-gchat-data]";
  function form() {
    return document.querySelector(FORM);
  }
  let cache = { raw: null, value: {} };
  function data() {
    const el = form();
    const raw = el ? el.getAttribute("data-gchat-data") : null;
    if (raw !== cache.raw) {
      let value = {};
      try {
        value = JSON.parse(raw || "{}") || {};
      } catch {
        value = {};
      }
      cache = { raw, value };
    }
    return cache.value;
  }
  function fill(template, samples) {
    return String(template).replace(/\s?\{([a-z_]+)\}/g, function(match, name) {
      const value = String(samples[name] || "").trim();
      if (!value) {
        return "";
      }
      return (match.charAt(0) === " " ? " " : "") + value;
    }).replace(/\s{2,}/g, " ").trim();
  }
  function changedText(count) {
    const strings = data().strings || {};
    return String(strings.changed || "%d changed").replace(
      /%(?:\d+\$)?d/,
      String(count)
    );
  }
  function refresh(input) {
    const line = input.closest("[data-gchat-line]");
    if (!line) {
      return;
    }
    const defaults = data().defaults || {};
    const edited = input.value.trim() !== "";
    const template = edited ? input.value : defaults[input.getAttribute("data-gchat-input")] || "";
    const preview = line.querySelector("[data-gchat-preview]");
    if (preview) {
      preview.textContent = fill(template, data().samples || {});
    }
    const reset = line.querySelector("[data-gchat-reset]");
    if (reset) {
      reset.hidden = !edited;
    }
    const group = line.closest("[data-gchat-group]");
    const badge = group ? group.querySelector("[data-gchat-changed]") : null;
    if (badge) {
      const count = Array.prototype.filter.call(
        group.querySelectorAll("[data-gchat-input]"),
        function(box) {
          return box.value.trim() !== "";
        }
      ).length;
      badge.textContent = changedText(count);
      badge.hidden = count === 0;
    }
  }
  function onLineInput(event) {
    if (event.target.matches && event.target.matches("[data-gchat-input]")) {
      refresh(event.target);
    }
  }
  function onReset(event) {
    const reset = event.target.closest ? event.target.closest("[data-gchat-reset]") : null;
    if (!reset) {
      return;
    }
    const line = reset.closest("[data-gchat-line]");
    const input = line ? line.querySelector("[data-gchat-input]") : null;
    if (!input) {
      return;
    }
    input.value = "";
    input.dispatchEvent(new Event("input", { bubbles: true }));
    input.focus();
  }
  function setPhoto(box, id, url) {
    const field = box.querySelector("[data-gchat-photo]");
    const mark = box.querySelector("[data-gchat-mark]");
    const img = mark.querySelector("img");
    const menu = box.querySelector("[data-gchat-photo-menu]");
    const add = box.querySelector("[data-gchat-photo-add]");
    field.value = String(id || 0);
    mark.classList.toggle("has-photo", !!url);
    if (url) {
      img.src = url;
    } else {
      img.removeAttribute("src");
    }
    menu.open = false;
    menu.hidden = !url;
    add.hidden = !!url;
    field.dispatchEvent(new Event("change", { bubbles: true }));
  }
  function pickPhoto(box) {
    if (typeof window.mankaiSettingsPickImage !== "function") {
      return;
    }
    const strings = data().strings || {};
    window.mankaiSettingsPickImage(
      strings.pickPhoto || "",
      function(att) {
        const sizes = att && att.sizes || {};
        const url = sizes.thumbnail ? sizes.thumbnail.url : att && att.url;
        if (att && att.id && url) {
          setPhoto(box, att.id, url);
        }
      }
    );
  }
  function onPhoto(event) {
    const control = event.target.closest ? event.target.closest(
      "[data-gchat-photo-pick], [data-gchat-photo-remove]"
    ) : null;
    const box = control ? control.closest("[data-gchat-identity]") : null;
    if (!box) {
      return;
    }
    event.preventDefault();
    const menu = control.closest("details");
    if (menu) {
      menu.open = false;
    }
    if (control.hasAttribute("data-gchat-photo-remove")) {
      setPhoto(box, 0, "");
    } else {
      pickPhoto(box);
    }
  }
  function onName(event) {
    const input = event.target;
    if (!input.matches || !input.matches("[data-gchat-name]")) {
      return;
    }
    const box = input.closest("[data-gchat-identity]");
    const shown = box ? box.querySelector("[data-gchat-name-shown]") : null;
    if (shown) {
      shown.textContent = input.value.trim() || shown.getAttribute("data-default") || "";
    }
  }
  function applyPreset(key) {
    const preset = (data().presets || {})[key];
    if (!preset) {
      return;
    }
    const defaults = data().defaults || {};
    document.querySelectorAll("[data-gchat-input]").forEach(function(input) {
      const name = input.getAttribute("data-gchat-input");
      const line = preset.lines[name];
      if (typeof line === "string") {
        input.value = line === defaults[name] ? "" : line;
        input.dispatchEvent(
          new Event("input", { bubbles: true })
        );
      }
    });
    const field = document.querySelector("[data-gchat-preset-field]");
    if (field) {
      field.value = key;
      field.dispatchEvent(new Event("change", { bubbles: true }));
    }
    const now = document.querySelector("[data-gchat-preset-current]");
    if (now) {
      now.textContent = preset.label;
    }
    const done = document.querySelector("[data-gchat-preset-done]");
    if (done) {
      done.textContent = String(
        (data().strings || {}).presetDone || ""
      ).replace("%s", preset.label);
      done.hidden = false;
    }
    const first = document.querySelector("[data-gchat-input]");
    const fold = first ? first.closest(".cp-gchat-fold") : null;
    if (fold) {
      fold.open = true;
    }
  }
  function onPreset(event) {
    const card = event.target.closest ? event.target.closest("[data-gchat-preset]") : null;
    const dialog = event.target.closest ? event.target.closest(".cp-choice-dialog") : null;
    if (card && dialog) {
      dialog.setAttribute(
        "data-chosen",
        card.getAttribute("data-gchat-preset")
      );
      const name = dialog.querySelector("[data-gchat-preset-name]");
      if (name) {
        name.textContent = card.getAttribute("data-label") || "";
      }
      return;
    }
    if (dialog && event.target.closest("[data-gchat-preset-apply]")) {
      applyPreset(dialog.getAttribute("data-chosen"));
    }
  }
  function start() {
    const root = form();
    if (!root || root.cpGchatReady) {
      return null;
    }
    root.cpGchatReady = true;
    const bound = [
      ["input", onLineInput],
      ["click", onReset],
      ["click", onPhoto],
      ["click", onPreset],
      ["input", onName]
    ];
    bound.forEach(function(pair) {
      document.addEventListener(pair[0], pair[1]);
    });
    if (window.mankaiCardSlider && window.mankaiCardSlider.scan) {
      window.mankaiCardSlider.scan(root);
    }
    return function stop() {
      bound.forEach(function(pair) {
        document.removeEventListener(pair[0], pair[1]);
      });
      root.cpGchatReady = false;
      document.querySelectorAll("body > .cp-choice-dialog#cp-gchat-presets").forEach(function(dialog) {
        dialog.remove();
      });
      if (!document.querySelector(".cp-choice-dialog.is-open")) {
        document.documentElement.classList.remove(
          "cp-choice-dialog-open"
        );
      }
    };
  }
  (window.mankaiPageScripts = window.mankaiPageScripts || {}).gchatWording = start;
  start();
})();
