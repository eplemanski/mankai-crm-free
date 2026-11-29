if (!window.mankaiSettingsBooted && window.mankaiSettings) {
  window.mankaiSettingsBooted = true;
  (function() {
    const data = window.mankaiSettings;
    const i18n = data.i18n || {};
    function pickImage(title, done) {
      if (window.mankaiMediaPicker && typeof window.mankaiMediaPicker.open === "function") {
        window.mankaiMediaPicker.open({
          title,
          multiple: false,
          type: "image",
          buttonText: data.useImage,
          onSelect(items) {
            let att = items && items[0] ? items[0] : null;
            if (att && typeof att.toJSON === "function") {
              att = att.toJSON();
            }
            if (att) {
              done(att);
            }
          }
        });
        return;
      }
      if (typeof wp === "undefined" || !wp.media) {
        return;
      }
      const frame = wp.media({
        title,
        library: { type: "image" },
        multiple: false,
        button: { text: data.useImage }
      });
      frame.on("select", function() {
        done(frame.state().get("selection").first().toJSON());
      });
      frame.open();
    }
    window.mankaiSettingsPickImage = pickImage;
    function copyText(text, btn) {
      const label = btn.getAttribute("data-cps-copy-label") || "";
      const copied = btn.getAttribute("data-cps-copied-label") || "";
      function flash() {
        btn.textContent = copied;
        btn.classList.add("is-done");
        window.setTimeout(function() {
          btn.textContent = label;
          btn.classList.remove("is-done");
        }, 1600);
      }
      function fallback() {
        const ta = document.createElement("textarea");
        ta.value = text;
        document.body.appendChild(ta);
        ta.select();
        try {
          document.execCommand("copy");
          flash();
        } catch {
        }
        document.body.removeChild(ta);
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(flash).catch(fallback);
        return;
      }
      fallback();
    }
    document.addEventListener("click", function(e) {
      const btn = e.target.closest("[data-cps-copy]");
      if (!btn) {
        return;
      }
      const box = btn.closest(".cps-ctl");
      const src = box ? box.querySelector("[data-cps-copy-source]") : null;
      if (!src) {
        return;
      }
      const template = src.getAttribute("data-cps-copy-template");
      const value = String(src.value || "").trim();
      copyText(template ? template.replace("%s", value) : value, btn);
    });
    function syncReveal(input) {
      const target = document.getElementById(
        input.getAttribute("data-cps-reveal")
      );
      if (target) {
        target.hidden = !input.checked;
      }
    }
    function syncCard(input) {
      const card = input.closest(".cps-card");
      if (card) {
        card.classList.toggle("is-off", !input.checked);
      }
    }
    document.addEventListener("change", function(e) {
      if (e.target.matches("[data-cps-reveal]")) {
        syncReveal(e.target);
      }
      if (e.target.matches("[data-cps-card-switch]")) {
        syncCard(e.target);
      }
    });
    function post(fields) {
      const body = new FormData();
      Object.keys(fields).forEach(function(key) {
        body.append(key, fields[key]);
      });
      return fetch(data.ajaxUrl, {
        method: "POST",
        credentials: "same-origin",
        body
      }).then(function(r) {
        return r.json();
      });
    }
    function report(el, text, ok) {
      if (!el) {
        return;
      }
      el.textContent = text;
      el.hidden = false;
      el.classList.toggle("is-error", !ok);
      el.classList.toggle("is-ok", !!ok);
    }
    document.addEventListener("click", function(e) {
      const btn = e.target.closest("[data-cps-test-email]");
      if (!btn || btn.disabled) {
        return;
      }
      const input = document.getElementById(
        btn.getAttribute("data-cps-test-email")
      );
      const status = document.getElementById(
        btn.getAttribute("data-cps-test-email") + "-status"
      );
      const studio = document.getElementById("cps-brand-text");
      btn.disabled = true;
      btn.textContent = i18n.sending;
      post({
        action: "mankai_portal_wizard_test_email",
        nonce: data.testEmailNonce,
        email: input ? input.value : "",
        studio: studio ? studio.value : ""
      }).then(function(resp) {
        const msg = resp && resp.data && resp.data.message ? String(resp.data.message) : i18n.testFailed;
        report(status, msg, !!(resp && resp.success));
      }).catch(function() {
        report(status, i18n.testFailed, false);
      }).finally(function() {
        btn.disabled = false;
        btn.textContent = i18n.sendTest;
      });
    });
    document.addEventListener("click", function(e) {
      const btn = e.target.closest("[data-cps-test-connection]");
      if (!btn || btn.disabled) {
        return;
      }
      const wrap = btn.closest(".cps-dtest");
      const status = wrap ? wrap.querySelector("[data-cps-test-result]") : null;
      const label = btn.textContent;
      btn.disabled = true;
      btn.textContent = i18n.testing;
      post({
        action: "mankai_portal_health_test_connection",
        _nonce: data.testConnectionNonce,
        which: btn.getAttribute("data-cps-test-connection")
      }).then(function(resp) {
        const ok = !!(resp && resp.success && resp.data.ok);
        const msg = resp && resp.data && resp.data.message ? String(resp.data.message) : i18n.testFailed;
        report(status, msg, ok);
      }).catch(function() {
        report(status, i18n.testFailed, false);
      }).finally(function() {
        btn.disabled = false;
        btn.textContent = label;
      });
    });
    function setLogo(slot, url) {
      const input = slot.querySelector("[data-cps-logo-input]");
      const img = slot.querySelector(".cps-logo__img");
      const empty = slot.querySelector(".cps-logo__empty");
      const badge = slot.querySelector(".cps-logo__badge");
      const pick = slot.querySelector("[data-cps-logo-pick]");
      const clear = slot.querySelector("[data-cps-logo-clear]");
      const shown = url || slot.getAttribute("data-fallback") || "";
      if (input) {
        input.value = url;
      }
      if (img) {
        if (shown) {
          img.src = shown;
        } else {
          img.removeAttribute("src");
        }
        img.hidden = !shown;
      }
      if (empty) {
        empty.hidden = !!shown;
      }
      if (badge) {
        badge.hidden = !!url;
      }
      if (clear) {
        clear.hidden = !url;
      }
      if (pick) {
        pick.textContent = pick.getAttribute(
          url ? "data-label-replace" : "data-label-add"
        );
      }
      slot.classList.toggle("is-empty", !url);
    }
    document.addEventListener("click", function(e) {
      const pick = e.target.closest("[data-cps-logo-pick]");
      const clear = e.target.closest("[data-cps-logo-clear]");
      const slot = (pick || clear || e.target).closest(
        "[data-cps-logo]"
      );
      if (!slot || !pick && !clear) {
        return;
      }
      e.preventDefault();
      if (clear) {
        setLogo(slot, "");
        return;
      }
      pickImage(i18n.selectLogo, function(att) {
        if (att && att.url) {
          setLogo(slot, att.url);
        }
      });
    });
    function bindWatermark() {
      const wmPick = document.getElementById("cps-wm-pick");
      const wmRemove = document.getElementById("cps-wm-remove");
      const wmId = document.getElementById("cps-wm-att-id");
      const wmThumb = document.getElementById("cps-wm-preview");
      function setWatermark(id, thumb, mark) {
        wmId.value = String(id || 0);
        wmThumb.innerHTML = "";
        if (thumb) {
          const img = document.createElement("img");
          img.src = thumb;
          img.alt = "";
          img.className = "cps-wm-thumb__img";
          wmThumb.appendChild(img);
        }
        if (wmRemove) {
          wmRemove.hidden = !id;
        }
        if (typeof window.mankaiSettingsSetWmMarkUrl === "function") {
          window.mankaiSettingsSetWmMarkUrl(mark || "");
        }
      }
      if (wmPick && wmId && wmThumb) {
        wmPick.addEventListener("click", function(e) {
          e.preventDefault();
          pickImage(data.selectWatermark, function(att) {
            const sizes = att.sizes || {};
            setWatermark(
              att.id,
              att.thumb || (sizes.thumbnail ? sizes.thumbnail.url : att.url),
              sizes.medium ? sizes.medium.url : att.url
            );
          });
        });
      }
      if (wmRemove && wmId && wmThumb) {
        wmRemove.addEventListener("click", function(e) {
          e.preventDefault();
          setWatermark(0, "", "");
        });
      }
    }
    function bindLoginLogo() {
      function syncLoginPreview() {
        if (typeof window.mankaiSettingsLoginPreviewSync === "function") {
          window.mankaiSettingsLoginPreviewSync();
        }
      }
      const loginLogoBtn = document.getElementById(
        "cps-login-logo-upload"
      );
      if (loginLogoBtn) {
        loginLogoBtn.addEventListener("click", function(e) {
          e.preventDefault();
          pickImage(i18n.selectLoginLogo, function(att) {
            const url = document.getElementById("cps-login-logo");
            const id = document.getElementById("cps-login-logo-id");
            if (url) {
              url.value = att.url;
            }
            if (id) {
              id.value = att.id;
            }
            syncLoginPreview();
          });
        });
      }
    }
    function bindColors() {
      document.querySelectorAll("[data-cps-color]").forEach(function(color) {
        const box = color.closest(".cps-cp");
        if (!box) {
          return;
        }
        const hex = box.querySelector("[data-cps-hex]");
        const reset = box.querySelector("[data-cps-reset]");
        function paint(value) {
          box.style.setProperty("--cps-swatch", value);
          if (reset) {
            reset.disabled = value.toLowerCase() === String(
              reset.getAttribute("data-cps-reset")
            ).toLowerCase();
          }
        }
        function set(value) {
          color.value = value;
          if (hex) {
            hex.value = value;
          }
          paint(value);
          color.dispatchEvent(
            new Event("input", { bubbles: true })
          );
        }
        color.addEventListener("input", function() {
          if (hex) {
            hex.value = color.value;
          }
          paint(color.value);
        });
        if (hex) {
          hex.addEventListener("change", function() {
            let value = hex.value.trim();
            if (value && value.charAt(0) !== "#") {
              value = "#" + value;
            }
            if (/^#[0-9a-fA-F]{6}$/.test(value)) {
              set(value.toLowerCase());
            } else {
              hex.value = color.value;
            }
          });
        }
        if (reset) {
          reset.addEventListener("click", function() {
            set(reset.getAttribute("data-cps-reset"));
          });
        }
        paint(color.value);
      });
    }
    function slugify(str) {
      return str.toLowerCase().replace(/[^a-z0-9]+/g, "_").replace(/^_+|_+$/g, "").substring(0, 40);
    }
    function bindPresets() {
      const presets = document.querySelector(
        '[data-cp-payment-plan-body="1"]'
      );
      const presetTpl = document.getElementById(
        "cp-portal-payment-plan-row-template"
      );
      const presetsEmpty = document.querySelector(
        "[data-cps-presets-empty]"
      );
      function syncPresetMode(row) {
        const mode = row.querySelector("[data-cps-preset-mode]");
        const full = !mode || mode.value !== "deposit_and_plan";
        row.classList.toggle("is-full", full);
        row.querySelectorAll("[data-cps-preset-num]").forEach(
          function(input) {
            input.disabled = full;
          }
        );
      }
      function syncPresetsEmpty() {
        if (presetsEmpty && presets) {
          presetsEmpty.hidden = !!presets.querySelector("[data-cps-preset]");
        }
      }
      if (presets) {
        presets.addEventListener("change", function(e) {
          if (e.target.matches("[data-cps-preset-mode]")) {
            syncPresetMode(
              e.target.closest("[data-cps-preset]")
            );
          }
        });
        presets.addEventListener("input", function(e) {
          if (!e.target.hasAttribute("data-cp-pp-label")) {
            return;
          }
          const row = e.target.closest("[data-cps-preset]");
          const key = row ? row.querySelector(".cp-pp-key-hidden") : null;
          if (key && (!key.value || key.getAttribute("data-auto") === "1")) {
            key.value = slugify(e.target.value);
            key.setAttribute("data-auto", "1");
          }
        });
        presets.addEventListener("click", function(e) {
          const remove = e.target.closest(
            "[data-cps-preset-remove]"
          );
          if (remove) {
            remove.closest("[data-cps-preset]").remove();
            syncPresetsEmpty();
          }
        });
      }
      const addPreset = document.querySelector(
        '[data-cp-add-payment-plan-row="1"]'
      );
      if (addPreset && presets && presetTpl) {
        addPreset.addEventListener("click", function(e) {
          e.preventDefault();
          let next = parseInt(
            presets.getAttribute("data-next-index") || "0",
            10
          );
          if (isNaN(next) || next < 0) {
            next = 0;
          }
          presets.insertAdjacentHTML(
            "beforeend",
            presetTpl.innerHTML.replace(
              /__INDEX__/g,
              String(next)
            )
          );
          presets.setAttribute(
            "data-next-index",
            String(next + 1)
          );
          syncPresetsEmpty();
          const rows = presets.querySelectorAll("[data-cps-preset]");
          const label = rows[rows.length - 1].querySelector(
            "[data-cp-pp-label]"
          );
          if (label) {
            label.focus();
          }
        });
      }
    }
    function bindIntegrations(offs) {
      const intRows = Array.prototype.slice.call(
        document.querySelectorAll("[data-cps-int-card]")
      );
      function isConnected(row) {
        const id = row.getAttribute("data-cps-int-ready-input") || "";
        const input = id ? document.getElementById(id) : null;
        return !!(input && String(input.value || "").trim());
      }
      function syncIntegrations() {
        intRows.forEach(function(row) {
          const radio = row.querySelector(".cps-intg__radio");
          const on = !!(radio && radio.checked);
          const connected = isConnected(row);
          const edit = row.querySelector("[data-cps-drawer-open]");
          const panel = edit ? document.getElementById(
            edit.getAttribute("data-cps-drawer-open")
          ) : null;
          row.classList.toggle("is-active", on);
          row.classList.toggle("is-connected", connected);
          if (panel) {
            panel.classList.toggle("is-connected", connected);
          }
        });
      }
      if (intRows.length) {
        const onChange = function(e) {
          if (e.target.matches(".cps-intg__radio")) {
            syncIntegrations();
          }
        };
        const onInput = function(e) {
          if (e.target.closest(".cps-drawer--integration")) {
            syncIntegrations();
          }
        };
        document.addEventListener("change", onChange);
        document.addEventListener("input", onInput);
        offs.push(
          () => document.removeEventListener("change", onChange)
        );
        offs.push(
          () => document.removeEventListener("input", onInput)
        );
        syncIntegrations();
      }
    }
    function startPage() {
      const offs = [];
      bindWatermark();
      bindLoginLogo();
      bindColors();
      bindPresets();
      bindIntegrations(offs);
      return function stop() {
        offs.splice(0).forEach((off) => off());
      };
    }
    (window.mankaiPageScripts = window.mankaiPageScripts || {}).settings = startPage;
    startPage();
  })();
}
