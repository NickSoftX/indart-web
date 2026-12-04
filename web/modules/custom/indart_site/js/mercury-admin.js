((Drupal, once) => {
  const noticeByLang = {
    ro: "Mod traducere: nu poti adauga sau elimina componente; ordinea ramane comuna pentru toate limbile.",
    ru: "Режим перевода: нельзя добавлять или удалять компоненты; порядок остается общим для всех языков.",
  };

  function getNoticeText() {
    const lang = (document.documentElement.lang || "ro").toLowerCase().slice(0, 2);
    return noticeByLang[lang] || noticeByLang.ro;
  }

  function hidePreviewWarning(frame) {
    const frameDocument = frame.contentDocument;
    if (!frameDocument) {
      return;
    }

    const warning = frameDocument.querySelector(".lp-builder .messages.messages--status");
    if (!warning) {
      const existing = document.querySelector(".indart-mercury-translation-notice");
      if (existing) {
        existing.remove();
      }
      return;
    }

    warning.setAttribute("aria-hidden", "true");
    warning.setAttribute("hidden", "hidden");
    warning.style.display = "none";

    const target = document.querySelector(".me-toolbar__edit-controls") || document.querySelector("#me-toolbar");
    if (!target) {
      return;
    }

    let notice = document.querySelector(".indart-mercury-translation-notice");
    if (!notice) {
      notice = document.createElement("p");
      notice.className = "indart-mercury-translation-notice";
      notice.setAttribute("role", "status");
      target.appendChild(notice);
    }
    notice.textContent = getNoticeText();
  }

  function enableOutlineToggleClose() {
    const toggle = document.querySelector("#me-component-outline");
    if (!(toggle instanceof HTMLElement)) {
      return;
    }

    toggle.addEventListener(
      "click",
      (event) => {
        const dialog = document.querySelector("#mercury-editor-component-outline");
        if (!(dialog instanceof HTMLElement)) {
          return;
        }
        if (!dialog.hasAttribute("open")) {
          return;
        }
        if (!dialog.querySelector("nav.me-component-outline")) {
          return;
        }

        const close = dialog.close;
        if (typeof close === "function") {
          event.preventDefault();
          event.stopImmediatePropagation();
          close.call(dialog);
        }
      },
      true
    );
  }

  Drupal.behaviors.indartMercuryAdminUi = {
    attach(context) {
      once("indart-mercury-admin-ui", "body.me-edit-screen", context).forEach(() => {
        const frame = document.querySelector("#me-preview");
        if (!(frame instanceof HTMLIFrameElement)) {
          return;
        }

        const syncWarning = () => hidePreviewWarning(frame);
        frame.addEventListener("load", syncWarning, { passive: true });
        window.setTimeout(syncWarning, 300);
        enableOutlineToggleClose();
        const translation = drupalSettings.indartTranslation;
        const toolbar = document.querySelector(".me-toolbar__edit-controls") || document.querySelector("#me-toolbar");
        if (translation && toolbar && !document.querySelector(".indart-ru-translation")) {
          const link = document.createElement("a");
          link.className = "indart-ru-translation button";
          link.href = translation.url;
          link.textContent = translation.label;
          toolbar.appendChild(link);
        }
      });
    },
  };
})(Drupal, once);
