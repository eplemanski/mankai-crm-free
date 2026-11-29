(function() {
  var root = document.getElementById(window.mankaiSessionQAttach.rootId);
  if (!root) return;
  var ajaxBase = root.getAttribute("data-cp-attach-ajax") || "";
  var btn = root.querySelector(".cp-sv-q-attach-submit");
  var msg = root.querySelector(".cp-sv-q-attach-msg");
  var search = root.querySelector(".cp-sv-q-attach-search");
  var empty = root.querySelector(".cp-sv-q-attach-none");
  if (!btn) return;
  function selectedId() {
    var r = root.querySelector(".cp-sv-q-attach-opt__input:checked");
    return r ? r.value || "" : "";
  }
  function applyFilter() {
    var q = (search && search.value ? search.value : "").trim().toLowerCase();
    var cards = root.querySelectorAll(".cp-sv-q-attach-opt");
    var shown = 0;
    for (var i = 0; i < cards.length; i++) {
      var hay = (cards[i].getAttribute("data-search") || "").toLowerCase();
      var match = !q || hay.indexOf(q) !== -1;
      cards[i].hidden = !match;
      if (match) shown++;
    }
    if (empty) empty.hidden = shown > 0;
  }
  if (search) {
    search.addEventListener("input", applyFilter);
    search.addEventListener("search", applyFilter);
  }
  btn.addEventListener("click", function() {
    var fid = selectedId();
    if (!fid) {
      if (msg) msg.textContent = window.mankaiSessionQAttach.pick;
      return;
    }
    btn.disabled = true;
    if (msg) msg.textContent = "";
    var fd = new FormData();
    fd.append("action", "mankai_portal_attach_session_questionnaire");
    fd.append("session_id", btn.getAttribute("data-session-id") || "");
    fd.append("form_id", fid);
    fd.append("nonce", btn.getAttribute("data-nonce") || "");
    fetch(ajaxBase, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(d) {
      if (d.success) {
        window.location.reload();
      } else {
        if (msg)
          msg.textContent = d.data && d.data.message ? d.data.message : window.mankaiSessionQAttach.attachFailed;
        btn.disabled = false;
      }
    }).catch(function() {
      if (msg)
        msg.textContent = window.mankaiSessionQAttach.network;
      btn.disabled = false;
    });
  });
})();
