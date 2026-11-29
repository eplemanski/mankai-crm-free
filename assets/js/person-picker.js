(function() {
  if (window.mankaiPersonPickerReady) {
    return;
  }
  window.mankaiPersonPickerReady = true;
  const ROOT = "[data-cp-person-picker]";
  function rootOf(node) {
    return node instanceof Element ? node.closest(ROOT) : null;
  }
  function part(root, name) {
    return root.querySelector(".cp-person-picker__" + name);
  }
  function options(root) {
    return Array.from(root.querySelectorAll('[role="option"]'));
  }
  function shown(root) {
    return options(root).filter((option) => !option.hidden);
  }
  function isOpen(root) {
    return !part(root, "list").hidden;
  }
  function activeIndex(root) {
    return shown(root).findIndex(
      (option) => option.classList.contains("is-active")
    );
  }
  function setActive(root, index) {
    const input = part(root, "input");
    const target = shown(root)[index] || null;
    options(root).forEach((option) => {
      option.classList.toggle("is-active", option === target);
      option.setAttribute(
        "aria-selected",
        option === target ? "true" : "false"
      );
    });
    if (target) {
      input.setAttribute("aria-activedescendant", target.id);
      target.scrollIntoView({ block: "nearest" });
    } else {
      input.removeAttribute("aria-activedescendant");
    }
  }
  function open(root) {
    part(root, "list").hidden = false;
    part(root, "input").setAttribute("aria-expanded", "true");
  }
  function close(root) {
    part(root, "list").hidden = true;
    part(root, "input").setAttribute("aria-expanded", "false");
    setActive(root, -1);
  }
  function isMulti(root) {
    return root.hasAttribute("data-multiple");
  }
  function filter(root, query) {
    let count = 0;
    options(root).forEach((option) => {
      const label = String(option.getAttribute("data-label"));
      option.hidden = option.hasAttribute("data-picked") || !!query && !label.toLowerCase().includes(query);
      count += option.hidden ? 0 : 1;
    });
    part(root, "empty").hidden = count > 0;
    setActive(root, query && count ? 0 : -1);
  }
  function chosenLabel(root) {
    if (isMulti(root)) {
      return "";
    }
    const id = part(root, "value").value;
    const option = options(root).find(
      (o) => "" !== id && o.getAttribute("data-id") === id
    );
    return option ? option.getAttribute("data-label") : "";
  }
  function pick(root, option) {
    if (isMulti(root)) {
      if (option) {
        addPill(root, option);
      }
      return;
    }
    const value = part(root, "value");
    const id = option ? option.getAttribute("data-id") : "";
    part(root, "input").value = option ? option.getAttribute("data-label") : "";
    part(root, "clear").hidden = !option;
    close(root);
    if (value.value !== id) {
      value.value = id;
      value.dispatchEvent(new Event("input", { bubbles: true }));
      value.dispatchEvent(new Event("change", { bubbles: true }));
    }
  }
  function changed(input) {
    input.dispatchEvent(new Event("input", { bubbles: true }));
    input.dispatchEvent(new Event("change", { bubbles: true }));
  }
  function addPill(root, option) {
    const pill = document.createElement("li");
    const label = document.createElement("span");
    const remove = document.createElement("button");
    const value = document.createElement("input");
    const name = option.querySelector(
      ".cp-person-picker__name"
    ).textContent;
    const avatar = option.querySelector(".cp-person-picker__avatar");
    pill.className = "cp-person-picker__pill";
    pill.setAttribute("data-id", option.getAttribute("data-id"));
    label.className = "cp-person-picker__pill-name";
    label.textContent = name;
    remove.type = "button";
    remove.className = "cp-person-picker__remove";
    remove.setAttribute(
      "aria-label",
      String(root.getAttribute("data-remove-label")).replace(
        "%s",
        name
      )
    );
    remove.innerHTML = '<span aria-hidden="true">&times;</span>';
    value.type = "hidden";
    value.name = root.getAttribute("data-name");
    value.value = option.getAttribute("data-id");
    pill.append(
      avatar ? avatar.cloneNode(true) : "",
      label,
      remove,
      value
    );
    part(root, "chosen").appendChild(pill);
    option.setAttribute("data-picked", "");
    part(root, "input").value = "";
    filter(root, "");
    changed(value);
  }
  function removePill(root, pill) {
    const option = options(root).find(
      (o) => o.getAttribute("data-id") === pill.getAttribute("data-id")
    );
    if (option) {
      option.removeAttribute("data-picked");
    }
    pill.remove();
    filter(root, "");
    changed(part(root, "input"));
  }
  function onKey(event) {
    const root = rootOf(event.target);
    if (!root || event.target !== part(root, "input")) {
      return;
    }
    if ("ArrowDown" === event.key || "ArrowUp" === event.key) {
      event.preventDefault();
      open(root);
      const last = shown(root).length - 1;
      const next = activeIndex(root) + ("ArrowDown" === event.key ? 1 : -1);
      setActive(root, Math.max(0, Math.min(last, next)));
    } else if ("Enter" === event.key) {
      event.preventDefault();
      const active = shown(root)[activeIndex(root)];
      if (isOpen(root) && active) {
        pick(root, active);
      }
    } else if ("Backspace" === event.key && isMulti(root) && "" === event.target.value) {
      const pills = root.querySelectorAll(".cp-person-picker__pill");
      if (pills.length) {
        removePill(root, pills[pills.length - 1]);
      }
    } else if ("Escape" === event.key && isOpen(root)) {
      event.preventDefault();
      event.stopImmediatePropagation();
      close(root);
      event.target.value = chosenLabel(root);
    }
  }
  document.addEventListener("focusin", (event) => {
    const root = rootOf(event.target);
    if (root && event.target === part(root, "input")) {
      event.target.select();
      filter(root, "");
      open(root);
    }
  });
  document.addEventListener("input", (event) => {
    const root = rootOf(event.target);
    if (root && event.target === part(root, "input")) {
      filter(root, event.target.value.trim().toLowerCase());
      open(root);
    }
  });
  document.addEventListener("keydown", onKey, true);
  document.addEventListener("focusout", (event) => {
    const root = rootOf(event.target);
    if (!root || event.target !== part(root, "input")) {
      return;
    }
    const input = event.target;
    window.setTimeout(() => {
      if (!root.isConnected || input === input.ownerDocument.activeElement) {
        return;
      }
      if (isMulti(root)) {
        close(root);
        input.value = "";
      } else if ("" === input.value.trim()) {
        pick(root, null);
      } else {
        close(root);
        input.value = chosenLabel(root);
      }
    }, 150);
  });
  document.addEventListener("mousedown", (event) => {
    if (event.target instanceof Element && event.target.closest(".cp-person-picker__list")) {
      event.preventDefault();
    }
  });
  document.addEventListener("click", (event) => {
    const root = rootOf(event.target);
    if (!root) {
      return;
    }
    const option = event.target.closest('[role="option"]');
    const remove = event.target.closest(".cp-person-picker__remove");
    if (option) {
      pick(root, option);
    } else if (remove) {
      removePill(root, remove.closest(".cp-person-picker__pill"));
      part(root, "input").focus();
    } else if (event.target.closest(".cp-person-picker__clear")) {
      pick(root, null);
      part(root, "input").focus();
    }
  });
})();
