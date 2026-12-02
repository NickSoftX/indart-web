/**
 * @file
 * Catalog tabs, product gallery, and variant picker from the approved prototype.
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

      once("indart-ds-gallery", "[data-gallery]", context).forEach((gallery) => {
        const main = q(".ds-gallery__main img", gallery);
        const thumbs = qa(".ds-gallery__thumbs button", gallery);
        const counter = q(".ds-gallery__count", gallery);
        if (!main || thumbs.length === 0) {
          return;
        }
        let index = 0;
        const go = (next) => {
          index = (next + thumbs.length) % thumbs.length;
          const thumb = thumbs[index];
          const image = q("img", thumb);
          main.src = thumb.dataset.full || (image ? image.currentSrc || image.src : main.src);
          main.alt = image ? image.alt : "";
          thumbs.forEach((button, i) => button.setAttribute("aria-current", i === index ? "true" : "false"));
          if (counter) {
            counter.textContent = `${index + 1} / ${thumbs.length}`;
          }
        };
        thumbs.forEach((button, i) => button.addEventListener("click", () => go(i)));
        const prev = q("[data-prev]", gallery);
        const next = q("[data-next]", gallery);
        if (prev) {
          prev.addEventListener("click", () => go(index - 1));
        }
        if (next) {
          next.addEventListener("click", () => go(index + 1));
        }
        go(0);
      });

      once("indart-ds-variants", "[data-vslider]", context).forEach((slider) => {
        const track = q(".ds-vslider__track", slider);
        const section = slider.closest("section") || document;
        qa("[data-vs]", section).forEach((button) => {
          button.addEventListener("click", () => {
            if (!track) {
              return;
            }
            track.scrollBy({
              left: (button.dataset.vs === "next" ? 1 : -1) * track.clientWidth / 1.5,
              behavior: "smooth",
            });
          });
        });
      });

      once("indart-ds-ptabs", "[data-ptabs]", context).forEach((box) => {
        const tabs = qa("[role=tab]", box);
        tabs.forEach((tab) => {
          tab.addEventListener("click", () => {
            tabs.forEach((item) => {
              const on = item === tab;
              item.setAttribute("aria-selected", on ? "true" : "false");
              const panel = document.getElementById(item.getAttribute("aria-controls"));
              if (panel) {
                panel.hidden = !on;
              }
            });
          });
        });
      });
    },
  };

  const pickVariant = (id) => {
    const cards = qa("[data-v]");
    const source = cards.find((card) => card.classList.contains("ds-variant") && card.dataset.v === id) || cards.find((card) => card.dataset.v === id);
    if (!source) {
      return;
    }
    cards.forEach((card) => {
      const on = card.dataset.v === id;
      if (card.classList.contains("ds-variant")) {
        card.setAttribute("aria-current", on ? "true" : "false");
      }
      else {
        card.setAttribute("aria-pressed", on ? "true" : "false");
      }
    });
    const price = q("[data-price]");
    const old = q("[data-old]");
    const label = q("#o-size");
    if (price && source.dataset.price) {
      price.textContent = source.dataset.price;
    }
    if (old) {
      old.textContent = source.dataset.old || "";
    }
    if (label && source.dataset.label) {
      label.textContent = source.dataset.label;
    }
    const main = q(".ds-gallery__main img");
    if (main && source.dataset.img) {
      main.src = source.dataset.img;
    }
  };

  document.addEventListener("click", (event) => {
    const button = event.target.closest("[data-v-pick]");
    if (!button) {
      return;
    }
    const card = button.closest("[data-v]");
    if (!card) {
      return;
    }
    pickVariant(card.dataset.v);
    if (button.dataset.vPick === "scroll") {
      q(".ds-buy")?.scrollIntoView({ behavior: "smooth", block: "start" });
    }
  });

})(Drupal, once);
