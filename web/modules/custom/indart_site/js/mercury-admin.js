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
      });
    },
  };
})(Drupal, once);
