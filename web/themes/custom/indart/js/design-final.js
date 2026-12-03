((Drupal, once) => {
  Drupal.behaviors.indartDesignFinal = {
    attach(context) {
      once("indart-film", "[data-film]", context).forEach((box) => {
        const video = box.querySelector("video");
        const button = box.querySelector(".ds-film__toggle");
        if (!video || !button) {
          return;
        }
        const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        let userPaused = reduce;
        let armed = false;
        const sourceForViewport = () => {
          const width = window.innerWidth * Math.min(window.devicePixelRatio || 1, 2);
          const tier = width <= 900 ? "mobile" : (width <= 1600 ? "laptop" : "desktop");
          const mp4 = video.dataset[tier] || "";
          const webm = video.dataset[`${tier}Webm`] || "";
          const av1 = webm !== "" && video.canPlayType('video/webm; codecs="av01.0.08M.08"') !== "";
          return av1 ? webm : (mp4 || webm);
        };
        const arm = () => {
          if (armed) {
            return;
          }
          const src = sourceForViewport();
          if (src === "") {
            return;
          }
          armed = true;
          video.preload = "metadata";
          video.src = src;
        };
        const sync = () => {
          const paused = video.paused;
          button.textContent = paused ? "▶" : "❚❚";
          button.setAttribute("aria-label", paused ? button.dataset.play : button.dataset.pause);
        };
        button.addEventListener("click", () => {
          if (video.paused) {
            userPaused = false;
            arm();
            video.play();
            sync();
          }
          else {
            userPaused = true;
            video.pause();
            sync();
          }
        });
        sync();
        if (!("IntersectionObserver" in window)) {
          if (!reduce) {
            arm();
            video.play().catch(() => {});
          }
          return;
        }
        new IntersectionObserver((entries) => {
          entries.forEach((entry) => {
            if (entry.isIntersecting && !userPaused) {
              arm();
              video.play().catch(() => {});
            }
            else if (!entry.isIntersecting) {
              video.pause();
            }
          });
        }, { threshold: 0.25 }).observe(box);
      });

    },
  };
})(Drupal, once);
