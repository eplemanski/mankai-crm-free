(function() {
  "use strict";
  if (window.mankaiGalleryVideoBooted) {
    return;
  }
  window.mankaiGalleryVideoBooted = true;
  const T = window.mankaiGalleryVideo && window.mankaiGalleryVideo.i18n || {};
  const PLAY = '<svg viewBox="0 0 24 24" width="30" height="30" aria-hidden="true" focusable="false"><path d="M8 5.14v13.72a1 1 0 0 0 1.52.85l10.92-6.86a1 1 0 0 0 0-1.7L9.52 4.29A1 1 0 0 0 8 5.14z" fill="currentColor"/></svg>';
  const DOWNLOAD = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5"/><path d="M12 15V3"/></svg>';
  let ui = null;
  let current = null;
  let wantPlay = false;
  function build() {
    if (ui) {
      return ui;
    }
    const frame = document.getElementById("cp-gv-photo");
    if (!frame) {
      return null;
    }
    const wrap = document.createElement("div");
    wrap.className = "cp-gv-video";
    wrap.hidden = true;
    wrap.innerHTML = '<video class="cp-gv-video__el" controls controlslist="nodownload" disablepictureinpicture playsinline preload="metadata"></video><button type="button" class="cp-gv-video__play">' + PLAY + '</button><div class="cp-gv-video__fail" role="alert" hidden><p class="cp-gv-video__fail-title"></p><p class="cp-gv-video__fail-text"></p><a class="cp-gv-video__dl" href="#" download>' + DOWNLOAD + "<span></span></a></div>";
    frame.appendChild(wrap);
    ui = {
      wrap,
      video: wrap.querySelector("video"),
      play: wrap.querySelector(".cp-gv-video__play"),
      fail: wrap.querySelector(".cp-gv-video__fail"),
      failTitle: wrap.querySelector(".cp-gv-video__fail-title"),
      failText: wrap.querySelector(".cp-gv-video__fail-text"),
      dl: wrap.querySelector(".cp-gv-video__dl")
    };
    ui.play.setAttribute("aria-label", T.play || "Play video");
    ui.dl.querySelector("span").textContent = T.download || "";
    ui.play.addEventListener("click", start);
    ui.video.addEventListener("play", () => {
      ui.play.hidden = true;
    });
    ui.video.addEventListener("contextmenu", (e) => {
      if (current && !current.dl) {
        e.preventDefault();
      }
    });
    ui.video.addEventListener("error", () => {
      if (current && ui.video.getAttribute("src")) {
        cantPlay();
      }
    });
    ui.video.addEventListener("loadedmetadata", () => {
      if (!current) {
        return;
      }
      if (!ui.video.videoWidth) {
        cantPlay();
        return;
      }
      shape(ui.video.videoWidth, ui.video.videoHeight);
    });
    return ui;
  }
  function shape(w, h) {
    const ratio = w > 0 && h > 0 ? w / h : 16 / 9;
    ui.wrap.style.setProperty(
      "--ar",
      String(Math.round(ratio * 1e4) / 1e4)
    );
  }
  function start() {
    if (!ui || !current) {
      return;
    }
    ui.play.hidden = true;
    const playing = ui.video.play();
    if (playing && playing.catch) {
      playing.catch(() => {
        ui.play.hidden = !ui.video.paused;
      });
    }
  }
  function cantPlay() {
    ui.video.pause();
    ui.video.controls = false;
    ui.play.hidden = true;
    note(
      T.cantPlay || "",
      current.dl ? T.cantPlayDl || "" : T.cantPlayNo || ""
    );
    ui.dl.hidden = !current.dl;
    if (current.dl) {
      ui.dl.href = current.dl;
      ui.dl.setAttribute("download", current.fn || "");
    }
    ui.fail.hidden = false;
  }
  function note(title, text) {
    ui.failTitle.textContent = title;
    ui.failText.textContent = text;
    ui.failText.hidden = !text;
    ui.fail.hidden = false;
  }
  function saving(canSave) {
    if (canSave) {
      ui.video.removeAttribute("controlslist");
      ui.video.disablePictureInPicture = false;
    } else {
      ui.video.setAttribute("controlslist", "nodownload");
      ui.video.disablePictureInPicture = true;
    }
  }
  function stop() {
    current = null;
    if (!ui) {
      return;
    }
    ui.video.pause();
    ui.video.removeAttribute("src");
    ui.video.removeAttribute("poster");
    ui.video.load();
    ui.wrap.hidden = true;
  }
  const media = {
    /**
     * Show an item: true when it is a video and the player took it.
     *
     * @param {Object} img Viewer item.
     * @return {boolean} Whether this shows it.
     */
    show(img) {
      const play = wantPlay;
      wantPlay = false;
      if (!img || "video" !== img.kind || !build()) {
        stop();
        return false;
      }
      if (current === img) {
        return true;
      }
      stop();
      current = img;
      ui.fail.hidden = true;
      saving(!!img.dl);
      shape(img.w, img.h);
      ui.video.poster = img.view || img.thumb || "";
      ui.wrap.hidden = false;
      ui.wrap.classList.toggle(
        "is-locked",
        !img.stream && !!img.locked
      );
      if (!img.stream) {
        ui.video.controls = false;
        ui.play.hidden = true;
        ui.dl.hidden = true;
        if (img.locked) {
          note(T.locked || "", T.lockedText || "");
        } else {
          note(T.closed || "", "");
        }
        return true;
      }
      ui.video.controls = true;
      ui.play.hidden = false;
      ui.video.src = img.stream;
      if (play) {
        start();
      }
      return true;
    },
    /**
     * The viewer closed.
     */
    hide() {
      wantPlay = false;
      stop();
    }
  };
  document.addEventListener(
    "click",
    (e) => {
      const target = e.target;
      if (target && target.closest && target.closest(
        ".cp-ug-item--video [data-open], .cp-gv__thumb.is-video"
      ) && !target.closest("a[download]")) {
        wantPlay = true;
      }
    },
    true
  );
  document.addEventListener("keydown", (e) => {
    const target = e.target;
    if (("Enter" === e.key || " " === e.key) && target && target.matches && target.matches(".cp-ug-item--video [data-open]")) {
      e.preventDefault();
      target.click();
    }
  });
  if (window.mankaiGallery) {
    window.mankaiGallery.media = media;
  }
})();
