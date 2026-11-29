(function() {
  if (window.mankaiDashboardBoardReady) {
    return;
  }
  window.mankaiDashboardBoardReady = true;
  const i18n = window.mankaiDashboardBoard && window.mankaiDashboardBoard.i18n || {};
  function initDays() {
    const days = document.querySelectorAll(".cp-ov-days .cp-ov-day");
    const list = document.querySelector(".cp-ov-sessions");
    if (!list || !days.length) {
      return;
    }
    const limit = parseInt(list.getAttribute("data-limit") || "3", 10) || 3;
    const cal = list.getAttribute("data-cal") || "#";
    const dayhead = document.querySelector(".cp-ov-dayhead");
    function clearExtras() {
      list.querySelectorAll(".cp-ov-empty, .cp-ov-more").forEach(
        function(el) {
          el.remove();
        }
      );
    }
    function showDay(key) {
      let btn = null;
      days.forEach(function(d) {
        const on = d.getAttribute("data-day") === key;
        d.classList.toggle("is-on", on);
        d.setAttribute("aria-pressed", on ? "true" : "false");
        if (on) {
          btn = d;
        }
      });
      const match = [];
      list.querySelectorAll(".cp-ov-session").forEach(
        function(row) {
          if (row.getAttribute("data-day") === key) {
            match.push(row);
          }
          row.hidden = true;
        }
      );
      clearExtras();
      if (dayhead && btn) {
        const name = dayhead.querySelector("[data-dayhead-name]");
        const date = dayhead.querySelector("[data-dayhead-date]");
        const count = dayhead.querySelector("[data-dayhead-count]");
        if (name) {
          name.textContent = btn.getAttribute("data-name") || "";
        }
        if (date) {
          date.textContent = btn.getAttribute("data-date") || "";
        }
        if (count) {
          count.textContent = btn.getAttribute("data-count") || "";
          count.hidden = !match.length;
        }
      }
      if (!match.length) {
        const el = document.createElement("p");
        el.className = "cp-ov-empty";
        el.textContent = (i18n.emptyDay || "").replace(
          "%s",
          btn ? btn.getAttribute("data-label") || "" : ""
        );
        list.appendChild(el);
        return;
      }
      match.forEach(function(row, i) {
        row.hidden = i >= limit;
      });
      const extra = match.length - limit;
      if (extra > 0) {
        const foot = document.createElement("p");
        foot.className = "cp-ov-more";
        const tpl = extra === 1 ? i18n.moreOne : i18n.moreMany;
        foot.appendChild(
          document.createTextNode(
            (tpl || "").replace("%d", String(extra)) + " \xB7 "
          )
        );
        const a = document.createElement("a");
        a.href = cal;
        a.textContent = i18n.viewAll || "";
        foot.appendChild(a);
        list.appendChild(foot);
      }
    }
    days.forEach(function(btn) {
      btn.addEventListener("click", function() {
        showDay(btn.getAttribute("data-day"));
      });
    });
  }
  function initMoney() {
    const plot = document.querySelector(".cp-ov-chart__plot");
    const seg = document.querySelector(".cp-ov-money-range");
    if (!plot || !seg) {
      return;
    }
    const labels = document.querySelectorAll(".cp-ov-chart__labels span");
    const lead = document.querySelector("[data-money-lead]");
    const btns = seg.querySelectorAll("button[data-months]");
    function pct(amount, max) {
      if (amount < 1) {
        return 0;
      }
      return Math.max(
        1,
        Math.min(100, Math.round(100 * amount / max))
      );
    }
    function setBar(wrap, value) {
      const bar = wrap ? wrap.querySelector(".cp-ov-chart__bar") : null;
      if (bar) {
        bar.style.height = value + "%";
      }
    }
    function setRange(months) {
      months = [3, 6, 12].indexOf(months) >= 0 ? months : 6;
      const cols = plot.querySelectorAll(".cp-ov-chart__col");
      const start = Math.max(0, cols.length - months);
      let max = 1;
      cols.forEach(function(col, i) {
        col.hidden = i < start;
        if (labels[i]) {
          labels[i].hidden = i < start;
        }
        if (i >= start) {
          max = Math.max(
            max,
            parseFloat(col.getAttribute("data-income")) || 0,
            parseFloat(col.getAttribute("data-expense")) || 0
          );
        }
      });
      cols.forEach(function(col, i) {
        if (i < start) {
          return;
        }
        const wraps = col.querySelectorAll(".cp-ov-chart__barwrap");
        setBar(
          wraps[0],
          pct(
            parseFloat(col.getAttribute("data-income")) || 0,
            max
          )
        );
        setBar(
          wraps[1],
          pct(
            parseFloat(col.getAttribute("data-expense")) || 0,
            max
          )
        );
      });
      btns.forEach(function(btn) {
        const on = parseInt(btn.getAttribute("data-months"), 10) === months;
        btn.classList.toggle("is-on", on);
        btn.setAttribute("aria-pressed", on ? "true" : "false");
      });
      if (lead && i18n["lead" + months]) {
        lead.textContent = i18n["lead" + months];
      }
      if (i18n["aria" + months]) {
        plot.setAttribute("aria-label", i18n["aria" + months]);
      }
    }
    btns.forEach(function(btn) {
      btn.addEventListener("click", function() {
        setRange(parseInt(btn.getAttribute("data-months"), 10));
      });
    });
    setRange(6);
  }
  initDays();
  initMoney();
})();
