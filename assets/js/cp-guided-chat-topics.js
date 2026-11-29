(function() {
  "use strict";
  const PARTS = window.mankaiGuidedChatParts = window.mankaiGuidedChatParts || {};
  const BLOCK_PARTS = {
    cards: "blocks",
    list: "blocks",
    dates: "dates",
    form: "forms",
    live: "forms"
  };
  function continueButton(K, unread) {
    const btn = K.topicButton(
      K.S("openChat", "Continue your conversation"),
      function() {
        K.retire();
        K.switchToLive().catch(function(err) {
          K.showError(err, K.switchToLive);
        });
      },
      "is-continue"
    );
    if (unread > 0) {
      btn.insertBefore(
        K.h("span", "cp-gchat__count", String(unread)),
        btn.lastChild
      );
    }
    return btn;
  }
  function openTopic(K, key) {
    const wait = K.loading();
    return K.request("GET", "topic", { key }).then(function(res) {
      wait.remove();
      return renderBlocks(K, res.blocks || []);
    }).catch(function(err) {
      wait.remove();
      K.showError(err, function() {
        openTopic(K, key);
      });
    });
  }
  function chooseTopic(K, label, key) {
    K.retire();
    K.visitor(label);
    openTopic(K, key);
  }
  function showTopics(K, intro) {
    const boot = K.boot() || {};
    K.retire();
    K.say(intro);
    const list = K.h("div", "cp-gchat__topics", "", {
      role: "group",
      "aria-label": K.S("topics", "Topics")
    });
    const conv = boot.conversation || {};
    if (conv.exists) {
      list.appendChild(
        continueButton(K, parseInt(conv.unread, 10) || 0)
      );
    }
    (boot.topics || []).forEach(function(topic) {
      list.appendChild(
        K.topicButton(topic.label, function() {
          chooseTopic(K, topic.label, topic.key);
        })
      );
    });
    K.choices(list);
    K.focusOn(list.querySelector("button"));
    restoreHold(K);
  }
  function restoreHold(K) {
    let saved = null;
    try {
      saved = JSON.parse(
        window.sessionStorage.getItem("cp_gchat_hold") || "null"
      );
    } catch {
    }
    if (!saved || !(saved.until > Date.now() + 1e3)) {
      return;
    }
    K.loadPart("dates").then(function(dates) {
      dates.restoreHold(K, saved);
    }).catch(function() {
    });
  }
  function pillBlock(K, block, state) {
    if (!state.row) {
      state.row = K.h("div", "cp-gchat__row");
      K.choices(state.row);
    }
    if (block.type === "action") {
      state.row.appendChild(
        K.pill(block.label, function() {
          chooseTopic(K, block.label, block.id);
        })
      );
      return;
    }
    (block.items || []).forEach(function(item) {
      const url = K.safeUrl(item.url);
      if (url) {
        state.row.appendChild(
          K.linkPill(
            item.label,
            url,
            item.primary ? "is-primary" : ""
          )
        );
      }
    });
  }
  function renderBlock(K, block, state) {
    const type = block && block.type;
    if (type === "action" || type === "links") {
      pillBlock(K, block, state);
      return;
    }
    state.row = null;
    if (type === "text") {
      K.say(block.text);
    } else if (type === "cards") {
      state.ownBack = true;
      PARTS.blocks.cards(K, block);
    } else if (type === "list") {
      PARTS.blocks.list(K, block);
    } else if (type === "dates") {
      state.ownBack = true;
      PARTS.dates.picker(K, block);
    } else if (type === "form") {
      PARTS.forms.messageForm(K, block);
    } else if (type === "live" && block.available !== false) {
      PARTS.forms.liveRequest(K, block);
    }
  }
  function renderBlocks(K, blocks) {
    const names = [];
    blocks.forEach(function(block) {
      const name = BLOCK_PARTS[block && block.type];
      if (name && names.indexOf(name) === -1) {
        names.push(name);
      }
    });
    return Promise.all(names.map(K.loadPart)).then(function() {
      const state = { row: null, ownBack: false };
      blocks.forEach(function(block) {
        renderBlock(K, block, state);
      });
      if (!state.ownBack) {
        K.backRow();
      }
    });
  }
  function typesIn(opts, group) {
    return opts.types.filter(function(type) {
      return String(type.group || "") === group.key;
    });
  }
  function pickType(K, opts, type) {
    K.retire();
    K.visitor(type.label);
    opts.done(type);
  }
  function typeStep(K, opts, types, prompt, back) {
    K.say(prompt);
    const box = K.h("div", "cp-gchat__topics", "", {
      role: "group",
      "aria-label": prompt || K.S("sessions", "Sessions")
    });
    types.forEach(function(type) {
      box.appendChild(
        K.topicButton(
          type.label,
          function() {
            pickType(K, opts, type);
          },
          "",
          type.meta
        )
      );
    });
    K.choices(box);
    K.focusOn(box.querySelector("button"));
    K.backRow(
      back ? [K.backPill(K.S("stepBack", "Back"), back)] : []
    );
  }
  function groupStep(K, opts, groups) {
    K.say(opts.prompt);
    const box = K.h("div", "cp-gchat__topics", "", {
      role: "group",
      "aria-label": opts.prompt || K.S("sessions", "Sessions")
    });
    groups.forEach(function(group) {
      box.appendChild(
        K.topicButton(group.label, function() {
          const inside = typesIn(opts, group);
          K.retire();
          K.visitor(group.label);
          if (inside.length === 1) {
            opts.done(inside[0]);
            return;
          }
          typeStep(K, opts, inside, opts.pick, function() {
            K.retire();
            groupStep(K, opts, groups);
          });
        })
      );
    });
    K.choices(box);
    K.focusOn(box.querySelector("button"));
    K.backRow();
  }
  function chooseType(K, opts) {
    const types = opts.types || [];
    if (types.length === 1) {
      opts.done(types[0]);
      return;
    }
    const groups = (opts.groups || []).filter(function(group) {
      return typesIn({ types }, group).length > 0;
    });
    if (groups.length > 1) {
      groupStep(K, Object.assign({}, opts, { types }), groups);
      return;
    }
    typeStep(K, opts, types, opts.prompt, null);
  }
  function datesTopic(K) {
    return ((K.boot() || {}).topics || []).filter(function(topic) {
      return topic.key === "dates";
    })[0] || null;
  }
  function checkDate(K, typeKey) {
    const topic = datesTopic(K);
    if (!topic) {
      return;
    }
    K.retire();
    K.visitor(topic.label);
    const wait = K.loading();
    Promise.all([
      K.request("GET", "topic", { key: "dates" }),
      K.loadPart("dates")
    ]).then(function(loaded) {
      wait.remove();
      const block = (loaded[0].blocks || []).filter(
        function(b) {
          return b && b.type === "dates";
        }
      )[0];
      if (!block) {
        K.backRow();
        return;
      }
      PARTS.dates.picker(
        K,
        Object.assign({}, block, { default_type: typeKey })
      );
    }).catch(function(err) {
      wait.remove();
      K.showError(err, function() {
        checkDate(K, typeKey);
      });
    });
  }
  PARTS.topics = {
    showTopics,
    chooseType,
    checkDate,
    datesTopic,
    renderBlocks
  };
})();
