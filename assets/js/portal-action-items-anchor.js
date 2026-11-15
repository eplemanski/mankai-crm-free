(function() {
  const OLD_HASH = "#cp-portal-action-items";
  function targetId() {
    return document.getElementById("cp-svp-todos") ? "cp-svp-todos" : "cp-home-tasks-title";
  }
  function scrollToId(id) {
    const h = document.getElementById(id);
    if (h) {
      h.scrollIntoView({ behavior: "smooth", block: "start" });
    }
  }
  function remap() {
    if (window.location.hash !== OLD_HASH) {
      return "";
    }
    const id = targetId();
    if (window.history.replaceState) {
      window.history.replaceState(
        null,
        "",
        window.location.pathname + window.location.search + "#" + id
      );
    }
    return id;
  }
  function onHash() {
    const id = remap();
    if (id) {
      scrollToId(id);
    }
  }
  const first = remap();
  if (first) {
    setTimeout(function() {
      scrollToId(first);
    }, 160);
  }
  window.addEventListener("hashchange", onHash);
  window.addEventListener("load", onHash);
  setTimeout(onHash, 400);
})();
