(function() {
  const ajaxUrl = window.mankaiQview.ajaxUrl;
  const nonce = window.mankaiQview.nonce;
  const modal = document.getElementById("cp-fb-qview-modal");
  const bodyEl = document.getElementById("cp-fb-qview-modal-body");
  if (!modal || !bodyEl) {
    return;
  }
  function openModal(postId) {
    bodyEl.innerHTML = '<p class="cp-shell-popup__state">' + window.mankaiQview.i18n.loading + "</p>";
    modal.hidden = false;
    modal.setAttribute("aria-hidden", "false");
    document.body.style.overflow = "hidden";
    const params = new URLSearchParams();
    params.append("action", "mankai_fb_view_questionnaire");
    params.append("nonce", nonce);
    params.append("post_id", String(postId));
    fetch(ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"
      },
      body: params.toString()
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      if (resp.success && resp.data && resp.data.html) {
        bodyEl.innerHTML = resp.data.html;
      } else {
        const msg = resp.data && resp.data.message ? resp.data.message : window.mankaiQview.i18n.unableToLoad;
        bodyEl.innerHTML = '<p class="cp-shell-popup__state cp-shell-popup__state--error">' + String(msg) + "</p>";
      }
    }).catch(function() {
      bodyEl.innerHTML = '<p class="cp-shell-popup__state cp-shell-popup__state--error">' + window.mankaiQview.i18n.networkError + "</p>";
    });
  }
  function closeModal() {
    modal.hidden = true;
    modal.setAttribute("aria-hidden", "true");
    document.body.style.overflow = "";
    bodyEl.innerHTML = "";
  }
  document.addEventListener("click", function(e) {
    const t = e.target.closest("[data-cp-qview-post]");
    if (t) {
      e.preventDefault();
      const pid = t.getAttribute("data-cp-qview-post");
      if (pid) {
        openModal(pid);
      }
      return;
    }
    if (e.target.closest("[data-cp-qview-close]") || e.target === modal) {
      closeModal();
    }
  });
  document.addEventListener("keydown", function(e) {
    if (e.key === "Escape" && !modal.hidden) {
      closeModal();
    }
  });
})();
