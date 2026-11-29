(function() {
  if (typeof window.mankaiBfPaySummary === "function") {
    return;
  }
  function round2(value) {
    const n = Number(value) || 0;
    const cents = Math.round(
      parseFloat((Math.abs(n) * 100).toPrecision(15))
    );
    return (n < 0 ? -cents : cents) / 100;
  }
  function tax(amount, rate) {
    const pct = Math.min(100, Math.max(0, Number(rate) || 0));
    return amount > 0 && pct > 0 ? round2(amount * (pct / 100)) : 0;
  }
  function split(base, lines, target, factor) {
    let basePart = round2(base * factor);
    const parts = [];
    lines.forEach(function(lt) {
      const amt = lt > 0 ? round2(lt * factor) : 0;
      if (amt > 0) {
        parts.push(amt);
      }
    });
    const sum = round2(
      parts.reduce(function(s, v) {
        return s + v;
      }, basePart)
    );
    const diff = round2(target - sum);
    if (Math.abs(diff) > 0.01) {
      if (parts.length) {
        parts[parts.length - 1] = round2(
          parts[parts.length - 1] + diff
        );
      } else {
        basePart = round2(basePart + diff);
      }
    }
    return [basePart].concat(parts);
  }
  function couponDiscount(original, pct) {
    if (original <= 0 || pct <= 0 || pct > 100) {
      return 0;
    }
    const net = round2(original * (1 - pct / 100));
    return Math.max(0, round2(original - net));
  }
  window.mankaiBfPaySummary = function(input) {
    const o = input || {};
    const mode = "pay_in_full" === o.mode ? "pay_in_full" : "retainer";
    const base = Math.max(0, Number(o.base) || 0);
    const rate = Math.max(0, Number(o.rate) || 0);
    const pct = Math.max(0, Math.min(100, Number(o.pct) || 0));
    const applies = String(o.applies || "").trim().toLowerCase();
    const retainer = "pay_in_full" === mode ? 0 : Math.max(0, Number(o.retainer) || 0);
    const lines = (o.addons || []).map(function(lt) {
      return round2(Math.max(0, Number(lt) || 0));
    });
    const addonTotal = round2(
      lines.reduce(function(s, v) {
        return s + v;
      }, 0)
    );
    const couponOn = pct > 0 && ("both" === applies || "retainer" === applies && "retainer" === mode || "session" === applies && "pay_in_full" === mode);
    const onPrice = couponOn && ("session" === applies || "both" === applies);
    const price = round2(base + addonTotal);
    const parts = split(
      base,
      lines,
      onPrice ? round2(price * (1 - pct / 100)) : price,
      onPrice ? 1 - pct / 100 : 1
    );
    const total = round2(
      parts.reduce(function(s, p) {
        return s + (p + tax(p, rate));
      }, 0)
    );
    const todayPre = "pay_in_full" === mode ? price : retainer;
    const todayTax = tax(todayPre, rate);
    const original = round2(todayPre + todayTax);
    const discount = couponOn ? couponDiscount(original, pct) : 0;
    const credit = couponOn && "retainer" === applies ? discount : 0;
    const balance = "pay_in_full" === mode ? 0 : Math.max(
      0,
      round2(total - (original - discount) - credit)
    );
    return {
      today_pre: todayPre,
      today_tax: todayTax,
      original,
      discount,
      due_today: round2(original - discount),
      session_total: total,
      balance
    };
  };
})();
