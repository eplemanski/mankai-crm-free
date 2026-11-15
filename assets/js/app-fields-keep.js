(function() {
  let state = null;
  try {
    state = window.history.state;
  } catch {
    return;
  }
  if (state && Array.isArray(state.mankaiScroll)) {
    document.documentElement.setAttribute(
      "data-mankai-scroll",
      JSON.stringify(state.mankaiScroll)
    );
  }
  if (state && state.mankaiFields && "object" === typeof state.mankaiFields) {
    document.documentElement.setAttribute(
      "data-mankai-fields",
      JSON.stringify(state.mankaiFields)
    );
  }
})();
