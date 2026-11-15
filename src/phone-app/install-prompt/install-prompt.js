(function() {
  if (window.mankaiInstallPromptLoaded) {
    return;
  }
  window.mankaiInstallPromptLoaded = true;
  if (window.navigator.webdriver) {
    return;
  }
  const data = window.mankaiInstallPrompt || {};
  const root = document.getElementById(data.rootId);
  if (!root || window.top !== window) {
    return;
  }
  const DAY = 24 * 60 * 60 * 1e3;
  const maxAsks = Number(data.maxAsks) || 3;
  const retryMs = (Number(data.retryDays) || 7) * DAY;
  const settleMs = Number(data.settleMs) || 2500;
  const MAX_WAIT_TRIES = 40;
  const WAIT_MS = 1500;
  const installButton = root.querySelector("[data-cp-install-go]");
  const laterButton = root.querySelector("[data-cp-install-later]");
  const guide = root.querySelector("[data-cp-install-guide]");
  const lead = root.querySelector("[data-cp-install-lead]");
  const leadIos = root.querySelector("[data-cp-install-lead-ios]");
  const isSheet = root.classList.contains("cpm-sheet");
  let kept = null;
  let shown = false;
  let settled = false;
  let waitTries = 0;
  function readState() {
    try {
      const saved = JSON.parse(
        window.localStorage.getItem(data.storageKey) || "{}"
      );
      return {
        asks: Number(saved.n) || 0,
        next: Number(saved.t) || 0,
        done: !!saved.done
      };
    } catch {
      return null;
    }
  }
  function writeState(state) {
    try {
      window.localStorage.setItem(
        data.storageKey,
        JSON.stringify({
          n: state.asks,
          t: state.next,
          done: state.done
        })
      );
      return true;
    } catch {
      return false;
    }
  }
  function markInstalled() {
    const state = readState() || { asks: 0, next: 0 };
    state.done = true;
    writeState(state);
  }
  function runsAsApp() {
    if (window.navigator.standalone === true) {
      return true;
    }
    if (!window.matchMedia) {
      return false;
    }
    return [
      "standalone",
      "fullscreen",
      "minimal-ui",
      "window-controls-overlay"
    ].some(function(mode) {
      return window.matchMedia("(display-mode: " + mode + ")").matches;
    });
  }
  function isIos() {
    const agent = window.navigator.userAgent || "";
    if (/iphone|ipad|ipod/i.test(agent)) {
      return true;
    }
    return window.navigator.platform === "MacIntel" && (window.navigator.maxTouchPoints || 0) > 1;
  }
  function isEmbeddedBrowser() {
    return /FBAN|FBAV|Instagram|Line\/|MicroMessenger|; wv\)/i.test(
      window.navigator.userAgent || ""
    );
  }
  function presented(element) {
    if (!(element.offsetWidth || element.offsetHeight || element.getClientRects().length)) {
      return false;
    }
    for (let node = element; node && node !== document.documentElement; node = node.parentElement) {
      const style = window.getComputedStyle(node);
      if (node.getAttribute("aria-hidden") === "true" || style.display === "none" || style.visibility === "hidden" || Number(style.opacity) === 0) {
        return false;
      }
    }
    return true;
  }
  function busy() {
    const loader = document.getElementById("cp-mankai-loader");
    if (loader && !loader.hidden && loader.classList.contains("is-visible")) {
      return true;
    }
    if (document.visibilityState === "hidden") {
      return true;
    }
    const typing = root.ownerDocument.activeElement;
    if (typing && (/^(input|textarea|select)$/i.test(typing.tagName) || typing.isContentEditable)) {
      return true;
    }
    const layers = document.querySelectorAll(
      '.cpm-sheet:not([hidden]), .cp-account-panel.is-open, [role="dialog"], [aria-modal="true"], dialog[open]'
    );
    return Array.prototype.some.call(layers, function(element) {
      return element !== root && !root.contains(element) && presented(element);
    });
  }
  function onEditorPage() {
    return document.body.classList.contains("cp-portal-layout--builder") || document.body.classList.contains("cp-mwa-editor-fullscreen");
  }
  function open() {
    if (isSheet && window.mankaiAdminPortalSheet) {
      window.mankaiAdminPortalSheet.open(root.id);
      return;
    }
    root.hidden = false;
    window.requestAnimationFrame(function() {
      root.classList.add("is-visible");
    });
  }
  function close() {
    if (isSheet && window.mankaiAdminPortalSheet) {
      window.mankaiAdminPortalSheet.close(root.id);
      return;
    }
    root.classList.remove("is-visible");
    root.hidden = true;
  }
  function consider() {
    if (shown || !settled) {
      return;
    }
    if (isSheet && !window.mankaiAdminPortalSheet) {
      return;
    }
    const withGuide = !kept && isIos() && !isEmbeddedBrowser();
    if (!kept && !withGuide) {
      return;
    }
    const state = readState();
    if (!state || state.done || state.asks >= maxAsks || Date.now() < state.next || runsAsApp() || onEditorPage()) {
      return;
    }
    if (busy()) {
      if (waitTries++ < MAX_WAIT_TRIES) {
        window.setTimeout(consider, WAIT_MS);
      }
      return;
    }
    state.asks += 1;
    state.next = Date.now() + retryMs;
    if (!writeState(state)) {
      return;
    }
    shown = true;
    if (installButton) {
      installButton.hidden = withGuide;
    }
    if (guide) {
      guide.hidden = !withGuide;
    }
    if (lead && leadIos) {
      lead.hidden = withGuide;
      leadIos.hidden = !withGuide;
    }
    open();
  }
  function install() {
    const offer = kept;
    kept = null;
    close();
    if (!offer) {
      return;
    }
    const asked = offer.prompt();
    if (asked && asked.catch) {
      asked.catch(function() {
      });
    }
    if (offer.userChoice && offer.userChoice.then) {
      offer.userChoice.then(function(choice) {
        if (choice && choice.outcome === "accepted") {
          markInstalled();
        }
      }).catch(function() {
      });
    }
  }
  window.addEventListener("beforeinstallprompt", function(event) {
    event.preventDefault();
    kept = event;
    consider();
  });
  window.addEventListener("appinstalled", function() {
    kept = null;
    markInstalled();
    close();
  });
  if (installButton) {
    installButton.addEventListener("click", install);
  }
  if (laterButton) {
    laterButton.addEventListener("click", close);
  }
  document.addEventListener("keydown", function(event) {
    if (event.key === "Escape" && shown && !isSheet && !root.hidden) {
      close();
    }
  });
  function settle() {
    window.setTimeout(function() {
      settled = true;
      consider();
    }, settleMs);
  }
  if (document.readyState === "complete") {
    settle();
  } else {
    window.addEventListener("load", settle);
  }
})();
