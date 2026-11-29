(function() {
  if (window.mankaiFilesHomeReady) {
    return;
  }
  window.mankaiFilesHomeReady = true;
  const cfg = window.mankaiFilesHome || {};
  const i18n = cfg.i18n || {};
  const again = document.getElementById("cp-files-recount");
  const stamp = document.getElementById("cp-files-counted");
  const words = document.getElementById("cp-files-counting-words");
  const bar = document.getElementById("cp-files-counting-bar");
  let busy = false;
  function say(percent) {
    const text = String(i18n.counting || "").replace(
      "{percent}",
      String(percent)
    );
    if (stamp) {
      stamp.textContent = text;
    }
    if (words) {
      words.textContent = text;
    }
    if (bar) {
      bar.style.setProperty("--cp-files-share", percent + "%");
    }
  }
  function step(start) {
    const body = new URLSearchParams();
    body.append("action", cfg.action);
    body.append("nonce", cfg.nonce);
    if (start) {
      body.append("start", "1");
    }
    return window.fetch(cfg.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then(function(response) {
      return response.json();
    }).then(function(json) {
      if (!json || !json.success || !json.data) {
        throw new Error("count");
      }
      if (json.data.running) {
        say(Number(json.data.percent) || 0);
        return step(false);
      }
      window.location.reload();
      return null;
    });
  }
  function count(start) {
    if (busy || !cfg.ajaxUrl || !window.fetch) {
      return;
    }
    busy = true;
    if (again) {
      again.disabled = true;
      again.classList.add("is-busy");
    }
    say(0);
    step(start).catch(function() {
      busy = false;
      if (again) {
        again.disabled = false;
        again.classList.remove("is-busy");
      }
      if (stamp) {
        stamp.textContent = String(i18n.failed || "");
      }
    });
  }
  if (again) {
    again.addEventListener("click", function() {
      count(true);
    });
  }
  if (cfg.counting) {
    count(false);
  }
  const plan = cfg.plan || {};
  const planWords = plan.i18n || {};
  const planButton = document.getElementById("cp-files-plan");
  const dialog = window.mankaiPortalDialog;
  function savePlan(typed) {
    const body = new URLSearchParams();
    body.append("action", plan.action);
    body.append("nonce", plan.nonce);
    body.append("size", typed);
    return window.fetch(cfg.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then(function(response) {
      return response.json();
    }).then(function(json) {
      if (json && json.success) {
        window.location.reload();
        return;
      }
      const said = json && json.data && json.data.message;
      dialog.alert({
        title: planWords.title,
        message: String(said || planWords.failed || "")
      });
    }).catch(function() {
      dialog.alert({
        title: planWords.title,
        message: String(planWords.failed || "")
      });
    });
  }
  if (planButton && plan.action && dialog && dialog.prompt && window.fetch) {
    planButton.addEventListener("click", function() {
      dialog.prompt({
        title: planWords.title,
        message: planWords.message,
        placeholder: planWords.placeholder,
        value: plan.value || "",
        confirmLabel: planWords.save,
        cancelLabel: planWords.cancel
      }).then(function(typed) {
        if (null !== typed && void 0 !== typed) {
          savePlan(String(typed));
        }
      });
    });
  } else if (planButton) {
    planButton.hidden = true;
  }
  const recent = document.querySelector('[data-cp-files-fit="rows"]');
  const areas = document.querySelector('[data-cp-files-fit="areas"]');
  const biggest = document.querySelector('[data-cp-files-fit="biggest"]');
  const label = document.querySelector('[data-cp-files-fit="label"]');
  const note = document.querySelector('[data-cp-files-fit="note"]');
  let queued = 0;
  function show(items, floor) {
    items.forEach(function(item) {
      item.hidden = false;
      item.classList.remove("is-last");
    });
    const bottoms = items.map(function(item) {
      return item.getBoundingClientRect().bottom;
    });
    let shown = 0;
    items.forEach(function(item, i) {
      item.hidden = bottoms[i] > floor + 0.5;
      shown = item.hidden ? shown : i + 1;
    });
    if (shown) {
      items[shown - 1].classList.add("is-last");
    }
    return shown;
  }
  function fit() {
    queued = 0;
    if (recent) {
      const card = recent.closest(".cp-files-card");
      show(
        Array.from(recent.children),
        card.getBoundingClientRect().bottom - 1
      );
    }
    if (areas) {
      const card = areas.closest(".cp-files-card");
      const rows = Array.from(areas.children);
      let floor = card.getBoundingClientRect().bottom - 1;
      [biggest, label, note].forEach(function(part) {
        if (part) {
          part.hidden = false;
        }
      });
      const all = show(rows, floor) === rows.length;
      if (note) {
        note.hidden = !all || areas.getBoundingClientRect().bottom + note.offsetHeight > floor;
        floor -= note.hidden ? 0 : note.offsetHeight;
      }
      const more = all && biggest ? show(Array.from(biggest.children), floor) : 0;
      [biggest, label].forEach(function(part) {
        if (part) {
          part.hidden = !more;
        }
      });
    }
  }
  function later() {
    if (!queued) {
      queued = window.requestAnimationFrame(fit);
    }
  }
  if (recent || areas) {
    fit();
    window.addEventListener("resize", later);
    window.addEventListener("load", later);
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(later);
    }
    if ("ResizeObserver" in window) {
      const watch = new window.ResizeObserver(later);
      document.querySelectorAll(".cp-files-home .cp-files-card").forEach(function(card) {
        watch.observe(card);
      });
    }
  }
})();
