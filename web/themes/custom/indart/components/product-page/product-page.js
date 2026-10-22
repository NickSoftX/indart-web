((Drupal, once) => {
  const prefersReducedMotion = () => window.matchMedia("(prefers-reduced-motion: reduce)").matches;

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

  const initTabs = (root) => {
    const tabs = Array.from(root.querySelectorAll("[role='tab']"));
    if (tabs.length === 0) {
      return;
    }

    const select = (tab, focus = false) => {
      tabs.forEach((item) => {
        const active = item === tab;
        item.setAttribute("aria-selected", active ? "true" : "false");
        item.tabIndex = active ? 0 : -1;
        const panel = document.getElementById(item.getAttribute("aria-controls") || "");
        if (panel) {
          panel.hidden = !active;
        }
      });
      if (focus) {
        tab.focus();
      }
    };

    tabs.forEach((tab, index) => {
      tab.addEventListener("click", () => select(tab));
      tab.addEventListener("keydown", (event) => {
        let target = null;
        if (event.key === "ArrowRight") {
          target = tabs[(index + 1) % tabs.length];
        } else if (event.key === "ArrowLeft") {
          target = tabs[(index - 1 + tabs.length) % tabs.length];
        } else if (event.key === "Home") {
          target = tabs[0];
        } else if (event.key === "End") {
          target = tabs[tabs.length - 1];
        }
        if (!target) {
          return;
        }
        event.preventDefault();
        select(target, true);
      });
    });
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
      const imageInTrigger = trigger.querySelector("img");
      lightboxImage.setAttribute("src", imageSource);
      lightboxImage.setAttribute("alt", imageInTrigger ? imageInTrigger.getAttribute("alt") || "" : "");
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

  Drupal.behaviors.indartProductPage = {
    attach(context) {
      once("indart-product-gallery", ".p-gallery", context).forEach((root) => initGallery(root));
      once("indart-product-tabs", "[data-tabs]", context).forEach((root) => initTabs(root));
      once("indart-product-video", ".p-video", context).forEach((root) => initLiteVideo(root));
      once("indart-product-dialogs", ".node--type-product", context).forEach((root) => initDialogs(root));
      once("indart-product-projects", ".p-projects", context).forEach((root) => initProjectsSlider(root));
    },
  };
})(Drupal, once);
