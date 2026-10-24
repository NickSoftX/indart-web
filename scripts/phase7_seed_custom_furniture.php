<?php

declare(strict_types=1);

use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\taxonomy\Entity\Term;

final class IndartPhase7CustomFurnitureSeed {

  private \DOMXPath $xpath;

  public function run(): void {
    $this->initDom();
    $faqTerms = $this->seedFaqTaxonomy();
    $this->seedFaqNodes($faqTerms);
    $this->seedCustomFurniturePage($faqTerms);
    $this->ensureAliases();
  }

  private function initDom(): void {
    $path = DRUPAL_ROOT . "/../docs/reference/indart-custom-furniture-reference.html";
    if (!is_file($path)) {
      throw new \RuntimeException("Reference file missing: {$path}");
    }
    $html = (string) file_get_contents($path);
    $dom = new \DOMDocument();
    libxml_use_internal_errors(TRUE);
    $dom->loadHTML($html);
    libxml_clear_errors();
    $this->xpath = new \DOMXPath($dom);
  }

  /**
   * @return array<string, array{faq_category: \Drupal\taxonomy\Entity\Term, faq_group: \Drupal\taxonomy\Entity\Term}>
   */
  private function seedFaqTaxonomy(): array {
    $terms = [];
    $tabs = $this->xpath->query("//section[contains(@class,'c-faq')]//div[contains(@class,'faq-tabs')]//button[contains(@class,'faq-tab')]");
    if (!$tabs) {
      return $terms;
    }
    foreach ($tabs as $tab) {
      $ro = trim($tab->textContent ?? "");
      if ($ro === "") {
        continue;
      }
      $ru = $this->toRu($ro);
      $category = $this->loadOrCreateTerm("faq_category", $ro);
      $group = $this->loadOrCreateTerm("faq_group", $ro);

      $category->save();
      $group->save();

      $categoryRu = $category->hasTranslation("ru") ? $category->getTranslation("ru") : $category->addTranslation("ru", []);
      $categoryRu->setName($ru);
      $categoryRu->save();

      $groupRu = $group->hasTranslation("ru") ? $group->getTranslation("ru") : $group->addTranslation("ru", []);
      $groupRu->setName($ru);
      $groupRu->save();

      $terms[$ro] = [
        "faq_category" => $category,
        "faq_group" => $group,
      ];
    }
    return $terms;
  }

  /**
   * @param array<string, array{faq_category: \Drupal\taxonomy\Entity\Term, faq_group: \Drupal\taxonomy\Entity\Term}> $faqTerms
   */
  private function seedFaqNodes(array $faqTerms): void {
    $panels = $this->xpath->query("//section[contains(@class,'c-faq')]//div[contains(@class,'faq-panel')]");
    if (!$panels) {
      return;
    }

    foreach ($panels as $panelIndex => $panel) {
      $tabId = trim((string) $panel->attributes?->getNamedItem("aria-labelledby")?->nodeValue);
      if ($tabId === "") {
        continue;
      }
      $tabNode = $this->xpath->query("//*[@id='{$tabId}']")->item(0);
      if (!$tabNode) {
        continue;
      }
      $categoryRo = trim($tabNode->textContent ?? "");
      if ($categoryRo === "" || !isset($faqTerms[$categoryRo])) {
        continue;
      }
      $category = $faqTerms[$categoryRo]["faq_category"];
      $group = $faqTerms[$categoryRo]["faq_group"];
      $items = $this->xpath->query(".//div[contains(@class,'faq-item')]", $panel);
      if (!$items) {
        continue;
      }
      $categoryKeepNids = [];
      foreach ($items as $weight => $item) {
        $questionNode = $this->xpath->query(".//button[contains(@class,'faq-q')]/span[1]", $item)?->item(0);
        $answerNode = $this->xpath->query(".//div[contains(@class,'faq-a__body')]", $item)?->item(0);
        $questionRo = trim($questionNode?->textContent ?? "");
        $answerRo = $answerNode ? $this->innerHtml($answerNode) : "";
        if ($questionRo === "" || $answerRo === "") {
          continue;
        }

        $faqNumber = $weight + 1;
        $node = $this->loadOrCreateFaqNode($category, $faqNumber, $questionRo);
        $node->setTitle($questionRo);
        $node->set("field_answer", [
          "value" => $answerRo,
          "format" => "basic_html",
        ]);
        if ($node->hasField("field_weight")) {
          $node->set("field_weight", $faqNumber);
        }
        if ($node->hasField("field_faq_category")) {
          $node->set("field_faq_category", ["target_id" => $category->id()]);
        }
        if ($node->hasField("field_faq_group")) {
          $node->set("field_faq_group", ["target_id" => $group->id()]);
        }
        $node->save();

        $ru = $node->hasTranslation("ru") ? $node->getTranslation("ru") : $node->addTranslation("ru", []);
        $ru->setTitle($this->toRu($questionRo));
        $ru->set("field_answer", [
          "value" => $this->toRuHtml($answerRo),
          "format" => "basic_html",
        ]);
        if ($ru->hasField("field_faq_category")) {
          $ru->set("field_faq_category", ["target_id" => $category->id()]);
        }
        if ($ru->hasField("field_faq_group")) {
          $ru->set("field_faq_group", ["target_id" => $group->id()]);
        }
        $ru->save();
        $categoryKeepNids[] = (int) $node->id();
      }
      $this->purgeUnexpectedFaqNodes($category, $categoryKeepNids);
    }
  }

