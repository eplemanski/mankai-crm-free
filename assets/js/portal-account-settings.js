(function() {
  function bindTabs() {
    const panel = document.querySelector("[data-cp-as-tabs]");
    if (!panel) {
      return;
    }
    const tabs = panel.querySelectorAll("[data-cp-as-tab]");
    const bodies = panel.querySelectorAll("[data-cp-as-body]");
    tabs.forEach(function(tab) {
      tab.addEventListener("click", function() {
        const key = tab.getAttribute("data-cp-as-tab");
        tabs.forEach(function(t) {
          const on = t === tab;
          t.classList.toggle("is-on", on);
          t.setAttribute("aria-selected", on ? "true" : "false");
        });
        bodies.forEach(function(b) {
          b.hidden = b.getAttribute("data-cp-as-body") !== key;
        });
      });
    });
  }
  function bindGiftCardCode() {
    const text = window.mankaiPortalAccount.i18n;
    const gcCode = document.getElementById("cp-as-gc-code");
    const gcBtn = document.getElementById("cp-as-gc-addbtn");
    const gcMsg = document.getElementById("cp-as-gc-msg");
    if (!gcBtn || !gcCode || !gcMsg) {
      return;
    }
    const gcShow = function(ok, txt) {
      gcMsg.style.display = "block";
      gcMsg.className = "cp-as-msg " + (ok ? "cp-as-msg--ok" : "cp-as-msg--err");
      gcMsg.textContent = txt;
    };
    const gcFailed = function(txt) {
      gcBtn.disabled = false;
      gcBtn.textContent = text.add;
      gcShow(false, txt);
    };
    gcCode.addEventListener("keydown", function(e) {
      if (e.key === "Enter") {
        e.preventDefault();
        gcBtn.click();
      }
    });
    gcBtn.addEventListener("click", function() {
      const code = (gcCode.value || "").trim();
      if (!code) {
        gcShow(false, text.enterCode);
        return;
      }
      gcBtn.disabled = true;
      gcBtn.textContent = text.adding;
      gcMsg.style.display = "none";
      const fd = new FormData();
      fd.append("action", "mankai_gc_add_to_account");
      fd.append("_nonce", window.mankaiPortalAccount.giftNonce);
      fd.append("gc_code", code);
      const xhr = new XMLHttpRequest();
      xhr.open("POST", window.mankaiPortalAccount.ajaxUrl, true);
      xhr.withCredentials = true;
      xhr.onload = function() {
        try {
          const d = JSON.parse(xhr.responseText);
          if (d.success) {
            gcShow(
              true,
              d.data && d.data.message || text.added
            );
            setTimeout(function() {
              window.location.reload();
            }, 1200);
          } else {
            gcFailed(
              d.data && d.data.message || text.couldNotAdd
            );
          }
        } catch {
          gcFailed(text.wentWrong);
        }
      };
      xhr.onerror = function() {
        gcFailed(text.tryAgain);
      };
      xhr.send(fd);
    });
  }
  function photoParts() {
    return {
      input: document.querySelector("[data-cp-avatar-input]"),
      hero: document.querySelector("[data-cp-avatar-hero]"),
      overlay: document.querySelector("[data-cp-as-photo-overlay]"),
      preview: document.querySelector("[data-cp-as-photo-preview]"),
      save: document.querySelector("[data-cp-as-photo-save]"),
      msg: document.querySelector("[data-cp-as-photo-msg]"),
      pending: null
    };
  }
  function closePhoto(p) {
    if (p.overlay) {
      p.overlay.hidden = true;
      p.overlay.classList.remove("is-open");
    }
    document.body.classList.remove("cp-as-photo-lock");
    p.pending = null;
    if (p.input) {
      p.input.value = "";
    }
    if (p.msg) {
      p.msg.style.display = "none";
      p.msg.textContent = "";
    }
    if (p.save) {
      p.save.disabled = false;
      p.save.textContent = window.mankaiPortalAccount.i18n.savePhoto;
    }
    if (p.hero) {
      p.hero.focus();
    }
  }
  function openPhoto(p) {
    if (!p.input.files || !p.input.files.length) {
      return;
    }
    p.pending = p.input.files[0];
    const r = new FileReader();
    r.onload = function(ev) {
      if (p.preview) {
        p.preview.src = ev.target.result;
      }
      if (p.overlay) {
        p.overlay.hidden = false;
        p.overlay.classList.add("is-open");
      }
      document.body.classList.add("cp-as-photo-lock");
      if (p.save) {
        p.save.focus();
      }
    };
    r.readAsDataURL(p.pending);
  }
  function photoFailed(p, txt) {
    p.save.disabled = false;
    p.save.textContent = window.mankaiPortalAccount.i18n.savePhoto;
    if (p.msg) {
      p.msg.className = "cp-as-msg cp-as-msg--err";
      p.msg.textContent = txt;
      p.msg.style.display = "block";
    }
  }
  function showSavedPhoto(p) {
    if (!p.hero || !p.preview || !p.preview.src) {
      return;
    }
    let img = p.hero.querySelector("img");
    if (img) {
      img.src = p.preview.src;
      return;
    }
    const hint = p.hero.querySelector(".cp-as-ava__hint");
    img = document.createElement("img");
    img.src = p.preview.src;
    img.alt = "";
    img.decoding = "async";
    p.hero.insertBefore(img, hint || p.hero.firstChild);
    const init = p.hero.querySelector(".cp-as-ava__initial");
    if (init) {
      init.remove();
    }
  }
  function savePhoto(p) {
    const text = window.mankaiPortalAccount.i18n;
    if (!p.pending || p.save.disabled) {
      return;
    }
    p.save.disabled = true;
    p.save.textContent = text.saving;
    if (p.msg) {
      p.msg.style.display = "none";
    }
    const fd = new FormData();
    fd.append("action", "mankai_portal_profile_update");
    fd.append("_nonce", window.mankaiPortalAccount.nonce);
    fd.append("avatar", p.pending, p.pending.name);
    const xhr = new XMLHttpRequest();
    xhr.open("POST", window.mankaiPortalAccount.ajaxUrl, true);
    xhr.withCredentials = true;
    if (xhr.upload) {
      xhr.upload.addEventListener("progress", function(ev) {
        if (!ev.lengthComputable) {
          return;
        }
        const pct = Math.round(ev.loaded / ev.total * 100);
        p.save.textContent = pct >= 100 ? text.finishing : text.uploading + " " + pct + "%";
      });
    }
    xhr.onload = function() {
      try {
        const d = JSON.parse(xhr.responseText);
        if (d.success) {
          showSavedPhoto(p);
          closePhoto(p);
        } else {
          photoFailed(p, d.data || text.couldNotSave);
        }
      } catch {
        photoFailed(p, text.wentWrong);
      }
    };
    xhr.onerror = function() {
      photoFailed(p, text.tryAgain);
    };
    xhr.send(fd);
  }
  function bindPhoto() {
    const p = photoParts();
    if (p.hero && p.input) {
      p.hero.addEventListener("click", function() {
        p.input.click();
      });
      p.input.addEventListener("change", function() {
        openPhoto(p);
      });
    }
    if (p.overlay) {
      p.overlay.querySelectorAll("[data-cp-as-photo-dismiss]").forEach(function(el) {
        el.addEventListener("click", function() {
          closePhoto(p);
        });
      });
      document.addEventListener("keydown", function(e) {
        if (e.key === "Escape" && p.overlay.classList.contains("is-open")) {
          closePhoto(p);
        }
      });
    }
    if (p.save) {
      p.save.addEventListener("click", function() {
        savePhoto(p);
      });
    }
  }
  function bindProfileForm() {
    const text = window.mankaiPortalAccount.i18n;
    const form = document.getElementById("cp-settings-form");
    if (!form) {
      return;
    }
    const msgs = form.querySelectorAll("[data-cp-settings-msg]");
    const btns = form.querySelectorAll("[data-cp-settings-btn]");
    if (!btns.length || !msgs.length) {
      return;
    }
    const setMsgs = function(cls, txt) {
      msgs.forEach(function(m) {
        m.className = "cp-as-msg" + (cls ? " " + cls : "");
        m.style.display = txt ? "block" : "none";
        m.textContent = txt;
      });
    };
    const setBtns = function(disabled, txt) {
      btns.forEach(function(b) {
        b.disabled = disabled;
        b.textContent = txt;
      });
    };
    form.addEventListener(
      "submit",
      function(e) {
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();
        if (btns[0].disabled) {
          return;
        }
        setBtns(true, text.saving);
        setMsgs("", "");
        const fd = new FormData(form);
        fd.append("action", "mankai_portal_profile_update");
        const xhr = new XMLHttpRequest();
        xhr.open("POST", window.mankaiPortalAccount.ajaxUrl, true);
        xhr.withCredentials = true;
        xhr.onload = function() {
          setBtns(false, text.save);
          try {
            const d = JSON.parse(xhr.responseText);
            if (d.success) {
              if (window.mankaiPortalUnsavedGuard) {
                window.mankaiPortalUnsavedGuard.saved(form);
              }
              setMsgs("cp-as-msg--ok", d.data || text.saved);
            } else {
              setMsgs(
                "cp-as-msg--err",
                d.data || text.couldNotSave
              );
            }
          } catch {
            setMsgs("cp-as-msg--err", text.wentWrong);
          }
        };
        xhr.onerror = function() {
          setBtns(false, text.save);
          setMsgs("cp-as-msg--err", text.tryAgain);
        };
        xhr.send(fd);
      },
      true
    );
  }
  document.addEventListener("DOMContentLoaded", function() {
    bindTabs();
    bindGiftCardCode();
    bindPhoto();
    bindProfileForm();
  });
})();
