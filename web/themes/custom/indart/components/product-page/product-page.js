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
    window.setTimeout(runFocus, 60);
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

  const resolveErrorInput = (item) => item.querySelector("input:not([type='hidden']):not([disabled]), textarea:not([disabled]), select:not([disabled])");

  const wireInlineErrors = (form) => {
    const hasInlineErrors = form.querySelector(".form-item--error-message") !== null;
    form.querySelectorAll(".messages.messages--error").forEach((message) => {
      if (!(message instanceof HTMLElement)) {
        return;
      }
      const text = message.textContent || "";
      if (/There was a problem with your form submission/i.test(text)) {
        const localized = formLanguage(form) === "ru"
          ? "Пожалуйста, подождите несколько секунд и повторите отправку."
          : "Vă rugăm să așteptați câteva secunde și să încercați din nou.";
        const target = message.querySelector("[role='alert']") || message;
        target.textContent = localized;
      }
      message.hidden = hasInlineErrors;
    });
    form.querySelectorAll(".form-item").forEach((item, index) => {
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
    form.querySelectorAll(".webform-confirmation__back").forEach((node) => node.remove());
  };

  const elementsInContext = (context, selector) => {
    const scope = context instanceof Element || context instanceof Document ? context : document;
    const items = Array.from(scope.querySelectorAll(selector));
    if (scope instanceof Element && scope.matches(selector)) {
      items.unshift(scope);
    }
    return items;
  };

  const initGallery = (root) => {
    const track = root.querySelector(".p-gallery__track");
    const prevButton = root.querySelector(".p-gallery__btn--prev");
    const nextButton = root.querySelector(".p-gallery__btn--next");
    if (!track || !prevButton || !nextButton) {
      return;
    }

    const slides = Array.from(track.children);
    const count = slides.length;
    if (count < 2) {
      return;
    }

    const firstClone = slides[0].cloneNode(true);
    const lastClone = slides[count - 1].cloneNode(true);
    track.insertBefore(lastClone, slides[0]);
    track.appendChild(firstClone);

    [track.firstElementChild, track.lastElementChild].forEach((clone) => {
      if (!(clone instanceof HTMLElement)) {
        return;
      }
      clone.setAttribute("aria-hidden", "true");
      clone.querySelectorAll("img").forEach((img) => img.setAttribute("alt", ""));
    });

    let index = 1;
    let busy = false;
    let timer = null;
    const reduced = prefersReducedMotion();

    const gap = () => Number.parseFloat(window.getComputedStyle(track).columnGap || "0") || 0;
    const step = () => track.parentElement.clientWidth + gap();

    const place = (animate) => {
      track.classList.toggle("no-anim", !animate || reduced);
      track.style.transform = `translateX(${-index * step()}px)`;
      root.setAttribute("data-gallery-index", String(index));
    };

    const fixEdges = () => {
      busy = false;
      if (index === 0) {
        index = count;
        place(false);
      } else if (index === count + 1) {
        index = 1;
        place(false);
      }
    };

    const go = (delta) => {
      if (busy) {
        return;
      }
      busy = !reduced;
      index += delta;
      place(true);
      if (reduced) {
        fixEdges();
      }
    };

    const stop = () => {
      if (timer) {
        window.clearInterval(timer);
        timer = null;
      }
    };

    const start = () => {
      if (reduced) {
        return;
      }
      timer = window.setInterval(() => go(1), 3000);
    };

    const restart = () => {
      stop();
      start();
    };

    prevButton.addEventListener("click", () => {
      go(-1);
      restart();
    });
    nextButton.addEventListener("click", () => {
      go(1);
      restart();
    });
    track.addEventListener("transitionend", fixEdges);
    root.addEventListener("mouseenter", stop);
    root.addEventListener("mouseleave", start);
    root.addEventListener("focusin", stop);
    root.addEventListener("focusout", start);

    let resizeToken = 0;
    window.addEventListener("resize", () => {
      window.clearTimeout(resizeToken);
      resizeToken = window.setTimeout(() => place(false), 120);
    }, { passive: true });

    place(false);
    start();
  };

  const initLiteVideo = (root) => {
    const frame = root.querySelector(".p-video__frame[data-yt]");
    const playButton = root.querySelector(".p-video__play");
    if (!frame || !playButton) {
      return;
    }
    playButton.addEventListener("click", () => {
      const videoId = frame.getAttribute("data-yt") || "";
      if (!videoId) {
        return;
      }
      const iframe = document.createElement("iframe");
      iframe.src = `https://www.youtube-nocookie.com/embed/${videoId}?autoplay=1&rel=0`;
      iframe.title = root.getAttribute("data-video-title") || Drupal.t("Video", {}, { context: "indart" });
      iframe.allow = "autoplay; encrypted-media; picture-in-picture";
      iframe.allowFullscreen = true;
      frame.innerHTML = "";
      frame.appendChild(iframe);
    });
  };

  const initDialogs = (contextRoot) => {
    const orderDialog = contextRoot.querySelector("#orderDlg");
    const lightboxDialog = contextRoot.querySelector("#lightbox");
    const lightboxImage = contextRoot.querySelector("#lightboxImg");
    const lightboxFrame = lightboxDialog ? lightboxDialog.querySelector(".lightbox") : null;
    const lightboxCaption = lightboxDialog ? lightboxDialog.querySelector("#lightboxCaption") : null;
    const lightboxCounter = contextRoot.querySelector("#lightboxCounter");
    const lightboxPrevButton = contextRoot.querySelector("[data-lightbox-prev]");
    const lightboxNextButton = contextRoot.querySelector("[data-lightbox-next]");
    const orderProductLabel = contextRoot.querySelector("#orderProduct");
    const orderForm = orderDialog ? orderDialog.querySelector("form.webform-submission-form") : null;
    let opener = null;
    let lightboxItems = [];
    let lightboxIndex = 0;
    let touchStartX = null;

    const focusableSelector = [
      "a[href]",
      "button:not([disabled])",
      "input:not([disabled])",
      "select:not([disabled])",
      "textarea:not([disabled])",
      "[tabindex]:not([tabindex='-1'])",
    ].join(",");

    const trapFocus = (dialog, event) => {
      if (event.key !== "Tab") {
        return;
      }
      const focusable = Array.from(dialog.querySelectorAll(focusableSelector)).filter(
        (element) => element instanceof HTMLElement && !element.hasAttribute("hidden")
      );
      if (focusable.length === 0) {
        event.preventDefault();
        return;
      }
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      const active = document.activeElement;
      if (!event.shiftKey && active === last) {
        event.preventDefault();
        first.focus();
      } else if (event.shiftKey && active === first) {
        event.preventDefault();
        last.focus();
      }
    };

    const openDialog = (dialog, source, focusTarget = null) => {
      if (!dialog || typeof dialog.showModal !== "function") {
        return;
      }
      opener = source instanceof HTMLElement ? source : document.activeElement;
      dialog.showModal();
      if (dialog === lightboxDialog && lightboxFrame) {
        window.requestAnimationFrame(() => {
          lightboxFrame.classList.add("is-open");
        });
      }
      const target = focusTarget instanceof HTMLElement ? focusTarget : dialog;
      target.focus({ preventScroll: true });
    };

    const updateLightboxImage = () => {
      if (!lightboxImage || !lightboxItems.length) {
        return;
      }
      const trigger = lightboxItems[lightboxIndex];
      const imageSource = trigger.getAttribute("data-lightbox-src") || trigger.getAttribute("href") || "";
      const caption = trigger.getAttribute("data-lightbox-caption") || "";
      const imageInTrigger = trigger.querySelector("img");
      lightboxImage.setAttribute("src", imageSource);
      lightboxImage.setAttribute("alt", imageInTrigger ? imageInTrigger.getAttribute("alt") || caption : caption);
      if (lightboxCaption) {
        lightboxCaption.textContent = caption;
        lightboxCaption.hidden = caption === "";
      }
      if (lightboxCounter) {
        lightboxCounter.textContent = `${lightboxIndex + 1} / ${lightboxItems.length}`;
      }
      const hideNav = lightboxItems.length < 2;
      if (lightboxPrevButton) {
        lightboxPrevButton.hidden = hideNav;
      }
      if (lightboxNextButton) {
        lightboxNextButton.hidden = hideNav;
      }
    };

    const moveLightbox = (delta) => {
      if (!lightboxItems.length) {
        return;
      }
      lightboxIndex = (lightboxIndex + delta + lightboxItems.length) % lightboxItems.length;
      updateLightboxImage();
    };

    [orderDialog, lightboxDialog].forEach((dialog) => {
      if (!dialog) {
        return;
      }
      dialog.addEventListener("close", () => {
        if (dialog === lightboxDialog && lightboxImage) {
          if (lightboxFrame) {
            lightboxFrame.classList.remove("is-open");
          }
          lightboxImage.removeAttribute("src");
          lightboxImage.setAttribute("alt", "");
          if (lightboxCaption) {
            lightboxCaption.textContent = "";
            lightboxCaption.hidden = true;
          }
          if (lightboxCounter) {
            lightboxCounter.textContent = "";
          }
          lightboxItems = [];
          lightboxIndex = 0;
        }
        if (opener instanceof HTMLElement) {
          opener.focus();
        }
      });
      dialog.addEventListener("click", (event) => {
        if (event.target === dialog) {
          dialog.close();
        }
      });
      dialog.querySelectorAll("[data-close]").forEach((button) => {
        button.addEventListener("click", () => dialog.close());
      });
      dialog.addEventListener("keydown", (event) => {
        trapFocus(dialog, event);
      });
    });

    contextRoot.querySelectorAll("[data-order]").forEach((trigger) => {
      trigger.addEventListener("click", (event) => {
        event.preventDefault();
        const productName = trigger.getAttribute("data-order") || "";
        const variantId = trigger.getAttribute("data-order-variant-id") || "";
        if (orderProductLabel) {
          orderProductLabel.textContent = productName;
        }
        if (orderForm) {
          const setValue = (name, value) => {
            const input = orderForm.querySelector(`[name="${name}"]`);
            if (input) {
              input.value = value;
            }
          };
          setValue("variant_id", variantId);
          setValue("language", document.documentElement.lang || "");
          setValue("page_url", window.location.href);
        }
        openDialog(orderDialog, trigger, orderDialog ? orderDialog.querySelector(".dlg__close") : null);
      });
    });

    contextRoot.querySelectorAll("[data-lightbox-src],[data-lightbox]").forEach((trigger) => {
      trigger.addEventListener("click", (event) => {
        event.preventDefault();
        if (!lightboxDialog || !lightboxImage) {
          return;
        }
        const group = trigger.getAttribute("data-lightbox-group") || "";
        if (group !== "") {
          lightboxItems = Array.from(
            contextRoot.querySelectorAll("[data-lightbox-group][data-lightbox], [data-lightbox-group][data-lightbox-src]")
          ).filter((item) => item.getAttribute("data-lightbox-group") === group);
        } else {
          lightboxItems = [trigger];
        }
        lightboxIndex = Math.max(lightboxItems.indexOf(trigger), 0);
        updateLightboxImage();
        openDialog(lightboxDialog, trigger, lightboxDialog.querySelector(".dlg__close"));
      });
    });

    if (lightboxPrevButton) {
      lightboxPrevButton.addEventListener("click", () => moveLightbox(-1));
    }
    if (lightboxNextButton) {
      lightboxNextButton.addEventListener("click", () => moveLightbox(1));
    }

    if (lightboxDialog) {
      lightboxDialog.addEventListener("keydown", (event) => {
        if (event.key === "ArrowRight") {
          event.preventDefault();
          moveLightbox(1);
        } else if (event.key === "ArrowLeft") {
          event.preventDefault();
          moveLightbox(-1);
        }
      });
      lightboxDialog.addEventListener("touchstart", (event) => {
        touchStartX = event.changedTouches[0] ? event.changedTouches[0].clientX : null;
      }, { passive: true });
      lightboxDialog.addEventListener("touchend", (event) => {
        if (touchStartX === null) {
          return;
        }
        const touchEndX = event.changedTouches[0] ? event.changedTouches[0].clientX : touchStartX;
        const deltaX = touchEndX - touchStartX;
        touchStartX = null;
        if (Math.abs(deltaX) < 40) {
          return;
        }
        moveLightbox(deltaX < 0 ? 1 : -1);
      }, { passive: true });
    }
  };

  const initProjectsSlider = (root) => {
    const track = root.querySelector(".p-projects__track");
    const prevButton = root.querySelector(".p-projects__btn--prev");
    const nextButton = root.querySelector(".p-projects__btn--next");
    if (!track || !prevButton || !nextButton || track.children.length === 0) {
      return;
    }

    const cardStep = () => {
      const firstCard = track.children[0];
      if (!(firstCard instanceof HTMLElement)) {
        return 0;
      }
      const gap = Number.parseFloat(window.getComputedStyle(track).columnGap || "0") || 0;
      return firstCard.getBoundingClientRect().width + gap;
    };

    prevButton.addEventListener("click", () => {
      track.scrollBy({ left: -cardStep(), behavior: prefersReducedMotion() ? "auto" : "smooth" });
    });
    nextButton.addEventListener("click", () => {
      track.scrollBy({ left: cardStep(), behavior: prefersReducedMotion() ? "auto" : "smooth" });
    });

    const updateArrows = () => {
      prevButton.hidden = track.scrollLeft < 4;
      nextButton.hidden = track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
    };

    track.addEventListener("scroll", updateArrows, { passive: true });
    window.addEventListener("resize", updateArrows, { passive: true });
    updateArrows();
  };

  const initDsProductPage = (root) => {
    const buyBox = root.querySelector(".ds-buy");
    const priceEl = root.querySelector("[data-price]");
    const oldPriceEl = root.querySelector("[data-old]");
    const sizeEl = root.querySelector("#o-size");
    const fabricEl = root.querySelector("#o-fab");
    const gallery = root.querySelector("[data-gallery]");
    const mainImage = gallery ? gallery.querySelector(".ds-gallery__main img") : null;
    const thumbs = gallery ? Array.from(gallery.querySelectorAll(".ds-gallery__thumbs button")) : [];
    const offerAnchor = root.querySelector("#oferta");
    const offerForm = root.querySelector("[data-offer-form] form");
    const variantButtons = Array.from(root.querySelectorAll(".ds-chips [data-v]"));
    const variantCards = Array.from(root.querySelectorAll(".ds-variant[data-v]"));
    const swatches = Array.from(root.querySelectorAll(".ds-swatches [data-f]"));
    const tabsBox = root.querySelector("[data-ptabs]");
    const ctaToOffer = root.querySelector("[data-scroll-offer]");

    if (!buyBox || !priceEl || variantButtons.length === 0 || variantCards.length === 0) {
      return;
    }

    const lang = (document.documentElement.getAttribute("lang") || "ro").toLowerCase();
    const currency = lang.startsWith("ru") ? "лей" : "lei";
    const productName = (root.querySelector(".ds-buy h1")?.textContent || "").trim();
    const productType = (root.querySelector(".ds-buy__kind")?.textContent || "")
      .split("·")[0]
      .trim();
    const state = {
      variantId: "",
      fabric: "",
      galleryIndex: 0,
    };

    const variants = new Map();
    variantButtons.forEach((button) => {
      const variantId = (button.getAttribute("data-v") || "").trim();
      if (!variantId) {
        return;
      }
      const card = variantCards.find((item) => item.getAttribute("data-v") === variantId);
      const source = card || button;
      variants.set(variantId, {
        id: variantId,
        price: source.getAttribute("data-price") || "",
        oldPrice: source.getAttribute("data-old") || "",
        label: source.getAttribute("data-label") || "",
        image: source.getAttribute("data-img") || "",
        erp: button.getAttribute("data-erp") || "",
      });
    });

    const setQueryState = () => {
      const url = new URL(window.location.href);
      if (state.variantId) {
        url.searchParams.set("v", state.variantId);
      } else {
        url.searchParams.delete("v");
      }
      if (state.fabric) {
        url.searchParams.set("f", state.fabric);
      } else {
        url.searchParams.delete("f");
      }
      window.history.replaceState({}, "", url.toString());
    };

    const updateFormFields = (variant, syncProduct = true) => {
      if (!(offerForm instanceof HTMLFormElement)) {
        return;
      }
      const query = (name) => offerForm.querySelector(`[name="${CSS.escape(name)}"]`);
      const setValue = (name, value) => {
        const element = query(name);
        if (element instanceof HTMLInputElement || element instanceof HTMLTextAreaElement) {
          element.value = value;
        }
      };
      const priceText = (variant.price || "").trim();
      const productSummary = [productName, variant.label, state.fabric, priceText]
        .map((part) => (part || "").trim())
        .filter((part) => part !== "")
        .join(" · ");
      setValue("variant_id", variant.id);
      setValue("variant_name", variant.label);
      setValue("erp_item_code", variant.erp);
      setValue("price", priceText.replace(new RegExp(`\\s*${currency}$`), ""));
      setValue("fabric", state.fabric);
      if (syncProduct) {
        setValue("product", productSummary);
      }
    };

    // Keep the initial readonly value aligned with the approved prototype baseline.
    if (offerForm instanceof HTMLFormElement) {
      const initialProduct = offerForm.querySelector('input[name="product"]');
      if (initialProduct instanceof HTMLInputElement && initialProduct.value.trim() === productName && productType !== "") {
        initialProduct.value = `${productType} ${productName}`.trim();
      }
    }

    const dispatchVariantChange = (updateUrl = true, syncProduct = true) => {
      const variant = variants.get(state.variantId);
      if (!variant) {
        return;
      }
      root.dispatchEvent(new CustomEvent("variant:change", {
        bubbles: true,
        detail: {
          variantId: state.variantId,
          fabric: state.fabric,
          variant,
          syncProduct,
        },
      }));
      if (updateUrl) {
        setQueryState();
      }
    };

    const applyGalleryImage = (imageUrl) => {
      if (!(mainImage instanceof HTMLImageElement) || !imageUrl) {
        return;
      }
      mainImage.src = imageUrl;
      const matchingThumbIndex = thumbs.findIndex((thumb) => {
        const thumbUrl = thumb.getAttribute("data-full") || thumb.getAttribute("data-lightbox-src") || "";
        return thumbUrl === imageUrl;
      });
      if (matchingThumbIndex >= 0) {
        state.galleryIndex = matchingThumbIndex;
      }
    };

    root.addEventListener("variant:change", (event) => {
      const detail = event.detail || {};
      const variant = detail.variant || variants.get(state.variantId);
      const syncProduct = detail.syncProduct !== false;
      if (!variant) {
        return;
      }
      variantButtons.forEach((button) => {
        const on = button.getAttribute("data-v") === state.variantId;
        button.setAttribute("aria-checked", on ? "true" : "false");
        button.tabIndex = on ? 0 : -1;
      });
      variantCards.forEach((card) => {
        card.setAttribute("aria-current", card.getAttribute("data-v") === state.variantId ? "true" : "false");
      });
      swatches.forEach((swatch) => {
        const on = (swatch.getAttribute("data-f") || "") === state.fabric;
        swatch.setAttribute("aria-checked", on ? "true" : "false");
        swatch.tabIndex = on ? 0 : -1;
      });
      priceEl.textContent = variant.price || "";
      if (oldPriceEl instanceof HTMLElement) {
        oldPriceEl.textContent = variant.oldPrice || "";
        oldPriceEl.hidden = (variant.oldPrice || "").trim() === "";
      }
      if (sizeEl instanceof HTMLElement) {
        sizeEl.textContent = variant.label || "";
      }
      if (fabricEl instanceof HTMLElement) {
        fabricEl.textContent = state.fabric;
      }
      if (variant.image) {
        applyGalleryImage(variant.image);
      }
      updateFormFields(variant, syncProduct);
    });

    const selectVariant = (variantId) => {
      if (!variants.has(variantId)) {
        return;
      }
      state.variantId = variantId;
      dispatchVariantChange(true);
    };

    const selectFabric = (fabricName) => {
      if (!fabricName) {
        return;
      }
      state.fabric = fabricName;
      dispatchVariantChange(true);
    };

    const byArrow = (items, currentIndex, key) => {
      if (items.length < 2) {
        return currentIndex;
      }
      if (key === "ArrowRight" || key === "ArrowDown") {
        return (currentIndex + 1) % items.length;
      }
      if (key === "ArrowLeft" || key === "ArrowUp") {
        return (currentIndex - 1 + items.length) % items.length;
      }
      return currentIndex;
    };

    variantButtons.forEach((button, index) => {
      button.addEventListener("click", () => selectVariant(button.getAttribute("data-v") || ""));
      button.addEventListener("keydown", (event) => {
        const nextIndex = byArrow(variantButtons, index, event.key);
        if (nextIndex !== index) {
          event.preventDefault();
          variantButtons[nextIndex].focus();
          selectVariant(variantButtons[nextIndex].getAttribute("data-v") || "");
        }
      });
    });

    variantCards.forEach((card) => {
      const picker = card.querySelector("[data-v-pick]");
      if (!(picker instanceof HTMLElement)) {
        return;
      }
      picker.addEventListener("click", () => {
        selectVariant(card.getAttribute("data-v") || "");
        if (buyBox instanceof HTMLElement) {
          buyBox.scrollIntoView({ behavior: prefersReducedMotion() ? "auto" : "smooth", block: "start" });
        }
      });
    });

    swatches.forEach((swatch, index) => {
      swatch.addEventListener("click", () => selectFabric(swatch.getAttribute("data-f") || ""));
      swatch.addEventListener("keydown", (event) => {
        const nextIndex = byArrow(swatches, index, event.key);
        if (nextIndex !== index) {
          event.preventDefault();
          swatches[nextIndex].focus();
          selectFabric(swatches[nextIndex].getAttribute("data-f") || "");
        }
      });
    });

    const updateGalleryCounter = () => {
      const counter = gallery?.querySelector(".ds-gallery__count");
      if (counter) {
        counter.textContent = `${state.galleryIndex + 1} / ${Math.max(thumbs.length, 1)}`;
      }
    };

    const goGallery = (nextIndex) => {
      if (!(mainImage instanceof HTMLImageElement) || thumbs.length === 0) {
        return;
      }
      state.galleryIndex = (nextIndex + thumbs.length) % thumbs.length;
      const active = thumbs[state.galleryIndex];
      const src = active.getAttribute("data-full") || active.getAttribute("data-lightbox-src") || "";
      if (src) {
        mainImage.src = src;
      }
      const altImage = active.querySelector("img");
      if (altImage instanceof HTMLImageElement) {
        mainImage.alt = altImage.alt;
      }
      thumbs.forEach((thumb, index) => thumb.setAttribute("aria-current", index === state.galleryIndex ? "true" : "false"));
      updateGalleryCounter();
    };

    thumbs.forEach((thumb, index) => {
      thumb.addEventListener("click", () => goGallery(index));
    });
    gallery?.querySelector("[data-prev]")?.addEventListener("click", () => goGallery(state.galleryIndex - 1));
    gallery?.querySelector("[data-next]")?.addEventListener("click", () => goGallery(state.galleryIndex + 1));

    let touchStartX = null;
    gallery?.addEventListener("touchstart", (event) => {
      touchStartX = event.changedTouches[0]?.clientX ?? null;
    }, { passive: true });
    gallery?.addEventListener("touchend", (event) => {
      if (touchStartX === null) {
        return;
      }
      const endX = event.changedTouches[0]?.clientX ?? touchStartX;
      const deltaX = endX - touchStartX;
      touchStartX = null;
      if (Math.abs(deltaX) < 40) {
        return;
      }
      goGallery(deltaX < 0 ? state.galleryIndex + 1 : state.galleryIndex - 1);
    }, { passive: true });

    if (tabsBox) {
      const tabs = Array.from(tabsBox.querySelectorAll("[role='tab']"));
      const activateTab = (tab) => {
        tabs.forEach((item) => {
          const on = item === tab;
          item.setAttribute("aria-selected", on ? "true" : "false");
          item.tabIndex = on ? 0 : -1;
          const panelId = item.getAttribute("aria-controls") || "";
          const panel = panelId ? document.getElementById(panelId) : null;
          if (panel) {
            panel.hidden = !on;
          }
        });
      };
      tabs.forEach((tab, index) => {
        tab.addEventListener("click", () => activateTab(tab));
        tab.addEventListener("keydown", (event) => {
          const nextIndex = byArrow(tabs, index, event.key);
          if (nextIndex !== index) {
            event.preventDefault();
            tabs[nextIndex].focus();
            activateTab(tabs[nextIndex]);
          }
        });
      });
    }

    if (ctaToOffer instanceof HTMLElement && offerAnchor instanceof HTMLElement) {
      ctaToOffer.addEventListener("click", (event) => {
        event.preventDefault();
        offerAnchor.scrollIntoView({ behavior: prefersReducedMotion() ? "auto" : "smooth", block: "start" });
        const nameInput = offerAnchor.querySelector("input[name='name']");
        if (nameInput instanceof HTMLElement) {
          window.setTimeout(() => nameInput.focus({ preventScroll: true }), prefersReducedMotion() ? 0 : 180);
        }
      });
    }

    mainImage?.addEventListener("click", () => {
      thumbs[state.galleryIndex]?.click();
    });

    const url = new URL(window.location.href);
    const requestedVariant = (url.searchParams.get("v") || "").trim();
    const requestedFabric = (url.searchParams.get("f") || "").trim();
    const defaultVariant = variantButtons.find((button) => button.getAttribute("aria-checked") === "true")
      || variantCards.find((card) => card.getAttribute("aria-current") === "true");
    state.variantId = variants.has(requestedVariant)
      ? requestedVariant
      : ((defaultVariant?.getAttribute("data-v") || variantButtons[0].getAttribute("data-v") || "").trim());
    state.fabric = requestedFabric !== ""
      ? requestedFabric
      : ((swatches.find((swatch) => swatch.getAttribute("aria-checked") === "true")?.getAttribute("data-f")
        || swatches[0]?.getAttribute("data-f")
        || "").trim());
    if (thumbs.length > 0) {
      state.galleryIndex = Math.max(thumbs.findIndex((thumb) => thumb.getAttribute("aria-current") === "true"), 0);
      goGallery(state.galleryIndex);
    }
    dispatchVariantChange(false, false);
  };

  Drupal.behaviors.indartProductPage = {
    attach(context) {
      once("indart-product-gallery", ".p-gallery", context).forEach((root) => initGallery(root));
      once("indart-product-video", ".p-video", context).forEach((root) => initLiteVideo(root));
      once("indart-product-dialogs", ".node--type-product", context).forEach((root) => initDialogs(root));
      once("indart-product-projects", ".p-projects", context).forEach((root) => initProjectsSlider(root));
      once("indart-ds-product-page", "[data-product-page]", context).forEach((root) => initDsProductPage(root));
      once("indart-product-order-form", elementsInContext(context, "#orderDlg form.webform-submission-form")).forEach((form) => {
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
      once("indart-product-order-success", elementsInContext(context, "#orderDlg .webform-confirmation__message, #orderDlg .messages--status")).forEach((message) => {
        if (!(message instanceof HTMLElement)) {
          return;
        }
        const dialog = message.closest("#orderDlg");
        const text = message.textContent || "";
        message.setAttribute("role", "status");
        message.setAttribute("tabindex", "-1");
        focusStatusMessage(message);
        if (dialog instanceof HTMLDialogElement && dialog.open) {
          window.setTimeout(() => {
            dialog.close();
            showToast(text);
          }, 30);
        }
      });
    },
  };
})(Drupal, once);
