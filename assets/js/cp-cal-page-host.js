(function() {
  if (window.MankaiCalPageHost) {
    return;
  }
  const GLOBALS = [
    "mankaiCalPage",
    "mankaiQsStrSelectType",
    "mankaiQsStrNoSlots",
    "mankaiQsStrPickTime",
    "mankaiQsStrPickSlot",
    "mankaiQsStrLoadFailed",
    "mankaiQsStrNetworkError",
    "mankaiQsStrPrevMonth",
    "mankaiQsStrNextMonth",
    "mankaiCalMonths",
    "mankaiCalDays",
    "mankaiCalAfterBlockedDelete",
    "mankaiCalOpenNotesModal",
    "mankaiCalCloseNotesModal",
    "mankaiCalSaveNotesModal",
    "mankaiCalSaveApptFollowup",
    "mankaiCalDetailEv",
    "mankaiCalReschedule",
    "__mankaiCalAvailSavePending"
  ];
  let running = null;
  function readGlobals() {
    const kept = {};
    GLOBALS.forEach(function(name) {
      if (Object.prototype.hasOwnProperty.call(window, name)) {
        kept[name] = { value: window[name] };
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
      keep(hooks) {
        run.hooks = hooks || {};
      },
      replaceAddress(url) {
        if (options.replaceAddress) {
          options.replaceAddress(url);
        } else if (window.history && window.history.replaceState) {
          window.history.replaceState({}, "", url);
        }
      }
    };
  }
  function onHeartbeat(run) {
    return function(event, data) {
      const fresh = data && data.mankai_cal ? data.mankai_cal.nonce : "";
      if (!fresh || running !== run) {
        return;
      }
      if (window.mankaiCalPage) {
        window.mankaiCalPage.NONCE = fresh;
      }
      if (run.hooks.nonce) {
        run.hooks.nonce(fresh);
      }
    };
  }
  function stop() {
    const run = running;
    if (!run) {
      return;
    }
    running = null;
    if (run.hooks.stop) {
      run.hooks.stop();
    }
    run.offs.splice(0).forEach(function(off) {
      off();
    });
    run.timers.forEach(function(id) {
      window.clearTimeout(id);
      window.clearInterval(id);
    });
    run.timers.clear();
    putGlobalsBack(run.kept);
    const quick = document.querySelector(
      "#cp-cal-app #cp-cal-quick-modal"
    );
    if (quick && "none" !== quick.style.display && window.mankaiShellA11y) {
      window.mankaiShellA11y.deactivate(quick);
    }
    const frame = document.getElementById("cp-cal-pdf-frame");
    if (frame) {
      frame.remove();
    }
  }
  function start(data, options) {
    stop();
    if ("function" !== typeof window.mankaiCalPageBoot) {
      return;
    }
    const run = {
      offs: [],
      timers: /* @__PURE__ */ new Set(),
      hooks: {},
      kept: readGlobals()
    };
    running = run;
    window.mankaiCalPage = data;
    if (window.jQuery) {
      const tick = onHeartbeat(run);
      window.jQuery(document).on("heartbeat-tick", tick);
      run.offs.push(function() {
        window.jQuery(document).off("heartbeat-tick", tick);
      });
    }
    window.mankaiCalPageBoot(hostFor(run, options || {}));
    if (options && options.app && window.MankaiCalQuickWizard?.init) {
      window.MankaiCalQuickWizard.init();
    }
  }
  function auto() {
    if (!running && window.mankaiCalPage && document.getElementById("cp-cal-app") && !document.querySelector("[data-mankai-app]")) {
      start(window.mankaiCalPage);
    }
  }
  window.MankaiCalPageHost = {
    start,
    stop,
    auto,
    /**
     * What the running calendar holds, for the tests: listeners on the document and the window, and timers.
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
