((Drupal, once) => {
  const prefersReducedMotion = () => window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  const localizedRequiredMessage = (lang) => (lang === "ru" ? "Это поле обязательно." : "Acest câmp este obligatoriu.");

  const ensureToastContainer = () => {
    let container = document.querySelector(".indart-toast-stack");
    if (container instanceof HTMLElement) {
      return container;
    }
    container = document.createElement("div");
    container.className = "indart-toast-stack";
    document.body.appendChild(container);
    return container;
  };

  const showToast = (text) => {
    const message = (text || "").trim();
    if (message === "") {
      return;
    }
    const stack = ensureToastContainer();
    const toast = document.createElement("div");
    toast.className = "indart-toast";
    toast.setAttribute("role", "status");
    toast.setAttribute("aria-live", "polite");
    toast.innerHTML = `
      <span class="indart-toast__icon" aria-hidden="true">✓</span>
      <span class="indart-toast__text"></span>
      <button type="button" class="indart-toast__close" aria-label="Close">×</button>
    `;
    const textNode = toast.querySelector(".indart-toast__text");
    if (textNode) {
      textNode.textContent = message;
    }
    const closeButton = toast.querySelector(".indart-toast__close");
    const close = () => {
      toast.classList.remove("is-visible");
      window.setTimeout(() => toast.remove(), prefersReducedMotion() ? 0 : 180);
    };
    if (closeButton instanceof HTMLElement) {
      closeButton.addEventListener("click", close);
    }
    stack.appendChild(toast);
    window.requestAnimationFrame(() => toast.classList.add("is-visible"));
    window.setTimeout(close, 5000);
  };

  const focusStatusMessage = (message) => {
    const runFocus = () => message.focus({ preventScroll: true });
    runFocus();
    window.requestAnimationFrame(runFocus);
    window.setTimeout(runFocus, 80);
    window.setTimeout(runFocus, 240);
    window.setTimeout(runFocus, 520);
    window.setTimeout(runFocus, 950);
    window.setTimeout(runFocus, 1600);
  };

  const formLanguage = (form) => {
    const htmlLang = (document.documentElement.getAttribute("lang") || "").toLowerCase();
    if (htmlLang.startsWith("ru")) {
      return "ru";
    }
    const languageInput = form.querySelector("input[name='language']");
    const value = (languageInput instanceof HTMLInputElement ? languageInput.value : "").toLowerCase();
    return value.startsWith("ru") ? "ru" : "ro";
  };

  const clearClientErrors = (form) => {
    form.querySelectorAll(".lf__err[data-client-error='1']").forEach((node) => node.remove());
    form.querySelectorAll("[aria-invalid='true'][data-client-invalid='1']").forEach((input) => {
      input.removeAttribute("aria-invalid");
      input.removeAttribute("data-client-invalid");
    });
  };

  const attachInlineError = (input, message) => {
    const item = input.closest(".form-item, .lf__row, .lf__consent-wrap") || input.parentElement;
    if (!(item instanceof HTMLElement)) {
      return;
    }
    const id = input.id ? `${input.id}--err` : `lf-err-${Math.random().toString(36).slice(2, 10)}`;
    let error = item.querySelector(`#${CSS.escape(id)}`);
    if (!(error instanceof HTMLElement)) {
      error = document.createElement("div");
      error.id = id;
      error.className = "form-item--error-message lf__err";
      error.setAttribute("data-client-error", "1");
      item.appendChild(error);
    }
    error.textContent = message;
    input.setAttribute("aria-describedby", id);
    input.setAttribute("aria-invalid", "true");
    input.setAttribute("data-client-invalid", "1");
  };

  const shouldSkipValidationForSubmitter = (submitter) => {
    if (submitter instanceof HTMLElement) {
      const id = submitter.id || "";
      if (id.endsWith("-upload-button") || id.endsWith("-remove-button")) {
        return true;
      }
    }
    return false;
  };

  const validateBeforeSubmit = (form, submitter = null) => {
    if (shouldSkipValidationForSubmitter(submitter)) {
      return true;
    }

    clearClientErrors(form);
    const lang = formLanguage(form);
    const requiredMessage = localizedRequiredMessage(lang);
    let firstInvalid = null;
    const requiredFields = Array.from(form.querySelectorAll("input, textarea, select"))
      .filter((input) => input instanceof HTMLElement)
      .filter((input) => !input.hasAttribute("disabled"))
      .filter((input) => (input.getAttribute("type") || "").toLowerCase() !== "hidden")
      .filter((input) => input.hasAttribute("required"));

    requiredFields.forEach((input) => {
      let valid = true;
      const type = (input.getAttribute("type") || "").toLowerCase();
      if (type === "checkbox") {
        valid = input.checked;
      }
      else if (type === "radio") {
        const name = input.getAttribute("name") || "";
        const radioGroup = name ? form.querySelectorAll(`input[type="radio"][name="${CSS.escape(name)}"]`) : [input];
        valid = Array.from(radioGroup).some((radio) => radio.checked);
      }
      else if (input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement || input instanceof HTMLSelectElement) {
        valid = input.value.trim() !== "";
      }
      if (!valid) {
        attachInlineError(input, requiredMessage);
        if (!firstInvalid) {
          firstInvalid = input;
        }
      }
    });

    if (firstInvalid) {
      firstInvalid.focus();
      return false;
    }

    form.style.setProperty("--lf-submit-height", `${form.offsetHeight}px`);
    return true;
  };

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

  const resolveErrorInput = (item) => item.querySelector("input:not([type='hidden']):not([disabled]), textarea:not([disabled]), select:not([disabled])");

  const wireInlineErrors = (root) => {
    const hasInlineErrors = root.querySelector(".form-item--error-message") !== null;
    root.querySelectorAll(".messages.messages--error").forEach((message) => {
      if (!(message instanceof HTMLElement)) {
        return;
      }
      const text = message.textContent || "";
      if (/There was a problem with your form submission/i.test(text)) {
        const localized = formLanguage(root) === "ru"
          ? "Пожалуйста, подождите несколько секунд и повторите отправку."
          : "Vă rugăm să așteptați câteva secunde și să încercați din nou.";
        const target = message.querySelector("[role='alert']") || message;
        target.textContent = localized;
      }
      message.hidden = hasInlineErrors;
    });
    root.querySelectorAll(".webform-confirmation__back").forEach((node) => node.remove());
    root.querySelectorAll(".form-item").forEach((item, index) => {
      const error = item.querySelector(".form-item--error-message");
      const input = resolveErrorInput(item);
      if (!(error instanceof HTMLElement) || !(input instanceof HTMLElement)) {
        return;
      }
      error.classList.add("lf__err");
      const id = error.id || `lf-err-${index + 1}`;
      error.id = id;
      input.setAttribute("aria-describedby", id);
      if (item.classList.contains("js-form-item--error")) {
        input.setAttribute("aria-invalid", "true");
      }
    });
  };

  const elementsInContext = (context, selector) => {
    const scope = context instanceof Element || context instanceof Document ? context : document;
    const items = Array.from(scope.querySelectorAll(selector));
    if (scope instanceof Element && scope.matches(selector)) {
      items.unshift(scope);
    }
    return items;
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
      once("indart-cf-upload", elementsInContext(context, "[data-cf-lead-form] input[type='file'], .lf input[type='file']")).forEach((input) => {
        initUploadInput(input);
      });
      once("indart-cf-upload-clear", elementsInContext(context, ".lf__file-clear")).forEach((button) => {
        initUploadClear(button);
      });
      once("indart-cf-inline-errors", elementsInContext(context, ".lf")).forEach((form) => {
        form.addEventListener("submit", (event) => {
          const submitter = event.submitter instanceof HTMLElement ? event.submitter : null;
          if (!validateBeforeSubmit(form, submitter)) {
            event.preventDefault();
            event.stopImmediatePropagation();
          }
        }, true);
        form.querySelectorAll(".webform-button--submit").forEach((button) => {
          button.addEventListener("click", (event) => {
            if (!validateBeforeSubmit(form, button)) {
              event.preventDefault();
              event.stopPropagation();
              event.stopImmediatePropagation();
            }
          }, true);
        });
        wireInlineErrors(form);
      });
      once("indart-cf-success-focus", elementsInContext(context, ".lf .webform-confirmation__message, .lf .messages--status")).forEach((message) => {
        if (!(message instanceof HTMLElement)) {
          return;
        }
        const form = message.closest(".lf");
        if (form instanceof HTMLElement) {
          form.classList.add("lf__done");
        }
        message.setAttribute("role", "status");
        message.setAttribute("tabindex", "-1");
        focusStatusMessage(message);

        const dialog = message.closest("#cfConsultDialog");
        if (dialog instanceof HTMLDialogElement && dialog.open) {
          const text = message.textContent || "";
          window.setTimeout(() => {
            dialog.close();
            showToast(text);
          }, 30);
        }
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
