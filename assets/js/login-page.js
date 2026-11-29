(function() {
  const slides = window.mankaiLoginPage.slides;
  const layout = window.mankaiLoginPage.layout;
  const i18n = window.mankaiLoginPage.i18n;
  function setPlaceholder(sel, text) {
    const el = document.querySelector(sel);
    if (!el) {
      return;
    }
    if (!el.getAttribute("placeholder")) {
      el.setAttribute("placeholder", text);
    }
  }
  function setPlaceholders() {
    const b = document.body;
    const isLost = b.classList.contains("login-action-lostpassword");
    const isRegister = b.classList.contains("login-action-register");
    const isReset = b.classList.contains("login-action-rp") || b.classList.contains("login-action-resetpass");
    if (isReset) {
      setPlaceholder("#pass1", i18n.newPassword);
      setPlaceholder("#pass2", i18n.confirmPassword);
    } else if (isLost) {
      setPlaceholder("#user_login", i18n.user);
    } else if (isRegister) {
      setPlaceholder("#user_login", i18n.username);
      setPlaceholder("#user_email", i18n.email);
    } else {
      setPlaceholder("#user_login", i18n.user);
      setPlaceholder("#user_pass", i18n.password);
    }
  }
  function mountSlider() {
    if (layout === "minimal") {
      return;
    }
    const right = document.querySelector(".epl-right");
    if (!right || !slides.length) {
      return;
    }
    const slideEls = slides.map(function(s, i) {
      const el = document.createElement("div");
      el.className = "epl-slide" + (i === 0 ? " is-active" : "");
      el.style.backgroundImage = "url(" + JSON.stringify(s.url) + ")";
      right.insertBefore(el, right.firstChild);
      return el;
    });
    const dots = document.createElement("div");
    dots.className = "epl-dots";
    right.appendChild(dots);
    const credit = right.querySelector(".epl-credit");
    let idx = 0;
    let timer = null;
    function setCredit(i) {
      if (!credit) {
        return;
      }
      const a = credit.querySelector("a");
      if (!a) {
        return;
      }
      const s = slides[i];
      credit.hidden = !s.credit_text && !s.credit_url;
      if (credit.hidden) {
        return;
      }
      a.href = s.credit_url || "#";
      const ct = s.credit_text || "";
      if (ct.toLowerCase().indexOf("photo by") === 0) {
        credit.firstChild.nodeValue = i18n.photoBy + " ";
        a.textContent = ct.replace(/^Photo by\s*/i, "");
      } else {
        credit.firstChild.nodeValue = "";
        a.textContent = ct;
      }
    }
    const dotEls = slides.map(function(_, i) {
      const d = document.createElement("div");
      d.className = "epl-dot" + (i === 0 ? " is-active" : "");
      const fill = document.createElement("span");
      d.appendChild(fill);
      dots.appendChild(d);
      d.addEventListener("click", function() {
        go(i);
      });
      return d;
    });
    function restartDot(i) {
      dotEls.forEach(function(el, k) {
        const span = el.querySelector("span");
        if (!span) {
          return;
        }
        span.style.transition = "none";
        span.style.width = "0%";
        void span.offsetWidth;
        if (k === i) {
          span.style.transition = "width 5.2s linear";
          span.style.width = "100%";
        }
      });
    }
    function go(next) {
      idx = (next + slides.length) % slides.length;
      slideEls.forEach(function(el, i) {
        el.classList.toggle("is-active", i === idx);
      });
      dotEls.forEach(function(el, i) {
        el.classList.toggle("is-active", i === idx);
      });
      setCredit(idx);
      restartDot(idx);
      if (timer) {
        clearInterval(timer);
      }
      timer = setInterval(function() {
        go(idx + 1);
      }, 5200);
    }
    go(0);
  }
  function wireLoginLoading() {
    const form = document.getElementById("loginform") || document.getElementById("cp-codeform");
    const btn = document.getElementById("wp-submit");
    if (!form || !btn) {
      return;
    }
    const step = form.querySelector('input[name="cp_code_step"]');
    const busyLabel = step && step.value === "send" ? i18n.sending : i18n.signingIn;
    const label = btn.value;
    let busy = false;
    form.addEventListener("submit", function(e) {
      if (busy) {
        e.preventDefault();
        return;
      }
      busy = true;
      btn.value = busyLabel;
      btn.classList.add("is-loading");
      btn.setAttribute("aria-busy", "true");
    });
    window.addEventListener("pageshow", function(e) {
      if (!e.persisted) {
        return;
      }
      busy = false;
      btn.value = label;
      btn.classList.remove("is-loading");
      btn.removeAttribute("aria-busy");
    });
  }
  function wireResend() {
    const form = document.getElementById("cp-code-resend");
    if (!form) {
      return;
    }
    form.addEventListener("submit", function(e) {
      if (form.dataset.sent) {
        e.preventDefault();
        return;
      }
      form.dataset.sent = "1";
    });
    window.addEventListener("pageshow", function(e) {
      if (e.persisted) {
        delete form.dataset.sent;
      }
    });
  }
  function wireCodeInput() {
    const input = document.getElementById("cp-code");
    if (!input) {
      return;
    }
    const tidy = function() {
      const digits = input.value.replace(/\D/g, "").slice(0, 6);
      input.value = digits.length > 3 ? digits.slice(0, 3) + " " + digits.slice(3) : digits;
    };
    input.addEventListener("input", tidy);
    tidy();
  }
  function keepTypedPassword() {
    const pass1 = document.getElementById("pass1");
    const wrap = pass1 && pass1.closest(".wp-pwd");
    if (!wrap) {
      return;
    }
    pass1.addEventListener("input", function(e) {
      if (e.isTrusted) {
        wrap.classList.remove("is-open");
      }
    });
  }
  function init() {
    setPlaceholders();
    keepTypedPassword();
    mountSlider();
    wireLoginLoading();
    wireCodeInput();
    wireResend();
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
