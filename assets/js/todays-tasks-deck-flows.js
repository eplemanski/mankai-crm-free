(function() {
  "use strict";
  const D = window.mankaiTasksDeck = window.mankaiTasksDeck || {};
  D.parts = D.parts || {};
  if (D.parts.flows || !D.parts.main) {
    return;
  }
  D.parts.flows = true;
  const { t, h, icon, btn, request } = D;
  const ui = D.ui;
  const F = D.flows = {};
  const GUARD = {
    "data-cp-unsaved-guard": "1",
    "data-cp-guard-esc": "1",
    "data-cp-guard-compare": "1",
    "data-cp-guard-save-event": "1",
    "data-cp-guard-links": "0"
  };
  let L = null;
  let sheetWatch = null;
  F.isOpen = function() {
    return !!L;
  };
  function safeHtml(html) {
    const tpl = document.createElement("template");
    tpl.innerHTML = String(html || "");
    const out = document.createDocumentFragment();
    (function walk(from, into) {
      from.childNodes.forEach(function(node) {
        if (node.nodeType === 3) {
          into.append(node.cloneNode());
        } else if (node.nodeType === 1) {
          const tag = node.nodeName.toLowerCase();
          if (tag === "strong" || tag === "b" || tag === "em") {
            const el = document.createElement(tag);
            walk(node, el);
            into.append(el);
          } else {
            walk(node, into);
          }
        }
      });
    })(tpl.content, out);
    return out;
  }
  function paperLayer() {
    if (!ui.layer) {
      ui.layer = h("div", "cp-tasks-deck-layer", {
        attrs: Object.assign(
          {
            hidden: "",
            "data-cp-guard-exit": "[data-deck-back], [data-deck-ovl-close], [data-minibrain-close]"
          },
          GUARD
        )
      });
      ui.stage.append(ui.layer);
      ui.layer.addEventListener("click", onClick);
      ui.layer.addEventListener("input", onInput);
      ui.layer.addEventListener("change", onChange);
      ui.layer.addEventListener("keydown", onFieldKey);
      if (window.mankaiPortalUnsavedGuard) {
        window.mankaiPortalUnsavedGuard.autoInit();
      }
    }
    return ui.layer;
  }
  function sheetNode() {
    const id = D.cfg.sheetId || "cpm-sheet-tasks-deck";
    let sheet = document.getElementById(id);
    if (!sheet) {
      const close = h("button", "cpm-sheet__close", {
        attrs: {
          type: "button",
          "data-sheet-close": id,
          "aria-label": t("close")
        },
        kids: [icon("x", 18)]
      });
      close.firstChild.firstChild.setAttribute("class", "cpm-icon");
      sheet = h("div", "cpm-sheet", {
        attrs: Object.assign(
          {
            id,
            hidden: "",
            role: "dialog",
            "aria-modal": "true",
            "aria-labelledby": id + "-title",
            "data-cp-guard-exit": '[data-sheet-close="' + id + '"]',
            "data-cp-guard-backdrop": "#" + id + "-scrim"
          },
          GUARD
        ),
        kids: [
          h("div", "cpm-sheet__header", {
            kids: [
              h("h2", "cpm-sheet__title", {
                attrs: { id: id + "-title" }
              }),
              close
            ]
          }),
          h("div", "cpm-sheet__body")
        ]
      });
      ui.mount.append(
        h("div", "cpm-sheet-scrim", {
          attrs: {
            id: id + "-scrim",
            hidden: "",
            "data-sheet-scrim": id
          }
        }),
        sheet
      );
      if (window.mankaiPortalUnsavedGuard) {
        window.mankaiPortalUnsavedGuard.autoInit();
      }
    }
    if (!sheet.classList.contains("cp-tasks-deck-sheet")) {
      sheet.classList.add("cp-tasks-deck-sheet");
      sheet.addEventListener("click", onClick);
      sheet.addEventListener("input", onInput);
      sheet.addEventListener("change", onChange);
      sheet.addEventListener("keydown", onFieldKey);
      sheetWatch = new window.MutationObserver(function() {
        if (L && L.sheet && sheet.hidden) {
          reset();
        }
      });
      sheetWatch.observe(sheet, {
        attributes: true,
        attributeFilter: ["hidden"]
      });
    }
    return sheet;
  }
  function begin(item, first) {
    if (L) {
      F.closeAll();
    }
    L = {
      item,
      stack: [first],
      opener: D.active(),
      busy: false,
      sheet: ui.phone,
      cat: "cp-tasks-deck-card--" + (D.slug(item.category) || "other")
    };
    if (ui.phone) {
      L.root = sheetNode();
      L.scope = L.root.querySelector(".cpm-sheet__body");
      L.root.classList.add(L.cat);
    } else {
      L.root = paperLayer();
      L.scope = h("div", "cp-tasks-deck-ovl " + L.cat, {
        attrs: { role: "dialog" }
      });
      L.root.textContent = "";
      L.root.append(L.scope);
      L.root.hidden = false;
    }
    render(true);
    if (ui.phone && window.mankaiAdminPortalSheet) {
      window.mankaiAdminPortalSheet.open(L.root.id);
      focusFirst();
    }
  }
  function reset() {
    if (!L) {
      return;
    }
    const opener = L.opener;
    if (L.sheet) {
      L.root.classList.remove(L.cat);
    } else {
      L.root.hidden = true;
      L.root.textContent = "";
    }
    L = null;
    if (opener && opener.isConnected && !ui.phone && opener.focus) {
      opener.focus({ preventScroll: true });
    }
  }
  F.closeAll = function() {
    if (!L) {
      return;
    }
    const sheet = L.sheet && L.root;
    reset();
    if (sheet && window.mankaiAdminPortalSheet) {
      window.mankaiAdminPortalSheet.close(sheet.id);
    }
  };
  F.back = function() {
    leaveGuarded(function() {
      if (L && L.stack.length > 1) {
        L.stack.pop();
        render(false);
      } else {
        F.closeAll();
      }
    });
  };
  function leaveGuarded(proceed) {
    const guard = window.mankaiPortalUnsavedGuard;
    if (!guard || !L) {
      proceed();
      return;
    }
    guard.confirmLeave(L.root).then(function(ok) {
      if (ok) {
        proceed();
      }
    });
  }
  function render(rising) {
    const step = L.stack[L.stack.length - 1];
    const first = L.stack.length === 1;
    const view = VIEWS[step.type](step);
    const error = h("p", "cp-tasks-deck-error", {
      attrs: { role: "alert", hidden: "" }
    });
    L.error = error;
    L.step = step;
    const body = h("div", "cp-tasks-deck-ovl__body", {
      kids: view.content
    });
    const foot = view.foot.length ? h("div", "cp-tasks-deck-ovl__foot", { kids: view.foot }) : null;
    L.scope.classList.remove("is-busy");
    if (ui.phone) {
      L.root.querySelector(".cpm-sheet__title").textContent = view.title;
      const ownCancel = view.foot.some(function(b) {
        return b && b.getAttribute && b.getAttribute("data-act") === "back";
      });
      L.root.classList.toggle("is-cancel-only", ownCancel);
      L.scope.replaceChildren(
        ...[
          first || ownCancel ? null : backButton(false),
          view.sub ? h("p", "cp-tasks-deck-ovl__sub", { text: view.sub }) : null,
          error,
          body,
          foot
        ].filter(Boolean)
      );
    } else {
      L.scope.setAttribute("aria-label", view.title);
      L.scope.replaceChildren(
        h("div", "cp-tasks-deck-ovl__head", {
          kids: [
            backButton(first),
            h("div", "cp-tasks-deck-ovl__titles", {
              kids: [
                h("h3", "", { text: view.title }),
                view.sub ? h("p", "", { text: view.sub }) : null
              ]
            })
          ]
        }),
        ...[error, body, foot].filter(Boolean)
      );
      if (rising && !D.reduced() && L.scope.animate) {
        L.scope.animate(
          [
            { opacity: 0, translate: "0 22px" },
            { opacity: 1, translate: "0 0" }
          ],
          { duration: 260, easing: "cubic-bezier(0.2, 0.8, 0.2, 1)" }
        );
      }
    }
    focusFirst();
  }
  function backButton(first) {
    return first ? btn("cp-tasks-deck-pillbtn", "x", t("close"), {
      "data-deck-ovl-close": "",
      "data-act": "back"
    }) : btn("cp-tasks-deck-pillbtn", "chevL", t("back"), {
      "data-deck-back": "",
      "data-act": "back"
    });
  }
  function focusFirst() {
    window.requestAnimationFrame(function() {
      if (!L) {
        return;
      }
      const safe = L.step.type === "confirm" && L.scope.querySelector(
        '.cp-tasks-deck-btn--soft[data-act="back"]'
      );
      const el = safe || L.scope.querySelector(
        "textarea, .cp-tasks-deck-opt, .cp-tasks-deck-tile input, .cp-tasks-deck-cal__day input, .cp-tasks-deck-btn--primary:not([disabled])"
      );
      if (el) {
        el.focus({ preventScroll: true });
      }
    });
  }
  function showError(message) {
    if (!L) {
      return;
    }
    L.error.textContent = message;
    L.error.hidden = !message;
  }
  function setBusy(on, label) {
    L.busy = on;
    L.scope.classList.toggle("is-busy", on);
    L.scope.querySelectorAll("button, input").forEach(function(b) {
      if (on) {
        b.dataset.was = b.disabled ? "1" : "";
        b.disabled = true;
      } else {
        b.disabled = b.dataset.was === "1";
      }
    });
    const main = L.scope.querySelector(
      ".cp-tasks-deck-btn--primary, .cp-tasks-deck-btn--danger"
    );
    const span = main && main.querySelector("span:last-child");
    if (span && on && label) {
      main.dataset.label = span.textContent;
      span.textContent = label;
    } else if (span && !on && main.dataset.label) {
      span.textContent = main.dataset.label;
    }
  }
  function optionRow(o, name, data) {
    const go = icon("chevR", 18);
    go.classList.add("cp-tasks-deck-opt__go");
    const row = h("button", "cp-tasks-deck-opt", {
      attrs: Object.assign(
        { type: "button", "data-act": name },
        data || {}
      ),
      kids: [
        h(
          "span",
          "cp-tasks-deck-opt__ico cp-tasks-deck-tone--" + (o.tone || "slate"),
          {
            kids: [icon(o.icon || "check", 20)]
          }
        ),
        h("span", "cp-tasks-deck-opt__text", {
          kids: [
            h("b", "", { text: o.label }),
            o.desc ? h("small", "", { text: o.desc }) : null
          ]
        }),
        go
      ]
    });
    return row;
  }
  function viewList() {
    const item = L.item;
    return {
      title: item.flow_title || item.title,
      sub: item.flow_sub || "",
      content: [
        h("div", "cp-tasks-deck-opts", {
          kids: (item.options || []).map(function(o, i) {
            return optionRow(o, "opt", { "data-i": String(i) });
          })
        })
      ],
      foot: []
    };
  }
  function say(html) {
    return html ? h("p", "cp-tasks-deck-say", {
      kids: [
        icon("mail", 14),
        h("span", "", { kids: [safeHtml(html)] })
      ]
    }) : null;
  }
  function viewConfirm(step) {
    const d = step.data;
    return {
      title: d.title,
      sub: "",
      content: [
        h("p", "cp-tasks-deck-confirm", {
          kids: [safeHtml(d.body_html)]
        })
      ],
      foot: [
        btn(
          "cp-tasks-deck-btn cp-tasks-deck-btn--soft",
          "",
          d.cancel || t("cancelFallback"),
          { "data-act": "back" }
        ),
        btn(
          "cp-tasks-deck-btn " + (d.danger ? "cp-tasks-deck-btn--danger" : "cp-tasks-deck-btn--primary"),
          "",
          d.ok || t("confirmFallback"),
          { "data-act": "ok" }
        )
      ]
    };
  }
  function viewCompose(step) {
    const d = step.data;
    const field = h(
      "textarea",
      ui.phone ? "cpm-input" : "cp-tasks-deck-field",
      {
        attrs: {
          id: "cp-tasks-deck-reply",
          rows: "4",
          placeholder: d.placeholder || ""
        }
      }
    );
    const label = h("label", ui.phone ? "cpm-label" : "cp-tasks-deck-sr", {
      text: t("yourMessage"),
      attrs: { for: "cp-tasks-deck-reply" }
    });
    return {
      title: d.title,
      sub: t("quickReply"),
      content: [
        d.last ? h(
          "blockquote",
          "cp-tasks-deck-quote cp-tasks-deck-quote--small",
          {
            kids: [
              h("p", "", { text: d.last }),
              d.ago ? h("footer", "", { text: d.ago }) : null
            ]
          }
        ) : null,
        ui.phone ? h("div", "cpm-field", { kids: [label, field] }) : label,
        ui.phone ? null : field,
        say(d.say_html)
      ],
      foot: [
        d.open_url ? btn("cp-tasks-deck-link", "", t("openThread"), {
          "data-act": "thread"
        }) : h("span"),
        btn(
          "cp-tasks-deck-btn cp-tasks-deck-btn--primary",
          "send",
          d.ok || t("sendFallback"),
          { "data-act": "send", disabled: "" }
        )
      ]
    };
  }
  function viewTimes(step) {
    const d = step.data;
    const slots = d.slots || [];
    return {
      title: d.title,
      sub: d.sub || "",
      content: [
        slots.length ? h("div", "cp-tasks-deck-tiles", {
          attrs: { "data-cp-guard-ignore": "" },
          kids: slots.map(function(s) {
            return h("label", "cp-tasks-deck-tile", {
              kids: [
                h("input", "cp-tasks-deck-sr", {
                  attrs: {
                    type: "radio",
                    name: "cp-tasks-deck-slot",
                    value: s.value
                  }
                }),
                h("b", "", { text: s.day }),
                h("small", "", { text: s.range })
              ]
            });
          })
        }) : h("p", "cp-tasks-deck-empty", {
          text: d.empty || t("noTimes")
        }),
        say(d.say_html)
      ],
      foot: [
        btn(
          "cp-tasks-deck-btn cp-tasks-deck-btn--soft",
          "",
          t("cancelFallback"),
          { "data-act": "back" }
        ),
        btn(
          "cp-tasks-deck-btn cp-tasks-deck-btn--primary",
          "",
          d.ok || t("confirmFallback"),
          { "data-act": "ok", disabled: "" }
        )
      ]
    };
  }
  const VIEWS = {
    list: viewList,
    confirm: viewConfirm,
    compose: viewCompose,
    times: viewTimes
  };
  F.openNow = function(item) {
    if ((item.options || []).length) {
      begin(item, { type: "list" });
    } else if (item.url) {
      D.goTo(item.url);
    }
  };
  function act(item, opt, extra) {
    return request(
      Object.assign(
        {
          action: "mankai_minibrain_act",
          item_id: item.id,
          option: opt.key
        },
        extra
      )
    );
  }
  function fail(err, message) {
    if (L) {
      setBusy(false);
      showError(message || err.message || t("unknownError"));
    }
  }
  function finish(item, opt, answer) {
    if (answer.remove === false) {
      F.closeAll();
      D.toast(answer.message || "");
      return;
    }
    D.complete(item, "done", {
      message: answer.message || "",
      tally: answer.tally || "",
      undo: answer.undo ? function() {
        return act(item, opt, { undo: "1" });
      } : null
    });
  }
  function runAct(opt, extra, busyLabel) {
    const item = L.item;
    setBusy(true, busyLabel);
    return act(item, opt, extra).then(
      function(answer) {
        if (window.mankaiPortalUnsavedGuard && L) {
          window.mankaiPortalUnsavedGuard.saved(L.root);
        }
        finish(item, opt, answer);
      },
      function(err) {
        fail(err);
        if (err.code === "slot_conflict" && L && L.step.type === "times") {
          clearPick();
        }
      }
    );
  }
  function runOption(opt) {
    switch (opt.flow) {
      case "finish":
        runAct(opt, {}, t("working"));
        break;
      case "external":
        D.goTo(opt.url || L.item.url);
        break;
      case "gallery":
        openGallery(opt);
        break;
      case "button":
        runButton(opt);
        break;
      default:
        preview(opt);
    }
  }
  function preview(opt) {
    const item = L.item;
    setBusy(true);
    request({
      action: "mankai_minibrain_preview",
      item_id: item.id,
      option: opt.key
    }).then(
      function(data) {
        if (!L || L.item !== item) {
          return;
        }
        setBusy(false);
        L.stack.push({ type: data.kind, opt, data: D.plain(data) });
        render(false);
      },
      function(err) {
        fail(err);
      }
    );
  }
  function runButton(opt) {
    const item = L.item;
    const spec = opt.button || {};
    setBusy(true);
    request(spec.fields || {}, spec.nonce).then(
      function(answer) {
        D.complete(item, "done", {
          message: answer.message || spec.ok || "",
          tally: answer.tally || opt.label,
          undo: spec.undo && spec.undo.action ? function() {
            return request(spec.undo, spec.nonce);
          } : null
        });
      },
      function(err) {
        const why = err.message || t("unknownError");
        fail(
          err,
          spec.fail ? spec.fail.replace(/%[sd]/, why) : t("actionFailed", why)
        );
      }
    );
  }
  function openGallery(opt) {
    const item = L.item;
    const spec = opt.gallery || {};
    setBusy(true);
    request(
      { action: "mankai_gallery_deliver_dialog", gallery_id: spec.id },
      spec.nonce
    ).then(
      function(data) {
        if (L) {
          setBusy(false);
        }
        if (data.blocked) {
          showError(data.blocked);
          return;
        }
        const old = document.getElementById("cp-g-deliver-dialog");
        if (old) {
          old.remove();
        }
        const holder = document.createElement("div");
        holder.innerHTML = data.html || "";
        const dialog = holder.firstElementChild;
        if (!dialog || !window.mankaiChoiceDialog) {
          return;
        }
        dialog.style.zIndex = "var(--ds-popup-z-dialog, 500200)";
        document.body.append(dialog);
        dialog.addEventListener(
          "click",
          function(e) {
            const go = e.target.closest ? e.target.closest("[data-cp-g-deliver]") : null;
            if (go) {
              e.preventDefault();
              e.stopPropagation();
              deliverGallery(go, item, opt, dialog.id);
            }
          },
          true
        );
        D.trap.off();
        new window.MutationObserver(function(changes, watch) {
          if (!dialog.classList.contains("is-open")) {
            watch.disconnect();
            D.trap.on();
          }
        }).observe(dialog, {
          attributes: true,
          attributeFilter: ["class"]
        });
        window.mankaiChoiceDialog.open(dialog.id, D.active());
      },
      function(err) {
        fail(err);
      }
    );
  }
  function deliverGallery(button, item, opt, dialogId) {
    const label = button.querySelector("span");
    const was = label ? label.textContent : "";
    const pane = button.closest(".cp-choice-dialog__pane");
    const note = pane ? pane.querySelector("[data-cp-g-send-note]") : null;
    button.disabled = true;
    if (label) {
      label.textContent = button.getAttribute("data-busy") || was;
    }
    request(
      {
        action: "mankai_gallery_deliver_now",
        gallery_id: opt.gallery.id,
        proofs: button.getAttribute("data-cp-g-deliver") || "",
        note: note ? note.value : ""
      },
      opt.gallery.nonce
    ).then(
      function(answer) {
        window.mankaiChoiceDialog.close(dialogId);
        D.complete(item, "done", {
          message: answer.message || "",
          tally: answer.tally || opt.label
        });
      },
      function(err) {
        button.disabled = false;
        if (label) {
          label.textContent = was;
        }
        window.mankaiChoiceDialog.close(dialogId);
        if (err.code === "proofs_question" && L) {
          openGallery(opt);
        } else {
          fail(err);
        }
      }
    );
  }
  function clearPick() {
    L.step.pick = "";
    L.scope.querySelectorAll(".cp-tasks-deck-tile").forEach(function(tile) {
      tile.classList.remove("is-sel");
      tile.querySelector("input").checked = false;
    });
    L.scope.querySelector('[data-act="ok"]').disabled = true;
  }
  const CHOICES = {
    "cp-tasks-deck-slot"(input) {
      L.step.pick = input.value;
      L.scope.querySelectorAll(".cp-tasks-deck-tile").forEach(function(tile) {
        tile.classList.toggle("is-sel", tile.contains(input));
      });
      L.scope.querySelector('[data-act="ok"]').disabled = false;
    }
  };
  function onChange(e) {
    const pick = L && e.target.name ? CHOICES[e.target.name] : null;
    if (pick) {
      pick(e.target);
    }
  }
  const ACTIONS = {
    back() {
      F.back();
    },
    opt(el) {
      runOption(L.item.options[Number(el.dataset.i)]);
    },
    ok() {
      const step = L.step;
      runAct(
        step.opt,
        step.type === "times" ? { confirmed: "1", slot: step.pick } : { confirmed: "1" },
        t("working")
      );
    },
    send() {
      runAct(
        L.step.opt,
        {
          confirmed: "1",
          body: L.scope.querySelector("textarea").value.trim()
        },
        t("sending")
      );
    },
    thread() {
      const url = L.step.data.open_url;
      leaveGuarded(function() {
        D.goTo(url);
      });
    }
  };
  function onClick(e) {
    const el = e.target.closest ? e.target.closest("[data-act]") : null;
    if (!el || el.disabled || !L || L.busy) {
      return;
    }
    const run = ACTIONS[el.dataset.act];
    if (run) {
      run(el);
    }
  }
  function onInput(e) {
    if (e.target.matches && e.target.matches("textarea")) {
      L.scope.querySelector('[data-act="send"]').disabled = !e.target.value.trim();
    }
  }
  function onFieldKey(e) {
    if (e.key === "Enter" && (e.ctrlKey || e.metaKey) && L && e.target.matches("textarea")) {
      const send = L.scope.querySelector('[data-act="send"]');
      if (send && !send.disabled) {
        send.click();
      }
    }
  }
  F.views = VIEWS;
  F.actions = ACTIONS;
  F.begin = begin;
  F.render = render;
  F.setBusy = setBusy;
  F.fail = fail;
  F.optionRow = optionRow;
  F.choices = CHOICES;
  F.layer = function() {
    return L;
  };
})();
