((Drupal, once) => {
  Drupal.behaviors.indartDesignFinal = {
    attach(context) {
      once("indart-film", "[data-film]", context).forEach((box) => {
        const video = box.querySelector("video");
        const button = box.querySelector(".ds-film__toggle");
        if (!video || !button) {
          return;
        }
        const width = window.innerWidth * Math.min(window.devicePixelRatio || 1, 2);
        video.src = width <= 900 ? video.dataset.mobile : (width <= 1600 ? video.dataset.laptop : video.dataset.desktop);
        const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        let userPaused = reduce;
        const sync = () => {
          const paused = video.paused;
          button.textContent = paused ? "▶" : "❚❚";
          button.setAttribute("aria-label", paused ? button.dataset.play : button.dataset.pause);
        };
        button.addEventListener("click", () => {
          if (video.paused) {
            userPaused = false;
            video.play();
          }
          else {
            userPaused = true;
            video.pause();
          }
        });
        video.addEventListener("play", sync);
        video.addEventListener("pause", sync);
        sync();
        if (!("IntersectionObserver" in window)) {
          return;
        }
        new IntersectionObserver((entries) => {
          entries.forEach((entry) => {
            if (entry.isIntersecting && !userPaused) {
              video.play().catch(() => {});
            }
            else if (!entry.isIntersecting) {
              video.pause();
            }
          });
        }, { threshold: 0.25 }).observe(box);
      });

      once("indart-layouts", "[data-layouts]", context).forEach((box) => {
        const panels = box.querySelectorAll("[data-layout-panel]");
        box.querySelectorAll("details").forEach((detail) => {
          detail.addEventListener("toggle", () => {
            if (!detail.open) {
              return;
            }
            box.querySelectorAll("details").forEach((other) => {
              if (other !== detail) {
                other.open = false;
              }
            });
            const id = detail.dataset.layout;
            panels.forEach((panel) => {
              panel.hidden = panel.dataset.layoutPanel !== id;
            });
          });
        });
      });
    },
  };
})(Drupal, once);
