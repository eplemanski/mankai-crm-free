(function() {
  "use strict";
  const PARTS = window.mankaiGuidedChatParts = window.mankaiGuidedChatParts || {};
  function cardLines(K, lines) {
    const list = K.h("ul", "cp-gchat__card-lines");
    lines.forEach(function(line) {
      list.appendChild(K.h("li", "", line));
    });
    return list;
  }
  function packageCard(K, item) {
    const card = K.h("article", "cp-gchat__card");
    const top = K.h("div", "cp-gchat__card-top");
    const head = K.h("div", "cp-gchat__card-head");
    head.appendChild(K.h("h3", "cp-gchat__card-title", item.title));
    if (item.subtitle) {
      head.appendChild(K.h("p", "cp-gchat__card-sub", item.subtitle));
    }
    top.appendChild(head);
    if (item.price) {
      top.appendChild(
        K.h("span", "cp-gchat__card-price", item.price)
      );
    }
    card.appendChild(top);
    if (Array.isArray(item.lines) && item.lines.length) {
      card.appendChild(cardLines(K, item.lines));
    }
    const url = K.safeUrl(item.url);
    if (url && item.cta) {
      card.appendChild(K.linkPill(item.cta, url, "is-primary"));
    }
    return card;
  }
  function cards(K, block) {
    const items = block.items || [];
    const types = items.map(function(item) {
      return {
        key: item.key,
        label: item.title,
        group: item.group,
        meta: item.price,
        item
      };
    });
    K.chooseType({
      types,
      groups: block.groups,
      prompt: block.intro,
      pick: block.pick_prompt,
      done(type) {
        if (items.length === 1) {
          K.say(block.intro);
        }
        K.speaker();
        K.add(packageCard(K, type.item));
        const extras = [];
        const dates = K.datesTopic();
        if (dates && type.key) {
          extras.push(
            K.pill(dates.label, function() {
              K.checkDate(type.key);
            })
          );
        }
        if (items.length > 1) {
          extras.push(
            K.backPill(
              K.S("otherSessions", "See other sessions"),
              function() {
                K.retire();
                cards(K, block);
              }
            )
          );
        }
        K.backRow(extras);
      }
    });
  }
  function stepList(K, block) {
    const items = block.items || [];
    const steps = block.ordered === void 0 ? items.every(function(item) {
      return !item.value;
    }) : !!block.ordered;
    const box = K.h("div", "cp-gchat__list");
    if (block.title) {
      box.appendChild(K.h("h3", "cp-gchat__list-title", block.title));
    }
    const rows = K.h(
      steps ? "ol" : "ul",
      "cp-gchat__list-rows" + (steps ? " is-steps" : "") + (block.stacked ? " is-stacked" : "")
    );
    items.forEach(function(item) {
      const row = K.h("li", "cp-gchat__list-row");
      row.appendChild(
        K.h("span", "cp-gchat__list-label", item.label)
      );
      if (item.value) {
        row.appendChild(
          K.h("span", "cp-gchat__list-value", item.value)
        );
      }
      rows.appendChild(row);
    });
    box.appendChild(rows);
    K.add(box);
  }
  PARTS.blocks = { cards, list: stepList };
})();
