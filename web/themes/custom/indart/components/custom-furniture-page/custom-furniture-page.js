((Drupal, once) => {
  const prefersReducedMotion = () => window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  const bindAccordionButton = (button, item) => {
    if (!button || !item) {
      return;
    }
    button.addEventListener("click", () => {
      const open = button.getAttribute("aria-expanded") !== "true";
      button.setAttribute("aria-expanded", open ? "true" : "false");
      item.classList.toggle("is-open", open);
      if (open) {
        const slider = item.querySelector("[data-slider]");
        if (slider && typeof slider._indartUpdate === "function") {
          slider._indartUpdate();
        }
      }
    });
  };

  const initAccordions = (context) => {
    context.querySelectorAll(".acc__item").forEach((item) => {
      bindAccordionButton(item.querySelector(".acc__btn"), item);
    });
    context.querySelectorAll(".faq-item").forEach((item) => {
      bindAccordionButton(item.querySelector(".faq-q"), item);
    });
  };

  const initSliders = (context) => {
    context.querySelectorAll("[data-slider]").forEach((slider) => {
      const track = slider.querySelector(".slider__track");
      const prev = slider.querySelector(".slider__btn--prev");
      const next = slider.querySelector(".slider__btn--next");
      if (!(track instanceof HTMLElement) || !(prev instanceof HTMLElement) || !(next instanceof HTMLElement)) {
        return;
      }

      const step = () => {
        const first = track.children[0];
        if (!(first instanceof HTMLElement)) {
          return 0;
        }
        const gap = Number.parseFloat(window.getComputedStyle(track).columnGap || "0") || 0;
        return first.getBoundingClientRect().width + gap;
      };

      const update = () => {
        prev.hidden = track.scrollLeft < 4;
        next.hidden = track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
      };

      prev.addEventListener("click", () => {
        track.scrollBy({ left: -step(), behavior: prefersReducedMotion() ? "auto" : "smooth" });
      });
      next.addEventListener("click", () => {
        track.scrollBy({ left: step(), behavior: prefersReducedMotion() ? "auto" : "smooth" });
      });
      slider._indartUpdate = update;
      track.addEventListener("scroll", update, { passive: true });
      window.addEventListener("resize", update, { passive: true });
      update();
    });
  };

  const initShowMore = (context) => {
    context.querySelectorAll("[data-more]").forEach((button) => {
      button.addEventListener("click", () => {
        const grid = button.previousElementSibling;
        if (!(grid instanceof HTMLElement)) {
          return;
        }
        grid.classList.add("is-expanded");
        const target = grid.children[9];
        if (target instanceof HTMLElement) {
          target.focus();
        }
      });
    });
  };

  const initTabs = (context) => {
    context.querySelectorAll("[data-tabs]").forEach((box) => {
      const tabs = Array.from(box.querySelectorAll("[role='tab']"));
      if (tabs.length === 0) {
        return;
      }
      const select = (tab, focus = false) => {
        tabs.forEach((item) => {
          const active = item === tab;
          item.setAttribute("aria-selected", active ? "true" : "false");
          item.tabIndex = active ? 0 : -1;
          const panelId = item.getAttribute("aria-controls") || "";
          const panel = panelId ? box.querySelector(`#${CSS.escape(panelId)}`) : null;
          if (panel) {
            panel.hidden = !active;
          }
        });
        if (focus) {
          tab.focus();
        }
        tab.scrollIntoView({ block: "nearest", inline: "nearest" });
      };

      tabs.forEach((tab, index) => {
        tab.addEventListener("click", () => select(tab));
        tab.addEventListener("keydown", (event) => {
          const key = event.key;
          const targetIndex = key === "ArrowRight"
            ? (index + 1) % tabs.length
            : key === "ArrowLeft"
              ? (index - 1 + tabs.length) % tabs.length
              : key === "Home"
                ? 0
                : key === "End"
                  ? tabs.length - 1
                  : -1;
          if (targetIndex === -1) {
            return;
          }
          event.preventDefault();
          select(tabs[targetIndex], true);
        });
      });
    });
  };

  const initUploadFilename = (context) => {
    context.querySelectorAll(".upload input[type='file']").forEach((input) => {
      input.addEventListener("change", () => {
        const row = input.closest(".form-item, .row");
        const name = row ? row.querySelector(".upload__name") : null;
        if (!name) {
          return;
        }
        name.textContent = input.files && input.files.length ? input.files[0].name : "";
      });
    });
  };

  const initLightbox = (context) => {
    const lightbox = context.querySelector("#cfLightbox");
    const image = context.querySelector("#cfLightboxImg");
    const counter = context.querySelector("#cfLightboxCounter");
    const prev = context.querySelector(".lb__prev");
    const next = context.querySelector(".lb__next");
    const close = context.querySelector(".lb__close");
    if (!(lightbox instanceof HTMLElement) || !(image instanceof HTMLImageElement)) {
      return;
    }

    let group = [];
    let index = 0;
    let opener = null;
    let touchStart = null;

    const show = (target) => {
      if (!group.length) {
        return;
      }
      index = (target + group.length) % group.length;
      const slide = group[index];
      const img = slide.querySelector("img");
      if (!(img instanceof HTMLImageElement)) {
        return;
      }
      image.src = img.currentSrc || img.src;
      image.alt = img.alt || "";
      if (counter) {
        counter.textContent = `${index + 1} / ${group.length}`;
      }
    };

    const open = (trigger) => {
      const key = trigger.getAttribute("data-lb") || trigger.getAttribute("data-lightbox-group") || "";
      if (key === "") {
        return;
      }
      group = Array.from(context.querySelectorAll(`[data-lb="${CSS.escape(key)}"], [data-lightbox-group="${CSS.escape(key)}"]`))
        .filter((item) => item instanceof HTMLElement);
      index = Math.max(group.indexOf(trigger), 0);
      opener = trigger;
      show(index);
      lightbox.hidden = false;
      lightbox.classList.add("is-open");
      window.requestAnimationFrame(() => lightbox.classList.add("is-visible"));
      document.documentElement.style.overflow = "hidden";
      if (close instanceof HTMLElement) {
        close.focus();
      }
    };

    const closeLightbox = () => {
      lightbox.classList.remove("is-visible", "is-open");
      lightbox.hidden = true;
      image.removeAttribute("src");
      document.documentElement.style.overflow = "";
      if (opener instanceof HTMLElement) {
        opener.focus();
      }
    };

    context.addEventListener("click", (event) => {
      const trigger = event.target instanceof HTMLElement ? event.target.closest("[data-lb], [data-lightbox-group]") : null;
      if (!trigger || trigger.closest("#cfLightbox")) {
        return;
      }
      event.preventDefault();
      open(trigger);
    });

    if (prev instanceof HTMLElement) {
      prev.addEventListener("click", () => show(index - 1));
    }
    if (next instanceof HTMLElement) {
      next.addEventListener("click", () => show(index + 1));
    }
    if (close instanceof HTMLElement) {
      close.addEventListener("click", closeLightbox);
    }
    lightbox.addEventListener("click", (event) => {
      if (event.target === lightbox) {
        closeLightbox();
      }
    });
    document.addEventListener("keydown", (event) => {
      if (lightbox.hidden) {
        return;
      }
      if (event.key === "Escape") {
        closeLightbox();
      } else if (event.key === "ArrowLeft") {
        show(index - 1);
      } else if (event.key === "ArrowRight") {
        show(index + 1);
      } else if (event.key === "Tab") {
        const focusables = Array.from(lightbox.querySelectorAll("button"));
        const current = document.activeElement;
        const position = focusables.indexOf(current);
        if (position === -1) {
          return;
        }
        event.preventDefault();
        const nextIndex = (position + (event.shiftKey ? -1 : 1) + focusables.length) % focusables.length;
        focusables[nextIndex].focus();
      }
    });
    lightbox.addEventListener("touchstart", (event) => {
      touchStart = event.changedTouches[0] ? event.changedTouches[0].clientX : null;
    }, { passive: true });
    lightbox.addEventListener("touchend", (event) => {
      if (touchStart === null) {
        return;
      }
      const end = event.changedTouches[0] ? event.changedTouches[0].clientX : touchStart;
      const delta = end - touchStart;
      touchStart = null;
      if (Math.abs(delta) > 40) {
        show(index + (delta < 0 ? 1 : -1));
      }
    }, { passive: true });
  };

  Drupal.behaviors.indartCustomFurniturePage = {
    attach(context) {
      once("indart-cf-acc", ".custom-furniture-page", context).forEach((root) => {
        initAccordions(root);
        initSliders(root);
        initShowMore(root);
        initTabs(root);
        initUploadFilename(root);
        initLightbox(root);
      });
    },
  };
})(Drupal, once);
