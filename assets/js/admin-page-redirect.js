(function() {
  const link = document.querySelector("a[data-cp-page-redirect]");
  if (link) {
    window.location.href = link.href;
  }
})();
