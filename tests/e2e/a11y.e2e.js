// What a visitor reaches with the keyboard and with assistive technology when content comes through a synced element.
// The plugin renders no control of its own for visitors: it puts stored builder content into a page, inside one <div>.
// So the measure is the same content placed in a page directly (DIRECT_URL), and the page that shows it through two synced
// elements (SYNCED_URL: one made from an element, one made from a section) must be the same for a visitor, at 1280 px
// and at 390 px: the same headings in the same order, the same stops of the Tab key with the same look of the focus, the
// same answer to Enter, and the same findings of axe-core (every default rule and target-size). What axe finds on both
// pages is the theme's or the content's and is told as a note. a11y.sh makes the two pages and fills the addresses,
// WANTED (the browser) and AXE_PATH.
async main => {
  const pages = { direct: 'DIRECT_URL', synced: 'SYNCED_URL' };
  const ours = '.syncel-block'; // the one element the plugin adds
  const sizes = { desktop: { width: 1280, height: 800 }, mobile: { width: 390, height: 800 } };
  const results = [], notes = [], dropped = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : (typeof detail === 'string' ? detail : JSON.stringify(detail)).slice(0, 900) });
  const browser = main.context().browser();
  // A runner that quietly falls back to Chrome would record a test that never ran.
  const agent = await main.evaluate(() => navigator.userAgent);
  check('a11y: runs in WANTED', (/Firefox\//.test(agent) ? 'firefox' : /Chrome\//.test(agent) ? 'chrome' : 'webkit') === 'WANTED', agent);
  const until = (page, timeout, test, value) => page.waitForFunction(test, value, { timeout, polling: 20 }).then(() => true, () => false);

  // A new visitor's page, with axe-core in it (not as a script element: a Content-Security-Policy does not stop this).
  async function open(url, viewport) {
    const context = await browser.newContext({ viewport, reducedMotion: 'reduce' });
    // Chrome gives up waiting requests when a network address changes on this machine (suite.sh): such a run is void.
    context.on('requestfailed', request => {
      if (request.failure()?.errorText === 'net::ERR_NETWORK_CHANGED' && /^http:\/\/(localhost|127\.0\.0\.\d+):/.test(request.url())) dropped.push(request.url());
    });
    await context.addInitScript({ path: 'AXE_PATH' });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    await page.goto(url, { waitUntil: 'load' });
    // UIkit sets its elements up over some frames: finished is the page that has not changed for a tenth of a second.
    await until(page, 8000, () => document.readyState === 'complete' && window.UIkit && window.UIkit._initialized !== false);
    await page.evaluate(() => new Promise(done => {
      const finish = () => { observer.disconnect(); done(); };
      const observer = new MutationObserver(() => { clearTimeout(quiet); quiet = setTimeout(finish, 100); });
      let quiet = setTimeout(finish, 100);
      observer.observe(document.documentElement, { subtree: true, childList: true, attributes: true });
      setTimeout(finish, 3000);
    }));
    return { context, page, errors };
  }

  // What the page is for assistive technology, without the plugin's own <div>: headings, and what the plugin added.
  const outline = page => page.evaluate(ours => ({
    headings: [...document.querySelectorAll('h1, h2, h3, h4, h5, h6, [role="heading"]')]
      .map(h => `${h.getAttribute('aria-level') ?? h.localName.slice(1)} ${h.textContent.trim().replace(/\s+/g, ' ')}`),
    wrappers: [...document.querySelectorAll(ours)].map(el => [...el.attributes].map(a => a.name).sort().join(' ')),
    // Everything the wrapper could change for a visitor: it takes part in the layout, and nothing more.
    plain: [...document.querySelectorAll(ours)].every(el => !el.hasAttribute('role') && !el.hasAttribute('tabindex') && !el.hasAttribute('hidden')
      && ![...el.attributes].some(a => a.name.startsWith('aria-')) && getComputedStyle(el).display === 'block'),
    text: document.querySelector('main, #tm-main, body').innerText.replace(/\s+/g, ' ').trim(),
  }), ours);

  // The element that has the focus: its number on this page, what it is for assistive technology, how the focus shows on it.
  const focused = page => page.evaluate(() => {
    const el = document.activeElement;
    if (!el || el === document.body || el === document.documentElement) return null;
    const stops = window.e2eStops ??= [];
    const n = stops.includes(el) ? stops.indexOf(el) : stops.push(el) - 1;
    const style = getComputedStyle(el), box = el.getBoundingClientRect();
    return {
      n, tag: el.localName, name: (el.getAttribute('aria-label') || el.innerText || el.getAttribute('title') || '').trim().replace(/\s+/g, ' ').slice(0, 40),
      href: el.getAttribute('href') ?? '', role: el.getAttribute('role') ?? '', expanded: el.getAttribute('aria-expanded') ?? '',
      // The look of the focus: an outline, or another border colour or shadow. The same content must show it the same way.
      look: [style.outlineStyle, style.outlineWidth, style.outlineColor, style.outlineOffset, style.boxShadow, style.borderColor, style.color, style.backgroundColor].join(' '),
      visible: box.width > 0 && box.height > 0 && el.checkVisibility({ opacityProperty: true, visibilityProperty: true }),
    };
  });
  const what = s => `${s.tag} "${s.name}"${s.href && ` ${s.href}`}`;

  // Tab, on a page that was just loaded, until the focus leaves the page or is back at the first element. Once per page:
  // a second walk does not start at the top again in every browser.
  async function walk(page) {
    const stops = [];
    let end = 'no end after 100 elements';
    while (stops.length < 100) {
      await page.keyboard.press('Tab');
      await until(page, 500, n => (window.e2eStops ?? [])[n] !== document.activeElement, stops.at(-1)?.n ?? -1); // Firefox moves the focus a moment after the key
      const stop = await focused(page);
      if (!stop || stop.n === stops[0]?.n) { end = ''; break; }
      if (stops.some(s => s.n === stop.n)) { end = `after ${what(stops.at(-1))} the focus is on ${what(stop)} again`; break; }
      stops.push(stop);
    }
    return { stops: stops.map(({ n, ...stop }) => stop), end };
  }

  // axe-core, every rule it runs by default and the size of what a finger must hit (WCAG 2.2, 2.5.8). A finding is named by
  // its rule and the HTML of its element, never by its place: the wrapper moves every place below it.
  const audit = page => page.evaluate(async ours => {
    const found = await window.axe.run(document, { resultTypes: ['violations'], elementRef: true, rules: { 'target-size': { enabled: true } } });
    return {
      rules: found.passes.length + found.violations.length,
      violations: found.violations.flatMap(v => v.nodes.map(node => ({
        rule: v.id, impact: v.impact, help: v.help, html: node.html.replace(/\s+/g, ' ').slice(0, 160), ours: !!node.element?.matches(ours),
      }))),
    };
  }, ours);
  const finding = v => `${v.rule}: ${v.html}`;

  // Enter on the second title of the accordion, on a page of its own: what the key did, and where the focus is after it.
  async function operate(url, viewport) {
    const { context, page } = await open(url, viewport);
    let reached = false;
    for (let n = 0; n < 40 && !reached; n++) {
      await page.keyboard.press('Tab');
      await page.waitForTimeout(60);
      reached = await page.evaluate(() => document.activeElement?.innerText?.trim() === 'Accordion two' && document.activeElement.hasAttribute('aria-expanded'));
    }
    const before = await page.evaluate(() => document.activeElement?.getAttribute('aria-expanded') ?? null);
    if (reached) {
      await page.keyboard.press('Enter');
      await until(page, 2000, () => document.activeElement?.getAttribute('aria-expanded') === 'true');
    }
    const after = await page.evaluate(() => ({
      expanded: document.activeElement?.getAttribute('aria-expanded') ?? null, on: document.activeElement === document.body ? 'the page' : (document.activeElement?.innerText ?? '').trim().slice(0, 40),
      shown: [...document.querySelectorAll('.uk-accordion-content')].map(c => c.checkVisibility() && c.getBoundingClientRect().height > 0),
      panel: (id => !!id && document.getElementById(id)?.textContent.includes('Second answer'))(document.activeElement?.getAttribute('aria-controls')),
    }));
    await context.close();
    return { reached, before, ...after };
  }

  for (const [size, viewport] of Object.entries(sizes)) {
    const seen = {};
    for (const [name, url] of Object.entries(pages)) {
      const { context, page, errors } = await open(url, viewport);
      const shape = await outline(page);
      const { stops, end } = await walk(page);
      const found = await audit(page);
      await context.close();
      seen[name] = { ...shape, stops, violations: found.violations };
      check(`a11y ${name}, ${size}: axe looked at the page`, found.rules > 0, found.rules);
      check(`a11y ${name}, ${size}: the walk with Tab has an end, nothing holds the focus`, end === '' && stops.length > 0, end || 'no element takes the focus');
      check(`a11y ${name}, ${size}: every stop of the Tab key can be seen`, stops.every(s => s.visible), stops.filter(s => !s.visible).map(what));
      check(`a11y ${name}, ${size}: no script error`, errors.length === 0, errors);
    }
    const { direct, synced } = seen;
    // The pages are what they should be: without them the comparison below would compare a page with itself.
    check(`a11y ${size}: the direct page carries nothing of the plugin, the other shows two synced elements`, direct.wrappers.length === 0 && synced.wrappers.length === 2, { direct: direct.wrappers, synced: synced.wrappers });
    check(`a11y ${size}: both pages hold the content`, direct.headings.length >= 4 && direct.stops.some(s => s.name === 'Accordion two') && direct.stops.some(s => s.name === 'Section link'), { headings: direct.headings, stops: direct.stops.map(what) });
    check(`a11y ${size}: the plugin's own element is a plain <div>: a class, the number of the synced element, nothing for assistive technology`,
      synced.plain && synced.wrappers.every(attributes => attributes === 'class data-syncel-block'), synced.wrappers);
    check(`a11y ${size}: the same text in the same order`, synced.text === direct.text, { direct: direct.text.slice(0, 300), synced: synced.text.slice(0, 300) });
    check(`a11y ${size}: the same headings in the same order`, JSON.stringify(synced.headings) === JSON.stringify(direct.headings), { direct: direct.headings, synced: synced.headings });
    check(`a11y ${size}: Tab stops at the same elements in the same order`, JSON.stringify(synced.stops.map(what)) === JSON.stringify(direct.stops.map(what)), { direct: direct.stops.map(what), synced: synced.stops.map(what) });
    const looks = synced.stops.filter((s, n) => JSON.stringify(s) !== JSON.stringify(direct.stops[n]));
    check(`a11y ${size}: every stop is the same for assistive technology and shows the focus the same way`, synced.stops.length === direct.stops.length && looks.length === 0, looks.slice(0, 3));
    const more = synced.violations.filter(v => !direct.violations.some(w => finding(w) === finding(v)));
    const fewer = direct.violations.filter(v => !synced.violations.some(w => finding(w) === finding(v)));
    check(`a11y ${size}: axe finds nothing more through a synced element`, more.length === 0, more.map(v => `${v.rule} (${v.impact}): ${v.html}`));
    check(`a11y ${size}: axe finds nothing less either, and as often`, fewer.length === 0 && synced.violations.length === direct.violations.length, { fewer: fewer.map(finding), direct: direct.violations.length, synced: synced.violations.length });
    check(`a11y ${size}: no finding of axe is about the plugin's own element`, !synced.violations.some(v => v.ours), synced.violations.filter(v => v.ours).map(finding));
    const rules = {};
    for (const v of direct.violations) rules[v.rule] = { ...v, times: (rules[v.rule]?.times ?? 0) + 1 };
    for (const v of Object.values(rules)) notes.push(`a11y ${size}, on both pages, the theme's or the content's: axe, ${v.rule} (${v.impact}), ${v.times} times: ${v.help}`);

    const keys = { direct: await operate(pages.direct, viewport), synced: await operate(pages.synced, viewport) };
    check(`a11y ${size}: Enter opens the accordion's second title on the direct page`, keys.direct.reached && keys.direct.before === 'false' && keys.direct.expanded === 'true' && keys.direct.on === 'Accordion two' && keys.direct.panel, keys.direct);
    check(`a11y ${size}: Enter does the same inside a synced element, and the focus stays`, JSON.stringify(keys.synced) === JSON.stringify(keys.direct), keys);
  }
  return JSON.stringify({ results, notes, dropped });
}
