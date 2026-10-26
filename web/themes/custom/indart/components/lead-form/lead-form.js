((Drupal, once) => {
  const localizedRequiredMessage = (lang) => (lang === "ru" ? "Это поле обязательно." : "Acest câmp este obligatoriu.");
  const focusStatusMessage = (message) => {
    const runFocus = () => message.focus({ preventScroll: true });
    runFocus();
    window.requestAnimationFrame(runFocus);
    window.setTimeout(runFocus, 80);
    window.setTimeout(runFocus, 240);
    window.setTimeout(runFocus, 520);
    window.setTimeout(runFocus, 950);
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

    requiredFields.forEach((inputElement) => {
      const input = inputElement;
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
      else if (input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement) {
        valid = input.value.trim() !== "";
      }
      else if (input instanceof HTMLSelectElement) {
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

  const normalizeServerMessages = (root) => {
    const hasInlineErrors = root.querySelector(".form-item--error-message") !== null;
    root.querySelectorAll(".messages.messages--error").forEach((message) => {
      if (!(message instanceof HTMLElement)) {
        return;
      }
      const text = message.textContent || "";
      if (/There was a problem with your form submission/i.test(text)) {
        const lang = formLanguage(root);
        const localized = lang === "ru"
          ? "Пожалуйста, подождите несколько секунд и повторите отправку."
          : "Vă rugăm să așteptați câteva secunde și să încercați din nou.";
        const target = message.querySelector("[role='alert']") || message;
        target.textContent = localized;
      }
      message.hidden = hasInlineErrors;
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

  const resolveErrorInput = (item) => item.querySelector("input:not([type='hidden']):not([disabled]), textarea:not([disabled]), select:not([disabled])");

  const wireInlineErrors = (root) => {
    normalizeServerMessages(root);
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

  Drupal.behaviors.indartLeadForm = {
    attach(context) {
      once("indart-lead-upload", elementsInContext(context, ".lf input[type='file']")).forEach((input) => {
        initUploadInput(input);
      });
      once("indart-lead-upload-clear", elementsInContext(context, ".lf__file-clear")).forEach((button) => {
        initUploadClear(button);
      });
      once("indart-lead-inline-errors", elementsInContext(context, ".lf")).forEach((form) => {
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
      once("indart-lead-success-focus", elementsInContext(context, ".lf .webform-confirmation__message, .lf .messages--status")).forEach((message) => {
        if (!(message instanceof HTMLElement)) {
          return;
        }
        const form = message.closest(".lf");
        if (form instanceof HTMLElement) {
          form.classList.add("lf__done");
        }
        message.setAttribute("tabindex", "-1");
        message.setAttribute("role", "status");
        focusStatusMessage(message);
      });
    },
  };
})(Drupal, once);
