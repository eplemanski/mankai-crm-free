window.MankaiConvPageHost.register("draft", function(host) {
  "use strict";
  if (!window.mankaiDraft) {
    return;
  }
  function keyOf(textarea) {
    const thread = textarea.closest("[data-cp-conv-thread]");
    const id = thread ? parseInt(thread.getAttribute("data-conversation-id"), 10) : 0;
    return id ? "conv:" + id : "";
  }
  function replyBox() {
    return document.getElementById("cp-conv-reply-body");
  }
  function restore() {
    const box = replyBox();
    if (!box || box.getAttribute("data-cp-draft-ready") === "1") {
      return;
    }
    const key = keyOf(box);
    if (!key) {
      return;
    }
    box.setAttribute("data-cp-draft-ready", "1");
    const text = window.mankaiDraft.get(key);
    if (text && !box.value) {
      box.value = text;
      box.dispatchEvent(new Event("input", { bubbles: true }));
    }
  }
  host.on(document, "input", function(e) {
    if (e.target !== replyBox()) {
      return;
    }
    const key = keyOf(e.target);
    if (key) {
      window.mankaiDraft.set(key, e.target.value);
    }
  });
  host.on(
    document,
    "submit",
    function(e) {
      const box = replyBox();
      if (box && e.target.contains(box)) {
        const key = keyOf(box);
        if (key) {
          window.mankaiDraft.clear(key);
        }
      }
    },
    true
  );
  let timer = null;
  function onChange() {
    window.clearTimeout(timer);
    timer = host.later(restore, 60);
  }
  host.observe(document.body, { childList: true, subtree: true }, onChange);
  restore();
});
window.MankaiConvPageHost.auto();
