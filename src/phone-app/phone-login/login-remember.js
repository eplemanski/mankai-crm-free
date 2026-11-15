(function() {
  const box = document.getElementById("rememberme");
  if (!box || box.checked) {
    return;
  }
  box.checked = true;
})();
