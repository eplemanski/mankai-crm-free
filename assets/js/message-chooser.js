(function() {
  const dialog = document.getElementById("cp-msg-chooser");
  if (!dialog || window.mankaiMsgChooserReady) {
    return;
  }
  window.mankaiMsgChooserReady = true;
  const cfg = window.mankaiMsgChooser;
  const i18n = cfg.i18n;
  const picker = dialog.querySelector("[data-cp-client-picker]");
  const people = window.MankaiClientPicker;
  const input = document.getElementById("cp-msg-chooser-q");
  let request = 0;
  let aborter = null;
  let opening = false;
  const fmt = (text, term) => String(text).replace("%s", term);
  function call(path, options, signal) {
    const headers = { "X-WP-Nonce": cfg.nonce };
    if (options.body) {
      headers["Content-Type"] = "application/json";
    }
    const url = cfg.restRoot.replace(/\/?$/, "/") + path;
    const first = url.indexOf("?");
    const target = first === -1 ? url : url.slice(0, first + 1) + url.slice(first + 1).replace("?", "&");
    return fetch(target, {
      ...options,
      headers,
      credentials: "same-origin",
      signal
    }).then((response) => response.json());
  }
  const rowOf = (item) => ({
    id: String(item.id),
    name: item.name,
    email: item.email || "",
    kind: "client" === item.kind ? "client" : "lead",
    type_label: item.kind_label || "",
    avatar_url: item.avatar_url || "",
    url: item.url || ""
  });
  function show(term, results) {
    const typed = term.length >= 2;
    let note = { text: "" };
    if (!results.length) {
      note = typed ? { text: fmt(i18n.noMatch, term), empty: "search" } : { text: i18n.nobody };
    }
    people.setRows(picker, results.map(rowOf), {
      label: typed ? i18n.matchLabel : i18n.recentLabel,
      note
    });
  }
  function load(term) {
    const mine = ++request;
    if (aborter) {
      aborter.abort();
    }
    aborter = new window.AbortController();
    people.wait(picker, true);
    people.setState(picker, { text: i18n.searching, loading: true });
    const query = term.length >= 2 ? term : "";
    call(
      "conversations/contact-search?q=" + encodeURIComponent(query),
      { method: "GET" },
      aborter.signal
    ).then((data) => {
      if (mine !== request) {
        return;
      }
      if (!data || !data.ok) {
        throw new Error("refused");
      }
      show(term, data.results || []);
    }).catch((error) => {
      if (error && "AbortError" === error.name || mine !== request) {
        return;
      }
      people.wait(picker, false);
      people.setState(picker, {
        text: i18n.failed,
        retry: i18n.tryAgain
      });
    });
  }
  function reset() {
    opening = false;
    input.value = "";
    people.setRows(picker, [], {});
    load("");
  }
  function go(url) {
    window.location.href = url;
  }
  function failed() {
    opening = false;
    people.setState(picker, { text: i18n.couldNot });
  }
  function open(row) {
    if (opening) {
      return;
    }
    opening = true;
    people.setState(picker, { text: i18n.opening, loading: true });
    if (row.url) {
      go(row.url);
      return;
    }
    call("conversations/compose", {
      method: "POST",
      body: JSON.stringify({ contact_id: Number(row.id), body: "" })
    }).then((data) => {
      if (data && data.ok && data.url) {
        go(String(data.url));
      } else {
        failed();
      }
    }).catch(failed);
  }
  function spendLaunchLink() {
    const url = new window.URL(window.location.href);
    if (!url.searchParams.has("cp_new_message")) {
      return;
    }
    url.searchParams.delete("cp_new_message");
    window.history.replaceState(window.history.state, "", url.toString());
  }
  let wasOpen = false;
  new window.MutationObserver(() => {
    const isOpen = dialog.classList.contains("is-open");
    if (isOpen && !wasOpen) {
      spendLaunchLink();
      reset();
    }
    wasOpen = isOpen;
  }).observe(dialog, { attributes: true, attributeFilter: ["class"] });
  document.addEventListener("cp-client-picker:query", (event) => {
    if (event.target === picker) {
      load(event.detail.term);
    }
  });
  document.addEventListener("cp-client-picker:retry", (event) => {
    if (event.target === picker) {
      load(input.value.trim());
    }
  });
  document.addEventListener("cp-client-picker:pick", (event) => {
    if (event.target === picker && event.detail.row) {
      open(event.detail.row);
    }
  });
})();
