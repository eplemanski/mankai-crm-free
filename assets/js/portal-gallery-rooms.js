(function() {
  const G = window.mankaiGallery;
  if (!G || G.rooms) {
    return;
  }
  const T = G.i18n;
  const lamp = (x, y) => '<circle cx="' + (x + 4.75) + '" cy="' + (y - 4) + '" r="16" fill="url(#mkr-glow)"/><rect x="' + (x + 3.9) + '" y="' + y + '" width="1.7" height="8" rx=".6" fill="#b9a88c"/><ellipse cx="' + (x + 4.75) + '" cy="' + (y + 8) + '" rx="2.6" ry=".7" fill="#a8977c"/><path d="M' + x + " " + y + 'h9.5l-1.7-8.4h-6.1z" fill="#f7f2e8" stroke="#e2d9c9" stroke-width=".25"/>';
  const defs = '<defs><radialGradient id="mkr-glow"><stop offset="0" stop-color="#fff6df" stop-opacity=".75"/><stop offset="1" stop-color="#fff6df" stop-opacity="0"/></radialGradient><radialGradient id="mkr-light" cx=".32" cy=".18" r=".75"><stop offset="0" stop-color="#fff" stop-opacity=".5"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></radialGradient><linearGradient id="mkr-shade" x1="0" y1="0" x2="0" y2="1"><stop offset=".55" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity=".1"/></linearGradient><filter id="mkr-blur" x="-20%" y="-80%" width="140%" height="260%"><feGaussianBlur stdDeviation="1.1"/></filter></defs>';
  function shell(wallA, wallB, floorA, floorB) {
    let seams = "";
    [78.4, 81.2, 84.6].forEach((y, i) => {
      seams += '<rect y="' + y + '" width="130" height=".22" fill="#5a3d26" opacity=".28"/>';
      for (let x = 9 + i * 13; x < 130; x += 38) {
        seams += '<rect x="' + x + '" y="' + (y - 2.6 - i * 0.4) + '" width=".22" height="' + (2.6 + i * 0.4) + '" fill="#5a3d26" opacity=".22"/>';
      }
    });
    return '<linearGradient id="mkr-wall" x1="0" x2="1"><stop offset="0" stop-color="' + wallA + '"/><stop offset=".42" stop-color="' + wallB + '"/><stop offset="1" stop-color="' + wallA + '"/></linearGradient><linearGradient id="mkr-floor" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' + floorA + '"/><stop offset="1" stop-color="' + floorB + '"/></linearGradient><rect y="-44" width="130" height="120" fill="url(#mkr-wall)"/><rect width="130" height="76" fill="url(#mkr-light)"/><rect width="130" height="76" fill="url(#mkr-shade)"/><rect y="-44" width="130" height="23.5" fill="#f5f3ef"/><rect y="-20.5" width="130" height="1.4" fill="#fbfaf8"/><rect y="-19.1" width="130" height=".3" fill="#d8d1c5"/><rect y="76" width="130" height="10.7" fill="url(#mkr-floor)"/>' + seams + '<rect y="72.6" width="130" height="3.4" fill="#f8f6f2"/><rect y="72.6" width="130" height=".3" fill="#ddd5c8"/><rect y="75.8" width="130" height=".35" fill="#000" opacity=".12"/>';
  }
  const living = shell("#e2dbd0", "#f2ede5", "#a67d56", "#8b6341") + '<path d="M20 85.8h90l-6-6.6H26z" fill="#d8cfbf"/><path d="M23.5 84.6h83l-4.6-4.2H28.1z" fill="none" stroke="#c4b8a3" stroke-width=".35"/><ellipse cx="65" cy="76.4" rx="45" ry="2.3" fill="#000" opacity=".3" filter="url(#mkr-blur)"/><rect x="25.5" y="43" width="79" height="21" rx="3.6" fill="#77838f"/><rect x="28" y="45" width="23.6" height="15.5" rx="3" fill="#8793a0"/><rect x="53.2" y="45" width="23.6" height="15.5" rx="3" fill="#8793a0"/><rect x="78.4" y="45" width="23.6" height="15.5" rx="3" fill="#8793a0"/><rect x="25" y="59.5" width="80" height="9" rx="2.4" fill="#7b8793"/><rect x="27" y="58.8" width="37.6" height="3.4" rx="1.6" fill="#93a0ab"/><rect x="65.4" y="58.8" width="37.6" height="3.4" rx="1.6" fill="#93a0ab"/><rect x="21.4" y="51.5" width="8" height="18" rx="3.2" fill="#727e8a"/><rect x="100.6" y="51.5" width="8" height="18" rx="3.2" fill="#727e8a"/><rect x="23" y="68.3" width="84" height="3" rx="1.2" fill="#5d6873"/><rect x="26" y="71.2" width="1.6" height="4.8" fill="#3b2e24"/><rect x="102.4" y="71.2" width="1.6" height="4.8" fill="#3b2e24"/><rect x="31" y="49.6" width="11" height="10" rx="2.6" fill="#d6b68a" transform="rotate(-9 36.5 54.6)"/><rect x="88" y="49.6" width="11" height="10" rx="2.6" fill="#ece5d8" transform="rotate(9 93.5 54.6)"/><ellipse cx="116.2" cy="76.3" rx="7" ry="1.1" fill="#000" opacity=".25" filter="url(#mkr-blur)"/><rect x="109.7" y="58.6" width="13" height="1.5" rx=".7" fill="#6b4f3d"/><rect x="111" y="60" width=".9" height="16" fill="#5a4234"/><rect x="120.4" y="60" width=".9" height="16" fill="#5a4234"/>' + lamp(111.45, 50.6) + '<ellipse cx="11" cy="76.3" rx="6" ry="1" fill="#000" opacity=".25" filter="url(#mkr-blur)"/><path d="M11 66c-3-6-8-8-9-14 4 2 7 5 9 10 1-7 2-12 6-16 0 6-2 11-4 16 3-4 6-6 10-7-3 4-6 8-10 11z" fill="#5f7d57"/><path d="M11 66c-2-5-1-11-4-17 3 3 5 8 5 13 2-4 5-7 9-8-3 4-5 8-8 12z" fill="#739366"/><path d="M6.4 66h9.2l-1 10H7.4z" fill="#d9d1c4"/><path d="M6.4 66h9.2v1.2H6.4z" fill="#c9c0b1"/>';
  const bedroom = shell("#dfe3dc", "#eef1ea", "#b89472", "#9f7a58") + '<ellipse cx="65" cy="76.4" rx="32" ry="2.2" fill="#000" opacity=".3" filter="url(#mkr-blur)"/><rect x="33" y="32" width="64" height="44" rx="3" fill="#a99a88"/><rect x="35" y="34" width="60" height="40" rx="2" fill="#b3a593"/><rect x="48.5" y="34" width=".35" height="22" fill="#9c8d7b"/><rect x="64.8" y="34" width=".35" height="22" fill="#9c8d7b"/><rect x="81" y="34" width=".35" height="22" fill="#9c8d7b"/><rect x="37.5" y="52.5" width="25" height="9" rx="3.6" fill="#fbfaf7" stroke="#e5e0d6" stroke-width=".3"/><rect x="67.5" y="52.5" width="25" height="9" rx="3.6" fill="#fbfaf7" stroke="#e5e0d6" stroke-width=".3"/><rect x="35" y="59.5" width="60" height="14.5" rx="2.2" fill="#f3f0ea"/><rect x="35" y="59.5" width="60" height="2.4" rx="1.2" fill="#fbfaf7"/><rect x="35" y="66.2" width="60" height="7.8" rx="1.6" fill="#7d91a1"/><rect x="35" y="66.2" width="60" height="1" fill="#8ea1b0"/><rect x="36" y="74" width="58" height="2" fill="#6c5f52"/><ellipse cx="20.5" cy="76.3" rx="9" ry="1" fill="#000" opacity=".25" filter="url(#mkr-blur)"/><ellipse cx="109.5" cy="76.3" rx="9" ry="1" fill="#000" opacity=".25" filter="url(#mkr-blur)"/><rect x="12" y="54" width="17" height="21" rx="1" fill="#c9b79d"/><rect x="12" y="54" width="17" height="1.4" fill="#d8c8b0"/><rect x="13.5" y="62.6" width="14" height=".3" fill="#a8977c"/><rect x="19.4" y="58.2" width="2.2" height=".5" rx=".25" fill="#7a6a55"/><rect x="19.4" y="67" width="2.2" height=".5" rx=".25" fill="#7a6a55"/><rect x="101" y="54" width="17" height="21" rx="1" fill="#c9b79d"/><rect x="101" y="54" width="17" height="1.4" fill="#d8c8b0"/><rect x="102.5" y="62.6" width="14" height=".3" fill="#a8977c"/><rect x="108.4" y="58.2" width="2.2" height=".5" rx=".25" fill="#7a6a55"/><rect x="108.4" y="67" width="2.2" height=".5" rx=".25" fill="#7a6a55"/><rect x="13.2" y="75" width="1" height="1" fill="#6c5f52"/><rect x="26.8" y="75" width="1" height="1" fill="#6c5f52"/><rect x="102.2" y="75" width="1" height="1" fill="#6c5f52"/><rect x="115.8" y="75" width="1" height="1" fill="#6c5f52"/>' + lamp(15.75, 46) + lamp(104.75, 46);
  const svg = (art) => '<svg class="mk-room__art" viewBox="0 0 130 86.67" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">' + defs + art + "</svg>";
  function span(cls, text) {
    const node = document.createElement("span");
    node.className = cls;
    if (text !== void 0) {
      node.textContent = text;
    }
    return node;
  }
  function num(n) {
    const r = Math.round(n * 2) / 2;
    return String(Number.isInteger(r) ? r : r.toFixed(1));
  }
  function inches(n) {
    return G.fmt(T.inch, num(n));
  }
  function dimLine(parent, axis, at, label) {
    const line = span("mk-dim mk-dim--" + axis);
    line.style.left = Math.round(at.x) + "px";
    line.style.top = Math.round(at.y) + "px";
    line.style[axis === "w" ? "width" : "height"] = Math.round(at.len) + "px";
    line.appendChild(span("mk-dim__label", label));
    parent.appendChild(line);
    return line;
  }
  function measure(parent, box, size, gap, fit) {
    dimLine(
      parent,
      "w",
      { x: box.x, y: box.y - gap, len: box.w },
      inches(size.w)
    );
    const down = dimLine(
      parent,
      "h",
      { x: box.x + box.w + gap, y: box.y, len: box.h },
      inches(size.h)
    );
    const pill = down.firstChild.getBoundingClientRect();
    if (fit && pill.right > fit.getBoundingClientRect().right - 2) {
      down.classList.add("mk-dim--left");
      down.style.left = Math.round(box.x - gap) + "px";
    }
  }
  G.measure = { num, inches, line: dimLine, around: measure };
  G.rooms = {
    living: {
      width: 130,
      height: 86.67,
      floor: 76,
      top: 43,
      gap: 8,
      ref: { x: 23, y: 80.6, w: 84, label: "sofa" },
      svg: svg(living)
    },
    bedroom: {
      width: 130,
      height: 86.67,
      floor: 76,
      top: 32,
      gap: 6,
      ref: { x: 35, y: 80.6, w: 60, label: "queenBed" },
      svg: svg(bedroom)
    }
  };
})();
