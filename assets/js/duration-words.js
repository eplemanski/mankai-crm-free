(function() {
  if (typeof window.mankaiDurationWords === "function") {
    return;
  }
  function unit(count, one, many) {
    return String(count === 1 ? one : many).replace(
      "%s",
      String(count)
    );
  }
  window.mankaiDurationWords = function(minutes, given) {
    const words = given || window.mankaiDurationWordsL10n || {};
    const total = parseInt(minutes, 10);
    if (!(total > 0)) {
      return "";
    }
    const hours = Math.floor(total / 60);
    const rest = total % 60;
    const h = hours ? unit(hours, words.hour || "%s hour", words.hours || "%s hours") : "";
    const m = rest ? unit(
      rest,
      words.minute || "%s minute",
      words.minutes || "%s minutes"
    ) : "";
    if (h && m) {
      return String(words.join || "%1$s %2$s").replace("%1$s", () => h).replace("%2$s", () => m);
    }
    return h || m;
  };
})();
