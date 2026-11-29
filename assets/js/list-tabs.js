(function() {
  if (window.mankaiListTabsReady) {
    return;
  }
  window.mankaiListTabsReady = true;
  function select(nav, tab) {
    const key = tab.getAttribute("data-tab") || "";
    const target = document.getElementById(
      nav.getAttribute("data-target") || ""
    );
    if (!target) {
      return false;
    }
    let shown = 0;
    target.querySelectorAll("[data-cp-tab]").forEach(function(card) {
      const on = "" === key || card.getAttribute("data-cp-tab") === key;
      card.hidden = !on;
      shown += on ? 1 : 0;
    });
    const empty = document.getElementById(
      nav.getAttribute("data-empty") || ""
    );
    if (empty) {
      empty.hidden = shown > 0;
    }
    nav.querySelectorAll(".cp-list-tabs__tab").forEach(
      function(other) {
        const on = other === tab;
        other.classList.toggle("is-active", on);
        if (on) {
          other.setAttribute("aria-current", "page");
        } else {
          other.removeAttribute("aria-current");
        }
      }
    );
    const param = nav.getAttribute("data-param");
    if (param && window.history && window.history.replaceState) {
      const url = new URL(window.location.href);
      if (key) {
        url.searchParams.set(param, key);
      } else {
        url.searchParams.delete(param);
      }
      window.history.replaceState(
        window.history.state,
        "",
        url.toString()
      );
    }
    target.dispatchEvent(
      new CustomEvent("cp:list-tabs-change", {
        bubbles: true,
        detail: { tab: key }
      })
    );
    return true;
  }
  document.addEventListener("click", function(event) {
    const tab = event.target.closest ? event.target.closest(".cp-list-tabs__tab") : null;
    if (!tab || event.defaultPrevented || 0 !== event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return;
    }
    const nav = tab.closest("[data-cp-list-tabs]");
    if (nav && select(nav, tab)) {
      event.preventDefault();
    }
  });
})();
