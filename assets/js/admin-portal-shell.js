if (!window.mankaiAdminPortalShellBooted) {
  window.mankaiAdminPortalShellBooted = true;
  (function() {
    const mq = window.matchMedia("(max-width:1024px)");
    function readCookie(name) {
      const m = document.cookie.match(
        new RegExp("(?:^|; )" + name + "=([^;]*)")
      );
      return m ? m[1] : "";
    }
    function report(isMobile) {
      const surface = isMobile ? "mobile" : "desktop";
      if (readCookie("mankai_admin_surface") !== surface) {
        document.cookie = "mankai_admin_surface=" + surface + ";path=/;max-age=86400;SameSite=Lax" + ("https:" === window.location.protocol ? ";Secure" : "");
      }
    }
    report(mq.matches);
    mq.addEventListener("change", function(e) {
      report(e.matches);
    });
  })();
  (function() {
    function initCpAdminPortalShell() {
      var sidebar = document.getElementById("cp-admin-portal-sidebar");
      const backdrop = document.getElementById(
        "cp-admin-portal-backdrop"
      );
      const toggleBtns = document.querySelectorAll(
        "[data-ap-nav-toggle]"
      );
      function syncNavToggleExpanded(isOpen) {
        toggleBtns.forEach(function(btn) {
          btn.setAttribute(
            "aria-expanded",
            isOpen ? "true" : "false"
          );
        });
      }
      function openSidebar() {
        if (!sidebar) return;
        sidebar.classList.add("cp-admin-portal-sidebar--open");
        if (backdrop)
          backdrop.classList.add(
            "cp-admin-portal-backdrop--visible"
          );
        syncNavToggleExpanded(true);
      }
      function closeSidebar() {
        if (!sidebar) return;
        sidebar.classList.remove("cp-admin-portal-sidebar--open");
        if (backdrop)
          backdrop.classList.remove(
            "cp-admin-portal-backdrop--visible"
          );
        syncNavToggleExpanded(false);
      }
      toggleBtns.forEach(function(toggleBtn) {
        toggleBtn.addEventListener("click", function() {
          if (sidebar && sidebar.classList.contains(
            "cp-admin-portal-sidebar--open"
          )) {
            closeSidebar();
          } else {
            openSidebar();
          }
        });
      });
      const dockNavLinks = document.querySelectorAll(
        "a.cp-admin-portal-dock__item"
      );
      for (let d = 0; d < dockNavLinks.length; d++) {
        dockNavLinks[d].addEventListener("click", function() {
          if (window.innerWidth <= 1024) closeSidebar();
        });
      }
      const dockPressItems = document.querySelectorAll(
        ".cp-admin-portal-dock__item"
      );
      for (let dpi = 0; dpi < dockPressItems.length; dpi++) {
        dockPressItems[dpi].addEventListener(
          "pointerdown",
          function() {
            const already = document.querySelectorAll(
              ".cp-admin-portal-dock__item.is-pressed"
            );
            for (let ap = 0; ap < already.length; ap++) {
              if (already[ap] !== this) {
                already[ap].classList.remove("is-pressed");
              }
            }
            this.classList.add("is-pressed");
          }
        );
      }
      if (backdrop) {
        backdrop.addEventListener("click", function() {
          closeSidebar();
        });
      }
      const profileToggles = document.querySelectorAll(
        "[data-ap-profile-toggle]"
      );
      for (let i = 0; i < profileToggles.length; i++) {
        (function(btn) {
          const wrap = btn.closest("[data-ap-profile]");
          if (!wrap) return;
          const menu = wrap.querySelector("[data-ap-profile-menu]");
          if (!menu) return;
          btn.addEventListener("click", function(e) {
            e.stopPropagation();
            const wasOpen = !menu.hidden;
            menu.hidden = wasOpen;
            btn.setAttribute(
              "aria-expanded",
              wasOpen ? "false" : "true"
            );
          });
          menu.addEventListener("click", function(e) {
            if (e.target.closest("a, button")) {
              menu.hidden = true;
              btn.setAttribute("aria-expanded", "false");
            }
          });
        })(profileToggles[i]);
      }
      document.addEventListener("click", function(e) {
        var profiles = document.querySelectorAll("[data-ap-profile]");
        for (let j = 0; j < profiles.length; j++) {
          if (!profiles[j].contains(e.target)) {
            const m = profiles[j].querySelector(
              "[data-ap-profile-menu]"
            );
            if (m) m.hidden = true;
            const b = profiles[j].querySelector(
              "[data-ap-profile-toggle]"
            );
            if (b) b.setAttribute("aria-expanded", "false");
          }
        }
      });
      document.addEventListener("keydown", function(e) {
        if (e.key === "Escape") {
          const menus = document.querySelectorAll(
            "[data-ap-profile-menu]"
          );
          for (let k = 0; k < menus.length; k++)
            menus[k].hidden = true;
          closeSidebar();
        }
      });
      const navLinks = document.querySelectorAll(
        ".cp-admin-portal-nav-link"
      );
      for (let n = 0; n < navLinks.length; n++) {
        navLinks[n].addEventListener("click", function() {
          if (window.innerWidth <= 1024) closeSidebar();
        });
      }
      const subnavToggles = document.querySelectorAll(
        "[data-ap-subnav-toggle]"
      );
      const topNavShell = document.querySelector(
        ".cp-admin-portal-shell--top-nav"
      );
      function closeSiblingSubnavs(btn) {
        if (!topNavShell) return;
        const li = btn.closest("li");
        const siblings = li && li.parentElement ? li.parentElement.children : null;
        if (!siblings) return;
        for (let j = 0; j < siblings.length; j++) {
          if (siblings[j] === li) continue;
          const otherBtn = siblings[j].querySelector(
            "[data-ap-subnav-toggle]"
          );
          const otherKey = otherBtn ? otherBtn.getAttribute("data-ap-subnav-toggle") : null;
          const otherSub = otherKey ? document.querySelector(
            '[data-ap-subnav="' + otherKey + '"]'
          ) : null;
          if (otherBtn && otherSub && !otherSub.hidden) {
            otherSub.hidden = true;
            otherBtn.setAttribute("aria-expanded", "false");
          }
        }
      }
      for (let s = 0; s < subnavToggles.length; s++) {
        (function(btn) {
          const key = btn.getAttribute("data-ap-subnav-toggle");
          const sub = document.querySelector(
            '[data-ap-subnav="' + key + '"]'
          );
          if (!sub) return;
          if (!topNavShell) {
            const stored = sessionStorage.getItem(
              "cpNavOpen_" + key
            );
            if (stored === "1" && sub.hidden) {
              sub.hidden = false;
              btn.setAttribute("aria-expanded", "true");
            }
            if (stored === "0" && !sub.hidden && !btn.getAttribute("data-ap-forced")) {
              sub.hidden = true;
              btn.setAttribute("aria-expanded", "false");
            }
          } else if (!btn.getAttribute("data-ap-forced")) {
            sub.hidden = true;
            btn.setAttribute("aria-expanded", "false");
          }
          btn.addEventListener("click", function(e) {
            e.preventDefault();
            e.stopPropagation();
            if (!sub.hidden) {
              return;
            }
            closeSiblingSubnavs(btn);
            sub.hidden = false;
            btn.setAttribute("aria-expanded", "true");
            if (!topNavShell) {
              sessionStorage.setItem("cpNavOpen_" + key, "1");
            }
          });
        })(subnavToggles[s]);
      }
      const navGroupLinks = document.querySelectorAll(
        ".cp-admin-portal-nav-link--nav-group:not(.cp-admin-portal-nav-link--nav-group-page)"
      );
      for (let g = 0; g < navGroupLinks.length; g++) {
        (function(link) {
          link.addEventListener("click", function(e) {
            const row = link.closest(".cp-admin-portal-nav-row");
            const btn = row ? row.querySelector("[data-ap-subnav-toggle]") : null;
            if (!btn) return;
            const key = btn.getAttribute("data-ap-subnav-toggle");
            const sub = key ? document.querySelector(
              '[data-ap-subnav="' + key + '"]'
            ) : null;
            if (!sub) return;
            e.preventDefault();
            if (!sub.hidden) {
              return;
            }
            closeSiblingSubnavs(btn);
            sub.hidden = false;
            btn.setAttribute("aria-expanded", "true");
            if (!topNavShell) {
              sessionStorage.setItem("cpNavOpen_" + key, "1");
            }
          });
        })(navGroupLinks[g]);
      }
      (function() {
        const shell = document.querySelector(
          ".cp-admin-portal-shell--top-nav"
        );
        const list = shell ? shell.querySelector(".cp-admin-portal-nav-list") : null;
        const more = list ? list.querySelector(
          ":scope > .cp-admin-portal-nav-item--more"
        ) : null;
        if (!more || list.__cpNavFit) {
          if (list) {
            list.classList.add("cp-ap-nav-fitted");
          }
          return;
        }
        const panel = more.querySelector(".cp-admin-portal-subnav");
        const sections = Array.prototype.filter.call(
          list.children,
          function(li) {
            return li !== more;
          }
        );
        const KEEP = 1;
        function isCurrent(li) {
          return !!li.querySelector(
            ".cp-admin-portal-nav-link--active:not(.cp-admin-portal-nav-link--child), .cp-admin-portal-nav-link--related"
          );
        }
        function room() {
          const start = shell.querySelector(
            ".cp-admin-portal-sidebar__scroll"
          );
          const dock = shell.querySelector(
            ".cp-admin-portal-sidebar__dock"
          );
          let left = Infinity;
          Array.prototype.forEach.call(
            dock.children,
            function(c) {
              left = Math.min(
                left,
                c.getBoundingClientRect().left
              );
            }
          );
          return left - start.getBoundingClientRect().left - 12;
        }
        function listMore(hidden) {
          panel.textContent = "";
          hidden.forEach(function(li) {
            const head = document.createElement("li");
            head.className = "cp-admin-portal-subnav-heading";
            head.setAttribute("role", "presentation");
            const text = document.createElement("span");
            text.className = "cp-admin-portal-subnav-heading__label";
            const own = li.querySelector(
              ".cp-admin-portal-nav-row > a"
            );
            text.textContent = own ? own.textContent.trim() : "";
            head.appendChild(text);
            panel.appendChild(head);
            const links = li.querySelectorAll(
              ".cp-admin-portal-subnav a"
            );
            const rows = links.length ? links : [own];
            Array.prototype.forEach.call(rows, function(a) {
              const row = document.createElement("li");
              row.appendChild(a.cloneNode(true));
              panel.appendChild(row);
            });
          });
        }
        function measure() {
          sections.forEach(function(li) {
            li.hidden = false;
          });
          more.hidden = true;
          const hidden = [];
          if (list.getBoundingClientRect().width > room()) {
            more.hidden = false;
            const order = sections.slice(KEEP).filter(function(li) {
              return !isCurrent(li);
            }).reverse();
            while (order.length && list.getBoundingClientRect().width > room()) {
              const li = order.shift();
              li.hidden = true;
              hidden.unshift(li);
            }
            hidden.sort(function(a, b) {
              return sections.indexOf(a) - sections.indexOf(b);
            });
          }
          listMore(hidden);
          more.hidden = !hidden.length;
        }
        function fit() {
          try {
            measure();
          } finally {
            list.classList.add("cp-ap-nav-fitted");
          }
        }
        let timer = null;
        function later() {
          clearTimeout(timer);
          timer = setTimeout(fit, 80);
        }
        list.__cpNavFit = fit;
        fit();
        if (window.ResizeObserver) {
          new window.ResizeObserver(later).observe(shell);
        } else {
          window.addEventListener("resize", later);
        }
        if (document.fonts && document.fonts.ready) {
          document.fonts.ready.then(later);
        }
      })();
      (function() {
        const shell = document.querySelector(
          ".cp-admin-portal-shell--top-nav"
        );
        if (!shell) {
          return;
        }
        if (shell.__cpTopNavHoverWired) {
          return;
        }
        shell.__cpTopNavHoverWired = true;
        const items = shell.querySelectorAll(
          ".cp-admin-portal-nav-item--has-children:not(.cp-admin-portal-nav-subitem)"
        );
        const openItems = [];
        for (let ti = 0; ti < items.length; ti++) {
          (function(item) {
            const sub = item.querySelector(
              ".cp-admin-portal-subnav"
            );
            const btn = item.querySelector(
              "[data-ap-subnav-toggle]"
            );
            if (!sub || !btn || btn.getAttribute("data-ap-forced")) {
              return;
            }
            let closeTimer = null;
            let openTimer = null;
            function closeFlyout() {
              if (closeTimer) {
                clearTimeout(closeTimer);
                closeTimer = null;
              }
              item.classList.remove("is-flyout-open");
              sub.hidden = true;
              btn.setAttribute("aria-expanded", "false");
              const idx = openItems.indexOf(item);
              if (idx !== -1) {
                openItems.splice(idx, 1);
              }
            }
            function openFlyout() {
              if (openTimer) {
                clearTimeout(openTimer);
                openTimer = null;
              }
              if (closeTimer) {
                clearTimeout(closeTimer);
                closeTimer = null;
              }
              for (let oi = openItems.length - 1; oi >= 0; oi--) {
                const other = openItems[oi];
                if (other !== item && !other.contains(item) && !item.contains(other) && other.__cpCloseFlyout) {
                  other.__cpCloseFlyout();
                }
              }
              item.classList.add("is-flyout-open");
              sub.hidden = false;
              btn.setAttribute("aria-expanded", "true");
              if (openItems.indexOf(item) === -1) {
                openItems.push(item);
              }
            }
            function scheduleOpen() {
              if (closeTimer) {
                clearTimeout(closeTimer);
                closeTimer = null;
              }
              if (openTimer) {
                return;
              }
              openTimer = setTimeout(function() {
                openTimer = null;
                openFlyout();
              }, 300);
            }
            function cancelScheduledOpen() {
              if (openTimer) {
                clearTimeout(openTimer);
                openTimer = null;
              }
            }
            function scheduleClose() {
              cancelScheduledOpen();
              if (closeTimer) {
                clearTimeout(closeTimer);
              }
              closeTimer = setTimeout(function() {
                closeTimer = null;
                if (item.matches(":hover") || item.matches(":focus-within")) {
                  return;
                }
                closeFlyout();
              }, 320);
            }
            item.__cpCloseFlyout = closeFlyout;
            item.addEventListener("mouseenter", scheduleOpen);
            item.addEventListener("mouseleave", scheduleClose);
            item.addEventListener("focusin", openFlyout);
            item.addEventListener("focusout", scheduleClose);
            btn.addEventListener("click", function(e) {
              e.preventDefault();
              e.stopPropagation();
              openFlyout();
            });
          })(items[ti]);
        }
      })();
      const mqMobile = window.matchMedia("(max-width: 768px)");
      function syncMobileCompact() {
        document.body.classList.toggle(
          "cp-admin-portal--mobile-compact",
          mqMobile.matches
        );
      }
      if (mqMobile.addEventListener) {
        mqMobile.addEventListener("change", syncMobileCompact);
      } else if (mqMobile.addListener) {
        mqMobile.addListener(syncMobileCompact);
      }
      syncMobileCompact();
      (function() {
        var shell = document.querySelector(".cp-admin-portal-shell");
        const btn = document.getElementById("cp-sidebar-collapse");
        const KEY = "cp_sidebar_collapsed_v1";
        function applySidebarCollapsed() {
          if (!shell || shell.classList.contains(
            "cp-admin-portal-shell--top-nav"
          )) {
            if (shell)
              shell.classList.remove(
                "cp-admin-portal-shell--sidebar-collapsed"
              );
            return;
          }
          if (!shell || !btn) return;
          if (!window.matchMedia("(min-width: 1024px)").matches) {
            return;
          }
          try {
            if (localStorage.getItem(KEY) === "1")
              shell.classList.add(
                "cp-admin-portal-shell--sidebar-collapsed"
              );
          } catch {
          }
          const collapsed = shell.classList.contains(
            "cp-admin-portal-shell--sidebar-collapsed"
          );
          btn.setAttribute(
            "aria-expanded",
            collapsed ? "false" : "true"
          );
          const hideLbl = btn.getAttribute("data-label-hide") || "Hide sidebar";
          const showLbl = btn.getAttribute("data-label-show") || "Show sidebar";
          const lbl = collapsed ? showLbl : hideLbl;
          btn.setAttribute("aria-label", lbl);
          btn.setAttribute("title", lbl);
          const sr = btn.querySelector(".screen-reader-text");
          if (sr) sr.textContent = lbl;
        }
        applySidebarCollapsed();
        if (shell && btn) {
          btn.addEventListener("click", function() {
            if (!window.matchMedia("(min-width: 1024px)").matches)
              return;
            shell.classList.toggle(
              "cp-admin-portal-shell--sidebar-collapsed"
            );
            const on = shell.classList.contains(
              "cp-admin-portal-shell--sidebar-collapsed"
            );
            btn.setAttribute(
              "aria-expanded",
              on ? "false" : "true"
            );
            const hideLbl = btn.getAttribute("data-label-hide") || "Hide sidebar";
            const showLbl = btn.getAttribute("data-label-show") || "Show sidebar";
            const lbl = on ? showLbl : hideLbl;
            btn.setAttribute("aria-label", lbl);
            btn.setAttribute("title", lbl);
            const sr = btn.querySelector(".screen-reader-text");
            if (sr) sr.textContent = lbl;
            try {
              localStorage.setItem(KEY, on ? "1" : "0");
            } catch {
            }
          });
        }
        const searchTrig = document.getElementById(
          "cp-portal-search-trigger"
        );
        if (searchTrig) {
          searchTrig.addEventListener("click", function() {
            if (typeof window.mankaiOpenCommandPalette === "function") {
              window.mankaiOpenCommandPalette();
            }
          });
        }
        var modKeys = document.querySelectorAll("[data-cp-mod-key]");
        if (modKeys.length && /Mac|iPhone|iPad|iPod/.test(navigator.platform || "")) {
          for (let mk = 0; mk < modKeys.length; mk++)
            modKeys[mk].textContent = "\u2318";
        }
        (function() {
          const triggers = document.querySelectorAll(
            '[data-cp-side-panel-trigger="account"]'
          );
          let lastFocus = null;
          let openKey = null;
          function panelByKey(key) {
            if (key !== "account") return null;
            return document.querySelector(
              '[data-cp-side-panel="account"]'
            );
          }
          function closeBtnByKey(key) {
            return document.querySelector(
              '[data-cp-side-panel-close="' + key + '"]'
            );
          }
          function focusables(panel) {
            return Array.prototype.slice.call(
              panel.querySelectorAll(
                'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])'
              )
            ).filter(function(el) {
              return !el.hasAttribute("disabled") && el.offsetParent !== null;
            });
          }
          function isOpen(key) {
            const panel = panelByKey(key);
            return !!(panel && panel.classList.contains("is-open"));
          }
          function setTriggersExpanded(open) {
            for (let j = 0; j < triggers.length; j++) {
              triggers[j].setAttribute(
                "aria-expanded",
                open ? "true" : "false"
              );
            }
          }
          const accountScrim = document.getElementById(
            "cp-account-panel-scrim"
          );
          function setScrimVisible(el, visible) {
            if (!el) return;
            if (visible) {
              el.hidden = false;
              el.classList.add("is-visible");
            } else {
              el.classList.remove("is-visible");
              el.hidden = true;
            }
          }
          function syncShellPanelClasses() {
            document.body.classList.toggle(
              "cp-admin-portal-account-panel-open",
              isOpen("account")
            );
          }
          function syncScrims() {
            setScrimVisible(accountScrim, isOpen("account"));
          }
          function closePanel(key, opts) {
            opts = opts || {};
            const panel = panelByKey(key || openKey);
            if (!panel || !panel.classList.contains("is-open"))
              return;
            panel.classList.remove("is-open");
            panel.setAttribute("aria-hidden", "true");
            setTriggersExpanded(false);
            openKey = null;
            syncShellPanelClasses();
            syncScrims();
            let finished = false;
            function finishHide() {
              if (finished) return;
              finished = true;
              panel.hidden = true;
            }
            function onTransitionEnd(ev) {
              if (ev.target !== panel) return;
              if (ev.propertyName && ev.propertyName !== "transform")
                return;
              panel.removeEventListener(
                "transitionend",
                onTransitionEnd
              );
              finishHide();
            }
            panel.addEventListener(
              "transitionend",
              onTransitionEnd
            );
            window.setTimeout(finishHide, 280);
            if (!opts.skipFocus && lastFocus && typeof lastFocus.focus === "function") {
              lastFocus.focus();
            }
          }
          function openPanel(key, opts) {
            opts = opts || {};
            if (key !== "account") return;
            const panel = panelByKey(key);
            if (!panel) return;
            if (isOpen(key)) return;
            lastFocus = panel.ownerDocument.activeElement;
            const accountMenuClose = document.querySelector(
              "[data-sheet-close=cpm-sheet-account-menu]"
            );
            if (accountMenuClose) accountMenuClose.click();
            panel.hidden = false;
            void panel.offsetWidth;
            panel.classList.add("is-open");
            panel.setAttribute("aria-hidden", "false");
            openKey = key;
            syncShellPanelClasses();
            syncScrims();
            setTriggersExpanded(true);
            const closeBtn = closeBtnByKey(key);
            if (opts.focusClose !== false && closeBtn) {
              closeBtn.focus();
            }
          }
          for (let t = 0; t < triggers.length; t++) {
            (function(trigger) {
              trigger.addEventListener("click", function(ev) {
                if (!panelByKey("account")) return;
                ev.preventDefault();
                if (isOpen("account")) {
                  closePanel("account");
                } else {
                  openPanel("account");
                }
              });
            })(triggers[t]);
          }
          document.querySelectorAll(
            '[data-cp-side-panel-close="account"]'
          ).forEach(function(closeBtn) {
            closeBtn.addEventListener(
              "click",
              function(ev) {
                ev.preventDefault();
                closePanel("account");
              }
            );
          });
          if (accountScrim) {
            accountScrim.addEventListener("click", function() {
              if (openKey) closePanel(openKey);
            });
          }
          document.addEventListener("keydown", function(ev) {
            if (!openKey) return;
            const panel = panelByKey(openKey);
            if (!panel) return;
            if (ev.key === "Escape") {
              ev.preventDefault();
              closePanel(openKey);
              return;
            }
            if (ev.key !== "Tab") return;
            const nodes = focusables(panel);
            if (!nodes.length) return;
            const first = nodes[0];
            const last = nodes[nodes.length - 1];
            if (ev.shiftKey && panel.ownerDocument.activeElement === first) {
              ev.preventDefault();
              last.focus();
            } else if (!ev.shiftKey && panel.ownerDocument.activeElement === last) {
              ev.preventDefault();
              first.focus();
            }
          });
          if (isOpen("account")) {
            openKey = "account";
            syncShellPanelClasses();
            syncScrims();
            setTriggersExpanded(true);
          }
          if (!isOpen("account") && /(?:\?|&)cp_account=1(?:&|$)/.test(
            window.location.search || ""
          )) {
            openPanel("account", { focusClose: false });
            try {
              const cpAcctUrl = new URL(window.location.href);
              [
                "cp_account",
                "cp_mobile_account_saved",
                "cp_mobile_avatar_saved",
                "cp_mobile_avatar_removed",
                "cp_mobile_avatar_error"
              ].forEach(function(k) {
                cpAcctUrl.searchParams.delete(k);
              });
              window.history.replaceState(
                window.history.state,
                "",
                cpAcctUrl.toString()
              );
            } catch {
            }
          }
        })();
      })();
    }
    if (document.readyState === "loading") {
      document.addEventListener(
        "DOMContentLoaded",
        initCpAdminPortalShell
      );
    } else {
      initCpAdminPortalShell();
    }
  })();
}
