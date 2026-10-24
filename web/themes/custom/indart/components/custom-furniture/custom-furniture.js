((Drupal, once) => {
  const prefersReducedMotion = () => window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  const bindAccordionButton = (button, item) => {
    if (!(button instanceof HTMLElement) || !(item instanceof HTMLElement)) {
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

  const initAccordionRoot = (root) => {
    root.querySelectorAll(".acc__item").forEach((item) => {
      bindAccordionButton(item.querySelector(".acc__btn"), item);
    });
    root.querySelectorAll(".faq-item").forEach((item) => {
      bindAccordionButton(item.querySelector(".faq-q"), item);
    });
  };

  const initSlider = (slider) => {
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
  };

  const initShowMoreButton = (button) => {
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
  };

  const initTabs = (box) => {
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
  };

  const initUploadInput = (input) => {
    input.addEventListener("change", () => {
      const row = input.closest(".form-item, .row");
      const name = row ? row.querySelector(".upload__name, .lf__file span") : null;
      const uploadButton = row ? row.querySelector("input[type='submit'][id$='-upload-button']") : null;
      if (name) {
        name.textContent = input.files && input.files.length ? input.files[0].name : "";
        const fileBadge = row.querySelector(".lf__file");
        if (fileBadge instanceof HTMLElement) {
          fileBadge.classList.toggle("is-on", Boolean(input.files && input.files.length));
        }
      }
      if (uploadButton instanceof HTMLInputElement) {
        uploadButton.click();
      }
    });
  };

  const initUploadClear = (button) => {
    const clear = () => {
      const fileBadge = button.closest(".lf__file");
      const row = button.closest(".form-item, .row");
      const input = row ? row.querySelector("input[type='file']") : null;
      const removeButton = row ? row.querySelector("input[type='submit'][id$='-remove-button']") : null;
      const fidsInput = row ? row.querySelector("input[name$='[fids]']") : null;
      if (input instanceof HTMLInputElement) {
        input.value = "";
      }
      if (fidsInput instanceof HTMLInputElement) {
        fidsInput.value = "";
      }
      if (removeButton instanceof HTMLInputElement) {
        removeButton.click();
      }
      if (fileBadge instanceof HTMLElement) {
        fileBadge.classList.remove("is-on");
        const name = fileBadge.querySelector("span");
        if (name) {
          name.textContent = "";
        }
      }
    };
    button.addEventListener("click", clear);
    button.addEventListener("keydown", (event) => {
      if (event.key === "Enter" || event.key === " ") {
        event.preventDefault();
        clear();
      }
    });
  };

  const initLightbox = () => {
    const lightbox = document.getElementById("cfLightbox");
    const image = document.getElementById("cfLightboxImg");
    const counter = document.getElementById("cfLightboxCounter");
    const prev = lightbox ? lightbox.querySelector(".lb__prev") : null;
    const next = lightbox ? lightbox.querySelector(".lb__next") : null;
    const close = lightbox ? lightbox.querySelector(".lb__close") : null;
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
      group = Array.from(document.querySelectorAll(`[data-lb="${CSS.escape(key)}"], [data-lightbox-group="${CSS.escape(key)}"]`))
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

    document.addEventListener("click", (event) => {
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
      }
      else if (event.key === "ArrowLeft") {
        show(index - 1);
      }
      else if (event.key === "ArrowRight") {
        show(index + 1);
      }
      else if (event.key === "Tab") {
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

  const initConsultDialog = () => {
    const dialog = document.getElementById("cfConsultDialog");
    if (!(dialog instanceof HTMLDialogElement)) {
      return;
    }
    let opener = null;
    const focusableSelector = [
      "a[href]",
      "button:not([disabled])",
      "input:not([disabled])",
      "select:not([disabled])",
      "textarea:not([disabled])",
      "[tabindex]:not([tabindex='-1'])",
    ].join(",");

    const close = () => {
      if (dialog.open) {
        dialog.close();
      }
    };

    const trapFocus = (event) => {
      if (event.key !== "Tab" || !dialog.open) {
        return;
      }
      const focusable = Array.from(dialog.querySelectorAll(focusableSelector)).filter(
        (element) => element instanceof HTMLElement && !element.hasAttribute("hidden")
      );
      if (focusable.length === 0) {
        return;
      }
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      const active = document.activeElement;
      if (event.shiftKey && active === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && active === last) {
        event.preventDefault();
        first.focus();
      }
    };

    document.addEventListener("click", (event) => {
      const trigger = event.target instanceof HTMLElement ? event.target.closest("[data-cf-consult-trigger]") : null;
      if (trigger) {
        if (typeof dialog.showModal === "function") {
          event.preventDefault();
          opener = trigger;
          dialog.showModal();
          const firstInput = dialog.querySelector(".lf input:not([type='hidden']), .lf textarea, .lf select, .lf button.webform-button--submit");
          if (firstInput instanceof HTMLElement) {
            firstInput.focus();
          }
        }
        return;
      }
      const closeButton = event.target instanceof HTMLElement ? event.target.closest("[data-cf-consult-close]") : null;
      if (closeButton) {
        event.preventDefault();
        close();
      }
    });

    dialog.addEventListener("click", (event) => {
      if (event.target === dialog) {
        close();
      }
    });
    dialog.addEventListener("cancel", (event) => {
      event.preventDefault();
      close();
    });
    dialog.addEventListener("close", () => {
      if (opener instanceof HTMLElement) {
        opener.focus();
      }
    });
    document.addEventListener("keydown", trapFocus);
  };

  const wireInlineErrors = (root) => {
    root.querySelectorAll(".form-item").forEach((item, index) => {
      const error = item.querySelector(".form-item--error-message");
      const input = item.querySelector("input, textarea, select");
      if (!(error instanceof HTMLElement) || !(input instanceof HTMLElement)) {
        return;
      }
      const id = error.id || `lf-err-${index + 1}`;
      error.id = id;
      input.setAttribute("aria-describedby", id);
      if (item.classList.contains("js-form-item--error")) {
        input.setAttribute("aria-invalid", "true");
      }
    });
  };

  Drupal.behaviors.indartCfAccordion = {
    attach(context) {
      once("indart-cf-accordion", "[data-cf-accordion], [data-faq-tabs]", context).forEach((root) => {
        initAccordionRoot(root);
      });
    },
  };

  Drupal.behaviors.indartCfSlider = {
    attach(context) {
      once("indart-cf-slider", "[data-slider]", context).forEach((slider) => {
        initSlider(slider);
      });
    },
  };

  Drupal.behaviors.indartCfShowMore = {
    attach(context) {
      once("indart-cf-showmore", "[data-more]", context).forEach((button) => {
        initShowMoreButton(button);
      });
    },
  };

  Drupal.behaviors.indartCfTabs = {
    attach(context) {
      once("indart-faq-tabs", "[data-faq-tabs]", context).forEach((box) => {
        initTabs(box);
      });
    },
  };

  Drupal.behaviors.indartCfUpload = {
    attach(context) {
      once("indart-cf-upload", "[data-cf-lead-form] input[type='file'], .lf input[type='file']", context).forEach((input) => {
        initUploadInput(input);
      });
      once("indart-cf-upload-clear", ".lf__file-clear", context).forEach((button) => {
        initUploadClear(button);
      });
      once("indart-cf-inline-errors", ".lf", context).forEach((form) => {
        wireInlineErrors(form);
      });
      once("indart-cf-success-focus", ".lf .webform-confirmation__message, .lf .messages--status", context).forEach((message) => {
        if (!(message instanceof HTMLElement)) {
          return;
        }
        message.setAttribute("tabindex", "-1");
        message.focus();
      });
    },
  };

  Drupal.behaviors.indartCfLightbox = {
    attach(context) {
      once("indart-cf-lightbox", "[data-cf-lightbox-scope]", context).forEach(() => {
        initLightbox();
      });
    },
  };

  Drupal.behaviors.indartCfConsultDialog = {
    attach(context) {
      once("indart-cf-consult-dialog", "#cfConsultDialog", context).forEach(() => {
        initConsultDialog();
      });
    },
  };
})(Drupal, once);
