((Drupal, once) => {
  const INK_EASE = "transform 280ms cubic-bezier(.22, .61, .36, 1), width 280ms cubic-bezier(.22, .61, .36, 1)";
  const VT_NAME = "indart-tab-panel";

  const prefersReducedMotion = () => window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  const ensureInk = (list) => {
    let ink = list.querySelector(":scope > .indart-tabs__ink");
    if (!(ink instanceof HTMLElement)) {
      ink = document.createElement("span");
      ink.className = "indart-tabs__ink";
      ink.setAttribute("aria-hidden", "true");
      list.appendChild(ink);
    }
    return ink;
  };

  const placeInk = (list, tab, animate) => {
    if (!(list instanceof HTMLElement) || !(tab instanceof HTMLElement)) {
      return;
    }
    const ink = ensureInk(list);
    const listRect = list.getBoundingClientRect();
    const tabRect = tab.getBoundingClientRect();
    const x = tabRect.left - listRect.left + list.scrollLeft;
    ink.style.transition = animate && !prefersReducedMotion() ? INK_EASE : "none";
    ink.style.width = `${Math.round(tabRect.width)}px`;
    ink.style.transform = `translate3d(${Math.round(x)}px, 0, 0)`;
    list.classList.add("has-ink");
  };

  const panelFor = (root, tab) => {
    const id = tab.getAttribute("aria-controls") || "";
    if (id === "") {
      return null;
    }
    return root.querySelector(`#${CSS.escape(id)}`) || document.getElementById(id);
  };

  const selectedTab = (tabs) => tabs.find((item) => item.getAttribute("aria-selected") === "true") || tabs[0];

  const applySelection = (root, tabs, tab) => {
    tabs.forEach((item) => {
      const active = item === tab;
      item.setAttribute("aria-selected", active ? "true" : "false");
      item.tabIndex = active ? 0 : -1;
      const panel = panelFor(root, item);
      if (panel instanceof HTMLElement) {
        panel.hidden = !active;
      }
    });
  };

  const animatePanelFallback = (panel) => {
    if (!(panel instanceof HTMLElement) || prefersReducedMotion()) {
      return;
    }
    panel.classList.remove("indart-tabs__panel--enter");
    // Force reflow so repeated tab switches replay the keyframe.
    // eslint-disable-next-line no-unused-expressions
    panel.offsetWidth;
    panel.classList.add("indart-tabs__panel--enter");
    panel.addEventListener("animationend", () => {
      panel.classList.remove("indart-tabs__panel--enter");
    }, { once: true });
  };

  const swapWithViewTransition = (root, tabs, next, name) => {
    const current = selectedTab(tabs);
    const oldPanel = current ? panelFor(root, current) : null;
    const newPanel = panelFor(root, next);
    const swap = () => {
      applySelection(root, tabs, next);
      if (oldPanel instanceof HTMLElement) {
        oldPanel.style.viewTransitionName = "";
      }
      if (newPanel instanceof HTMLElement) {
        newPanel.style.viewTransitionName = name;
      }
    };

    if (typeof document.startViewTransition !== "function" || prefersReducedMotion()) {
      swap();
      animatePanelFallback(newPanel);
      return;
    }

    if (oldPanel instanceof HTMLElement) {
      oldPanel.style.viewTransitionName = name;
    }
    document.documentElement.classList.add("is-tab-vt");
    try {
      const transition = document.startViewTransition(swap);
      Promise.resolve(transition.finished).finally(() => {
        document.documentElement.classList.remove("is-tab-vt");
        if (newPanel instanceof HTMLElement) {
          newPanel.style.viewTransitionName = "";
        }
      });
    }
    catch {
      document.documentElement.classList.remove("is-tab-vt");
      swap();
      animatePanelFallback(newPanel);
    }
  };

  const bindInkTracking = (list, currentFn) => {
    const refresh = () => placeInk(list, currentFn(), false);
    list.addEventListener("scroll", refresh, { passive: true });
    window.addEventListener("resize", refresh, { passive: true });
    if (typeof ResizeObserver === "function") {
      const observer = new ResizeObserver(refresh);
      observer.observe(list);
    }
    window.requestAnimationFrame(refresh);
  };

  const initTablist = (root) => {
    const list = root.querySelector("[role='tablist']") || root;
    const tabs = Array.from(list.querySelectorAll("[role='tab']"));
    if (tabs.length === 0) {
      return;
    }
    const select = (tab, focus = false) => {
      if (!(tab instanceof HTMLElement) || tab.getAttribute("aria-selected") === "true") {
        if (focus && tab instanceof HTMLElement) {
          tab.focus();
        }
        return;
      }
      swapWithViewTransition(root, tabs, tab, VT_NAME);
      placeInk(list, tab, true);
      tab.scrollIntoView({ block: "nearest", inline: "nearest" });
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
        }
        else if (event.key === "ArrowLeft") {
          target = tabs[(index - 1 + tabs.length) % tabs.length];
        }
        else if (event.key === "Home") {
          target = tabs[0];
        }
        else if (event.key === "End") {
          target = tabs[tabs.length - 1];
        }
        if (!target) {
          return;
        }
        event.preventDefault();
        select(target, true);
      });
    });

    const current = selectedTab(tabs);
    placeInk(list, current, false);
    bindInkTracking(list, () => selectedTab(tabs));
  };

  const initNavTabs = (nav) => {
    const list = nav.querySelector("ul") || nav;
    const current = nav.querySelector("a[aria-current='page']");
    if (!(current instanceof HTMLElement)) {
      return;
    }
    placeInk(list, current, false);
    bindInkTracking(list, () => nav.querySelector("a[aria-current='page']"));
  };

  Drupal.behaviors.indartTabs = {
    attach(context) {
      once("indart-tabs", "[data-tabs], [data-faq-tabs]", context).forEach((root) => {
        initTablist(root);
      });
      once("indart-nav-tabs", ".cat-term__tabs", context).forEach((nav) => {
        initNavTabs(nav);
      });
    },
  };
})(Drupal, once);
