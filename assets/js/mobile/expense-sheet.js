(function() {
  "use strict";
  if (window.mankaiMobileExpenseSheetBooted) {
    return;
  }
  window.mankaiMobileExpenseSheetBooted = true;
  const data = window.mankaiMobileExpenseSheet;
  const words = data.i18n;
  const FORM = "[data-cpm-expense-form]";
  function showReceiptError(box, text) {
    const line = box.querySelector("[data-cpm-receipt-error]");
    line.textContent = text;
    line.hidden = "" === text;
  }
  function syncBusy(box) {
    const busy = null !== box.querySelector(".is-uploading");
    const form = box.closest("form");
    const save = form ? form.querySelector('[type="submit"]') : null;
    box.classList.toggle("is-busy", busy);
    if (save) {
      save.disabled = busy;
    }
  }
  function addRow(box, file) {
    const template = box.querySelector("[data-cpm-receipt-template]");
    const row = template.content.firstElementChild.cloneNode(true);
    row.classList.add("is-uploading");
    row.querySelector("[data-cpm-receipt-name]").textContent = file.name;
    row.querySelector("[data-cpm-receipt-state]").textContent = words.uploading;
    row.querySelector("[data-cpm-receipt-remove]").setAttribute(
      "aria-label",
      // A function, so a "$&" in a file name stays text.
      words.removeNamed.replace("%s", () => file.name)
    );
    if (0 === String(file.type).indexOf("image/")) {
      const photo = new window.Image();
      photo.className = "cpm-receipt__photo";
      photo.alt = "";
      photo.addEventListener("load", function() {
        window.URL.revokeObjectURL(photo.src);
      });
      photo.addEventListener("error", function() {
        photo.remove();
      });
      photo.src = window.URL.createObjectURL(file);
      row.querySelector(".cpm-receipt__thumb").appendChild(photo);
    }
    box.querySelector("[data-cpm-receipt-list]").appendChild(row);
    return row;
  }
  function upload(file) {
    const body = new window.FormData();
    body.append("action", "mankai_portal_expense_upload_receipt");
    body.append("nonce", data.nonce);
    body.append("file", file);
    return window.fetch(data.ajaxUrl, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then(function(response) {
      return response.json();
    }).catch(function() {
      return null;
    }).then(function(json) {
      if (json && json.success && json.data) {
        return json.data;
      }
      throw new Error(
        json && json.data && json.data.message ? json.data.message : words.uploadFailed
      );
    });
  }
  function send(box, row, file) {
    return upload(file).then(function(receipt) {
      const id = document.createElement("input");
      id.type = "hidden";
      id.name = "cp_expense_receipt_ids[]";
      id.value = String(receipt.id);
      row.appendChild(id);
      row.classList.remove("is-uploading");
      row.querySelector("[data-cpm-receipt-state]").textContent = words.attached;
    }).catch(function(error) {
      row.remove();
      showReceiptError(
        box,
        words.fileFailed.replace("%1$s", () => file.name).replace("%2$s", () => error.message)
      );
    }).then(function() {
      syncBusy(box);
    });
  }
  document.addEventListener("change", function(e) {
    const input = e.target;
    if (!input.matches || !input.matches("[data-cpm-receipt-file]")) {
      return;
    }
    const box = input.closest("[data-cpm-receipts]");
    const files = Array.prototype.slice.call(input.files || []);
    input.value = "";
    if (!box || !files.length) {
      return;
    }
    showReceiptError(box, "");
    const rows = files.map(function(file) {
      return addRow(box, file);
    });
    syncBusy(box);
    files.reduce(function(chain, file, i) {
      return chain.then(function() {
        return send(box, rows[i], file);
      });
    }, Promise.resolve());
  });
  document.addEventListener("click", function(e) {
    const remove = e.target.closest ? e.target.closest("[data-cpm-receipt-remove]") : null;
    if (remove) {
      const box = remove.closest("[data-cpm-receipts]");
      remove.closest(".cpm-receipt__item").remove();
      showReceiptError(box, "");
    }
  });
  function showFieldError(control, text) {
    const field = control.closest(".cpm-field");
    const line = field ? field.querySelector(".cpm-error") : null;
    if (line) {
      line.textContent = text;
      line.hidden = "" === text;
    }
  }
  document.addEventListener("input", function(e) {
    if (e.target.closest && e.target.closest(FORM)) {
      showFieldError(e.target, "");
    }
  });
  document.addEventListener("submit", function(e) {
    const form = e.target;
    if (!form.matches || !form.matches(FORM)) {
      return;
    }
    const account = form.querySelector(
      'select[name="cp_expense_invoice_account_id"]'
    );
    const amount = form.querySelector('[name="cp_expense_amount"]');
    const missing = [];
    if (account && "" === account.value) {
      showFieldError(account, words.needAccount);
      missing.push(account);
    }
    if (!(parseFloat(amount.value) > 0)) {
      showFieldError(amount, words.needAmount);
      missing.push(amount);
    }
    if (missing.length) {
      e.preventDefault();
      missing[0].focus();
      return;
    }
    const save = form.querySelector('[type="submit"]');
    if (save) {
      window.setTimeout(function() {
        save.disabled = true;
      }, 0);
      (save.querySelector(".cpm-action__label") || save).textContent = words.saving;
    }
  });
})();