  /**
   * @param array<string, array{faq_category: \Drupal\taxonomy\Entity\Term, faq_group: \Drupal\taxonomy\Entity\Term}> $faqTerms
   */
  private function seedCustomFurniturePage(array $faqTerms): void {
    $node = $this->loadOrCreatePage("Mobilă la comandă");
    $node->setPublished(TRUE);
    $node->setTitle("Mobilă la comandă");
    $node->set("field_needs_translation", 0);
    $this->deleteExistingComponents($node);

    $components = [];

    // Hero banner.
    $hero = $this->xpath->query("//section[contains(@class,'c-hero')]")->item(0);
    if ($hero instanceof \DOMElement) {
      $heroImage = $this->xpath->query(".//img", $hero)?->item(0);
      $heroMedia = $heroImage instanceof \DOMElement
        ? $this->createImageMediaFromUrl($heroImage->getAttribute("src"), trim($heroImage->getAttribute("alt")))
        : NULL;
      $statsParagraphs = [];
      $stats = $this->xpath->query(".//ul[contains(@class,'c-stats')]/li", $hero);
      if ($stats) {
        foreach ($stats as $statNode) {
          $num = trim($this->xpath->query(".//span[contains(@class,'c-stats__num')]", $statNode)?->item(0)?->textContent ?? "");
          $labelRo = trim($this->xpath->query(".//span[contains(@class,'c-stats__label')]", $statNode)?->item(0)?->textContent ?? "");
          $stat = Paragraph::create([
            "type" => "stat_item",
            "langcode" => "ro",
            "field_number" => $num,
            "field_label" => $labelRo,
          ]);
          $stat->save();
          $statRu = $stat->addTranslation("ru", [
            "field_number" => $num,
            "field_label" => $this->toRu($labelRo),
          ]);
          $statRu->save();
          $statsParagraphs[] = [
            "target_id" => $stat->id(),
            "target_revision_id" => $stat->getRevisionId(),
          ];
        }
      }

      $heroParagraph = Paragraph::create([
        "type" => "hero_banner",
        "langcode" => "ro",
        "field_title" => trim($this->xpath->query(".//h1[contains(@class,'c-hero__title')]", $hero)?->item(0)?->textContent ?? ""),
        "field_subtitle" => trim($this->xpath->query(".//p[contains(@class,'c-hero__sub')]", $hero)?->item(0)?->textContent ?? ""),
        "field_overlay" => "medium",
        "field_items" => $statsParagraphs,
      ]);
      if ($heroMedia) {
        $heroParagraph->set("field_media", ["target_id" => $heroMedia->id()]);
      }
      $heroParagraph->save();
      $heroRu = $heroParagraph->addTranslation("ru", [
        "field_title" => "Мебель на заказ",
        "field_subtitle" => "для вашего дома и бизнеса",
        "field_overlay" => "medium",
      ]);
      if ($heroMedia) {
        $heroRu->set("field_media", ["target_id" => $heroMedia->id()]);
      }
      $heroRu->set("field_items", $statsParagraphs);
      $heroRu->save();
      $components[] = [
        "target_id" => $heroParagraph->id(),
        "target_revision_id" => $heroParagraph->getRevisionId(),
      ];
    }

    // Intro text.
    $introSection = $this->xpath->query("//section[contains(@class,'c-intro')]")->item(0);
    if ($introSection instanceof \DOMElement) {
      $introLead = $this->xpath->query(".//p[contains(@class,'t-lead')]", $introSection)?->item(0);
      $introHeading = trim($this->xpath->query(".//h2[contains(@class,'h-sec')]", $introSection)?->item(0)?->textContent ?? "");
      $introParagraph = Paragraph::create([
        "type" => "text_block",
        "langcode" => "ro",
        "field_lead" => [
          "value" => $introLead ? $this->innerHtml($introLead) : "",
          "format" => "basic_html",
        ],
        "field_title" => $introHeading,
      ]);
      $introParagraph->save();
      $introRu = $introParagraph->addTranslation("ru", [
        "field_lead" => [
          "value" => $introLead ? $this->toRuHtml($this->innerHtml($introLead)) : "",
          "format" => "basic_html",
        ],
        "field_title" => $this->toRu($introHeading),
      ]);
      $introRu->save();
      $components[] = [
        "target_id" => $introParagraph->id(),
        "target_revision_id" => $introParagraph->getRevisionId(),
      ];
    }

    // Accordion gallery.
    $accordionSection = $this->xpath->query("//section[contains(@class,'c-acc')]")->item(0);
    if ($accordionSection instanceof \DOMElement) {
      $itemRefs = [];
      $itemNodes = $this->xpath->query(".//div[contains(@class,'acc__item')]", $accordionSection);
      if ($itemNodes) {
        foreach ($itemNodes as $itemNode) {
          $title = trim($this->xpath->query(".//span[contains(@class,'acc__title')]", $itemNode)?->item(0)?->textContent ?? "");
          $textNode = $this->xpath->query(".//p[contains(@class,'acc__text')]", $itemNode)?->item(0);
          $textRo = $textNode ? $this->innerHtml($textNode) : "";
          $galleryRefs = [];
          $images = $this->xpath->query(".//div[contains(@class,'slider__track')]//img", $itemNode);
          if ($images) {
            foreach ($images as $image) {
              if (!$image instanceof \DOMElement) {
                continue;
              }
              $media = $this->createImageMediaFromUrl($image->getAttribute("src"), trim($image->getAttribute("alt")));
              if ($media) {
                $galleryRefs[] = ["target_id" => $media->id()];
              }
            }
          }
          $linkNode = $this->xpath->query(".//a[contains(@class,'acc__cta')]", $itemNode)?->item(0);
          $uri = $linkNode instanceof \DOMElement ? ($linkNode->getAttribute("href") ?: "internal:/") : "internal:/";
          if (!str_starts_with($uri, "http") && !str_starts_with($uri, "internal:") && !str_starts_with($uri, "entity:")) {
            $uri = $uri[0] === "/" ? "internal:" . $uri : "internal:/" . $uri;
          }
          $linkTitle = $linkNode ? trim($linkNode->textContent ?? "") : "Vezi toate proiectele";

          $item = Paragraph::create([
            "type" => "accordion_gallery_item",
            "langcode" => "ro",
            "field_title" => $title,
            "field_text" => ["value" => $textRo, "format" => "basic_html"],
            "field_gallery" => $galleryRefs,
            "field_link" => ["uri" => $uri, "title" => $linkTitle],
          ]);
          $item->save();
          $itemRu = $item->addTranslation("ru", [
            "field_title" => $this->toRu($title),
            "field_text" => ["value" => $this->toRuHtml($textRo), "format" => "basic_html"],
            "field_link" => ["uri" => $uri, "title" => $this->toRu($linkTitle)],
          ]);
          $itemRu->set("field_gallery", $galleryRefs);
          $itemRu->save();

          $itemRefs[] = [
            "target_id" => $item->id(),
            "target_revision_id" => $item->getRevisionId(),
          ];
        }
      }
      $acc = Paragraph::create([
        "type" => "accordion_gallery",
        "langcode" => "ro",
        "field_items" => $itemRefs,
      ]);
      $acc->save();
      $accRu = $acc->addTranslation("ru", ["field_items" => $itemRefs]);
      $accRu->save();
      $components[] = ["target_id" => $acc->id(), "target_revision_id" => $acc->getRevisionId()];
    }

    // Main video paragraph.
    $videoSection = $this->xpath->query("//section[contains(@class,'c-video')]//video")->item(0);
    if ($videoSection instanceof \DOMElement) {
      $videoMedia = $this->createVideoMediaFromUrl($videoSection->getAttribute("src"), "CF main video");
      if ($videoMedia) {
        $videoParagraph = Paragraph::create([
          "type" => "video",
          "langcode" => "ro",
          "field_video_media" => ["target_id" => $videoMedia->id()],
        ]);
        $videoParagraph->save();
        $videoRu = $videoParagraph->addTranslation("ru", ["field_video_media" => ["target_id" => $videoMedia->id()]]);
        $videoRu->save();
        $components[] = ["target_id" => $videoParagraph->id(), "target_revision_id" => $videoParagraph->getRevisionId()];
      }
    }

    $this->appendSectionHeadingFromReference($components, "c-steps-head");

    // Steps accordion.
    $stepsSection = $this->xpath->query("//section[contains(@class,'c-steps')]")->item(0);
    if ($stepsSection instanceof \DOMElement) {
      $stepRefs = [];
      $stepItems = $this->xpath->query(".//div[contains(@class,'acc__item')]", $stepsSection);
      if ($stepItems) {
        foreach ($stepItems as $stepNode) {
          $title = trim($this->xpath->query(".//span[contains(@class,'acc__title')]", $stepNode)?->item(0)?->textContent ?? "");
          $textNode = $this->xpath->query(".//p[contains(@class,'acc__text')]", $stepNode)?->item(0);
          $textRo = $textNode ? $this->innerHtml($textNode) : "";
          $step = Paragraph::create([
            "type" => "accordion_step_item",
            "langcode" => "ro",
            "field_title" => $title,
            "field_text" => ["value" => $textRo, "format" => "basic_html"],
          ]);
          $step->save();
          $stepRu = $step->addTranslation("ru", [
            "field_title" => $this->toRu($title),
            "field_text" => ["value" => $this->toRuHtml($textRo), "format" => "basic_html"],
          ]);
          $stepRu->save();
          $stepRefs[] = ["target_id" => $step->id(), "target_revision_id" => $step->getRevisionId()];
        }
      }
      $steps = Paragraph::create([
        "type" => "accordion_steps",
        "langcode" => "ro",
        "field_items" => $stepRefs,
      ]);
      $steps->save();
      $stepsRu = $steps->addTranslation("ru", ["field_items" => $stepRefs]);
      $stepsRu->save();
      $components[] = ["target_id" => $steps->id(), "target_revision_id" => $steps->getRevisionId()];
    }

    $this->appendSectionHeadingFromReference($components, "c-design-head");

    // Image text.
    $designSection = $this->xpath->query("//section[contains(@class,'c-design')]")->item(0);
    if ($designSection instanceof \DOMElement) {
      $imageNode = $this->xpath->query(".//img", $designSection)?->item(0);
      $media = $imageNode instanceof \DOMElement ? $this->createImageMediaFromUrl($imageNode->getAttribute("src"), trim($imageNode->getAttribute("alt"))) : NULL;
      $texts = [];
      $textNodes = $this->xpath->query(".//p[contains(@class,'t-lead')]", $designSection);
      if ($textNodes) {
        foreach ($textNodes as $textNode) {
          $texts[] = ["value" => $this->innerHtml($textNode), "format" => "basic_html"];
        }
      }
      $imageText = Paragraph::create([
        "type" => "image_text",
        "langcode" => "ro",
        "field_text" => $texts,
      ]);
      if ($media) {
        $imageText->set("field_image", ["target_id" => $media->id()]);
      }
      $imageText->save();
      $ruTexts = array_map(fn(array $row): array => ["value" => $this->toRuHtml((string) $row["value"]), "format" => "basic_html"], $texts);
      $imageTextRu = $imageText->addTranslation("ru", ["field_text" => $ruTexts]);
      if ($media) {
        $imageTextRu->set("field_image", ["target_id" => $media->id()]);
      }
      $imageTextRu->save();
      $components[] = ["target_id" => $imageText->id(), "target_revision_id" => $imageText->getRevisionId()];
    }

    // Design grid.
    $designGridSection = $this->xpath->query("//section[@aria-label='Galerie proiecte de design']")->item(0);
    if ($designGridSection instanceof \DOMElement) {
      $components[] = $this->createImageGridParagraph(
        $designGridSection,
        "design",
        9,
        trim((string) $designGridSection->getAttribute("aria-label"))
      );
    }

    $this->appendSectionHeadingFromReference($components, "c-proj-head");

    $projectsGridSection = $this->xpath->query("//section[@aria-label='Proiecte realizate']")->item(0);
    if ($projectsGridSection instanceof \DOMElement) {
      $components[] = $this->createImageGridParagraph(
        $projectsGridSection,
        "projects",
        0,
        trim((string) $projectsGridSection->getAttribute("aria-label"))
      );
    }

    // CTA buttons.
    $ctaSection = $this->xpath->query("//section[contains(@class,'c-cta2')]")->item(0);
    if ($ctaSection instanceof \DOMElement) {
      $buttonRefs = [];
      $links = $this->xpath->query(".//a[contains(@class,'btn')]", $ctaSection);
      if ($links) {
        foreach ($links as $index => $linkNode) {
          if (!$linkNode instanceof \DOMElement) {
            continue;
          }
          $uri = $linkNode->getAttribute("href") ?: "internal:/";
          if (!str_starts_with($uri, "http") && !str_starts_with($uri, "internal:")) {
            $uri = $uri[0] === "/" ? "internal:" . $uri : "internal:/" . $uri;
          }
          $labelRo = trim($linkNode->textContent ?? "");
          $style = str_contains((string) $linkNode->getAttribute("class"), "btn--light") ? "light" : "dark";
          $action = (str_contains($uri, "#consultanta") || str_contains(mb_strtolower($labelRo), "consultan"))
            ? "dialog"
            : "link";
          $button = Paragraph::create([
            "type" => "cta_button_item",
            "langcode" => "ro",
            "field_label" => $labelRo,
            "field_link" => ["uri" => $uri, "title" => $labelRo],
            "field_button_style" => $style,
            "field_action" => $action,
          ]);
          $button->save();
          $buttonRu = $button->addTranslation("ru", [
            "field_label" => $this->toRu($labelRo),
            "field_link" => ["uri" => $uri, "title" => $this->toRu($labelRo)],
            "field_button_style" => $style,
            "field_action" => $action,
          ]);
          $buttonRu->save();
          $buttonRefs[] = ["target_id" => $button->id(), "target_revision_id" => $button->getRevisionId()];
        }
      }
      $cta = Paragraph::create(["type" => "cta_buttons", "langcode" => "ro", "field_items" => $buttonRefs]);
      $cta->save();
      $ctaRu = $cta->addTranslation("ru", ["field_items" => $buttonRefs]);
      $ctaRu->save();
      $components[] = ["target_id" => $cta->id(), "target_revision_id" => $cta->getRevisionId()];
    }

    $this->appendSectionHeadingFromReference($components, "c-mat-head");

    // Logo grid.
    $logosSection = $this->xpath->query("//section[contains(@class,'c-logos')]")->item(0);
    if ($logosSection instanceof \DOMElement) {
      $logoRefs = [];
      $logoItems = $this->xpath->query(".//ul[contains(@class,'logos')]/li", $logosSection);
      if ($logoItems) {
        foreach ($logoItems as $logoItem) {
          $img = $this->xpath->query(".//img", $logoItem)?->item(0);
          $name = trim($logoItem->textContent ?? "");
          $logo = Paragraph::create([
            "type" => "logo_item",
            "langcode" => "ro",
            "field_name" => $name,
          ]);
          if ($img instanceof \DOMElement) {
            $media = $this->createImageMediaFromUrl($img->getAttribute("src"), trim($img->getAttribute("alt")));
            if ($media) {
              $logo->set("field_media", ["target_id" => $media->id()]);
            }
          }
          $logo->save();
          $logoRu = $logo->addTranslation("ru", ["field_name" => $name]);
          if ($logo->hasField("field_media") && !$logo->get("field_media")->isEmpty()) {
            $logoRu->set("field_media", $logo->get("field_media")->getValue());
          }
          $logoRu->save();
          $logoRefs[] = ["target_id" => $logo->id(), "target_revision_id" => $logo->getRevisionId()];
        }
      }
      $logoGrid = Paragraph::create(["type" => "logo_grid", "langcode" => "ro", "field_items" => $logoRefs]);
      $logoGrid->save();
      $logoGridRu = $logoGrid->addTranslation("ru", ["field_items" => $logoRefs]);
      $logoGridRu->save();
      $components[] = ["target_id" => $logoGrid->id(), "target_revision_id" => $logoGrid->getRevisionId()];
    }

    // Brand list.
    $brandsSection = $this->xpath->query("//section[contains(@class,'c-brands')]")->item(0);
    if ($brandsSection instanceof \DOMElement) {
      $brands = [];
      $brandNodes = $this->xpath->query(".//ul[contains(@class,'brands')]/li", $brandsSection);
      if ($brandNodes) {
        foreach ($brandNodes as $brandNode) {
          $name = trim($brandNode->textContent ?? "");
          if ($name !== "") {
            $brands[] = ["value" => $name];
          }
        }
      }
      $brandParagraph = Paragraph::create([
        "type" => "brand_list",
        "langcode" => "ro",
        "field_brand_names" => $brands,
      ]);
      $brandParagraph->save();
      $brandParagraphRu = $brandParagraph->addTranslation("ru", [
        "field_brand_names" => $brands,
      ]);
      $brandParagraphRu->save();
      $components[] = ["target_id" => $brandParagraph->id(), "target_revision_id" => $brandParagraph->getRevisionId()];
    }

    $this->appendSectionHeadingFromReference($components, "c-show-head");

    // Video grid.
    $showSection = $this->xpath->query("//section[contains(@class,'c-show')]")->item(0);
    if ($showSection instanceof \DOMElement) {
      $videos = [];
      $videoNodes = $this->xpath->query(".//video", $showSection);
      if ($videoNodes) {
        foreach ($videoNodes as $videoNode) {
          if (!$videoNode instanceof \DOMElement) {
            continue;
          }
          $videoMedia = $this->createVideoMediaFromUrl($videoNode->getAttribute("src"), "CF showroom video");
          if ($videoMedia) {
            $videos[] = ["target_id" => $videoMedia->id()];
          }
        }
      }
      $videoGrid = Paragraph::create([
        "type" => "video_grid",
        "langcode" => "ro",
        "field_videos" => $videos,
      ]);
      $videoGrid->save();
      $videoGridRu = $videoGrid->addTranslation("ru", ["field_videos" => $videos]);
      $videoGridRu->save();
      $components[] = ["target_id" => $videoGrid->id(), "target_revision_id" => $videoGrid->getRevisionId()];
    }

    // Webform block.
    $calcSection = $this->xpath->query("//section[contains(@class,'c-calc')]")->item(0);
    if ($calcSection instanceof \DOMElement) {
      $title = trim($this->xpath->query(".//h2[contains(@class,'h-sec')]", $calcSection)?->item(0)?->textContent ?? "");
      $leadNode = $this->xpath->query(".//p[contains(@class,'t-lead')]", $calcSection)?->item(0);
      $webformBlock = Paragraph::create([
        "type" => "webform_block",
        "langcode" => "ro",
        "field_title" => $title,
        "field_lead" => [
          "value" => $leadNode ? $this->innerHtml($leadNode) : "",
          "format" => "basic_html",
        ],
        "field_webform" => ["target_id" => "calcul_pret"],
      ]);
      $webformBlock->save();
      $webformBlockRu = $webformBlock->addTranslation("ru", [
        "field_title" => $this->toRu($title),
        "field_lead" => [
          "value" => $leadNode ? $this->toRuHtml($this->innerHtml($leadNode)) : "",
          "format" => "basic_html",
        ],
        "field_webform" => ["target_id" => "calcul_pret"],
      ]);
      $webformBlockRu->save();
      $components[] = ["target_id" => $webformBlock->id(), "target_revision_id" => $webformBlock->getRevisionId()];
    }

    $this->appendSectionHeadingFromReference($components, "c-faq-head");

    // FAQ tabs paragraph.
    if ($faqTerms !== []) {
      $categoryRefs = [];
      foreach ($faqTerms as $termSet) {
        $categoryRefs[] = ["target_id" => $termSet["faq_category"]->id()];
      }
      $faqTabs = Paragraph::create([
        "type" => "faq_tabs",
        "langcode" => "ro",
        "field_categories" => $categoryRefs,
      ]);
      $faqTabs->save();
      $faqTabsRu = $faqTabs->addTranslation("ru", [
        "field_categories" => $categoryRefs,
      ]);
      $faqTabsRu->save();
      $components[] = ["target_id" => $faqTabs->id(), "target_revision_id" => $faqTabs->getRevisionId()];
    }

    // Final CTA.
    $finalSection = $this->xpath->query("//section[contains(@class,'c-final')]")->item(0);
    if ($finalSection instanceof \DOMElement) {
      $title = trim($this->xpath->query(".//h2[contains(@class,'h-sec')]", $finalSection)?->item(0)?->textContent ?? "");
      $link = $this->xpath->query(".//a[contains(@class,'btn')]", $finalSection)?->item(0);
      $uri = $link instanceof \DOMElement ? ($link->getAttribute("href") ?: "internal:/contacte") : "internal:/contacte";
      if (!str_starts_with($uri, "http") && !str_starts_with($uri, "internal:")) {
        $uri = $uri[0] === "/" ? "internal:" . $uri : "internal:/" . $uri;
      }
      $labelRo = trim($link?->textContent ?? "Contactați-ne");
      $action = (str_contains($uri, "#consultanta") || str_contains(mb_strtolower($labelRo), "ofert"))
        ? "dialog"
        : "link";
      $cta = Paragraph::create([
        "type" => "cta_banner",
        "langcode" => "ro",
        "field_title" => $title,
        "field_link" => [
          "uri" => $uri,
          "title" => $labelRo,
        ],
        "field_action" => $action,
      ]);
      $cta->save();
      $ctaRu = $cta->addTranslation("ru", [
        "field_title" => $this->toRu($title),
        "field_link" => [
          "uri" => $uri,
          "title" => $this->toRu($labelRo),
        ],
        "field_action" => $action,
      ]);
      $ctaRu->save();
      $components[] = ["target_id" => $cta->id(), "target_revision_id" => $cta->getRevisionId()];
    }

    $node->set("field_components", $components);
    $node->save();

    $ruNode = $node->hasTranslation("ru") ? $node->getTranslation("ru") : $node->addTranslation("ru", []);
    $ruNode->setTitle("Мебель на заказ");
    $ruNode->set("field_components", $components);
    $ruNode->save();
  }

