(function() {
  function initRoot(root) {
    if (root.getAttribute("data-cp-finance-uap-inited")) {
      return;
    }
    root.setAttribute("data-cp-finance-uap-inited", "1");
    const payload = root.querySelector(".cp-finance-uap__payload");
    const picker = root.querySelector("[data-cp-client-picker]");
    const accSel = root.querySelector(".cp-finance-uap__account");
    if (!payload || !payload.textContent || !picker || !accSel) {
      return;
    }
    let data;
    try {
      data = JSON.parse(payload.textContent);
    } catch {
      return;
    }
    if (!data || !data.users || !data.accounts) {
      return;
    }
    const strPick = data.strings && data.strings.pickAccount ? data.strings.pickAccount : "-";
    const accountField = root.querySelector(
      ".cp-finance-uap__field--account"
    );
    function defaultAccountId(list) {
      if (!list.length) {
        return "";
      }
      return String(
        Math.max.apply(
          null,
          list.map(function(a) {
            return parseInt(a.id, 10) || 0;
          })
        )
      );
    }
    function setAccountsForUser(uid) {
      const list = data.accounts[String(uid || 0)] || [];
      accSel.innerHTML = "";
      const none = document.createElement("option");
      none.value = "";
      none.textContent = strPick;
      accSel.appendChild(none);
      list.forEach(function(a) {
        const o = document.createElement("option");
        o.value = String(a.id);
        o.textContent = a.label;
        accSel.appendChild(o);
      });
      accSel.value = defaultAccountId(list);
      if (accountField) {
        accountField.classList.toggle(
          "cp-finance-uap__field--account--solo",
          list.length <= 1
        );
      }
    }
    if (!root.getAttribute("data-cp-finance-uap-bound")) {
      root.setAttribute("data-cp-finance-uap-bound", "1");
      root.addEventListener("cp-client-picker:pick", function(ev) {
        if (ev.target !== picker) {
          return;
        }
        const row = ev.detail && ev.detail.row;
        setAccountsForUser(row ? row.id : 0);
      });
    }
    const pre = parseInt(
      root.getAttribute("data-prefill-account") || "0",
      10
    ) || 0;
    if (!pre) {
      setAccountsForUser(0);
      return;
    }
    if (!window.MankaiClientPicker) {
      return;
    }
    const owner = Object.keys(data.accounts).find(function(uid) {
      return data.accounts[uid].some(function(a) {
        return parseInt(a.id, 10) === pre;
      });
    });
    const user = owner === void 0 ? null : data.users.find(function(u) {
      return String(u.id) === String(owner);
    });
    if (!user) {
      return;
    }
    window.MankaiClientPicker.pick(
      picker,
      {
        id: String(user.id),
        name: String(user.label ?? ""),
        email: String(user.email || ""),
        kind: "client"
      },
      { silent: true }
    );
    setAccountsForUser(owner);
    accSel.value = String(pre);
  }
  function boot() {
    document.querySelectorAll("[data-cp-finance-uap]").forEach(initRoot);
  }
  if (!window.mankaiFinanceUapInitRegistered) {
    window.mankaiFinanceUapInitRegistered = true;
    document.addEventListener("cp-finance-uap-init", boot);
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", boot);
    } else {
      boot();
    }
  } else {
    boot();
  }
})();
