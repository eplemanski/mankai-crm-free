(function() {
  const el = document.querySelector("[data-hub-kind]");
  if (!el || !window.history || !history.replaceState) {
    return;
  }
  const kind = el.getAttribute("data-hub-kind") || "";
  let url;
  try {
    url = new URL(window.location.href);
  } catch {
    return;
  }
  url.searchParams.delete("session_id");
  url.searchParams.delete("quote_id");
  url.searchParams.delete("cp_bill_project");
  url.searchParams.delete("gallery_id");
  if (kind === "gallery") {
    const g = el.getAttribute("data-gallery-id");
    if (g) {
      url.searchParams.set("gallery_id", g);
    }
  }
  if (kind === "session") {
    const s = el.getAttribute("data-session-id");
    if (s) {
      url.searchParams.set("session_id", s);
    }
  }
  if (kind === "quote") {
    const q = el.getAttribute("data-quote-id");
    if (q) {
      url.searchParams.set("quote_id", q);
    }
  }
  if (kind === "invoice") {
    const i = el.getAttribute("data-invoice-id") || el.getAttribute("data-cp-bill-project");
    if (i) {
      url.searchParams.set("cp_bill_project", i);
    }
  }
  history.replaceState({}, "", url.pathname + url.search + url.hash);
})();
