(function() {
  "use strict";
  function node(tag, className, text) {
    const el = document.createElement(tag);
    if (className) {
      el.className = className;
    }
    if (text) {
      el.textContent = text;
    }
    return el;
  }
  function send(claim, fields, retry) {
    const body = new window.FormData();
    body.append("action", "mankai_bf_claim_confirm");
    body.append("nonce", claim.nonce);
    body.append("token", claim.token);
    body.append("email", claim.email);
    Object.keys(fields).forEach(function(key) {
      body.append(key, fields[key]);
    });
    return window.fetch(claim.ajax, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then(function(response) {
      return response.text();
    }).then(function(text) {
      let reply = null;
      try {
        reply = JSON.parse(text);
      } catch {
        reply = null;
      }
      if (retry && reply && !reply.success && reply.data && "cp_bf_nonce" === reply.data.code && reply.data.nonce) {
        claim.nonce = reply.data.nonce;
        return send(claim, fields, false);
      }
      return reply;
    });
  }
  function messageOf(reply, text) {
    return reply && reply.data && reply.data.message ? String(reply.data.message) : text.network;
  }
  function build(claim) {
    const text = claim.text;
    const panel = node("div", "cp-bf-claim");
    const lede = node("p", "cp-bf-claim__lede", text.lede);
    const status = node("p", "cp-bf-claim__status");
    panel.setAttribute("data-mk-bf-claim", "");
    status.setAttribute("role", "status");
    panel.appendChild(node("h3", "cp-bf-claim__title", text.title));
    panel.appendChild(lede);
    const form = node("form", "cp-bf-claim__form");
    const label = node("label", "cp-bf-claim__label", text.label);
    const input = node("input", "cp-bf-input cp-bf-claim__input");
    const button = node(
      "button",
      "cp-bf-btn cp-bf-btn--primary cp-bf-claim__button",
      text.button
    );
    const resend = node("button", "cp-bf-claim__resend", text.resend);
    label.setAttribute("for", "cp-bf-claim-code");
    input.id = "cp-bf-claim-code";
    input.type = "text";
    input.required = true;
    input.placeholder = "123 456";
    input.setAttribute("inputmode", "numeric");
    input.setAttribute("autocomplete", "one-time-code");
    button.type = "submit";
    resend.type = "button";
    form.appendChild(label);
    form.appendChild(input);
    form.appendChild(button);
    form.addEventListener("submit", function(event) {
      event.preventDefault();
      button.disabled = true;
      send(claim, { step: "verify", code: input.value }, true).then(
        function(reply) {
          status.textContent = messageOf(reply, text);
          if (reply && reply.success) {
            const next = document.querySelector(
              ".mk-ba__receipt-next li"
            );
            form.hidden = true;
            resend.hidden = true;
            lede.hidden = true;
            status.className = "cp-bf-claim__status is-done";
            if (next && reply.data.next) {
              next.textContent = reply.data.next;
            }
            return;
          }
          button.disabled = false;
        }
      );
    });
    resend.addEventListener("click", function() {
      resend.disabled = true;
      send(claim, { step: "resend" }, true).then(function(reply) {
        status.textContent = messageOf(reply, text);
        resend.disabled = false;
      });
    });
    panel.appendChild(form);
    panel.appendChild(resend);
    panel.appendChild(status);
    return panel;
  }
  function mount(panel, claim) {
    const receipt = document.querySelector(".mk-ba__receipt-card");
    if (receipt) {
      const first = receipt.querySelector(".mk-ba__receipt-next li");
      if (first) {
        first.textContent = claim.text.next;
      }
      receipt.insertBefore(
        panel,
        receipt.querySelector(".mk-ba__receipt-actions")
      );
      return;
    }
    const done = document.getElementById("cp-bf-step-done");
    if (done) {
      done.appendChild(panel);
    }
  }
  function rememberBooked(reply) {
    const booked = reply && reply.success && reply.data && reply.data.booked;
    if (!booked || !document.querySelector("[data-mk-ba]") || !window.URL) {
      return;
    }
    const url = new window.URL(window.location.href);
    url.searchParams.set("cp_bf_booked", String(booked));
    window.history.replaceState(window.history.state, "", url.toString());
  }
  window.mankaiBfClaimOffer = function(reply) {
    rememberBooked(reply);
    const claim = reply && reply.success && reply.data && reply.data.claim;
    if (!claim || !claim.token || !claim.text) {
      return reply;
    }
    const old = document.querySelector("[data-mk-bf-claim]");
    if (old) {
      old.remove();
    }
    mount(build(claim), claim);
    if (window.MANKAI_BF && window.MANKAI_BF.settings) {
      window.MANKAI_BF.settings.redirect_url = "";
    }
    return reply;
  };
})();
