/**
 * @file
 * Catalog-only interactions (filters and sorting).
 */

(function (Drupal, once) {
  "use strict";

  const q = (sel, root) => (root || document).querySelector(sel);
  const qa = (sel, root) => [...(root || document).querySelectorAll(sel)];

  Drupal.behaviors.indartCatalog = {
    attach(context) {
      once("indart-ds-tabs", "[data-ds-tabs]", context).forEach((tabs) => {
        const grid = document.querySelector(tabs.getAttribute("data-ds-tabs"));
        if (!grid) {
          return;
        }
        const links = qa("a[data-filter]", tabs);
        const count = q("[data-count]", tabs.closest("[data-ds]") || document);
        const empty = q(".ds-empty", grid);
        const apply = (key) => {
          let n = 0;
          links.forEach((link) => {
            const selected = link.dataset.filter === key ? "true" : "false";
            link.setAttribute("aria-selected", selected);
            if (link.hasAttribute("aria-pressed")) {
              link.setAttribute("aria-pressed", selected);
            }
          });
          qa("[data-cat]", grid).forEach((card) => {
            const show = key === "all" || card.dataset.cat.split(" ").includes(key);
            card.hidden = !show;
            if (show) {
              n += 1;
            }
          });
          if (empty) {
            empty.hidden = n > 0;
          }
          if (count) {
            const lang = document.documentElement.lang || "ro";
            const n10 = n % 10;
            const n100 = n % 100;
            const word = lang.startsWith("ru")
              ? (n10 === 1 && n100 !== 11 ? "модель" : (n10 >= 2 && n10 <= 4 && (n100 < 12 || n100 > 14) ? "модели" : "моделей"))
              : (n === 1 ? "model" : "modele");
            count.textContent = `${n} ${word}`;
          }
        };
        links.forEach((link) => {
          link.addEventListener("click", (event) => {
            event.preventDefault();
            apply(link.dataset.filter || "all");
          });
        });
        const current = links.find((link) => link.getAttribute("aria-selected") === "true") || links[0];
        if (current) {
          apply(current.dataset.filter || "all");
        }
        const sort = q("[data-sort]", tabs.closest("section") || document);
        if (sort) {
          sort.addEventListener("change", () => {
            const cards = qa("[data-cat]", grid);
            const mode = sort.value;
            const amount = (card) => {
              const value = Number(card.dataset.price);
              return value > 0 ? value : null;
            };
            cards.sort((a, b) => {
              if (mode === "price-asc" || mode === "price-desc") {
                const dir = mode === "price-asc" ? 1 : -1;
                const left = amount(a);
                const right = amount(b);
                if (left === null || right === null) {
                  if (left === null && right === null) {
                    return (Number(a.dataset.order) || 0) - (Number(b.dataset.order) || 0);
                  }
                  return left === null ? 1 : -1;
                }
                return (left - right) * dir;
              }
              if (mode === "new") {
                const created = (Number(b.dataset.created) || 0) - (Number(a.dataset.created) || 0);
                if (created !== 0) {
                  return created;
                }
                return (Number(a.dataset.order) || 0) - (Number(b.dataset.order) || 0);
              }
              return (Number(a.dataset.order) || 0) - (Number(b.dataset.order) || 0);
            });
            cards.forEach((card) => grid.appendChild(card));
            if (empty) {
              grid.appendChild(empty);
            }
          });
        }
      });

    },
  };
})(Drupal, once);
