((Drupal, once) => {
  Drupal.behaviors.indartHeader = {
    attach(context) {
      once("indart-header", ".indart-header", context).forEach((header) => {
        const toggle = header.querySelector(".indart-header__toggle");
        if (!toggle) {
          return;
        }
        toggle.addEventListener("click", () => {
          const open = header.classList.toggle("is-open");
          toggle.setAttribute("aria-expanded", open ? "true" : "false");
        });
      });
    }
  };
})(Drupal, once);
