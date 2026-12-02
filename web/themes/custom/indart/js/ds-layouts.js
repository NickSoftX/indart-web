/**
 * @file
 * Swap the configuration image when an accordion panel opens.
 */
(function (Drupal, once) {
  "use strict";

  Drupal.behaviors.indartLayouts = {
    attach(context) {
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
