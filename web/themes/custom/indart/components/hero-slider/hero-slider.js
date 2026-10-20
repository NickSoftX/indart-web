(function (Drupal, once) {
  "use strict";

  Drupal.behaviors.indartHeroSlider = {
    attach(context) {
      once("indart-hero-slider", "[data-component='hero-slider']", context).forEach((slider) => {
        const slides = Array.from(slider.querySelectorAll("[data-slide-index]"));
        const dots = Array.from(slider.querySelectorAll("[data-slide-to]"));
        if (slides.length <= 1) {
          return;
        }

        const autoplay = Number.parseInt(slider.getAttribute("data-autoplay-ms") || "5000", 10);
        let index = 0;
        let timer = null;

        const setActive = (nextIndex) => {
          index = (nextIndex + slides.length) % slides.length;
          slides.forEach((slide, i) => slide.classList.toggle("is-active", i === index));
          dots.forEach((dot, i) => dot.classList.toggle("is-active", i === index));
        };

        const stop = () => {
          if (timer) {
            clearInterval(timer);
            timer = null;
          }
        };

        const start = () => {
          stop();
          if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
            return;
          }
          timer = setInterval(() => setActive(index + 1), autoplay);
        };

        dots.forEach((dot) => {
          dot.addEventListener("click", () => {
            const target = Number.parseInt(dot.getAttribute("data-slide-to") || "0", 10);
            setActive(target);
            start();
          });
        });

        slider.addEventListener("mouseenter", stop);
        slider.addEventListener("mouseleave", start);
        setActive(0);
        start();
      });
    },
  };
})(Drupal, once);
