if (!window.mankaiUserEditBooted) {
  window.mankaiUserEditBooted = true;
  (function() {
    const ajaxUrl = window.mankaiUserEdit.ajaxUrl;
    let busy = false;
    function cpUeUpdateAvatarPreview(url) {
      const preview = document.getElementById("cp-ue-avatar-preview");
      if (!preview || !url) {
        return;
      }
      let existing = preview.querySelector(
        "img.cp-ue-avatar-block__img"
      );
      if (!existing) {
        existing = document.createElement("img");
        existing.className = "cp-ue-avatar-block__img";
        existing.width = 80;
        existing.height = 80;
        existing.alt = "";
        preview.innerHTML = "";
        preview.appendChild(existing);
      }
      existing.src = url;
    }
    function cpUeShowAvatarToast(ok, msg) {
      if (window.mankaiPortalToast) {
        window.mankaiPortalToast.show({
          variant: ok ? "success" : "error",
          title: ok ? window.mankaiUserEdit.i18n.done : window.mankaiUserEdit.i18n.error,
          message: msg
        });
      } else {
        window.mankaiPortalDialog.alert({
          title: ok ? window.mankaiUserEdit.i18n.done : window.mankaiUserEdit.i18n.error,
          message: msg,
          variant: ok ? "info" : "error"
        });
      }
    }
    function cpUeOpenImagePicker(opts) {
      opts = opts || {};
      if (window.mankaiMediaPicker && typeof window.mankaiMediaPicker.available === "function" && window.mankaiMediaPicker.available()) {
        return window.mankaiMediaPicker.open(opts);
      }
      if (typeof wp === "undefined" || !wp.media) {
        return false;
      }
      const frame = wp.media({
        title: opts.title || "Select",
        multiple: !!opts.multiple,
        library: { type: opts.type || "image" },
        button: { text: opts.buttonText || "Select" }
      });
      frame.on("select", function() {
        const items = [];
        frame.state().get("selection").each(function(att) {
          const j = att.toJSON();
          items.push({
            id: j.id,
            url: j.url,
            thumb: j.sizes && j.sizes.thumbnail ? j.sizes.thumbnail.url : j.url,
            filename: j.filename,
            title: j.title
          });
        });
        if (opts.onSelect) {
          opts.onSelect(items);
        }
      });
      frame.open();
      return true;
    }
    function sendPasswordReset(btn, uid, nonce) {
      const i18n = window.mankaiUserEdit.i18n;
      window.mankaiPortalDialog.confirm({
        title: i18n.resetConfirmTitle,
        message: i18n.resetConfirm,
        confirmLabel: i18n.resetConfirmOk
      }).then(function(yes) {
        if (yes) {
          postPasswordReset(btn, uid, nonce);
        }
      });
    }
    function postPasswordReset(btn, uid, nonce) {
      busy = true;
      btn.setAttribute("disabled", "disabled");
      const fd = new FormData();
      fd.append("action", "mankai_portal_send_password_reset");
      fd.append("nonce", nonce);
      fd.append("user_id", uid);
      fetch(ajaxUrl, {
        method: "POST",
        body: fd,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(d) {
        busy = false;
        btn.removeAttribute("disabled");
        const ok = d && d.success;
        let msg = ok ? window.mankaiUserEdit.i18n.resetSent : window.mankaiUserEdit.i18n.resetFailed;
        if (d && d.data && d.data.message) {
          msg = d.data.message;
        }
        if (window.mankaiPortalToast) {
          window.mankaiPortalToast.show({
            variant: ok ? "success" : "error",
            title: ok ? window.mankaiUserEdit.i18n.done : window.mankaiUserEdit.i18n.error,
            message: msg
          });
        } else {
          window.mankaiPortalDialog.alert({
            title: ok ? window.mankaiUserEdit.i18n.done : window.mankaiUserEdit.i18n.error,
            message: msg,
            variant: ok ? "info" : "error"
          });
        }
      }).catch(function() {
        busy = false;
        btn.removeAttribute("disabled");
        if (window.mankaiPortalToast) {
          window.mankaiPortalToast.show({
            variant: "error",
            title: window.mankaiUserEdit.i18n.error,
            message: window.mankaiUserEdit.i18n.requestFailed
          });
        }
      });
    }
    document.addEventListener("click", function(e) {
      const pickBtn = e.target.closest(
        ".cp-ue-wrap .cp-ue-avatar-block__pick"
      );
      if (pickBtn) {
        e.preventDefault();
        if (busy) {
          return;
        }
        const uid2 = pickBtn.getAttribute("data-cp-user-id");
        const nonce2 = pickBtn.getAttribute("data-cp-nonce");
        if (!uid2 || !nonce2) {
          return;
        }
        if (!cpUeOpenImagePicker({
          title: window.mankaiUserEdit.i18n.selectPhoto,
          multiple: false,
          type: "image",
          buttonText: window.mankaiUserEdit.i18n.usePhoto,
          onSelect(items) {
            if (!items || !items.length || !items[0].id) {
              return;
            }
            const item = items[0];
            busy = true;
            pickBtn.setAttribute("disabled", "disabled");
            cpUeUpdateAvatarPreview(item.thumb || item.url);
            const fd = new FormData();
            fd.append(
              "action",
              "mankai_portal_set_user_avatar"
            );
            fd.append("nonce", nonce2);
            fd.append("user_id", uid2);
            fd.append("attachment_id", String(item.id));
            fetch(ajaxUrl, {
              method: "POST",
              body: fd,
              credentials: "same-origin"
            }).then(function(r) {
              return r.json();
            }).then(function(d) {
              busy = false;
              pickBtn.removeAttribute("disabled");
              const ok = d && d.success;
              let msg = ok ? window.mankaiUserEdit.i18n.photoUpdated : window.mankaiUserEdit.i18n.photoFailed;
              if (d && d.data && d.data.message) {
                msg = d.data.message;
              }
              if (ok && d.data && d.data.url) {
                cpUeUpdateAvatarPreview(d.data.url);
                const removeWrap = document.getElementById(
                  "cp-ue-avatar-remove-wrap"
                );
                if (removeWrap) {
                  removeWrap.removeAttribute(
                    "hidden"
                  );
                }
              }
              cpUeShowAvatarToast(ok, msg);
            }).catch(function() {
              busy = false;
              pickBtn.removeAttribute("disabled");
              cpUeShowAvatarToast(
                false,
                window.mankaiUserEdit.i18n.requestFailed
              );
            });
          }
        })) {
          cpUeShowAvatarToast(
            false,
            window.mankaiUserEdit.i18n.pickerUnavailable
          );
        }
        return;
      }
      const btn = e.target.closest(".cp-ue-wrap .cp-up-pw-reset-btn");
      if (!btn) {
        return;
      }
      e.preventDefault();
      if (busy) {
        return;
      }
      const uid = btn.getAttribute("data-cp-user-id");
      const nonce = btn.getAttribute("data-cp-nonce");
      if (!uid || !nonce) {
        return;
      }
      sendPasswordReset(btn, uid, nonce);
    });
  })();
}
