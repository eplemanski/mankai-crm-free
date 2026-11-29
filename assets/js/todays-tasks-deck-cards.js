(function() {
  "use strict";
  const D = window.mankaiTasksDeck = window.mankaiTasksDeck || {};
  D.parts = D.parts || {};
  if (D.parts.cards || !D.parts.main) {
    return;
  }
  D.parts.cards = true;
  const { t, h, icon, btn, slug, reduced } = D;
  const S = D.state;
  const ui = D.ui;
  const FLY_MS = 560;
  const CAT_ICON = {
    comm: "msg",
    inbox: "msg",
    finance: "dollar",
    session: "calendar",
    quote: "file",
    gallery: "image",
    lead: "user",
    document: "file"
  };
  const cards = new window.Map();
  window.addEventListener("resize", function() {
    markScroll();
  });
  function avatar(initials) {
    let sum = 0;
    for (let i = 0; i < initials.length; i++) {
      sum += initials.charCodeAt(i);
    }
    return h(
      "span",
      "cp-tasks-deck-avatar cp-tasks-deck-avatar--" + sum % 6,
      {
        text: initials,
        attrs: { "aria-hidden": "true" }
      }
    );
  }
  function cardBody(item) {
    const body = h("div", "cp-tasks-deck-card__body");
    body.addEventListener("scroll", markScroll, { passive: true });
    if (item.detail) {
      body.append(
        h("p", "cp-tasks-deck-detail", { text: item.detail })
      );
    }
    if (item.quote && item.quote.text) {
      body.append(
        h("blockquote", "cp-tasks-deck-quote", {
          kids: [
            h("p", "", { text: item.quote.text }),
            item.quote.who ? h("footer", "", { text: item.quote.who }) : null
          ]
        })
      );
    }
    if (item.big) {
      body.append(h("p", "cp-tasks-deck-big", { text: item.big }));
    }
    const told = String(item.detail || "").toLowerCase();
    const facts = (item.facts || []).filter(function(fact) {
      const value = String(fact[1] || "").toLowerCase().trim();
      return value.length < 3 || told.indexOf(value) === -1;
    });
    if (facts.length) {
      body.append(
        h("dl", "cp-tasks-deck-facts", {
          kids: facts.map(function(fact) {
            return h("div", "", {
              kids: [
                h("dt", "", { text: fact[0] }),
                h("dd", "", { text: fact[1] })
              ]
            });
          })
        })
      );
    }
    if ((item.list || []).length) {
      body.append(
        h("ul", "cp-tasks-deck-list", {
          kids: item.list.map(function(line) {
            return h("li", "", {
              kids: [
                icon("alert", 16),
                h("span", "", { text: line })
              ]
            });
          })
        })
      );
    }
    if (item.why) {
      body.append(
        h("p", "cp-tasks-deck-why", {
          kids: [
            icon("clock", 14),
            h("span", "", { text: item.why })
          ]
        })
      );
    }
    return body;
  }
  function buildCard(item) {
    const cat = slug(item.category) || "other";
    const card = h(
      "article",
      "cp-tasks-deck-card cp-tasks-deck-card--" + cat,
      {
        attrs: { role: "group", tabindex: "-1", "data-id": item.id }
      }
    );
    const tags = h("div", "cp-tasks-deck-card__tags", {
      kids: [
        h("span", "cp-tasks-deck-chip", {
          text: item.category_label || ""
        }),
        item.pill && item.pill.text ? h(
          "span",
          "cp-tasks-deck-pill cp-tasks-deck-pill--" + slug(item.pill.tone || "slate"),
          { text: item.pill.text }
        ) : null
      ]
    });
    const actions = h("div", "cp-tasks-deck-card__actions", {
      kids: [
        btn(
          "cp-tasks-deck-btn cp-tasks-deck-btn--primary",
          CAT_ICON[cat] || "check",
          item.verb || t("doNow"),
          {
            "data-deck-now": ""
          }
        ),
        D.safeUrl(item.url) ? h("a", "cp-tasks-deck-btn cp-tasks-deck-btn--soft", {
          attrs: {
            href: D.safeUrl(item.url),
            "data-deck-open": ""
          },
          kids: [
            icon("ext"),
            h("span", "", { text: t("open") })
          ]
        }) : null
      ]
    });
    card.append(
      h("span", "cp-tasks-deck-stamp cp-tasks-deck-stamp--now", {
        attrs: { "aria-hidden": "true" },
        kids: [icon("chevR", 16), t("doNow")]
      }),
      h("span", "cp-tasks-deck-stamp cp-tasks-deck-stamp--later", {
        attrs: { "aria-hidden": "true" },
        kids: [t("later"), icon("chevL", 16)]
      }),
      h("div", "cp-tasks-deck-card__inner", {
        kids: [
          h("div", "cp-tasks-deck-card__top", {
            kids: [
              tags,
              item.initials ? avatar(item.initials) : null
            ]
          }),
          h("h3", "cp-tasks-deck-card__title", {
            text: item.title || ""
          }),
          item.meta ? h("p", "cp-tasks-deck-card__meta", {
            text: item.meta
          }) : null,
          cardBody(item),
          actions
        ]
      })
    );
    return card;
  }
  function layoutStack(enter) {
    const want = S.items.slice(0, 3);
    const keep = new window.Set(
      want.map(function(it) {
        return it.id;
      })
    );
    cards.forEach(function(el, id) {
      if (!keep.has(id) && !el.classList.contains("is-leaving")) {
        el.remove();
        cards.delete(id);
      }
    });
    ui.stage.style.setProperty(
      "--left",
      String(Math.min(10, Math.max(0, S.items.length - 1)))
    );
    const position = S.done + S.later;
    want.forEach(function(item, i) {
      let el = cards.get(item.id);
      if (!el) {
        el = buildCard(item);
        cards.set(item.id, el);
        ui.stage.append(el);
        if (!reduced() && el.animate && (enter || i > 0)) {
          el.animate(
            [
              { opacity: 0, translate: "0 18px" },
              { opacity: 1, translate: "0 0" }
            ],
            { duration: 320, easing: "ease-out" }
          );
        }
      }
      el.dataset.d = String(i);
      el.setAttribute("aria-hidden", i ? "true" : "false");
      el.setAttribute(
        "aria-label",
        t("cardLabel", position + i + 1, S.batch, item.title)
      );
    });
    markScroll();
  }
  function markScroll() {
    window.requestAnimationFrame(function() {
      const top = S.items[0] ? cards.get(S.items[0].id) : null;
      const body = top && top.querySelector(".cp-tasks-deck-card__body");
      if (body) {
        body.toggleAttribute(
          "data-scroll",
          body.scrollHeight - body.scrollTop - body.clientHeight > 2
        );
      }
    });
  }
  function peelOff(el, gone) {
    el.style.transformOrigin = "50% 0";
    el.animate(
      [
        { transform: "perspective(2400px) rotateX(0deg)", opacity: 1 },
        {
          transform: "perspective(2400px) rotateX(20deg) translateY(-6px) rotate(-1deg)",
          opacity: 1,
          offset: 0.35
        },
        {
          transform: "perspective(2400px) rotateX(32deg) translate(40px, -150px) rotate(6deg)",
          opacity: 0
        }
      ],
      {
        duration: FLY_MS + 140,
        easing: "cubic-bezier(0.4, 0, 0.3, 1)",
        fill: "forwards"
      }
    ).onfinish = gone;
  }
  function flyOff(el, dir) {
    el.classList.add("is-leaving");
    el.dataset.d = "x";
    const gone = function() {
      el.remove();
    };
    if (reduced() || !el.animate) {
      gone();
      return;
    }
    if (dir > 0) {
      peelOff(el, gone);
      return;
    }
    const w = el.offsetWidth;
    el.animate(
      [
        { transform: "translate(0, 0) rotate(0deg)", opacity: 1 },
        {
          transform: "translate(" + dir * w * 0.42 + "px, -38px) rotate(" + dir * 7 + "deg)",
          opacity: 1,
          offset: 0.42
        },
        {
          transform: "translate(" + dir * w * 1.3 + "px, 70px) rotate(" + dir * 19 + "deg)",
          opacity: 0
        }
      ],
      {
        duration: FLY_MS,
        easing: "cubic-bezier(0.3, 0.6, 0.4, 1)",
        fill: "forwards"
      }
    ).onfinish = gone;
  }
  D.cards = {
    layout: layoutStack,
    leave(id, dir) {
      const el = cards.get(id);
      cards.delete(id);
      if (el) {
        flyOff(el, dir);
      }
    },
    clear() {
      cards.forEach(function(el) {
        el.remove();
      });
      cards.clear();
    },
    markScroll,
    top() {
      return S.items[0] ? cards.get(S.items[0].id) : null;
    }
  };
})();
