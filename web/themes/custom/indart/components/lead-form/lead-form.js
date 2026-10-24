((Drupal, once) => {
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

  Drupal.behaviors.indartLeadForm = {
    attach(context) {
      once("indart-lead-upload", ".lf input[type='file']", context).forEach((input) => {
        initUploadInput(input);
      });
      once("indart-lead-upload-clear", ".lf__file-clear", context).forEach((button) => {
        initUploadClear(button);
      });
      once("indart-lead-inline-errors", ".lf", context).forEach((form) => {
        wireInlineErrors(form);
      });
      once("indart-lead-success-focus", ".lf .webform-confirmation__message, .lf .messages--status", context).forEach((message) => {
        if (!(message instanceof HTMLElement)) {
          return;
        }
        message.setAttribute("tabindex", "-1");
        message.focus();
      });
    },
  };
})(Drupal, once);
