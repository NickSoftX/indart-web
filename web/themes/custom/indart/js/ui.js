((Drupal, once) => {
  Drupal.behaviors.indartUi = {
    attach(context) {
      once("indart-reveal", ".ds-reveal", context).forEach((el) => {
        if (!("IntersectionObserver" in window)) {
          el.classList.add("is-in");
          return;
        }
        const io = new IntersectionObserver((entries, observer) => {
          entries.forEach((entry) => {
            if (!entry.isIntersecting) {
              return;
            }
            entry.target.classList.add("is-in");
            observer.unobserve(entry.target);
          });
        }, { rootMargin: "0px 0px -8% 0px" });
        io.observe(el);
      });

      once("indart-check-face", ".ds-check", context).forEach((row) => {
        const face = row.querySelector(".ds-check__face");
        const real = row.querySelector("input[type='checkbox'][name]");
        if (!face || !real) {
          return;
        }
        face.addEventListener("change", () => {
          real.checked = face.checked;
        });
        real.addEventListener("change", () => {
          face.checked = real.checked;
        });
      });

      once("indart-interacted", "form[data-lead-form]", context).forEach((form) => {
        const field = form.querySelector("[data-indart-interacted]");
        if (!field) {
          return;
        }
        const mark = () => {
          field.value = "1";
        };
        form.addEventListener("focusin", mark, { once: true });
        form.addEventListener("pointerdown", mark, { once: true });
      });

      once("indart-msg-float", ".ds-msg-float", context).forEach((root) => {
        const btn = root.querySelector(".ds-msg-float__btn");
        if (!btn) {
          return;
        }
        btn.addEventListener("click", () => {
          const open = root.classList.toggle("is-open");
          btn.setAttribute("aria-expanded", open ? "true" : "false");
        });
      });

      once("indart-product-readonly-label", "[data-product-page]", context).forEach((root) => {
        const title = (root.querySelector(".ds-buy h1")?.textContent || "").trim();
        if (title === "") {
          return;
        }
        if ((document.documentElement.lang || "").toLowerCase().startsWith("ru")) {
          const offerTitle = document.querySelector('[data-ds="offer-form"] .ds-t-h2');
          if (offerTitle && offerTitle.firstChild && offerTitle.firstChild.nodeType === Node.TEXT_NODE) {
            offerTitle.firstChild.textContent = `${title} —`;
          }
        }
      });
    },
  };
})(Drupal, once);
