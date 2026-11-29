(function() {
  if (window.mankaiFilesCleanReady) {
    return;
  }
  window.mankaiFilesCleanReady = true;
  const cfg = window.mankaiFilesClean || {};
  const i18n = cfg.i18n || {};
  const tray = document.getElementById("cp-files-tray");
  const go = document.getElementById("cp-files-tray-delete");
  if (!tray || !go) {
    return;
  }
  const say = document.getElementById("cp-files-tray-say");
  const none = document.getElementById("cp-files-tray-clear");
  const boxes = function() {
    return Array.from(document.querySelectorAll(".cp-files-tick"));
  };
  const ticked = function() {
    return boxes().filter(function(box) {
      return box.checked;
    });
  };
  const count = function(n, one, many) {
    return 1 === n ? String(i18n[one] || "") : String(i18n[many] || "").replace("{n}", String(n));
  };
  const size = function(bytes) {
    if (bytes >= 1073741824) {
      return Math.round(bytes / 1073741824 * 10) / 10 + " GB";
    }
    if (bytes >= 1048576) {
      return Math.round(bytes / 1048576) + " MB";
    }
    if (bytes >= 1024) {
      return Math.round(bytes / 1024) + " KB";
    }
    return bytes + " B";
  };
  const sum = function() {
    const out = { folders: 0, sets: 0, files: 0, bytes: 0, names: [] };
    ticked().forEach(function(box) {
      if ("set" === box.getAttribute("data-kind")) {
        ++out.sets;
      } else {
        ++out.folders;
      }
      out.files += Number(box.getAttribute("data-files")) || 0;
      out.bytes += Number(box.getAttribute("data-bytes")) || 0;
      out.names.push(box.getAttribute("data-name") || "");
    });
    const parts = [];
    if (out.folders) {
      parts.push(count(out.folders, "folderOne", "folderMany"));
    }
    if (out.sets) {
      parts.push(count(out.sets, "setOne", "setMany"));
    }
    out.what = parts.join(" " + (i18n.and || "") + " ");
    out.filesWords = count(out.files, "fileOne", "fileMany");
    return out;
  };
  const fill = function(template, figures) {
    return String(template || "").replace("{what}", figures.what).replace("{files}", figures.filesWords).replace("{size}", size(figures.bytes));
  };
  function paint() {
    const figures = sum();
    const any = figures.folders + figures.sets > 0;
    tray.hidden = !any;
    document.body.classList.toggle("cp-files-has-tray", any);
    say.textContent = any ? fill(i18n.ticked, figures) : "";
    document.querySelectorAll(".cp-files-tick-all").forEach(function(all) {
      const own = Array.from(
        all.closest("table").querySelectorAll(".cp-files-tick")
      );
      const on = own.filter(function(box) {
        return box.checked;
      }).length;
      all.checked = own.length > 0 && on === own.length;
      all.indeterminate = on > 0 && on < own.length;
    });
    boxes().forEach(function(box) {
      box.closest("tr").classList.toggle("is-ticked", box.checked);
    });
  }
  document.addEventListener("change", function(event) {
    const box = event.target;
    if (!box || !box.classList) {
      return;
    }
    if (box.classList.contains("cp-files-tick-all")) {
      box.closest("table").querySelectorAll(".cp-files-tick").forEach(function(one) {
        one.checked = box.checked;
      });
    }
    if (box.classList.contains("cp-files-tick-all") || box.classList.contains("cp-files-tick")) {
      paint();
    }
  });
  none.addEventListener("click", function() {
    boxes().forEach(function(box) {
      box.checked = false;
    });
    paint();
  });
  function list(names) {
    const ul = document.createElement("ul");
    names.slice(0, 6).forEach(function(name) {
      const li = document.createElement("li");
      li.textContent = name;
      ul.appendChild(li);
    });
    if (names.length > 6) {
      const li = document.createElement("li");
      li.textContent = String(i18n.more || "").replace(
        "{n}",
        String(names.length - 6)
      );
      ul.appendChild(li);
    }
    return ul.outerHTML;
  }
  function tell(message) {
    const dialog = window.mankaiPortalDialog;
    return Promise.resolve(
      dialog && "function" === typeof dialog.alert ? dialog.alert({ title: i18n.done, message }) : null
    );
  }
  function remove(keys) {
    const body = new URLSearchParams();
    body.append("action", cfg.action);
    body.append("nonce", cfg.nonce);
    keys.forEach(function(key) {
      body.append("keys[]", key);
    });
    go.disabled = true;
    say.textContent = String(i18n.deleting || "");
    return window.fetch(cfg.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then(function(response) {
      return response.json();
    }).then(function(json) {
      if (!json || !json.success || !json.data) {
        throw new Error(
          json && json.data && json.data.message || ""
        );
      }
      const lines = [json.data.message];
      if (json.data.skipped && json.data.skipped.length) {
        lines.push("", String(i18n.notRemoved || ""));
        json.data.skipped.forEach(function(one) {
          lines.push(one.name + ": " + one.why);
        });
      }
      return tell(lines.join("\n"));
    }).catch(function(error) {
      return tell(
        error && error.message || String(i18n.failed || "")
      );
    }).then(function() {
      window.location.reload();
    });
  }
  go.addEventListener("click", function() {
    const keys = ticked().map(function(box) {
      return box.value;
    });
    if (!keys.length) {
      return;
    }
    const dialog = window.mankaiPortalDialog;
    if (!dialog || "function" !== typeof dialog.confirm) {
      return;
    }
    const figures = sum();
    Promise.resolve(
      dialog.confirm({
        title: fill(i18n.title, figures),
        message: fill(i18n.message, figures),
        detailHtml: list(figures.names),
        confirmLabel: i18n.confirm,
        cancelLabel: i18n.cancel,
        danger: true
      })
    ).then(function(yes) {
      if (true === yes) {
        remove(keys);
      }
    });
  });
  paint();
})();
