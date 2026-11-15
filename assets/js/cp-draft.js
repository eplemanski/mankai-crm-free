(function() {
  "use strict";
  const PREFIX = "cp_draft:";
  const TTL_MS = 7 * 24 * 60 * 60 * 1e3;
  function read(key) {
    try {
      const raw = window.localStorage.getItem(PREFIX + key);
      if (!raw) {
        return null;
      }
      const item = JSON.parse(raw);
      if (!item || typeof item.text !== "string") {
        return null;
      }
      if (Date.now() - (item.at || 0) > TTL_MS) {
        window.localStorage.removeItem(PREFIX + key);
        return null;
      }
      return item;
    } catch {
      return null;
    }
  }
  window.mankaiDraft = {
    get(key) {
      const item = read(key);
      return item ? item.text : "";
    },
    set(key, text) {
      try {
        if (!String(text).trim()) {
          window.localStorage.removeItem(PREFIX + key);
          return;
        }
        window.localStorage.setItem(
          PREFIX + key,
          JSON.stringify({ text: String(text), at: Date.now() })
        );
      } catch {
      }
    },
    clear(key) {
      try {
        window.localStorage.removeItem(PREFIX + key);
      } catch {
      }
    }
  };
})();
