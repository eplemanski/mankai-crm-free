(function() {
  if (typeof window.mankaiBfMoney === "function") {
    return;
  }
  window.mankaiBfMoney = function(amount, rule) {
    const decimal = rule && rule.decimal ? rule.decimal : ".";
    const thousands = rule && typeof rule.thousands === "string" ? rule.thousands : ",";
    const fixed = Math.abs(Number(amount) || 0).toFixed(2);
    const parts = fixed.split(".");
    const whole = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, thousands);
    const sign = Number(amount) < 0 && Number(fixed) > 0 ? "-" : "";
    return sign + whole + decimal + parts[1];
  };
  window.mankaiBfMoneyText = function(amount, symbol, rule) {
    const figure = window.mankaiBfMoney(amount, rule);
    if (rule && rule.after) {
      return figure + (rule.space || "") + symbol;
    }
    return symbol + (rule && rule.space ? rule.space : "") + figure;
  };
  window.mankaiBfCurrencySuffix = function(rule, code, symbol) {
    if (rule && rule.after) {
      return "";
    }
    if (rule && rule.decimal && symbol && !/^[$¥￥£]$/.test(symbol)) {
      return "";
    }
    return " " + code;
  };
})();
