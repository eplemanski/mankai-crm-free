(function() {
  "use strict";
  const PARTS = window.mankaiConvWidgetParts = window.mankaiConvWidgetParts || {};
  let codeError = "";
  let codeNote = "";
  let busy = false;
  function field(host, f) {
    return '<div class="cp-conv-id__row"><label for="' + f.id + '">' + host.esc(f.label) + '</label><input class="cp-conv-id__field" id="' + f.id + '" name="' + f.name + '" type="' + f.type + '" autocomplete="' + f.auto + '" placeholder="' + host.esc(f.ph) + '"' + (f.required ? " required" : "") + (f.extra || "") + "></div>";
  }
  function promptHtml(host) {
    const S = host.S;
    return '<details class="identity-prompt" data-cp-id-state="identity-prompt"' + (host.identity.open ? " open" : "") + "><summary>" + host.esc(S("identifyTitle")) + "</summary><p>" + host.esc(S("identifyBody")) + '</p><form data-cp-identify><div class="cp-conv-id__names">' + field(host, {
      id: "cp-conv-id-first",
      name: "first_name",
      type: "text",
      auto: "given-name",
      label: S("firstName"),
      ph: S("firstNamePh"),
      required: true
    }) + field(host, {
      id: "cp-conv-id-last",
      name: "last_name",
      type: "text",
      auto: "family-name",
      label: S("lastName"),
      ph: S("lastNamePh")
    }) + "</div>" + field(host, {
      id: "cp-conv-id-email",
      name: "email",
      type: "email",
      auto: "email",
      label: S("email"),
      ph: S("emailPh"),
      required: true
    }) + '<div class="cp-conv-id__actions"><button type="submit" class="cp-conv-id__btn">' + host.esc(S("identifySubmit")) + '</button><button type="button" class="cp-conv-id__btn is-quiet" data-cp-id-skip>' + host.esc(S("identifySkip")) + "</button></div></form></details>";
  }
  function codeHtml(host, v) {
    const S = host.S;
    return '<div class="identity-prompt" data-cp-id-state="verification-pending"><p>' + host.esc(S("pendingTo").replace("%s", v.pendingEmail)) + "</p><form data-cp-code novalidate>" + field(host, {
      id: "cp-conv-id-code",
      name: "code",
      type: "text",
      auto: "one-time-code",
      label: S("codeLabel"),
      ph: S("codePh"),
      required: true,
      extra: ' inputmode="numeric" maxlength="7" pattern="[0-9 ]*"'
    }) + '<p class="cp-conv-id__error" role="alert"' + (codeError ? "" : " hidden") + ">" + host.esc(codeError) + '</p><p class="cp-conv-id__note" role="status"' + (codeNote ? "" : " hidden") + ">" + host.esc(codeNote) + '</p><div class="cp-conv-id__actions"><button type="submit" class="cp-conv-id__btn is-confirm"' + (busy ? " disabled" : "") + ">" + host.esc(S(busy ? "sending" : "codeSubmit")) + '</button><button type="button" class="cp-conv-id__link" data-cp-code-resend>' + host.esc(S("codeResend")) + "</button></div></form></div>";
  }
  function html(host) {
    const v = host.state();
    if (v.visitorState === "verified" || !v.conversationId || !v.hasMessages || v.convStatus && v.convStatus !== "open") {
      return "";
    }
    if (v.visitorState === "pending" && v.pendingEmail) {
      return codeHtml(host, v);
    }
    if (v.visitorState === "pending") {
      return '<div class="identity-prompt" data-cp-id-state="verification-pending"><p>' + host.esc(host.S("pending")) + "</p></div>";
    }
    if (host.identity.dismissed || host.identity.submitted) {
      return "";
    }
    return promptHtml(host);
  }
  function value(form, name) {
    return String(
      (form.querySelector('[name="' + name + '"]') || {}).value || ""
    ).trim();
  }
  function onIdentify(host, ev) {
    ev.preventDefault();
    const form = ev.target;
    const email = value(form, "email");
    if (!email) {
      return;
    }
    const name = (value(form, "first_name") + " " + value(form, "last_name")).trim();
    host.setState("identity-submitted");
    host.request("POST", "public/conversation/identify", {
      name,
      email,
      csrf: host.state().csrf
    }).then(function() {
      host.identity.submitted = true;
      codeError = "";
      codeNote = "";
      host.applyMeta({
        visitor_state: "pending",
        pending_email: email
      });
      host.setState("verification-pending");
      host.paint();
      host.announce(host.S("identifyThanks"));
      const input = host.el("#cp-conv-id-code");
      if (input) {
        input.focus();
      }
    }).catch(function() {
      host.setState("identity-prompt");
      host.paint();
    });
  }
  function refused(host, res) {
    codeError = res && res.data && res.data.message || host.S("codeFailed");
    host.paint();
    host.announce(codeError);
    const input = host.el("#cp-conv-id-code");
    if (input) {
      input.focus();
      input.select();
    }
  }
  function onCode(host, ev) {
    ev.preventDefault();
    const code = value(ev.target, "code").replace(/\D/g, "");
    if (busy || code.length !== 6) {
      refused(host, null);
      return;
    }
    const before = host.state().conversationId;
    busy = true;
    codeNote = "";
    host.paint();
    host.request("POST", "public/conversation/confirm", {
      code,
      csrf: host.state().csrf
    }).then(function(res) {
      busy = false;
      if (!res.ok || !res.data || !res.data.ok) {
        refused(host, res);
        return;
      }
      codeError = "";
      host.applyMeta(res.data);
      host.announce(res.data.message || "");
      if (parseInt(res.data.conversation_id, 10) !== before) {
        host.reload();
      } else {
        host.paint();
      }
    }).catch(function() {
      busy = false;
      refused(host, null);
    });
  }
  function onResend(host) {
    codeError = "";
    host.request("POST", "public/conversation/resend", {
      csrf: host.state().csrf
    }).then(function(res) {
      codeNote = res.ok && res.data && res.data.ok ? host.S("codeSent") : res.data && res.data.message || host.S("codeFailed");
      host.paint();
      host.announce(codeNote);
    });
  }
  function bind(host) {
    const form = host.el("[data-cp-identify]");
    const prompt = host.el("details.identity-prompt");
    const skip = host.el("[data-cp-id-skip]");
    const code = host.el("[data-cp-code]");
    const resend = host.el("[data-cp-code-resend]");
    if (form) {
      form.addEventListener("submit", function(ev) {
        onIdentify(host, ev);
      });
    }
    if (prompt) {
      prompt.addEventListener("toggle", function() {
        host.identity.open = prompt.open;
      });
    }
    if (skip) {
      skip.addEventListener("click", function() {
        host.identity.dismissed = true;
        host.storeSet("id_skip", "1");
        host.setState("anonymous-composing");
        host.paint();
        host.focusComposer();
      });
    }
    if (code) {
      code.addEventListener("submit", function(ev) {
        onCode(host, ev);
      });
    }
    if (resend) {
      resend.addEventListener("click", function() {
        onResend(host);
      });
    }
  }
  PARTS.identity = { html, bind };
})();
