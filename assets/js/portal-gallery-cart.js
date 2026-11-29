(function() {
  const G = window.mankaiGallery;
  if (!G || !G.config.printOn || G.cart) {
    return;
  }
  const C = G.config;
  const T = G.i18n;
  const byId = G.byId;
  let cart = [];
  function make(tag, cls, text) {
    const node = document.createElement(tag);
    node.className = cls;
    if (text !== void 0) {
      node.textContent = text;
    }
    return node;
  }
  function paintCounts() {
    const n = String(cart.length);
    [
      "cp-shop-cart-n",
      "cp-gv-cart-n",
      "cp-ug-bar-cart-count",
      "cp-ug-cart-fab-count"
    ].forEach((id) => {
      const node = byId(id);
      if (node) {
        node.textContent = n;
      }
    });
    ["cp-shop-cart", "cp-gv-cart", "cp-ug-bar-cart"].forEach((id) => {
      const node = byId(id);
      if (node) {
        node.hidden = !cart.length;
      }
    });
    const fab = byId("cp-ug-cart-fab");
    if (fab) {
      fab.hidden = !cart.length || !!byId("cp-ug-bar-cart");
    }
  }
  function render() {
    const items = byId("cp-ug-cart-items");
    if (!items) {
      return;
    }
    byId("cp-ug-cart-drawer").classList.toggle(
      "is-empty",
      !cart.length
    );
    items.textContent = "";
    if (!cart.length) {
      items.appendChild(
        byId("cp-ug-cart-empty-tpl").content.cloneNode(true)
      );
    }
    let sub = 0;
    let tax = 0;
    cart.forEach((line) => {
      const total = parseFloat(line.line_total) || 0;
      sub += total;
      tax += C.taxPct > 0 ? Math.round(total * C.taxPct) / 100 : 0;
      items.appendChild(lineRow(line));
    });
    tax = Math.round(tax * 100) / 100;
    byId("cp-ug-cart-subtotal").textContent = G.money(sub);
    byId("cp-ug-cart-tax-row").hidden = tax <= 0;
    byId("cp-ug-cart-tax").textContent = G.money(tax);
    byId("cp-ug-cart-total").textContent = G.money(
      Math.round((sub + tax) * 100) / 100
    );
    paintCounts();
  }
  function optionsText(line) {
    if (line.options_label || line.shop_id || !line.variations) {
      return line.options_label || "";
    }
    return Object.values(line.variations).filter(Boolean).join(", ");
  }
  function lineRow(line) {
    const row = make("div", "cp-ug-cart-item");
    row.setAttribute("data-line", line.id);
    const thumb = make("div", "cp-ug-cart-item__thumb-wrap");
    const pic = make(
      line.thumb_url ? "img" : "div",
      "cp-ug-cart-item__thumb" + (line.thumb_url ? "" : " cp-ug-cart-item__thumb--empty")
    );
    if (line.thumb_url) {
      pic.src = line.thumb_url;
      pic.alt = "";
    }
    thumb.appendChild(pic);
    row.appendChild(thumb);
    const info = make("div", "cp-ug-cart-item__info");
    info.appendChild(
      make(
        "div",
        "cp-ug-cart-item__name",
        (line.type_label || "") + " " + (line.size_label || "")
      )
    );
    if (optionsText(line)) {
      info.appendChild(
        make("div", "cp-ug-cart-item__meta", optionsText(line))
      );
    }
    row.appendChild(info);
    const qty = make("div", "cp-ug-cart-item__qty");
    [[-1, "\u2212", T.qtyLess], null, [1, "+", T.qtyMore]].forEach(
      (change) => {
        if (!change) {
          qty.appendChild(
            make(
              "span",
              "cp-ug-cart-item__qty-val",
              String(parseInt(line.qty, 10) || 1)
            )
          );
          return;
        }
        const btn = make(
          "button",
          "cp-ug-cart-item__qty-btn",
          change[1]
        );
        btn.type = "button";
        btn.setAttribute("data-cart-qty", String(change[0]));
        btn.setAttribute("aria-label", change[2]);
        qty.appendChild(btn);
      }
    );
    row.appendChild(qty);
    row.appendChild(
      make(
        "div",
        "cp-ug-cart-item__price",
        G.money(parseFloat(line.line_total) || 0)
      )
    );
    const remove = make("button", "cp-ug-cart-item__remove", "\xD7");
    remove.type = "button";
    remove.setAttribute("aria-label", T.remove);
    remove.setAttribute("data-cart-remove", "1");
    row.appendChild(remove);
    return row;
  }
  function stepLine(id, delta) {
    const line = cart.find((l) => l.id === id);
    if (!line) {
      return;
    }
    const before = parseInt(line.qty, 10) || 1;
    const qty = Math.max(1, Math.min(99, before + delta));
    if (qty === before) {
      return;
    }
    const apply = (q) => {
      line.qty = q;
      line.line_total = Math.round((parseFloat(line.unit_price) || 0) * q * 100) / 100;
      render();
    };
    apply(qty);
    G.post("mankai_unified_cart_update", {
      item_id: id,
      qty: String(qty)
    }).then((reply) => !reply.success && apply(before));
  }
  function removeLine(id) {
    G.post("mankai_unified_cart_remove", { item_id: id }).then(
      (reply) => {
        if (reply.success) {
          cart = cart.filter((l) => l.id !== id);
          render();
        }
      }
    );
  }
  function load() {
    G.post("mankai_unified_cart_get", {}).then((reply) => {
      if (reply.success && reply.data && Array.isArray(reply.data.items)) {
        cart = reply.data.items;
        render();
      }
    });
  }
  function open() {
    const drawer = byId("cp-ug-cart-drawer");
    if (!drawer || !drawer.hidden) {
      return;
    }
    const backdrop = byId("cp-ug-cart-backdrop");
    render();
    drawer.hidden = false;
    backdrop.hidden = false;
    G.pushLayer(() => {
      drawer.hidden = true;
      backdrop.hidden = true;
    });
    byId("cp-ug-cart-close-btn").focus();
  }
  function checkout(btn) {
    const fields = {};
    let missing = false;
    ["line1", "line2", "city", "state", "zip", "country"].forEach(
      (name) => {
        const input = byId("cp-ug-ship-" + name);
        const value = input ? input.value.trim() : "";
        fields["ship_" + name] = value;
        if (input && name !== "line2") {
          input.classList.toggle("is-missing", !value);
          missing = missing || !value;
        }
      }
    );
    byId("cp-ug-ship-error").hidden = !missing;
    if (!cart.length) {
      G.toast(T.cartEmpty);
    }
    if (missing || !cart.length) {
      return;
    }
    const label = btn.innerHTML;
    btn.disabled = true;
    btn.textContent = T.redirecting;
    G.post("mankai_unified_cart_checkout", fields).then((reply) => {
      if (reply.success && reply.data && reply.data.checkout_url) {
        window.location.href = reply.data.checkout_url;
        return;
      }
      btn.disabled = false;
      btn.innerHTML = label;
      G.toast(reply.data ? G.replyError(reply) : T.noReach);
      if (reply.data && reply.data.code === "cart_changed") {
        load();
      }
    });
  }
  function onClick(e) {
    const t = e.target;
    const line = t.closest("[data-line]");
    const qty = t.closest("[data-cart-qty]");
    const pay = t.closest("#cp-ug-cart-checkout");
    if (t.closest("#cp-gv-cart, #cp-ug-bar-cart, #cp-ug-cart-fab")) {
      open();
    } else if (t.closest("#cp-ug-cart-close-btn, #cp-ug-cart-backdrop")) {
      G.popLayer();
    } else if (line && qty) {
      stepLine(
        line.getAttribute("data-line"),
        parseInt(qty.getAttribute("data-cart-qty"), 10)
      );
    } else if (line && t.closest("[data-cart-remove]")) {
      removeLine(line.getAttribute("data-line"));
    } else if (pay && !pay.disabled) {
      e.preventDefault();
      checkout(pay);
    }
  }
  document.addEventListener("click", onClick);
  G.cart = {
    // The same print added again comes back as its line with the new quantity (cart-lines.php).
    add(item) {
      const at = cart.findIndex((l) => l.id === item.id);
      if (at < 0) {
        cart.push(item);
      } else {
        cart[at] = item;
      }
      render();
    },
    open
  };
  load();
})();