  /**
   * @param array<int, array{target_id: int, target_revision_id: int}> $components
   */
  private function appendSectionHeadingFromReference(array &$components, string $wrapperClass): void {
    $header = $this->xpath->query("//header[contains(concat(' ', normalize-space(@class), ' '), ' {$wrapperClass} ')]")->item(0);
    if (!$header instanceof \DOMElement) {
      return;
    }
    $titleNode = $this->xpath->query(".//h2[contains(@class,'h-sec')]", $header)?->item(0);
    $introNode = $this->xpath->query(".//p", $header)?->item(0);
    $titleRo = trim($titleNode?->textContent ?? "");
    $introRo = $introNode instanceof \DOMNode ? trim($this->innerHtml($introNode)) : "";
    if ($titleRo === "") {
      return;
    }

    $titleClass = $titleNode instanceof \DOMElement ? (string) $titleNode->getAttribute("class") : "";
    $introClass = $introNode instanceof \DOMElement ? (string) $introNode->getAttribute("class") : "";
    $tight = str_contains($titleClass, "h-sec--tight");
    $introVariant = str_contains($introClass, "t-lead") ? "default" : "lead_20";
    $this->appendSectionHeading($components, $wrapperClass, $titleRo, $introRo, $tight, $introVariant);
  }

  private function appendSectionHeading(
    array &$components,
    string $wrapperClass,
    string $titleRo,
    string $introRo,
    bool $tight = FALSE,
    string $introVariant = "default"
  ): void {
    $paragraph = Paragraph::create([
      "type" => "section_heading",
      "langcode" => "ro",
      "field_section_title" => $titleRo,
      "field_section_intro" => [
        "value" => $introRo,
        "format" => "basic_html",
      ],
      "field_tight_letter_spacing" => $tight ? 1 : 0,
      "field_intro_variant" => $introVariant,
      "field_section_class" => $wrapperClass,
    ]);
    $paragraph->save();
    $ru = $paragraph->addTranslation("ru", [
      "field_section_title" => $this->toRu($titleRo),
      "field_section_intro" => [
        "value" => $this->toRuHtml($introRo),
        "format" => "basic_html",
      ],
      "field_tight_letter_spacing" => $tight ? 1 : 0,
      "field_intro_variant" => $introVariant,
      "field_section_class" => $wrapperClass,
    ]);
    $ru->save();
    $components[] = [
      "target_id" => $paragraph->id(),
      "target_revision_id" => $paragraph->getRevisionId(),
    ];
  }

