((Drupal, once) => {
  Drupal.behaviors.indartHeader = {
    attach(context) {
      once("indart-header", ".indart-header", context).forEach((header) => {
        const toggle = header.querySelector(".indart-header__toggle");
        const drawer = header.querySelector(".indart-header__drawer");
        const close = header.querySelector(".indart-header__drawer-close");
        const backdrop = header.querySelector(".indart-header__backdrop");
        if (!toggle) {
          return;
        }
        const setOpen = (isOpenRequested) => {
          if (typeof isOpenRequested === "boolean") {
            header.classList.toggle("is-open", isOpenRequested);
          }
          const isOpen = header.classList.contains("is-open");
          toggle.setAttribute("aria-expanded", isOpen ? "true" : "false");
          if (drawer) {
            drawer.setAttribute("aria-hidden", isOpen ? "false" : "true");
            if (isOpen) {
              drawer.removeAttribute("inert");
            } else {
              drawer.setAttribute("inert", "");
            }
          }
          if (backdrop) {
            backdrop.hidden = !isOpen;
          }
        };

        toggle.addEventListener("click", () => setOpen(!header.classList.contains("is-open")));
        close?.addEventListener("click", () => setOpen(false));
        backdrop?.addEventListener("click", () => setOpen(false));
        document.addEventListener("keydown", (event) => {
          if (event.key === "Escape") {
            setOpen(false);
          }
        });
      });
    }
  };
})(Drupal, once);
