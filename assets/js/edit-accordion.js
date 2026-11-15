(function() {
  const stacks = document.querySelectorAll(".cp-pe-edit-acc-stack");
  if (!stacks.length) {
    return;
  }
  Array.prototype.forEach.call(stacks, function(stack) {
    const secs = Array.prototype.filter.call(
      stack.children,
      function(el) {
        return el.classList && el.classList.contains("cp-sv-section") && el.classList.contains("cp-pe-edit-section");
      }
    );
    secs.forEach(function(sec, i) {
      if (sec.classList.contains("cp-eacc")) {
        return;
      }
      const title = sec.querySelector(":scope > .cp-sv-section__title");
      if (!title) {
        return;
      }
      sec.classList.add("cp-eacc");
      title.setAttribute("role", "button");
      title.setAttribute("tabindex", "0");
      let open = i === 0;
      function apply() {
        sec.classList.toggle("cp-eacc--collapsed", !open);
        title.setAttribute("aria-expanded", open ? "true" : "false");
      }
      apply();
      function toggle() {
        open = !open;
        apply();
      }
      title.addEventListener("click", toggle);
      title.addEventListener("keydown", function(e) {
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          toggle();
        }
      });
    });
  });
})();