  /**
   * @return array{target_id: int, target_revision_id: int}
   */
  private function createImageGridParagraph(\DOMElement $section, string $group, int $mobileLimit, string $title = ""): array {
    $images = [];
    $imageNodes = $this->xpath->query(".//img", $section);
    if ($imageNodes) {
      foreach ($imageNodes as $imageNode) {
        if (!$imageNode instanceof \DOMElement) {
          continue;
        }
        $media = $this->createImageMediaFromUrl($imageNode->getAttribute("src"), trim($imageNode->getAttribute("alt")));
        if ($media) {
          $images[] = ["target_id" => $media->id()];
        }
      }
    }
    $paragraph = Paragraph::create([
      "type" => "image_grid",
      "langcode" => "ro",
      "field_images" => $images,
      "field_title" => $title,
      "field_lightbox_group" => $group,
      "field_mobile_limit" => $mobileLimit,
    ]);
    $paragraph->save();
    $ru = $paragraph->addTranslation("ru", [
      "field_images" => $images,
      "field_title" => $title !== "" ? $this->toRu($title) : "",
      "field_lightbox_group" => $group,
      "field_mobile_limit" => $mobileLimit,
    ]);
    $ru->save();
    return [
      "target_id" => $paragraph->id(),
      "target_revision_id" => $paragraph->getRevisionId(),
    ];
  }

