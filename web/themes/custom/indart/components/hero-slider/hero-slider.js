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

  function applyVideoSource(video) {
    const selected = pickSource(video);
    if (!selected || video.dataset.activeSrc === selected) {
      return;
    }
    video.pause();
    video.src = selected;
    video.dataset.activeSrc = selected;
    video.load();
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
