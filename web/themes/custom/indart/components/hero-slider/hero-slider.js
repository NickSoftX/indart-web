(function (Drupal, once) {
  "use strict";

  Drupal.behaviors.indartHeroSlider = {
    attach(context) {
      once("indart-hero-video", "[data-component='hero-video']", context);
    },
  };
})(Drupal, once);
