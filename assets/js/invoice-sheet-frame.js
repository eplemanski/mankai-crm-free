(function() {
  if (window.mankaiInvoiceSheetFrame) {
    return;
  }
  const SHEET_WIDTH = 816;
  const AUTO = "iframe[data-cp-invoice-sheet-frame]";
  const defaults = {
    scaleVar: "--cp-inv-sheet-scale",
    heightVar: "--cp-inv-sheet-h",
    widthVar: "--cp-inv-sheet-w"
  };
  function resolve(frame, options) {
    const opts = Object.assign({}, defaults, options);
    opts.paper = opts.paper || frame.parentElement;
    opts.stage = opts.stage || opts.paper && opts.paper.parentElement;
    return opts;
  }
  function px(style, prop) {
    return parseFloat(style[prop]) || 0;
  }
  function fit(frame, options) {
    const opts = resolve(frame, options);
    if (!opts.paper || !opts.stage) {
      return;
    }
    const stage = window.getComputedStyle(opts.stage);
    const paper = window.getComputedStyle(opts.paper);
    const room = opts.stage.clientWidth - px(stage, "paddingLeft") - px(stage, "paddingRight") - px(paper, "borderLeftWidth") - px(paper, "borderRightWidth");
    const fluid = parseInt(frame.getAttribute("data-cp-sheet-fluid"), 10) || 0;
    if (room > 0 && room < fluid) {
      opts.paper.style.setProperty(
        opts.widthVar,
        Math.floor(room) + "px"
      );
      opts.paper.style.setProperty(opts.scaleVar, "1");
      return;
    }
    opts.paper.style.removeProperty(opts.widthVar);
    const scale = room > 0 ? Math.floor(Math.min(1, room / SHEET_WIDTH) * 1e3) / 1e3 : 1;
    opts.paper.style.setProperty(opts.scaleVar, String(scale));
  }
  function sheetHeight(frame) {
    try {
      const body = frame.contentDocument && frame.contentDocument.body;
      if (body && body.classList.contains("cp-doc-sheet")) {
        return Math.max(
          body.getBoundingClientRect().height,
          body.scrollHeight
        );
      }
    } catch {
    }
    return 0;
  }
  function measure(frame, options) {
    const opts = resolve(frame, options);
    fit(frame, opts);
    const height = sheetHeight(frame);
    if (height > 0 && opts.paper) {
      opts.paper.style.setProperty(
        opts.heightVar,
        Math.ceil(height) + "px"
      );
    }
  }
  const watched = new window.WeakSet();
  const observer = window.ResizeObserver ? new window.ResizeObserver(onStageResize) : null;
  function onStageResize(entries) {
    entries.forEach((entry) => {
      if (!entry.target.isConnected) {
        observer.unobserve(entry.target);
        return;
      }
      entry.target.querySelectorAll(AUTO).forEach((frame) => measure(frame));
    });
  }
  function watch(frame) {
    const opts = resolve(frame);
    if (observer && opts.stage && !watched.has(opts.stage)) {
      watched.add(opts.stage);
      observer.observe(opts.stage);
    }
    measure(frame, opts);
  }
  document.addEventListener(
    "load",
    (event) => {
      const target = event.target;
      if (target && target.matches && target.matches(AUTO)) {
        watch(target);
      }
    },
    true
  );
  if (!observer) {
    window.addEventListener("resize", () => {
      document.querySelectorAll(AUTO).forEach((frame) => measure(frame));
    });
  }
  window.mankaiInvoiceSheetFrame = { fit, measure };
  document.querySelectorAll(AUTO).forEach(watch);
})();
