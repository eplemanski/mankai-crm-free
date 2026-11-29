(function() {
  if (window.mankaiCalBlockedDeleteReady) {
    return;
  }
  window.mankaiCalBlockedDeleteReady = true;
  function toast(variant, title, message) {
    if (window.mankaiPortalToast && window.mankaiPortalToast.show) {
      window.mankaiPortalToast.show({ variant, title, message });
    }
  }
  function send(id, cfg) {
    const body = new window.FormData();
    body.append("action", "mankai_cal_delete_blocked");
    body.append("nonce", cfg.NONCE);
    body.append("id", id);
    if (cfg.UNDO) {
      body.append("undo", "1");
    }
    window.fetch(cfg.AJAX, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then(function(response) {
      return response.json();
    }).then(function(resp) {
      if (!resp || !resp.success) {
        toast(
          "error",
          cfg.STR_TOAST_ERROR,
          cfg.STR_BLOCKED_REMOVE_FAILED
        );
        return;
      }
      window.mankaiCalAfterBlockedDelete();
      if (resp.data && resp.data.undo && window.mankaiUndo) {
        window.mankaiUndo.offer(resp.data.undo);
      } else {
        toast(
          "destructive",
          cfg.STR_TOAST_REMOVED,
          cfg.STR_BLOCKED_REMOVED
        );
      }
    }).catch(function() {
      toast(
        "error",
        cfg.STR_TOAST_ERROR,
        cfg.STR_BLOCKED_REMOVE_FAILED
      );
    });
  }
  window.mankaiCalDeleteBlocked = function(id) {
    const cfg = window.mankaiCalPage || {};
    if (cfg.UNDO) {
      send(id, cfg);
      return;
    }
    if (window.mankaiPortalDialog && window.mankaiPortalDialog.confirm) {
      window.mankaiPortalDialog.confirm({
        message: cfg.STR_BLOCKED_REMOVE_CONFIRM,
        confirmLabel: cfg.STR_REMOVE,
        cancelLabel: cfg.STR_DIALOG_CANCEL,
        danger: true
      }).then(function(ok) {
        if (ok) {
          send(id, cfg);
        }
      });
    }
  };
})();
