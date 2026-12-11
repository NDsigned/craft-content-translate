/* Quick Translate: handles "Translate from {site}" items in field action menus. */
(function ($) {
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

  Garnish.$bod.on('activate', '[data-qt-translate]', async (ev) => {
    ev.preventDefault();
    const $btn = $(ev.currentTarget);
    const menu = $btn.closest('.menu').data('disclosureMenu');
    const $field = menu?.$trigger.closest('.field');
    if (!$field || !$field.length) {
      return;
    }
    const editor = findEditor($field);
    if (!editor) {
      Craft.cp.displayError(Craft.t('quick-translate', 'Could not find the element editor.'));
      return;
    }
    menu.hide();

    $field.addClass('qt-loading');
    Craft.cp.announce(Craft.t('app', 'Loading'));
    try {
      const response = await Craft.sendActionRequest('POST', 'quick-translate/translate/field', {
        data: {
          elementId: editor.getDraftElementId($btn.data('element-id')),
          siteId: editor.settings.siteId,
          fromSiteId: $btn.data('from-site-id'),
          layoutElementUid: $btn.data('layout-element'),
          namespace: $btn.data('namespace'),
        },
      });
      const {fieldHtml, headHtml, bodyHtml, message} = response.data;
      const $newField = $(fieldHtml);
      $field.replaceWith($newField);
      await Craft.appendHeadHtml(headHtml);
      await Craft.appendBodyHtml(bodyHtml);
      Craft.initUiElements($newField);
      Craft.cp.displaySuccess(message);
    } catch (e) {
      Craft.cp.displayError(e?.response?.data?.message || Craft.t('quick-translate', 'Translation failed.'));
    } finally {
      $field.removeClass('qt-loading');
      Craft.cp.announce(Craft.t('app', 'Loading complete'));
    }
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
    return match || first;
  }

  async function translateAll($btn, $spinnerTarget) {
    const editor = findEditorForButton($btn);
    if (!editor) {
      Craft.cp.displayError(Craft.t('quick-translate', 'Could not find the element editor.'));
      return;
    }
    $spinnerTarget.addClass('loading');
    Craft.cp.announce(Craft.t('app', 'Loading'));
    try {
      const response = await Craft.sendActionRequest('POST', 'quick-translate/translate/all', {
        data: {
          elementId: editor.getDraftElementId($btn.data('element-id')),
          siteId: editor.settings.siteId,
          fromSiteId: $btn.data('from-site-id'),
          namespace: editor.namespace,
        },
      });
      const {fields, headHtml, bodyHtml, message, translated} = response.data;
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
        $old.replaceWith($new);
        $replaced.push($new);
      });
      await Craft.appendHeadHtml(headHtml);
      await Craft.appendBodyHtml(bodyHtml);
      $replaced.forEach(($f) => Craft.initUiElements($f));
      (translated ? Craft.cp.displaySuccess : Craft.cp.displayNotice).call(Craft.cp, message);
    } catch (e) {
      Craft.cp.displayError(e?.response?.data?.message || Craft.t('quick-translate', 'Translation failed.'));
    } finally {
      $spinnerTarget.removeClass('loading');
      Craft.cp.announce(Craft.t('app', 'Loading complete'));
    }
  }

  // Single source site: a plain header button.
  Garnish.$bod.on('click', 'button[data-qt-translate-all]', (ev) => {
    const $btn = $(ev.currentTarget);
    if ($btn.closest('.menu').length) {
      return; // menu items are handled on "activate" below
    }
    ev.preventDefault();
    translateAll($btn, $btn);
  });

  // Several source sites: items in the header "Translate" menu.
  Garnish.$bod.on('activate', '.menu [data-qt-translate-all]', (ev) => {
    ev.preventDefault();
    const $item = $(ev.currentTarget);
    const menu = $item.closest('.menu').data('disclosureMenu');
    menu?.hide();
    translateAll($item, menu ? menu.$trigger : $item);
  });
})(jQuery);
