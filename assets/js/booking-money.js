(function() {
  if (typeof window.cpBfMoney === "function") {
    return;
  }
  window.cpBfMoney = function(amount) {
    const fixed = Math.abs(Number(amount) || 0).toFixed(2);
    const parts = fixed.split(".");
    const whole = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ",");
    const sign = Number(amount) < 0 && Number(fixed) > 0 ? "-" : "";
    return sign + whole + "." + parts[1];
  };
})();
