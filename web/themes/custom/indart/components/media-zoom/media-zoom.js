((Drupal, once) => {
  const initLightbox = (root) => {
    const lightboxDialog = root.querySelector("dialog.dlg--lightbox");
    const lightboxImage = lightboxDialog ? lightboxDialog.querySelector(".lightbox img") : null;
    const lightboxFrame = lightboxDialog ? lightboxDialog.querySelector(".lightbox") : null;
    const lightboxCaption = lightboxDialog ? lightboxDialog.querySelector(".lightbox__caption") : null;
    const lightboxCounter = lightboxDialog ? lightboxDialog.querySelector("[data-lightbox-counter]") : null;
    const lightboxPrevButton = lightboxDialog ? lightboxDialog.querySelector("[data-lightbox-prev]") : null;
    const lightboxNextButton = lightboxDialog ? lightboxDialog.querySelector("[data-lightbox-next]") : null;
    if (!lightboxDialog || !lightboxImage) {
      return;
    }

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

    const updateLightboxImage = () => {
      if (!lightboxItems.length) {
        return;
      }
      const trigger = lightboxItems[lightboxIndex];
      const imageSource = trigger.getAttribute("data-lightbox-src") || "";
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

    const openDialog = (source) => {
      if (typeof lightboxDialog.showModal !== "function") {
        return;
      }
      opener = source instanceof HTMLElement ? source : document.activeElement;
      lightboxDialog.showModal();
      window.requestAnimationFrame(() => {
        if (lightboxFrame) {
          lightboxFrame.classList.add("is-open");
        }
      });
      const closeButton = lightboxDialog.querySelector("[data-close]");
      if (closeButton instanceof HTMLElement) {
        closeButton.focus({ preventScroll: true });
      }
    };

    lightboxDialog.addEventListener("close", () => {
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
      if (opener instanceof HTMLElement) {
        opener.focus();
      }
    });
    lightboxDialog.addEventListener("click", (event) => {
      if (event.target === lightboxDialog) {
        lightboxDialog.close();
      }
    });
    lightboxDialog.querySelectorAll("[data-close]").forEach((button) => {
      button.addEventListener("click", () => lightboxDialog.close());
    });
    lightboxDialog.addEventListener("keydown", (event) => {
      trapFocus(lightboxDialog, event);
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

    root.querySelectorAll("[data-lightbox-src]").forEach((trigger) => {
      trigger.addEventListener("click", (event) => {
        event.preventDefault();
        const group = trigger.getAttribute("data-lightbox-group") || "";
        if (group !== "") {
          lightboxItems = Array.from(root.querySelectorAll("[data-lightbox-src][data-lightbox-group]"))
            .filter((item) => item.getAttribute("data-lightbox-group") === group && !item.hidden && !item.closest("[hidden]"));
        } else {
          lightboxItems = [trigger];
        }
        lightboxIndex = Math.max(lightboxItems.indexOf(trigger), 0);
        updateLightboxImage();
        openDialog(trigger);
      });
    });

    if (lightboxPrevButton) {
      lightboxPrevButton.addEventListener("click", () => moveLightbox(-1));
    }
    if (lightboxNextButton) {
      lightboxNextButton.addEventListener("click", () => moveLightbox(1));
    }
  };

  Drupal.behaviors.indartMediaZoom = {
    attach(context) {
      once("indart-media-zoom", ".js-media-zoom-root", context).forEach((root) => initLightbox(root));
    },
  };
})(Drupal, once);
