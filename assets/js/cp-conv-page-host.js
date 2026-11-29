(function() {
  "use strict";
  if (window.MankaiConvPageHost) {
    return;
  }
  const GLOBALS = ["mankaiConversationPoll"];
  const DIALOG = "cp-conv-compose";
  const boots = /* @__PURE__ */ new Map();
  let running = null;
  function readGlobals() {
    const kept = {};
    GLOBALS.forEach(function(name) {
      if (Object.prototype.hasOwnProperty.call(window, name)) {
        const value = window[name];
        kept[name] = {
          value: value && "object" === typeof value ? Object.assign({}, value) : value
        };
      }
    });
    return kept;
  }
  function putGlobalsBack(kept) {
    GLOBALS.forEach(function(name) {
      if (kept[name]) {
        window[name] = kept[name].value;
      } else {
        delete window[name];
      }
    });
    if (window.mankaiConversationPoll) {
      window.mankaiConversationPoll.conversationId = 0;
      window.mankaiConversationPoll.csrf = "";
    }
  }
  function hostFor(run, options) {
    return {
      on(target, type, handler, opts) {
        target.addEventListener(type, handler, opts);
        run.offs.push(function() {
          target.removeEventListener(type, handler, opts);
        });
      },
      later(handler, ms) {
        const id = window.setTimeout(function() {
          run.timers.delete(id);
          handler();
        }, ms);
        run.timers.add(id);
        return id;
      },
      every(handler, ms) {
        const id = window.setInterval(handler, ms);
        run.timers.add(id);
        return id;
      },
      observe(target, config, callback) {
        const watch = new window.MutationObserver(callback);
        watch.observe(target, config);
        run.offs.push(function() {
          watch.disconnect();
        });
        return watch;
      },
      keep(hooks) {
        run.hooks.push(hooks || {});
      },
      // Whether the address on show is the Messages page's: a visit to another screen leaves it by itself.
      onMessagesAddress() {
        const here = new URL(window.location.href);
        const route = here.searchParams.get("route") || "";
        const staffPage = "mankai" === here.searchParams.get("page") || /admin\.php$/i.test(here.pathname);
        return !staffPage || /^conversations(\/\d+)?$/.test(route);
      },
      go(href) {
        if (options.navigate) {
          options.navigate(href);
        } else {
          window.location.href = href;
        }
      }
    };
  }
  function openId() {
    const thread = document.querySelector(
      "[data-cp-conv-thread][data-conversation-id]"
    );
    return thread ? parseInt(thread.getAttribute("data-conversation-id"), 10) || 0 : 0;
  }
  function takeTokens(fresh) {
    const poll = window.mankaiConversationPoll;
    const tokens = {};
    if (fresh.restNonce) {
      tokens.nonce = fresh.restNonce;
      if (poll) {
        poll.nonce = fresh.restNonce;
      }
      const root = document.querySelector("[data-cp-conv-workspace]");
      if (root) {
        root.setAttribute("data-nonce", fresh.restNonce);
      }
    }
    if (fresh.csrf && Number(fresh.conversation) === openId()) {
      tokens.csrf = fresh.csrf;
      if (poll) {
        poll.csrf = fresh.csrf;
      }
      document.querySelectorAll(
        '[data-csrf], #cp-conv-reply input[name="csrf"]'
      ).forEach(function(el) {
        if ("INPUT" === el.tagName) {
          el.value = fresh.csrf;
        } else {
          el.setAttribute("data-csrf", fresh.csrf);
        }
      });
    }
    if (window.mankaiConversationPoller) {
      window.mankaiConversationPoller.refreshTokens(tokens);
    }
  }
  function takeGlobalNonce(fresh) {
    ["mankaiConvListener", "mankaiGchatStaff"].forEach(
      function(name) {
        if (fresh.restNonce && window[name]) {
          window[name].nonce = fresh.restNonce;
        }
      }
    );
  }
  function onTick(event, data) {
    const fresh = data && data.mankai_conv ? data.mankai_conv : null;
    if (!fresh) {
      return;
    }
    takeGlobalNonce(fresh);
    if (running) {
      takeTokens(fresh);
    }
  }
  function onSend(event, data) {
    if (running && data && "object" === typeof data) {
      data.mankai_conv = { conversation: openId() };
    }
  }
  if (window.jQuery) {
    window.jQuery(document).on("heartbeat-send", onSend);
    window.jQuery(document).on("heartbeat-tick", onTick);
  }
  function cleanUp() {
    if (window.mankaiChoiceDialog) {
      window.mankaiChoiceDialog.close(DIALOG);
    }
    document.querySelectorAll("body > #" + DIALOG).forEach(function(dialog) {
      dialog.remove();
    });
    if (window.mankaiConversationPoller) {
      window.mankaiConversationPoller.releaseGlobals();
    }
  }
  function paceChecks() {
    const gchat = window.mankaiGchatStaffApi;
    if (gchat && "function" === typeof gchat.repace) {
      gchat.repace();
    }
  }
  function stop() {
    const run = running;
    if (!run) {
      return;
    }
    running = null;
    run.hooks.slice().reverse().forEach(function(hooks) {
      if (hooks.stop) {
        hooks.stop();
      }
    });
    run.offs.splice(0).forEach(function(off) {
      off();
    });
    run.timers.forEach(function(id) {
      window.clearTimeout(id);
      window.clearInterval(id);
    });
    run.timers.clear();
    cleanUp();
    putGlobalsBack(run.kept);
    window.setTimeout(paceChecks, 0);
  }
  function start(data, options) {
    stop();
    const run = {
      offs: [],
      timers: /* @__PURE__ */ new Set(),
      hooks: [],
      kept: readGlobals(),
      options: options || {}
    };
    running = run;
    window.mankaiConversationPoll = Object.assign(
      {},
      window.mankaiConversationPoll,
      data || {}
    );
    const host = hostFor(run, run.options);
    boots.forEach(function(boot) {
      boot(host);
    });
    if (run.options.app && window.mankaiConvListenerHelpers && window.mankaiConvListenerHelpers.ensure) {
      window.mankaiConvListenerHelpers.ensure();
    }
    paceChecks();
  }
  function register(name, boot) {
    boots.set(name, boot);
    if (running) {
      boot(hostFor(running, running.options));
    }
  }
  function auto() {
    if (!running && document.querySelector("[data-cp-conv-workspace]") && !document.querySelector("[data-mankai-app]")) {
      start(window.mankaiConversationPoll);
    }
  }
  window.MankaiConvPageHost = {
    register,
    start,
    stop,
    auto,
    /**
     * What the running scripts hold, for the tests: listeners on the document and the window, and timers.
     *
     * @return {{listeners: number, timers: number}} The counts.
     */
    counts() {
      return {
        listeners: running ? running.offs.length : 0,
        timers: running ? running.timers.size : 0
      };
    }
  };
})();
