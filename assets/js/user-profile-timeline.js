(function() {
  const root = document.getElementById("cp-up-tl-card");
  if (!root) {
    return;
  }
  if (root.getAttribute("data-cp-tl-bound")) {
    return;
  }
  root.setAttribute("data-cp-tl-bound", "1");
  const slides = root.querySelectorAll(".cp-up-tl-slide");
  const total = slides.length;
  let cur = 0;
  const cntEl = document.getElementById("cp-up-tl-counter");
  const prev = document.getElementById("cp-up-tl-prev");
  const next = document.getElementById("cp-up-tl-next");
  if (!prev || !next || !cntEl || total < 2) {
    return;
  }
  function show(i) {
    slides.forEach(function(s) {
      s.classList.remove("is-active");
    });
    slides[i].classList.add("is-active");
    cur = i;
    cntEl.textContent = window.mankaiUserTimeline.counter.replace("%1$d", String(i + 1)).replace("%2$d", String(total));
    prev.disabled = i === 0;
    next.disabled = i === total - 1;
  }
  prev.addEventListener("click", function() {
    if (cur > 0) {
      show(cur - 1);
    }
  });
  next.addEventListener("click", function() {
    if (cur < total - 1) {
      show(cur + 1);
    }
  });
  show(0);
})();
