(function() {
  "use strict";
  const D = window.mankaiTasksDeck = window.mankaiTasksDeck || {};
  D.parts = D.parts || {};
  if (D.parts.later || !D.parts.flows) {
    return;
  }
  D.parts.later = true;
  const { t, h, icon, btn } = D;
  const F = D.flows;
  const layer = F.layer;
  const lang = document.documentElement.lang || void 0;
  function fmt(opts) {
    try {
      return new window.Intl.DateTimeFormat(
        lang,
        Object.assign({ timeZone: "UTC" }, opts)
      );
    } catch {
      return new window.Intl.DateTimeFormat(
        void 0,
        Object.assign({ timeZone: "UTC" }, opts)
      );
    }
  }
  function iso(y, m, d) {
    return y + "-" + String(m + 1).padStart(2, "0") + "-" + String(d).padStart(2, "0");
  }
  function parts(day) {
    const p = String(day || "").split("-").map(Number);
    return { y: p[0] || 1970, m: (p[1] || 1) - 1, d: p[2] || 1 };
  }
  function dayLabel(day) {
    const p = parts(day);
    return fmt({
      weekday: "short",
      month: "short",
      day: "numeric"
    }).format(new Date(Date.UTC(p.y, p.m, p.d)));
  }
  function viewLater() {
    const facts = D.state.facts || {};
    return {
      title: t("later"),
      sub: t("laterSub"),
      content: [
        h("div", "cp-tasks-deck-opts", {
          kids: [
            F.optionRow(
              {
                icon: "clock",
                tone: "slate",
                label: t("laterTomorrow"),
                desc: facts.tomorrow
              },
              "snooze",
              { "data-when": "tomorrow" }
            ),
            F.optionRow(
              {
                icon: "calendar",
                tone: "slate",
                label: t("laterNextWeek"),
                desc: facts.monday
              },
              "snooze",
              { "data-when": "monday" }
            ),
            F.optionRow(
              {
                icon: "calendar",
                tone: "slate",
                label: t("laterPick"),
                desc: t("laterPickSub")
              },
              "pickdate"
            )
          ]
        })
      ],
      foot: layer().item.removable ? [
        btn("cp-tasks-deck-link", "", t("laterRemove"), {
          "data-act": "remove"
        })
      ] : []
    };
  }
  function viewDate(step) {
    const facts = D.state.facts || {};
    const today = parts(facts.today);
    step.month = step.month || { y: today.y, m: today.m };
    step.pick = step.pick || "";
    const grid = h("div", "cp-tasks-deck-cal__grid", {
      attrs: { "data-cp-guard-ignore": "" }
    });
    const title = h("span", "cp-tasks-deck-cal__title", {
      attrs: { "aria-live": "polite" }
    });
    const prev = h("button", "cp-tasks-deck-cal__nav", {
      attrs: {
        type: "button",
        "data-act": "month",
        "data-by": "-1",
        "aria-label": t("prevMonth")
      },
      kids: [icon("chevL", 16)]
    });
    const next = h("button", "cp-tasks-deck-cal__nav", {
      attrs: {
        type: "button",
        "data-act": "month",
        "data-by": "1",
        "aria-label": t("nextMonth")
      },
      kids: [icon("chevR", 16)]
    });
    const go = btn(
      "cp-tasks-deck-btn cp-tasks-deck-btn--primary",
      "",
      t("chooseDay"),
      { "data-act": "pickgo", disabled: "" }
    );
    step.draw = function() {
      const { y, m } = step.month;
      const max = parts(facts.max);
      title.textContent = fmt({
        month: "long",
        year: "numeric"
      }).format(new Date(Date.UTC(y, m, 1)));
      prev.disabled = y * 12 + m <= today.y * 12 + today.m;
      next.disabled = y * 12 + m >= max.y * 12 + max.m;
      grid.replaceChildren(...calendarCells(step, facts));
    };
    step.draw();
    step.go = go;
    return {
      title: t("laterPick"),
      sub: t("pickSub"),
      content: [
        h("div", "cp-tasks-deck-cal", {
          kids: [
            h("div", "cp-tasks-deck-cal__head", {
              kids: [prev, title, next]
            }),
            grid
          ]
        })
      ],
      foot: [go]
    };
  }
  function calendarCells(step, facts) {
    const { y, m } = step.month;
    const week = Number(facts.week_start) || 0;
    const cells = [];
    for (let i = 0; i < 7; i++) {
      const name = fmt({ weekday: "narrow" }).format(
        new Date(Date.UTC(2023, 0, 1 + (week + i) % 7))
      );
      cells.push(
        h("span", "cp-tasks-deck-cal__wd", {
          text: name,
          attrs: { "aria-hidden": "true" }
        })
      );
    }
    const lead = (new Date(Date.UTC(y, m, 1)).getUTCDay() - week + 7) % 7;
    const days = new Date(Date.UTC(y, m + 1, 0)).getUTCDate();
    const blank = () => h("span", "cp-tasks-deck-cal__blank", {
      attrs: { "aria-hidden": "true" }
    });
    for (let i = 0; i < lead; i++) {
      cells.push(blank());
    }
    for (let d = 1; d <= days; d++) {
      const key = iso(y, m, d);
      if (key > facts.today && key <= facts.max) {
        cells.push(
          h(
            "label",
            "cp-tasks-deck-cal__day" + (step.pick === key ? " is-sel" : ""),
            {
              kids: [
                h("input", "cp-tasks-deck-sr", {
                  attrs: Object.assign(
                    {
                      type: "radio",
                      name: "cp-tasks-deck-day",
                      value: key,
                      "aria-label": dayLabel(key)
                    },
                    step.pick === key ? { checked: "" } : {}
                  )
                }),
                h("span", "", {
                  text: String(d),
                  attrs: { "aria-hidden": "true" }
                })
              ]
            }
          )
        );
      } else {
        cells.push(
          h("span", "cp-tasks-deck-cal__day is-off", {
            text: String(d),
            attrs: { "aria-hidden": "true" }
          })
        );
      }
    }
    for (let i = 0; i < (7 - (lead + days) % 7) % 7; i++) {
      cells.push(blank());
    }
    return cells;
  }
  F.openLater = function(item) {
    F.begin(item, { type: "later" });
  };
  function chooseDay(input) {
    const step = layer().step;
    step.pick = input.value;
    layer().scope.querySelectorAll(".cp-tasks-deck-cal__day").forEach(function(day) {
      day.classList.toggle("is-sel", day.contains(input));
    });
    step.go.disabled = false;
    step.go.querySelector("span").textContent = t(
      "laterOn",
      dayLabel(step.pick)
    );
  }
  function shiftMonth(month, by) {
    const total = month.y * 12 + month.m + by;
    return { y: Math.floor(total / 12), m: total % 12 };
  }
  function later(when) {
    F.setBusy(true);
    D.snooze(
      layer().item,
      when,
      when === "tomorrow" ? t("toastTomorrow") : t("toastNextWeek")
    ).catch(function(err) {
      F.fail(err, t("saveFailed", err.message));
    });
  }
  function laterOn(day) {
    F.setBusy(true);
    D.snooze(
      layer().item,
      "date:" + day,
      t("toastDate", dayLabel(day))
    ).catch(function(err) {
      F.fail(err, t("saveFailed", err.message));
    });
  }
  F.choices["cp-tasks-deck-day"] = chooseDay;
  F.views.later = viewLater;
  F.views.date = viewDate;
  Object.assign(F.actions, {
    snooze(el) {
      later(el.dataset.when);
    },
    pickdate() {
      layer().stack.push({ type: "date" });
      F.render(false);
    },
    month(el) {
      const step = layer().step;
      step.month = shiftMonth(step.month, Number(el.dataset.by));
      step.draw();
    },
    pickgo() {
      laterOn(layer().step.pick);
    },
    remove() {
      F.setBusy(true);
      D.dismiss(layer().item).catch(function(err) {
        F.fail(err, t("saveFailed", err.message));
      });
    }
  });
})();
