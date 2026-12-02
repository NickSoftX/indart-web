((Drupal, once) => {
  Drupal.behaviors.indartHeader = {
    attach(context) {
      once("indart-header", "body", context).forEach(() => {
        const drawer = document.getElementById("drawer");
        const burger = document.getElementById("burger");
        if (!drawer || !burger) {
          return;
        }

        const setOpen = (open) => {
          drawer.classList.toggle("is-open", open);
          burger.setAttribute("aria-expanded", open ? "true" : "false");
          document.body.classList.toggle("is-locked", open);
          const label = open ? burger.dataset.labelClose : burger.dataset.labelOpen;
          if (label) {
            burger.setAttribute("aria-label", label);
          }
        };

        burger.addEventListener("click", () => {
          setOpen(burger.getAttribute("aria-expanded") !== "true");
        });

        document.addEventListener("keydown", (event) => {
          if (event.key === "Escape" && drawer.classList.contains("is-open")) {
            setOpen(false);
            burger.focus({ preventScroll: true });
          }
        });

        setOpen(false);
      });
    },
  };
})(Drupal, once);
