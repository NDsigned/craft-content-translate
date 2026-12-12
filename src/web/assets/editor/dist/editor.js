/* Content Translate: per-field translate (globe button + "Translate from {site}" menu items) and "Translate all". */
(function ($) {
  // A Content Block's editor watches its own inputs and asks Craft to refresh its layout when they change. Craft
  // keeps no handle to it, so when a translated field replaces the old one, the old editor can't be stopped and
  // may send one last refresh for a block that's no longer on the page (a 400 in the console). An editor whose
  // container left the page has nothing to refresh, so skip it.
  if (Craft.ContentBlockEditor && !Craft.ContentBlockEditor.prototype.__ctGuarded) {
    const updateFieldLayout = Craft.ContentBlockEditor.prototype.updateFieldLayout;
    Craft.ContentBlockEditor.prototype.updateFieldLayout = function (...args) {
      if (this.$container && this.$container[0] && !this.$container[0].isConnected) {
        return Promise.resolve();
      }
      // A block the plugin redrew can be copied into the unsaved changes without Craft reporting the copy's ID
      // to the page. Until it does, a refresh would ask for the block under its old ID; skip it (the edit itself
      // is saved normally, and the next refresh after Craft reports the copy goes through).
      const editor = this.$container && this.$container.closest('form').data('elementEditor');
      if (editor && this.$container.closest('[data-ct-rendered]').length) {
        const ownerIsDraft = !!editor.settings.draftId
          || String(editor.getDraftElementId(this.settings.ownerId)) !== String(this.settings.ownerId);
        const blockMapped = String(editor.getDraftElementId(this.settings.elementId)) !== String(this.settings.elementId);
        if (ownerIsDraft && !blockMapped) {
          return Promise.resolve();
        }
      }
      return updateFieldLayout.apply(this, args);
    };
    Craft.ContentBlockEditor.prototype.__ctGuarded = true;
  }

  function findEditor($field) {
    let editor = null;
    $field.parents().each(function () {
      const e = $(this).data('elementEditor');
      if (e) {
        editor = e;
        return false;
      }
    });
    return editor;
  }

  /** Put a new slug (sent after the title was translated) into the editor's slug input. */
  function applySlug(editor, slug) {
    if (!slug) {
      return;
    }
    const $input = editor.$container
      .find(`input[name="${editor.namespaceInputName('slug')}"]`)
      .first();
    if ($input.length && $input.val() !== slug) {
      $input.val(slug).trigger('input').trigger('change');
    }
  }

  /**
   * Translate one field. $source carries the data attributes of a "Translate from {site}" menu item
   * (element-id, from-site-id, layout-element, namespace).
   */
  // Swap a field for its re-rendered version. Craft moves each field's action menu out of the field when it
  // initialises it, so remove the old menus too, or they pile up in the page.
  function replaceField($old, $new) {
    // Stop the old field's Matrix inputs first. Their entries watch their own inputs; once the old field is
    // removed (and editors inside it tear down), those watchers would send layout requests for entries that are
    // no longer on the page. destroy() also stops the entries and their watchers.
    $old.find('*').addBack().each((i, el) => {
      for (const key of ['matrix', 'entry']) {
        const instance = $.data(el, key);
        if (instance && typeof instance.destroy === 'function') {
          try {
            instance.destroy();
          } catch (e) {
            // already destroyed along with its Matrix input
          }
          $.removeData(el, key);
        }
      }
    });
    const menuIds = $old.find('[aria-controls]').map((i, el) => el.getAttribute('aria-controls')).get();
    $old.find('[aria-controls]').each((i, el) => $(el).data('disclosureMenu')?.destroy?.());
    // Mark the new field and the fields around it (a Content Block the field sits in) as redrawn by the plugin.
    $new.attr('data-ct-rendered', '');
    $old.parents('.field').attr('data-ct-rendered', '');
    $old.replaceWith($new);
    menuIds.forEach((id) => {
      const menu = document.getElementById(id);
      if (menu && !$new[0].contains(menu)) {
        menu.remove();
      }
    });
  }

  // Translations go into the entry's unsaved changes. Create those first, so the fields we draw already belong to
  // the draft: Craft's own scripts (e.g. Matrix layout refreshes) then map nested entries to their draft copies.
  async function ensureDraft(editor) {
    if (editor.settings.canCreateDrafts && !editor.settings.draftId && !editor.settings.revisionId) {
      await editor.ensureIsDraftOrRevision(false);
    }
  }

  // Save the translations into the unsaved changes right away instead of waiting for the autosave timer. The save
  // gives changed nested entries their draft copies and tells Craft's Matrix inputs about them, so edits made
  // straight after translating refer to the right entries.
  async function saveNow(editor) {
    if (!editor.settings.canCreateDrafts || editor.settings.revisionId) {
      return;
    }
    try {
      await editor.saveDraft();
    } catch (e) {
      // The regular autosave will pick the changes up.
    }
  }

  async function translateField($field, $source) {
    if ($field.hasClass('ct-loading')) {
      return;
    }
    const editor = findEditor($field);
    if (!editor) {
      Craft.cp.displayError(Craft.t('content-translate', 'Could not find the element editor.'));
      return;
    }

    $field.addClass('ct-loading');
    Craft.cp.announce(Craft.t('app', 'Loading'));
    try {
      await ensureDraft(editor);
      const response = await Craft.sendActionRequest('POST', 'content-translate/translate/field', {
        data: {
          elementId: editor.getDraftElementId($source.data('element-id')),
          siteId: editor.settings.siteId,
          fromSiteId: $source.data('from-site-id'),
          layoutElementUid: $source.data('layout-element'),
          namespace: $source.data('namespace'),
        },
      });
      const {fieldHtml, headHtml, bodyHtml, message, slug} = response.data;
      applySlug(editor, slug);
      const $newField = $(fieldHtml);
      replaceField($field, $newField);
      await Craft.appendHeadHtml(headHtml);
      await Craft.appendBodyHtml(bodyHtml);
      Craft.initUiElements($newField);
      await saveNow(editor);
      Craft.cp.displaySuccess(message);
    } catch (e) {
      Craft.cp.displayError(e?.response?.data?.message || Craft.t('content-translate', 'Translation failed.'));
    } finally {
      $field.removeClass('ct-loading');
      Craft.cp.announce(Craft.t('app', 'Loading complete'));
    }
  }

  // "Translate from {site}" in a field's action menu.
  Garnish.$bod.on('activate', '[data-ct-translate]', (ev) => {
    ev.preventDefault();
    const $item = $(ev.currentTarget);
    const menu = $item.closest('.menu').data('disclosureMenu');
    const $field = menu?.$trigger.closest('.field');
    if (!$field || !$field.length) {
      return;
    }
    menu.hide();
    translateField($field, $item);
  });

  // ---------------------------------------------------------------------------
  // Globe button next to the field label: one click, translates from the first source site
  // (the primary site when it is one). The other sites stay available in the "…" menu.
  // The button is derived from the menu items, so it follows exactly the same server-side rules.

  const GLOBE_SVG =
    '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false">' +
    '<circle cx="8" cy="8" r="6.25" fill="none" stroke="currentColor" stroke-width="1.5"/>' +
    '<path d="M1.75 8h12.5M8 1.75c1.7 1.75 2.5 3.8 2.5 6.25S9.7 12.5 8 14.25C6.3 12.5 5.5 10.45 5.5 8S6.3 3.5 8 1.75z" ' +
    'fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>';

  function addGlobes(root) {
    $(root)
      .find('.field > .heading [data-disclosure-trigger]')
      .each(function () {
        const $trigger = $(this);
        const $field = $trigger.closest('.field');
        const $heading = $field.children('.heading');
        if ($heading.children('.ct-globe-wrap').length) {
          return;
        }
        const menuId = $trigger.attr('aria-controls');
        const menu = menuId ? document.getElementById(menuId) : null;
        const $item = menu ? $(menu).find('[data-ct-translate]').first() : $();
        if (!$item.length) {
          return;
        }
        const label = $item.text().trim();
        const $btn = $('<button/>', {
          type: 'button',
          class: 'ct-globe prevent-autofocus',
          'aria-label': label,
          html: GLOBE_SVG,
        }).on('click', (ev) => {
          ev.preventDefault();
          ev.stopPropagation();
          translateField($field, $item);
        });
        // Set attributes explicitly: jQuery would treat a "text" key as content.
        const $wrap = $('<craft-tooltip/>')
          .addClass('ct-globe-wrap')
          .attr({placement: 'bottom', text: label, delay: '300'})
          .append($btn);
        const $label = $heading.children('label, legend').first();
        $label.length ? $wrap.insertAfter($label) : $heading.prepend($wrap);
      });
  }

  // Fields come and go (translations swap them, Matrix adds blocks, slideouts open): keep scanning.
  let scanQueued = false;
  function queueScan() {
    if (scanQueued) {
      return;
    }
    scanQueued = true;
    requestAnimationFrame(() => {
      scanQueued = false;
      addGlobes(document.body);
    });
  }
  $(() => {
    queueScan();
    new MutationObserver(queueScan).observe(document.body, {childList: true, subtree: true});
  });

  /** Element editor for a header button: the editor in the same screen/slideout showing this element. */
  function findEditorForButton($btn) {
    const elementId = String($btn.data('element-id'));
    const $scope = $btn.closest('.slideout').length ? $btn.closest('.slideout') : Garnish.$bod;
    let match = null;
    let first = null;
    $scope.find('form, div').each(function () {
      const e = $(this).data('elementEditor');
      if (!e) {
        return;
      }
      first = first || e;
      if ([e.settings.elementId, e.settings.canonicalId].map(String).includes(elementId)) {
        match = e;
        return false;
      }
    });
    // Items in an element's own action menu must reach that element's editor, never a neighbour's
    // (the same menu also shows on a card in its owner's page, where the card has no editor).
    return $btn.is('[data-ct-exact]') ? match : (match || first);
  }

  async function translateAll($btn, $spinnerTarget) {
    let editor = findEditorForButton($btn);
    let elementId = $btn.data('element-id');
    let nestedId = null;
    if (!editor && $btn.is('[data-ct-exact]')) {
      // A card's own menu on its owner's page: translate just that card, via the owner's editor.
      editor = findEditor($spinnerTarget);
      if (editor) {
        nestedId = elementId;
        elementId = editor.settings.canonicalId;
      }
    }
    if (!editor) {
      Craft.cp.displayError(Craft.t('content-translate', 'Could not find the element editor.'));
      return;
    }
    $spinnerTarget.addClass('loading');
    Craft.cp.announce(Craft.t('app', 'Loading'));
    try {
      // Also needed for cards: translated cards are saved straight into the entry's unsaved changes.
      await ensureDraft(editor);
      const response = await Craft.sendActionRequest('POST', 'content-translate/translate/all', {
        data: {
          elementId: editor.getDraftElementId(elementId),
          siteId: editor.settings.siteId,
          fromSiteId: $btn.data('from-site-id'),
          namespace: editor.namespace,
          nestedId,
        },
      });
      const {fields, headHtml, bodyHtml, message, translated, slug} = response.data;
      applySlug(editor, slug);
      const $replaced = [];
      Object.values(fields || {}).forEach((html) => {
        const $new = $(html);
        const id = $new.attr('id');
        const $old = id ? editor.$container.find(`[id="${id}"]`).first() : $();
        if (!$old.length) {
          return;
        }
        // Keep Craft's own marker (conditional fields use the UID, others "true").
        $new.attr('data-layout-element', $old.attr('data-layout-element'));
        replaceField($old, $new);
        $replaced.push($new);
      });
      await Craft.appendHeadHtml(headHtml);
      await Craft.appendBodyHtml(bodyHtml);
      $replaced.forEach(($f) => Craft.initUiElements($f));
      if (translated) {
        await saveNow(editor);
      }
      (translated ? Craft.cp.displaySuccess : Craft.cp.displayNotice).call(Craft.cp, message);
    } catch (e) {
      Craft.cp.displayError(e?.response?.data?.message || Craft.t('content-translate', 'Translation failed.'));
    } finally {
      $spinnerTarget.removeClass('loading');
      Craft.cp.announce(Craft.t('app', 'Loading complete'));
    }
  }

  // Single source site: a plain header button.
  Garnish.$bod.on('click', 'button[data-ct-translate-all]', (ev) => {
    const $btn = $(ev.currentTarget);
    if ($btn.closest('.menu').length) {
      return; // menu items are handled on "activate" below
    }
    ev.preventDefault();
    translateAll($btn, $btn);
  });

  // Several source sites: items in the header "Translate" menu.
  Garnish.$bod.on('activate', '.menu [data-ct-translate-all]', (ev) => {
    ev.preventDefault();
    const $item = $(ev.currentTarget);
    const menu = $item.closest('.menu').data('disclosureMenu');
    menu?.hide();
    translateAll($item, menu ? menu.$trigger : $item);
  });
})(jQuery);