  private function loadOrCreatePage(string $title): Node {
    $aliasPath = (string) \Drupal::service("path_alias.manager")->getPathByAlias("/mobila-la-comanda", "ro");
    if (preg_match("/^\\/node\\/(\\d+)$/", $aliasPath, $matches)) {
      $existingByAlias = \Drupal::entityTypeManager()->getStorage("node")->load((int) ($matches[1] ?? 0));
      if ($existingByAlias instanceof Node && $existingByAlias->bundle() === "page") {
        return $existingByAlias;
      }
    }

    $storage = \Drupal::entityTypeManager()->getStorage("node");
    $candidates = [
      "Mobilă la comandă",
      "Mobila la comanda",
      "Mobila la comandă",
      $title,
    ];
    foreach (array_unique($candidates) as $candidate) {
      $nodes = $storage->loadByProperties([
        "type" => "page",
        "title" => $candidate,
      ]);
      if ($nodes) {
        return reset($nodes);
      }
    }
    return Node::create([
      "type" => "page",
      "title" => $title,
      "langcode" => "ro",
      "status" => 1,
    ]);
  }

  private function deleteExistingComponents(Node $node): void {
    if (!$node->hasField("field_components") || $node->get("field_components")->isEmpty()) {
      return;
    }
    foreach ($node->get("field_components")->referencedEntities() as $paragraph) {
      if ($paragraph instanceof Paragraph) {
        $paragraph->delete();
      }
    }
    $node->set("field_components", []);
    $node->save();
  }

