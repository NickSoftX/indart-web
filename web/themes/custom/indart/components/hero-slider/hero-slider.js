(function (Drupal, once) {
  "use strict";

  function shouldDisableVideo() {
    const reduced = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    const saveData = Boolean(navigator.connection && navigator.connection.saveData);
    return reduced || saveData;
  }

  function pickSource(video) {
    const desktop = video.dataset.srcDesktop || "";
    const tablet = video.dataset.srcTablet || "";
    const mobile = video.dataset.srcMobile || "";
    const viewport = window.innerWidth || document.documentElement.clientWidth || 0;
    if (viewport >= 1201 && desktop) {
      return desktop;
    }
    if (viewport >= 751 && tablet) {
      return tablet;
    }
    return mobile || tablet || desktop;
  }

  function armAutoplay(video) {
    video.muted = true;
    video.defaultMuted = true;
    video.volume = 0;
    video.autoplay = true;
    video.loop = true;
    video.playsInline = true;
    video.setAttribute("muted", "");
    video.setAttribute("autoplay", "");
    video.setAttribute("playsinline", "");
    video.setAttribute("webkit-playsinline", "");
  }

  function tryPlay(video) {
    const run = () => {
      if (!video.paused) {
        return;
      }
      video.play().catch(() => {});
    };
    run();
    video.addEventListener("loadeddata", run, { once: true });
    video.addEventListener("canplay", run, { once: true });
  }

  function applyVideoSource(video) {
    const selected = pickSource(video);
    if (!selected) {
      return;
    }
    armAutoplay(video);
    if (video.dataset.activeSrc !== selected) {
      video.pause();
      video.src = selected;
      video.dataset.activeSrc = selected;
      video.load();
    }
    tryPlay(video);
  }

  function attachViewportPause(root, video) {
    if (!("IntersectionObserver" in window)) {
      return;
    }
    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          video.play().catch(() => {});
        }
        else {
          video.pause();
        }
      });
    }, {
      threshold: 0.2,
    });
    observer.observe(root);
  }

  function initHero(root) {
    const video = root.querySelector("video");
    if (!video) {
      return;
    }

    if (shouldDisableVideo()) {
      root.classList.add("hero--poster-only");
      video.removeAttribute("src");
      video.pause();
      return;
    }

    const refreshSource = () => applyVideoSource(video);
    refreshSource();
    attachViewportPause(root, video);
    document.addEventListener("touchstart", refreshSource, { passive: true, once: true });
    document.addEventListener("visibilitychange", () => {
      if (!document.hidden) {
        tryPlay(video);
      }
    });

    let resizeToken = 0;
    window.addEventListener("resize", () => {
      window.clearTimeout(resizeToken);
      resizeToken = window.setTimeout(refreshSource, 120);
    }, { passive: true });
  }

  Drupal.behaviors.indartHeroSlider = {
    attach(context) {
      once("indart-hero-video", "[data-component='hero-video']", context).forEach((root) => {
        initHero(root);
      });
    },
  };
})(Drupal, once);
