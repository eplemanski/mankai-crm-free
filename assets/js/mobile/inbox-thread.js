function mankaiMobileThreadOfflineStop(errEl, sendBtn) {
  if (navigator.onLine !== false) {
    return false;
  }
  if (errEl) {
    errEl.textContent = window.mankaiMobileThread.i18n.sendOffline;
    errEl.hidden = false;
  }
  if (sendBtn) {
    sendBtn.disabled = false;
  }
  return true;
}
function mankaiMobileThreadSendCaught(err, errEl, sendBtn) {
  const offline = navigator.onLine === false || err && err.name === "TypeError";
  const i18n = window.mankaiMobileThread && window.mankaiMobileThread.i18n || {};
  if (errEl) {
    errEl.textContent = offline ? i18n.sendOffline : i18n.networkError;
    errEl.hidden = false;
  }
  if (sendBtn) {
    sendBtn.disabled = false;
  }
}
let mankaiMobileThreadPendingSend = null;
function mankaiMobileThreadSendSignature(text, rows, note) {
  const ids = [];
  (rows || []).forEach(function(row) {
    if (row && row.state === "ready" && row.id) {
      ids.push(String(row.id));
    }
  });
  return String(text || "").trim() + "\n" + ids.join(",") + "\n" + (note ? "1" : "0");
}
function mankaiMobileThreadClientUuid(signature) {
  const pending = mankaiMobileThreadPendingSend;
  if (pending && pending.signature === signature && pending.uuid) {
    return pending.uuid;
  }
  const uuid = window.crypto && crypto.randomUUID ? crypto.randomUUID() : String(Date.now());
  mankaiMobileThreadPendingSend = {
    signature,
    uuid
  };
  return uuid;
}
function mankaiMobileThreadLoadOlder(btn, msgEl, conversationId, ajaxUrl, nonce) {
  const i18n = window.mankaiMobileThread.i18n;
  btn.disabled = true;
  btn.textContent = i18n.loading;
  const fd = new FormData();
  fd.append("action", "mankai_mobile_older_messages");
  fd.append("_ajax_nonce", nonce);
  fd.append("conversation_id", conversationId);
  fd.append("before_seq", btn.getAttribute("data-before-seq"));
  fetch(ajaxUrl, {
    method: "POST",
    body: fd,
    credentials: "same-origin"
  }).then(function(r) {
    return r.json();
  }).then(function(resp) {
    if (!resp || !resp.success || !resp.data || typeof resp.data.html !== "string") {
      throw new Error("older messages");
    }
    const holder = document.createElement("template");
    holder.innerHTML = resp.data.html;
    const fromBottom = msgEl.scrollHeight - msgEl.scrollTop;
    msgEl.insertBefore(holder.content, btn.nextSibling);
    msgEl.scrollTop = msgEl.scrollHeight - fromBottom;
    if (resp.data.has_more && resp.data.before_seq) {
      btn.setAttribute(
        "data-before-seq",
        String(resp.data.before_seq)
      );
      btn.disabled = false;
      btn.textContent = i18n.loadOlder;
    } else {
      btn.style.display = "none";
    }
  }).catch(function() {
    btn.disabled = false;
    btn.textContent = i18n.loadOlder;
  });
}
(function() {
  const conversationId = window.mankaiMobileThread.conversationId;
  const ajaxUrl = window.mankaiMobileThread.ajaxUrl;
  const replyNonce = window.mankaiMobileThread.replyNonce;
  const mergeCtx = window.mankaiMobileThread.mergeContext;
  const restRoot = window.mankaiMobileThread.restRoot;
  const restNonce = window.mankaiMobileThread.restNonce;
  const csrfToken = window.mankaiMobileThread.csrfToken;
  const threadActionUrl = window.mankaiMobileThread.threadActionUrl;
  const statusNonce = window.mankaiMobileThread.statusNonce;
  const sendBtn = document.getElementById("cpm-reply-send");
  const bodyEl = document.getElementById("cpm-reply-body");
  const errEl = document.getElementById("cpm-reply-error");
  const attBox = document.getElementById("cpm-reply-attachments");
  const sheetQuick = document.getElementById("cpm-sheet-quick-responses");
  const sheetAttach = document.getElementById("cpm-sheet-attach");
  const sheetAction = document.getElementById("cpm-sheet-add-action");
  const addActionBtn = document.getElementById("cpm-add-action-trigger");
  const fileInput = document.getElementById("cpm-reply-files");
  const statusGroup = document.getElementById("cpm-composer-status");
  const modeSwitcher = document.getElementById("cpm-mode-switcher");
  const noteVal = document.getElementById("cpm-reply-note-value");
  const msgEl = document.getElementById("cpm-thread-messages");
  const qrSheet = document.getElementById("cpm-qr-sheet");
  const loadMoreBtn = document.getElementById("cpm-load-more");
  let attachments = [];
  let attSeq = 0;
  let isNote = false;
  function restMessage(data, fallback) {
    if (!data) {
      return fallback;
    }
    if (typeof data.message === "string" && data.message) {
      return data.message;
    }
    if (typeof data.error === "string" && data.error) {
      return data.error;
    }
    return fallback;
  }
  function attachmentUploadingCount() {
    let n = 0;
    attachments.forEach(function(att) {
      if (att && att.state === "uploading") {
        n++;
      }
    });
    return n;
  }
  function attachmentReadyCount() {
    let n = 0;
    attachments.forEach(function(att) {
      if (att && att.state === "ready" && att.id) {
        n++;
      }
    });
    return n;
  }
  function syncComposerAttachmentState() {
    const composer = document.getElementById("cpm-thread-composer");
    if (!composer) {
      return;
    }
    composer.classList.toggle("has-attachments", attachments.length > 0);
    composer.classList.toggle(
      "is-uploading-attachments",
      attachmentUploadingCount() > 0
    );
  }
  function closeComposerSheet() {
    if (window.mankaiAdminPortalSheet) {
      window.mankaiAdminPortalSheet.close("cpm-composer-sheet");
    }
  }
  if (statusGroup && threadActionUrl && statusNonce) {
    statusGroup.addEventListener("click", function(e) {
      const btn = e.target.closest(".cpm-composer-sheet__status-btn");
      if (!btn || btn.classList.contains("is-active") || btn.disabled) {
        return;
      }
      const next = btn.getAttribute("data-status") || "";
      if (!next) {
        return;
      }
      statusGroup.querySelectorAll(".cpm-composer-sheet__status-btn").forEach(function(b) {
        b.disabled = true;
      });
      const fd = new FormData();
      fd.append("_wpnonce", statusNonce);
      fd.append("cp_conv_staff_action", "status");
      fd.append("cp_conv_status", next);
      fd.append("cp_conv_conversation_id", conversationId);
      fetch(threadActionUrl, {
        method: "POST",
        credentials: "same-origin",
        headers: {
          Accept: "application/json",
          "X-CP-Conv-Thread-Action": "1"
        },
        body: fd
      }).then(function(r) {
        return r.json();
      }).then(function(resp) {
        if (!resp || !resp.success) {
          throw new Error(
            resp && resp.data && resp.data.message || "status"
          );
        }
        statusGroup.querySelectorAll(".cpm-composer-sheet__status-btn").forEach(function(b) {
          const on = b.getAttribute("data-status") === next;
          b.classList.toggle("is-active", on);
          b.setAttribute(
            "aria-pressed",
            on ? "true" : "false"
          );
          b.disabled = false;
        });
        statusGroup.className = statusGroup.className.replace(
          /cp-conv-thread-status--\w+/,
          "cp-conv-thread-status--" + next
        );
        closeComposerSheet();
      }).catch(function() {
        statusGroup.querySelectorAll(".cpm-composer-sheet__status-btn").forEach(function(b) {
          b.disabled = false;
        });
        if (errEl) {
          errEl.textContent = window.mankaiMobileThread.i18n.statusFailed;
          errEl.hidden = false;
        }
      });
    });
  }
  if (sheetQuick) {
    sheetQuick.addEventListener("click", function() {
      closeComposerSheet();
      openQrSheet();
    });
  }
  if (sheetAction && addActionBtn) {
    sheetAction.addEventListener("click", function() {
      closeComposerSheet();
      addActionBtn.click();
    });
  }
  function uploadLocalFile(file, onProgress) {
    const fd = new FormData();
    fd.append("file", file);
    if (csrfToken) {
      fd.append("csrf", csrfToken);
    }
    const rootUrl = String(
      restRoot || window.mankaiConversationPoll && window.mankaiConversationPoll.restRoot || ""
    ).replace(/\/?$/, "/");
    const nonce = String(
      restNonce || window.mankaiConversationPoll && window.mankaiConversationPoll.nonce || ""
    );
    const csrf = String(
      csrfToken || window.mankaiConversationPoll && window.mankaiConversationPoll.csrf || ""
    );
    const url = rootUrl + "conversations/" + encodeURIComponent(conversationId) + "/attachments";
    return new Promise(function(resolve, reject) {
      const xhr = new XMLHttpRequest();
      xhr.open("POST", url);
      xhr.withCredentials = true;
      xhr.setRequestHeader("Accept", "application/json");
      if (nonce) {
        xhr.setRequestHeader("X-WP-Nonce", nonce);
      }
      if (csrf) {
        xhr.setRequestHeader("X-CP-Conv-CSRF", csrf);
      }
      if (xhr.upload && typeof onProgress === "function") {
        xhr.upload.addEventListener("progress", function(ev) {
          if (!ev.lengthComputable) {
            onProgress(-1);
            return;
          }
          onProgress(Math.round(ev.loaded / ev.total * 100));
        });
      }
      xhr.onload = function() {
        let data = null;
        try {
          data = JSON.parse(xhr.responseText || "null");
        } catch {
          data = null;
        }
        resolve({
          ok: xhr.status >= 200 && xhr.status < 300,
          data
        });
      };
      xhr.onerror = function() {
        reject(new Error("network"));
      };
      xhr.send(fd);
    });
  }
  function findAttachment(key) {
    return attachments.find(function(a) {
      return a.key === key;
    });
  }
  function showUploadProgress(key, pct) {
    const row = findAttachment(key);
    if (!row) {
      return;
    }
    row.progress = pct < 0 ? row.progress : pct;
    row.indeterminate = pct < 0;
    const chip = attBox ? attBox.querySelector('[data-att-key="' + key + '"]') : null;
    if (!chip) {
      return;
    }
    const pctEl = chip.querySelector(".cpm-thread-composer__att-pct");
    if (pct < 0) {
      chip.classList.add("is-indeterminate");
      if (pctEl) {
        pctEl.textContent = window.mankaiMobileThread.i18n.uploading;
      }
      return;
    }
    const fill = chip.querySelector(".cpm-thread-composer__att-fill");
    chip.classList.remove("is-indeterminate");
    if (pctEl) {
      pctEl.textContent = pct >= 100 ? window.mankaiMobileThread.i18n.finishing : String(pct) + "%";
    }
    if (fill) {
      fill.style.width = String(pct) + "%";
    }
  }
  function finishUpload(key, file, resp) {
    const row = findAttachment(key);
    if (!row) {
      return;
    }
    if (resp && resp.ok && resp.data && resp.data.id) {
      row.state = "ready";
      row.id = resp.data.id;
      row.filename = resp.data.filename || file.name || "file";
      row.error = "";
      renderAttachments();
      if (errEl) {
        errEl.hidden = true;
        errEl.textContent = "";
      }
      return;
    }
    row.state = "error";
    row.error = restMessage(
      resp && resp.data,
      window.mankaiMobileThread.i18n.attachFailed
    );
    renderAttachments();
    if (errEl) {
      errEl.textContent = row.error;
      errEl.hidden = false;
    }
  }
  function failUpload(key) {
    const row = findAttachment(key);
    if (row) {
      row.state = "error";
      row.error = window.mankaiMobileThread.i18n.attachFailed;
      renderAttachments();
    }
    if (errEl) {
      errEl.textContent = window.mankaiMobileThread.i18n.attachFailed;
      errEl.hidden = false;
    }
  }
  function queueLocalFiles(fileList) {
    if (!fileList || !fileList.length) {
      return;
    }
    if (errEl) {
      errEl.hidden = true;
      errEl.textContent = "";
    }
    Array.prototype.forEach.call(fileList, function(file) {
      const key = "att-" + String(++attSeq);
      attachments.push({
        key,
        filename: file.name || "file",
        state: "uploading",
        progress: 0,
        id: 0,
        error: ""
      });
      renderAttachments();
      uploadLocalFile(file, function(pct) {
        showUploadProgress(key, pct);
      }).then(function(resp) {
        finishUpload(key, file, resp);
      }).catch(function() {
        failUpload(key);
      });
    });
  }
  function openAttachPicker() {
    if (fileInput) {
      fileInput.click();
    }
  }
  if (fileInput) {
    fileInput.addEventListener("change", function() {
      queueLocalFiles(fileInput.files);
      fileInput.value = "";
    });
  }
  if (sheetAttach) {
    sheetAttach.addEventListener("click", function() {
      closeComposerSheet();
      openAttachPicker();
    });
  }
  function mergeTokens(body) {
    if (!body || !mergeCtx) {
      return body || "";
    }
    return body.replace(/\{([a-z0-9_]+)\}/gi, function(_, k) {
      return mergeCtx[k.toLowerCase()] || "";
    });
  }
  function applyMode() {
    noteVal.value = isNote ? "1" : "0";
    bodyEl.placeholder = isNote ? window.mankaiMobileThread.i18n.notePlaceholder : window.mankaiMobileThread.i18n.replyPlaceholder;
    document.getElementById("cpm-thread-composer").classList.toggle("is-note-mode", isNote);
  }
  if (modeSwitcher) {
    modeSwitcher.addEventListener("click", function(e) {
      const btn = e.target.closest(".cpm-thread-composer__mode-btn");
      if (!btn) {
        return;
      }
      isNote = btn.getAttribute("data-mode") === "note";
      modeSwitcher.querySelectorAll(".cpm-thread-composer__mode-btn").forEach(function(b) {
        b.classList.toggle("is-active", b === btn);
      });
      applyMode();
    });
  }
  function openQrSheet() {
    if (window.mankaiAdminPortalSheet) {
      window.mankaiAdminPortalSheet.open("cpm-qr-sheet");
    }
  }
  if (qrSheet) {
    qrSheet.addEventListener("click", function(e) {
      const item = e.target.closest(".cpm-qr-sheet__item");
      if (!item) {
        return;
      }
      const raw = item.getAttribute("data-qe-body") || "";
      const merged = mergeTokens(raw);
      bodyEl.value = bodyEl.value ? bodyEl.value + "\n" + merged : merged;
      if (window.mankaiAdminPortalSheet) {
        window.mankaiAdminPortalSheet.close("cpm-qr-sheet");
      }
      bodyEl.focus();
      bodyEl.dispatchEvent(new Event("input"));
    });
  }
  function removeAttachmentButton(att, label) {
    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "cpm-thread-composer__att-remove";
    btn.setAttribute("aria-label", label);
    btn.textContent = "\xD7";
    btn.addEventListener("click", function() {
      attachments = attachments.filter(function(a) {
        return a.key !== att.key;
      });
      renderAttachments();
    });
    return btn;
  }
  function progressLabel(att) {
    if (att.indeterminate) {
      return window.mankaiMobileThread.i18n.uploading;
    }
    return (att.progress || 0) >= 100 ? window.mankaiMobileThread.i18n.finishing : String(att.progress || 0) + "%";
  }
  function fillUploadingChip(chip, att) {
    const spin = document.createElement("span");
    spin.className = "cpm-thread-composer__att-spinner";
    spin.setAttribute("aria-hidden", "true");
    chip.appendChild(spin);
    const label = document.createElement("span");
    label.className = "cpm-thread-composer__att-label";
    label.textContent = att.filename;
    chip.appendChild(label);
    const pct = document.createElement("span");
    pct.className = "cpm-thread-composer__att-pct";
    pct.textContent = progressLabel(att);
    chip.appendChild(pct);
    const track = document.createElement("span");
    track.className = "cpm-thread-composer__att-bar";
    track.setAttribute("aria-hidden", "true");
    const fill = document.createElement("span");
    fill.className = "cpm-thread-composer__att-fill";
    if (!att.indeterminate) {
      fill.style.width = String(att.progress || 0) + "%";
    }
    track.appendChild(fill);
    chip.appendChild(track);
    if (att.indeterminate) {
      chip.classList.add("is-indeterminate");
    }
    chip.setAttribute("role", "progressbar");
    chip.setAttribute("aria-valuemin", "0");
    chip.setAttribute("aria-valuemax", "100");
    chip.setAttribute(
      "aria-label",
      window.mankaiMobileThread.i18n.uploadingLabel + " " + att.filename
    );
  }
  function fillErrorChip(chip, att) {
    const errIcon = document.createElement("span");
    errIcon.className = "cpm-thread-composer__att-icon cpm-thread-composer__att-icon--error";
    errIcon.setAttribute("aria-hidden", "true");
    errIcon.textContent = "!";
    chip.appendChild(errIcon);
    const errLabel = document.createElement("span");
    errLabel.className = "cpm-thread-composer__att-label";
    errLabel.textContent = att.filename;
    chip.appendChild(errLabel);
    chip.appendChild(
      removeAttachmentButton(
        att,
        window.mankaiMobileThread.i18n.removeFailedAttachment
      )
    );
  }
  function fillReadyChip(chip, att) {
    const icon = document.createElement("span");
    icon.className = "cpm-thread-composer__att-icon";
    icon.setAttribute("aria-hidden", "true");
    icon.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.44 11.05l-9.19 9.19a6 6 0 01-8.49-8.49l9.19-9.19a4 4 0 015.66 5.66l-9.2 9.19a2 2 0 01-2.83-2.83l8.49-8.48"/></svg>';
    chip.appendChild(icon);
    const name = document.createElement("span");
    name.className = "cpm-thread-composer__att-label";
    name.textContent = att.filename;
    chip.appendChild(name);
    chip.appendChild(
      removeAttachmentButton(
        att,
        window.mankaiMobileThread.i18n.removeAttachment
      )
    );
  }
  function renderAttachments() {
    if (!attBox) {
      return;
    }
    attBox.innerHTML = "";
    attachments.forEach(function(att) {
      if (!att) {
        return;
      }
      const chip = document.createElement("div");
      chip.className = "cpm-thread-composer__att-chip cpm-thread-composer__att-chip--" + (att.state || "ready");
      chip.setAttribute("data-att-key", att.key || "");
      if (att.state === "uploading") {
        fillUploadingChip(chip, att);
      } else if (att.state === "error") {
        fillErrorChip(chip, att);
      } else {
        fillReadyChip(chip, att);
      }
      attBox.appendChild(chip);
    });
    syncComposerAttachmentState();
  }
  if (sendBtn) {
    sendBtn.addEventListener("click", function() {
      const body = bodyEl ? bodyEl.value.trim() : "";
      const readyCount = attachmentReadyCount();
      if (!body && !readyCount) {
        bodyEl.focus();
        return;
      }
      if (attachmentUploadingCount() > 0) {
        if (errEl) {
          errEl.textContent = window.mankaiMobileThread.i18n.waitForUploads;
          errEl.hidden = false;
        }
        return;
      }
      if (errEl) {
        errEl.hidden = true;
        errEl.textContent = "";
      }
      if (mankaiMobileThreadOfflineStop(errEl, sendBtn)) {
        return;
      }
      sendBtn.disabled = true;
      const pollCfg = window.mankaiConversationPoll || {};
      const rootUrl = String(
        pollCfg.restRoot || restRoot || ""
      ).replace(/\/?$/, "/");
      const nonce = String(pollCfg.nonce || restNonce || "");
      const csrf = String(pollCfg.csrf || csrfToken || "");
      const payload = {
        body_text: bodyEl.value,
        kind: isNote ? "note" : "message",
        csrf,
        client_msg_uuid: mankaiMobileThreadClientUuid(
          mankaiMobileThreadSendSignature(
            bodyEl.value,
            attachments,
            isNote
          )
        )
      };
      if (readyCount) {
        payload.attachments = attachments.filter(function(a) {
          return a.state === "ready" && a.id;
        }).map(function(a) {
          return a.id;
        }).join(",");
      }
      const headers = {
        "Content-Type": "application/json",
        Accept: "application/json"
      };
      if (nonce) {
        headers["X-WP-Nonce"] = nonce;
      }
      if (csrf) {
        headers["X-CP-Conv-CSRF"] = csrf;
      }
      fetch(
        rootUrl + "conversations/" + encodeURIComponent(conversationId) + "/messages",
        {
          method: "POST",
          credentials: "same-origin",
          headers,
          body: JSON.stringify(payload)
        }
      ).then(function(r) {
        return r.json().then(function(data) {
          return { ok: r.ok, data };
        });
      }).then(function(resp) {
        if (resp && resp.ok && resp.data && resp.data.message) {
          mankaiMobileThreadPendingSend = null;
          window.location.reload();
          return;
        }
        const msg = resp && resp.data && (resp.data.message || resp.data.error) || window.mankaiMobileThread.i18n.sendFailed;
        if (errEl) {
          errEl.textContent = typeof msg === "string" ? msg : window.mankaiMobileThread.i18n.sendFailed;
          errEl.hidden = false;
        }
        sendBtn.disabled = false;
      }).catch(function(err) {
        mankaiMobileThreadSendCaught(err, errEl, sendBtn);
      });
    });
  }
  if (loadMoreBtn) {
    loadMoreBtn.addEventListener("click", function() {
      mankaiMobileThreadLoadOlder(
        loadMoreBtn,
        msgEl,
        conversationId,
        ajaxUrl,
        replyNonce
      );
    });
  }
  if (bodyEl) {
    bodyEl.addEventListener("input", function() {
      this.style.height = "auto";
      this.style.height = this.scrollHeight + "px";
    });
  }
  if (msgEl && !msgEl.mankaiMobilePinGuard) {
    msgEl.mankaiMobilePinGuard = true;
    let atNewest = true;
    msgEl.addEventListener("scroll", function() {
      atNewest = msgEl.scrollHeight - msgEl.scrollTop - msgEl.clientHeight < 48;
    });
    if ("ResizeObserver" in window) {
      new ResizeObserver(function() {
        if (atNewest) {
          msgEl.scrollTop = msgEl.scrollHeight;
        }
      }).observe(msgEl);
    }
  }
  if (msgEl) {
    window.requestAnimationFrame(function() {
      msgEl.scrollTop = msgEl.scrollHeight;
    });
  }
})();
