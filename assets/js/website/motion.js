(function() {
  "use strict";
  const nodes = document.querySelectorAll("[data-mk-inview]");
  if (!nodes.length) {
    return;
  }
  const reduce = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  function show(el) {
    const delay = parseInt(el.getAttribute("data-mk-delay"), 10) || 0;
    if (delay > 0 && !reduce) {
      el.style.transitionDelay = delay + "ms";
    }
    el.classList.add("is-inview");
  }
  if (reduce || typeof IntersectionObserver === "undefined") {
    Array.prototype.forEach.call(nodes, show);
    return;
  }
  var io = new IntersectionObserver(
    function(entries) {
      entries.forEach(function(entry) {
        if (!entry.isIntersecting) {
          return;
        }
        show(entry.target);
        io.unobserve(entry.target);
      });
    },
    { threshold: 0.12 }
  );
  Array.prototype.forEach.call(nodes, function(el) {
    io.observe(el);
  });
})();
