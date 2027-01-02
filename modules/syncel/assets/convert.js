/*
 * Synced Elements: "Convert to synced element" inside the builder.
 *
 * YOOtheme's "Save in Library" icon (sections and elements) only triggers the builder
 * event `saveNode`; the library listens to it at priority 0. This listens first (priority 10) and
 * asks: save in the library as usual, or turn the node into a synced element. Converting stores the
 * node as a new block (route syncel/convert) and replaces it in the tree with an instance.
 *
 * Internal, undocumented API (event bus on every Vue instance, builder methods): if any piece is
 * missing, the script turns itself off with one console warning and "Save in Library" stays as is.
 * UIkit inserts dialog and notification text as HTML, so every text is escaped first.
 */

const TYPE = 'syncel_block';
const BUILDER_API = ['replaceWith', 'clone', 'make'];

const esc = (text) => String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

/** YOOtheme's translator: every Vue instance has it, and it knows our texts (Translations.php). Without it, English. */
let translate = (text, values = {}) => text.replace(/%(\w+)%/g, (all, key) => values[key] ?? all);

/** The instance that takes the node's place, wrapped so it fits where the node was. */
function replacement(node, id) {
    const instance = { type: TYPE, props: { block: id } };
    switch (node.type) {
        case 'section':
            // Marked: at render, SectionUnwrap replaces this wrapper with the block's own sections.
            return { type: 'section', props: { syncel_wrap: true }, children: [{ type: 'row', children: [{ type: 'column', children: [instance] }] }] };
        default:
            // An element. YOOtheme 5.0.60 offers "Save in Library" only on sections and elements.
            return instance;
    }
}

/** Resolves to {action: 'library'|'convert'|'cancel', title}. */
function ask(defaultTitle) {
    const { UIkit } = window;
    return new Promise((resolve) => {
        let answer = { action: 'cancel' };
        const dialog = UIkit.modal.dialog(`
            <div class="uk-modal-body">
                <h2 id="syncel-convert-heading" class="uk-modal-title">${esc(translate('Save'))}</h2>
                <p>${esc(translate('Save a copy in the YOOtheme library, or turn it into a synced element: stored once, and every page that shows it changes when you edit it.'))}</p>
                <label class="uk-form-label" for="syncel-convert-title">${esc(translate('Name of the synced element'))}</label>
                <input id="syncel-convert-title" class="uk-input" type="text" maxlength="200" value="${esc(defaultTitle)}">
            </div>
            <div class="uk-modal-footer uk-flex uk-flex-right uk-flex-middle uk-flex-wrap" style="gap: 10px 20px">
                <button class="uk-button uk-button-text" type="button" data-syncel="cancel">${esc(translate('Cancel'))}</button>
                <button class="uk-button uk-button-default" type="button" data-syncel="library">${esc(translate('Save in Library'))}</button>
                <button class="uk-button uk-button-primary" type="button" data-syncel="convert">${esc(translate('Convert to synced element'))}</button>
            </div>`, { stack: true });
        const panel = dialog.$el.querySelector('.uk-modal-dialog');
        // Three buttons do not fit the default 600px dialog; 750px keeps them on one line.
        panel?.classList.add('uk-width-2xlarge');
        // UIkit gives the panel the role of a dialog and no name: a screen reader would say "dialog" and not which one.
        panel?.setAttribute('aria-labelledby', 'syncel-convert-heading');
        dialog.$el.addEventListener('click', (e) => {
            const action = e.target.closest('[data-syncel]')?.dataset.syncel;
            if (!action) return;
            answer = { action, title: dialog.$el.querySelector('#syncel-convert-title').value.trim() };
            dialog.hide();
        });
        UIkit.util.once(dialog.$el, 'hidden', () => resolve(answer));
    });
}

async function onSaveNode(event, node, builder) {
    if (!node || typeof node !== 'object' || !node.type || node.type === 'layout' || node.type === TYPE) {
        return; // the page itself ("Save Layout") or an instance: the library as usual
    }

    const { action, title } = await ask(node.name || builder.type?.(node)?.title || node.type);
    if (action === 'library') {
        return; // YOOtheme's library listener runs next
    }
    event.stopPropagation();
    if (action !== 'convert') {
        return;
    }

    try {
        const { id, title: saved } = await window.yootheme.http('syncel/convert').post({ node: builder.clone(node), title }).json();
        builder.replaceWith(node, replacement(node, id));
        window.UIkit.notification(esc(translate('"%title%" is now a synced element. Save the page to keep the change.', { title: saved })), { status: 'success' });
    } catch (error) {
        console.warn('[syncel] convert failed', error);
        window.UIkit.notification(esc(translate('The synced element could not be created.')), { status: 'danger' });
    }
}

function attach() {
    let tries = 0;
    // Short interval: a click on "Save in Library" right after the builder appears gets the choice too.
    const timer = setInterval(() => {
        const vm = [...document.querySelectorAll('div')].find((el) => el.__vue__)?.__vue__;
        const bus = vm?.$events;
        if (typeof bus?.on === 'function' && window.UIkit?.modal?.dialog && typeof window.yootheme?.http === 'function') {
            clearInterval(timer);
            if (typeof vm.$t === 'function') translate = (text, values) => vm.$t(text, values);
            bus.on('saveNode', (event, node, builder) => {
                if (!BUILDER_API.every((m) => typeof builder?.[m] === 'function')) {
                    console.warn('[syncel] builder API changed; "Convert to synced element" is off.');
                    return;
                }
                return onSaveNode(event, node, builder);
            }, 10);
        } else if (++tries > 600) {
            clearInterval(timer);
            console.warn('[syncel] customizer event bus not found; "Convert to synced element" is off.');
        }
    }, 50);
}

if (window.yootheme?.customizer?.syncel?.convert) {
    attach();
}
