(function() {
  if (window.mankaiStEditorRules) {
    return;
  }
  const PHASE_FIELDS = {
    id: "id",
    title: "title",
    amt: "amount",
    sort: "sort",
    desc: "description"
  };
  const byId = (root, id) => root.querySelector("#" + id);
  function num(value) {
    const n = parseFloat(
      String(
        null === value || void 0 === value ? "" : value
      ).replace(/,/g, "")
    );
    return isNaN(n) || n < 0 ? 0 : n;
  }
  function whole(value) {
    return parseInt(String(value || "0"), 10) || 0;
  }
  function say(text, fill) {
    let out = String(text || "");
    Object.keys(fill).forEach((token) => {
      out = out.replace(token, () => String(fill[token]));
    });
    return out;
  }
  function money(strings, amount) {
    const dec = typeof strings.curDec === "number" && strings.curDec >= 0 ? strings.curDec : 2;
    return (strings.curSym || "$") + num(amount).toLocaleString(strings.lang || "en-US", {
      maximumFractionDigits: dec
    });
  }
  function chosenPay(root) {
    let mode = "";
    root.querySelectorAll('input[name="cp_st_deposit_ui"]').forEach(
      (radio) => {
        if (radio.checked) {
          mode = radio.value;
        }
      }
    );
    return mode;
  }
  function firstPhaseAmount(root) {
    const input = root.querySelector(
      "#cp-st-phases-list .cp-ste-ms-card .cp-ste-ms-amt"
    );
    return Math.round(num(input ? input.value : 0) * 100) / 100;
  }
  function phasePrice(root) {
    if ("phases" !== (chosenPay(root) || "fixed")) {
      return false;
    }
    const amount = firstPhaseAmount(root);
    const price = byId(root, "cp-st-price");
    const deposit = byId(root, "cp-st-deposit-at-booking");
    const required = byId(root, "cp-st-retainer-required-val");
    const legacy = byId(root, "cp-st-retainer-required-legacy");
    if (price) {
      price.value = String(amount);
    }
    if (deposit) {
      deposit.value = String(amount);
    }
    if (required) {
      required.value = amount > 0 ? "1" : "0";
    }
    if (legacy) {
      legacy.checked = amount > 0;
    }
    return true;
  }
  function syncPay(root) {
    const deposit = byId(root, "cp-st-deposit-at-booking");
    const required = byId(root, "cp-st-retainer-required-val");
    if (!deposit || !required || !byId(root, "cp-st-retainer-deposit-block")) {
      return "";
    }
    const mode = chosenPay(root) || "fixed";
    const legacy = byId(root, "cp-st-retainer-required-legacy");
    const billing = byId(root, "cp-st-billing-mode");
    if (billing) {
      billing.value = "phases" === mode ? "milestones" : "pay_in_full";
    }
    if ("full" === mode) {
      deposit.value = "-1";
      required.value = "0";
      if (legacy) {
        legacy.checked = false;
      }
    } else if ("phases" === mode) {
      phasePrice(root);
    } else {
      const amount = byId(root, "cp-st-ret-amt");
      const owed = num(amount ? amount.value : 0);
      deposit.value = String(Math.round(owed * 100) / 100);
      required.value = owed > 0 ? "1" : "0";
      if (legacy) {
        legacy.checked = owed > 0;
      }
    }
    return mode;
  }
  function numberPhase(card, place) {
    const base = "cp_st[milestones][" + place + "]";
    Object.keys(PHASE_FIELDS).forEach((part) => {
      const field = card.querySelector(".cp-ste-ms-" + part);
      if (!field) {
        return;
      }
      field.name = base + "[" + PHASE_FIELDS[part] + "]";
      if ("sort" === part) {
        field.value = String(place * 10);
      }
    });
  }
  function wholeGalleryFollowsPrice(root) {
    const toggle = byId(root, "cp-st-upsell-wg-toggle");
    const price = byId(root, "cp-st-upsell-wg-price");
    if (toggle && price) {
      toggle.checked = num(price.value) > 0;
    }
  }
  function requireContract(root) {
    const required = byId(root, "cp-st-contract-req");
    const chosen = byId(root, "cp-st-preset-contract");
    if (chosen && chosen.value && required) {
      required.checked = true;
    }
  }
  function lengthWords(strings, lengthOf, minutes) {
    return lengthOf && lengthOf(minutes) || strings.dash;
  }
  function pricingFacts(root, strings, lengthOf) {
    const out = [];
    const deposit = byId(root, "cp-st-deposit-at-booking");
    const billing = byId(root, "cp-st-billing-mode");
    const pay = chosenPay(root);
    const phases = "phases" === pay || billing && "milestones" === billing.value;
    const price = byId(root, "cp-st-price");
    const first = root.querySelector(
      "#cp-st-phases-list .cp-ste-ms-card .cp-ste-ms-amt"
    );
    if (phases) {
      if (num(first ? first.value : 0) > 0) {
        out.push({
          icon: "money-alt",
          text: say(strings.phaseBookFact, {
            "%s": money(strings, first.value)
          })
        });
      }
    } else {
      out.push({
        icon: "money-alt",
        text: say(strings.priceFact, {
          "%s": money(strings, price ? price.value : 0)
        })
      });
    }
    const minutes = whole(byId(root, "cp-st-dur")?.value);
    if (minutes > 0) {
      out.push({
        icon: "clock",
        text: lengthWords(strings, lengthOf, minutes)
      });
    }
    const days = whole(byId(root, "cp-st-turnover")?.value);
    if (days > 0) {
      out.push({
        icon: "backup",
        text: say(strings.deliveryFact, { "%d": days })
      });
    }
    if (phases) {
      out.push(phaseCountFact(root, strings));
    } else if ("full" === pay || deposit && "-1" === String(deposit.value)) {
      out.push({ icon: "yes-alt", text: strings.depPayFull });
    } else {
      const owed = num(byId(root, "cp-st-ret-amt")?.value);
      out.push({
        icon: "tickets-alt",
        text: owed > 0 ? say(strings.depAmtFact, {
          "%s": money(strings, owed)
        }) : strings.depNoneFact
      });
    }
    return out;
  }
  function phaseCountFact(root, strings) {
    const count = root.querySelectorAll(
      "#cp-st-phases-list .cp-ste-ms-card"
    ).length;
    let text = strings.phaseBilling;
    if (1 === count) {
      text = strings.phase1;
    } else if (count > 1) {
      text = say(strings.phaseN, { "%d": count });
    }
    return { icon: "list-view", text };
  }
  function extrasFacts(root, strings) {
    const out = [];
    const custom = byId(root, "cp-st-upsell-override");
    if (custom && custom.checked) {
      out.push({ icon: "admin-generic", text: strings.customPricing });
      const each2 = num(byId(root, "cp-st-upsell-pp")?.value);
      if (each2 > 0) {
        out.push({
          icon: "camera",
          text: say(strings.perPhoto, {
            "%s": money(strings, each2)
          })
        });
      }
      const all = num(byId(root, "cp-st-upsell-wg-price")?.value);
      const on = byId(root, "cp-st-upsell-wg-toggle");
      if (on && on.checked && all > 0) {
        out.push({
          icon: "images-alt2",
          text: say(strings.wholeGal, {
            "%s": money(strings, all)
          })
        });
      }
      if (1 === out.length) {
        out.push({ icon: "warning", text: strings.customUnset });
      }
      return out;
    }
    out.push({ icon: "admin-site-alt3", text: strings.studioDefaults });
    const each = parseFloat(strings.gPerPhoto) || 0;
    out.push({
      icon: "camera",
      text: each > 0 ? say(strings.perPhotoExtra, {
        "%s": money(strings, each)
      }) : strings.noPerPhoto
    });
    if (strings.gWgOn && (parseFloat(strings.gWgPrice) || 0) > 0) {
      out.push({
        icon: "images-alt2",
        text: say(strings.wholeGal, {
          "%s": money(strings, strings.gWgPrice)
        })
      });
    }
    return out;
  }
  function schedulingFacts(root, strings, ext) {
    const out = [];
    const own = ext ? ext.scheduleFacts((id) => byId(root, id)) : null;
    if (own) {
      out.push(...own);
    } else {
      out.push({ icon: "calendar-alt", text: strings.availStudio });
    }
    const slot = whole(byId(root, "cp-st-slot-dur")?.value);
    if (slot > 0) {
      out.push({
        icon: "clock",
        text: say(strings.slotMins, { "%d": slot })
      });
    }
    const before = whole(byId(root, "cp-st-buffer-before")?.value);
    const after = whole(byId(root, "cp-st-buffer-after")?.value);
    if (before > 0 || after > 0) {
      out.push({
        icon: "leftright",
        text: say(strings.buffersLbl, {
          "%1$d": before,
          "%2$d": after
        })
      });
    }
    return out;
  }
  function packageFacts(root, strings) {
    const count = whole(byId(root, "cp-st-included-images")?.value);
    const print = byId(root, "cp-st-print-ordering");
    const out = [
      {
        icon: "format-gallery",
        text: count > 0 ? say(strings.imgN, { "%d": count }) : strings.imgUnlimited
      },
      {
        icon: "cart",
        text: print && print.checked ? strings.printOnLbl : strings.printOffLbl
      }
    ];
    const lines = String(byId(root, "cp-st-dlv")?.value || "").split(/\r\n|\r|\n/).map((line) => line.trim()).filter(Boolean);
    if (lines.length) {
      out.push({
        icon: "editor-ul",
        text: lines[0] + (lines.length > 1 ? "\u2026" : "")
      });
    }
    return out;
  }
  function addonsFacts(root, strings) {
    const rows = byId(root, "cp-st-addon-rows");
    if (!rows) {
      return null;
    }
    const count = rows.querySelectorAll(".cp-st-addon-row").length;
    if (count <= 0) {
      return [{ icon: "plus-alt", text: strings.noAddons }];
    }
    return [
      {
        icon: "products",
        text: 1 === count ? strings.addon1Short : say(strings.addonNShort, { "%d": count })
      }
    ];
  }
  function chosenText(select) {
    return select && select.options && select.selectedIndex >= 0 ? select.options[select.selectedIndex].text || "" : "";
  }
  function clientFacts(root, strings) {
    const contract = byId(root, "cp-st-preset-contract");
    const contractReq = byId(root, "cp-st-contract-req");
    const questionnaire = byId(root, "cp-st-questionnaire-req");
    const out = [
      {
        icon: "media-document",
        text: contractReq && contractReq.checked ? strings.contractReq : strings.contractOpt
      },
      {
        icon: "edit",
        text: contract && contract.value && contract.options[contract.selectedIndex] ? say(strings.checkoutContract, {
          "%s": chosenText(contract)
        }) : strings.noCheckoutContract
      },
      {
        icon: "clipboard",
        text: questionnaire && questionnaire.checked ? strings.questReq : strings.questOpt
      }
    ];
    const place = chosenText(byId(root, "cp-st-loc-type"));
    if (place) {
      out.push({ icon: "location", text: place });
    }
    const days = whole(byId(root, "cp-st-gallery-days")?.value);
    if (days > 0) {
      out.push({
        icon: "images-alt",
        text: say(strings.galleryDays, { "%d": days })
      });
    }
    return out;
  }
  function automationFacts(root, strings) {
    const flow = byId(root, "cp-st-preset-wf");
    const gallery = byId(root, "cp-st-preset-gallery");
    return [
      {
        icon: "controls-repeat",
        text: flow && flow.value && flow.options[flow.selectedIndex] ? flow.options[flow.selectedIndex].text : strings.noWorkflow
      },
      {
        icon: "format-gallery",
        text: gallery && gallery.checked ? strings.autoGalOn : strings.autoGalOff
      }
    ];
  }
  function appearanceFacts(root, strings, ext) {
    const color = root.querySelector(
      'input[name="cp_st[color]"]:checked'
    );
    const colors = strings.colors || {};
    const active = byId(root, "cp-st-active");
    const on = !!(active && active.checked);
    const offer = byId(root, "cp-st-offering-window");
    const key = offer ? offer.value : "";
    let offering = strings.offering && strings.offering[key] ? strings.offering[key] : key;
    if (ext) {
      offering += ext.offeringSuffix((id) => byId(root, id));
    }
    const picture = byId(root, "cp-st-featured-id");
    const set = picture && "" !== String(picture.value || "") && "0" !== String(picture.value);
    return [
      {
        icon: "art",
        text: color && colors[color.value] && colors[color.value].label ? colors[color.value].label : strings.colorNone
      },
      {
        icon: on ? "yes" : "no",
        text: on ? strings.active : strings.inactive
      },
      { icon: "calendar", text: offering },
      {
        icon: "format-image",
        text: set ? strings.featSet : strings.featNone
      }
    ];
  }
  function facts(root, strings, ext, lengthOf) {
    requireContract(root);
    const rows = {
      pricing: pricingFacts(root, strings, lengthOf),
      extras: extrasFacts(root, strings),
      scheduling: schedulingFacts(root, strings, ext),
      package: packageFacts(root, strings),
      client: clientFacts(root, strings),
      automation: automationFacts(root, strings),
      appearance: appearanceFacts(root, strings, ext)
    };
    const addons = addonsFacts(root, strings);
    if (addons) {
      rows.addons = addons;
    }
    return rows;
  }
  function setFacts(root, id, items) {
    const list = byId(root, "cp-ste-sum-" + id);
    if (!list) {
      return;
    }
    list.innerHTML = "";
    (items || []).forEach((item) => {
      if (!item || !item.text) {
        return;
      }
      const line = document.createElement("li");
      line.className = "cp-ste-module__fact";
      const icon = document.createElement("span");
      icon.className = "dashicons dashicons-" + String(item.icon || "yes-alt");
      icon.setAttribute("aria-hidden", "true");
      const text = document.createElement("span");
      text.className = "cp-ste-module__fact-text";
      text.textContent = String(item.text);
      line.appendChild(icon);
      line.appendChild(text);
      list.appendChild(line);
    });
  }
  function showFacts(root, strings, ext, lengthOf) {
    const rows = facts(root, strings, ext, lengthOf);
    Object.keys(rows).forEach(
      (id) => setFacts(root, id, rows[id])
    );
  }
  window.mankaiStEditorRules = {
    money,
    chosenPay,
    phasePrice,
    syncPay,
    numberPhase,
    wholeGalleryFollowsPrice,
    requireContract,
    facts,
    setFacts,
    showFacts
  };
})();
