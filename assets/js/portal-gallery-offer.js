(function() {
  const G = window.mankaiGallery;
  if (!G || G.offer || !G.config.whole) {
    return;
  }
  const T = G.i18n;
  const W = G.config.whole;
  const chip = G.byId("cp-gv-whole-chip");
  const choice = G.byId("cp-send-choice");
  const title = G.byId("cp-send-title");
  const text = G.byId("cp-send-text");
  const perText = text ? text.textContent : "";
  let perTitle = "";
  let mode = "per_photo";
  let prefer = "";
  function current(info) {
    if (!info) {
      return null;
    }
    const picked = G.images.filter((img) => img.picked).length;
    const reached = G.config.extraRate > 0 ? info.count > 0 : G.config.included > 0 && picked >= G.config.included;
    if (!reached) {
      return null;
    }
    const better = info.cost >= W.price;
    if (!better && picked >= W.total) {
      return null;
    }
    return { better };
  }
  function picks(info) {
    if (!chip) {
      return;
    }
    const offer = current(info);
    chip.hidden = !offer;
    chip.classList.toggle("is-better", !!offer && offer.better);
    chip.querySelector(".cp-gv-deal").hidden = !offer || !offer.better;
  }
  function perNote(info) {
    if (info.count <= 0) {
      return T.perIncluded;
    }
    if (info.cost <= 0) {
      return G.fmt(T.perFree, info.count);
    }
    const each = G.money(G.config.extraRate);
    return 1 === info.count ? G.fmt(T.perNoteOne, each) : G.fmt(T.perNote, info.count, each);
  }
  function send(info) {
    perTitle = title.textContent;
    if (!choice) {
      return;
    }
    const offer = current(info);
    choice.hidden = !offer;
    if (!offer) {
      prefer = "";
      setMode("per_photo");
      return;
    }
    G.byId("cp-send-cost").hidden = true;
    G.byId("cp-send-per-note").textContent = perNote(info);
    let perPrice = T.included;
    if (info.cost > 0) {
      perPrice = G.money(info.cost);
    } else if (info.count > 0) {
      perPrice = T.free;
    }
    G.byId("cp-send-per-price").textContent = perPrice;
    G.byId("cp-send-deal").hidden = !offer.better;
    setMode(prefer || (offer.better ? "whole_gallery" : "per_photo"));
    prefer = "";
  }
  function setMode(next) {
    mode = next;
    const whole = "whole_gallery" === mode;
    if (choice) {
      choice.querySelectorAll(".cp-send__radio").forEach((input) => {
        input.checked = input.value === mode;
        input.closest(".cp-send__option").classList.toggle("is-checked", input.checked);
      });
    }
    title.textContent = whole ? G.fmt(T.wholeTitle, W.total) : perTitle;
    text.textContent = whole ? T.wholeText : perText;
    G.relabel();
  }
  function label(go) {
    if ("whole_gallery" !== mode || !go) {
      return false;
    }
    go.textContent = G.fmt(T.wholePay, W.total, G.money(W.price));
    return true;
  }
  G.offer = { picks, send, label, mode: () => mode };
  if (chip) {
    chip.addEventListener("click", () => {
      prefer = "whole_gallery";
      G.openSend();
    });
  }
  if (choice) {
    choice.addEventListener("change", (e) => {
      if (e.target.classList.contains("cp-send__radio")) {
        setMode(e.target.value);
      }
    });
  }
  picks(G.extras());
})();
