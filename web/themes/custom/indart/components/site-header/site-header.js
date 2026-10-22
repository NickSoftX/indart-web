((Drupal, once) => {
  Drupal.behaviors.indartHeader = {
    attach(context) {
      once("indart-header", "body", context).forEach(() => {
        const drawer = document.getElementById("drawer");
        const backdrop = document.getElementById("drawerBackdrop");
        const burger = document.getElementById("burger");
        const closeButton = document.getElementById("drawerClose");
        const header = document.getElementById("siteHeader");
        const lang = document.getElementById("lang");
        const langButton = document.getElementById("langBtn");
        const langCurrent = document.getElementById("langCurrent");

        if (!drawer || !backdrop || !burger || !closeButton || !header) {
          return;
        }

        const setOpen = (open) => {
          drawer.classList.toggle("is-open", open);
          backdrop.classList.toggle("is-open", open);
          drawer.setAttribute("aria-hidden", open ? "false" : "true");
          burger.setAttribute("aria-expanded", open ? "true" : "false");
          if (open) {
            drawer.removeAttribute("inert");
            closeButton.focus();
          } else {
            drawer.setAttribute("inert", "");
            burger.focus();
          }
        };

        const setLang = (open) => {
          if (!lang || !langButton) {
            return;
          }
          lang.classList.toggle("is-open", open);
          langButton.setAttribute("aria-expanded", open ? "true" : "false");
        };

        burger.addEventListener("click", () => setOpen(true));
        closeButton.addEventListener("click", () => setOpen(false));
        backdrop.addEventListener("click", () => setOpen(false));

        drawer.querySelectorAll(".drawer__toggle").forEach((button) => {
          button.addEventListener("click", () => {
            const item = button.closest("li");
            if (!item) {
              return;
            }
            const open = !item.classList.contains("is-open");
            item.classList.toggle("is-open", open);
            button.setAttribute("aria-expanded", open ? "true" : "false");
          });
        });

        if (lang && langButton && langCurrent) {
          langButton.addEventListener("click", (event) => {
            event.stopPropagation();
            setLang(true);
          });
          langCurrent.addEventListener("click", (event) => {
            event.stopPropagation();
            setLang(false);
          });
          document.addEventListener("click", (event) => {
            if (!lang.contains(event.target)) {
              setLang(false);
            }
          });
        }

        document.addEventListener("keydown", (event) => {
          if (event.key !== "Escape") {
            return;
          }
          if (drawer.classList.contains("is-open")) {
            setOpen(false);
          }
          setLang(false);
        });

        let lastY = window.scrollY;
        window.addEventListener("scroll", () => {
          const y = window.scrollY;
          header.classList.toggle("is-hidden", y > 75 && y > lastY);
          lastY = y;
        }, { passive: true });

        setOpen(false);
      });
    },
  };
})(Drupal, once);