  private function loadOrCreateFaqNode(Term $category, int $number, string $title): Node {
    $storage = \Drupal::entityTypeManager()->getStorage("node");
    $ids = $storage->getQuery()
      ->condition("type", "faq")
      ->condition("field_faq_category.target_id", (int) $category->id())
      ->condition("field_weight.value", $number)
      ->sort("nid", "ASC")
      ->accessCheck(FALSE)
      ->execute();
    if ($ids) {
      $existing = $storage->load((int) reset($ids));
      $duplicateIds = array_slice(array_map("intval", array_values($ids)), 1);
      if ($duplicateIds !== []) {
        $duplicates = $storage->loadMultiple($duplicateIds);
        foreach ($duplicates as $duplicate) {
          if ($duplicate instanceof Node) {
            $duplicate->delete();
          }
        }
      }
      if ($existing instanceof Node) {
        return $existing;
      }
    }
    return Node::create([
      "type" => "faq",
      "title" => $title,
      "langcode" => "ro",
      "status" => 1,
    ]);
  }

  private function purgeUnexpectedFaqNodes(Term $category, array $keepNids): void {
    $storage = \Drupal::entityTypeManager()->getStorage("node");
    $ids = $storage->getQuery()
      ->condition("type", "faq")
      ->condition("field_faq_category.target_id", (int) $category->id())
      ->accessCheck(FALSE)
      ->execute();
    $keepLookup = array_fill_keys(array_map("intval", $keepNids), TRUE);
    foreach ($ids as $id) {
      $nid = (int) $id;
      if (isset($keepLookup[$nid])) {
        continue;
      }
      $node = $storage->load($nid);
      if ($node instanceof Node) {
        $node->delete();
      }
    }
  }

