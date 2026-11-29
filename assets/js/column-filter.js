(function() {
  if (window.mankaiColumnFilterReady) {
    return;
  }
  window.mankaiColumnFilterReady = true;
  const GAP = 6;
  const EDGE = 12;
  const FOCUS_FIRST = [
    "[data-cp-colf-focus]",
    ".cp-client-picker__input",
    ".cp-filter-menu__find-input",
    ".cp-date-range__quick-btn.is-active",
    ".cp-filter-menu__option.is-active",
    ".cp-filter-menu__option",
    ".cp-date-range__quick-btn",
    "button:not([hidden])",
    'input:not([type="hidden"])'
  ];
  const TABBABLE = 'a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), [tabindex="0"]';
  const ARROWED = ".cp-filter-menu__find-input, .cp-filter-menu__option, .cp-client-picker__input";
  let open = null;
  let queued = false;
  const shown = (element) => !element.closest("[hidden]") && element.getClientRects().length > 0;
  const within = (panel, selector) => Array.from(panel.querySelectorAll(selector)).filter(shown);
  function inView(element) {
    const rect = element.getBoundingClientRect();
    let top = 0;
    let bottom = window.innerHeight;
    let left = 0;
    let right = window.innerWidth;
    for (let box = element.parentElement; box && box !== document.body; box = box.parentElement) {
      const style = window.getComputedStyle(box);
      if (/auto|scroll|hidden|clip/.test(
        style.overflowX + style.overflowY
      )) {
        const edge = box.getBoundingClientRect();
        top = Math.max(top, edge.top);
        bottom = Math.min(bottom, edge.bottom);
        left = Math.max(left, edge.left);
        right = Math.min(right, edge.right);
      }
    }
    return rect.bottom > top + 4 && rect.top < bottom - 4 && rect.right > left + 4 && rect.left < right - 4;
  }
  function place(button, panel) {
    const view = document.documentElement;
    const rect = button.getBoundingClientRect();
    panel.style.setProperty("--cp-colf-room", "9999px");
    panel.style.top = "0px";
    panel.style.left = "0px";
    const width = panel.offsetWidth;
    const natural = panel.offsetHeight;
    const below = view.clientHeight - rect.bottom - GAP - EDGE;
    const above = rect.top - GAP - EDGE;
    const flip = natural > below && above > below;
    const room = Math.max(0, Math.floor(flip ? above : below));
    panel.style.setProperty("--cp-colf-room", room + "px");
    const height = Math.min(natural, room);
    let left = rect.left;
    if (left + width > view.clientWidth - EDGE) {
      left = rect.right - width;
    }
    left = Math.min(
      Math.max(EDGE, left),
      Math.max(EDGE, view.clientWidth - width - EDGE)
    );
    panel.style.top = Math.round(flip ? rect.top - GAP - height : rect.bottom + GAP) + "px";
    panel.style.left = Math.round(left) + "px";
    panel.setAttribute("data-side", flip ? "above" : "below");
  }
  function close(focusButton) {
    if (!open) {
      return;
    }
    const { button, panel } = open;
    panel.hidden = true;
    button.setAttribute("aria-expanded", "false");
    open = null;
    if (focusButton && button.isConnected) {
      button.focus({ preventScroll: true });
    }
  }
  function show(button) {
    const panel = document.getElementById(
      button.getAttribute("aria-controls") || ""
    );
    if (!panel) {
      return;
    }
    close(false);
    panel.hidden = false;
    button.setAttribute("aria-expanded", "true");
    open = { button, panel };
    place(button, panel);
    panel.dispatchEvent(
      new window.CustomEvent("cp-col-filter:open", {
        bubbles: true,
        detail: { button, panel }
      })
    );
    const first = FOCUS_FIRST.map(
      (selector) => panel.querySelector(selector)
    ).find(Boolean);
    if (first) {
      first.focus({ preventScroll: true });
    }
    place(button, panel);
  }
  function follow() {
    if (queued) {
      return;
    }
    queued = true;
    window.requestAnimationFrame(function() {
      queued = false;
      if (!open) {
        return;
      }
      if (inView(open.button)) {
        place(open.button, open.panel);
      } else {
        close(false);
      }
    });
  }
  function find(menu, term) {
    const words = term.toLowerCase().split(/\s+/).filter(Boolean);
    let count = 0;
    menu.querySelectorAll(".cp-filter-menu__options > li").forEach(
      function(row) {
        const name = row.querySelector(".cp-filter-menu__name");
        const text = (name || row).textContent.toLowerCase();
        row.hidden = !words.every((word) => text.includes(word));
        count += row.hidden ? 0 : 1;
      }
    );
    menu.querySelectorAll(".cp-filter-menu__section").forEach(
      function(section) {
        if (section.querySelector(".cp-filter-menu__options")) {
          section.hidden = null === section.querySelector("li:not([hidden])");
        }
      }
    );
    const none = menu.querySelector(".cp-filter-menu__none");
    if (none) {
      none.hidden = count > 0;
    }
    follow();
  }
  function keepTab(event) {
    const items = within(open.panel, TABBABLE);
    if (!items.length) {
      return;
    }
    const last = items[items.length - 1];
    const first = items[0];
    if (event.shiftKey && open.panel.ownerDocument.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && open.panel.ownerDocument.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  }
  function moveThrough(event) {
    const target = event.target instanceof Element ? event.target : null;
    if (!target || target.matches(".cp-client-picker__input")) {
      return;
    }
    const items = within(open.panel, ARROWED);
    const at = items.indexOf(target);
    if (at < 0) {
      return;
    }
    const pills = null !== target.closest(".cp-filter-menu__section--pills");
    const down = "ArrowDown" === event.key || pills && "ArrowRight" === event.key;
    const up = "ArrowUp" === event.key || pills && "ArrowLeft" === event.key;
    let next = null;
    if (down) {
      next = items[Math.min(items.length - 1, at + 1)];
    } else if (up) {
      next = items[Math.max(0, at - 1)];
    } else if ("Home" === event.key) {
      next = items[0];
    } else if ("End" === event.key) {
      next = items[items.length - 1];
    }
    if (next) {
      event.preventDefault();
      next.focus({ preventScroll: true });
      next.scrollIntoView({ block: "nearest" });
    }
  }
  document.addEventListener("click", function(event) {
    const target = event.target instanceof Element ? event.target : null;
    const button = target ? target.closest("[data-cp-col-filter] .cp-col-filter__btn") : null;
    if (button) {
      event.preventDefault();
      if (open && open.button === button) {
        close(false);
      } else {
        show(button);
      }
      return;
    }
    if (open && !event.composedPath().includes(open.panel)) {
      close(false);
    }
  });
  document.addEventListener("keydown", function(event) {
    if (!open) {
      return;
    }
    if ("Escape" === event.key) {
      event.preventDefault();
      close(true);
    } else if ("Tab" === event.key) {
      keepTab(event);
    } else if (" " === event.key && event.target instanceof Element && event.target.matches("a.cp-filter-menu__option")) {
      event.preventDefault();
      event.target.click();
    } else {
      moveThrough(event);
    }
  });
  document.addEventListener("input", function(event) {
    const box = event.target instanceof Element ? event.target.closest("[data-cp-filter-find]") : null;
    const menu = box ? box.closest(".cp-filter-menu") : null;
    if (menu) {
      find(menu, box.value);
    }
  });
  window.addEventListener(
    "scroll",
    function(event) {
      if (open && !(event.target instanceof window.Node && open.panel.contains(event.target))) {
        follow();
      }
    },
    true
  );
  window.addEventListener("resize", follow);
  document.addEventListener("cp-col-filter:resize", follow);
  document.addEventListener("cp:live-swap", function() {
    open = null;
  });
})();
