((Drupal, once) => {
  const hydrateMap = (wrapper) => {
    const button = wrapper.querySelector("[data-map-load]");
    const iframe = wrapper.querySelector("iframe[data-map-src]");
    if (!(button instanceof HTMLButtonElement) || !(iframe instanceof HTMLIFrameElement)) {
      return;
    }
    button.addEventListener("click", () => {
      if (!iframe.getAttribute("src")) {
        iframe.setAttribute("src", iframe.dataset.mapSrc || "");
      }
      button.hidden = true;
      iframe.focus();
    });
  };

  Drupal.behaviors.indartContactMaps = {
    attach(context) {
      once("indart-contact-map-facade", "[data-store-map]", context).forEach((wrapper) => {
        hydrateMap(wrapper);
      });
    },
  };
})(Drupal, once);