  private function loadOrCreateTerm(string $vid, string $name): Term {
    $storage = \Drupal::entityTypeManager()->getStorage("taxonomy_term");
    $terms = $storage->loadByProperties(["vid" => $vid, "name" => $name]);
    if ($terms) {
      return reset($terms);
    }
    return Term::create([
      "vid" => $vid,
      "name" => $name,
      "langcode" => "ro",
    ]);
  }

  private function createImageMediaFromUrl(string $url, string $alt = ""): ?Media {
    $url = trim($url);
    if ($url === "") {
      return NULL;
    }
    $mediaName = "CF image " . sha1($url);
    $storage = \Drupal::entityTypeManager()->getStorage("media");
    $existing = $storage->loadByProperties([
      "bundle" => "image",
      "name" => $mediaName,
    ]);
    if ($existing) {
      $media = reset($existing);
      $this->applyMediaImageAlt($media, $alt, $this->toRuAlt($alt));
      return $media;
    }

    $uri = $this->downloadRemoteFile($url, "public://seed/custom-furniture/images");
    if ($uri === "") {
      return NULL;
    }
    $file = File::create([
      "uri" => $uri,
      "status" => 1,
    ]);
    $file->save();

    $media = Media::create([
      "bundle" => "image",
      "name" => $mediaName,
      "langcode" => "ro",
      "status" => 1,
      "field_media_image" => [
        "target_id" => $file->id(),
        "alt" => $alt,
      ],
    ]);
    $media->save();
    $this->applyMediaImageAlt($media, $alt, $this->toRuAlt($alt));
    return $media;
  }

  private function createVideoMediaFromUrl(string $url, string $namePrefix): ?Media {
    $url = trim($url);
    if ($url === "") {
      return NULL;
    }
    $mediaName = $namePrefix . " " . sha1($url);
    $storage = \Drupal::entityTypeManager()->getStorage("media");
    $existing = $storage->loadByProperties([
      "bundle" => "video",
      "name" => $mediaName,
    ]);
    if ($existing) {
      return reset($existing);
    }

    $uri = $this->downloadRemoteFile($url, "public://seed/custom-furniture/videos");
    if ($uri === "") {
      return NULL;
    }
    $file = File::create([
      "uri" => $uri,
      "status" => 1,
    ]);
    $file->save();

    $media = Media::create([
      "bundle" => "video",
      "name" => $mediaName,
      "langcode" => "ro",
      "status" => 1,
      "field_media_video_file" => [
        "target_id" => $file->id(),
      ],
    ]);
    $media->save();
    $mediaRu = $media->addTranslation("ru", [
      "name" => $mediaName,
      "field_media_video_file" => [
        "target_id" => $file->id(),
      ],
    ]);
    $mediaRu->save();
    return $media;
  }

  private function applyMediaImageAlt(Media $media, string $roAlt, string $ruAlt): void {
    if (!$media->hasField("field_media_image") || $media->get("field_media_image")->isEmpty()) {
      return;
    }
    $fileRef = $media->get("field_media_image")->first()->getValue();
    $media->set("field_media_image", [[
      "target_id" => $fileRef["target_id"] ?? NULL,
      "alt" => $roAlt,
    ]]);
    $media->save();

    $ru = $media->hasTranslation("ru") ? $media->getTranslation("ru") : $media->addTranslation("ru", []);
    $ru->set("field_media_image", [[
      "target_id" => $fileRef["target_id"] ?? NULL,
      "alt" => $ruAlt,
    ]]);
    $ru->save();
  }

  private function downloadRemoteFile(string $url, string $directory): string {
    $directory = rtrim($directory, "/");
    $fileSystem = \Drupal::service("file_system");
    $fileSystem->prepareDirectory($directory, \Drupal\Core\File\FileSystemInterface::CREATE_DIRECTORY | \Drupal\Core\File\FileSystemInterface::MODIFY_PERMISSIONS);
    $extension = pathinfo(parse_url($url, PHP_URL_PATH) ?? "", PATHINFO_EXTENSION);
    if ($extension === "") {
      $extension = "bin";
    }
    $destination = $directory . "/" . sha1($url) . "." . strtolower($extension);
    if (file_exists($fileSystem->realpath($destination))) {
      return $destination;
    }
    try {
      $response = \Drupal::httpClient()->request("GET", $url, ["timeout" => 30]);
      if ($response->getStatusCode() >= 400) {
        return "";
      }
      $data = (string) $response->getBody();
      if ($data === "") {
        return "";
      }
      file_put_contents($fileSystem->realpath($destination) ?: $destination, $data);
      return $destination;
    }
    catch (\Throwable) {
      return "";
    }
  }

