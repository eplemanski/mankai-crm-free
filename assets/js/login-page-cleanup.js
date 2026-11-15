(function() {
  const btb = document.getElementById("backtoblog");
  if (btb) {
    btb.remove();
  }
  const h1 = document.querySelector("#login h1");
  if (h1) {
    h1.remove();
  }
  const walker = document.createTreeWalker(
    document.body,
    NodeFilter.SHOW_TEXT
  );
  const hits = [];
  for (let n = walker.nextNode(); n; n = walker.nextNode()) {
    if (/manskiport/i.test(n.nodeValue) && n.parentNode && !n.parentNode.closest(".epl-powered")) {
      hits.push(n);
    }
  }
  hits.forEach(function(n) {
    n.remove();
  });
  if (/manskiport/i.test(document.title)) {
    document.title = document.title.replace(/[^-–\-]*manskiport[^-–\-]*/gi, "").replace(/\s*[-–\-]\s*$/, "").trim();
  }
})();
