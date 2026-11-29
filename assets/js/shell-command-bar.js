(function() {
  function bind(b) {
    const offs = [];
    function on(target, type, handler, opts) {
      target.addEventListener(type, handler, opts);
      offs.push(function() {
        target.removeEventListener(type, handler, opts);
      });
    }
    const mr = b.querySelector(".cp-ap-context-command-bar__motion-root") || b;
    const d = b.querySelectorAll("details.cp-ap-context-command-bar__dd");
    function x() {
      d.forEach(function(el) {
        el.removeAttribute("open");
      });
    }
    b.addEventListener(
      "toggle",
      function(e) {
        const t = e.target;
        if (!t || t.tagName !== "DETAILS" || !t.classList.contains("cp-ap-context-command-bar__dd")) {
          return;
        }
        if (t.open) {
          d.forEach(function(el) {
            if (el !== t) {
              el.removeAttribute("open");
            }
          });
        }
      },
      true
    );
    on(document, "click", function(e) {
      if (!b.contains(e.target)) {
        x();
      }
    });
    on(document, "keydown", function(e) {
      if (e.key === "Escape") {
        x();
      }
    });
    const sp = document.getElementById(
      "cp-ap-context-command-bar-spacer"
    ), sh = document.querySelector(".cp-admin-portal-shell");
    if (sp && sh) {
      let pickScrollEl2 = function() {
        scrollEl = null;
        const start = document.querySelector(
          ".cp-admin-portal-content"
        );
        if (!start) {
          return;
        }
        let el = start;
        while (el && el !== document.documentElement) {
          const st = window.getComputedStyle(el), oy = st.overflowY;
          if ((oy === "auto" || oy === "scroll" || oy === "overlay") && el.scrollHeight > el.clientHeight + 2) {
            scrollEl = el;
            return;
          }
          el = el.parentElement;
        }
      }, bindInnerScroll2 = function() {
        if (scrollBound === scrollEl) {
          return;
        }
        if (scrollBound) {
          scrollBound.removeEventListener("scroll", tick2, {
            passive: true
          });
        }
        scrollBound = scrollEl;
        if (scrollBound) {
          scrollBound.addEventListener("scroll", tick2, {
            passive: true
          });
        }
      }, scrollY2 = function() {
        const w = window.pageYOffset || document.documentElement.scrollTop || 0;
        if (scrollEl) {
          return Math.max(w, scrollEl.scrollTop || 0);
        }
        return w;
      }, m2 = function() {
        return b.offsetHeight || 0;
      }, clr2 = function() {
        mr.style.transition = "";
        mr.style.transform = "";
      }, setSpacer2 = function() {
        sp.style.height = wm ? m2() + "px" : "0px";
      }, go2 = function() {
        if (rm.matches) {
          sh.classList.toggle("cp-ap-cmd-work-mode", wm);
          b.classList.toggle(
            "cp-ap-context-command-bar--work-mode",
            wm
          );
          requestAnimationFrame(function() {
            requestAnimationFrame(setSpacer2);
          });
          return;
        }
        const fr = mr.getBoundingClientRect();
        sh.classList.toggle("cp-ap-cmd-work-mode", wm);
        b.classList.toggle(
          "cp-ap-context-command-bar--work-mode",
          wm
        );
        setSpacer2();
        requestAnimationFrame(function() {
          requestAnimationFrame(function() {
            const lr = mr.getBoundingClientRect(), dy = fr.top - lr.top;
            if (Math.abs(dy) < 0.75) {
              clr2();
              return;
            }
            mr.style.transition = "none";
            mr.style.transform = "translateY(" + dy + "px)";
            requestAnimationFrame(function() {
              requestAnimationFrame(function() {
                mr.style.transition = "transform 0.52s cubic-bezier(0.22, 1, 0.36, 1)";
                mr.style.transform = "translateY(0)";
                const fin = function() {
                  mr.removeEventListener(
                    "transitionend",
                    te
                  );
                  clr2();
                }, te = function(e) {
                  if (e.propertyName === "transform") {
                    fin();
                  }
                };
                mr.addEventListener("transitionend", te);
                setTimeout(fin, 620);
              });
            });
          });
        });
      }, sync2 = function() {
        const y = scrollY2();
        let n = wm;
        if (wm) {
          if (y <= exit) {
            n = false;
          }
        } else if (y >= enter) {
          n = true;
        }
        if (n === wm) {
          return;
        }
        wm = n;
        go2();
      }, tick2 = function() {
        if (pending) {
          return;
        }
        pending = true;
        requestAnimationFrame(function() {
          pending = false;
          sync2();
        });
      };
      var pickScrollEl = pickScrollEl2, bindInnerScroll = bindInnerScroll2, scrollY = scrollY2, m = m2, clr = clr2, setSpacer = setSpacer2, go = go2, sync = sync2, tick = tick2;
      const ctx = b.getAttribute("data-cp-shell-context") || "", ok = window.mankaiShellCommandBar.workModeContexts;
      if (!ok[ctx]) {
        return unbind;
      }
      const enter = 48, exit = 16, rm = window.matchMedia("(prefers-reduced-motion: reduce)");
      let wm = false, pending = false, scrollEl = null, scrollBound = null;
      pickScrollEl2();
      bindInnerScroll2();
      on(window, "scroll", tick2, { passive: true });
      offs.push(function() {
        scrollEl = null;
        bindInnerScroll2();
        sh.classList.remove("cp-ap-cmd-work-mode");
      });
      on(window, "resize", function() {
        pickScrollEl2();
        bindInnerScroll2();
        if (wm) {
          setSpacer2();
          clr2();
        }
      });
      if (window.ResizeObserver) {
        const ro = new ResizeObserver(function() {
          if (wm) {
            setSpacer2();
            clr2();
          }
        });
        ro.observe(b);
        offs.push(function() {
          ro.disconnect();
        });
      }
      sync2();
    }
    return unbind;
    function unbind() {
      offs.splice(0).forEach(function(off) {
        off();
      });
    }
  }
  window.mankaiShellCommandBarBind = bind;
  const bar = document.getElementById("cp-ap-context-command-bar");
  if (bar) {
    bind(bar);
  }
})();