  private function ensureAliases(): void {
    $storage = \Drupal::entityTypeManager()->getStorage("node");
    $path = (string) \Drupal::service("path_alias.manager")->getPathByAlias("/mobila-la-comanda", "ro");
    $node = NULL;
    if (preg_match("/^\\/node\\/(\\d+)$/", $path, $matches)) {
      $loaded = $storage->load((int) ($matches[1] ?? 0));
      if ($loaded instanceof Node) {
        $node = $loaded;
      }
    }
    if (!$node) {
      $nodes = $storage->loadByProperties(["type" => "page", "title" => "Mobilă la comandă"]);
      if ($nodes) {
        $node = reset($nodes);
      }
    }
    if (!$node) {
      $nodes = $storage->loadByProperties(["type" => "page", "title" => "Mobila la comanda"]);
      if ($nodes) {
        $node = reset($nodes);
      }
    }
    if (!$node instanceof Node) {
      return;
    }
    if (!$node->id()) {
      return;
    }
    $this->upsertAlias("/node/" . $node->id(), "/mobila-la-comanda", "ro");
    $this->upsertAlias("/node/" . $node->id(), "/mebel-na-zakaz", "ru");
  }

  private function upsertAlias(string $path, string $alias, string $langcode): void {
    $storage = \Drupal::entityTypeManager()->getStorage("path_alias");
    $existing = $storage->loadByProperties([
      "path" => $path,
      "langcode" => $langcode,
    ]);
    foreach ($existing as $entity) {
      $entity->delete();
    }
    \Drupal\path_alias\Entity\PathAlias::create([
      "path" => $path,
      "alias" => $alias,
      "langcode" => $langcode,
    ])->save();
  }

  private function innerHtml(\DOMNode $node): string {
    $html = "";
    foreach ($node->childNodes as $child) {
      $html .= $node->ownerDocument?->saveHTML($child) ?? "";
    }
    return trim($html);
  }

  private function toRu(string $text): string {
    $map = [
      "Mobilă la comandă" => "Мебель на заказ",
      "Mobila la comandă" => "Мебель на заказ",
      "Mobila la comanda" => "Мебель на заказ",
      "Producem:" => "Производим:",
      "Etapele de lucru" => "Этапы работы",
      "Design & Proiectare" => "Дизайн и проектирование",
      "Proiecte realizate" => "Реализованные проекты",
      "Materiale și accesorii" => "Материалы и фурнитура",
      "Showroom / producție" => "Шоурум / производство",
      "Showroom și producție" => "Шоурум и производство",
      "Întrebări frecvente" => "Частые вопросы",
      "Calculează prețul" => "Рассчитать стоимость",
      "Contactați-ne" => "Свяжитесь с нами",
      "Vezi toate proiectele" => "Смотреть все проекты",
      "pentru casa și afacerea dumneavoastră" => "для вашего дома и бизнеса",
      "de experiență" => "опыта",
      "suprafață de producție" => "производственной площади",
      "proiecte realizate" => "реализованных проектов",
    ];
    $normalized = trim($text);
    if ($normalized === "") {
      return "";
    }
    if (isset($map[$normalized])) {
      return $map[$normalized];
    }
    return strtr($normalized, [
      "ă" => "a", "â" => "a", "î" => "i", "ș" => "s", "ţ" => "t", "ț" => "t",
      "Ă" => "A", "Â" => "A", "Î" => "I", "Ș" => "S", "Ţ" => "T", "Ț" => "T",
    ]);
  }

  private function toRuHtml(string $html): string {
    return preg_replace_callback('/>([^<]+)</u', function (array $matches): string {
      return ">" . $this->toRu($matches[1]) . "<";
    }, $html) ?? $html;
  }

  private function toRuAlt(string $alt): string {
    $alt = trim($alt);
    if ($alt === "") {
      return "";
    }
    $patterns = [
      '/^Bucătărie la comandă, proiect (\d+)$/u' => 'Кухня на заказ, проект $1',
      '/^Mobilier comercial, proiect (\d+)$/u' => 'Коммерческая мебель, проект $1',
      '/^Living, zona TV, proiect (\d+)$/u' => 'Гостиная, ТВ-зона, проект $1',
      '/^Dulapuri, depozitare, proiect (\d+)$/u' => 'Шкафы и хранение, проект $1',
      '/^Mobilier pentru camera copiilor, proiect (\d+)$/u' => 'Мебель для детской комнаты, проект $1',
      '/^Proiect de design, randare (\d+)$/u' => 'Дизайн-проект, визуализация $1',
      '/^Proiect realizat INDART (\d+)$/u' => 'Реализованный проект INDART $1',
      '/^Proiect de design 3D pentru mobilier la comandă$/u' => '3D-дизайн-проект мебели на заказ',
    ];
    foreach ($patterns as $pattern => $replacement) {
      if (preg_match($pattern, $alt)) {
        return (string) preg_replace($pattern, $replacement, $alt);
      }
    }
    $translated = $this->toRu($alt);
    if (!preg_match('/\p{Cyrillic}/u', $translated)) {
      return "Изображение: " . $translated;
    }
    return $translated;
  }

}

(new IndartPhase7CustomFurnitureSeed())->run();
print "Phase 7 custom furniture seed complete.\n";
