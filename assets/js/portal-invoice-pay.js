(function() {
  if (window.mankaiPortalInvoicePayBound) {
    return;
  }
  window.mankaiPortalInvoicePayBound = true;
  const data = window.mankaiPortalInvoicePay || {};
  const i18n = data.i18n || {};
  function setHidden(el, hidden) {
    if (el) {
      el.hidden = hidden;
    }
  }
  function bindChips(root) {
    const form = root.querySelector("[data-cp-bp-form]");
    const input = form ? form.querySelector("[data-cp-bp-amount]") : null;
    if (!input) {
      return;
    }
    const chips = root.querySelectorAll("[data-cp-iv-amt]");
    input.addEventListener("input", () => {
      chips.forEach(
        (chip) => chip.classList.toggle(
          "is-on",
          chip.getAttribute("data-cp-iv-amt") === input.value
        )
      );
    });
    chips.forEach((chip) => {
      chip.addEventListener("click", () => {
        input.value = chip.getAttribute("data-cp-iv-amt") || "";
        chips.forEach(
          (other) => other.classList.toggle("is-on", other === chip)
        );
        input.focus();
      });
    });
  }
  function formatCode(value) {
    const clean = String(value || "").replace(/[^A-Za-z0-9]/g, "").toUpperCase().slice(0, 16);
    return clean.replace(/(.{4})/g, "$1-").replace(/-$/, "");
  }
  function giftParts(root) {
    const q = (selector) => root.querySelector(selector);
    return {
      root,
      modal: q("[data-cp-iv-gc-modal]"),
      field: q("[data-cp-iv-gc]"),
      confirmBox: q("[data-cp-iv-gc-confirm]"),
      errBox: q("[data-cp-iv-gc-err]"),
      picks: root.querySelectorAll("[data-cp-iv-gc-pick]"),
      enter: q("[data-cp-iv-gc-enter]"),
      manual: q("[data-cp-iv-gc-manual]")
    };
  }
  function giftCode(gc) {
    return gc.field ? formatCode(gc.field.value) : "";
  }
  function unpick(gc) {
    gc.picks.forEach((pick) => pick.classList.remove("is-on"));
  }
  function showErr(gc, text) {
    if (gc.errBox) {
      gc.errBox.textContent = text;
      gc.errBox.hidden = false;
    }
  }
  function setManual(gc, on) {
    if (!gc.manual || !gc.picks.length) {
      return;
    }
    gc.manual.hidden = !on;
    if (gc.enter) {
      gc.enter.setAttribute("aria-expanded", on ? "true" : "false");
      gc.enter.classList.toggle("is-open", on);
    }
    if (on && gc.field) {
      gc.field.focus();
    }
  }
  function closeGift(gc) {
    gc.modal.hidden = true;
    setHidden(gc.confirmBox, true);
    setHidden(gc.errBox, true);
    unpick(gc);
    setManual(gc, false);
  }
  function bindGiftOpenClose(gc) {
    const opener = gc.root.querySelector("[data-cp-iv-gc-open]");
    if (opener) {
      opener.addEventListener("click", () => {
        gc.modal.hidden = false;
        if (!gc.picks.length && gc.field) {
          gc.field.focus();
        }
      });
    }
    gc.root.querySelectorAll("[data-cp-iv-gc-close]").forEach(
      (el) => el.addEventListener("click", () => closeGift(gc))
    );
    document.addEventListener("keydown", (event) => {
      if ("Escape" === event.key && !gc.modal.hidden) {
        closeGift(gc);
      }
    });
  }
  function bindGiftEntry(gc) {
    if (gc.enter) {
      gc.enter.addEventListener("click", () => {
        const on = "true" === gc.enter.getAttribute("aria-expanded");
        setManual(gc, !on);
        if (!on) {
          unpick(gc);
          setHidden(gc.confirmBox, true);
          setHidden(gc.errBox, true);
        }
      });
    }
    if (gc.field) {
      gc.field.addEventListener("input", () => {
        gc.field.value = formatCode(gc.field.value);
        unpick(gc);
      });
      gc.field.addEventListener("paste", (event) => {
        const text = (event.clipboardData || window.clipboardData).getData("text");
        if (text) {
          event.preventDefault();
          gc.field.value = formatCode(text);
        }
      });
    }
    gc.picks.forEach((pick) => {
      pick.addEventListener("click", () => {
        if (gc.field) {
          gc.field.value = formatCode(
            pick.getAttribute("data-cp-iv-gc-pick") || ""
          );
        }
        gc.picks.forEach(
          (other) => other.classList.toggle("is-on", other === pick)
        );
        setManual(gc, false);
        setHidden(gc.errBox, true);
        setHidden(gc.confirmBox, false);
      });
    });
  }
  function applyCard(gc, button) {
    const idle = button.textContent;
    const kind = data.kind || "";
    button.disabled = true;
    button.textContent = i18n.applying || "";
    const body = new window.FormData();
    body.append("action", "mankai_gc_apply_to_" + kind);
    body.append("_nonce", data.nonce || "");
    body.append("gc_code", giftCode(gc));
    body.append(kind + "_id", String(data.entityId || ""));
    body.append("amount", String(data.remaining || ""));
    const fail = (text) => {
      button.disabled = false;
      button.textContent = idle;
      setHidden(gc.confirmBox, true);
      showErr(gc, text);
    };
    window.fetch(data.ajaxUrl, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then((response) => response.json()).then((reply) => {
      if (reply && reply.success) {
        window.location.reload();
        return;
      }
      fail(
        reply && reply.data && reply.data.message || i18n.applyFailed || ""
      );
    }).catch(() => fail(i18n.networkError || ""));
  }
  function bindGiftApply(gc) {
    const apply = gc.root.querySelector("[data-cp-iv-gc-apply]");
    if (apply) {
      apply.addEventListener("click", () => {
        if (giftCode(gc).replace(/-/g, "").length < 8) {
          showErr(gc, i18n.enterFullCode || "");
          return;
        }
        unpick(gc);
        setHidden(gc.errBox, true);
        setHidden(gc.confirmBox, false);
      });
    }
    const no = gc.root.querySelector("[data-cp-iv-gc-no]");
    if (no) {
      no.addEventListener(
        "click",
        () => setHidden(gc.confirmBox, true)
      );
    }
    const yes = gc.root.querySelector("[data-cp-iv-gc-yes]");
    if (yes) {
      yes.addEventListener("click", () => applyCard(gc, yes));
    }
  }
  function init() {
    const root = document.querySelector("[data-cp-iv]");
    if (!root) {
      return;
    }
    bindChips(root);
    const gc = giftParts(root);
    if (gc.modal) {
      bindGiftOpenClose(gc);
      bindGiftEntry(gc);
      bindGiftApply(gc);
    }
  }
  if ("loading" === document.readyState) {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
