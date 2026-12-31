// The plugin's own control in the builder: the dialog behind YOOtheme's "Save in Library" icon (assets/convert.js). The icon
// itself is YOOtheme's and shows on hover only, so builder.sh opens the dialog with the mouse. From there the keyboard
// alone: Tab to the field, a name, Tab to "Convert to synced element", Enter. On the way: what the dialog is for assistive
// technology, whether the focus stays inside and shows, and what axe-core finds in it. builder.sh fills TITLE and AXE_PATH.
async page => {
  const controls = ['#syncel-convert-title', '[data-syncel=cancel]', '[data-syncel=library]', '[data-syncel=convert]'];
  await page.locator(controls[0]).waitFor({ timeout: 15000 });
  // UIkit moves the focus into the dialog once it is shown.
  await page.waitForFunction(() => !!document.activeElement?.closest('.uk-modal.uk-open'), null, { timeout: 5000 }).catch(() => {});
  await page.addScriptTag({ path: 'AXE_PATH' });
  const look = el => (s => [s.outlineStyle, s.outlineWidth, s.outlineColor, s.borderColor, s.boxShadow].join(' '))(getComputedStyle(el));
  const rest = await page.evaluate(([controls, look]) => controls.map(selector => new Function('el', `return (${look})(el)`)(document.querySelector(selector))), [controls, look.toString()]);
  const stops = [];
  for (let n = 0; n < controls.length; n++) {
    const from = await page.evaluateHandle(() => document.activeElement);
    await page.keyboard.press('Tab');
    await page.waitForFunction(from => document.activeElement !== from, from, { timeout: 1000 }).catch(() => {}); // Firefox moves the focus a moment after the key
    stops.push(await page.evaluate(([controls, look]) => {
      const el = document.activeElement;
      return { on: controls.findIndex(selector => el.matches(selector)), inside: !!el.closest('.uk-modal.uk-open'), look: new Function('el', `return (${look})(el)`)(el) };
    }, [controls, look.toString()]));
    if (n === 0) {
      await page.keyboard.press('ControlOrMeta+a');
      await page.keyboard.type('TITLE');
    }
  }
  const dialog = await page.evaluate(async () => {
    const panel = document.querySelector('#syncel-convert-title').closest('.uk-modal-dialog');
    const labelled = panel.getAttribute('aria-labelledby');
    const found = await window.axe.run(panel.closest('.uk-modal'), { resultTypes: ['violations'] });
    return {
      role: panel.getAttribute('role'), modal: panel.getAttribute('aria-modal'),
      name: panel.getAttribute('aria-label') ?? (labelled ? document.getElementById(labelled)?.textContent.trim() : null) ?? '',
      label: document.querySelector('label[for="syncel-convert-title"]')?.textContent.trim() ?? '',
      typed: document.querySelector('#syncel-convert-title').value,
      axe: found.violations.map(v => v.id).sort().join(' '),
    };
  });
  await page.keyboard.press('Enter');
  const said = await page.locator('.uk-notification-message').first().textContent({ timeout: 15000 }).catch(() => '');
  await page.waitForTimeout(1000);
  return JSON.stringify({
    ...dialog, said, walk: stops.map(s => s.on).join(' '), inside: stops.every(s => s.inside),
    // The focus shows when the look of the element changes with it: an outline, or another border colour.
    shown: stops.every(s => s.on >= 0 && s.look !== rest[s.on]),
  });
}
