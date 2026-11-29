(function() {
  "use strict";
  const PARTS = window.mankaiGuidedChatParts = window.mankaiGuidedChatParts || {};
  const POLL_MS = 2e3;
  const GRACE_MS = 5e3;
  const STALL_MS = 8e3;
  const MAX_POLL_ERRORS = 5;
  const CONNECTING_MAX_MS = 2e4;
  const FIELDS = {
    name: { label: "Name", type: "text", auto: "name", max: 120 },
    email: { label: "Email", type: "email", auto: "email", max: 190 },
    question: { label: "Question", type: "text", auto: "off", max: 5e3 }
  };
  let uid = 0;
  let wait = null;
  let hooked = false;
  let connectingTimer = 0;
  function pad(n) {
    return String(n).padStart(2, "0");
  }
  function clockText(seconds) {
    return Math.floor(seconds / 60) + ":" + pad(seconds % 60);
  }
  function fieldNode(K, name) {
    const def = FIELDS[name];
    const id = "cp-gchat-f-" + name + "-" + ++uid;
    const area = name === "question";
    const wrap = K.h("div", "cp-gchat__field");
    wrap.appendChild(
      K.h("label", "cp-gchat__label", K.S(name, def.label), {
        for: id
      })
    );
    const attrs = {
      id,
      name,
      required: "required",
      maxlength: String(def.max),
      placeholder: K.S(name + "Ph", ""),
      autocomplete: def.auto
    };
    if (area) {
      attrs.rows = "4";
    } else {
      attrs.type = def.type;
    }
    wrap.appendChild(
      K.h(
        area ? "textarea" : "input",
        "cp-gchat__input" + (area ? " is-area" : ""),
        "",
        attrs
      )
    );
    return wrap;
  }
  function honeypot(K) {
    const wrap = K.h("div", "cp-gchat__hp", "", {
      "aria-hidden": "true"
    });
    const label = K.h("label", "", K.S("hp", "Leave this field empty"));
    label.appendChild(
      K.h("input", "", "", {
        type: "text",
        name: "cp_conv_hp",
        tabindex: "-1",
        autocomplete: "off"
      })
    );
    wrap.appendChild(label);
    return wrap;
  }
  function messagePayload(K, form) {
    const data = new window.FormData(form);
    const text = function(key) {
      return String(data.get(key) || "").trim();
    };
    return {
      name: text("name"),
      email: text("email"),
      question: text("question"),
      context: K.context(),
      cp_conv_hp: text("cp_conv_hp")
    };
  }
  function sendMessage(K, form, btn, note) {
    const payload = messagePayload(K, form);
    const label = btn.textContent;
    btn.disabled = true;
    btn.textContent = K.S("sending", "Sending");
    note.hidden = true;
    return K.request("POST", "message", payload).then(function(res) {
      K.retire();
      K.visitor(payload.question);
      K.say(res.say);
      K.say(res.confirm_say);
      if (res.conversation) {
        K.markConversation();
      }
      if (res.ask_code) {
        codeForm(K);
      }
      K.backRow();
    }).catch(function(err) {
      btn.disabled = false;
      btn.textContent = label;
      note.textContent = K.errorText(err);
      note.hidden = false;
    });
  }
  function messageForm(K, block) {
    const names = (block.fields || []).filter(function(name) {
      return FIELDS[name];
    });
    const form = K.h("form", "cp-gchat__form");
    (names.length ? names : Object.keys(FIELDS)).forEach(
      function(name) {
        form.appendChild(fieldNode(K, name));
      }
    );
    form.appendChild(honeypot(K));
    const note = K.h("p", "cp-gchat__form-error", "", { role: "alert" });
    note.hidden = true;
    const btn = K.h(
      "button",
      "cp-gchat__pill is-primary",
      block.submit || K.S("send", "Send"),
      { type: "submit" }
    );
    form.append(note, btn);
    form.addEventListener("submit", function(ev) {
      ev.preventDefault();
      if (!btn.disabled && form.reportValidity()) {
        sendMessage(K, form, btn, note);
      }
    });
    K.choices(form);
    K.focusOn(form.querySelector("input,textarea"));
  }
  function sendCode(K, parts) {
    const code = parts.input.value.replace(/\D/g, "");
    parts.note.hidden = true;
    if (code.length !== 6) {
      parts.note.textContent = K.S(
        "codeShort",
        "Type the 6 digits from the email."
      );
      parts.note.hidden = false;
      parts.input.focus();
      return;
    }
    parts.btn.disabled = true;
    K.request("POST", "confirm", { code }).then(function(res) {
      parts.form.remove();
      K.say(res.say);
    }).catch(function(err) {
      parts.btn.disabled = false;
      parts.note.textContent = K.errorText(err);
      parts.note.hidden = false;
      parts.input.focus();
      parts.input.select();
    });
  }
  function resendCode(K, parts) {
    parts.note.hidden = true;
    K.request("POST", "resend", {}).then(function(res) {
      K.say(res.say);
      parts.input.focus();
    }).catch(function(err) {
      parts.note.textContent = K.errorText(err);
      parts.note.hidden = false;
    });
  }
  function codeForm(K) {
    const id = "cp-gchat-f-code-" + ++uid;
    const form = K.h("form", "cp-gchat__form");
    const field = K.h("div", "cp-gchat__field");
    field.appendChild(
      K.h("label", "cp-gchat__label", K.S("code", "6-digit code"), {
        for: id
      })
    );
    const input = K.h("input", "cp-gchat__input", "", {
      id,
      name: "code",
      type: "text",
      inputmode: "numeric",
      autocomplete: "one-time-code",
      maxlength: "7",
      placeholder: K.S("codePh", "123456")
    });
    field.appendChild(input);
    const note = K.h("p", "cp-gchat__form-error", "", { role: "alert" });
    note.hidden = true;
    const btn = K.h(
      "button",
      "cp-gchat__pill is-confirm",
      K.S("confirm", "Confirm"),
      { type: "submit" }
    );
    const parts = { form, input, note, btn };
    const again = K.pill(K.S("resend", "Send a new code"), function() {
      resendCode(K, parts);
    });
    const row = K.h("div", "cp-gchat__row");
    row.append(btn, again);
    form.append(field, note, row);
    form.addEventListener("submit", function(ev) {
      ev.preventDefault();
      if (!btn.disabled) {
        sendCode(K, parts);
      }
    });
    K.add(form);
    K.focusOn(input);
  }
  function endWait(w) {
    window.clearInterval(w.tick);
    window.clearTimeout(w.poll);
    window.clearTimeout(w.stall);
    w.card.remove();
    if (wait === w) {
      wait = null;
    }
  }
  function tellCancelled(w) {
    w.K.request(
      "POST",
      "live/cancel",
      { id: w.id },
      { keepalive: true }
    ).catch(function() {
    });
  }
  function cancelWait() {
    const w = wait;
    if (!w) {
      return;
    }
    endWait(w);
    tellCancelled(w);
    w.K.showTopics(w.K.anythingElse());
  }
  function giveUp(w, err) {
    endWait(w);
    tellCancelled(w);
    w.K.say(w.K.errorText(err));
    w.K.backRow();
  }
  function endedWithoutChat(K, blocks) {
    if (!Array.isArray(blocks) || !blocks.length) {
      K.backRow();
      return;
    }
    PARTS.topics.renderBlocks(K, blocks).catch(function() {
      K.backRow();
    });
  }
  function startConnecting(K, shadow) {
    const panel = shadow.querySelector(".cp-conv-panel");
    const title = panel && panel.querySelector("#cp-conv-panel-title");
    if (!title) {
      return;
    }
    const studio = title.textContent;
    panel.classList.add("is-connecting");
    title.textContent = K.S("connecting", "Connecting\u2026");
    window.clearTimeout(connectingTimer);
    connectingTimer = window.setTimeout(function() {
      endConnecting(panel, studio);
    }, CONNECTING_MAX_MS);
  }
  function endConnecting(panel, studio) {
    window.clearTimeout(connectingTimer);
    const title = panel && panel.querySelector("#cp-conv-panel-title");
    if (title && panel.classList.contains("is-connecting")) {
      panel.classList.remove("is-connecting");
      title.textContent = studio;
    }
  }
  function onStatus(w, res) {
    const K = w.K;
    if (res.state === "pending") {
      if (res.expires_in !== void 0 && res.expires_in !== null) {
        w.until = Date.now() + (parseInt(res.expires_in, 10) || 0) * 1e3;
      }
      if (Date.now() > w.until + GRACE_MS) {
        giveUp(w, null);
        return;
      }
      schedulePoll(w);
      return;
    }
    const shadow = w.card.getRootNode();
    endWait(w);
    K.say(
      res.say || (res.state === "accepted" ? "" : K.S(
        "error",
        "Something went wrong. Please try again."
      ))
    );
    if (res.state === "accepted") {
      const connect = function() {
        return K.switchToLive().then(function() {
          startConnecting(K, shadow);
        });
      };
      connect().catch(function(err) {
        K.showError(err, connect);
      });
      return;
    }
    endedWithoutChat(K, res.blocks);
  }
  function poll(w) {
    if (wait !== w) {
      return;
    }
    const seq = ++w.seq;
    window.clearTimeout(w.stall);
    w.stall = window.setTimeout(function() {
      poll(w);
    }, STALL_MS);
    w.K.request("GET", "live/status", { id: w.id }).then(function(res) {
      if (wait === w && w.seq === seq) {
        window.clearTimeout(w.stall);
        w.errors = 0;
        onStatus(w, res);
      }
    }).catch(function(err) {
      if (wait !== w || w.seq !== seq) {
        return;
      }
      window.clearTimeout(w.stall);
      w.errors++;
      if (w.errors >= MAX_POLL_ERRORS) {
        giveUp(w, err);
      } else {
        schedulePoll(w);
      }
    });
  }
  function schedulePoll(w) {
    window.clearTimeout(w.poll);
    w.poll = window.setTimeout(function() {
      poll(w);
    }, POLL_MS);
  }
  function tick(w) {
    const left = Math.ceil((w.until - Date.now()) / 1e3);
    w.clock.textContent = clockText(Math.max(0, left));
    w.fill.style.width = Math.max(0, Math.min(100, left / w.total * 100)) + "%";
    if (left <= 0 && !w.final) {
      w.final = true;
      window.clearTimeout(w.poll);
      poll(w);
    }
  }
  function waitCard(K) {
    const card = K.h("div", "cp-gchat__wait");
    const top = K.h("div", "cp-gchat__wait-top");
    const dots = K.h("span", "cp-gchat__dots", "", {
      "aria-hidden": "true"
    });
    dots.append(
      K.h("i", "cp-gchat__dot"),
      K.h("i", "cp-gchat__dot"),
      K.h("i", "cp-gchat__dot")
    );
    const clock = K.h("span", "cp-gchat__timer is-dark", "", {
      role: "timer"
    });
    top.append(
      dots,
      K.h(
        "span",
        "cp-gchat__wait-text",
        K.S("waiting", "Waiting for someone to answer")
      ),
      clock
    );
    const bar = K.h("span", "cp-gchat__wait-bar", "", {
      "aria-hidden": "true"
    });
    const fill = K.h("i", "cp-gchat__wait-fill");
    bar.appendChild(fill);
    const cancel = K.pill(K.S("cancel", "Cancel"), cancelWait);
    card.append(top, bar, cancel);
    return { card, clock, fill, cancel };
  }
  function startWaiting(K, res) {
    K.retire();
    K.say(res.say);
    const parts = waitCard(K);
    K.add(parts.card);
    K.focusOn(parts.cancel);
    const total = parseInt(res.expires_in, 10) || 60;
    const w = {
      K,
      id: res.id,
      card: parts.card,
      clock: parts.clock,
      fill: parts.fill,
      total,
      until: Date.now() + total * 1e3,
      errors: 0,
      final: false,
      poll: 0,
      stall: 0,
      seq: 0,
      tick: 0
    };
    wait = w;
    if (!hooked) {
      hooked = true;
      K.onClose(cancelWait);
      window.addEventListener("pagehide", cancelWait);
    }
    w.tick = window.setInterval(function() {
      tick(w);
    }, 1e3);
    tick(w);
    schedulePoll(w);
  }
  function askLive(K, name, btn) {
    if (btn.disabled) {
      return;
    }
    btn.disabled = true;
    K.request("POST", "live/request", { name, context: K.context() }).then(function(res) {
      startWaiting(K, res);
    }).catch(function(err) {
      btn.disabled = false;
      K.say(K.errorText(err));
      if (err && err.code === "offline") {
        K.retire();
        endedWithoutChat(K, err.body && err.body.blocks);
      }
    });
  }
  function liveRequest(K, block) {
    const id = "cp-gchat-f-live-" + ++uid;
    const form = K.h("form", "cp-gchat__form");
    const field = K.h("div", "cp-gchat__field");
    field.appendChild(
      K.h("label", "cp-gchat__label", K.S("name", "Name"), {
        for: id
      })
    );
    const input = K.h("input", "cp-gchat__input", "", {
      id,
      name: "name",
      type: "text",
      autocomplete: "name",
      maxlength: String(FIELDS.name.max),
      placeholder: K.S("namePh", "")
    });
    field.appendChild(input);
    const btn = K.h("button", "cp-gchat__pill is-primary", block.label, {
      type: "submit"
    });
    form.append(field, btn);
    form.addEventListener("submit", function(ev) {
      ev.preventDefault();
      askLive(K, input.value.trim(), btn);
    });
    K.choices(form);
    K.focusOn(btn);
  }
  PARTS.forms = { messageForm, liveRequest, endConnecting };
})();
